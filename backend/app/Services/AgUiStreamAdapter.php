<?php

namespace App\Services;

use Illuminate\Support\Str;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;

class AgUiStreamAdapter
{
    private function __construct(
        private string $threadId,
        private string $runId,
    ) {}

    public static function factory(string $threadId, string $runId): self
    {
        return new self($threadId, $runId);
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

                case TextStart::class:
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
                    $tc = $event->toolCall;
                    yield AgUiEncoder::toolCallStartEvent($tc->id, $tc->name, $textMessageId);
                    yield AgUiEncoder::toolCallArgsEvent($tc->id, json_encode($tc->arguments));
                    yield AgUiEncoder::toolCallEndEvent($tc->id);
                    break;

                case ToolResult::class:
                    $tr = $event->toolResult;
                    yield AgUiEncoder::toolCallResultEvent($tr->id, $tr->result);
                    break;

                case StreamEnd::class:
                    yield AgUiEncoder::runFinishedEvent($this->threadId, $this->runId);
                    break;

                case Error::class:
                    yield AgUiEncoder::errorEvent($event->message);
                    break;
            }
        }
    }
}
