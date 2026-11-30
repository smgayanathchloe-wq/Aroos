/*
 * Invitation card editor. Edits the design JSON in memory, renders it with
 * InvitationCard, and saves it to the server, which re-validates it.
 * Config comes from window.INV (see resources/views/invitations/editor.blade.php).
 */
(function () {
    const C = window.INV;
    const R = window.InvitationCard;
    const $ = (s) => document.querySelector(s);
    const S = { card: JSON.parse(JSON.stringify(C.card)), side: 'front', sel: null, past: [], future: [], zoom: 1, dirty: false, lastKey: null, lastAt: 0 };

    const canvas = $('#inv-canvas'), scaler = $('#inv-scaler'), stage = $('#inv-stage');
    const props = $('#inv-props'), layers = $('#inv-layers'), status = $('#inv-status');

    // The face being edited: the card itself (front) or card.back.
    const face = () => (S.side === 'back' && S.card.back ? S.card.back : S.card);
    const uid = () => 'e' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    const selected = () => face().elements.find((e) => e.id === S.sel) || null;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /* ---------- history ---------- */
    // key: consecutive changes with the same key within 1s merge into one undo step (typing, sliders).
    function change(fn, key) {
        const now = Date.now();
        if (!key || key !== S.lastKey || now - S.lastAt > 1000) {
            S.past.push(JSON.stringify(S.card));
            if (S.past.length > 100) S.past.shift();
        }
        S.lastKey = key || null; S.lastAt = now;
        S.future = [];
        fn();
        setDirty(true);
        drawCanvas(); drawLayers();
    }
    function undo() { if (!S.past.length) return; S.future.push(JSON.stringify(S.card)); S.card = JSON.parse(S.past.pop()); S.lastKey = null; setDirty(true); drawAll(); }
    function redo() { if (!S.future.length) return; S.past.push(JSON.stringify(S.card)); S.card = JSON.parse(S.future.pop()); S.lastKey = null; setDirty(true); drawAll(); }
    function setDirty(d) {
        S.dirty = d;
        status.textContent = d ? 'Unsaved changes' : 'All changes saved';
        $('#inv-undo').disabled = !S.past.length; $('#inv-redo').disabled = !S.future.length;
    }

    /* ---------- drawing ---------- */
    function drawAll() { drawCanvas(); drawProps(); drawLayers(); drawCardPanel(); }

    function drawCanvas() {
        if (S.side === 'back' && !S.card.back) S.side = 'front'; // undo removed the back
        const node = R.render(canvas, S.card, C.values, C.qrSample, S.side);
        node.style.boxShadow = '0 10px 40px rgba(0,0,0,.18)';
        node.addEventListener('pointerdown', (e) => { if (e.target === node) { select(null); } });
        node.querySelectorAll('.inv-el').forEach((n) => {
            const el = face().elements.find((x) => x.id === n.dataset.id);
            n.style.cursor = el.locked ? 'default' : 'move';
            n.style.touchAction = 'none';
            n.addEventListener('pointerdown', (e) => startDrag(e, el, n));
            if (el.id === S.sel) {
                n.style.outline = '1.5px solid #2f80ed'; n.style.outlineOffset = '1px';
                if (!el.locked) {
                    const h = document.createElement('div');
                    Object.assign(h.style, { position: 'absolute', right: '-5px', bottom: '-5px', width: '10px', height: '10px', background: '#2f80ed', border: '1px solid #fff', cursor: 'nwse-resize', touchAction: 'none', transform: 'scale(' + 1 / S.zoom + ')' });
                    h.addEventListener('pointerdown', (e) => startResize(e, el, n));
                    n.appendChild(h);
                }
            }
        });
        applyZoom();
    }

    function applyZoom() {
        canvas.style.transform = 'scale(' + S.zoom + ')';
        canvas.style.transformOrigin = '0 0';
        scaler.style.width = S.card.width * R.MM * S.zoom + 'px';
        scaler.style.height = S.card.height * R.MM * S.zoom + 'px';
        $('#inv-zoom').textContent = Math.round(S.zoom * 100) + '%';
    }

    function fit() {
        const w = (stage.clientWidth - 48) / (S.card.width * R.MM);
        const h = (stage.clientHeight - 48) / (S.card.height * R.MM);
        S.zoom = Math.max(0.2, Math.min(3, Math.min(w, h)));
        drawCanvas();
    }

    /* ---------- drag / resize ---------- */
    function pointerSession(e, onMove, onEnd) {
        e.preventDefault(); e.stopPropagation();
        const sx = e.clientX, sy = e.clientY;
        let moved = false;
        const move = (ev) => { const dx = (ev.clientX - sx) / (R.MM * S.zoom), dy = (ev.clientY - sy) / (R.MM * S.zoom); if (Math.abs(dx) + Math.abs(dy) > 0.3) moved = true; onMove(dx, dy); };
        const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); if (moved) onEnd(); };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up);
    }
    const snap = (v) => Math.round(v * 2) / 2;

    function startDrag(e, el, n) {
        if (S.sel !== el.id) { select(el.id); n = canvas.querySelector('[data-id="' + el.id + '"]'); }
        if (el.locked) { e.stopPropagation(); return; }
        let nx = el.x, ny = el.y;
        pointerSession(e, (dx, dy) => { nx = snap(el.x + dx); ny = snap(el.y + dy); n.style.left = nx + 'mm'; n.style.top = ny + 'mm'; },
            () => change(() => { el.x = nx; el.y = ny; }) || drawProps());
    }

    function startResize(e, el, n) {
        let nw = el.w, nh = el.h;
        pointerSession(e, (dx, dy) => { nw = Math.max(2, snap(el.w + dx)); nh = Math.max(el.type === 'shape' && el.shape === 'line' ? 0.2 : 2, snap(el.h + dy)); n.style.width = nw + 'mm'; n.style.height = nh + 'mm'; },
            () => change(() => { el.w = nw; el.h = nh; }) || drawProps());
    }

    function select(id) { S.sel = id; drawCanvas(); drawProps(); drawLayers(); }

    /* ---------- adding ---------- */
    function add(type, extra) {
        const W = S.card.width, H = S.card.height;
        const presets = {
            text: { type: 'text', text: 'Your text', font: 'Playfair Display', size: 14, color: '#222222', align: 'center', w: W * 0.7, h: 10 },
            heading: { type: 'text', text: '{{bride_name}} & {{groom_name}}', font: 'Great Vibes', size: 34, color: '#b08d57', align: 'center', w: W - 20, h: 18, line: 1.1 },
            guest: { type: 'text', text: '{{guest_name}}', font: 'Playfair Display', size: 16, italic: true, color: '#222222', align: 'center', w: W - 30, h: 9 },
            qr: { type: 'qr', name: 'Entrance QR', w: 26, h: 26, color: '#000000', bg: '#ffffff' },
            image: { type: 'image', w: 40, h: 40, fit: 'cover', src: null },
            rect: { type: 'shape', shape: 'rect', w: 40, h: 20, fill: '#b08d57', stroke: 'transparent', stroke_width: 0 },
            ellipse: { type: 'shape', shape: 'ellipse', w: 30, h: 30, fill: '#b08d57', stroke: 'transparent', stroke_width: 0 },
            line: { type: 'shape', shape: 'line', w: 40, h: 0.4, fill: 'transparent', stroke: '#b08d57', stroke_width: 0.4 },
        };
        const el = Object.assign({ id: uid(), opacity: 1, locked: false, hidden: false, line: 1.3, spacing: 0 }, presets[type], extra || {});
        el.x = el.x ?? snap((W - el.w) / 2);
        el.y = el.y ?? snap((H - el.h) / 2);
        change(() => face().elements.push(el));
        select(el.id);
    }

    async function upload(file) {
        const fd = new FormData(); fd.append('image', file);
        status.textContent = 'Uploading…';
        const r = await fetch(C.uploadUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': C.csrf, Accept: 'application/json' }, body: fd });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) { status.textContent = j.message || 'Upload failed'; throw new Error('upload'); }
        status.textContent = S.dirty ? 'Unsaved changes' : 'Uploaded';
        return j.url;
    }

    /* ---------- properties panel ---------- */
    const FIELD = {
        num: (k, v, step) => '<input type="number" step="' + (step || 0.5) + '" data-k="' + k + '" data-t="num" value="' + v + '" class="lux-input !py-1">',
        color: (k, v) => '<span class="flex items-center gap-1"><input type="color" data-k="' + k + '" data-t="color" value="' + (v === 'transparent' ? '#ffffff' : v) + '" class="h-8 w-10 border border-line rounded"' + (v === 'transparent' ? ' disabled' : '') + '>'
            + '<label class="text-[11px] text-muted flex items-center gap-1"><input type="checkbox" data-k="' + k + '" data-t="none"' + (v === 'transparent' ? ' checked' : '') + '>none</label></span>',
        solid: (k, v) => '<input type="color" data-k="' + k + '" data-t="color" value="' + v + '" class="h-8 w-10 border border-line rounded">',
        bool: (k, v, label) => '<label class="text-xs flex items-center gap-1"><input type="checkbox" data-k="' + k + '" data-t="bool"' + (v ? ' checked' : '') + '>' + label + '</label>',
        select: (k, v, opts) => '<select data-k="' + k + '" data-t="text" class="lux-input !py-1">' + opts.map((o) => '<option' + (o === v ? ' selected' : '') + '>' + esc(o) + '</option>').join('') + '</select>',
    };
    const row = (label, html) => '<label class="block text-[11px] text-muted">' + label + '<div class="mt-0.5">' + html + '</div></label>';

    function drawProps() {
        const el = selected();
        if (!el) { props.innerHTML = '<p class="text-xs text-muted">Click an element on the card to edit it, or add one from the left.</p>'; return; }
        let h = '<div class="flex flex-wrap gap-1 mb-3">'
            + ['duplicate:Duplicate', 'front:To front', 'back:To back', 'center:Center', 'lock:' + (el.locked ? 'Unlock' : 'Lock'), 'delete:Delete'].map((a) => { const [k, l] = a.split(':'); return '<button type="button" data-act="' + k + '" class="text-[11px] px-2 py-1 rounded border ' + (k === 'delete' ? 'border-red-300 text-red-600' : 'border-line') + '">' + l + '</button>'; }).join('')
            + '</div><div class="grid grid-cols-2 gap-2">'
            + row('X (mm)', FIELD.num('x', el.x)) + row('Y (mm)', FIELD.num('y', el.y)) + row('Width', FIELD.num('w', el.w)) + row('Height', FIELD.num('h', el.h, el.type === 'shape' ? 0.1 : 0.5)) + '</div>';
        if (el.type === 'text') {
            h += row('Text — use {{guest_name}} etc.', '<textarea data-k="text" data-t="text" rows="3" class="lux-input !py-1">' + esc(el.text) + '</textarea>')
                + '<div class="grid grid-cols-2 gap-2 mt-2">' + row('Font', FIELD.select('font', el.font, C.fonts)) + row('Size (pt)', FIELD.num('size', el.size, 1))
                + row('Colour', FIELD.solid('color', el.color)) + row('Align', FIELD.select('align', el.align, ['left', 'center', 'right']))
                + row('Letter spacing', FIELD.num('spacing', el.spacing || 0, 0.02)) + row('Line height', FIELD.num('line', el.line || 1.3, 0.1)) + '</div>'
                + '<div class="flex gap-3 mt-2">' + FIELD.bool('bold', el.bold, 'Bold') + FIELD.bool('italic', el.italic, 'Italic') + FIELD.bool('upper', el.upper, 'CAPS') + '</div>';
        } else if (el.type === 'image') {
            h += '<div class="mt-2"><label class="btn-ghost text-xs cursor-pointer">Replace image<input type="file" accept="image/png,image/jpeg,image/webp" data-upload="el" class="hidden"></label></div>'
                + '<div class="grid grid-cols-2 gap-2 mt-2">' + row('Fit', FIELD.select('fit', el.fit, ['cover', 'contain'])) + row('Shape', FIELD.select('mask', el.mask || 'rect', ['rect', 'circle', 'arch']))
                + row('Corner radius', FIELD.num('radius', el.radius || 0)) + '</div>'
                + ((el.src || '').includes('photo-placeholder') ? '<p class="text-[11px] text-gold mt-2">Placeholder: click “Replace image” to put your photo here.</p>' : '');
        } else if (el.type === 'qr') {
            h += '<p class="text-xs text-muted mt-2">Each guest gets their own code. Ushers scan it at the entrance to check the guest in. Keep it at least 20 mm and dark on light.</p>'
                + '<div class="grid grid-cols-2 gap-2 mt-2">' + row('Dark', FIELD.solid('color', el.color)) + row('Light', FIELD.solid('bg', el.bg)) + '</div>';
        } else if (el.type === 'shape') {
            h += '<div class="grid grid-cols-2 gap-2 mt-2">' + (el.shape !== 'line' ? row('Fill', FIELD.color('fill', el.fill)) : '') + row(el.shape === 'line' ? 'Colour' : 'Outline', FIELD.color('stroke', el.stroke))
                + row(el.shape === 'line' ? 'Thickness' : 'Outline width', FIELD.num('stroke_width', el.stroke_width || 0, 0.1)) + (el.shape === 'rect' ? row('Corner radius', FIELD.num('radius', el.radius || 0)) : '') + '</div>';
        }
        h += '<div class="grid grid-cols-2 gap-2 mt-2">' + row('Rotate (°)', FIELD.num('rotation', el.rotation || 0, 1)) + '</div>';
        h += '<div class="mt-2">' + row('Opacity', '<input type="range" min="0" max="1" step="0.05" data-k="opacity" data-t="num" value="' + el.opacity + '" class="w-full">') + '</div>';
        props.innerHTML = h;
    }

    function readField(t) {
        if (t.dataset.t === 'num') return parseFloat(t.value) || 0;
        if (t.dataset.t === 'bool') return t.checked;
        return t.value;
    }

    props.addEventListener('input', (e) => {
        const t = e.target, el = selected();
        if (!el || !t.dataset.k || t.dataset.t === 'none') return;
        change(() => { el[t.dataset.k] = readField(t); }, el.id + t.dataset.k);
    });
    props.addEventListener('change', async (e) => {
        const t = e.target, el = selected();
        if (!el) return;
        if (t.dataset.t === 'none') { change(() => { el[t.dataset.k] = t.checked ? 'transparent' : '#b08d57'; }); drawProps(); }
        if (t.dataset.upload === 'el' && t.files[0]) { const url = await upload(t.files[0]); change(() => { el.src = url; }); }
    });
    props.addEventListener('click', (e) => {
        const a = e.target.dataset.act, el = selected();
        if (!a || !el) return;
        const els = face().elements, i = els.indexOf(el);
        if (a === 'delete') { change(() => els.splice(i, 1)); select(null); return; }
        if (a === 'duplicate') { const c = Object.assign({}, el, { id: uid(), x: el.x + 3, y: el.y + 3, locked: false }); change(() => els.splice(i + 1, 0, c)); select(c.id); return; }
        if (a === 'front') change(() => { els.splice(i, 1); els.push(el); });
        if (a === 'back') change(() => { els.splice(i, 1); els.unshift(el); });
        if (a === 'center') change(() => { el.x = snap((S.card.width - el.w) / 2); });
        if (a === 'lock') change(() => { el.locked = !el.locked; });
        drawCanvas(); drawProps();
    });

    /* ---------- layers ---------- */
    function label(el) {
        if (el.name) return el.name;
        if (el.type === 'text') return (el.text || 'Text').slice(0, 28);
        return { qr: 'QR code', image: 'Image', shape: el.shape }[el.type] || el.type;
    }
    function drawLayers() {
        layers.innerHTML = '';
        face().elements.slice().reverse().forEach((el) => {
            const li = document.createElement('li');
            li.className = 'flex items-center gap-1 text-xs px-2 py-1 rounded cursor-pointer ' + (el.id === S.sel ? 'bg-gold/15' : 'hover:bg-canvas');
            const name = document.createElement('span');
            name.className = 'flex-1 truncate' + (el.hidden ? ' line-through text-muted' : '');
            name.textContent = label(el);
            li.appendChild(name);
            [['up', '↑', 'Move up'], ['down', '↓', 'Move down'], ['hide', el.hidden ? '◌' : '●', el.hidden ? 'Show' : 'Hide'], ['lock', el.locked ? '🔒' : '🔓', el.locked ? 'Unlock' : 'Lock']].forEach(([k, t, title]) => {
                const b = document.createElement('button');
                b.type = 'button'; b.textContent = t; b.title = title; b.setAttribute('aria-label', title + ' ' + label(el)); b.className = 'px-1 text-muted hover:text-inktext';
                b.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const els = face().elements, i = els.indexOf(el);
                    change(() => {
                        if (k === 'up' && i < els.length - 1) [els[i], els[i + 1]] = [els[i + 1], els[i]];
                        if (k === 'down' && i > 0) [els[i], els[i - 1]] = [els[i - 1], els[i]];
                        if (k === 'hide') el.hidden = !el.hidden;
                        if (k === 'lock') el.locked = !el.locked;
                    });
                    drawProps();
                });
                li.appendChild(b);
            });
            li.addEventListener('click', () => select(el.id));
            layers.appendChild(li);
        });
        if (!face().elements.length) layers.innerHTML = '<li class="text-xs text-muted">No elements yet.</li>';
    }

    /* ---------- card panel (size, background, message) ---------- */
    function drawCardPanel() {
        document.querySelectorAll('[data-side]').forEach((b) => {
            const on = b.dataset.side === S.side;
            b.classList.toggle('!bg-gold', on); b.classList.toggle('!text-white', on);
            b.classList.toggle('hidden', b.dataset.side === 'back' && !S.card.back);
        });
        $('#inv-back-add').classList.toggle('hidden', !!S.card.back);
        $('#inv-back-remove').classList.toggle('hidden', !S.card.back);
        const bg = face().background;
        $('#inv-w').value = S.card.width; $('#inv-h').value = S.card.height;
        $('#inv-bg').value = bg.color === 'transparent' ? '#ffffff' : bg.color;
        $('#inv-border').value = bg.border_color === 'transparent' ? '#b08d57' : bg.border_color;
        $('#inv-border-w').value = bg.border_width; $('#inv-border-i').value = bg.border_inset;
        $('#inv-message').value = S.card.message || '';
        $('#inv-bg-clear').classList.toggle('hidden', !bg.image);
    }
    const cardInput = (id, fn) => $(id).addEventListener('input', (e) => change(() => fn(e.target.value), id));
    cardInput('#inv-w', (v) => { S.card.width = Math.max(50, Math.min(600, parseFloat(v) || 50)); });
    cardInput('#inv-h', (v) => { S.card.height = Math.max(50, Math.min(600, parseFloat(v) || 50)); });
    cardInput('#inv-bg', (v) => { face().background.color = v; });
    cardInput('#inv-border', (v) => { face().background.border_color = v; });
    cardInput('#inv-border-w', (v) => { face().background.border_width = parseFloat(v) || 0; if (face().background.border_color === 'transparent') face().background.border_color = $('#inv-border').value; });
    cardInput('#inv-border-i', (v) => { face().background.border_inset = parseFloat(v) || 0; });
    cardInput('#inv-message', (v) => { S.card.message = v; });
    $('#inv-size').addEventListener('change', (e) => {
        if (!e.target.value) return;
        const [w, h] = e.target.value.split('x').map(Number);
        change(() => { S.card.width = w; S.card.height = h; });
        drawCardPanel(); fit(); e.target.value = '';
    });
    $('#inv-bg-image').addEventListener('change', async (e) => { if (!e.target.files[0]) return; const url = await upload(e.target.files[0]); change(() => { face().background.image = url; }); drawCardPanel(); e.target.value = ''; });
    $('#inv-bg-clear').addEventListener('click', () => { change(() => { face().background.image = null; }); drawCardPanel(); });

    /* ---------- front / back ---------- */
    const setSide = (side) => { S.side = side; S.sel = null; drawAll(); };
    document.querySelectorAll('[data-side]').forEach((b) => b.addEventListener('click', () => setSide(b.dataset.side)));
    $('#inv-back-add').addEventListener('click', () => {
        change(() => { S.card.back = { background: { color: S.card.background.color, image: null, border_color: S.card.background.border_color, border_width: S.card.background.border_width, border_inset: S.card.background.border_inset }, elements: [] }; });
        setSide('back');
    });
    $('#inv-back-remove').addEventListener('click', () => {
        if (!confirm('Remove the back side and everything on it?')) return;
        change(() => { S.card.back = null; });
        setSide('front');
    });

    /* ---------- left panel ---------- */
    document.querySelectorAll('[data-add]').forEach((b) => b.addEventListener('click', () => add(b.dataset.add)));
    document.querySelectorAll('[data-asset]').forEach((b) => b.addEventListener('click', () => {
        const photo = b.dataset.asset.includes('photo-placeholder');
        add('image', { src: b.dataset.asset, fit: photo ? 'cover' : 'contain', name: b.title, w: photo ? 70 : 60, h: photo ? 90 : 60 });
    }));
    $('#inv-add-image').addEventListener('change', async (e) => { if (!e.target.files[0]) return; const url = await upload(e.target.files[0]); add('image', { src: url }); e.target.value = ''; });
    document.querySelectorAll('[data-ph]').forEach((b) => b.addEventListener('click', () => {
        const el = selected(), ph = '{{' + b.dataset.ph + '}}';
        if (el && el.type === 'text') { change(() => { el.text = (el.text ? el.text + ' ' : '') + ph; }); drawProps(); } else add('text', { text: ph });
    }));

    /* ---------- toolbar ---------- */
    async function save() {
        status.textContent = 'Saving…';
        const r = await fetch(C.saveUrl, { method: 'PUT', headers: { 'X-CSRF-TOKEN': C.csrf, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(S.card) });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) { status.textContent = j.message || 'Save failed — try again'; return false; }
        S.card = j.card; setDirty(false); drawAll();
        return true;
    }
    $('#inv-save').addEventListener('click', save);
    $('#inv-undo').addEventListener('click', undo);
    $('#inv-redo').addEventListener('click', redo);
    $('#inv-zoom-in').addEventListener('click', () => { S.zoom = Math.min(3, S.zoom * 1.2); drawCanvas(); });
    $('#inv-zoom-out').addEventListener('click', () => { S.zoom = Math.max(0.2, S.zoom / 1.2); drawCanvas(); });
    $('#inv-fit').addEventListener('click', fit);
    document.querySelectorAll('[data-save-first]').forEach((a) => a.addEventListener('click', async (e) => {
        if (!S.dirty) return;
        e.preventDefault();
        if (await save()) window.open(a.href, a.target || '_self');
    }));

    document.addEventListener('keydown', (e) => {
        const typing = /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName);
        const mod = e.metaKey || e.ctrlKey;
        if (mod && e.key.toLowerCase() === 's') { e.preventDefault(); save(); return; }
        if (typing) return;
        if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); e.shiftKey ? redo() : undo(); return; }
        if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); return; }
        const el = selected();
        if (!el) return;
        if (mod && e.key.toLowerCase() === 'd') { e.preventDefault(); props.querySelector('[data-act="duplicate"]').click(); return; }
        if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); props.querySelector('[data-act="delete"]').click(); return; }
        const step = e.shiftKey ? 5 : 0.5;
        const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
        if (moves && !el.locked) { e.preventDefault(); change(() => { el.x += moves[0]; el.y += moves[1]; }, el.id + 'nudge'); drawProps(); }
    });
    window.addEventListener('beforeunload', (e) => { if (S.dirty) { e.preventDefault(); e.returnValue = ''; } });
    window.addEventListener('resize', () => { clearTimeout(S.rt); S.rt = setTimeout(fit, 150); });

    drawAll();
    setDirty(false);
    if (document.fonts) document.fonts.ready.then(fit); else fit();
})();
