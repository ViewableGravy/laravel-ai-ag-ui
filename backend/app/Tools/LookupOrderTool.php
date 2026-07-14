<?php

namespace App\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class LookupOrderTool implements Tool
{
    public function description(): string
    {
        return 'Look up an order from a simulated remote service';
    }

    public function handle(Request $request): string
    {
        usleep(250_000);

        $orderId = (string) ($request['order_id'] ?? 'unknown');

        return json_encode([
            'order_id' => $orderId,
            'status' => 'shipped',
            'item_count' => 3,
            'total' => 149.95,
            'currency' => 'AUD',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_id' => $schema->string()->required()->description('Order identifier, e.g. ORD-99'),
        ];
    }
}
