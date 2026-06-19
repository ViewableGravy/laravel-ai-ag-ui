<?php

namespace Tests\Unit;

use App\Services\AgUiEventTransformer;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Tests\TestCase;

class AgUiEventTransformerClientToolTest extends TestCase
{
    public function test_tool_result_continuation_rebuilds_conversation_history(): void
    {
        $messages = [
            ['id' => '1', 'role' => 'user', 'content' => 'Show an alert'],
            [
                'id' => '2',
                'role' => 'assistant',
                'parts' => [
                    [
                        'type' => 'tool-call',
                        'id' => 'call-1',
                        'name' => 'alert',
                        'arguments' => '{"message":"hi"}',
                    ],
                ],
            ],
            [
                'id' => '3',
                'role' => 'tool',
                'toolCallId' => 'call-1',
                'content' => '{"shown":true}',
            ],
        ];

        $continuation = AgUiEventTransformer::extractClientToolContinuationMessages($messages);

        $this->assertCount(3, $continuation);
        $this->assertInstanceOf(Message::class, $continuation[0]);
        $this->assertSame('user', $continuation[0]->role->value);
        $this->assertSame('Show an alert', $continuation[0]->content);
        $this->assertInstanceOf(AssistantMessage::class, $continuation[1]);
        $this->assertInstanceOf(ToolResultMessage::class, $continuation[2]);
    }

    public function test_ui_message_tool_result_parts_are_included_in_continuation_history(): void
    {
        $messages = [
            ['id' => '1', 'role' => 'user', 'parts' => [['type' => 'text', 'content' => 'Show an alert']]],
            [
                'id' => '2',
                'role' => 'assistant',
                'parts' => [
                    [
                        'type' => 'tool-call',
                        'id' => 'call-1',
                        'name' => 'alert',
                        'arguments' => '{"message":"hi"}',
                        'state' => 'input-complete',
                    ],
                    [
                        'type' => 'tool-result',
                        'toolCallId' => 'call-1',
                        'content' => '{"shown":true}',
                        'state' => 'complete',
                    ],
                ],
            ],
        ];

        $continuation = AgUiEventTransformer::extractClientToolContinuationMessages($messages);

        $this->assertCount(3, $continuation);
        $this->assertInstanceOf(AssistantMessage::class, $continuation[1]);
        $this->assertInstanceOf(ToolResultMessage::class, $continuation[2]);
    }

    public function test_fresh_user_message_does_not_trigger_continuation_mode(): void
    {
        $messages = [
            ['id' => '1', 'role' => 'user', 'content' => 'Hello'],
        ];

        $this->assertSame([], AgUiEventTransformer::extractClientToolContinuationMessages($messages));
        $this->assertSame('Hello', AgUiEventTransformer::extractLatestUserMessage($messages));
    }

    public function test_latest_user_message_ignores_earlier_turns(): void
    {
        $messages = [
            ['id' => '1', 'role' => 'user', 'content' => 'Hello'],
            ['id' => '2', 'role' => 'assistant', 'content' => 'Hi there'],
            ['id' => '3', 'role' => 'user', 'content' => 'Summarize our chat'],
        ];

        $this->assertSame([], AgUiEventTransformer::extractClientToolContinuationMessages($messages));
        $this->assertSame('Summarize our chat', AgUiEventTransformer::extractLatestUserMessage($messages));
    }
}
