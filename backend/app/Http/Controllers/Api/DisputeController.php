<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DealResource;
use App\Models\Dispute;
use App\Models\EvidenceRequest;
use App\Services\DisputeService;
use App\Services\PoliceHoldService;
use App\Support\DealRules;
use Illuminate\Http\Request;

class DisputeController extends Controller
{
    public function __construct(
        private DisputeService $disputes,
        private PoliceHoldService $policeHold,
    ) {}

    /**
     * POST /api/disputes/{dispute}/respond (multipart) - seller's side of the story.
     * Fields: response, evidence[] (0-5 images)
     */
    public function respond(Request $request, Dispute $dispute): DealResource
    {
        $data = $request->validate(DealRules::respond());

        $this->disputes->respond($dispute, $request->user(), $data['response'], $request->file('evidence', []));

        return new DealResource($dispute->deal->load(DealController::DETAIL_RELATIONS));
    }

    /**
     * POST /api/disputes/{dispute}/police (multipart) - police hold: buyer or seller uploads their police report
     * or, later, the police result. Fields: kind (report|result), report_number, file (jpg/png/pdf), note
     */
    public function police(Request $request, Dispute $dispute): DealResource
    {
        $data = $request->validate(DealRules::police());

        $this->policeHold->uploadPoliceDocument($dispute, $request->user(), $data['kind'], $data['report_number'], $request->file('file'), $data['note'] ?? null);

        return new DealResource($dispute->deal->load(DealController::DETAIL_RELATIONS));
    }

    /**
     * POST /api/evidence-requests/{evidenceRequest}/answer (multipart) - buyer or seller answers the admin's question.
     * Fields: answer, evidence[] (0-5 images)
     */
    public function answer(Request $request, EvidenceRequest $evidenceRequest): DealResource
    {
        $data = $request->validate(DealRules::answerRequest());

        $this->disputes->answerRequest($evidenceRequest, $request->user(), $data['answer'], $request->file('evidence', []));

        return new DealResource($evidenceRequest->dispute->deal->load(DealController::DETAIL_RELATIONS));
    }
}
