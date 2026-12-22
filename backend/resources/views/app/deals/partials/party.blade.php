{{-- One party of the deal: name, verified, flagged, rating, area. $p = PartyResource array or null; $label = Seller / Buyer --}}
<div>
    <div class="row-sub">{{ $label }}{{ $isMe ? ' (you)' : '' }}</div>
    @if ($p)
        <div class="row-title">
            @if (! $isMe)<a href="{{ route('app.users.show', ['user' => $p['id'], 'deal' => $dealId]) }}">{{ $p['name'] }}</a>@else{{ $p['name'] }}@endif
            @if ($p['is_verified'])<span class="status status-done">Verified</span>@endif
            @if ($p['is_flagged'])<span class="status status-problem">Flagged by admin</span>@endif
        </div>
        <div class="row-sub">
            @if (($p['rating']['count'] ?? 0) > 0) Rated {{ $p['rating']['average'] }} from {{ $p['rating']['count'] }} {{ \Illuminate\Support\Str::plural('deal', $p['rating']['count']) }}. @endif
            {{ $p['area'] ? $p['area'].', GPS detected '.\App\Support\WebDeal::ago($p['area_updated_at']) : 'Location not detected' }}
        </div>
    @else
        <div class="row-title muted">Nobody yet</div>
    @endif
</div>
