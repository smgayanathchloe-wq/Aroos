@extends('layouts.app')

@section('title', 'Invitation cards')

@push('head')
<link href="{{ \App\Invitations\Design::fontsUrl() }}" rel="stylesheet">
<style>.thumb { overflow: hidden; display: flex; align-items: flex-start; justify-content: center; background: #F2EDE4; border-radius: .6rem; height: 230px; padding: 10px; } .thumb > div { transform-origin: top center; }</style>
@endpush

@section('content')
@php
    $sample = \App\Invitations\Design::values($wedding, []);
    $canEdit = auth()->user()->canEditWedding($wedding);
@endphp

<div class="flex flex-wrap items-end justify-between gap-4 mb-8">
    <div>
        <p class="eyebrow">Invitations</p>
        <h1 class="font-serif text-4xl">Invitation cards</h1>
        <p class="text-sm text-muted mt-1">Design a card once. Each guest gets their own copy with their name and an entrance QR code that ushers scan at the venue.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('checkin.scanner', $wedding) }}" class="btn-gold">📷 Scan guests at the door</a>
        <a href="{{ route('checkin.index', $wedding) }}" class="btn-ghost">Check-in list</a>
    </div>
</div>

{{-- 1. The wedding's designs --}}
<section class="mb-10">
    <h2 class="font-serif text-2xl mb-3">Your designs</h2>
    @if($designs->isEmpty())
        <p class="text-sm text-muted card p-5">No design yet. Pick a template below to start.</p>
    @else
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($designs as $d)
                <div class="card p-3 {{ $d->is_primary ? 'ring-2 ring-gold' : '' }}">
                    <div class="thumb" data-card='@json($d->card())'></div>
                    <div class="mt-3 flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-medium truncate">{{ $d->name }}</p>
                            <p class="text-xs text-muted">{{ rtrim(rtrim(number_format($d->width_mm, 1), '0'), '.') }}×{{ rtrim(rtrim(number_format($d->height_mm, 1), '0'), '.') }} mm · edited {{ $d->updated_at->diffForHumans() }}</p>
                        </div>
                        @if($d->is_primary)<span class="text-[10px] uppercase tracking-wider text-gold border border-gold/40 rounded px-1.5 shrink-0">Sent to guests</span>@endif
                    </div>
                    <div class="flex flex-wrap gap-1.5 mt-3 text-xs">
                        @if($canEdit)<a href="{{ route('invitations.edit', [$wedding, $d]) }}" class="btn-ghost !py-1 !px-3">Edit</a>@endif
                        <a href="{{ route('invitations.print', [$wedding, $d]) }}" target="_blank" class="btn-ghost !py-1 !px-3">Print all / PDF</a>
                        @if($canEdit && ! $d->is_primary)
                            <form method="POST" action="{{ route('invitations.settings', [$wedding, $d]) }}">@csrf @method('PATCH')<input type="hidden" name="primary" value="1"><button class="btn-ghost !py-1 !px-3">Use for guests</button></form>
                        @endif
                        @if($canEdit)
                            <form method="POST" action="{{ route('invitations.destroy', [$wedding, $d]) }}" onsubmit="return confirm('Delete this design?')">@csrf @method('DELETE')<button class="text-red-600 px-2 py-1">Delete</button></form>
                        @endif
                    </div>
                    @if(auth()->user()->isSuperAdmin())
                        <form method="POST" action="{{ route('invitations.template', [$wedding, $d]) }}" class="flex gap-1 mt-2 text-xs">@csrf
                            <select name="category" class="lux-input !py-1 text-xs" aria-label="Template category">@foreach(\App\Models\InvitationTemplate::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                            <button class="btn-ghost !py-1 !px-2 whitespace-nowrap">Add to library</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</section>

{{-- 2. Send to guests --}}
@if($primary)
<section class="mb-10">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
        <div>
            <h2 class="font-serif text-2xl">Send to guests</h2>
            <p class="text-xs text-muted">Using “{{ $primary->name }}”. WhatsApp opens on your phone or computer with the guest's personal card link. It is free and needs no setup.
                To send to many guests at once by SMS or email, use <a href="{{ route('reminders.index', $wedding) }}" class="underline">Messages</a> with <code>{invitation_link}</code>. Sent cards are ticked here automatically.</p>
        </div>
        <div class="flex gap-2 text-sm">
            @if($canEdit)<a href="{{ route('invitations.send', [$wedding, $primary]) }}" class="btn-gold">Send card images by WhatsApp</a>@endif
            <a href="{{ route('guests.import.index', $wedding) }}" class="btn-ghost">Import guests</a>
            <a href="{{ route('invitations.print', [$wedding, $primary, 'only' => 'not_sent']) }}" target="_blank" class="btn-ghost">Print not-sent</a>
            <a href="{{ route('invitations.print', [$wedding, $primary]) }}" target="_blank" class="btn-ghost">Print all</a>
        </div>
    </div>
    @if($guests->isEmpty())
        <p class="card p-5 text-sm text-muted">No guests yet. <a href="{{ route('guests.index', $wedding) }}" class="text-gold underline">Add guests</a> or <a href="{{ route('guests.import.index', $wedding) }}" class="text-gold underline">import them from Excel / CSV</a> to send personal cards.</p>
    @else
        <div class="card overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-muted border-b border-line"><tr><th class="p-3">Guest</th><th class="p-3">Phone</th><th class="p-3">RSVP</th><th class="p-3">Sent</th><th class="p-3">At venue</th><th class="p-3"></th></tr></thead>
                <tbody>
                @foreach($guests as $g)
                    <tr class="border-b border-line last:border-0">
                        <td class="p-3">{{ $g->fullName() }}@if($g->party_count > 1)<span class="text-xs text-muted"> · {{ $g->party_count }} people</span>@endif</td>
                        <td class="p-3 text-muted">{{ $g->phone ?: '—' }}</td>
                        <td class="p-3 text-xs">{{ ucfirst($g->rsvp_status) }}</td>
                        <td class="p-3 text-xs">@if($g->invite_sent_at)<span class="text-green-700">✓ {{ $g->invite_sent_at->format('j M H:i') }}</span>@else<span class="text-muted">Not sent</span>@endif</td>
                        <td class="p-3 text-xs">@if($g->checked_in_at)<span class="text-green-700">✓ {{ $g->checked_in_at->format('H:i') }}</span>@else<span class="text-muted">—</span>@endif</td>
                        <td class="p-3">
                            <div class="flex flex-wrap justify-end gap-1.5 text-xs">
                                <a href="{{ route('public.invitation', [$wedding->slug, $g->invite_token]) }}" target="_blank" class="btn-ghost !py-1 !px-2">View</a>
                                <a href="{{ route('invitations.print', [$wedding, $primary, 'guest' => $g->id]) }}" target="_blank" class="btn-ghost !py-1 !px-2">Print</a>
                                @if($canEdit)
                                    <form method="POST" action="{{ route('invitations.whatsapp', [$wedding, $g]) }}" target="_blank" @if($g->invite_sent_at) onsubmit="return confirm('Already sent on {{ $g->invite_sent_at->format('j M') }}. Send again?')" @endif>@csrf
                                        <button class="btn-ghost !py-1 !px-2" style="color:#128C7E">WhatsApp{{ $g->invite_sent_at ? ' again' : '' }}</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endif

{{-- 3. Template library --}}
@if($canEdit)
<section>
    <div class="flex flex-wrap items-end justify-between gap-3 mb-3">
        <h2 class="font-serif text-2xl">Start from a template</h2>
        <form method="GET" class="flex flex-wrap gap-2 text-sm">
            <input name="q" value="{{ request('q') }}" placeholder="Search templates" class="lux-input !w-48" aria-label="Search templates">
            <select name="category" class="lux-input !w-48" aria-label="Category" onchange="this.form.submit()">
                <option value="">All styles</option>
                @foreach(\App\Models\InvitationTemplate::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $l }}</option>@endforeach
            </select>
            <button class="btn-ghost">Search</button>
        </form>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <form method="POST" action="{{ route('invitations.store', $wedding) }}" class="card p-3 flex flex-col">@csrf
            <div class="thumb items-center text-muted text-sm">Blank A5 card</div>
            <p class="font-medium mt-3">Blank card</p>
            <button class="btn-ghost !py-1 mt-2 text-xs">Start blank</button>
        </form>
        @forelse($templates as $t)
            <form method="POST" action="{{ route('invitations.store', $wedding) }}" class="card p-3 flex flex-col">@csrf
                <input type="hidden" name="template_id" value="{{ $t->id }}">
                <div class="thumb" data-card='@json(['width' => $t->width_mm, 'height' => $t->height_mm] + $t->design)'></div>
                <p class="font-medium mt-3">{{ $t->name }}</p>
                <p class="text-xs text-muted">{{ \App\Models\InvitationTemplate::CATEGORIES[$t->category] ?? $t->category }}</p>
                <button class="btn-gold !py-1 mt-2 text-xs">Use this design</button>
            </form>
        @empty
            <p class="text-sm text-muted sm:col-span-2">No templates match.@if(auth()->user()->isSuperAdmin() && ! request()->hasAny(['q', 'category'])) Load the starter library with <code>php artisan db:seed --class=InvitationTemplateSeeder</code>.@endif</p>
        @endforelse
    </div>
</section>
@endif
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="{{ asset('js/invitation-card.js') }}?v=3"></script>
<script>
    (function () {
        const values = @json($sample);
        const qr = @json(route('public.checkin.scan', [$wedding->slug, 'SAMPLE']));
        document.querySelectorAll('.thumb[data-card]').forEach((box) => {
            const card = JSON.parse(box.dataset.card);
            const holder = document.createElement('div');
            box.appendChild(holder);
            InvitationCard.render(holder, card, values, qr);
            const scale = Math.min((box.clientWidth - 20) / (card.width * InvitationCard.MM), 210 / (card.height * InvitationCard.MM));
            holder.style.transform = 'scale(' + scale + ')';
            holder.style.width = card.width * InvitationCard.MM + 'px';
            holder.style.boxShadow = '0 4px 14px rgba(0,0,0,.12)';
        });
    })();
</script>
@endpush
