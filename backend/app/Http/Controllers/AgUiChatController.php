<?php

namespace App\Http\Controllers;

use App\Agents\ChatAgent;
use App\Services\AgUiEncoder;
use App\Services\AgUiEventTransformer;
use App\Services\AgUiStreamAdapter;
use App\Support\AnonymousConversationParticipant;
use App\Tools\AlertTool;
use App\Tools\CalculateTool;
use App\Tools\GetTimeTool;
use App\Tools\GetWeatherTool;
use App\Tools\LookupCustomerTool;
use App\Tools\LookupOrderTool;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AgUiChatController
{
    public function __invoke(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $body = $request->json()->all();
        $threadId = $body['threadId'] ?? Str::uuid()->toString();
        $runId = $body['runId'] ?? Str::uuid()->toString();
        $messages = $body['messages'] ?? [];
        $tools = $body['tools'] ?? [];

        $continuationMessages = AgUiEventTransformer::extractClientToolContinuationMessages($messages);
        $userMessage = $continuationMessages === []
            ? AgUiEventTransformer::extractLatestUserMessage($messages)
            : 'Continue using the completed client-side tool result above.';

        // Build tool instances
        $toolInstances = $this->buildTools($tools);

        // Resume the AG-UI thread so prior turns load from the conversation store.
        $this->ensureConversationExists($threadId);
        $participant = new AnonymousConversationParticipant;

        // Create agent
        $agent = ChatAgent::factory($toolInstances, $continuationMessages)
            ->continue($threadId, $participant);

        // Adapt the agent's stream response to AG-UI events.
        $adapter = AgUiStreamAdapter::factory($threadId, $runId, $toolInstances);

        try {
            $events = $adapter->adapt(
                $agent->stream(
                    $userMessage,
                    provider: 'llamacpp',
                    model: config('ai.providers.llamacpp.models.text.default', 'Ornith-35B'),
                )
            );
        } catch (\Exception $e) {
            // Wrap the error so we can still use AgUiEncoder::streamedResponse
            $events = [AgUiEncoder::errorEvent($e->getMessage())];
        }

        return AgUiEncoder::streamedResponse($events);
    }

    /**
     * @return \Laravel\Ai\Contracts\Tool[]
     */
    private function buildTools(array $tools = []): array
    {
        return [
            new GetWeatherTool,
            new GetTimeTool,
            new CalculateTool,
            new LookupCustomerTool,
            new LookupOrderTool,
            new AlertTool,
        ];
    }

    private function ensureConversationExists(string $threadId): void
    {
        $table = config('ai.conversations.tables.conversations', 'agent_conversations');

        if (DB::table($table)->where('id', $threadId)->exists()) {
            return;
        }

        DB::table($table)->insert([
            'id' => $threadId,
            'user_id' => null,
            'title' => 'AG-UI Chat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
