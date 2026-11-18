{{-- "Needs your action" rows, like the app's Home. Styles: filament/theme.blade.php --}}
<x-filament-widgets::widget>
    <div class="tb-section-title">
        Needs your action
        @if (count($items))
            <span class="tb-count">{{ collect($items)->sum('count') }}</span>
        @endif
    </div>

    @forelse ($items as $item)
        <a href="{{ $item['url'] }}" class="tb-action tb-tone-{{ $item['tone'] }}">
            <span class="tb-bubble"><x-filament::icon :icon="$item['icon']" /></span>
            <span class="tb-action-text">
                <span class="tb-action-title">{{ $item['title'] }} <span class="tb-action-count">{{ $item['count'] }}</span></span>
                <span class="tb-action-sub">{{ $item['subtitle'] }}</span>
                @if ($item['oldest'])
                    <span class="tb-action-wait"><x-filament::icon icon="heroicon-s-clock" /> {{ $item['oldest'] }}</span>
                @endif
            </span>
            <span class="tb-action-btn">{{ $item['button'] }}</span>
        </a>
    @empty
        <div class="tb-action tb-tone-green tb-all-clear">
            <span class="tb-bubble"><x-filament::icon icon="heroicon-o-check-circle" /></span>
            <span class="tb-action-text">
                <span class="tb-action-title">All clear</span>
                <span class="tb-action-sub">Nothing is waiting for you right now.</span>
            </span>
        </div>
    @endforelse
</x-filament-widgets::widget>
