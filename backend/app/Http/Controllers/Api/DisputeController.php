<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DealResource;
use App\Models\Dispute;
use App\Services\DisputeService;
use Illuminate\Http\Request;

class DisputeController extends Controller
{
    public function __construct(private DisputeService $disputes) {}

    /**
     * POST /api/disputes/{dispute}/respond (multipart) - seller's side of the story.
     * Fields: response, evidence[] (0-5 images)
     */
    public function respond(Request $request, Dispute $dispute): DealResource
    {
        $data = $request->validate([
            'response' => ['required', 'string', 'max:2000'],
            'evidence' => ['nullable', 'array', 'max:5'],
            'evidence.*' => ['image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $this->disputes->respond($dispute, $request->user(), $data['response'], $request->file('evidence', []));

        return new DealResource($dispute->deal->load(DealController::DETAIL_RELATIONS));
    }

    /**
     * POST /api/evidence-requests/{evidenceRequest}/answer (multipart) - buyer or seller answers the admin's question.
     * Fields: answer, evidence[] (0-5 images)
     */
    public function answer(Request $request, \App\Models\EvidenceRequest $evidenceRequest): DealResource
    {
        $data = $request->validate([
            'answer' => ['required', 'string', 'max:2000'],
            'evidence' => ['nullable', 'array', 'max:5'],
            'evidence.*' => ['image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $this->disputes->answerRequest($evidenceRequest, $request->user(), $data['answer'], $request->file('evidence', []));

        return new DealResource($evidenceRequest->dispute->deal->load(DealController::DETAIL_RELATIONS));
    }
}
