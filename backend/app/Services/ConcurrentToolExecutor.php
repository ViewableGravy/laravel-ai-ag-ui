<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;

class ConcurrentToolExecutor
{
    /** @var array<string, mixed>|null */
    private ?array $telemetry = null;

    public function __construct(private ?Closure $runner = null) {}

    /**
     * Execute a tool batch concurrently while preserving its original order.
     *
     * @param  array<int, array{tool: Tool, arguments: array<string, mixed>}>  $jobs
     * @return array<int, string>
     */
    public function run(array $jobs): array
    {
        $tasks = [];
        $batchStartedAt = microtime(true);

        foreach ($jobs as $job) {
            $tool = $job['tool'];
            $arguments = $job['arguments'];
            $toolName = ToolNameResolver::resolve($tool);

            // Build each worker as a standalone closure. Nested arrow closures
            // are not reconstructed correctly by laravel/serializable-closure.
            $tasks[] = static function () use ($tool, $arguments, $toolName): array {
                $startedAt = microtime(true);
                $result = (string) $tool->handle(new Request($arguments));
                $finishedAt = microtime(true);

                return [
                    'tool' => $toolName,
                    'pid' => getmypid(),
                    'started_at' => $startedAt,
                    'finished_at' => $finishedAt,
                    'duration_ms' => round(($finishedAt - $startedAt) * 1000, 2),
                    'result' => $result,
                ];
            };
        }

        if (count($tasks) < 2) {
            $executions = array_map(fn (Closure $task): array => $task(), $tasks);
        } else {
            $runner = $this->runner ?? fn (array $tasks): array => Concurrency::run($tasks);
            $executions = array_values($runner($tasks));
        }

        $this->telemetry = $this->buildTelemetry($executions, $batchStartedAt, microtime(true));

        if (count($jobs) >= 2) {
            Log::info('Concurrent tool batch completed', $this->telemetry);
        }

        return array_column($executions, 'result');
    }

    /**
     * Timing evidence for the most recently executed batch.
     *
     * @return array<string, mixed>|null
     */
    public function telemetry(): ?array
    {
        return $this->telemetry;
    }

    /**
     * @param  array<int, array<string, mixed>>  $executions
     * @return array<string, mixed>
     */
    private function buildTelemetry(array $executions, float $batchStartedAt, float $batchFinishedAt): array
    {
        if ($executions === []) {
            return [
                'concurrent' => false,
                'tool_count' => 0,
                'batch_wall_ms' => 0,
                'serial_tool_ms' => 0,
                'overlap_ms' => 0,
                'workers' => [],
            ];
        }

        $firstWorkerStart = min(array_column($executions, 'started_at'));
        $lastWorkerFinish = max(array_column($executions, 'finished_at'));
        $serialToolMs = array_sum(array_column($executions, 'duration_ms'));
        $workerWindowMs = ($lastWorkerFinish - $firstWorkerStart) * 1000;
        $overlapMs = max(0, $serialToolMs - $workerWindowMs);

        $workers = array_map(fn (array $execution): array => [
            'tool' => $execution['tool'],
            'pid' => $execution['pid'],
            'started_offset_ms' => round(($execution['started_at'] - $firstWorkerStart) * 1000, 2),
            'finished_offset_ms' => round(($execution['finished_at'] - $firstWorkerStart) * 1000, 2),
            'duration_ms' => $execution['duration_ms'],
        ], $executions);

        return [
            'concurrent' => count($executions) > 1 && $overlapMs >= 1,
            'tool_count' => count($executions),
            'batch_wall_ms' => round(($batchFinishedAt - $batchStartedAt) * 1000, 2),
            'serial_tool_ms' => round($serialToolMs, 2),
            'overlap_ms' => round($overlapMs, 2),
            'workers' => $workers,
        ];
    }
}
