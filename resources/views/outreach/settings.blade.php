@extends('layouts.app')

@section('title', 'AI Outreach Settings')

@section('content')
<h1 class="font-serif text-3xl mb-6">AI Outreach Settings</h1>
@include('outreach._tabs')

@php $faqs = old('faqs', $config->get('wedding.extra_faqs', [])); @endphp

<div class="grid xl:grid-cols-2 gap-6">
    <form method="POST" action="{{ route('outreach.settings.update', $wedding) }}" class="space-y-6">
        @csrf @method('PUT')

        <div class="card p-5 space-y-3">
            <p class="eyebrow">This wedding</p>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $config->get('enabled')))> Outreach is on for this wedding</label>
            <div class="grid md:grid-cols-2 gap-3">
                <label class="text-xs text-muted">Committee name (used as @{{org_name}})<input name="org_name" value="{{ old('org_name', $config->get('branding.org_name')) }}" class="lux-input mt-1" placeholder="Kamati ya Harusi ya ..."></label>
                <label class="text-xs text-muted">Default language
                    <select name="language" class="lux-input mt-1">
                        @foreach(['sw' => 'Kiswahili', 'en' => 'English'] as $code => $label)<option value="{{ $code }}" @selected(old('language', $config->language()) === $code)>{{ $label }}</option>@endforeach
                    </select>
                </label>
            </div>
            <p class="text-xs text-muted">The AI model, the WhatsApp/SMS/call number, calling hours and follow-up rules are set by the platform administrator for all weddings.</p>
        </div>

        <div class="card p-5 space-y-3">
            <p class="eyebrow">What the assistant can tell guests</p>
            <div class="grid md:grid-cols-2 gap-3">
                @foreach($weddingFields as $field => $label)
                    <label class="text-xs text-muted">{{ $label }}<input name="wedding[{{ $field }}]" value="{{ old("wedding.$field", $config->get("wedding.$field")) }}" class="lux-input mt-1"></label>
                @endforeach
            </div>
            <p class="text-xs text-muted pt-2">Questions and answers</p>
            @foreach(array_merge(array_values($faqs), array_fill(0, 3, ['q' => '', 'a' => ''])) as $i => $faq)
                <div class="grid md:grid-cols-2 gap-2">
                    <input name="faqs[{{ $i }}][q]" value="{{ $faq['q'] ?? '' }}" placeholder="Question, e.g. Kuna maegesho?" class="lux-input" aria-label="Question {{ $i + 1 }}">
                    <input name="faqs[{{ $i }}][a]" value="{{ $faq['a'] ?? '' }}" placeholder="Answer" class="lux-input" aria-label="Answer {{ $i + 1 }}">
                </div>
            @endforeach
        </div>

        <div class="card p-5">
            <p class="eyebrow mb-1">Message templates</p>
            <p class="text-xs text-muted mb-3">Placeholders such as <code>@{{guest_name}}</code>, <code>@{{pledge_amount}}</code>, <code>@{{remaining_amount}}</code>, <code>@{{couple_names}}</code>, <code>@{{wedding_date}}</code>, <code>@{{promised_date}}</code> are filled per guest. Empty a box to go back to the standard text.</p>
            @foreach(['sw' => 'Kiswahili', 'en' => 'English'] as $lang => $label)
                <details class="mt-2" @if($lang === $config->language()) open @endif>
                    <summary class="text-sm font-medium cursor-pointer">{{ $label }}</summary>
                    <div class="space-y-2 mt-3">
                        @foreach($templateKeys as $key)
                            <label class="block text-[11px] uppercase tracking-wide text-muted">{{ str_replace('_', ' ', $key) }}
                                <textarea name="templates[{{ $lang }}][{{ $key }}]" rows="{{ str_starts_with($key, 'btn_') ? 1 : 2 }}" class="lux-input mt-1 w-full normal-case tracking-normal text-sm">{{ old("templates.$lang.$key", $config->template($key, $lang)) }}</textarea>
                            </label>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </div>

        <button class="btn-gold">Save settings</button>
    </form>

    <div class="space-y-6">
        <div class="card p-5">
            <p class="eyebrow mb-3">Preview for {{ $sampleName }}</p>
            @foreach($previews as $key => $text)
                <p class="text-[10px] uppercase tracking-wide text-muted mt-3">{{ $key }}</p>
                <p class="text-sm whitespace-pre-line">{{ $text }}</p>
            @endforeach
        </div>
        <details class="card p-5">
            <summary class="eyebrow cursor-pointer">What the assistant is told (rendered)</summary>
            <pre class="text-xs whitespace-pre-wrap mt-3">{{ $messagingPrompt }}</pre>
        </details>
    </div>
</div>
@endsection
