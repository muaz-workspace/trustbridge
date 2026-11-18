{{-- Work queue (NeedsAction): the main part of the dashboard. Longest wait first. Styles: filament/theme.blade.php --}}
<x-filament-widgets::widget>
    <section class="tb-panel">
        <div class="tb-panel-head">
            <h2 class="tb-panel-title">Waiting on you</h2>
            @if (count($items))
                <span class="tb-panel-meta">{{ collect($items)->sum('count') }} open · longest wait first</span>
            @endif
        </div>

        @forelse ($items as $item)
            <a href="{{ $item['url'] }}" class="tb-queue-row @if ($loop->first) is-next @endif">
                <span class="tb-queue-count">{{ $item['count'] }}</span>
                <span class="tb-queue-text">
                    <span class="tb-queue-title">{{ $item['title'] }}</span>
                    <span class="tb-queue-sub">{{ $item['subtitle'] }}</span>
                </span>
                <span class="tb-queue-wait">
                    @if ($item['oldest'])
                        <span class="tb-queue-wait-label">Oldest waiting</span>
                        <time datetime="{{ $item['oldest_at']->toIso8601String() }}" title="{{ $item['oldest_at']->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i a') }}">{{ $item['oldest'] }}</time>
                    @endif
                </span>
                <span class="tb-queue-go">{{ $item['button'] }}</span>
            </a>
        @empty
            <div class="tb-queue-empty">
                <p class="tb-queue-title">Nothing is waiting for you</p>
                <p class="tb-queue-sub">New verifications, disputes, payouts and reports show up here as soon as they arrive.</p>
            </div>
        @endforelse
    </section>
</x-filament-widgets::widget>
