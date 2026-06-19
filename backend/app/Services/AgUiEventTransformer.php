<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

class AgUiEventTransformer
{
    /**
     * Walk backwards through messages and return the latest user message text.
     */
    public static function extractLatestUserMessage(array $messages): string
    {
        $content = null;

        // Find the latest user message
        foreach (array_reverse($messages) as $msg) {
            $role = $msg['role'] ?? '';
            if ($role !== 'user') {
                continue;
            }

            $content = $msg['content'] ?? '';
            break;
        }

        // No user message found
        if (! isset($content)) {
            return '';
        }

        // Plain string content
        if (! is_array($content)) {
            return (string) $content;
        }

        // Multipart content — extract text parts
        $textParts = [];
        foreach ($content as $part) {
            $type = $part['type'] ?? '';
            if ($type === 'text') {
                $textParts[] = $part['text'] ?? '';
            }
        }

        return implode(' ', $textParts);
    }

    /**
     * Build Laravel AI message history for TanStack's native client-tool
     * continuation request. This is intentionally scoped to requests that end
     * with a completed tool result so normal user sends keep using the latest
     * prompt only and remain compatible with DB-backed conversations.
     *
     * @return Message[]
     */
    public static function extractClientToolContinuationMessages(array $messages): array
    {
        if (! self::endsWithToolResult($messages)) {
            return [];
        }

        $toolCallsById = self::collectToolCallsById($messages);
        $conversationMessages = [];

        foreach ($messages as $message) {
            $role = $message['role'] ?? '';

            if ($role === 'user') {
                $conversationMessages[] = new Message(
                    'user',
                    self::extractTextContent($message['content'] ?? self::extractTextParts($message['parts'] ?? [])),
                );
                continue;
            }

            if ($role === 'assistant') {
                if (($message['parts'] ?? []) !== []) {
                    self::appendAssistantPartsToConversation(
                        $message,
                        $conversationMessages,
                        $toolCallsById,
                    );
                    continue;
                }

                $conversationMessages[] = new AssistantMessage(
                    self::extractTextContent($message['content'] ?? ''),
                    new Collection(self::extractToolCalls($message)),
                );
                continue;
            }

            if ($role === 'tool') {
                self::appendToolResultMessage($message, $conversationMessages, $toolCallsById);
            }
        }

        return $conversationMessages;
    }

    private static function endsWithToolResult(array $messages): bool
    {
        $lastMessage = end($messages);
        if (is_array($lastMessage) && ($lastMessage['role'] ?? '') === 'tool') {
            return true;
        }

        if (! is_array($lastMessage) || ($lastMessage['role'] ?? '') !== 'assistant') {
            return false;
        }

        foreach ($lastMessage['parts'] ?? [] as $part) {
            if (($part['type'] ?? '') === 'tool-result' && ($part['state'] ?? '') !== 'error') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, ToolCall>
     */
    private static function collectToolCallsById(array $messages): array
    {
        $toolCallsById = [];

        foreach ($messages as $message) {
            foreach (self::extractToolCalls($message) as $toolCall) {
                $toolCallsById[$toolCall->id] = $toolCall;
            }
        }

        return $toolCallsById;
    }

    /**
     * @return ToolCall[]
     */
    private static function extractToolCalls(array $message): array
    {
        $toolCalls = [];

        foreach ($message['toolCalls'] ?? [] as $toolCall) {
            $id = $toolCall['id'] ?? null;
            $function = $toolCall['function'] ?? [];
            $name = $function['name'] ?? null;

            if (! is_string($id) || ! is_string($name)) {
                continue;
            }

            $toolCalls[$id] = new ToolCall(
                id: $id,
                name: $name,
                arguments: self::decodeArguments($function['arguments'] ?? []),
            );
        }

        foreach ($message['parts'] ?? [] as $part) {
            if (($part['type'] ?? '') !== 'tool-call') {
                continue;
            }

            $id = $part['id'] ?? null;
            $name = $part['name'] ?? null;

            if (! is_string($id) || ! is_string($name)) {
                continue;
            }

            $toolCalls[$id] = new ToolCall(
                id: $id,
                name: $name,
                arguments: self::decodeArguments($part['arguments'] ?? ($part['input'] ?? [])),
            );
        }

        return array_values($toolCalls);
    }

    private static function extractTextContent(mixed $content): string
    {
        if (is_string($content)) {
            return $content;
        }

        if (! is_array($content)) {
            return '';
        }

        $textParts = [];
        foreach ($content as $part) {
            if (($part['type'] ?? '') === 'text') {
                $textParts[] = $part['text'] ?? $part['content'] ?? '';
            }
        }

        return implode(' ', $textParts);
    }

    private static function extractTextParts(array $parts): string
    {
        $textParts = [];

        foreach ($parts as $part) {
            if (($part['type'] ?? '') === 'text') {
                $textParts[] = $part['content'] ?? $part['text'] ?? '';
            }
        }

        return implode('', $textParts);
    }

    private static function decodeArguments(mixed $arguments): array
    {
        if (is_array($arguments)) {
            return $arguments;
        }

        if (! is_string($arguments) || $arguments === '') {
            return [];
        }

        $decoded = json_decode($arguments, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function decodeToolResultContent(mixed $content): mixed
    {
        if (! is_string($content)) {
            return $content;
        }

        $decoded = json_decode($content, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $content;
    }

    /**
     * @param  Message[]  $conversationMessages
     * @param  array<string, ToolCall>  $toolCallsById
     */
    private static function appendAssistantPartsToConversation(
        array $message,
        array &$conversationMessages,
        array $toolCallsById,
    ): void {
        $textParts = [];
        $segmentToolCalls = [];
        $emittedToolResultIds = [];

        $flushAssistantSegment = function () use (&$conversationMessages, &$textParts, &$segmentToolCalls): void {
            if ($textParts === [] && $segmentToolCalls === []) {
                return;
            }

            $conversationMessages[] = new AssistantMessage(
                implode('', $textParts),
                new Collection(array_values($segmentToolCalls)),
            );
            $textParts = [];
            $segmentToolCalls = [];
        };

        foreach ($message['parts'] ?? [] as $part) {
            $type = $part['type'] ?? '';

            if ($type === 'text') {
                $textParts[] = $part['content'] ?? $part['text'] ?? '';
                continue;
            }

            if ($type === 'tool-call') {
                $id = $part['id'] ?? null;
                $name = $part['name'] ?? null;

                if (! is_string($id) || ! is_string($name)) {
                    continue;
                }

                $segmentToolCalls[$id] = new ToolCall(
                    id: $id,
                    name: $name,
                    arguments: self::decodeArguments($part['arguments'] ?? ($part['input'] ?? [])),
                );
                continue;
            }

            if ($type !== 'tool-result') {
                continue;
            }

            $toolCallId = $part['toolCallId'] ?? null;
            $state = $part['state'] ?? 'complete';

            if (
                ! is_string($toolCallId)
                || isset($emittedToolResultIds[$toolCallId])
                || ! isset($toolCallsById[$toolCallId])
                || ($state !== 'complete' && $state !== 'error')
            ) {
                continue;
            }

            $flushAssistantSegment();

            $toolCall = $toolCallsById[$toolCallId];
            $conversationMessages[] = new ToolResultMessage(new Collection([
                new ToolResult(
                    id: $toolCallId,
                    name: $toolCall->name,
                    arguments: $toolCall->arguments,
                    result: self::decodeToolResultContent($part['content'] ?? ''),
                ),
            ]));
            $emittedToolResultIds[$toolCallId] = true;
        }

        $flushAssistantSegment();
    }

    /**
     * @param  Message[]  $conversationMessages
     * @param  array<string, ToolCall>  $toolCallsById
     */
    private static function appendToolResultMessage(
        array $message,
        array &$conversationMessages,
        array $toolCallsById,
    ): void {
        $toolCallId = $message['toolCallId'] ?? null;
        if (! is_string($toolCallId) || ! isset($toolCallsById[$toolCallId])) {
            return;
        }

        $toolCall = $toolCallsById[$toolCallId];
        $conversationMessages[] = new ToolResultMessage(new Collection([
            new ToolResult(
                id: $toolCallId,
                name: $toolCall->name,
                arguments: $toolCall->arguments,
                result: self::decodeToolResultContent($message['content'] ?? ''),
            ),
        ]));
    }
}
