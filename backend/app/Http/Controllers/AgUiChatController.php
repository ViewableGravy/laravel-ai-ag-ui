<?php

namespace App\Http\Controllers;

use App\Agents\ChatAgent;
use App\Services\AgUiEncoder;
use App\Services\AgUiEventTransformer;
use App\Services\AgUiStreamAdapter;
use App\Tools\CalculateTool;
use App\Tools\GetTimeTool;
use App\Tools\GetWeatherTool;
use Illuminate\Http\Request;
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

        $userMessage = AgUiEventTransformer::extractLatestUserMessage($messages);

        // Build tool instances
        $toolInstances = $this->buildTools($tools);

        // Create agent
        $agent = ChatAgent::factory($toolInstances);

        // Adapt the agent's stream response to AG-UI events
        $adapter = AgUiStreamAdapter::factory($threadId, $runId);

        try {
            $events = $adapter->adapt(
                $agent->stream(
                    $userMessage,
                    provider: 'llamacpp',
                    model: 'Qwen3.6-35B-A3B',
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
    private function buildTools(): array
    {
        return [
            new GetWeatherTool,
            new GetTimeTool,
            new CalculateTool,
        ];
    }
}
