<?php

namespace App\Tools;

use App\Tools\Concerns\ClientSideTool;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class AlertTool implements Tool
{
    use ClientSideTool;

    /**
     * Must match the name in the frontend tool definition
     * (frontend/src/tools/definitions.ts) so TanStack AI knows
     * which client-side handler to invoke.
     */
    public function name(): string
    {
        return 'alert';
    }

    public function description(): string
    {
        return 'Trigger an alert dialog in the user\'s browser with a message';
    }

    /**
     * This tool is executed on the client side.
     * The backend just acknowledges the tool call result.
     */
    public function handle(Request $request): string
    {
        $message = $request['message'] ?? 'Hello!';

        return json_encode([
            'message' => $message,
            'shown' => true,
        ]);
    }

    public function schema(\Illuminate\Contracts\JsonSchema\JsonSchema $schema): array
    {
        return [
            'message' => $schema->string()->required()->description('The message to display in the alert dialog'),
        ];
    }
}
