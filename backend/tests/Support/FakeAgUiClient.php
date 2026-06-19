<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;

/**
 * Minimal AG-UI client simulator for PHP feature tests.
 *
 * Parses backend SSE, executes client tools once per toolCallId, and
 * submits TanStack-style continuation payloads.
 */
class FakeAgUiClient
{
    /** @var array<string, true> */
    private array $executedToolCallIds = [];

    /** @var array<int, array<string, mixed>> */
    private array $transcript = [];

    /** @var callable(array<string, mixed>): \Illuminate\Testing\TestResponse */
    private $postChat;

    /**
     * @param  callable(array<string, mixed>): \Illuminate\Testing\TestResponse  $postChat
     */
    public function __construct(callable $postChat)
    {
        $this->postChat = $postChat;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array{
     *     initialEvents: array<int, array<string, mixed>>,
     *     continuationEvents: array<int, array<string, mixed>>,
     *     executedToolCallIds: array<int, string>,
     *     transcript: array<int, array<string, mixed>>,
     * }
     */
    public function runClientToolRoundTrip(array $request): array
    {
        $this->executedToolCallIds = [];
        $this->transcript = $request['messages'] ?? [];

        $initialResponse = ($this->postChat)($request);
        $initialEvents = $this->parseResponse($initialResponse);
        $this->assertClientToolStreamShape($initialEvents);

        $toolRequests = AgUiSseParser::customEvents($initialEvents, 'tool-input-available');
        if (count($toolRequests) !== 1) {
            throw new \RuntimeException('Expected exactly one client tool request in the initial stream.');
        }

        $toolCallId = $toolRequests[0]['value']['toolCallId'] ?? null;
        $toolName = $toolRequests[0]['value']['toolName'] ?? null;
        $input = $toolRequests[0]['value']['input'] ?? [];

        $this->executeClientToolOnce((string) $toolCallId, (string) $toolName, $input);

        $continuationRequest = [
            'threadId' => $request['threadId'] ?? 'thread-test',
            'runId' => 'run-continuation',
            'messages' => $this->transcript,
        ];

        $continuationResponse = ($this->postChat)($continuationRequest);
        $continuationEvents = $this->parseResponse($continuationResponse);

        $repeatToolRequests = AgUiSseParser::customEvents($continuationEvents, 'tool-input-available');
        if ($repeatToolRequests !== []) {
            foreach ($repeatToolRequests as $repeat) {
                $repeatId = $repeat['value']['toolCallId'] ?? '';
                if ($repeatId !== '' && isset($this->executedToolCallIds[$repeatId])) {
                    throw new \RuntimeException(
                        "Duplicate client tool request for already-executed toolCallId [{$repeatId}]."
                    );
                }
            }
        }

        return [
            'initialEvents' => $initialEvents,
            'continuationEvents' => $continuationEvents,
            'executedToolCallIds' => array_keys($this->executedToolCallIds),
            'transcript' => $this->transcript,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    private function assertClientToolStreamShape(array $events): void
    {
        $types = AgUiSseParser::eventTypes($events);

        if (($types[0] ?? null) !== 'RUN_STARTED') {
            throw new \RuntimeException('Expected RUN_STARTED as the first AG-UI event.');
        }

        $toolInputEvents = AgUiSseParser::customEvents($events, 'tool-input-available');
        if (count($toolInputEvents) !== 1) {
            throw new \RuntimeException('Expected exactly one tool-input-available CUSTOM event.');
        }

        $runFinished = array_values(array_filter(
            $events,
            fn (array $event) => ($event['type'] ?? '') === 'RUN_FINISHED',
        ));

        if (($runFinished[0]['finishReason'] ?? null) !== 'tool_calls') {
            throw new \RuntimeException('Expected RUN_FINISHED finishReason tool_calls.');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function executeClientToolOnce(string $toolCallId, string $toolName, array $input): void
    {
        if (isset($this->executedToolCallIds[$toolCallId])) {
            throw new \RuntimeException("Client tool [{$toolCallId}] was already executed.");
        }

        $this->executedToolCallIds[$toolCallId] = true;

        $assistantMessageId = 'assistant-'.$toolCallId;
        $this->transcript[] = [
            'id' => $assistantMessageId,
            'role' => 'assistant',
            'parts' => [
                [
                    'type' => 'tool-call',
                    'id' => $toolCallId,
                    'name' => $toolName,
                    'arguments' => json_encode($input),
                    'state' => 'input-complete',
                ],
                [
                    'type' => 'tool-result',
                    'toolCallId' => $toolCallId,
                    'content' => json_encode(['shown' => true]),
                    'state' => 'complete',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseResponse(TestResponse $response): array
    {
        $response->assertSuccessful();

        return AgUiSseParser::parse($response->streamedContent());
    }

    /**
     * Build a deterministic alert-tool stream sequence for tests.
     *
     * @return array<int, object>
     */
    public static function alertToolCallSequence(
        string $toolCallId = 'call-alert-1',
        string $message = 'hello from test',
    ): array {
        return [
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new TextStart('text-1', 'assistant-msg-1', time()),
            new ToolCallEvent(
                'tool-event-1',
                new ToolCall($toolCallId, 'alert', ['message' => $message]),
                time(),
            ),
        ];
    }
}
