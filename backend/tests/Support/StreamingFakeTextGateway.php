<?php

namespace Tests\Support;

use Closure;
use Generator;
use Illuminate\Support\Collection;
use Laravel\Ai\Contracts\Gateway\TextGateway;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Gateway\FakeTextGateway;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;

use function Laravel\Ai\ulid;

/**
 * Fake text gateway that can emit deterministic laravel/ai stream event sequences.
 *
 * Each queued response may be:
 * - an array of stream events (yielded as-is), or
 * - a string (streamed as word-split text deltas).
 */
class StreamingFakeTextGateway extends FakeTextGateway
{
    public function __construct(
        protected array|Closure $streamSequences,
    ) {
        parent::__construct([]);
    }

    /**
     * @param  array<string, \Illuminate\JsonSchema\Types\Type>|null  $schema
     */
    public function streamText(
        string $invocationId,
        TextProvider $provider,
        string $model,
        ?string $instructions,
        array $messages = [],
        array $tools = [],
        ?array $schema = null,
        ?TextGenerationOptions $options = null,
        ?int $timeout = null,
    ): Generator {
        $message = (new Collection($messages))->last(
            fn ($message) => $message instanceof UserMessage,
        );

        $prompt = $message instanceof UserMessage ? $message->content : '';
        $sequence = $this->nextStreamSequence($prompt, $provider, $model);

        if (is_string($sequence)) {
            yield from $this->streamPlainText($invocationId, $provider, $model, $sequence);

            return;
        }

        foreach ($sequence as $event) {
            yield $event;
        }
    }

    protected function nextStreamSequence(
        string $prompt,
        TextProvider $provider,
        string $model,
    ): string|array {
        if (is_array($this->streamSequences)) {
            $sequence = $this->streamSequences[$this->currentResponseIndex] ?? [];
            $this->currentResponseIndex++;

            return $sequence;
        }

        $sequence = call_user_func($this->streamSequences, $prompt, $provider, $model);
        $this->currentResponseIndex++;

        return $sequence;
    }

    /**
     * @return Generator<int, object>
     */
    protected function streamPlainText(
        string $invocationId,
        TextProvider $provider,
        string $model,
        string $text,
    ): Generator {
        $messageId = ulid();

        yield (new StreamStart(ulid(), $provider->name(), $model, time()))->withInvocationId($invocationId);
        yield (new TextStart(ulid(), $messageId, time()))->withInvocationId($invocationId);

        foreach (str_split($text) as $index => $character) {
            yield (new TextDelta(
                ulid(),
                $messageId,
                $character,
                time(),
            ))->withInvocationId($invocationId);
        }

        yield (new TextEnd(ulid(), $messageId, time()))->withInvocationId($invocationId);
        yield (new StreamEnd(ulid(), 'stop', new \Laravel\Ai\Responses\Data\Usage, time()))->withInvocationId($invocationId);
    }
}
