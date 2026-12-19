<?php

namespace App\Services;

use App\Events\InboxUpdated;
use App\Models\Conversation;
use App\Models\Ticket;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Turns an unanswerable conversation into a ticket for a human agent.
 */
class EscalationService
{
    public function escalate(Conversation $conversation, string $firstQuestion, ?string $reason): Ticket
    {
        try {
            $ticket = Ticket::firstOrCreate(
                ['conversation_id' => $conversation->id],
                ['subject' => Str::limit($firstQuestion, 80), 'status' => 'open', 'reason' => $reason],
            );
        } catch (UniqueConstraintViolationException) {
            // two messages escalated at the same moment: the other request won, reuse its ticket
            $ticket = Ticket::where('conversation_id', $conversation->id)->firstOrFail();
        }

        $conversation->update(['status' => 'escalated']);

        event(new InboxUpdated($ticket->tenant_id, 'ticket_created', $ticket->id));

        return $ticket;
    }
}
