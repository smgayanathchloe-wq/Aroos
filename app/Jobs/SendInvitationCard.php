<?php

namespace App\Jobs;

use App\Models\InvitationDelivery;
use App\Models\Wedding;
use App\Outreach\Messaging\MessagingFactory;
use App\Outreach\Messaging\WhatsAppCloudProvider;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/** Sends one guest's card image by WhatsApp Cloud (approved template, image header). */
class SendInvitationCard implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public int $deliveryId)
    {
    }

    /** Why card sending is unavailable for this wedding, or null when ready. */
    public static function problem(Wedding $wedding): ?string
    {
        $config = $wedding->outreach();
        if ($config->get('messaging.provider') !== 'whatsapp_cloud') {
            return 'WhatsApp Cloud (Meta) is not the platform messaging provider.';
        }
        if (! $config->get('messaging.phone_number_id') || ! $config->secret('whatsapp_token')) {
            return 'WhatsApp Cloud phone number id or token is not set.';
        }
        if (! $config->get('messaging.invitation_template')) {
            return 'No approved WhatsApp invitation template is set.';
        }

        return null;
    }

    public function handle(MessagingFactory $factory): void
    {
        $delivery = InvitationDelivery::with(['wedding', 'guest'])->find($this->deliveryId);
        if (! $delivery || in_array($delivery->status, ['sent', 'delivered', 'read'], true) || ! $delivery->guest) {
            return; // gone, or already delivered by an earlier attempt
        }
        $wedding = $delivery->wedding;
        if ($problem = self::problem($wedding)) {
            $delivery->update(['status' => 'failed', 'error' => $problem]);

            return;
        }

        $delivery->update(['status' => 'sending', 'attempts' => $delivery->attempts + 1, 'error' => null]);
        $config = $wedding->outreach();
        /** @var WhatsAppCloudProvider $wa */
        $wa = $factory->make($config, 'whatsapp');
        $guest = $delivery->guest;

        try {
            $mediaId = $wa->uploadMedia(Storage::disk('public')->path($delivery->image_path), 'image/png');
            $id = $wa->sendTemplate($delivery->to, $config->get('messaging.invitation_template'), $config->get('messaging.invitation_template_language') ?: 'en', $mediaId, [
                $guest->first_name,
                $wedding->coupleNames(),
                $wedding->wedding_date ? Carbon::parse($wedding->wedding_date)->format('j F Y') : '-',
                route('public.invitation', [$wedding->slug, $guest->invite_token]),
            ]);
        } catch (\Throwable $e) {
            $delivery->update(['error' => mb_substr($e->getMessage(), 0, 1000)]); // shown while retries remain
            throw $e;
        }

        $delivery->update(['status' => 'sent', 'provider_message_id' => $id]);
        $guest->update(['invite_sent_at' => now()]);
    }

    /** All retries used up. */
    public function failed(\Throwable $e): void
    {
        InvitationDelivery::whereKey($this->deliveryId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
