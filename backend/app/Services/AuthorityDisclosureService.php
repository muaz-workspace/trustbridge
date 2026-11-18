<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AuthorityRequest;
use App\Models\Deal;
use App\Models\IcAccessLog;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Releasing a user's identity to the authorities (PDPA: only for preventing / detecting crime or by court order).
 *
 *   1. record()  a super admin types in the official request (report number, letter reference, officer).
 *   2. export()  builds the disclosure PDF: IC details and photos, bank account, deals, reports, moderation.
 *
 * Rules: super admin only (gate 'disclose-to-authorities'); no export without a recorded request; every export
 * (also a repeat download) is counted and written to ic_access_logs as 'disclosed_to_authority'.
 */
class AuthorityDisclosureService
{
    /** @param array<string, mixed> $data validated form data */
    public function record(User $subject, User $admin, array $data): AuthorityRequest
    {
        $this->authorise($admin);
        if ($subject->isAdmin()) {
            throw new BusinessRuleException('Staff accounts are not disclosed here.', 'NOT_ALLOWED', 403);
        }
        if (! empty($data['deal_id']) && ! Deal::whereKey($data['deal_id'])
            ->where(fn ($q) => $q->where('seller_id', $subject->id)->orWhere('buyer_id', $subject->id))->exists()) {
            throw new BusinessRuleException('That deal does not belong to this user.', 'INVALID_DEAL', 422);
        }

        return AuthorityRequest::create([
            'subject_user_id' => $subject->id,
            'deal_id' => $data['deal_id'] ?? null,
            'agency' => $data['agency'],
            'report_number' => $data['report_number'],
            'request_reference' => $data['request_reference'],
            'officer_name' => $data['officer_name'],
            'officer_id' => $data['officer_id'] ?? null,
            'received_on' => $data['received_on'],
            'notes' => $data['notes'] ?? null,
            'admin_id' => $admin->id,
        ]);
    }

    /** The disclosure PDF as a string (the caller streams it as a download). */
    public function export(AuthorityRequest $request, User $admin): string
    {
        $this->authorise($admin);

        $subject = User::with(['verifications.reviewer', 'reportsReceived.reporter', 'moderationActions.admin'])
            ->find($request->subject_user_id);
        $verification = $subject?->verifications->sortByDesc('id')->first();

        $deals = $subject
            ? $subject->allDeals()->with(['seller', 'buyer'])->orderByDesc('created_at')->get()
            : collect();
        $deal = $request->deal?->load(['seller', 'buyer', 'shipment', 'dispute', 'events.actor']);

        // IC photos go into the PDF as data URIs (they live in private storage, there is no public URL)
        $image = function (?string $path): ?string {
            if (! $path || ! Storage::disk('local')->exists($path)) {
                return null;
            }

            return 'data:'.(Storage::disk('local')->mimeType($path) ?: 'image/jpeg').';base64,'.base64_encode(Storage::disk('local')->get($path));
        };

        $request->increment('export_count');
        $request->forceFill(['last_exported_at' => now()])->save();

        // Written every time (no 5-minute de-duplication here): each release to an outside party must be traceable.
        IcAccessLog::create([
            'admin_id' => $admin->id,
            'subject_user_id' => $request->subject_user_id,
            'verification_id' => $verification?->id,
            'action' => 'disclosed_to_authority',
            'ip_address' => request()?->ip(),
        ]);

        return Pdf::loadView('pdf.authority-disclosure', [
            'request' => $request->fresh(['admin']),
            'subject' => $subject,
            'verification' => $verification,
            'icFront' => $image($verification?->ic_front_path),
            'icBack' => $image($verification?->ic_back_path),
            'deals' => $deals,
            'deal' => $deal,
            'admin' => $admin,
        ])->setPaper('a4')->output();
    }

    public static function fileName(AuthorityRequest $request): string
    {
        return 'TrustBridge-disclosure-'.preg_replace('/[^A-Za-z0-9-]+/', '-', $request->report_number).'.pdf';
    }

    private function authorise(User $admin): void
    {
        if (! $admin->can('disclose-to-authorities')) {
            throw new BusinessRuleException('Only a super admin can release data to the authorities.', 'NOT_ALLOWED', 403);
        }
    }
}
