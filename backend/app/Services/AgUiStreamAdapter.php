<?php

namespace App\Services;

use Illuminate\Support\Str;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;

class AgUiStreamAdapter
{
    /**
     * @param array<int, object> $toolInstances Tool instances available to the agent.
     */
    private function __construct(
        private string $threadId,
        private string $runId,
        array $toolInstances = [],
    ) {
        $this->clientToolNames = $this->detectClientToolNames($toolInstances);
    }

    /**
     * @var array<string, true>
     */
    private array $clientToolNames = [];

    private ?string $activeReasoningMessageId = null;

    /**
     * @param array<int, object> $toolInstances
     */
    public static function factory(string $threadId, string $runId, array $toolInstances = []): self
    {
        return new self($threadId, $runId, $toolInstances);
    }

    /**
     * Adapt a laravel/ai stream response to AG-UI events.
     */
    public function adapt(iterable $streamResponse): \Generator
    {
        $textMessageId = Str::uuid()->toString();

        foreach ($streamResponse as $event) {
            switch ($event::class) {
                case StreamStart::class:
                    yield AgUiEncoder::runStartedEvent($this->threadId, $this->runId);
                    break;

                case ReasoningStart::class:
                    $this->activeReasoningMessageId = $event->reasoningId;
                    yield AgUiEncoder::reasoningStartEvent($event->reasoningId);
                    yield AgUiEncoder::reasoningMessageStartEvent($event->reasoningId);
                    break;

                case ReasoningDelta::class:
                    if ($this->activeReasoningMessageId === null) {
                        $this->activeReasoningMessageId = $event->reasoningId;
                        yield AgUiEncoder::reasoningStartEvent($event->reasoningId);
                        yield AgUiEncoder::reasoningMessageStartEvent($event->reasoningId);
                    }
                    yield AgUiEncoder::reasoningMessageContentEvent(
                        $event->reasoningId,
                        $event->delta,
                    );
                    break;

                case ReasoningEnd::class:
                    foreach ($this->closeReasoningLifecycle($event->reasoningId) as $reasoningEvent) {
                        yield $reasoningEvent;
                    }
                    break;

                case TextStart::class:
                    foreach ($this->closeReasoningLifecycle() as $reasoningEvent) {
                        yield $reasoningEvent;
                    }
                    $textMessageId = $event->messageId ?? Str::uuid()->toString();
                    yield AgUiEncoder::textMessageStartEvent($textMessageId);
                    break;

                case TextDelta::class:
                    yield AgUiEncoder::textMessageContentEvent(
                        $event->messageId ?? $textMessageId,
                        $event->delta,
                    );
                    break;

                case TextEnd::class:
                    yield AgUiEncoder::textMessageEndEvent($event->messageId ?? $textMessageId);
                    break;

                case ToolCall::class:
                    foreach ($this->closeReasoningLifecycle() as $reasoningEvent) {
                        yield $reasoningEvent;
                    }
                    $tc = $event->toolCall;
                    $isClientTool = $this->isClientToolName($tc->name ?? '');

                    yield AgUiEncoder::toolCallStartEvent($tc->id, $tc->name, $textMessageId);
                    yield AgUiEncoder::toolCallArgsEvent($tc->id, json_encode($tc->arguments));
                    yield AgUiEncoder::toolCallEndEvent($tc->id);

                    // Client-side tools: notify TanStack AI's .client()
                    // handler, then stop before Laravel AI can execute it.
                    if ($isClientTool) {
                        yield AgUiEncoder::customEvent('tool-input-available', [
                            'toolCallId' => $tc->id,
                            'toolName' => $tc->name,
                            'input' => $tc->arguments,
                        ]);
                        yield AgUiEncoder::runFinishedEvent(
                            $this->threadId,
                            $this->runId,
                            'tool_calls',
                        );
                        return; // stop the generator
                    }
                    break;

                case ToolResult::class:
                    $tr = $event->toolResult;
                    // Skip result for client-side tools – the client
                    // executes its own .client() handler and produces
                    // the result locally.
                    if ($this->isClientToolName($tr->name ?? '')) {
                        break;
                    }
                    yield AgUiEncoder::toolCallResultEvent($tr->id, $tr->result);
                    break;

                case StreamEnd::class:
                    foreach ($this->closeReasoningLifecycle() as $reasoningEvent) {
                        yield $reasoningEvent;
                    }
                    yield AgUiEncoder::runFinishedEvent($this->threadId, $this->runId);
                    break;

                case Error::class:
                    yield AgUiEncoder::errorEvent($event->message);
                    break;
            }
        }
    }

    /**
     * @param array<int, object> $toolInstances
     *
     * @return array<string, true>
     */
    private function detectClientToolNames(array $toolInstances): array
    {
        $clientToolNames = [];

        foreach ($toolInstances as $tool) {
            if (! is_object($tool) || ! method_exists($tool, 'isClientSide') || ! $tool->isClientSide()) {
                continue;
            }

            $name = method_exists($tool, 'name') ? $tool->name() : null;
            if (is_string($name) && $name !== '') {
                $clientToolNames[$name] = true;
            }
        }

        return $clientToolNames;
    }

    private function isClientToolName(string $toolName): bool
    {
        return isset($this->clientToolNames[$toolName]);
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    private function closeReasoningLifecycle(?string $reasoningId = null): \Generator
    {
        $messageId = $reasoningId ?? $this->activeReasoningMessageId;
        if ($messageId === null) {
            return;
        }

        yield AgUiEncoder::reasoningMessageEndEvent($messageId);
        yield AgUiEncoder::reasoningEndEvent($messageId);
        $this->activeReasoningMessageId = null;
    }
}
