<?php

namespace Tests\Feature;

use App\Agents\ChatAgent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Tests\TestCase;

class AgUiChatControllerConversationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    public function test_follow_up_request_uses_latest_user_prompt_with_remembered_thread(): void
    {
        $store = app(ConversationStore::class);
        $threadId = 'thread-multi-turn';

        \Illuminate\Support\Facades\DB::table(
            config('ai.conversations.tables.conversations', 'agent_conversations')
        )->insert([
            'id' => $threadId,
            'user_id' => null,
            'title' => 'Seeded chat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $seedPrompt = new AgentPrompt(
            ChatAgent::factory(),
            'Hello',
            collect(),
            Ai::textProviderFor(ChatAgent::factory()),
            'test-model',
            60,
        );

        $store->storeUserMessage($threadId, null, $seedPrompt);
        $store->storeAssistantMessage(
            $threadId,
            null,
            $seedPrompt,
            new AgentResponse('stored-id', 'First reply', new Usage, new Meta('test', 'test-model')),
        );

        ChatAgent::fake(['Second reply']);

        $this->postJson('/api/ag-ui/chat', [
            'threadId' => $threadId,
            'runId' => 'run-2',
            'messages' => [
                ['id' => '1', 'role' => 'user', 'content' => 'Hello'],
                ['id' => '2', 'role' => 'assistant', 'content' => 'First reply'],
                ['id' => '3', 'role' => 'user', 'content' => 'What was my first message?'],
            ],
        ])->assertSuccessful();

        ChatAgent::assertPrompted(fn ($prompt) => $prompt->prompt === 'What was my first message?');

        $agent = ChatAgent::factory()->continue($threadId, new \App\Support\AnonymousConversationParticipant);
        $remembered = iterator_to_array($agent->messages());

        $this->assertCount(2, $remembered);
        $this->assertSame('Hello', $remembered[0]->content);
    }

    public function test_client_tool_continuation_uses_synthetic_follow_up_prompt(): void
    {
        ChatAgent::fake(['Done']);

        $this->postJson('/api/ag-ui/chat', [
            'threadId' => 'thread-continuation',
            'runId' => 'run-1',
            'messages' => [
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
            ],
        ])->assertSuccessful();

        ChatAgent::assertPrompted(
            fn ($prompt) => $prompt->prompt === 'Continue using the completed client-side tool result above.'
        );
    }
}
