@extends('layouts.base')

@section('title', 'Edit · '.$design->name)

@push('head')
<link href="{{ \App\Invitations\Design::fontsUrl() }}" rel="stylesheet">
<style>
    #inv-stage { background: #ECE7DF; background-image: radial-gradient(#d9d2c6 1px, transparent 1px); background-size: 18px 18px; }
    .inv-panel { background: #fff; border-color: #E8E2D9; }
    .inv-add { border: 1px solid #E8E2D9; border-radius: .5rem; padding: .5rem; font-size: .75rem; text-align: center; background: #fff; }
    .inv-add:hover { border-color: #B08D57; color: #B08D57; }
    .tb { border: 1px solid #E8E2D9; border-radius: .4rem; padding: .3rem .6rem; font-size: .8rem; background: #fff; }
    .tb:disabled { opacity: .4; }
</style>
@endpush

@section('body')
<div class="flex flex-col h-screen bg-canvas">
    {{-- Toolbar --}}
    <header class="flex flex-wrap items-center gap-2 px-4 py-2 border-b border-line bg-white">
        <a href="{{ route('invitations.index', $wedding) }}" class="text-sm text-muted hover:text-gold">← Invitations</a>
        <span class="font-serif text-lg ml-2 truncate max-w-[30ch]">{{ $design->name }}</span>
        @if($design->is_primary)<span class="text-[10px] uppercase tracking-wider text-gold border border-gold/40 rounded px-1.5">Sent to guests</span>@endif
        <div class="flex items-center gap-1 ml-4">
            <button data-side="front" class="tb">Front</button>
            <button data-side="back" class="tb">Back</button>
            <button id="inv-back-add" class="tb">+ Back side</button>
            <button id="inv-back-remove" class="tb text-red-600">Remove back</button>
        </div>
        <div class="flex items-center gap-1 ml-auto">
            <a href="{{ route('invitations.import', [$wedding, $design]) }}" data-save-first class="tb">Import wording / scan</a>
            <span class="w-px h-5 bg-line mx-1"></span>
            <button id="inv-undo" class="tb" title="Undo (Ctrl+Z)" aria-label="Undo">↶</button>
            <button id="inv-redo" class="tb" title="Redo (Ctrl+Shift+Z)" aria-label="Redo">↷</button>
            <span class="w-px h-5 bg-line mx-1"></span>
            <button id="inv-zoom-out" class="tb" aria-label="Zoom out">−</button>
            <span id="inv-zoom" class="text-xs w-10 text-center text-muted">100%</span>
            <button id="inv-zoom-in" class="tb" aria-label="Zoom in">+</button>
            <button id="inv-fit" class="tb">Fit</button>
            <span class="w-px h-5 bg-line mx-1"></span>
            <a href="{{ route('invitations.print', [$wedding, $design, 'sample' => 1]) }}" target="_blank" data-save-first class="tb">Preview</a>
            <span id="inv-status" class="text-xs text-muted w-32 text-right" role="status"></span>
            <button id="inv-save" class="btn-gold !py-1.5">Save</button>
        </div>
    </header>

    <div class="flex-1 flex flex-col lg:flex-row min-h-0">
        {{-- Left: add elements, placeholders, card settings --}}
        <aside class="inv-panel lg:w-64 border-b lg:border-b-0 lg:border-r overflow-y-auto p-4 space-y-5 max-h-64 lg:max-h-none">
            <section>
                <p class="eyebrow mb-2">Add</p>
                <div class="grid grid-cols-3 lg:grid-cols-2 gap-2">
                    <button class="inv-add" data-add="heading">Couple names</button>
                    <button class="inv-add" data-add="text">Text</button>
                    <button class="inv-add" data-add="guest">Guest name</button>
                    <button class="inv-add" data-add="qr">▣ Entrance QR</button>
                    <label class="inv-add cursor-pointer">Image<input id="inv-add-image" type="file" accept="image/png,image/jpeg,image/webp" class="hidden"></label>
                    <button class="inv-add" data-add="line">Line</button>
                    <button class="inv-add" data-add="rect">Rectangle</button>
                    <button class="inv-add" data-add="ellipse">Circle</button>
                </div>
            </section>
            <section>
                <p class="eyebrow mb-1">Decorations</p>
                <p class="text-[11px] text-muted mb-2">Flowers, frames, patterns and photo frames. Click to add, then drag and resize.</p>
                <div class="grid grid-cols-4 lg:grid-cols-3 gap-1.5 max-h-56 overflow-y-auto pr-1">
                    @foreach(\App\Invitations\Design::assets() as $name => $url)
                        <button type="button" class="aspect-square border border-line rounded bg-white p-1 hover:border-gold" data-asset="{{ $url }}" title="{{ str_replace('-', ' ', $name) }}" aria-label="Add {{ str_replace('-', ' ', $name) }}">
                            <img src="{{ $url }}" alt="" class="w-full h-full object-contain" loading="lazy">
                        </button>
                    @endforeach
                </div>
            </section>
            <section>
                <p class="eyebrow mb-1">Personal fields</p>
                <p class="text-[11px] text-muted mb-2">Filled in per guest. Adds to the selected text, or as new text.</p>
                <div class="flex flex-wrap gap-1">
                    @foreach(\App\Invitations\Design::PLACEHOLDERS as $ph)
                        <button class="text-[11px] px-2 py-0.5 rounded-full border border-line hover:border-gold" data-ph="{{ $ph }}">{{ str_replace('_', ' ', $ph) }}</button>
                    @endforeach
                </div>
            </section>
            <section class="space-y-2">
                <p class="eyebrow">Card</p>
                <select id="inv-size" class="lux-input !py-1 text-xs" aria-label="Card size preset">
                    <option value="">Size preset…</option>
                    <option value="148x210">A5 portrait (148×210)</option>
                    <option value="210x148">A5 landscape (210×148)</option>
                    <option value="105x148">A6 portrait (105×148)</option>
                    <option value="127x178">5×7 in (127×178)</option>
                    <option value="99x210">DL (99×210)</option>
                    <option value="150x150">Square (150×150)</option>
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <label class="text-[11px] text-muted">Width mm<input id="inv-w" type="number" min="50" max="600" class="lux-input !py-1"></label>
                    <label class="text-[11px] text-muted">Height mm<input id="inv-h" type="number" min="50" max="600" class="lux-input !py-1"></label>
                    <label class="text-[11px] text-muted">Background<input id="inv-bg" type="color" class="h-8 w-full border border-line rounded"></label>
                    <label class="text-[11px] text-muted">Border<input id="inv-border" type="color" class="h-8 w-full border border-line rounded"></label>
                    <label class="text-[11px] text-muted">Border width<input id="inv-border-w" type="number" step="0.1" min="0" max="10" class="lux-input !py-1"></label>
                    <label class="text-[11px] text-muted">Border inset<input id="inv-border-i" type="number" step="0.5" min="0" max="40" class="lux-input !py-1"></label>
                </div>
                <div class="flex gap-2 items-center">
                    <label class="btn-ghost !py-1 text-xs cursor-pointer">Background image<input id="inv-bg-image" type="file" accept="image/png,image/jpeg,image/webp" class="hidden"></label>
                    <button id="inv-bg-clear" class="text-xs text-red-600 hidden">Remove</button>
                </div>
                <label class="block text-[11px] text-muted">Invitation message <span class="text-muted/70">(the "invitation message" field)</span>
                    <textarea id="inv-message" rows="4" maxlength="1000" class="lux-input !py-1 mt-1"></textarea>
                </label>
            </section>
        </aside>

        {{-- Canvas --}}
        <main id="inv-stage" class="flex-1 overflow-auto p-6 min-h-[50vh]">
            <div id="inv-scaler" class="relative mx-auto"><div id="inv-canvas" class="absolute top-0 left-0"></div></div>
        </main>

        {{-- Right: properties + layers --}}
        <aside class="inv-panel lg:w-72 border-t lg:border-t-0 lg:border-l overflow-y-auto p-4 space-y-5">
            <section><p class="eyebrow mb-2">Properties</p><div id="inv-props"></div></section>
            <section><p class="eyebrow mb-2">Layers <span class="normal-case tracking-normal text-muted">(top first)</span></p><ul id="inv-layers" class="space-y-0.5"></ul></section>
            <p class="text-[11px] text-muted">Keys: arrows move (Shift = 5 mm), Delete removes, Ctrl+D duplicates, Ctrl+S saves.</p>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
    window.INV = {
        card: @json($card),
        values: @json($values),
        qrSample: @json($qrSample),
        saveUrl: @json(route('invitations.update', [$wedding, $design])),
        uploadUrl: @json(route('invitations.upload', $wedding)),
        csrf: @json(csrf_token()),
        fonts: @json(\App\Invitations\Design::FONTS),
    };
</script>
<script src="{{ asset('js/invitation-card.js') }}?v=3"></script>
<script src="{{ asset('js/invitation-editor.js') }}?v=3"></script>
@endpush
