{{-- Plays the face video from the admin-only private file route. --}}
<video controls preload="metadata" style="max-height: 420px; max-width: 100%; border-radius: 0.5rem;">
    <source src="{{ $getState() }}">
    Your browser cannot play this video.
</video>
