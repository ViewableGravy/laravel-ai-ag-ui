<?php

namespace App\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

class ChatAgent implements Agent, HasTools
{
    use Promptable;

    /**
     * @param \Laravel\Ai\Contracts\Tool[] $tools
     */
    private function __construct(
        protected array $tools = [],
    ) {}

    public static function factory(array $tools = []): self
    {
        return new self($tools);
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
}
