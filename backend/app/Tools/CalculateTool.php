<?php

namespace App\Tools;

use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class CalculateTool implements Tool
{
    public function description(): string
    {
        return 'Evaluate a mathematical expression';
    }

    public function handle(Request $request): string
    {
        $expression = $request['expression'] ?? '';
        if (empty($expression)) {
            return json_encode(['error' => 'No expression']);
        }
        $safe = preg_replace('/[^0-9+\-*\/().%\s]/', '', $expression);
        try {
            $result = null;
            eval('$result = ' . $safe . ';');
            return json_encode(['expression' => $expression, 'result' => $result]);
        } catch (\Throwable $e) {
            return json_encode(['error' => 'Failed to evaluate expression']);
        }
    }

    public function schema(\Illuminate\Contracts\JsonSchema\JsonSchema $schema): array
    {
        return [
            'expression' => $schema->string()->required()->description('Math expression, e.g. 15 * 23'),
        ];
    }
}
