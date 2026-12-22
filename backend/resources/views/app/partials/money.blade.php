{{-- RM amount with tabular figures. Usage: @include('app.partials.money', ['amount' => '4500.00']) --}}
<span class="money"><span class="rm">RM</span> {{ number_format((float) $amount, 2) }}</span>
