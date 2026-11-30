<?php

namespace Tests\Feature;

use App\Jobs\SendInvitationCard;
use App\Models\InvitationDelivery;
use App\Models\Wedding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\OutreachFixtures;
use Tests\TestCase;

class InvitationWhatsAppTest extends TestCase
{
    use OutreachFixtures, RefreshDatabase;

    private function setUpWedding(?string $template = 'wedding_card'): array
    {
        Storage::fake('public');
        $wedding = $this->makeWedding(['messaging' => ['invitation_template' => $template, 'invitation_template_language' => 'sw']]);
        $guest = $wedding->guests()->create(['first_name' => 'Neema', 'last_name' => 'Mushi', 'phone' => '0712 345 678']);
        $this->actingAs($wedding->user)->post(route('invitations.store', $wedding));

        return [$wedding, $guest, $wedding->invitationDesigns()->sole()];
    }

    private function sendCard(Wedding $wedding, $design, $guest, array $extra = [])
    {
        return $this->actingAs($wedding->user)->post(route('invitations.send.guest', [$wedding, $design, $guest]), $extra + [
            'image' => UploadedFile::fake()->image('card.png', 600, 850), 'batch' => (string) Str::uuid(),
        ], ['Accept' => 'application/json']);
    }

    public function test_card_image_is_sent_as_template_tracked_and_not_duplicated(): void
    {
        [$wedding, $guest, $design] = $this->setUpWedding();
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA1']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.CARD1']]]),
        ]);

        $this->actingAs($wedding->user)->get(route('invitations.send', [$wedding, $design]))->assertOk()->assertSee('Neema Mushi', false)->assertDontSee('not set up yet');

        $this->sendCard($wedding, $design, $guest)->assertOk()->assertJson(['status' => 'sent']);
        $delivery = InvitationDelivery::sole();
        $this->assertSame(['sent', 'wamid.CARD1', '255712345678'], [$delivery->status, $delivery->provider_message_id, $delivery->to]);
        Storage::disk('public')->assertExists($delivery->image_path);
        $this->assertNotNull($guest->fresh()->invite_sent_at);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages')
            && $r['type'] === 'template' && $r['template']['name'] === 'wedding_card' && $r['template']['language']['code'] === 'sw'
            && $r['template']['components'][0]['parameters'][0]['image']['id'] === 'MEDIA1'
            && $r['template']['components'][1]['parameters'][0]['text'] === 'Neema'
            && $r['template']['components'][1]['parameters'][3]['text'] === route('public.invitation', [$wedding->slug, $guest->invite_token]));

        // No accidental second send; an explicit resend is allowed.
        $this->sendCard($wedding, $design, $guest)->assertStatus(409)->assertJson(['status' => 'skipped']);
        $this->sendCard($wedding, $design, $guest, ['force' => 1])->assertOk();
        $this->assertSame(2, InvitationDelivery::count());

        // Meta delivery receipts move the status forward only.
        $hook = function (string $status) {
            $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.CARD1', 'status' => $status]]]]]]]]);
            $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'wa-secret')], $body)->assertOk();
        };
        $hook('read');
        $hook('delivered');
        $this->assertSame('read', $delivery->fresh()->status);

        $this->actingAs($wedding->user)->getJson(route('invitations.deliveries.status', [$wedding, 'ids' => [$delivery->id]]))
            ->assertOk()->assertJsonPath('0.status', 'read');
    }

    public function test_failure_is_recorded_and_can_be_retried(): void
    {
        [$wedding, $guest, $design] = $this->setUpWedding();
        $down = true;
        Http::fake(function ($r) use (&$down) {
            if (str_ends_with($r->url(), '/media')) {
                return Http::response(['id' => 'MEDIA1']);
            }

            return $down ? Http::response(['error' => ['message' => '(#131026) Message undeliverable']], 400) : Http::response(['messages' => [['id' => 'wamid.OK']]]);
        });

        $delivery = $wedding->invitationDeliveries()->create(['guest_id' => $guest->id, 'design_id' => $design->id, 'batch' => (string) Str::uuid(), 'to' => '255712345678',
            'image_path' => UploadedFile::fake()->image('c.png')->store("weddings/{$wedding->id}/invitations/cards", 'public')]);
        $job = new SendInvitationCard($delivery->id);
        try {
            $job->handle(app(\App\Outreach\Messaging\MessagingFactory::class));
            $this->fail('Expected the send to fail.');
        } catch (\Throwable $e) {
            $job->failed($e); // what the queue does after the last attempt
        }
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertStringContainsString('131026', $delivery->fresh()->error);

        $down = false;
        $this->actingAs($wedding->user)->postJson(route('invitations.deliveries.retry', [$wedding, $delivery]))->assertOk()->assertJson(['status' => 'sent']);
        $this->assertSame('wamid.OK', $delivery->fresh()->provider_message_id);
    }

    public function test_without_an_approved_template_nothing_is_sent(): void
    {
        [$wedding, $guest, $design] = $this->setUpWedding(null);
        Http::fake();

        $this->actingAs($wedding->user)->get(route('invitations.send', [$wedding, $design]))->assertOk()->assertSee('not set up yet');
        $this->sendCard($wedding, $design, $guest)->assertStatus(422)->assertJsonPath('message', 'No approved WhatsApp invitation template is set.');
        Http::assertNothingSent();
        $this->assertSame(0, InvitationDelivery::count());

        $stranger = $this->makeWedding();
        $this->actingAs($stranger->user)->get(route('invitations.send', [$wedding, $design]))->assertForbidden();
    }

    public function test_reviewed_import_text_is_kept_for_reuse(): void
    {
        [$wedding, , $design] = $this->setUpWedding();
        $this->actingAs($wedding->user)->postJson(route('invitations.imports.store', [$wedding, $design]), [
            'kind' => 'scan', 'source_name' => 'old-card.jpg',
            'paragraphs' => [['text' => 'Love is patient', 'heading' => false, 'kind' => 'religious', 'target' => 'message']],
        ])->assertOk();

        $this->actingAs($wedding->user)->get(route('invitations.import', [$wedding, $design]))
            ->assertOk()->assertSee('Earlier imports and scans')->assertSee('old-card.jpg')->assertSee('Use again');
        $this->actingAs($wedding->user)->postJson(route('invitations.imports.store', [$wedding, $design]), ['kind' => 'virus', 'paragraphs' => []])->assertUnprocessable();
    }
}
