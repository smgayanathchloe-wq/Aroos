<?php

namespace App\Http\Controllers;

use App\Invitations\Design;
use App\Jobs\SendInvitationCard;
use App\Models\Guest;
use App\Models\InvitationDelivery;
use App\Models\InvitationDesign;
use App\Models\Wedding;
use App\Outreach\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Sends each guest their personalised card image by WhatsApp Cloud.
 * The browser renders the card (same renderer as print) and uploads the PNG;
 * the server stores it, queues the send, and tracks the status Meta reports.
 */
class InvitationDeliveryController extends Controller
{
    public function show(Wedding $wedding, InvitationDesign $design)
    {
        abort_unless($design->wedding_id === $wedding->id, 404);
        $guests = $wedding->guests()->with('seatingTable')->orderBy('first_name')->get();
        $latest = $wedding->invitationDeliveries()->latest('id')->get()->unique('guest_id')->keyBy('guest_id');

        $rows = $guests->map(function (Guest $g) use ($wedding, $design, $latest) {
            if (! $g->checkin_token) {
                $g->update(['checkin_token' => Str::random(48)]);
            }
            $d = $latest->get($g->id);

            return [
                'id' => $g->id, 'name' => $g->fullName(), 'phone' => $g->phone, 'valid' => (bool) Phone::normalize($g->phone),
                'values' => Design::values($wedding, $design->design, $g),
                'qr' => route('public.checkin.scan', [$wedding->slug, $g->checkin_token]),
                'delivery' => $d ? ['id' => $d->id, 'status' => $d->status, 'error' => $d->error, 'at' => $d->updated_at->format('j M H:i')] : null,
            ];
        });

        return view('invitations.send', [
            'wedding' => $wedding, 'design' => $design, 'card' => $design->card(), 'rows' => $rows,
            'problem' => SendInvitationCard::problem($wedding),
        ]);
    }

    public function store(Request $request, Wedding $wedding, InvitationDesign $design, Guest $guest)
    {
        abort_unless($design->wedding_id === $wedding->id && $guest->wedding_id === $wedding->id, 404);
        $data = $request->validate([
            'image' => 'required|file|mimes:png|mimetypes:image/png|max:4096',
            'batch' => 'required|uuid',
            'force' => 'sometimes|boolean',
        ]);
        if ($problem = SendInvitationCard::problem($wedding)) {
            return response()->json(['status' => 'failed', 'message' => $problem], 422);
        }
        $to = Phone::normalize($guest->phone);
        if (! $to) {
            return response()->json(['status' => 'skipped', 'message' => 'No valid phone number.'], 422);
        }
        $already = $wedding->invitationDeliveries()->where('guest_id', $guest->id)->whereIn('status', InvitationDelivery::DONE)->latest('id')->first();
        if ($already && ! ($data['force'] ?? false)) {
            return response()->json(['status' => 'skipped', 'message' => 'Already sent ('.$already->status.').'], 409);
        }

        $path = $request->file('image')->storeAs("weddings/{$wedding->id}/invitations/cards", $guest->id.'-'.Str::random(10).'.png', 'public');
        $delivery = $wedding->invitationDeliveries()->create([
            'guest_id' => $guest->id, 'design_id' => $design->id, 'batch' => $data['batch'], 'to' => $to, 'image_path' => $path,
        ]);
        SendInvitationCard::dispatch($delivery->id);

        return response()->json(['status' => $delivery->fresh()->status, 'id' => $delivery->id]);
    }

    /** Live statuses for the send page. */
    public function status(Request $request, Wedding $wedding)
    {
        $ids = array_slice(array_map('intval', (array) $request->query('ids', [])), 0, 1000);

        return response()->json($wedding->invitationDeliveries()->whereIn('id', $ids)->get(['id', 'guest_id', 'status', 'error', 'updated_at'])
            ->map(fn ($d) => ['id' => $d->id, 'guest_id' => $d->guest_id, 'status' => $d->status, 'error' => $d->error, 'at' => $d->updated_at->format('j M H:i')]));
    }

    public function retry(Wedding $wedding, InvitationDelivery $delivery)
    {
        abort_unless($delivery->wedding_id === $wedding->id, 404);
        abort_unless($delivery->status === 'failed', 422, 'Only failed sends can be retried.');
        $delivery->update(['status' => 'queued', 'error' => null]);
        SendInvitationCard::dispatch($delivery->id);

        return response()->json(['status' => $delivery->fresh()->status, 'id' => $delivery->id]);
    }
}
