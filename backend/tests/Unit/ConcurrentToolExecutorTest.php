<?php

namespace Tests\Unit;

use App\Services\ConcurrentToolExecutor;
use App\Tools\LookupCustomerTool;
use App\Tools\LookupOrderTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class ConcurrentToolExecutorTest extends TestCase
{
    public function test_multiple_tools_are_submitted_as_one_batch_in_original_order(): void
    {
        $submittedTasks = 0;
        $executor = new ConcurrentToolExecutor(function (array $tasks) use (&$submittedTasks): array {
            $submittedTasks = count($tasks);

            return array_reverse(array_map(fn ($task) => $task(), array_reverse($tasks)));
        });

        $results = $executor->run([
            ['tool' => new ExecutorTestTool('first'), 'arguments' => ['value' => 'A']],
            ['tool' => new ExecutorTestTool('second'), 'arguments' => ['value' => 'B']],
        ]);

        $this->assertSame(2, $submittedTasks);
        $this->assertSame(['first:A', 'second:B'], $results);
    }

    public function test_a_single_tool_avoids_process_concurrency_overhead(): void
    {
        $runnerCalled = false;
        $executor = new ConcurrentToolExecutor(function () use (&$runnerCalled): array {
            $runnerCalled = true;

            return [];
        });

        $results = $executor->run([
            ['tool' => new ExecutorTestTool('only'), 'arguments' => ['value' => 'A']],
        ]);

        $this->assertFalse($runnerCalled);
        $this->assertSame(['only:A'], $results);
    }

    public function test_default_process_runner_can_serialize_tool_workers(): void
    {
        $executor = new ConcurrentToolExecutor;
        $results = $executor->run([
            ['tool' => new LookupCustomerTool, 'arguments' => ['customer_id' => 'CUST-1']],
            ['tool' => new LookupOrderTool, 'arguments' => ['order_id' => 'ORD-1']],
        ]);

        $this->assertCount(2, $results);
        $this->assertSame('CUST-1', json_decode($results[0], true, flags: JSON_THROW_ON_ERROR)['customer_id']);
        $this->assertSame('ORD-1', json_decode($results[1], true, flags: JSON_THROW_ON_ERROR)['order_id']);
        $this->assertTrue($executor->telemetry()['concurrent']);
        $this->assertGreaterThan(200, $executor->telemetry()['overlap_ms']);
        $this->assertCount(2, array_unique(array_column($executor->telemetry()['workers'], 'pid')));
    }
}

class ExecutorTestTool implements Tool
{
    public function __construct(private string $name) {}

    public function description(): string
    {
        return 'Test tool';
    }

    public function handle(Request $request): string
    {
        return $this->name.':'.$request['value'];
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
