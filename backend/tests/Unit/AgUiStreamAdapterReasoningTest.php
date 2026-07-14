<?php

namespace Tests\Unit;

use App\Services\AgUiEventTransformer;
use App\Services\AgUiStreamAdapter;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\ReasoningEnd;
use Laravel\Ai\Streaming\Events\ReasoningStart;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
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
        ]), false);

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
        ]), false);

        $types = array_column($events, 'type');

        $this->assertContains('REASONING_MESSAGE_CONTENT', $types);
        $this->assertContains('REASONING_MESSAGE_END', $types);
        $this->assertContains('REASONING_END', $types);
    }

    public function test_internal_follow_up_steps_do_not_restart_the_ag_ui_run(): void
    {
        $adapter = AgUiStreamAdapter::factory('thread-1', 'run-1');

        $events = iterator_to_array($adapter->adapt([
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new StreamStart('stream-2', 'llamacpp', 'test-model', time()),
            new TextStart('text-1', 'assistant-msg-1', time()),
            new TextDelta('delta-1', 'assistant-msg-1', 'Done', time()),
            new TextEnd('text-end-1', 'assistant-msg-1', time()),
            new StreamEnd('stream-end-1', 'stop', new \Laravel\Ai\Responses\Data\Usage, time()),
        ]), false);

        $types = array_column($events, 'type');

        $this->assertSame(1, count(array_filter($types, fn ($type) => $type === 'RUN_STARTED')));
        $this->assertContains('TEXT_MESSAGE_CONTENT', $types);
        $this->assertSame('RUN_FINISHED', $types[array_key_last($types)]);
    }

    public function test_tool_runs_discard_model_commentary_and_emit_one_canonical_summary(): void
    {
        $adapter = AgUiStreamAdapter::factory('thread-1', 'run-1');

        $events = iterator_to_array($adapter->adapt([
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new TextStart('text-1', 'assistant-msg-1', time()),
            new TextDelta('delta-1', 'assistant-msg-1', 'I will run a tool.', time()),
            new TextEnd('text-end-1', 'assistant-msg-1', time()),
            new ToolCallEvent(
                'tool-event-1',
                new ToolCall('call-1', 'GetTimeTool', ['timezone' => 'UTC']),
                time(),
            ),
            new TextStart('text-2', 'assistant-msg-2', time()),
            new TextDelta('delta-2', 'assistant-msg-2', 'The current time is 12:00.', time()),
            new TextEnd('text-end-2', 'assistant-msg-2', time()),
            new StreamEnd('stream-end-1', 'stop', new Usage, time()),
        ]), false);

        $text = implode('', array_column(array_filter(
            $events,
            fn (array $event): bool => $event['type'] === 'TEXT_MESSAGE_CONTENT',
        ), 'delta'));

        $this->assertSame('I ran 1 tool calls. Done.', $text);
        $this->assertSame(1, count(array_filter(
            $events,
            fn (array $event): bool => $event['type'] === 'TEXT_MESSAGE_START',
        )));
    }
}
