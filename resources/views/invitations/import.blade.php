@extends('layouts.app')

@section('title', 'Import wording · '.$design->name)

@push('head')
<link href="{{ \App\Invitations\Design::fontsUrl() }}" rel="stylesheet">
<style>
    .chip { font-size: 10px; padding: 1px 6px; border-radius: 999px; border: 1px solid #E8E2D9; color: #8A7E6F; text-transform: uppercase; letter-spacing: .05em; }
    #scan-canvas { max-width: 100%; max-height: 420px; touch-action: none; cursor: crosshair; background: #eee; }
    .tool { border: 1px solid #E8E2D9; border-radius: .4rem; padding: .25rem .6rem; font-size: .75rem; background: #fff; }
</style>
@endpush

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3 mb-6">
    <div>
        <a href="{{ route('invitations.edit', [$wedding, $design]) }}" class="text-sm text-muted hover:text-gold">← Back to editor</a>
        <h1 class="font-serif text-3xl mt-1">Import wording</h1>
        <p class="text-sm text-muted mt-1 max-w-2xl">Bring in text from a document, or scan an existing printed card with your camera. Check the text, choose where each part goes, then apply. Your layout stays as it is: only the parts you choose are changed or added.</p>
    </div>
</div>

<div class="grid xl:grid-cols-[1fr_380px] gap-6">
    <div class="space-y-6">
        {{-- 1. Source --}}
        <section class="card p-5">
            <p class="eyebrow mb-3">1 · Source</p>
            <div class="flex flex-wrap gap-3 items-center">
                <label class="btn-gold cursor-pointer">📄 Document<input id="doc-file" type="file" accept=".docx,.pdf,.txt,.csv,.tsv,.xlsx" class="hidden"></label>
                <label class="btn-ghost cursor-pointer">📷 Take photo<input id="cam-file" type="file" accept="image/*" capture="environment" class="hidden"></label>
                <label class="btn-ghost cursor-pointer">🖼 Upload image / scanned PDF<input id="img-file" type="file" accept="image/jpeg,image/png,image/webp,.pdf" class="hidden"></label>
                <label class="text-xs text-muted">Scan language
                    <select id="ocr-lang" class="lux-input !py-1 !w-auto inline-block ml-1">
                        <option value="eng+swa">English + Kiswahili</option>
                        <option value="eng">English</option>
                        <option value="swa">Kiswahili</option>
                        <option value="eng+ara">English + Arabic</option>
                    </select>
                </label>
            </div>
            <p id="src-status" class="text-sm text-muted mt-3" role="status">DOCX, PDF, TXT, CSV or Excel. Photos: JPG, PNG, WebP. Files are read for this page only and not stored.</p>
            <div id="progress" class="hidden h-1.5 rounded bg-line mt-2 overflow-hidden"><div class="h-full bg-gold transition-all" style="width:0%"></div></div>
        </section>

        {{-- 2. Scan clean-up (images only) --}}
        <section id="scan-tools" class="card p-5 hidden">
            <p class="eyebrow mb-3">2 · Straighten and clean the photo</p>
            <div class="flex flex-wrap gap-2 mb-3">
                <button class="tool" data-op="rotl">⟲ 90°</button>
                <button class="tool" data-op="rotr">⟳ 90°</button>
                <label class="text-xs text-muted flex items-center gap-1">Straighten <input id="f-angle" type="range" min="-15" max="15" step="0.5" value="0"></label>
                <label class="text-xs text-muted flex items-center gap-1">Contrast <input id="f-contrast" type="range" min="0.5" max="2.5" step="0.1" value="1.3"></label>
                <label class="text-xs text-muted flex items-center gap-1">Brightness <input id="f-bright" type="range" min="-80" max="80" step="5" value="0"></label>
                <label class="text-xs flex items-center gap-1"><input id="f-bw" type="checkbox"> Black &amp; white</label>
                <button class="tool" data-op="crop" id="crop-btn" disabled>✂ Crop to selection</button>
                <button class="tool" data-op="persp" id="persp-btn">⬚ Fix perspective</button>
                <button class="tool hidden !border-gold !text-gold" data-op="persp-apply" id="persp-apply">Apply perspective</button>
                <button class="tool" data-op="reset">Reset</button>
            </div>
            <p class="text-xs text-muted mb-2" id="scan-hint">Drag on the photo to select the text area, then Crop. Straighten until the lines are level. Photo taken at an angle? Use “Fix perspective” and drag the 4 corners onto the card's corners.</p>
            <canvas id="scan-canvas"></canvas>
            <div class="mt-3"><button id="ocr-btn" class="btn-gold">Read text from photo</button></div>
        </section>

        @if($imports->isNotEmpty())
        <section class="card p-5">
            <p class="eyebrow mb-2">Earlier imports and scans</p>
            <ul class="text-sm divide-y divide-line">
                @foreach($imports as $imp)
                    <li class="py-2 flex items-center gap-3">
                        <span class="chip">{{ $imp->kind }}</span>
                        <span class="flex-1 truncate">{{ $imp->source_name ?: 'Untitled' }} · {{ count($imp->paragraphs) }} paragraph(s) · {{ $imp->created_at->diffForHumans() }}</span>
                        <button type="button" class="tool" data-load-import="{{ $imp->id }}">Use again</button>
                    </li>
                @endforeach
            </ul>
        </section>
        @endif

        {{-- 3. Review & map --}}
        <section id="review" class="card p-5 hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <p class="eyebrow">3 · Check the text and choose where it goes</p>
                <div class="flex gap-2 text-xs">
                    <button class="tool" id="sel-all">Select all</button>
                    <button class="tool" id="sel-none">Select none</button>
                    <button class="tool" id="add-para">+ Paragraph</button>
                </div>
            </div>
            <p class="text-xs text-muted mb-3">Dates, times, venue and names are filled in automatically from the wedding details, so they are skipped by default. You can still use them.</p>
            <ol id="paras" class="space-y-3"></ol>
        </section>
    </div>

    {{-- Preview --}}
    <aside class="space-y-3 xl:sticky xl:top-6 self-start">
        <p class="eyebrow">Preview</p>
        <div id="preview-box" class="rounded-lg bg-[#ECE7DF] p-3 overflow-hidden"><div id="preview"></div></div>
        <div class="flex gap-2">
            <button id="apply" class="btn-gold flex-1" disabled>Apply to card</button>
            <a href="{{ route('invitations.edit', [$wedding, $design]) }}" class="btn-ghost">Cancel</a>
        </div>
        <p id="apply-status" class="text-xs text-muted" role="status"></p>
    </aside>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js"></script>
<script>
    window.INV_IMPORT = {
        card: @json($card),
        values: @json($values),
        qrSample: @json($qrSample),
        extractUrl: @json(route('invitations.extract', $wedding)),
        saveUrl: @json(route('invitations.update', [$wedding, $design])),
        editUrl: @json(route('invitations.edit', [$wedding, $design])),
        importsUrl: @json(route('invitations.imports.store', [$wedding, $design])),
        imports: @json($imports->keyBy('id')->map(fn ($i) => ['kind' => $i->kind, 'source_name' => $i->source_name, 'paragraphs' => $i->paragraphs])),
        csrf: @json(csrf_token()),
    };
</script>
<script src="{{ asset('js/invitation-card.js') }}?v=3"></script>
<script src="{{ asset('js/invitation-import.js') }}?v=3"></script>
@endpush
