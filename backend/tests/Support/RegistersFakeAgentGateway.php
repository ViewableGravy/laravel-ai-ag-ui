<?php

namespace Tests\Support;

use Laravel\Ai\AiManager;
use Laravel\Ai\Gateway\FakeTextGateway;

trait RegistersFakeAgentGateway
{
    protected function registerFakeAgentGateway(string $agentClass, FakeTextGateway $gateway): void
    {
        $manager = app(AiManager::class);
        $property = new \ReflectionProperty($manager, 'fakeAgentGateways');
        $property->setAccessible(true);

        $gateways = $property->getValue($manager);
        $gateways[$agentClass] = $gateway;
        $property->setValue($manager, $gateways);
    }
}
