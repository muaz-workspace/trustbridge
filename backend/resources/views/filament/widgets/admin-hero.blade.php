{{-- Dashboard header: same look as the app's Home (gradient in the role's colour, white text). Styles: filament/theme.blade.php --}}
<x-filament-widgets::widget>
    <div class="tb-hero">
        <div class="tb-hero-top">
            <div class="tb-hero-logo">
                <x-filament::icon :icon="$icon" />
            </div>
            <div>
                <div class="tb-hero-greeting">{{ $greeting }},</div>
                <div class="tb-hero-name">{{ $name }}</div>
            </div>
        </div>
        <span class="tb-pill">
            <x-filament::icon icon="heroicon-s-check-badge" />
            {{ $role }}
        </span>
        <span class="tb-hero-job">{{ $job }}</span>
        <div class="tb-hero-stats">
            @foreach ($stats as $stat)
                <div class="tb-hero-stat">
                    <div class="tb-hero-stat-value">{{ $stat['value'] }}</div>
                    <div class="tb-hero-stat-label">{{ $stat['label'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
