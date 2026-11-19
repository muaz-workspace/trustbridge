<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DealResource;
use App\Models\Deal;
use App\Models\DealAgreement;
use App\Models\DealMessage;
use App\Services\DealChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/** Chat between the buyer and seller of a deal, and agreements during a dispute (DealChatService). */
class DealChatController extends Controller
{
    public function __construct(private DealChatService $chat) {}

    /** GET /api/deals/{deal}/messages?after=ID - newest after ID (or the latest 200), oldest first. */
    public function index(Request $request, Deal $deal): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->chat->canRead($deal, $user), 403, 'Only the buyer and the seller of this deal can use its chat.');

        $after = (int) $request->query('after', 0);
        $messages = $deal->messages()->with('user')->where('id', '>', $after)->latest('id')->limit(200)->get()->reverse()->values();

        return response()->json([
            'data' => $messages->map(fn (DealMessage $m) => $this->message($m, $user->id)),
            'can_send' => $this->chat->canSend($deal, $user),
        ]);
    }

    /** POST /api/deals/{deal}/messages (multipart) - body (max 2000) and/or photo. */
    public function store(Request $request, Deal $deal): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);
        $message = $this->chat->send($deal, $request->user(), $data['body'] ?? null, $request->file('photo'));

        return response()->json(['data' => $this->message($message->load('user'), $request->user()->id)], 201);
    }

    /** POST /api/deals/{deal}/messages/read - I have seen everything up to now. */
    public function read(Request $request, Deal $deal): JsonResponse
    {
        abort_unless($this->chat->canRead($deal, $request->user()), 403);
        $this->chat->markRead($deal, $request->user());

        return response()->json(['message' => 'Read.']);
    }

    /** POST /api/deals/{deal}/agreements { outcome, note } - propose how to settle the dispute. */
    public function propose(Request $request, Deal $deal): DealResource
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(DealAgreement::OUTCOMES)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->chat->propose($deal->load('dispute'), $request->user(), $data['outcome'], $data['note'] ?? null);

        return new DealResource($deal->fresh()->load(DealController::DETAIL_RELATIONS));
    }

    /** POST /api/agreements/{agreement}/accept | decline | withdraw */
    public function answer(Request $request, DealAgreement $agreement, string $answer): DealResource
    {
        $status = ['accept' => 'accepted', 'decline' => 'declined', 'withdraw' => 'withdrawn'][$answer];
        $this->chat->answer($agreement->load('deal.dispute'), $request->user(), $status);

        return new DealResource($agreement->deal->fresh()->load(DealController::DETAIL_RELATIONS));
    }

    private function message(DealMessage $m, int $me): array
    {
        return [
            'id' => $m->id,
            'from' => $m->user_id === null ? 'system' : ($m->user_id === $me ? 'me' : 'other'),
            'sender_name' => $m->user?->name,
            'body' => $m->body,
            'photo_url' => $m->photo_path ? URL::temporarySignedRoute('files.chat-photo', now()->addMinutes(30), ['message' => $m->id]) : null,
            'created_at' => $m->created_at,
        ];
    }
}
