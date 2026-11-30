/*
 * Wording import & scan: get paragraphs from a document (server), a PDF
 * (pdf.js) or a photo (clean-up + Tesseract OCR, all in the browser), let the
 * user correct and map them onto the card, preview, then save through the
 * normal design endpoint (which re-validates everything).
 */
(function () {
    const C = window.INV_IMPORT;
    const $ = (s) => document.querySelector(s);
    const status = $('#src-status'), bar = $('#progress'), barFill = bar.firstElementChild;
    const cv = $('#scan-canvas'), ctx = cv.getContext('2d', { willReadFrequently: true });
    let paras = [];
    const src = { name: null, kind: null, saved: false };
    const scan = { base: null, angle: 0, sel: null, out: null };
    const workers = {};

    const say = (t) => { status.textContent = t; };
    const progress = (p) => { bar.classList.toggle('hidden', p === null); barFill.style.width = Math.round((p || 0) * 100) + '%'; };

    /* ---------- sources ---------- */
    $('#doc-file').addEventListener('change', (e) => handleFile(e.target.files[0], 'doc'));
    $('#cam-file').addEventListener('change', (e) => handleFile(e.target.files[0], 'image'));
    $('#img-file').addEventListener('change', (e) => handleFile(e.target.files[0], 'image'));

    async function handleFile(file, via) {
        if (!file) return;
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        try {
            if (file.type.startsWith('image/')) return await loadImage(file);
            if (ext === 'pdf') return await readPdf(file, via === 'image');
            return await readOnServer(file);
        } catch (err) {
            say('Could not read the file: ' + (err.message || err)); progress(null);
        } finally {
            document.querySelectorAll('input[type=file]').forEach((i) => { i.value = ''; });
        }
    }

    async function readOnServer(file) {
        say('Reading ' + file.name + '…');
        const fd = new FormData(); fd.append('file', file);
        const r = await fetch(C.extractUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': C.csrf, Accept: 'application/json' }, body: fd });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) { say(j.message || (j.errors && Object.values(j.errors)[0][0]) || 'Could not read the file.'); return; }
        setParagraphs(j.paragraphs, file.name, 'document');
    }

    /* ---------- PDF: text layer, or OCR when it is a scan ---------- */
    async function readPdf(file, preferOcr) {
        if (typeof pdfjsLib === 'undefined') { say('PDF reader failed to load. Check the connection.'); return; }
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        say('Opening PDF…');
        const pdf = await pdfjsLib.getDocument({ data: await file.arrayBuffer() }).promise;
        const pages = Math.min(pdf.numPages, 10);
        let out = [];
        for (let n = 1; n <= pages; n++) out = out.concat(pdfParagraphs(await (await pdf.getPage(n)).getTextContent()));
        const chars = out.reduce((s, p) => s + p.text.length, 0);
        if (chars >= 30 && !preferOcr) { setParagraphs(out, file.name, 'pdf'); return; }

        say(chars < 30 ? 'This PDF is a scan. Reading it with OCR…' : 'Reading with OCR…');
        let text = '';
        for (let n = 1; n <= Math.min(pages, 5); n++) {
            const page = await pdf.getPage(n);
            const vp = page.getViewport({ scale: 2.2 });
            const c = document.createElement('canvas'); c.width = vp.width; c.height = vp.height;
            await page.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
            text += '\n\n' + await ocr(enhance(c, 1.3, 0, false), (p) => progress((n - 1 + p) / Math.min(pages, 5)));
        }
        setParagraphs(textParagraphs(text), file.name + ' (OCR)', 'scan');
    }

    function pdfParagraphs(content) {
        const items = content.items.filter((i) => i.str.trim()).map((i) => ({ s: i.str, x: i.transform[4], y: i.transform[5], h: Math.abs(i.transform[3]) || 10 }));
        items.sort((a, b) => b.y - a.y || a.x - b.x);
        const lines = [];
        items.forEach((i) => {
            const last = lines[lines.length - 1];
            if (last && Math.abs(last.y - i.y) < i.h * 0.5) last.s += (last.s.endsWith(' ') || i.s.startsWith(' ') ? '' : ' ') + i.s;
            else lines.push({ s: i.s, y: i.y, h: i.h });
        });
        const out = [];
        lines.forEach((l, k) => {
            const gap = k ? lines[k - 1].y - l.y : 0;
            if (!k || gap > l.h * 1.8) out.push({ text: l.s.trim(), heading: false, size: l.h });
            else out[out.length - 1].text += '\n' + l.s.trim();
        });
        const body = out.map((p) => p.size).sort((a, b) => a - b)[Math.floor(out.length / 2)] || 10;
        return out.map((p) => ({ text: p.text, heading: p.size > body * 1.3 }));
    }

    /* ---------- photo clean-up ---------- */
    async function loadImage(file) {
        const img = await createImageBitmap(file, { imageOrientation: 'from-image' }).catch(() => null);
        if (!img) { say('That image could not be opened.'); return; }
        const s = Math.min(1, 2400 / Math.max(img.width, img.height));
        scan.base = document.createElement('canvas');
        scan.base.width = Math.round(img.width * s); scan.base.height = Math.round(img.height * s);
        scan.base.getContext('2d').drawImage(img, 0, 0, scan.base.width, scan.base.height);
        scan.original = scan.base; scan.angle = 0; scan.sel = null; scan.persp = null; scan.name = file.name; $('#f-angle').value = 0;
        $('#scan-tools').classList.remove('hidden');
        say('Photo loaded. Straighten, crop to the text, then "Read text from photo".');
        renderScan();
        $('#scan-tools').scrollIntoView({ behavior: 'smooth' });
    }

    function rotated(src, deg) {
        const r = deg * Math.PI / 180, cos = Math.abs(Math.cos(r)), sin = Math.abs(Math.sin(r));
        const c = document.createElement('canvas');
        c.width = Math.round(src.width * cos + src.height * sin); c.height = Math.round(src.width * sin + src.height * cos);
        const x = c.getContext('2d');
        x.fillStyle = '#ffffff'; x.fillRect(0, 0, c.width, c.height);
        x.translate(c.width / 2, c.height / 2); x.rotate(r); x.drawImage(src, -src.width / 2, -src.height / 2);
        return c;
    }

    // Grayscale + contrast/brightness (+ optional threshold): what OCR reads best.
    function enhance(src, contrast, bright, bw) {
        const c = document.createElement('canvas'); c.width = src.width; c.height = src.height;
        const x = c.getContext('2d', { willReadFrequently: true }); x.drawImage(src, 0, 0);
        const d = x.getImageData(0, 0, c.width, c.height), p = d.data;
        let sum = 0;
        for (let i = 0; i < p.length; i += 4) {
            let v = (0.299 * p[i] + 0.587 * p[i + 1] + 0.114 * p[i + 2] - 128) * contrast + 128 + bright;
            v = v < 0 ? 0 : v > 255 ? 255 : v;
            p[i] = p[i + 1] = p[i + 2] = v; sum += v;
        }
        if (bw) {
            const t = (sum / (p.length / 4)) * 0.85;
            for (let i = 0; i < p.length; i += 4) p[i] = p[i + 1] = p[i + 2] = p[i] > t ? 255 : 0;
        }
        x.putImageData(d, 0, 0);
        return c;
    }

    function renderScan() {
        if (!scan.base) return;
        scan.out = enhance(rotated(scan.base, scan.angle), +$('#f-contrast').value, +$('#f-bright').value, $('#f-bw').checked);
        cv.width = scan.out.width; cv.height = scan.out.height;
        ctx.drawImage(scan.out, 0, 0);
        if (scan.sel) {
            const s = scan.sel;
            ctx.fillStyle = 'rgba(0,0,0,.35)';
            ctx.fillRect(0, 0, cv.width, s.y); ctx.fillRect(0, s.y + s.h, cv.width, cv.height - s.y - s.h);
            ctx.fillRect(0, s.y, s.x, s.h); ctx.fillRect(s.x + s.w, s.y, cv.width - s.x - s.w, s.h);
            ctx.strokeStyle = '#2f80ed'; ctx.lineWidth = Math.max(2, cv.width / 400); ctx.strokeRect(s.x, s.y, s.w, s.h);
        }
        if (scan.persp) {
            const p = scan.persp, r = Math.max(8, cv.width / 90);
            ctx.strokeStyle = '#2f80ed'; ctx.lineWidth = Math.max(2, cv.width / 400);
            ctx.beginPath(); p.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y))); ctx.closePath(); ctx.stroke();
            ctx.fillStyle = 'rgba(47,128,237,.85)';
            p.forEach(([x, y]) => { ctx.beginPath(); ctx.arc(x, y, r, 0, Math.PI * 2); ctx.fill(); });
        }
        $('#crop-btn').disabled = !scan.sel;
        $('#persp-apply').classList.toggle('hidden', !scan.persp);
        $('#persp-btn').textContent = scan.persp ? 'Cancel perspective' : '⬚ Fix perspective';
    }

    /* Perspective: solve the homography mapping the output rectangle onto the 4 picked corners. */
    function homography(pts, W, H) {
        const dst = [[0, 0], [W, 0], [W, H], [0, H]], A = [], b = [];
        dst.forEach(([u, v], i) => {
            const [x, y] = pts[i];
            A.push([u, v, 1, 0, 0, 0, -u * x, -v * x]); b.push(x);
            A.push([0, 0, 0, u, v, 1, -u * y, -v * y]); b.push(y);
        });
        for (let c = 0; c < 8; c++) {           // Gaussian elimination, partial pivot
            let m = c;
            for (let r = c + 1; r < 8; r++) if (Math.abs(A[r][c]) > Math.abs(A[m][c])) m = r;
            [A[c], A[m]] = [A[m], A[c]]; [b[c], b[m]] = [b[m], b[c]];
            if (Math.abs(A[c][c]) < 1e-12) throw new Error('corners are in a line');
            for (let r = 0; r < 8; r++) {
                if (r === c) continue;
                const f = A[r][c] / A[c][c];
                for (let k = c; k < 8; k++) A[r][k] -= f * A[c][k];
                b[r] -= f * b[c];
            }
        }
        return b.map((v, i) => v / A[i][i]);
    }

    function warp(source, pts) {
        const d = (a, c) => Math.hypot(a[0] - c[0], a[1] - c[1]);
        let W = Math.round(Math.max(d(pts[0], pts[1]), d(pts[3], pts[2]))), H = Math.round(Math.max(d(pts[0], pts[3]), d(pts[1], pts[2])));
        const k = Math.min(1, Math.sqrt(6e6 / (W * H)));
        W = Math.max(20, Math.round(W * k)); H = Math.max(20, Math.round(H * k));
        const h = homography(pts, W, H);
        const sw = source.width, sh = source.height;
        const s = source.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, sw, sh).data;
        const out = document.createElement('canvas'); out.width = W; out.height = H;
        const ox = out.getContext('2d'), img = ox.createImageData(W, H), o = img.data;
        for (let v = 0; v < H; v++) {
            for (let u = 0; u < W; u++) {
                const z = h[6] * u + h[7] * v + 1, x = (h[0] * u + h[1] * v + h[2]) / z, y = (h[3] * u + h[4] * v + h[5]) / z;
                const j = (v * W + u) * 4;
                if (x < 0 || y < 0 || x >= sw - 1 || y >= sh - 1) { o[j] = o[j + 1] = o[j + 2] = 255; o[j + 3] = 255; continue; }
                const x0 = x | 0, y0 = y | 0, fx = x - x0, fy = y - y0, i00 = (y0 * sw + x0) * 4, i10 = i00 + 4, i01 = i00 + sw * 4, i11 = i01 + 4;
                for (let c = 0; c < 3; c++) o[j + c] = (s[i00 + c] * (1 - fx) + s[i10 + c] * fx) * (1 - fy) + (s[i01 + c] * (1 - fx) + s[i11 + c] * fx) * fy;
                o[j + 3] = 255;
            }
        }
        ox.putImageData(img, 0, 0);
        return out;
    }
    ['#f-angle', '#f-contrast', '#f-bright', '#f-bw'].forEach((id) => $(id).addEventListener('input', () => { scan.angle = +$('#f-angle').value; scan.sel = null; renderScan(); }));

    cv.addEventListener('pointerdown', (e) => {
        if (!scan.base) return;
        const r = cv.getBoundingClientRect(), k = cv.width / r.width;
        const sx = (e.clientX - r.left) * k, sy = (e.clientY - r.top) * k;
        try { cv.setPointerCapture(e.pointerId); } catch (_) { /* pointer already released */ }
        if (scan.persp) {
            let best = -1, bd = Infinity;
            scan.persp.forEach(([x, y], i) => { const dd = Math.hypot(x - sx, y - sy); if (dd < bd) { bd = dd; best = i; } });
            if (bd > cv.width / 12) return;
            const drag = (ev) => { scan.persp[best] = [Math.max(0, Math.min(cv.width, (ev.clientX - r.left) * k)), Math.max(0, Math.min(cv.height, (ev.clientY - r.top) * k))]; renderScan(); };
            const stop = () => { cv.removeEventListener('pointermove', drag); cv.removeEventListener('pointerup', stop); };
            cv.addEventListener('pointermove', drag); cv.addEventListener('pointerup', stop);
            return;
        }
        const move = (ev) => {
            const x = Math.max(0, Math.min(cv.width, (ev.clientX - r.left) * k)), y = Math.max(0, Math.min(cv.height, (ev.clientY - r.top) * k));
            scan.sel = { x: Math.min(sx, x), y: Math.min(sy, y), w: Math.abs(x - sx), h: Math.abs(y - sy) };
            renderScan();
        };
        const up = () => { cv.removeEventListener('pointermove', move); cv.removeEventListener('pointerup', up); if (scan.sel && (scan.sel.w < 20 || scan.sel.h < 20)) { scan.sel = null; renderScan(); } };
        cv.addEventListener('pointermove', move); cv.addEventListener('pointerup', up);
    });

    document.querySelectorAll('[data-op]').forEach((b) => b.addEventListener('click', () => {
        if (!scan.base) return;
        const op = b.dataset.op;
        if (op === 'rotl' || op === 'rotr') scan.base = rotated(scan.base, op === 'rotl' ? -90 : 90);
        if (op === 'crop' && scan.sel) {
            const src = rotated(scan.base, scan.angle), s = scan.sel, c = document.createElement('canvas');
            c.width = Math.round(s.w); c.height = Math.round(s.h);
            c.getContext('2d').drawImage(src, s.x, s.y, s.w, s.h, 0, 0, c.width, c.height);
            scan.base = c; scan.angle = 0; $('#f-angle').value = 0;
        }
        if (op === 'persp') {
            const w = cv.width, h = cv.height, m = 0.08;
            scan.persp = scan.persp ? null : [[w * m, h * m], [w * (1 - m), h * m], [w * (1 - m), h * (1 - m)], [w * m, h * (1 - m)]];
            scan.sel = null; renderScan(); return;
        }
        if (op === 'persp-apply' && scan.persp) {
            try { scan.base = warp(rotated(scan.base, scan.angle), scan.persp); scan.angle = 0; $('#f-angle').value = 0; } catch (err) { say('Perspective failed: ' + err.message); }
            scan.persp = null;
        }
        if (op === 'reset') { scan.persp = null; scan.base = scan.original; scan.angle = 0; $('#f-angle').value = 0; $('#f-contrast').value = 1.3; $('#f-bright').value = 0; $('#f-bw').checked = false; }
        scan.sel = null;
        renderScan();
    }));

    $('#ocr-btn').addEventListener('click', async () => {
        if (!scan.out) return;
        const btn = $('#ocr-btn'); btn.disabled = true;
        try {
            const text = await ocr(scan.out, progress);
            setParagraphs(textParagraphs(text), scan.name || 'photo', 'scan');
        } catch (e) { say('Text reading failed: ' + (e.message || e)); }
        btn.disabled = false; progress(null);
    });

    async function ocr(canvas, onProgress) {
        if (typeof Tesseract === 'undefined') throw new Error('the OCR engine failed to load. Check the connection.');
        const lang = $('#ocr-lang').value;
        say('Reading text… the first time downloads the language data (a few MB).');
        if (!workers[lang]) {
            workers[lang] = Tesseract.createWorker(lang, 1, { logger: (m) => { if (m.status === 'recognizing text') onProgress(m.progress); } });
        }
        const w = await workers[lang];
        const { data } = await w.recognize(canvas);
        progress(null);
        return data.text || '';
    }

    // OCR text: one paragraph per line (invitations are line-based). A scripture
    // reference joins the verse above it; short ALL-CAPS lines are headings.
    const VERSE_REF = /^[(\-–— ]*(\d\s*)?[A-Za-z][A-Za-z.\- ]{1,24}\s+\d{1,3}\s*:\s*\d{1,3}/;
    function textParagraphs(t) {
        const out = [];
        t.replace(/\r/g, '').split('\n').map((l) => l.trim()).filter(Boolean).forEach((line) => {
            if (VERSE_REF.test(line) && out.length) { out[out.length - 1].text += '\n' + line; return; }
            out.push({ text: line, heading: line.length <= 40 && /[A-Z]/.test(line) && line === line.toUpperCase() });
        });
        return out;
    }

    /* ---------- review & mapping ---------- */
    const MONTHS = 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|januari|februari|machi|aprili|mei|juni|julai|agosti|septemba|oktoba|novemba|desemba';
    const DAYS = 'monday|tuesday|wednesday|thursday|friday|saturday|sunday|jumatatu|jumanne|jumatano|alhamisi|ijumaa|jumamosi|jumapili';
    const KINDS = [
        ['religious', /(\b\d{1,3}:\d{1,3}\b|bismillah|\ballah\b|\bgod\b|\bmungu\b|\blord\b|\bpsalm|zaburi|corinthians|wakorintho|quran|surah|بسم)/i],
        ['date', new RegExp('\\b(\\d{1,2}(st|nd|rd|th)?\\s+(' + MONTHS + ')[a-z]*|(' + MONTHS + ')[a-z]*\\s+\\d{1,2}|\\d{1,2}[/.-]\\d{1,2}[/.-]\\d{2,4}|' + DAYS + ')\\b', 'i')],
        ['time', /\b(\d{1,2}[:.]\d{2}\s*(am|pm|hrs)?|\d{1,2}\s*(am|pm)|saa\s+\d{1,2})\b/i],
        ['venue', /\b(hall|ukumbi|hotel|church|kanisa|cathedral|mosque|msikiti|garden|gardens|venue|resort|lodge|centre|center|parish|parokia)\b/i],
        ['names', /^[^\n]{2,60}\s(&|and|na)\s[^\n]{2,60}$/i],
    ];
    const kindOf = (t) => {
        const found = KINDS.find(([k, re]) => re.test(t) && (k !== 'names' || (t.split(/\s+/).length <= 5 && !/invit|request|karibu|karibisha|wanakualika/i.test(t))));
        return found ? found[0] : (t.length > 50 ? 'message' : 'text');
    };

    function textTargets() {
        const out = [];
        const add = (els, side) => (els || []).forEach((el) => { if (el.type === 'text') out.push(['r:' + side + ':' + el.id, 'Replace ' + (side === 'back' ? '(back) ' : '') + '“' + (el.name || el.text).replace(/\s+/g, ' ').slice(0, 30) + '”']); });
        add(C.card.elements, 'front');
        if (C.card.back) add(C.card.back.elements, 'back');
        return out;
    }

    function setParagraphs(list, source, kind) {
        Object.assign(src, { name: source, kind, saved: false });
        let messageTaken = false;
        const valid = new Set(['skip', 'message', 'add'].concat(textTargets().map(([v]) => v)));
        paras = (list || []).filter((p) => p.text && p.text.trim()).map((p) => {
            if (p.target && valid.has(p.target)) return { text: p.text.trim(), heading: !!p.heading, kind: p.kind || 'text', target: p.target, on: p.target !== 'skip' };
            const kind = p.heading ? 'heading' : kindOf(p.text);
            let target = 'add';
            if (['date', 'time', 'venue', 'names'].includes(kind)) target = 'skip';
            else if ((kind === 'religious' || kind === 'message') && !messageTaken) { target = 'message'; messageTaken = true; }
            return { text: p.text.trim(), heading: !!p.heading, kind, target, on: target !== 'skip' };
        });
        say(paras.length ? paras.length + ' paragraph(s) found in ' + source + '. Check them below.' : 'No text found in ' + source + '. Try a clearer, straighter photo, or crop closer to the text.');
        progress(null);
        $('#review').classList.toggle('hidden', !paras.length);
        drawParas(); preview();
        if (paras.length) $('#review').scrollIntoView({ behavior: 'smooth' });
    }

    function drawParas() {
        const list = $('#paras'), targets = [['skip', 'Skip'], ['message', 'Invitation message'], ['add', 'Add as new text']].concat(textTargets());
        list.innerHTML = '';
        paras.forEach((p, i) => {
            const li = document.createElement('li');
            li.className = 'border border-line rounded-lg p-3' + (p.on ? '' : ' opacity-60');
            const head = document.createElement('div');
            head.className = 'flex flex-wrap items-center gap-2 mb-2';
            const cb = document.createElement('input'); cb.type = 'checkbox'; cb.checked = p.on; cb.setAttribute('aria-label', 'Use paragraph ' + (i + 1));
            cb.addEventListener('change', () => { p.on = cb.checked; if (p.on && p.target === 'skip') p.target = 'add'; drawParas(); preview(); });
            const chip = document.createElement('span'); chip.className = 'chip'; chip.textContent = p.kind;
            const sel = document.createElement('select'); sel.className = 'lux-input !py-1 !w-auto text-xs ml-auto'; sel.setAttribute('aria-label', 'Where paragraph ' + (i + 1) + ' goes');
            targets.forEach(([v, l]) => { const o = document.createElement('option'); o.value = v; o.textContent = l; o.selected = v === p.target; sel.appendChild(o); });
            sel.addEventListener('change', () => { p.target = sel.value; p.on = p.target !== 'skip'; drawParas(); preview(); });
            const del = document.createElement('button'); del.type = 'button'; del.className = 'text-xs text-red-600'; del.textContent = 'Remove';
            del.addEventListener('click', () => { paras.splice(i, 1); drawParas(); preview(); });
            head.append(cb, chip, sel, del);
            const ta = document.createElement('textarea'); ta.className = 'lux-input text-sm'; ta.rows = Math.min(6, p.text.split('\n').length + 1); ta.value = p.text;
            ta.addEventListener('input', () => { p.text = ta.value; preview(); });
            li.append(head, ta);
            list.appendChild(li);
        });
        $('#apply').disabled = !paras.some((p) => p.on && p.target !== 'skip' && p.text.trim());
    }

    document.querySelectorAll('[data-load-import]').forEach((b) => b.addEventListener('click', () => {
        const imp = C.imports[b.dataset.loadImport];
        if (imp) { setParagraphs(imp.paragraphs, imp.source_name || 'earlier import', imp.kind); src.saved = true; }
    }));

    $('#sel-all').addEventListener('click', () => { paras.forEach((p) => { p.on = true; if (p.target === 'skip') p.target = 'add'; }); drawParas(); preview(); });
    $('#sel-none').addEventListener('click', () => { paras.forEach((p) => { p.on = false; p.target = 'skip'; }); drawParas(); preview(); });
    $('#add-para').addEventListener('click', () => { paras.push({ text: '', heading: false, kind: 'text', target: 'add', on: true }); $('#review').classList.remove('hidden'); drawParas(); });

    /* ---------- build the new card (same layout, chosen changes only) ---------- */
    function buildCard() {
        const card = JSON.parse(JSON.stringify(C.card));
        const used = paras.filter((p) => p.on && p.target !== 'skip' && p.text.trim());
        const message = used.filter((p) => p.target === 'message').map((p) => p.text.trim());
        if (message.length) card.message = message.join('\n').slice(0, 1000);

        const replace = {};
        used.filter((p) => p.target.startsWith('r:')).forEach((p) => { (replace[p.target] = replace[p.target] || []).push(p.text.trim()); });
        Object.entries(replace).forEach(([key, texts]) => {
            const [, side, id] = key.split(':');
            const el = ((side === 'back' ? card.back : card) || {}).elements?.find((e) => e.id === id);
            if (el) el.text = texts.join('\n');
        });

        const firstText = (card.elements || []).find((e) => e.type === 'text');
        const color = firstText ? firstText.color : '#222222';
        let y = 10;
        used.filter((p) => p.target === 'add').forEach((p, n) => {
            const size = p.heading ? 15 : 10.5;
            const lines = p.text.split('\n').reduce((s, l) => s + Math.max(1, Math.ceil(l.length / 48)), 0);
            const h = Math.max(7, Math.round(lines * size * 0.5 + 2));
            card.elements.push({ id: 'imp' + Date.now().toString(36) + n, type: 'text', name: 'Imported text', text: p.text.trim(), x: 12, y, w: card.width - 24, h,
                font: p.heading ? 'Playfair Display' : 'Lora', size, color, align: 'center', bold: !!p.heading, italic: false, upper: false, spacing: 0, line: 1.3, opacity: 1, rotation: 0, locked: false, hidden: false });
            y += h + 2;
        });
        return card;
    }

    function preview() {
        const box = $('#preview-box'), holder = $('#preview');
        const card = buildCard();
        InvitationCard.render(holder, card, C.values, C.qrSample);
        const s = Math.min(1, (box.clientWidth - 24) / (card.width * InvitationCard.MM));
        holder.style.transform = 'scale(' + s + ')'; holder.style.transformOrigin = 'top left';
        holder.style.height = card.height * InvitationCard.MM + 'px';
        box.style.height = card.height * InvitationCard.MM * s + 24 + 'px';
    }

    $('#apply').addEventListener('click', async () => {
        const btn = $('#apply'); btn.disabled = true; $('#apply-status').textContent = 'Saving…';
        if (!src.saved && src.kind) {   // keep the reviewed text for reuse (text only)
            const kept = paras.filter((p) => p.text.trim()).map((p) => ({ text: p.text.trim().slice(0, 2000), heading: p.heading, kind: p.kind, target: p.target }));
            if (kept.length) await fetch(C.importsUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': C.csrf, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ kind: src.kind, source_name: (src.name || '').slice(0, 255), paragraphs: kept.slice(0, 300) }) }).catch(() => {});
            src.saved = true;
        }
        const r = await fetch(C.saveUrl, { method: 'PUT', headers: { 'X-CSRF-TOKEN': C.csrf, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(buildCard()) });
        if (r.ok) { window.location = C.editUrl; return; }
        const j = await r.json().catch(() => ({}));
        $('#apply-status').textContent = j.message || 'Could not save. Try again.'; btn.disabled = false;
    });

    preview();
    window.addEventListener('resize', preview);
})();
