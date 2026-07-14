<?php

namespace App\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

class ChatAgent implements Agent, HasTools, Conversational, HasProviderOptions
{
    use Promptable;
    use RemembersConversations {
        messages as rememberedMessages;
    }

    /**
     * @param \Laravel\Ai\Contracts\Tool[] $tools
     * @param Message[] $messages
     */
    private function __construct(
        protected array $tools = [],
        protected array $messages = [],
    ) {}

    public static function factory(array $tools = [], array $messages = []): self
    {
        return new self($tools, $messages);
    }

    public function withTools(array $tools): static
    {
        $this->tools = $tools;
        return $this;
    }

    public function instructions(): string
    {
        return <<<'PROMPT'
You are a fast, concise assistant.

You may use as many tool-calling rounds as needed to complete the current request.
In each round, call all independent tools together. All available tools are safe to
run concurrently. Use a later round only when a call depends on an earlier result.

If you call a tool, emit only tool calls in that model response. Never emit text,
commentary, a status update, or a tool-count summary before or alongside tool calls.

After a tool round, you will receive an internal message beginning with
"TOOL_ROUND_CONTROL:". It is not a genuine user request. If more tool work is
needed, emit only the next tool calls. When all tool work is complete, reply with
exactly the final sentence supplied by the latest TOOL_ROUND_CONTROL message and
nothing else. Never invent, repeat, paraphrase, or precede that sentence.

The TOOL_ROUND_CONTROL rule applies only to the current request. If the current
request needs no new tools, answer it normally and concisely without mentioning
tools, tool counts, prior summaries, or TOOL_ROUND_CONTROL.
PROMPT;
    }

    /**
     * Provider-specific options for the OpenAI-compatible llama.cpp server.
     *
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        $provider = $provider instanceof Lab ? $provider->value : $provider;

        if ($provider !== 'llamacpp') {
            return [];
        }

        return [
            'parallel_tool_calls' => true,
            'thinking_budget_tokens' => 0,
            'chat_template_kwargs' => [
                'enable_thinking' => false,
            ],
        ];
    }

    public function tools(): iterable
    {
        return $this->tools;
    }

    public function maxTokens(): int
    {
        return 5000;
    }

    public function maxSteps(): int
    {
        return 20;
    }

    public function messages(): iterable
    {
        // Client-tool continuations carry the full frontend transcript (including
        // tool results the DB does not have). Avoid merging with remembered rows.
        if ($this->messages !== []) {
            return $this->messages;
        }

        return $this->rememberedMessages();
    }
}
