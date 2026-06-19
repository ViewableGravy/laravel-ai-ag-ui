<?php

namespace Tests\Unit;

use App\Agents\ChatAgent;
use App\Support\AnonymousConversationParticipant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Ai;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Tests\TestCase;

class ChatAgentConversationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    public function test_continuation_messages_replace_remembered_history(): void
    {
        $store = app(ConversationStore::class);
        $threadId = $store->storeConversation(null, 'Existing chat');

        $prompt = new AgentPrompt(
            ChatAgent::factory(),
            'Stored prompt',
            collect(),
            Ai::textProviderFor(ChatAgent::factory()),
            'test-model',
            60,
        );

        $store->storeUserMessage($threadId, null, $prompt);
        $store->storeAssistantMessage(
            $threadId,
            null,
            $prompt,
            new AgentResponse('stored-id', 'Stored reply', new Usage, new Meta('test', 'test-model')),
        );

        $continuation = [
            new Message('user', 'Frontend only'),
            new AssistantMessage('Calling alert'),
            new ToolResultMessage(collect()),
        ];

        $agent = ChatAgent::factory([], $continuation)
            ->continue($threadId, new AnonymousConversationParticipant);

        $messages = iterator_to_array($agent->messages());

        $this->assertCount(3, $messages);
        $this->assertSame('Frontend only', $messages[0]->content);
        $this->assertNotSame('Stored prompt', $messages[0]->content ?? null);
    }

    public function test_continue_loads_prior_turns_from_database(): void
    {
        $store = app(ConversationStore::class);
        $threadId = $store->storeConversation(null, 'Multi-turn chat');

        $prompt = new AgentPrompt(
            ChatAgent::factory(),
            'First question',
            collect(),
            Ai::textProviderFor(ChatAgent::factory()),
            'test-model',
            60,
        );

        $store->storeUserMessage($threadId, null, $prompt);
        $store->storeAssistantMessage(
            $threadId,
            null,
            $prompt,
            new AgentResponse('stored-id', 'First answer', new Usage, new Meta('test', 'test-model')),
        );

        $agent = ChatAgent::factory()
            ->continue($threadId, new AnonymousConversationParticipant);

        $messages = iterator_to_array($agent->messages());

        $this->assertCount(2, $messages);
        $this->assertSame('user', $messages[0]->role->value);
        $this->assertSame('First question', $messages[0]->content);
        $this->assertSame('First answer', $messages[1]->content);
    }
}
