<?php

namespace App\Support;

use App\Models\DealAgreement;
use App\Models\Dispute;
use App\Models\UserReport;
use Illuminate\Validation\Rule;

/**
 * Validation rules for the deal steps, in ONE place.
 * The app's API controllers and the web app's controllers both call these, e.g.
 *   $request->validate(DealRules::ship());
 * so a field can never be allowed in one and refused in the other.
 */
class DealRules
{
    public const CATEGORIES = ['camera', 'laptop', 'phone', 'watch', 'other'];

    public const CONDITIONS = ['new', 'like_new', 'good', 'fair'];

    /** 0-5 photos (jpg / png, 5 MB each) under the given field name. */
    public static function photos(string $field = 'evidence', int $max = 5): array
    {
        return [
            $field => ['nullable', 'array', "max:{$max}"],
            "{$field}.*" => ['image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    public static function create(): array
    {
        return [
            'role' => ['required', Rule::in(['buyer', 'seller'])],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'item_condition' => ['required', Rule::in(self::CONDITIONS)],
            // Stripe's minimum charge in MYR is RM2.00; max kept well under DECIMAL(10,2).
            'price' => ['required', 'decimal:0,2', 'min:2', 'max:100000'],
            'inspection_days' => ['required', 'integer', 'min:1', 'max:14'],
            ...self::photos('photos'),
        ];
    }

    public static function cancel(): array
    {
        return ['reason' => ['nullable', 'string', 'max:500']];
    }

    /** Seller ships: courier, tracking number, a photo of the parcel, optional serial no. / IMEI. */
    public static function ship(): array
    {
        return [
            'courier' => ['required', 'string', 'max:50'],
            'tracking_number' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-]+$/'],
            'proof_photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'serial_number' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-\/ ]+$/'],
        ];
    }

    /**
     * Unboxing video, max 60 MB. The app records mp4 / 3gp (mov from iPhones);
     * the web app records in the browser, which gives webm (Chrome, Firefox) or mp4 (Safari).
     */
    public static function unboxing(bool $web = false): array
    {
        $types = 'video/mp4,video/quicktime,video/3gpp'.($web ? ',video/webm' : '');

        return ['video' => ['required', 'file', "mimetypes:{$types}", 'max:61440']];
    }

    /** Buyer sends the item back (refund after return). */
    public static function shipReturn(): array
    {
        return [
            'courier' => ['required', 'string', 'max:50'],
            'tracking_number' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9\-]+$/'],
            'proof_photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    public static function returnProblem(): array
    {
        return ['description' => ['required', 'string', 'max:2000'], ...self::photos()];
    }

    public static function dispute(): array
    {
        return [
            'reason' => ['required', Rule::in(Dispute::REASONS)],
            'description' => ['required', 'string', 'max:2000'],
            ...self::photos(),
        ];
    }

    public static function respond(): array
    {
        return ['response' => ['required', 'string', 'max:2000'], ...self::photos()];
    }

    public static function answerRequest(): array
    {
        return ['answer' => ['required', 'string', 'max:2000'], ...self::photos()];
    }

    public static function police(): array
    {
        return [
            'kind' => ['required', Rule::in(['report', 'result'])],
            'report_number' => ['required', 'string', 'max:60'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function chatMessage(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    public static function agreement(): array
    {
        return [
            'outcome' => ['required', Rule::in(DealAgreement::OUTCOMES)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function detailRequest(): array
    {
        return [
            'stage' => ['required', 'integer', 'in:1,2'],
            'reason' => ['required', 'string', 'max:1000'],
            'police_report_number' => ['required_if:stage,2', 'nullable', 'string', 'max:60'],
            'police_report' => ['required_if:stage,2', 'nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ];
    }

    public static function review(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function report(): array
    {
        return [
            'reason' => ['required', Rule::in(UserReport::REASONS)],
            'description' => ['required', 'string', 'max:2000'],
            'deal_id' => ['nullable', 'integer'],
            ...self::photos('photos', 3),
        ];
    }

    public static function payout(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_holder' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,20}$/'], // digits only
        ];
    }
}
