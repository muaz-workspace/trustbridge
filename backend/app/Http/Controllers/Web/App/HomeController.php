<?php

namespace App\Http\Controllers\Web\App;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Support\UserSummary;
use App\Support\WebDeal;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Web app Home (money + "Needs your action") and the notifications inbox. */
class HomeController extends Controller
{
    public function home(Request $request): View
    {
        $user = $request->user();

        // Open deals, newest first, as the app sees them (available_actions decides "Needs your action").
        $deals = $user->allDeals()->whereNotIn('status', [Deal::STATUS_CANCELLED])->latest()->limit(30)->get()
            ->map(fn (Deal $deal) => WebDeal::toArray($deal, $request, ['seller', 'buyer', 'shipment', 'dispute.evidenceRequests', 'dispute.policeReports']));

        return view('app.home', [
            'user' => $user,
            'summary' => UserSummary::for($user),
            'needsAction' => $deals->filter(fn ($d) => $d['available_actions'] !== [] && $d['available_actions'] !== ['cancel'])->values(),
        ]);
    }

    /** Latest 50 notifications. Opening the page marks them all read (same as the app's inbox). */
    public function notifications(Request $request): View
    {
        $user = $request->user();
        $messages = $user->inboxMessages()->latest()->latest('id')->limit(50)->get();
        $user->inboxMessages()->whereNull('read_at')->update(['read_at' => now()]);

        return view('app.notifications', ['messages' => $messages]);
    }
}
