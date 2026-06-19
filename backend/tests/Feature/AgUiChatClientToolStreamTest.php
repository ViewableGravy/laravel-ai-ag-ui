<?php

namespace Tests\Feature;

use App\Agents\ChatAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Messages\ToolResultMessage;
use Tests\Support\AgUiSseParser;
use Tests\Support\FakeAgUiClient;
use Tests\Support\RegistersFakeAgentGateway;
use Tests\Support\StreamingFakeTextGateway;
use Tests\TestCase;

class AgUiChatClientToolStreamTest extends TestCase
{
    use RefreshDatabase;
    use RegistersFakeAgentGateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    public function test_initial_client_tool_stream_emits_expected_ag_ui_shape(): void
    {
        $this->registerFakeAgentGateway(
            ChatAgent::class,
            new StreamingFakeTextGateway([
                FakeAgUiClient::alertToolCallSequence(),
            ]),
        );

        $response = $this->postJson('/api/ag-ui/chat', [
            'threadId' => 'thread-alert-1',
            'runId' => 'run-1',
            'messages' => [
                ['id' => '1', 'role' => 'user', 'content' => 'Show an alert'],
            ],
        ]);

        $events = AgUiSseParser::parse($response->streamedContent());

        $this->assertSame('RUN_STARTED', $events[0]['type'] ?? null);
        $this->assertSame('TOOL_CALL_START', $events[2]['type'] ?? null);
        $this->assertSame('TOOL_CALL_ARGS', $events[3]['type'] ?? null);
        $this->assertSame('TOOL_CALL_END', $events[4]['type'] ?? null);

        $custom = AgUiSseParser::customEvents($events, 'tool-input-available');
        $this->assertCount(1, $custom);
        $this->assertSame('call-alert-1', $custom[0]['value']['toolCallId'] ?? null);
        $this->assertSame('alert', $custom[0]['value']['toolName'] ?? null);

        $finished = array_values(array_filter(
            $events,
            fn (array $event) => ($event['type'] ?? '') === 'RUN_FINISHED',
        ));
        $this->assertSame('tool_calls', $finished[0]['finishReason'] ?? null);
        $this->assertCount(7, $events);
    }

    public function test_fake_ag_ui_client_does_not_reexecute_client_tool_on_continuation(): void
    {
        $this->registerFakeAgentGateway(
            ChatAgent::class,
            new StreamingFakeTextGateway([
                FakeAgUiClient::alertToolCallSequence(),
                'Alert shown successfully.',
            ]),
        );

        $client = new FakeAgUiClient(
            fn (array $payload) => $this->postJson('/api/ag-ui/chat', $payload),
        );

        $result = $client->runClientToolRoundTrip([
            'threadId' => 'thread-alert-2',
            'runId' => 'run-1',
            'messages' => [
                ['id' => '1', 'role' => 'user', 'content' => 'Show an alert'],
            ],
        ]);

        $this->assertSame(['call-alert-1'], $result['executedToolCallIds']);
        $this->assertSame([], AgUiSseParser::customEvents($result['continuationEvents'], 'tool-input-available'));

        $continuationTypes = AgUiSseParser::eventTypes($result['continuationEvents']);
        $this->assertContains('TEXT_MESSAGE_CONTENT', $continuationTypes);
        $this->assertContains('RUN_FINISHED', $continuationTypes);

        ChatAgent::assertPrompted(
            fn ($prompt) => $prompt->prompt === 'Continue using the completed client-side tool result above.'
        );
    }

    public function test_continuation_rebuild_includes_tool_result_from_assistant_parts(): void
    {
        $this->registerFakeAgentGateway(
            ChatAgent::class,
            new StreamingFakeTextGateway([
                FakeAgUiClient::alertToolCallSequence('call-ui-1'),
                'Done.',
            ]),
        );

        $client = new FakeAgUiClient(
            fn (array $payload) => $this->postJson('/api/ag-ui/chat', $payload),
        );

        $client->runClientToolRoundTrip([
            'threadId' => 'thread-alert-3',
            'runId' => 'run-1',
            'messages' => [
                ['id' => '1', 'role' => 'user', 'content' => 'Show an alert'],
            ],
        ]);

        ChatAgent::assertPrompted(function ($prompt) {
            if ($prompt->prompt !== 'Continue using the completed client-side tool result above.') {
                return false;
            }

            $messages = iterator_to_array($prompt->agent->messages());
            $toolResults = array_values(array_filter(
                $messages,
                fn ($message) => $message instanceof ToolResultMessage,
            ));

            return count($toolResults) === 1;
        });
    }
}
