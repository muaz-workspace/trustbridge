{{-- Under the page title in the gradient header (see App\Filament\Support\Hero). Spans only: Filament wraps this in <p>. --}}
<span class="tb-ph">
    @if ($avatarUrl || $initials)
        <span class="tb-ph-avatar">
            @if ($avatarUrl)
                <img src="{{ $avatarUrl }}" alt="">
            @else
                {{ $initials }}
            @endif
        </span>
    @endif
    <span class="tb-ph-body">
        @if ($text)
            <span class="tb-ph-text">{{ $text }}</span>
        @endif
        @if ($pills)
            <span class="tb-ph-pills">
                @foreach ($pills as $pill)
                    <span class="tb-ph-pill tb-ph-pill-{{ $pill['tone'] }}">{{ $pill['label'] }}</span>
                @endforeach
            </span>
        @endif
    </span>
</span>
@if ($stats)
    <span class="tb-ph-stats">
        @foreach ($stats as $stat)
            <span class="tb-hero-stat">
                <span class="tb-hero-stat-value">{{ $stat['value'] }}</span>
                <span class="tb-hero-stat-label">{{ $stat['label'] }}</span>
            </span>
        @endforeach
    </span>
@endif
