<?php

namespace App\Tools\Concerns;

trait ClientSideTool
{
    /**
     * Mark this tool as executing on the client (browser), not the server.
     *
     * Client-side tools suppress server tool results and emit a CUSTOM event
     * so TanStack AI invokes the matching .client() handler in the browser.
     */
    public function isClientSide(): bool
    {
        return true;
    }
}
