<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Encodes AG-UI protocol events into SSE wire format.
 *
 * TanStack AI's client-side connection adapters (fetchServerSentEvents,
 * fetchHttpStream) expect the AG-UI protocol event format. This encoder
 * centralises the wire-format encoding so we don't echo raw json_encode
 * calls throughout the codebase.
 *
 * Wire format (SSE):
 *   data: <JSON event>\n\n
 *
 * Usage:
 *   return AgUiEncoder::streamedResponse($events);
 *
 * @see https://github.com/TanStack/ai/tree/main/packages/ai/src/stream-to-response.ts
 */
class AgUiEncoder
{
    /**
     * Encode a single AG-UI event array to SSE wire format.
     */
    public static function encode(array $event): string
    {
        return 'data: ' . json_encode($event, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n\n";
    }

    /**
     * Create a streamed SSE response from an iterable (array or Generator) of
     * AG-UI events.
     *
     * Errors during iteration are caught and emitted as a RUN_ERROR event,
     * matching the behaviour of TanStack AI's toServerSentEventsResponse helper.
     *
     * Pairs with the `fetchServerSentEvents()` connection adapter on the
     * TanStack AI client side.
     */
    public static function streamedResponse(
        iterable $events,
        int $status = 200,
        array $extraHeaders = [],
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $headers = array_merge([
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ], $extraHeaders);

        return response()->stream(function () use ($events) {
            try {
                foreach ($events as $event) {
                    echo self::encode($event);
                    ob_flush();
                    flush();
                }
            } catch (\Exception $e) {
                echo self::encode(self::errorEvent($e->getMessage()));
                ob_flush();
                flush();
            }
        }, $status, $headers);
    }

    // -----------------------------------------------------------------------
    //  Event factories
    // -----------------------------------------------------------------------

    /**
     * Build a RUN_ERROR event.
     */
    public static function errorEvent(string $message): array
    {
        return [
          'type' => 'RUN_ERROR', 
          'message' => $message
        ];
    }

    /**
     * Build a RUN_STARTED event.
     */
    public static function runStartedEvent(string $threadId, string $runId): array
    {
        return [
            'type' => 'RUN_STARTED',
            'threadId' => $threadId,
            'runId' => $runId,
        ];
    }

    /**
     * Build a RUN_FINISHED event.
     *
     * @param string $finishReason "stop" (default) or "tool_calls" (client
     *                              must execute tools and resubmit).
     */
    public static function runFinishedEvent(string $threadId, string $runId, string $finishReason = 'stop'): array
    {
        return [
            'type' => 'RUN_FINISHED',
            'threadId' => $threadId,
            'runId' => $runId,
            'finishReason' => $finishReason,
        ];
    }

    /**
     * Build a TEXT_MESSAGE_START event.
     */
    public static function textMessageStartEvent(string $messageId, string $role = 'assistant'): array
    {
        return [
            'type' => 'TEXT_MESSAGE_START',
            'messageId' => $messageId,
            'role' => $role,
        ];
    }

    /**
     * Build a TEXT_MESSAGE_CONTENT delta event.
     */
    public static function textMessageContentEvent(string $messageId, string $delta): array
    {
        return [
            'type' => 'TEXT_MESSAGE_CONTENT',
            'messageId' => $messageId,
            'delta' => $delta,
        ];
    }

    /**
     * Build a TEXT_MESSAGE_END event.
     */
    public static function textMessageEndEvent(string $messageId): array
    {
        return [
            'type' => 'TEXT_MESSAGE_END',
            'messageId' => $messageId,
        ];
    }

    /**
     * Build a TOOL_CALL_START event.
     */
    public static function toolCallStartEvent(string $toolCallId, string $toolCallName, string $parentMessageId): array
    {
        return [
            'type' => 'TOOL_CALL_START',
            'toolCallId' => $toolCallId,
            'toolCallName' => $toolCallName,
            'parentMessageId' => $parentMessageId,
        ];
    }

    /**
     * Build a TOOL_CALL_ARGS delta event.
     */
    public static function toolCallArgsEvent(string $toolCallId, string $delta): array
    {
        return [
            'type' => 'TOOL_CALL_ARGS',
            'toolCallId' => $toolCallId,
            'delta' => $delta,
        ];
    }

    /**
     * Build a TOOL_CALL_END event.
     */
    public static function toolCallEndEvent(string $toolCallId): array
    {
        return [
            'type' => 'TOOL_CALL_END',
            'toolCallId' => $toolCallId,
        ];
    }

    /**
     * Build a TOOL_CALL_RESULT event.
     */
    public static function toolCallResultEvent(string $toolCallId, string $content, string $role = 'tool'): array
    {
        return [
            'type' => 'TOOL_CALL_RESULT',
            'toolCallId' => $toolCallId,
            'content' => $content,
            'role' => $role,
        ];
    }

    /**
     * Build a CUSTOM event. Used to trigger client-side tool execution via
     * TanStack AI's onToolCall callback.
     */
    public static function customEvent(string $name, array $value): array
    {
        return [
            'type' => 'CUSTOM',
            'name' => $name,
            'value' => $value,
        ];
    }

    /**
     * Build a REASONING_START event.
     */
    public static function reasoningStartEvent(string $messageId): array
    {
        return [
            'type' => 'REASONING_START',
            'messageId' => $messageId,
        ];
    }

    /**
     * Build a REASONING_MESSAGE_START event.
     */
    public static function reasoningMessageStartEvent(string $messageId): array
    {
        return [
            'type' => 'REASONING_MESSAGE_START',
            'messageId' => $messageId,
            'role' => 'reasoning',
        ];
    }

    /**
     * Build a REASONING_MESSAGE_CONTENT delta event.
     */
    public static function reasoningMessageContentEvent(string $messageId, string $delta): array
    {
        return [
            'type' => 'REASONING_MESSAGE_CONTENT',
            'messageId' => $messageId,
            'delta' => $delta,
        ];
    }

    /**
     * Build a REASONING_MESSAGE_END event.
     */
    public static function reasoningMessageEndEvent(string $messageId): array
    {
        return [
            'type' => 'REASONING_MESSAGE_END',
            'messageId' => $messageId,
        ];
    }

    /**
     * Build a REASONING_END event.
     */
    public static function reasoningEndEvent(string $messageId): array
    {
        return [
            'type' => 'REASONING_END',
            'messageId' => $messageId,
        ];
    }
}
