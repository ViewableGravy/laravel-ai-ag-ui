<?php

namespace App\Ai;

use App\Services\ConcurrentToolExecutor;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Exceptions\NoSuchToolException;
use Laravel\Ai\Gateway\TextGenerationLoop;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Laravel AI's native loop executes a model-returned tool batch serially.
 * Keep its multi-step and streaming behaviour, replacing only that batch
 * execution with Laravel Concurrency for independent application tools.
 */
class ConcurrentTextGenerationLoop extends TextGenerationLoop
{
    /**
     * @param  ToolCall[]  $toolCalls
     * @param  Tool[]  $tools
     * @return ToolResult[]
     */
    protected function executeToolCalls(array $toolCalls, array $tools): array
    {
        $jobs = [];

        foreach ($toolCalls as $toolCall) {
            $tool = $this->findTool($toolCall->name, $tools);

            if ($tool === null) {
                throw new NoSuchToolException($toolCall->name);
            }

            $jobs[] = ['tool' => $tool, 'arguments' => $toolCall->arguments];
        }

        $this->initializeToolCallbacks();

        foreach ($jobs as $job) {
            call_user_func($this->invokingToolCallback, $job['tool'], $job['arguments']);
        }

        $results = app(ConcurrentToolExecutor::class)->run($jobs);

        return array_map(function (ToolCall $toolCall, int $index) use ($jobs, $results): ToolResult {
            $tool = $jobs[$index]['tool'];
            $arguments = $jobs[$index]['arguments'];
            $result = $results[$index];

            call_user_func($this->toolInvokedCallback, $tool, $arguments, $result);

            return new ToolResult(
                $toolCall->id,
                $toolCall->name,
                $toolCall->arguments,
                $result,
                $toolCall->resultId,
            );
        }, $toolCalls, array_keys($toolCalls));
    }
}
