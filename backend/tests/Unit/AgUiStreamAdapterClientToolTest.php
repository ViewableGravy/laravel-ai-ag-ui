<?php

namespace Tests\Unit;

use App\Services\AgUiStreamAdapter;
use App\Tools\AlertTool;
use App\Tools\CalculateTool;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall as ToolCallEvent;
use Tests\TestCase;

class AgUiStreamAdapterClientToolTest extends TestCase
{
    public function test_client_tool_emits_custom_event_and_stops_before_server_execution(): void
    {
        $adapter = AgUiStreamAdapter::factory('thread-1', 'run-1', [
            new CalculateTool,
            new AlertTool,
        ]);

        $events = iterator_to_array($adapter->adapt([
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new TextStart('text-1', 'assistant-msg-1', time()),
            new ToolCallEvent(
                'tool-event-1',
                new ToolCall('call-1', 'alert', ['message' => 'hello']),
                time(),
            ),
        ]), false);

        $this->assertSame('CUSTOM', $events[4]['type'] ?? null);
        $this->assertSame('tool-input-available', $events[4]['name'] ?? null);
        $this->assertSame('call-1', $events[4]['value']['toolCallId'] ?? null);
        $this->assertSame('alert', $events[4]['value']['toolName'] ?? null);
        $this->assertSame(['message' => 'hello'], $events[4]['value']['input'] ?? null);

        $this->assertSame('RUN_FINISHED', $events[5]['type'] ?? null);
        $this->assertSame('tool_calls', $events[5]['finishReason'] ?? null);
        $this->assertCount(6, $events);
    }

    public function test_server_tools_without_is_client_side_do_not_crash_detection(): void
    {
        $adapter = AgUiStreamAdapter::factory('thread-1', 'run-1', [
            new CalculateTool,
        ]);

        $events = iterator_to_array($adapter->adapt([
            new StreamStart('stream-1', 'llamacpp', 'test-model', time()),
            new TextStart('text-1', 'assistant-msg-1', time()),
            new ToolCallEvent(
                'tool-event-1',
                new ToolCall('call-1', 'calculate', ['expression' => '1+1']),
                time(),
            ),
        ]), false);

        $this->assertSame('TOOL_CALL_START', $events[1]['type'] ?? null);
        $this->assertNotContains('CUSTOM', array_column($events, 'type'));
    }
}
