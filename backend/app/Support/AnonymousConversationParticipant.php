<?php

namespace App\Support;

/**
 * Stand-in participant for anonymous AG-UI chat threads.
 */
final class AnonymousConversationParticipant
{
    public function __construct(public null|int|string $id = null) {}
}
