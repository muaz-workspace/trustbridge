<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The public website: the home page and the demo APK download.
 *
 * The APK is not in Git. Build it (see android/README.md "Demo APK") and copy it to
 * backend/storage/app/private/apk/TrustBridge-demo.apk. Without that file the home page
 * hides every download button and /download answers 404.
 */
class SiteController extends Controller
{
    public const APK_PATH = 'apk/TrustBridge-demo.apk'; // on the "local" disk = storage/app/private

    public function home(): View
    {
        return view('site.home', [
            'apk' => self::apkInfo(),
            'dispatchDays' => config('trustbridge.dispatch_days'),
            'returnDays' => config('trustbridge.return_days'),
            'returnCheckDays' => config('trustbridge.return_check_days'),
        ]);
    }

    /** ['size' => '38 MB'] when the APK is there, else null. Also used by the /join page. */
    public static function apkInfo(): ?array
    {
        $disk = Storage::disk('local');

        if (! $disk->exists(self::APK_PATH)) {
            return null;
        }

        return ['size' => max(1, (int) round($disk->size(self::APK_PATH) / 1_000_000)).' MB'];
    }

    /** GET /download: the demo APK, with the type Android needs to offer "Install". */
    public function download(): BinaryFileResponse
    {
        abort_unless(Storage::disk('local')->exists(self::APK_PATH), 404);

        return response()->download(
            Storage::disk('local')->path(self::APK_PATH),
            'TrustBridge-demo.apk',
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}
