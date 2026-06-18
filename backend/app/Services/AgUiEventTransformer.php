<?php

namespace App\Services;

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
}
