@extends('layouts.app')

@section('title', 'Door scanner')

@section('content')
<div class="max-w-xl mx-auto">
    <p class="eyebrow">Check-in</p>
    <h1 class="font-serif text-3xl mb-1">Scan guests at the door</h1>
    <p class="text-sm text-muted mb-4">Point the camera at the QR code on the guest's invitation (printed or on their phone). Each code works once. A second scan shows “Already checked in”.</p>

    <div id="result" class="rounded-xl p-5 mb-4 text-center border border-line bg-white" role="status" aria-live="assertive">
        <p class="text-muted text-sm">Ready to scan.</p>
    </div>

    <div class="card p-3">
        <div id="reader" class="w-full overflow-hidden rounded-lg bg-black/5 min-h-[240px]"></div>
        <div class="flex gap-2 mt-3">
            <button id="start" class="btn-gold flex-1">Start camera</button>
            <button id="stop" class="btn-ghost hidden">Stop</button>
        </div>
        <form id="manual" class="flex gap-2 mt-3">
            <input name="code" class="lux-input" placeholder="Or paste the code / link" aria-label="Guest code" autocomplete="off">
            <button class="btn-ghost">Check in</button>
        </form>
    </div>

    <h2 class="font-serif text-xl mt-6 mb-2">This session</h2>
    <ul id="log" class="text-sm space-y-1"><li class="text-muted">Nothing scanned yet.</li></ul>
    <p class="text-xs text-muted mt-4">Full list and manual check-in: <a href="{{ route('checkin.index', $wedding) }}" class="underline">Check-in & QR</a>. The camera needs HTTPS (or localhost).</p>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
(function () {
    const url = @json(route('checkin.scan', $wedding));
    const csrf = @json(csrf_token());
    const result = document.getElementById('result'), log = document.getElementById('log');
    let scanner = null, last = '', lastAt = 0, busy = false;

    const STYLES = {
        checked_in: ['#ecfdf3', '#16a34a', 'Welcome'],
        already: ['#fffbeb', '#d97706', 'Already checked in'],
        unknown: ['#fef2f2', '#dc2626', 'Not valid'],
    };

    function show(j) {
        const [bg, color, title] = STYLES[j.status] || STYLES.unknown;
        result.style.background = bg; result.style.borderColor = color;
        result.innerHTML = '';
        const add = (tag, text, css) => { const n = document.createElement(tag); n.textContent = text; if (css) n.style.cssText = css; result.appendChild(n); };
        add('p', title, 'color:' + color + ';font-weight:700;letter-spacing:.1em;text-transform:uppercase;font-size:12px');
        if (j.name) {
            add('p', j.name, 'font-family:"Playfair Display",serif;font-size:26px;margin-top:4px');
            add('p', [j.party > 1 ? j.party + ' people' : '1 person', j.table ? 'Table ' + j.table : null, j.seats ? 'Seats ' + j.seats : null].filter(Boolean).join(' · '), 'color:#555;font-size:14px');
            if (j.status === 'already') add('p', 'First scanned at ' + j.at, 'color:#92400e;font-size:13px;margin-top:4px');
            if (j.rsvp === 'declined') add('p', 'Note: RSVP was “declined”.', 'color:#92400e;font-size:13px');
        } else {
            add('p', j.message || 'This code is not on the guest list.', 'color:#555;font-size:14px;margin-top:4px');
        }
        if (navigator.vibrate) navigator.vibrate(j.status === 'checked_in' ? 80 : [80, 60, 80]);
        if (log.firstElementChild && log.firstElementChild.classList.contains('text-muted')) log.innerHTML = '';
        const li = document.createElement('li');
        li.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + ' · ' + (j.name || 'Unknown code') + ' · ' + title;
        li.style.color = color;
        log.prepend(li);
    }

    async function check(code) {
        const now = Date.now();
        if (busy || (code === last && now - lastAt < 4000)) return; // same code still in view
        busy = true; last = code; lastAt = now;
        try {
            const r = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ code }) });
            const j = await r.json().catch(() => ({ status: 'unknown', message: 'Server error (' + r.status + ').' }));
            if (r.status === 419) j.message = 'Session expired. Reload the page.';
            if (r.status === 403) j.message = j.message || 'Your account cannot check guests in.';
            show(j);
        } catch (e) {
            show({ status: 'unknown', message: 'No connection. Try again.' });
        } finally { busy = false; }
    }

    document.getElementById('start').addEventListener('click', async () => {
        if (typeof Html5Qrcode === 'undefined') { show({ status: 'unknown', message: 'Scanner failed to load. Check the internet connection.' }); return; }
        scanner = scanner || new Html5Qrcode('reader');
        try {
            await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 240, height: 240 } }, (text) => check(text.trim()));
            document.getElementById('start').classList.add('hidden');
            document.getElementById('stop').classList.remove('hidden');
        } catch (e) {
            show({ status: 'unknown', message: 'Camera unavailable: allow camera access, and open this page over HTTPS.' });
        }
    });
    document.getElementById('stop').addEventListener('click', async () => {
        if (scanner) await scanner.stop().catch(() => {});
        document.getElementById('stop').classList.add('hidden');
        document.getElementById('start').classList.remove('hidden');
    });
    document.getElementById('manual').addEventListener('submit', (e) => {
        e.preventDefault();
        const input = e.target.code;
        if (input.value.trim()) { last = ''; check(input.value.trim()); input.value = ''; }
    });
})();
</script>
@endpush
