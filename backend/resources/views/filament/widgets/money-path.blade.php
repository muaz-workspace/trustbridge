{{-- Dashboard side panel (MoneyPath): the escrow path with real counts. Styles: filament/theme.blade.php --}}
<x-filament-widgets::widget>
    <section class="tb-panel">
        <h2 class="tb-panel-title">{{ $title }}</h2>

        <ol class="tb-path">
            @foreach ($before as $stage)
                @include('filament.partials.path-stage', ['stage' => $stage, 'unit' => $unit])
            @endforeach

            @if ($group)
                <li class="tb-path-group">
                    <a href="{{ $group['url'] }}" class="tb-path-group-head">
                        <span class="tb-stage-dot" aria-hidden="true"></span>
                        <span>{{ $group['label'] }}</span>
                        @include('filament.partials.money', ['amount' => $group['amount']])
                    </a>
                    <ol>
                        @foreach ($group['stages'] as $stage)
                            @include('filament.partials.path-stage', ['stage' => $stage, 'unit' => $unit])
                        @endforeach
                    </ol>
                </li>
            @endif

            @foreach ($after as $stage)
                @include('filament.partials.path-stage', ['stage' => $stage, 'unit' => $unit])
            @endforeach
        </ol>

        @if ($aside)
            <h3 class="tb-path-aside-title">{{ $asideTitle }}</h3>
            <ul class="tb-path tb-path-aside">
                @foreach ($aside as $stage)
                    @include('filament.partials.path-stage', ['stage' => $stage, 'unit' => $unit])
                @endforeach
            </ul>
        @endif
    </section>
</x-filament-widgets::widget>
