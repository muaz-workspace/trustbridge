<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\DetailRequest;
use App\Services\DetailRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Ask the admin for the other party's details (DetailRequestService). */
class DetailRequestController extends Controller
{
    public function __construct(private DetailRequestService $requests) {}

    /** GET /api/deals/{deal}/detail-requests - my requests for this deal, with released details while not expired. */
    public function index(Request $request, Deal $deal): JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->id, [$deal->buyer_id, $deal->seller_id], true), 403);

        $mine = DetailRequest::where(['deal_id' => $deal->id, 'requester_id' => $user->id])->latest('id')->get();

        return response()->json(['data' => $mine->map(fn (DetailRequest $r) => [
            'id' => $r->id,
            'stage' => $r->stage,
            'status' => $r->status,          // pending / approved / rejected
            'admin_note' => $r->admin_note,
            'asked_at' => $r->created_at,
            'expires_at' => $r->expires_at,
            'details' => DetailRequestService::released($r), // null unless approved and not expired
        ])]);
    }

    /** POST /api/deals/{deal}/detail-requests (multipart) - stage, reason; stage 2 also police_report_number + police_report */
    public function store(Request $request, Deal $deal): JsonResponse
    {
        $data = $request->validate([
            'stage' => ['required', 'integer', 'in:1,2'],
            'reason' => ['required', 'string', 'max:1000'],
            'police_report_number' => ['required_if:stage,2', 'nullable', 'string', 'max:60'],
            'police_report' => ['required_if:stage,2', 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);
        $r = $this->requests->request($deal, $request->user(), (int) $data['stage'], $data['reason'], $data['police_report_number'] ?? null, $request->file('police_report'));

        return response()->json(['data' => ['id' => $r->id, 'stage' => $r->stage, 'status' => $r->status]], 201);
    }

    /** GET /api/files/detail-ic/{detailRequest} (signed, 30 min) - the other party's IC front photo, stage 2 released only. */
    public function icPhoto(DetailRequest $detailRequest): BinaryFileResponse
    {
        abort_unless($detailRequest->stage === 2 && $detailRequest->isReleased(), 404);
        $path = DetailRequestService::approvedVerification($detailRequest->subject)?->ic_front_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store']);
    }
}
