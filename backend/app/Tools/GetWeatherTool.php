<?php

namespace App\Tools;

use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class GetWeatherTool implements Tool
{
    public function description(): string
    {
        return 'Get the current weather for a given location';
    }

    public function handle(Request $request): string
    {
        $location = $request['location'] ?? 'unknown';
        $conditions = ['Sunny', 'Partly Cloudy', 'Cloudy', 'Rainy', 'Windy'];
        $condition = $conditions[array_rand($conditions)];
        return json_encode([
            'location' => $location,
            'temperature' => rand(5, 35),
            'unit' => 'celsius',
            'condition' => $condition,
            'humidity' => rand(30, 90),
        ]);
    }

    public function schema(\Illuminate\Contracts\JsonSchema\JsonSchema $schema): array
    {
        return [
            'location' => $schema->string()->required()->description('The city and country, e.g. Tokyo, Japan'),
        ];
    }
}
