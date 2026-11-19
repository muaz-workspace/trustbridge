<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The user's notification inbox: every push is also saved here, so it can be read later. */
class InboxController extends Controller
{
    /** GET /api/notifications - latest 50 messages, newest first, plus how many are unread */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // id breaks ties when two messages share the same second
        $messages = $user->inboxMessages()->latest()->latest('id')->limit(50)->get()
            ->map(fn ($message) => [
                'id' => $message->id,
                'title' => $message->title,
                'body' => $message->body,
                'deal_id' => $message->deal_id,
                'screen' => $message->screen,
                'read' => $message->read_at !== null,
                'created_at' => $message->created_at->toIso8601String(),
            ]);

        return response()->json([
            'data' => $messages,
            'unread_count' => $user->inboxMessages()->whereNull('read_at')->count(),
        ]);
    }

    /** POST /api/notifications/read - marks all of my unread messages as read */
    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->inboxMessages()->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => 'Marked as read.', 'unread_count' => 0]);
    }
}
