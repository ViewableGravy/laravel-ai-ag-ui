<?php

namespace Tests\Unit;

use App\Agents\ChatAgent;
use App\Ai\LlamaCppProvider;
use Laravel\Ai\Ai;
use Laravel\Ai\Enums\Lab;
use Tests\TestCase;

class ChatAgentConfigurationTest extends TestCase
{
    public function test_llamacpp_disables_thinking_and_enables_parallel_tool_calls(): void
    {
        $agent = ChatAgent::factory();

        $this->assertSame([
            'parallel_tool_calls' => true,
            'thinking_budget_tokens' => 0,
            'chat_template_kwargs' => [
                'enable_thinking' => false,
            ],
        ], $agent->providerOptions('llamacpp'));
        $this->assertSame([], $agent->providerOptions(Lab::OpenRouter));
        $this->assertSame(5000, $agent->maxTokens());
        $this->assertSame(20, $agent->maxSteps());
    }

    public function test_instructions_allow_multiple_tool_rounds_and_require_one_final_summary(): void
    {
        $instructions = ChatAgent::factory()->instructions();

        $this->assertStringContainsString('as many tool-calling rounds as needed', $instructions);
        $this->assertStringContainsString('call all independent tools together', $instructions);
        $this->assertStringContainsString('emit only tool calls', $instructions);
        $this->assertStringContainsString('TOOL_ROUND_CONTROL', $instructions);
        $this->assertStringContainsString('exactly the final sentence supplied', $instructions);
        $this->assertStringContainsString('without mentioning', $instructions);
        $this->assertStringNotContainsString('__FINAL_TEXT__', $instructions);
        $this->assertStringNotContainsString('I have finished the task', $instructions);
        $this->assertStringNotContainsString('<output_format>', $instructions);
    }

    public function test_llamacpp_resolves_to_ornith_without_using_the_deepseek_provider(): void
    {
        $provider = Ai::textProviderFor(ChatAgent::factory(), 'llamacpp');

        $this->assertInstanceOf(LlamaCppProvider::class, $provider);
        $this->assertSame('llamacpp', $provider->driver());
        $this->assertSame('Ornith-35B', $provider->defaultTextModel());
    }
}
