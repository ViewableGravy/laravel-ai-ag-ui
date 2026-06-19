<?php

namespace Tests\Support;

/**
 * Parse AG-UI SSE wire format into decoded event arrays.
 */
class AgUiSseParser
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function parse(string $body): array
    {
        $events = [];

        foreach (preg_split("/\r\n|\n|\r/", $body) ?: [] as $line) {
            if (! str_starts_with($line, 'data: ')) {
                continue;
            }

            $json = substr($line, 6);
            if ($json === '') {
                continue;
            }

            $decoded = json_decode($json, true);
            if (is_array($decoded)) {
                $events[] = $decoded;
            }
        }

        return $events;
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @return array<int, array<string, mixed>>
     */
    public static function customEvents(array $events, string $name): array
    {
        return array_values(array_filter(
            $events,
            fn (array $event) => ($event['type'] ?? '') === 'CUSTOM' && ($event['name'] ?? '') === $name,
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    public static function eventTypes(array $events): array
    {
        return array_map(fn (array $event) => $event['type'] ?? null, $events);
    }
}
