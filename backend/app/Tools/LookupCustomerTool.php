<?php

namespace App\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class LookupCustomerTool implements Tool
{
    public function description(): string
    {
        return 'Look up a customer profile from a simulated remote service';
    }

    public function handle(Request $request): string
    {
        usleep(250_000);

        $customerId = (string) ($request['customer_id'] ?? 'unknown');

        return json_encode([
            'customer_id' => $customerId,
            'name' => 'Customer '.strtoupper($customerId),
            'tier' => 'standard',
            'active' => true,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->string()->required()->description('Customer identifier, e.g. CUST-42'),
        ];
    }
}
