<?php

namespace App\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

class ChatAgent implements Agent, HasTools, Conversational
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
        return 'You are a helpful AI assistant. You can use tools when needed.';
    }

    public function tools(): iterable
    {
        return $this->tools;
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
