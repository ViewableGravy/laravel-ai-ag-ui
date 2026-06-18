<?php

namespace App\Tools;

use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetTimeTool implements Tool
{
    public function description(): string
    {
        return 'Get the current time for a given timezone';
    }

    public function handle(Request $request): string
    {
        $timezone = $request['timezone'] ?? 'UTC';
        try {
            $date = new \DateTime('now', new \DateTimeZone($timezone));
            return json_encode([
                'timezone' => $timezone,
                'time' => $date->format('H:i:s'),
                'date' => $date->format('Y-m-d'),
                'dayOfWeek' => $date->format('l'),
            ]);
        } catch (\Exception $e) {
            $date = new \DateTime('now', new \DateTimeZone('UTC'));
            return json_encode([
                'timezone' => 'UTC',
                'time' => $date->format('H:i:s'),
                'date' => $date->format('Y-m-d'),
                'dayOfWeek' => $date->format('l'),
                'note' => 'Fell back to UTC',
            ]);
        }
    }

    public function schema(\Illuminate\Contracts\JsonSchema\JsonSchema $schema): array
    {
        return [
            'timezone' => $schema->string()->default('UTC')->description('Timezone name, e.g. UTC, America/New_York'),
        ];
    }
}
