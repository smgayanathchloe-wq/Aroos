@extends('layouts.app')

@section('title', 'Send cards · '.$design->name)

@push('head')
<link href="{{ \App\Invitations\Design::fontsUrl() }}" rel="stylesheet">
<style>
    #render-area { position: fixed; left: -10000px; top: 0; }   /* cards are drawn here, off screen, then captured */
    .pill { font-size: 11px; padding: 1px 8px; border-radius: 999px; white-space: nowrap; }
    .s-queued, .s-sending, .s-creating, .s-uploading { background: #eef2ff; color: #3730a3; }
    .s-sent { background: #ecfdf3; color: #15803d; }
    .s-delivered, .s-read { background: #dcfce7; color: #166534; font-weight: 600; }
    .s-failed { background: #fef2f2; color: #b91c1c; }
    .s-skipped { background: #fffbeb; color: #92400e; }
</style>
@endpush

@section('content')
<div class="mb-6">
    <a href="{{ route('invitations.index', $wedding) }}" class="text-sm text-muted hover:text-gold">← Invitation cards</a>
    <h1 class="font-serif text-3xl mt-1">Send cards by WhatsApp</h1>
    <p class="text-sm text-muted mt-1 max-w-3xl">Each selected guest receives their own card image (with their name and entrance QR) from the wedding WhatsApp number, plus the link to their card. Guests who already received it are skipped unless you tick “Send again”. Statuses update live: sent → delivered → read.</p>
</div>

@if($problem)
    <div class="card p-5 mb-6 border-amber-300 bg-amber-50 text-sm">
        <p class="font-medium text-amber-900">WhatsApp card sending is not set up yet.</p>
        <p class="text-amber-900 mt-1">{{ $problem }} The platform admin sets this under Admin → AI Outreach (an approved Meta template with an Image header).</p>
        <p class="text-amber-900 mt-2">Meanwhile: use the free WhatsApp button on the Invitation cards page, or send <code>{invitation_link}</code> by SMS from Messages.</p>
    </div>
@endif

<div class="card p-4 mb-4 flex flex-wrap items-center gap-3 text-sm">
    <button type="button" id="pick-unsent" class="btn-ghost !py-1">Select not sent</button>
    <button type="button" id="pick-failed" class="btn-ghost !py-1">Select failed</button>
    <button type="button" id="pick-none" class="btn-ghost !py-1">Clear</button>
    <label class="flex items-center gap-1"><input type="checkbox" id="force"> Send again to guests who already received it</label>
    <span id="summary" class="text-muted ml-auto"></span>
    <button type="button" id="go" class="btn-gold" @disabled($problem)>Send to selected</button>
</div>

<div class="card overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="text-left text-xs text-muted border-b border-line"><tr><th class="p-3 w-8"></th><th class="p-3">Guest</th><th class="p-3">Phone</th><th class="p-3">Status</th><th class="p-3">Detail</th><th class="p-3"></th></tr></thead>
        <tbody id="rows"></tbody>
    </table>
</div>
<div id="render-area" aria-hidden="true"></div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/html-to-image@1.11.11/dist/html-to-image.js"></script>
<script src="{{ asset('js/invitation-card.js') }}?v=3"></script>
@php
    $urls = [
        'send' => route('invitations.send.guest', [$wedding, $design, '__G__']),
        'retry' => route('invitations.deliveries.retry', [$wedding, '__D__']),
    ];
@endphp
<script>
(function () {
    const card = @json($card), rows = @json($rows), ready = @json(! $problem), urls = @json($urls);
    const csrf = @json(csrf_token());
    const sendUrl = (id) => urls.send.replace('__G__', id);
    const retryUrl = (id) => urls.retry.replace('__D__', id);
    const statusUrl = @json(route('invitations.deliveries.status', $wedding));
    const LABEL = { queued: 'Queued', sending: 'Sending', sent: 'Sent', delivered: 'Delivered', read: 'Read', failed: 'Failed', skipped: 'Skipped', creating: 'Creating image', uploading: 'Uploading' };
    const DONE = ['queued', 'sending', 'sent', 'delivered', 'read'];
    const tbody = document.getElementById('rows');
    const byId = {};

    rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.className = 'border-b border-line last:border-0';
        tr.innerHTML = '<td class="p-3"><input type="checkbox"></td><td class="p-3"></td><td class="p-3 text-muted"></td><td class="p-3"><span class="pill"></span></td><td class="p-3 text-xs text-muted"></td><td class="p-3 text-right"></td>';
        const [cbCell, nameCell, phoneCell, statusCell, detailCell, actCell] = tr.children;
        nameCell.textContent = r.name;
        phoneCell.textContent = r.phone || '—';
        const cb = cbCell.firstElementChild;
        cb.disabled = !r.valid; cb.setAttribute('aria-label', 'Send to ' + r.name);
        r.ui = { tr, cb, pill: statusCell.firstElementChild, detail: detailCell, act: actCell };
        byId[r.id] = r;
        paint(r, r.delivery ? r.delivery.status : (r.valid ? null : 'skipped'), r.delivery ? (r.delivery.error || r.delivery.at) : (r.valid ? '' : 'No valid phone number'));
        cb.checked = r.valid && !(r.delivery && DONE.includes(r.delivery.status));
        tbody.appendChild(tr);
    });
    summary();

    function paint(r, status, detail) {
        r.status = status;
        r.ui.pill.className = 'pill' + (status ? ' s-' + status : '');
        r.ui.pill.textContent = status ? LABEL[status] || status : 'Not sent';
        r.ui.detail.textContent = detail || '';
        r.ui.act.innerHTML = '';
        if (status === 'failed' && r.delivery && r.delivery.id && ready) {
            const b = document.createElement('button'); b.type = 'button'; b.className = 'text-xs text-gold underline'; b.textContent = 'Retry';
            b.addEventListener('click', () => retry(r));
            r.ui.act.appendChild(b);
        }
    }

    function summary() {
        const n = rows.filter((r) => r.ui.cb.checked).length;
        document.getElementById('summary').textContent = n + ' selected';
        document.getElementById('go').textContent = 'Send to ' + n + ' guest' + (n === 1 ? '' : 's');
    }
    tbody.addEventListener('change', summary);
    const pick = (fn) => { rows.forEach((r) => { r.ui.cb.checked = r.valid && fn(r); }); summary(); };
    document.getElementById('pick-unsent').addEventListener('click', () => pick((r) => !DONE.includes(r.status)));
    document.getElementById('pick-failed').addEventListener('click', () => pick((r) => r.status === 'failed'));
    document.getElementById('pick-none').addEventListener('click', () => pick(() => false));

    async function cardImage(r) {
        const area = document.getElementById('render-area');
        const node = InvitationCard.render(area, card, r.values, r.qr, 'front');
        await new Promise((res) => setTimeout(res, 50)); // let QR images settle
        return htmlToImage.toBlob(node, { pixelRatio: 2, cacheBust: true });
    }

    async function post(url, body) {
        const resp = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body });
        return [resp, await resp.json().catch(() => ({}))];
    }

    document.getElementById('go').addEventListener('click', async (e) => {
        const btn = e.target, batch = crypto.randomUUID(), force = document.getElementById('force').checked;
        const todo = rows.filter((r) => r.ui.cb.checked);
        if (!todo.length) return;
        btn.disabled = true;
        if (document.fonts) await document.fonts.ready;
        for (const r of todo) {
            try {
                paint(r, 'creating');
                const blob = await cardImage(r);
                paint(r, 'uploading');
                const fd = new FormData();
                fd.append('image', blob, 'card.png'); fd.append('batch', batch); if (force) fd.append('force', '1');
                const [resp, j] = await post(sendUrl(r.id), fd);
                if (resp.ok) { r.delivery = { id: j.id }; paint(r, j.status, ''); }
                else paint(r, j.status || 'failed', j.message || ('Error ' + resp.status));
            } catch (err) { paint(r, 'failed', 'Could not create the card image in this browser.'); }
            r.ui.cb.checked = false;
        }
        btn.disabled = false; summary(); poll();
    });

    async function retry(r) {
        const [resp, j] = await post(retryUrl(r.delivery.id), new FormData());
        if (resp.ok) paint(r, j.status, ''); else paint(r, 'failed', j.message || 'Retry failed');
        poll();
    }

    // Follow queued/sent cards until they settle (webhooks move them to delivered/read).
    let timer = null;
    function poll() {
        clearTimeout(timer);
        const open = rows.filter((r) => r.delivery && r.delivery.id && ['queued', 'sending', 'sent', 'delivered'].includes(r.status));
        if (!open.length) return;
        timer = setTimeout(async () => {
            const q = open.map((r) => 'ids[]=' + r.delivery.id).join('&');
            const list = await (await fetch(statusUrl + '?' + q, { headers: { Accept: 'application/json' } })).json().catch(() => []);
            list.forEach((d) => { const r = byId[d.guest_id]; if (r && r.delivery && r.delivery.id === d.id) paint(r, d.status, d.error || d.at); });
            poll();
        }, 5000);
    }
    poll();
})();
</script>
@endpush
