<?php

namespace App\Services\Concerns;

use App\Models\Deal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Dispute evidence photos: stored privately under deals/{code}/dispute (used by DisputeService and ReturnService). */
trait StoresDisputePhotos
{
    /**
     * @param  UploadedFile[]  $photos
     * @return string[] the stored paths
     */
    private function storePhotos(Deal $deal, array $photos): array
    {
        return array_map(
            fn (UploadedFile $photo) => $photo->store("deals/{$deal->code}/dispute", 'local'),
            $photos,
        );
    }

    /** Remove files saved before a failed database write, so no orphan files stay behind. */
    private function deleteFiles(array|string $paths): void
    {
        Storage::disk('local')->delete($paths);
    }
}
