<?php

namespace App\Http\Controllers\Web\App;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\EvidenceRequest;
use App\Services\DetailRequestService;
use App\Services\DisputeService;
use App\Services\PoliceHoldService;
use App\Support\DealRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Web app: seller's response, answers to the admin's questions, police-hold uploads and "ask for the other party's details". */
class DisputeController extends Controller
{
    public function respond(Request $request, Dispute $dispute, DisputeService $disputes): RedirectResponse
    {
        $data = $request->validate(DealRules::respond());

        $disputes->respond($dispute, $request->user(), $data['response'], $request->file('evidence', []));

        return $this->back($dispute->deal_id, 'Your side has been sent to the admin.');
    }

    public function answer(Request $request, EvidenceRequest $evidenceRequest, DisputeService $disputes): RedirectResponse
    {
        $data = $request->validate(DealRules::answerRequest());

        $disputes->answerRequest($evidenceRequest, $request->user(), $data['answer'], $request->file('evidence', []));

        return $this->back($evidenceRequest->dispute->deal_id, 'Answer sent to the admin.');
    }

    public function police(Request $request, Dispute $dispute, PoliceHoldService $policeHold): RedirectResponse
    {
        $data = $request->validate(DealRules::police());

        $policeHold->uploadPoliceDocument($dispute, $request->user(), $data['kind'], $data['report_number'], $request->file('file'), $data['note'] ?? null);

        return $this->back($dispute->deal_id, 'Police document uploaded.');
    }

    public function detailRequest(Request $request, Deal $deal, DetailRequestService $requests): RedirectResponse
    {
        $data = $request->validate(DealRules::detailRequest());

        $requests->request($deal, $request->user(), (int) $data['stage'], $data['reason'], $data['police_report_number'] ?? null, $request->file('police_report'));

        return $this->back($deal->id, 'Request sent. An admin will check it.');
    }

    private function back(int $dealId, string $message): RedirectResponse
    {
        return redirect()->route('app.deals.show', $dealId)->with('success', $message);
    }
}
