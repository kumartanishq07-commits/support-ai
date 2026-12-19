<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Pushed over Laravel Reverb (WebSockets) to every agent of ONE tenant.
 * type: ticket_created | customer_message | agent_reply | ticket_updated
 */
class InboxUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $tenantId,
        public string $type,
        public int $ticketId,
        public ?array $message = null,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("tenant.{$this->tenantId}.inbox")];
    }

    public function broadcastAs(): string
    {
        return 'inbox.updated';
    }
}
