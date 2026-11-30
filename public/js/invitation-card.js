/*
 * Renders an invitation design (see App\Invitations\Design) into the DOM.
 * One renderer for the editor, print and public pages so they all match.
 * Units: positions/sizes in mm, font size in pt. Needs qrcodejs for QR elements.
 */
(function () {
    const MM = 96 / 25.4; // CSS px per mm

    // Replaces {{field}}s; an empty field takes its " · " separator with it.
    function fill(text, values) {
        return String(text || '')
            .replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (m, k) => (values && k in values ? values[k] : m))
            .split('\n').map((l) => l.replace(/(\s*·\s*){2,}/g, ' · ').replace(/^\s*·\s*|\s*·\s*$/g, '')).join('\n');
    }

    function qr(node, text, el) {
        const size = Math.max(64, Math.round(Math.min(el.w, el.h) * MM * 4));
        node.innerHTML = '';
        if (typeof QRCode === 'undefined') { node.textContent = 'QR'; return; }
        new QRCode(node, { text: text || 'https://example.com', width: size, height: size, colorDark: el.color || '#000000', colorLight: el.bg || '#ffffff', correctLevel: QRCode.CorrectLevel.M });
        node.querySelectorAll('canvas,img').forEach((c) => { c.style.width = '100%'; c.style.height = '100%'; });
    }

    function element(el, values, qrText) {
        const n = document.createElement('div');
        n.dataset.id = el.id;
        n.className = 'inv-el inv-' + el.type;
        Object.assign(n.style, {
            position: 'absolute', left: el.x + 'mm', top: el.y + 'mm', width: el.w + 'mm', height: el.h + 'mm',
            opacity: el.opacity ?? 1, display: el.hidden ? 'none' : '', boxSizing: 'border-box',
            transform: el.rotation ? 'rotate(' + el.rotation + 'deg)' : '',
        });
        if (el.type === 'text') {
            Object.assign(n.style, {
                fontFamily: '"' + el.font + '", serif', fontSize: el.size + 'pt', color: el.color, textAlign: el.align,
                fontWeight: el.bold ? '700' : '400', fontStyle: el.italic ? 'italic' : 'normal',
                textTransform: el.upper ? 'uppercase' : 'none', letterSpacing: (el.spacing || 0) + 'em',
                lineHeight: el.line || 1.3, whiteSpace: 'pre-wrap', overflowWrap: 'break-word',
            });
            n.textContent = fill(el.text, values);
        } else if (el.type === 'image') {
            if (el.src) {
                const img = document.createElement('img');
                img.src = el.src; img.alt = ''; img.draggable = false;
                const radius = el.mask === 'circle' ? '50%' : el.mask === 'arch' ? (el.w / 2) + 'mm ' + (el.w / 2) + 'mm 0 0' : (el.radius || 0) + 'mm';
                Object.assign(img.style, { width: '100%', height: '100%', objectFit: el.fit || 'cover', borderRadius: radius, display: 'block' });
                n.appendChild(img);
            } else {
                Object.assign(n.style, { border: '1px dashed #bbb', color: '#999', fontSize: '9pt', display: el.hidden ? 'none' : 'flex', alignItems: 'center', justifyContent: 'center' });
                n.textContent = 'Image';
            }
        } else if (el.type === 'qr') {
            const box = document.createElement('div');
            Object.assign(box.style, { width: Math.min(el.w, el.h) + 'mm', height: Math.min(el.w, el.h) + 'mm', margin: '0 auto' });
            n.appendChild(box);
            qr(box, qrText, el);
        } else if (el.type === 'shape') {
            if (el.shape === 'line') {
                Object.assign(n.style, { height: Math.max(el.stroke_width || 0.3, 0.2) + 'mm', background: el.stroke !== 'transparent' ? el.stroke : el.fill });
            } else {
                Object.assign(n.style, {
                    background: el.fill, border: (el.stroke_width || 0) + 'mm solid ' + el.stroke,
                    borderRadius: el.shape === 'ellipse' ? '50%' : (el.radius || 0) + 'mm',
                });
            }
        }
        return n;
    }

    /** Fills the card background (also used for the print bleed area). */
    function paintBackground(node, bg) {
        node.style.backgroundColor = bg.color || '#ffffff';
        if (bg.image) {
            node.style.backgroundImage = 'url("' + String(bg.image).replace(/["\\]/g, '') + '")';
            node.style.backgroundSize = 'cover';
            node.style.backgroundPosition = 'center';
        }
    }

    /**
     * card = {width, height, message, background, elements, back}; values = placeholder map;
     * qrText = what the QR codes encode; side = 'front' | 'back'.
     * Returns the card node (appended to container).
     */
    function render(container, card, values, qrText, side) {
        const face = side === 'back' && card.back ? card.back : card;
        const bg = face.background || {};
        const root = document.createElement('div');
        root.className = 'inv-card';
        Object.assign(root.style, { position: 'relative', width: card.width + 'mm', height: card.height + 'mm', overflow: 'hidden', flex: 'none' });
        paintBackground(root, bg);
        if (bg.border_width > 0 && bg.border_color !== 'transparent') {
            const b = document.createElement('div');
            const i = (bg.border_inset || 0) + 'mm';
            Object.assign(b.style, { position: 'absolute', top: i, left: i, right: i, bottom: i, border: bg.border_width + 'mm solid ' + bg.border_color, pointerEvents: 'none' });
            root.appendChild(b);
        }
        const vals = Object.assign({}, values, { invitation_message: card.message || '' });
        (face.elements || []).forEach((el) => root.appendChild(element(el, vals, qrText)));
        container.innerHTML = '';
        container.appendChild(root);
        return root;
    }

    window.InvitationCard = { render, element, fill, paintBackground, MM };
})();
