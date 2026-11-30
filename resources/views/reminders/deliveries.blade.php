@extends('layouts.app')

@section('title', 'Delivery history')

@section('content')
@php
    $pill = ['sent' => 'bg-green-600/10 text-green-800', 'failed' => 'bg-red-500/10 text-red-700', 'skipped' => 'bg-amber-500/10 text-amber-800', 'retried' => 'bg-canvas text-muted'];
    $label = ['sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'No phone/email', 'retried' => 'Retried'];
    $link = fn (array $over) => route('reminders.deliveries', array_filter(array_merge(request()->only(['channel', 'reminder', 'q']), $over) + ['wedding' => $wedding]));
@endphp

<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
        <p class="eyebrow">Communications</p>
        <h1 class="font-serif text-3xl mt-1 text-inktext">Delivery history</h1>
        <p class="text-sm text-muted mt-1">Every SMS and email sent from Messages, newest first. "Sent" means the gateway accepted it.</p>
    </div>
    <a href="{{ route('reminders.index', $wedding) }}" class="btn-ghost text-xs">← Messages</a>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
    @foreach(['sent', 'failed', 'skipped', 'retried'] as $st)
        <a href="{{ $link(['status' => ($filters['status'] ?? null) === $st ? null : $st]) }}"
           class="card p-4 hover:border-gold {{ ($filters['status'] ?? null) === $st ? 'ring-1 ring-gold' : '' }}" @if(($filters['status'] ?? null) === $st) aria-current="true" @endif>
            <p class="text-xs text-muted">{{ $label[$st] }}</p>
            <p class="font-serif text-3xl mt-1 {{ $st === 'failed' && ($counts[$st] ?? 0) ? 'text-red-600' : 'text-inktext' }}">{{ number_format($counts[$st] ?? 0) }}</p>
        </a>
    @endforeach
</div>

@if($withFailures->isNotEmpty())
    <div class="card p-4 mb-6 border-red-300">
        <p class="text-sm font-medium mb-2">Messages with failed deliveries</p>
        @foreach($withFailures as $r)
            <div class="flex flex-wrap items-center justify-between gap-2 py-1.5 text-sm">
                <a href="{{ $link(['reminder' => $r->id, 'status' => 'failed']) }}" class="hover:text-gold">{{ $r->name }} · <span class="text-red-600">{{ $r->failed_count }} failed</span></a>
                <form method="POST" action="{{ route('reminders.retry', [$wedding, $r]) }}" onsubmit="return confirm('Send again to the {{ $r->failed_count }} failed recipient(s)?')">@csrf
                    <button class="btn-gold text-xs">Retry failed</button>
                </form>
            </div>
        @endforeach
    </div>
@endif

<form method="GET" class="card p-4 mb-4 flex flex-wrap gap-2 items-center">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name or number" class="lux-input flex-1 min-w-48" aria-label="Search">
    <select name="status" class="lux-input w-40" aria-label="Status">
        <option value="">All statuses</option>
        @foreach($label as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
    </select>
    <select name="channel" class="lux-input w-32" aria-label="Channel">
        <option value="">SMS + email</option>
        <option value="sms" @selected(($filters['channel'] ?? '') === 'sms')>SMS</option>
        <option value="email" @selected(($filters['channel'] ?? '') === 'email')>Email</option>
    </select>
    <select name="reminder" class="lux-input w-56" aria-label="Message">
        <option value="">All messages</option>
        @foreach($reminders as $r)<option value="{{ $r->id }}" @selected((int) ($filters['reminder'] ?? 0) === $r->id)>{{ $r->name }}</option>@endforeach
    </select>
    <button class="btn-gold text-xs">Filter</button>
    @if(array_filter($filters))<a href="{{ route('reminders.deliveries', $wedding) }}" class="btn-ghost text-xs">Clear</a>@endif
</form>

<div class="card overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="text-left text-xs text-muted border-b border-line">
            <tr><th class="px-4 py-3">Time</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Number / email</th><th class="px-4 py-3">Message</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Reason</th></tr>
        </thead>
        <tbody>
            @forelse($logs as $log)
                <tr class="border-b border-line last:border-0 align-top">
                    <td class="px-4 py-3 whitespace-nowrap text-muted">{{ $log->created_at->format('j M, H:i') }}</td>
                    <td class="px-4 py-3">{{ $log->recipient_name ?: ($log->guest?->fullName() ?? $log->pledge?->pledger_name ?? '—') }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $log->recipient }} <span class="text-xs text-muted">{{ strtoupper($log->channel) }}</span></td>
                    <td class="px-4 py-3"><a href="{{ $link(['reminder' => $log->reminder_id]) }}" class="hover:text-gold">{{ $log->reminder?->name }}</a></td>
                    <td class="px-4 py-3"><span class="text-xs px-2 py-0.5 rounded-full whitespace-nowrap {{ $pill[$log->status] ?? '' }}">{{ $label[$log->status] ?? ucfirst($log->status) }}</span></td>
                    <td class="px-4 py-3 text-xs text-muted max-w-xs break-words">{{ $log->error }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-muted">No deliveries match.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
