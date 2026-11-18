<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserReport;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    /** POST /api/users/{user}/report (multipart: reason, description, deal_id?, photos[] up to 3) */
    public function store(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(UserReport::REASONS)],
            'description' => ['required', 'string', 'max:2000'],
            'deal_id' => ['nullable', 'integer'],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $this->reports->create($request->user(), $user, $data['reason'], $data['description'], $data['deal_id'] ?? null, $request->file('photos', []));

        return response()->json(['message' => 'Thank you. An admin will review your report.'], 201);
    }
}
