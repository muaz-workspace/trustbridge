@extends('layouts.app')
@section('title', $p['name'])

@section('content')
<div class="page-head">
    <div>
        <h1>{{ $p['name'] }}</h1>
        <p>
            @if ($p['is_verified'])<span class="status status-done">Verified</span>@endif
            @if ($p['is_flagged'])<span class="status status-problem">Flagged by admin</span>@endif
            Member since {{ \Illuminate\Support\Carbon::parse($p['member_since'])->format('M Y') }}.
            {{ $p['area'] ? $p['area'].', GPS detected '.\App\Support\WebDeal::ago($p['area_updated_at']).'.' : '' }}
        </p>
    </div>
    @if ($p['avatar_url'])<img src="{{ $p['avatar_url'] }}" alt="" width="64" height="64" class="avatar">@endif
</div>

<dl class="figures">
    <div><dt>Rating</dt><dd>{{ ($p['rating']['count'] ?? 0) > 0 ? $p['rating']['average'].' / 5' : 'None yet' }}</dd></div>
    <div><dt>Deals completed</dt><dd>{{ $p['deals_completed'] }}</dd></div>
    <div><dt>Disputes</dt><dd>{{ $p['disputes'] }}</dd></div>
</dl>

<section class="block">
    <h2>Reviews</h2>
    @if (count($p['reviews']) === 0)
        <p class="empty">No reviews yet.</p>
    @else
        <div class="rows">
            @foreach ($p['reviews'] as $r)
                <div>
                    <div>
                        <div class="row-title">{{ $r['rating'] }} / 5 from {{ $r['from'] }}</div>
                        @if ($r['comment'])<div class="row-sub">{{ $r['comment'] }}</div>@endif
                    </div>
                    <div class="row-end muted small">as {{ $r['as'] }}, {{ \App\Support\WebDeal::ago($r['at']) }}</div>
                </div>
            @endforeach
        </div>
    @endif
</section>

@unless ($p['is_me'])
    <details class="more gap-top">
        <summary>Report this user</summary>
        <form method="POST" action="{{ route('app.users.report', $subject) }}" enctype="multipart/form-data" class="form">
            @csrf
            @if ($dealId)<input type="hidden" name="deal_id" value="{{ $dealId }}">@endif
            <div class="field">
                <label for="report-reason">Reason</label>
                <select id="report-reason" name="reason" required>
                    @foreach (['scam' => 'Scam', 'fake_item' => 'Fake item', 'abusive' => 'Abusive', 'no_show' => 'Did not turn up or reply', 'other' => 'Other'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="report-desc">What happened?</label>
                <textarea id="report-desc" name="description" required maxlength="2000"></textarea>
            </div>
            <div class="field">
                <label for="report-photos">Photos (up to 3, optional)</label>
                <input id="report-photos" name="photos[]" type="file" accept="image/jpeg,image/png" multiple>
            </div>
            <div class="actions"><button type="submit" class="btn btn-danger">Send report</button></div>
        </form>
    </details>
@endunless
@endsection
