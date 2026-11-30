@extends('layouts.app')

@section('title', 'Import guests')

@section('content')
<div class="mb-6">
    <a href="{{ route('guests.index', $wedding) }}" class="text-sm text-muted hover:text-gold">← Guests</a>
    <h1 class="font-serif text-3xl mt-1">Import guests from Excel or CSV</h1>
    <p class="text-sm text-muted mt-1 max-w-2xl">Columns are matched by their header: <b>Guest Name</b> (or First / Last name), <b>Phone</b>, <b>Email</b>, <b>Party</b> (number of people), <b>Invitation Type</b> (family, friend…), <b>Side</b> (bride / groom). Nothing is saved until you confirm. Guests already on the list are skipped.</p>
</div>

@if($errors->any())<div class="mb-4 px-4 py-3 rounded-lg text-sm bg-red-50 border border-red-200 text-red-700">{{ $errors->first() }}</div>@endif

<form method="POST" action="{{ route('guests.import.preview', $wedding) }}" enctype="multipart/form-data" class="card p-5 flex flex-wrap items-center gap-3 mb-6">@csrf
    <input type="file" name="file" accept=".xlsx,.csv,.tsv,.txt" required class="text-sm" aria-label="Guest list file">
    <button class="btn-gold">Preview</button>
    <a href="{{ route('guests.import.template', $wedding) }}" class="text-sm text-gold underline ml-auto">Download example file</a>
</form>

@if($preview)
    @php $c = $preview['counts']; @endphp
    <div class="flex flex-wrap gap-3 mb-4 text-sm">
        <span class="px-3 py-1 rounded-full bg-green-50 text-green-800 border border-green-200">{{ $c['new'] }} new</span>
        @if($c['exists'] ?? 0)<span class="px-3 py-1 rounded-full bg-canvas border border-line">{{ $c['exists'] }} already on list (skipped)</span>@endif
        @if($c['duplicate'] ?? 0)<span class="px-3 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200">{{ $c['duplicate'] }} duplicate in file (skipped)</span>@endif
        @if($c['invalid'] ?? 0)<span class="px-3 py-1 rounded-full bg-red-50 text-red-700 border border-red-200">{{ $c['invalid'] }} invalid (skipped)</span>@endif
    </div>
    @foreach($preview['errors'] as $e)<p class="text-sm text-amber-700 mb-2">{{ $e }}</p>@endforeach

    <div class="card overflow-x-auto mb-4 max-h-[60vh]">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-muted border-b border-line sticky top-0 bg-white"><tr><th class="p-2">Row</th><th class="p-2">Name</th><th class="p-2">Phone</th><th class="p-2">Email</th><th class="p-2">Party</th><th class="p-2">Type</th><th class="p-2">Side</th><th class="p-2">Result</th></tr></thead>
            <tbody>
            @foreach($preview['rows'] as $r)
                <tr class="border-b border-line last:border-0 {{ $r['status'] === 'new' ? '' : 'text-muted' }}">
                    <td class="p-2">{{ $r['line'] }}</td>
                    <td class="p-2">{{ trim($r['first_name'].' '.$r['last_name']) ?: '—' }}</td>
                    <td class="p-2">{{ $r['phone'] }}</td>
                    <td class="p-2">{{ $r['email'] }}</td>
                    <td class="p-2">{{ $r['party_count'] }}</td>
                    <td class="p-2">{{ $r['group_label'] }}</td>
                    <td class="p-2">{{ ['partner_a' => $wedding->partner_a, 'partner_b' => $wedding->partner_b, 'both' => 'Both'][$r['side']] }}</td>
                    <td class="p-2 text-xs">
                        <span class="{{ ['new' => 'text-green-700', 'exists' => 'text-muted', 'duplicate' => 'text-amber-700', 'invalid' => 'text-red-600'][$r['status']] }}">{{ ['new' => 'Will add', 'exists' => 'Skip', 'duplicate' => 'Skip', 'invalid' => 'Skip'][$r['status']] }}</span>
                        @if($r['issues'])<span class="text-muted"> · {{ implode(' · ', $r['issues']) }}</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if($c['new'] > 0)
        <form method="POST" action="{{ route('guests.import.store', $wedding) }}">@csrf<button class="btn-gold">Import {{ $c['new'] }} guest(s)</button></form>
    @endif
@endif
@endsection
