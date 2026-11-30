<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\HandleInboundMessage;
use App\Models\InvitationDelivery;
use App\Models\WebhookReceipt;
use App\Outreach\Messaging\InboundMessage;
use App\Outreach\Messaging\TwilioMessagingProvider;
use App\Outreach\Messaging\WhatsAppCloudProvider;
use App\Outreach\OutreachConfig;
use App\Outreach\WeddingLocator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    public function __construct(private readonly WeddingLocator $locator)
    {
    }

    /** Meta subscription handshake. */
    public function verify(Request $request): Response
    {
        $token = OutreachConfig::platformSecret('whatsapp_verify_token');
        abort_unless($token && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'));
    }

    /**
     * WhatsApp Cloud API inbound messages. One platform number serves every
     * wedding: verify with the platform app secret, then route by sender.
     */
    public function cloud(Request $request): Response
    {
        abort_unless(WhatsAppCloudProvider::verifySignature($request, OutreachConfig::platformSecret('whatsapp_app_secret')), 403);

        foreach (WhatsAppCloudProvider::parse($request->json()->all()) as $message) {
            $this->route('whatsapp_cloud', $message);
        }
        // Delivery receipts for invitation cards (sent → delivered → read, or failed).
        foreach (WhatsAppCloudProvider::parseStatuses($request->json()->all()) as $s) {
            InvitationDelivery::where('provider_message_id', $s['id'])->first()?->applyStatus($s['status'], $s['error']);
        }

        return response('', 200); // statuses and unknown senders are acknowledged, not retried
    }

    /** Twilio inbound WhatsApp or SMS on the platform number. */
    public function twilio(Request $request): Response
    {
        abort_unless(TwilioMessagingProvider::verifySignature($request, OutreachConfig::platformSecret('twilio_token')), 403);
        $message = TwilioMessagingProvider::parse($request);
        abort_unless($message, 400);

        $this->route('twilio_message', $message);

        return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
    }

    private function route(string $provider, InboundMessage $message): void
    {
        $wedding = $this->locator->bySender($message->from);
        if (! $wedding) {
            Log::info('Outreach inbound from a number no wedding has', ['provider' => $provider]);

            return;
        }
        if (WebhookReceipt::firstTime($provider, $message->messageId)) {
            HandleInboundMessage::dispatch($wedding->id, $message);
        }
    }
}
