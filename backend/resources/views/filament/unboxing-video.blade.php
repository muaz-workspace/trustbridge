{{-- The buyer's unboxing video (admin-only private file route), or a note when it was not recorded. --}}
@php($video = $getState())
<div style="display: grid; gap: 0.5rem;">
    <p style="font-size: 0.875rem; font-weight: 500;">Unboxing video (buyer)</p>
    @if ($video)
        <video controls preload="metadata" style="max-height: 420px; max-width: 100%; border-radius: 0.5rem;">
            <source src="{{ $video['url'] }}">
            Your browser cannot play this video.
        </video>
        <p style="font-size: 0.75rem; opacity: 0.7;">Uploaded {{ $video['uploaded_at'] }}. Recorded in the app while opening the parcel.</p>
    @else
        <p style="font-size: 0.875rem; opacity: 0.7;">Not recorded. The buyer cannot confirm or dispute until they upload it.</p>
    @endif
</div>
