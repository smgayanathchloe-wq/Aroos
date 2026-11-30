<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Invitation · {{ $wedding->coupleNames() }}</title>
    <link href="{{ \App\Invitations\Design::fontsUrl() }}" rel="stylesheet">
    <style>
        body { margin: 0; min-height: 100vh; background: #191512; color: #f4ede3; font-family: Inter, system-ui, sans-serif; display: flex; flex-direction: column; align-items: center; gap: 18px; padding: 24px 16px; box-sizing: border-box; }
        #frame { width: 100%; max-width: 520px; display: flex; justify-content: center; }
        #holder { transform-origin: top left; }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; }
        .actions a, .actions button { background: linear-gradient(135deg, #b89668, #d4b98c); color: #0e0c0a; border: 0; padding: 10px 20px; border-radius: 6px; font-weight: 600; font-size: 14px; text-decoration: none; cursor: pointer; }
        .actions .ghost { background: transparent; color: #d4b98c; border: 1px solid #b8966888; }
        p.note { font-size: 13px; color: #a89c8b; text-align: center; max-width: 420px; margin: 0; }
    </style>
</head>
<body>
    <div id="frame"><div id="holder"></div></div>
    <p class="note">Please show the QR code on this card at the entrance{{ $guest->party_count > 1 ? ' (valid for '.$guest->party_count.' people)' : '' }}.</p>
    <div class="actions">
        <a href="{{ route('public.rsvp', [$wedding->slug, $guest->invite_token]) }}">RSVP</a>
        @if(! empty($card['back']))<button type="button" class="ghost" id="flip">See the back</button>@endif
        <button type="button" class="ghost" id="save">Save image</button>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/html-to-image@1.11.11/dist/html-to-image.js"></script>
    <script src="{{ asset('js/invitation-card.js') }}?v=3"></script>
    <script>
        const card = @json($card);
        const holder = document.getElementById('holder'), frame = document.getElementById('frame');
        const values = @json($values), qr = @json($qr);
        let side = 'front', node;
        function draw() { node = InvitationCard.render(holder, card, values, qr, side); node.style.boxShadow = '0 30px 80px rgba(0,0,0,.6)'; }
        draw();
        document.getElementById('flip')?.addEventListener('click', (e) => { side = side === 'front' ? 'back' : 'front'; draw(); e.target.textContent = side === 'front' ? 'See the back' : 'See the front'; });
        function fit() {
            const w = card.width * InvitationCard.MM, h = card.height * InvitationCard.MM;
            const s = Math.min(1.6, frame.clientWidth / w);
            holder.style.transform = 'scale(' + s + ')';
            frame.style.height = h * s + 'px';
            holder.style.width = w + 'px';
            frame.style.justifyContent = 'flex-start';
            holder.style.marginLeft = Math.max(0, (frame.clientWidth - w * s) / 2) + 'px';
        }
        fit(); window.addEventListener('resize', fit);
        document.getElementById('save').addEventListener('click', async () => {
            try {
                const url = await htmlToImage.toPng(node, { pixelRatio: 3, cacheBust: true });
                const a = document.createElement('a'); a.href = url; a.download = 'invitation.png'; a.click();
            } catch (e) { alert('Could not save the image here. Take a screenshot instead.'); }
        });
    </script>
</body>
</html>
