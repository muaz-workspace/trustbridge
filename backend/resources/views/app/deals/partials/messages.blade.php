{{-- Chat messages, oldest first. Also served alone by GET /app/deals/{id}/chat (the page refreshes it every 10 s). --}}
<span hidden data-last-id="{{ $messages->last()?->id ?? 0 }}"></span>
@forelse ($messages as $m)
    @if ($m->user_id === null)
        <div class="msg msg-system">{{ $m->body }}</div>
    @else
        <div class="msg {{ $m->user_id === $user->id ? 'msg-mine' : '' }}">
            @if ($m->body)<div class="msg-body">{{ $m->body }}</div>@endif
            @if ($m->photo_path)
                <a href="{{ \App\Support\SignedLink::make('files.chat-photo', ['message' => $m->id], minutes: 30) }}" target="_blank" rel="noopener">
                    <img src="{{ \App\Support\SignedLink::make('files.chat-photo', ['message' => $m->id], minutes: 30) }}" alt="Photo from {{ $m->user?->name }}" loading="lazy" width="220" height="165">
                </a>
            @endif
            <div class="msg-meta">{{ $m->user_id === $user->id ? 'You' : $m->user?->name }}, {{ $m->created_at->timezone('Asia/Kuala_Lumpur')->format('j M, g:i a') }}</div>
        </div>
    @endif
@empty
    <p class="muted small">No messages yet. Say hello and agree on the details here, not on WhatsApp, so the admin can see it if there is a problem.</p>
@endforelse
