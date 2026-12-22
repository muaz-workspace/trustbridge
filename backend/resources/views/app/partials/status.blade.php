{{-- Deal status as words. Teal only while the money is held by Stripe; red for problems; green when finished. --}}
@php
    $class = match (true) {
        in_array($status, ['FUNDS_HELD', 'SHIPPED'], true) => 'status-held',
        in_array($status, ['DISPUTED', 'RETURN_REQUESTED', 'RETURN_SHIPPED'], true) => 'status-problem',
        in_array($status, ['COMPLETED'], true) => 'status-done',
        default => '',
    };
@endphp
<span class="status {{ $class }}">{{ \App\Support\WebDeal::status($status) }}</span>
