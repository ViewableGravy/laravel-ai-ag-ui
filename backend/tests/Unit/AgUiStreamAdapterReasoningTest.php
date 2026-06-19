<?php

namespace Tests\Unit;

use App\Services\AgUiEventTransformer;
use App\Services\AgUiStreamAdapter;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextStart;
use Tests\TestCase;

class AgUiStreamAdapterReasoningTest extends TestCase
{
    public function test_reasoning_events_map_to_ag_ui_and_close_before_text(): void
    {
        $adapter = AgUiStreamAdapter::factory('thread-1', 'run-1');

        $events = iterator_to_array($adapter->adapt([
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new ReasoningStart('rs-1', 'reasoning-1', time()),
            new ReasoningDelta('rd-1', 'reasoning-1', 'Thinking...', time()),
            new ReasoningEnd('re-1', 'reasoning-1', time()),
            new TextStart('text-1', 'assistant-msg-1', time()),
            new TextDelta('td-1', 'assistant-msg-1', 'Hello', time()),
            new StreamEnd('se-1', 'stop', new \Laravel\Ai\Responses\Data\Usage, time()),
        ]));

        $types = array_column($events, 'type');

        $this->assertSame([
            'RUN_STARTED',
            'REASONING_START',
            'REASONING_MESSAGE_START',
            'REASONING_MESSAGE_CONTENT',
            'REASONING_MESSAGE_END',
            'REASONING_END',
            'TEXT_MESSAGE_START',
            'TEXT_MESSAGE_CONTENT',
            'RUN_FINISHED',
        ], $types);

        $this->assertSame('reasoning-1', $events[1]['messageId'] ?? null);
        $this->assertSame('Thinking...', $events[3]['delta'] ?? null);
    }

    public function test_reasoning_delta_without_explicit_start_still_streams_content(): void
    {
        $adapter = AgUiStreamAdapter::factory('thread-1', 'run-1');

        $events = iterator_to_array($adapter->adapt([
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new ReasoningDelta('rd-1', 'reasoning-2', 'Only delta', time()),
            new StreamEnd('se-1', 'stop', new \Laravel\Ai\Responses\Data\Usage, time()),
        ]));

        $types = array_column($events, 'type');

        $this->assertContains('REASONING_MESSAGE_CONTENT', $types);
        $this->assertContains('REASONING_MESSAGE_END', $types);
        $this->assertContains('REASONING_END', $types);
    }
}
