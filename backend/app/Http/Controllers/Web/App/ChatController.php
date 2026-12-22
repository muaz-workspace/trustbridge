<?php

namespace App\Http\Controllers\Web\App;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\DealAgreement;
use App\Services\DealChatService;
use App\Support\DealRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Web app: the deal chat (buyer + seller) and the dispute agreements. Same DealChatService as the app. */
class ChatController extends Controller
{
    public function __construct(private DealChatService $chat) {}

    /** GET /app/deals/{id}/chat - just the message list; the deal page reloads it every 10 seconds. */
    public function messages(Request $request, Deal $deal): View
    {
        $user = $request->user();
        abort_unless($this->chat->canRead($deal, $user), 403, 'Only the buyer and the seller of this deal can use its chat.');

        $messages = $deal->messages()->with('user')->latest('id')->limit(100)->get()->reverse()->values();
        $this->chat->markRead($deal, $user);

        return view('app.deals.partials.messages', ['messages' => $messages, 'user' => $user]);
    }

    public function send(Request $request, Deal $deal): RedirectResponse
    {
        $data = $request->validate(DealRules::chatMessage());

        $this->chat->send($deal, $request->user(), $data['body'] ?? null, $request->file('photo'));

        return redirect()->to(route('app.deals.show', $deal).'#chat');
    }

    public function propose(Request $request, Deal $deal): RedirectResponse
    {
        $data = $request->validate(DealRules::agreement());

        $this->chat->propose($deal->load('dispute'), $request->user(), $data['outcome'], $data['note'] ?? null);

        return redirect()->route('app.deals.show', $deal)->with('success', 'Proposal sent to the other party.');
    }

    public function answer(Request $request, DealAgreement $agreement, string $answer): RedirectResponse
    {
        $status = ['accept' => 'accepted', 'decline' => 'declined', 'withdraw' => 'withdrawn'][$answer];

        $this->chat->answer($agreement->load('deal.dispute'), $request->user(), $status);

        return redirect()->route('app.deals.show', $agreement->deal_id)->with('success', 'Done.');
    }
}
