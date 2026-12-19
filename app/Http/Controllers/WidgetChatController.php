<?php

namespace App\Http\Controllers;

use App\Events\InboxUpdated;
use App\Models\Conversation;
use App\Services\AnswerService;
use App\Services\EscalationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public endpoints used by the embeddable chat widget.
 */
class WidgetChatController extends Controller
{
    public function store(Request $request, AnswerService $answers, EscalationService $escalation): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'conversation' => ['nullable', 'uuid'],
            'email' => ['nullable', 'email', 'max:150'],
        ]);

        $tenant = $request->attributes->get('tenant');

        // the tenant scope guarantees a token from another company simply is not found
        $conversation = ! empty($data['conversation'])
            ? Conversation::where('public_token', $data['conversation'])->firstOrFail()
            : Conversation::create(['visitor_email' => $data['email'] ?? null]);

        $customerMessage = $conversation->messages()->create([
            'role' => 'customer',
            'content' => $data['message'],
        ]);

        // A human already owns this conversation: no bot, just notify the agents.
        if ($conversation->status === 'escalated') {
            $ticket = $conversation->ticket;

            if ($ticket && $ticket->status !== 'open') {
                $ticket->update(['status' => 'open', 'resolved_at' => null]);   // customer wrote back: reopen
            }

            if ($ticket) {
                event(new InboxUpdated($tenant->id, 'customer_message', $ticket->id, $customerMessage->toWidget()));
            }

            return $this->payload($conversation, [$customerMessage]);
        }

        $result = $answers->answer($tenant, $conversation, $data['message']);

        if ($result->answered) {
            $reply = $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $result->text,
                'sources' => $result->sources,
                'confidence' => $result->confidence,
                'tokens' => $result->tokens,
            ]);
        } else {
            $reply = $conversation->messages()->create([
                'role' => 'assistant',
                'content' => config('support_ai.fallback_message'),
                'confidence' => $result->confidence,
                'tokens' => $result->tokens,
            ]);

            $escalation->escalate($conversation, $data['message'], $result->reason);
        }

        return $this->payload($conversation->refresh(), [$customerMessage, $reply]);
    }

    /** The widget polls this for new assistant/agent messages. */
    public function messages(Request $request): JsonResponse
    {
        $data = $request->validate([
            'conversation' => ['required', 'uuid'],
            'after' => ['nullable', 'integer', 'min:0'],
        ]);

        $conversation = Conversation::where('public_token', $data['conversation'])->firstOrFail();

        $after = (int) ($data['after'] ?? 0);

        $messages = $conversation->messages()
            ->where('id', '>', $after)
            // after=0 means "restore the whole chat" (page reload); later polls only need new replies,
            // because the visitor's own messages are already on their screen
            ->when($after > 0, fn ($q) => $q->whereIn('role', ['assistant', 'agent']))
            ->get()
            ->all();

        return $this->payload($conversation, $messages);
    }

    private function payload(Conversation $conversation, array $messages): JsonResponse
    {
        return response()->json([
            'conversation' => $conversation->public_token,
            'status' => $conversation->status,
            'messages' => array_map(fn ($m) => $m->toWidget(), $messages),
        ]);
    }
}
