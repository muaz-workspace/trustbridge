<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VerificationResource;
use App\Services\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    /** Actions the app can ask the user to do in the face video. */
    private const LIVENESS_ACTIONS = 'turn_left|turn_right|blink|smile|nod';

    public function __construct(private VerificationService $verifications) {}

    /**
     * POST /api/verification  (multipart/form-data)
     * Fields: full_name, ic_number, liveness_challenge, ic_front (image), ic_back (image), face_video (video)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            // Malaysian MyKad: 12 digits, dashes optional (900101-14-5678 or 900101145678)
            'ic_number' => ['required', 'string', 'regex:/^\d{6}-?\d{2}-?\d{4}$/'],
            // 1 to 5 actions separated by commas, e.g. "turn_left,blink"
            'liveness_challenge' => [
                'required', 'string',
                'regex:/^('.self::LIVENESS_ACTIONS.')(,('.self::LIVENESS_ACTIONS.')){0,4}$/',
            ],
            'ic_front' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],   // max 5 MB
            'ic_back' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'face_video' => ['required', 'file', 'mimetypes:video/mp4,video/quicktime,video/3gpp', 'max:20480'], // max 20 MB
        ]);

        // Always store the IC number in one format: 900101-14-5678
        $digits = preg_replace('/\D/', '', $data['ic_number']);
        $data['ic_number'] = substr($digits, 0, 6).'-'.substr($digits, 6, 2).'-'.substr($digits, 8, 4);

        $verification = $this->verifications->submit(
            $request->user(),
            $data,
            $request->file('ic_front'),
            $request->file('ic_back'),
            $request->file('face_video'),
        );

        return response()->json([
            'verification_status' => $request->user()->fresh()->verification_status,
            'latest' => new VerificationResource($verification),
        ], 201);
    }

    /** GET /api/verification - current status and the latest request (with reject reason). */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $latest = $user->latestVerification;

        return response()->json([
            'verification_status' => $user->verification_status,
            'latest' => $latest ? new VerificationResource($latest) : null,
        ]);
    }
}
