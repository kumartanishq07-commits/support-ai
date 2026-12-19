<?php

namespace App\Http\Controllers;

use App\Events\InboxUpdated;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The agent inbox API. Every query here is automatically limited to the agent's company.
 */
class TicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['open', 'pending', 'resolved'])]]);

        $tickets = Ticket::query()
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->with('assignee:id,name')
            ->latest('updated_at')
            ->paginate(20);

        return response()->json($tickets);
    }

    public function show(int $id): JsonResponse
    {
        $ticket = Ticket::with('assignee:id,name')->findOrFail($id);

        return response()->json([
            'ticket' => $ticket,
            'messages' => $ticket->conversation->messages()->get(),
        ]);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:2000']]);

        $ticket = Ticket::findOrFail($id);

        $message = $ticket->conversation->messages()->create([
            'role' => 'agent',
            'content' => $data['content'],
        ]);

        $ticket->update([
            'status' => 'pending',                                   // now waiting for the customer
            'assigned_to' => $ticket->assigned_to ?? $request->user()->id,
            'first_response_at' => $ticket->first_response_at ?? now(),
        ]);

        event(new InboxUpdated($ticket->tenant_id, 'agent_reply', $ticket->id, $message->toWidget()));

        return response()->json($message, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'pending', 'resolved'])]]);

        $ticket = Ticket::findOrFail($id);

        $ticket->update([
            'status' => $data['status'],
            'resolved_at' => $data['status'] === 'resolved' ? now() : null,
        ]);

        event(new InboxUpdated($ticket->tenant_id, 'ticket_updated', $ticket->id));

        return response()->json($ticket);
    }
}
