<?php

namespace App\Http\Controllers;

use App\Invitations\Design;
use App\Invitations\WordingExtractor;
use App\Models\Guest;
use App\Models\InvitationDesign;
use App\Models\InvitationTemplate;
use App\Models\Wedding;
use App\Outreach\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InvitationController extends Controller
{
    public function index(Request $request, Wedding $wedding)
    {
        $templates = InvitationTemplate::where('is_active', true)
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->category))
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->q.'%'))
            ->orderBy('sort_order')->orderBy('name')->get();
        $designs = $wedding->invitationDesigns()->latest('updated_at')->get();
        $primary = $designs->firstWhere('is_primary', true);
        $guests = $wedding->guests()->orderBy('first_name')->get();

        return view('invitations.index', compact('wedding', 'templates', 'designs', 'primary', 'guests'));
    }

    public function store(Request $request, Wedding $wedding)
    {
        $data = $request->validate(['template_id' => 'nullable|exists:invitation_templates,id']);
        $template = isset($data['template_id']) ? InvitationTemplate::where('is_active', true)->findOrFail($data['template_id']) : null;

        $w = $template->width_mm ?? 148;
        $h = $template->height_mm ?? 210;
        $design = $wedding->invitationDesigns()->create([
            'template_id' => $template?->id,
            'name' => $template ? $template->name : 'Blank card',
            'width_mm' => $w,
            'height_mm' => $h,
            'design' => Design::sanitize($template->design ?? [], $w, $h, $this->imagePrefixes($wedding)),
            'is_primary' => ! $wedding->invitationDesigns()->where('is_primary', true)->exists(),
        ]);

        return redirect()->route('invitations.edit', [$wedding, $design]);
    }

    public function edit(Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);

        return view('invitations.editor', [
            'wedding' => $wedding,
            'design' => $design,
            'card' => $design->card(),
            'values' => Design::values($wedding, $design->design),
            'qrSample' => route('public.checkin.scan', [$wedding->slug, 'SAMPLE']),
        ]);
    }

    /** Editor save (JSON). The design is re-validated; the editor reloads what was stored. */
    public function update(Request $request, Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);
        $data = $request->validate([
            'width' => 'required|numeric|min:50|max:600',
            'height' => 'required|numeric|min:50|max:600',
            'elements' => 'present|array|max:'.Design::MAX_ELEMENTS,
            'background' => 'nullable|array',
            'message' => 'nullable|string|max:1000',
            'back' => 'nullable|array',
            'back.elements' => 'sometimes|array|max:'.Design::MAX_ELEMENTS,
        ]);

        $design->update([
            'width_mm' => $data['width'],
            'height_mm' => $data['height'],
            'design' => Design::sanitize($request->only('message', 'background', 'elements', 'back'), $data['width'], $data['height'], $this->imagePrefixes($wedding)),
        ]);

        return response()->json(['ok' => true, 'card' => $design->fresh()->card()]);
    }

    /** Rename, or make this the card guests receive. */
    public function settings(Request $request, Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);
        $data = $request->validate(['name' => 'sometimes|required|string|max:120', 'primary' => 'sometimes|boolean']);

        if (! empty($data['primary'])) {
            $wedding->invitationDesigns()->update(['is_primary' => false]);
            $design->is_primary = true;
        }
        if (isset($data['name'])) {
            $design->name = $data['name'];
        }
        $design->save();

        return back()->with('success', 'Invitation updated.');
    }

    public function destroy(Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);
        $design->delete();
        if ($design->is_primary) {
            $wedding->invitationDesigns()->latest('updated_at')->first()?->update(['is_primary' => true]);
        }

        return redirect()->route('invitations.index', $wedding)->with('success', 'Invitation deleted.');
    }

    public function upload(Request $request, Wedding $wedding)
    {
        $request->validate(['image' => 'required|file|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:5120']);
        $path = $request->file('image')->store("weddings/{$wedding->id}/invitations", 'public');

        return response()->json(['url' => Storage::disk('public')->url($path)]);
    }

    /** Wording import & scan page (kept apart from the editor). */
    public function import(Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);

        return view('invitations.import', [
            'wedding' => $wedding, 'design' => $design, 'card' => $design->card(),
            'values' => Design::values($wedding, $design->design),
            'qrSample' => route('public.checkin.scan', [$wedding->slug, 'SAMPLE']),
            'imports' => $wedding->invitationImports()->latest()->limit(10)->get(['id', 'kind', 'source_name', 'paragraphs', 'created_at']),
        ]);
    }

    /** Keep the reviewed text of an import or scan (text only, no files) so it can be reused. */
    public function storeImport(Request $request, Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);
        $data = $request->validate([
            'kind' => 'required|in:document,pdf,scan',
            'source_name' => 'nullable|string|max:255',
            'paragraphs' => 'required|array|min:1|max:'.WordingExtractor::MAX_PARAGRAPHS,
            'paragraphs.*.text' => 'required|string|max:2000',
            'paragraphs.*.heading' => 'sometimes|boolean',
            'paragraphs.*.kind' => 'sometimes|string|max:20',
            'paragraphs.*.target' => 'sometimes|string|max:80',
        ]);

        $import = $wedding->invitationImports()->create($data + ['design_id' => $design->id, 'user_id' => $request->user()->id]);

        return response()->json(['id' => $import->id]);
    }

    /** Text from DOCX / TXT / CSV / XLSX as paragraphs. PDF and images are read in the browser. */
    public function extract(Request $request, Wedding $wedding)
    {
        $request->validate(['file' => 'required|file|max:10240|mimes:docx,txt,csv,tsv,xlsx'],
            ['file.mimes' => 'Upload DOCX, TXT, CSV or XLSX here. PDFs and photos are read on the page.']);
        $file = $request->file('file');

        try {
            $paragraphs = WordingExtractor::extract($file->getRealPath(), strtolower($file->getClientOriginalExtension()));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['paragraphs' => $paragraphs]);
    }

    /**
     * Print / save-as-PDF sheet: one card per page at exact size, optional bleed
     * and crop marks. ?guest=ID for one guest, ?sample=1 for an unpersonalised proof.
     */
    public function print(Request $request, Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);
        $opts = $request->validate([
            'guest' => 'nullable|integer',
            'sample' => 'nullable|boolean',
            'only' => 'nullable|in:all,not_sent,attending',
            'bleed' => 'nullable|numeric|min:0|max:5',
            'marks' => 'nullable|boolean',
        ]);

        if (! empty($opts['sample'])) {
            $cards = [['values' => Design::values($wedding, $design->design), 'qr' => route('public.checkin.scan', [$wedding->slug, 'SAMPLE']), 'name' => 'Sample']];
        } else {
            $guests = $wedding->guests()->with('seatingTable')->orderBy('first_name')
                ->when($opts['guest'] ?? null, fn ($q, $id) => $q->whereKey($id))
                ->when(($opts['only'] ?? 'all') === 'not_sent', fn ($q) => $q->whereNull('invite_sent_at'))
                ->when(($opts['only'] ?? 'all') === 'attending', fn ($q) => $q->where('rsvp_status', 'attending'))
                ->get();
            abort_if(($opts['guest'] ?? null) && $guests->isEmpty(), 404);
            $cards = $guests->map(fn (Guest $g) => [
                'values' => Design::values($wedding, $design->design, $g),
                'qr' => $this->checkinUrl($wedding, $g),
                'name' => $g->fullName(),
            ])->all();
        }

        return view('invitations.print', [
            'wedding' => $wedding, 'design' => $design, 'cards' => $cards,
            'bleed' => (float) ($opts['bleed'] ?? 0), 'marks' => (bool) ($opts['marks'] ?? false),
        ]);
    }

    /** Opens WhatsApp (free click-to-chat) with the guest's personal card link and records the send. */
    public function whatsapp(Wedding $wedding, Guest $guest)
    {
        abort_unless($guest->wedding_id === $wedding->id, 404);
        $link = route('public.invitation', [$wedding->slug, $guest->invite_token]);
        $date = $wedding->wedding_date ? \Carbon\Carbon::parse($wedding->wedding_date)->format('j F Y') : null;
        $text = "Habari {$guest->first_name},\n\nYou are invited to the wedding of {$wedding->coupleNames()}"
            .($date ? " on {$date}" : '').".\n\nYour invitation card: {$link}\n\nPlease show the QR code on the card at the entrance.";

        $guest->update(['invite_sent_at' => now()]);
        $phone = Phone::normalize($guest->phone);

        return redirect()->away('https://wa.me/'.($phone ?? '').'?text='.rawurlencode($text));
    }

    /** Super admin: add this design to the platform template library. */
    public function publishTemplate(Request $request, Wedding $wedding, InvitationDesign $design)
    {
        $this->own($wedding, $design);
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate(['category' => 'required|in:'.implode(',', array_keys(InvitationTemplate::CATEGORIES))]);

        // Copy this wedding's images into the shared template folder so other weddings may use them.
        $from = Storage::disk('public')->url("weddings/{$wedding->id}/invitations/");
        $copy = function (?string $url) use ($from) {
            if (! $url || ! str_starts_with($url, $from)) {
                return $url;
            }
            $src = "weddings/".Str::after($url, Storage::disk('public')->url('weddings/'));
            $dest = 'invitations/templates/'.Str::random(12).'-'.basename($src);
            Storage::disk('public')->copy($src, $dest);

            return Storage::disk('public')->url($dest);
        };
        $card = $design->design;
        $card['background']['image'] = $copy($card['background']['image'] ?? null);
        foreach ($card['elements'] as &$el) {
            if (($el['type'] ?? '') === 'image') {
                $el['src'] = $copy($el['src'] ?? null);
            }
        }
        unset($el);

        InvitationTemplate::create([
            'name' => $design->name, 'category' => $data['category'],
            'width_mm' => $design->width_mm, 'height_mm' => $design->height_mm, 'design' => $card,
            'sort_order' => (int) InvitationTemplate::max('sort_order') + 1,
        ]);

        return back()->with('success', 'Added to the template library.');
    }

    private function own(Wedding $wedding, InvitationDesign $design): void
    {
        abort_unless($design->wedding_id === $wedding->id, 404);
    }

    private function imagePrefixes(Wedding $wedding): array
    {
        return [
            Storage::disk('public')->url("weddings/{$wedding->id}/invitations/"),
            Storage::disk('public')->url('invitations/templates/'),
        ];
    }

    private function checkinUrl(Wedding $wedding, Guest $guest): string
    {
        if (! $guest->checkin_token) {
            $guest->update(['checkin_token' => Str::random(48)]);
        }

        return route('public.checkin.scan', [$wedding->slug, $guest->checkin_token]);
    }
}
