@php
    $w = $design->width_mm; $h = $design->height_mm;
    $m = $marks ? 8 : 0;                       // space around the card for crop marks (mm)
    $pw = $w + 2 * ($bleed + $m); $ph = $h + 2 * ($bleed + $m);
    $single = count($cards) === 1;
    $sides = ! empty($design->design['back']) ? ['front', 'back'] : ['front'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $design->name }} · {{ $single ? $cards[0]['name'] : count($cards).' cards' }}</title>
    <link href="{{ \App\Invitations\Design::fontsUrl() }}" rel="stylesheet">
    <style>
        @page { size: {{ $pw }}mm {{ $ph }}mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9e5de; font-family: Inter, system-ui, sans-serif; color: #2d2820; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .bar { position: sticky; top: 0; z-index: 10; background: #fff; border-bottom: 1px solid #e8e2d9; padding: 10px 16px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; font-size: 13px; }
        .bar button, .bar a.btn { border: 1px solid #d8cdb9; background: #fff; border-radius: 6px; padding: 6px 12px; cursor: pointer; font-size: 13px; color: inherit; text-decoration: none; }
        .bar .primary { background: #b08d57; border-color: #b08d57; color: #fff; }
        .bar select, .bar input { font-size: 13px; }
        .sheets { display: flex; flex-direction: column; align-items: center; gap: 24px; padding: 24px 12px; }
        .sheet { position: relative; width: {{ $pw }}mm; height: {{ $ph }}mm; background: #fff; box-shadow: 0 6px 24px rgba(0,0,0,.15); overflow: hidden; }
        .bleed { position: absolute; left: {{ $m }}mm; top: {{ $m }}mm; width: {{ $w + 2 * $bleed }}mm; height: {{ $h + 2 * $bleed }}mm; }
        .slot { position: absolute; left: {{ $m + $bleed }}mm; top: {{ $m + $bleed }}mm; }
        .mark { position: absolute; background: #000; }
        .caption { font-size: 12px; color: #8a7e6f; text-align: center; margin-top: -16px; }
        .caption button { border: none; background: none; color: #b08d57; cursor: pointer; font-size: 12px; text-decoration: underline; }
        @media print {
            body { background: #fff; }
            .bar, .caption { display: none !important; }
            .sheets { display: block; padding: 0; }
            .sheet { box-shadow: none; page-break-after: always; break-after: page; }
        }
    </style>
</head>
<body>
<div class="bar">
    <strong>{{ $design->name }}</strong>
    <span>{{ count($cards) }} card{{ count($cards) === 1 ? '' : 's' }} · {{ rtrim(rtrim(number_format($w, 1), '0'), '.') }}×{{ rtrim(rtrim(number_format($h, 1), '0'), '.') }} mm</span>
    <form method="GET" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        @foreach(request()->only('guest', 'sample') as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @unless(request('guest') || request('sample'))
            <select name="only" aria-label="Which guests">
                <option value="all" @selected(request('only', 'all') === 'all')>All guests</option>
                <option value="not_sent" @selected(request('only') === 'not_sent')>Not sent yet</option>
                <option value="attending" @selected(request('only') === 'attending')>RSVP attending</option>
            </select>
        @endunless
        <label>Bleed <select name="bleed"><option value="0">none</option><option value="3" @selected($bleed == 3)>3 mm</option><option value="5" @selected($bleed == 5)>5 mm</option></select></label>
        <label><input type="checkbox" name="marks" value="1" @checked($marks)> Crop marks</label>
        <button type="submit">Apply</button>
    </form>
    <span style="margin-left:auto;color:#8a7e6f">In the print dialog: margins <b>None</b>, scale <b>100%</b>, background graphics <b>on</b>@if(count($sides) > 1), two-sided (flip on long edge)@endif.</span>
    @if(count($cards) > 1)<button type="button" id="zip">Download all (ZIP of PNGs)</button>@endif
    <button class="primary" onclick="window.print()">Print / Save as PDF</button>
</div>

<div class="sheets" id="sheets">
    @forelse($cards as $i => $c)
        @foreach($sides as $side)
        <div class="sheet" data-i="{{ $i }}" data-side="{{ $side }}">
            <div class="bleed"></div>
            <div class="slot"></div>
            @if($marks)
                @foreach([[$m + $bleed, true], [$m + $bleed + $w, true]] as [$x])
                    <div class="mark" style="left: {{ $x }}mm; top: 0; width: .2mm; height: {{ $m - 2 }}mm"></div>
                    <div class="mark" style="left: {{ $x }}mm; bottom: 0; width: .2mm; height: {{ $m - 2 }}mm"></div>
                @endforeach
                @foreach([$m + $bleed, $m + $bleed + $h] as $y)
                    <div class="mark" style="top: {{ $y }}mm; left: 0; height: .2mm; width: {{ $m - 2 }}mm"></div>
                    <div class="mark" style="top: {{ $y }}mm; right: 0; height: .2mm; width: {{ $m - 2 }}mm"></div>
                @endforeach
            @endif
        </div>
        @endforeach
        <p class="caption">{{ $c['name'] }} · <button type="button" data-png="{{ $i }}">PNG</button> <button type="button" data-jpg="{{ $i }}">JPEG</button></p>
    @empty
        <p>No guests match. Add guests first, or change the filter.</p>
    @endforelse
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/html-to-image@1.11.11/dist/html-to-image.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="{{ asset('js/invitation-card.js') }}?v=3"></script>
<script>
    const card = @json($design->card());
    const cards = @json($cards);
    document.querySelectorAll('.sheet').forEach((sheet) => {
        const c = cards[sheet.dataset.i], side = sheet.dataset.side;
        InvitationCard.paintBackground(sheet.querySelector('.bleed'), (side === 'back' ? card.back.background : card.background) || {});
        InvitationCard.render(sheet.querySelector('.slot'), card, c.values, c.qr, side);
    });
    const OPTS = { pixelRatio: 300 / 96, cacheBust: true };   // ~300 dpi
    const fileName = (i, side, ext) => (cards[i].name || 'invitation').replace(/[^\w\- ]+/g, '').trim() + (side === 'back' ? ' (back)' : '') + '.' + ext;
    const nodesFor = (i) => [...document.querySelectorAll('.sheet[data-i="' + i + '"]')].map((s) => [s.dataset.side, s.querySelector('.inv-card')]);
    async function download(i, type) {
        try {
            for (const [side, node] of nodesFor(i)) {
                const url = type === 'jpg' ? await htmlToImage.toJpeg(node, Object.assign({ quality: 0.95 }, OPTS)) : await htmlToImage.toPng(node, OPTS);
                const a = document.createElement('a');
                a.href = url; a.download = fileName(i, side, type); a.click();
            }
        } catch (e) { alert('Could not create the image in this browser. Use Print / Save as PDF instead.'); }
    }
    // Every card as a PNG in one ZIP, built in the browser (no server load).
    document.getElementById('zip')?.addEventListener('click', async (e) => {
        const btn = e.target, zip = new JSZip(), used = {};
        btn.disabled = true;
        try {
            for (let i = 0; i < cards.length; i++) {
                btn.textContent = 'Creating ' + (i + 1) + ' of ' + cards.length + '…';
                for (const [side, node] of nodesFor(i)) {
                    let name = fileName(i, side, 'png');
                    if (used[name]) name = name.replace(/\.png$/, ' ' + (++used[name]) + '.png'); else used[name] = 1;
                    zip.file(name, await htmlToImage.toBlob(node, OPTS));
                }
            }
            btn.textContent = 'Zipping…';
            const blob = await zip.generateAsync({ type: 'blob' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob); a.download = @json(\Illuminate\Support\Str::slug($design->name).'-cards.zip'); a.click();
            btn.textContent = 'Download all (ZIP of PNGs)';
        } catch (err) { btn.textContent = 'ZIP failed — use Print / Save as PDF'; }
        btn.disabled = false;
    });
    document.addEventListener('click', (e) => {
        if (e.target.dataset.png !== undefined) download(e.target.dataset.png, 'png');
        if (e.target.dataset.jpg !== undefined) download(e.target.dataset.jpg, 'jpg');
    });
</script>
</body>
</html>
