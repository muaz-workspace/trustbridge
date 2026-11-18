{{-- One stage on the dashboard path (MoneyPath). state: todo / held / problem / action / done / stopped --}}
<li class="tb-stage tb-stage-{{ $stage['state'] }} @if (! $stage['count']) is-empty @endif">
    <a href="{{ $stage['url'] }}" class="tb-stage-link">
        <span class="tb-stage-dot" aria-hidden="true"></span>
        <span class="tb-stage-label">
            {{ $stage['label'] }}
            @if ($stage['note'])
                <span class="tb-stage-note">{{ $stage['note'] }}</span>
            @endif
        </span>
        <span class="tb-stage-figures">
            <span class="tb-stage-count">{{ $stage['count'] }} {{ \Illuminate\Support\Str::plural($unit, $stage['count']) }}</span>
            @if ($stage['amount'] !== null && $stage['count'])
                @include('filament.partials.money', ['amount' => $stage['amount']])
            @endif
        </span>
    </a>
</li>
