<?php

namespace Tests\Feature;

use App\Invitations\Design;
use App\Models\InvitationTemplate;
use App\Models\User;
use App\Models\Wedding;
use Database\Seeders\InvitationTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvitationCardsTest extends TestCase
{
    use RefreshDatabase;

    private function wedding(): Wedding
    {
        $user = User::create(['name' => 'Owner', 'email' => uniqid().'@example.com', 'password' => bcrypt('p')]);

        return Wedding::create(['user_id' => $user->id, 'partner_a' => 'Asha', 'partner_b' => 'Juma', 'currency' => 'TZS', 'wedding_date' => '2027-03-20', 'venue_name' => 'Mlimani Hall']);
    }

    public function test_template_to_design_edit_print_and_public_card(): void
    {
        $this->seed(InvitationTemplateSeeder::class);
        $this->seed(InvitationTemplateSeeder::class); // re-run is safe
        $this->assertSame(69, InvitationTemplate::count());
        foreach (InvitationTemplate::all() as $t) {   // every bundled art file a template uses exists
            $srcs = array_filter(array_merge([$t->design['background']['image'] ?? null], array_column($t->design['elements'], 'src')));
            foreach ($srcs as $src) {
                $this->assertFileExists(public_path(ltrim($src, '/')), $t->name);
            }
        }

        $wedding = $this->wedding();
        $guest = $wedding->guests()->create(['first_name' => 'Neema', 'last_name' => 'Mushi', 'phone' => '0712 345 678', 'party_count' => 2]);
        $owner = $wedding->user;

        $this->actingAs($owner)->get(route('invitations.index', $wedding))->assertOk()->assertSee('Golden Elegance')->assertSee('Nikah Emerald');
        $this->actingAs($owner)->get(route('invitations.index', [$wedding, 'category' => 'islamic']))->assertSee('Nikah Emerald')->assertDontSee('Golden Elegance');

        $template = InvitationTemplate::where('name', 'Golden Elegance')->first();
        $this->actingAs($owner)->post(route('invitations.store', $wedding), ['template_id' => $template->id])->assertRedirect();
        $design = $wedding->invitationDesigns()->sole();
        $this->assertTrue($design->is_primary, 'The first design is the one guests get.');
        $this->assertSame('qr', collect($design->design['elements'])->firstWhere('type', 'qr')['type']);

        $this->actingAs($owner)->get(route('invitations.edit', [$wedding, $design]))->assertOk()->assertSee('invitation-editor.js')
            ->assertSee('data-asset="/invitation-assets/floral-corner-blush.svg"', false);

        // Editing the copy never touches the template.
        $card = $design->card();
        $card['elements'][1]['text'] = 'Karibu {{guest_name}}';
        $this->actingAs($owner)->putJson(route('invitations.update', [$wedding, $design]), $card)->assertOk()->assertJsonPath('card.elements.1.text', 'Karibu {{guest_name}}');
        $this->assertSame('{{bride_name}}', $template->fresh()->design['elements'][1]['text']);

        // Per-guest print carries the guest's own check-in link.
        $this->actingAs($owner)->get(route('invitations.print', [$wedding, $design, 'guest' => $guest->id, 'bleed' => 3, 'marks' => 1]))
            ->assertOk()->assertSee('Neema Mushi')->assertSee($guest->fresh()->checkin_token)->assertSee('size: 170mm 232mm', false);

        // The invitation link guests already receive now shows the designed card.
        $this->get(route('public.invitation', [$wedding->slug, $guest->invite_token]))
            ->assertOk()->assertSee('invitation-card.js')->assertSee($guest->checkin_token)->assertSee('valid for 2 people');
    }

    public function test_saved_designs_are_sanitised(): void
    {
        $prefix = Storage::disk('public')->url('weddings/1/invitations/');
        $clean = Design::sanitize([
            'background' => ['color' => 'red;background:url(x)', 'image' => 'https://evil.example/x.png'],
            'elements' => [
                ['type' => 'script', 'x' => 1],
                ['type' => 'text', 'text' => '<b>hi</b>', 'font' => 'Comic Sans', 'size' => 9999, 'color' => '#ABCDEF', 'x' => 'nope'],
                ['type' => 'image', 'src' => $prefix.'a.png'],
                ['type' => 'image', 'src' => $prefix.'../../2/invitations/b.png'],
            ],
        ], 148, 210, [$prefix]);

        $this->assertSame('#ffffff', $clean['background']['color']);
        $this->assertNull($clean['background']['image']);
        $this->assertCount(3, $clean['elements'], 'Unknown element types are dropped.');
        [$text, $ok, $escape] = $clean['elements'];
        $this->assertSame('<b>hi</b>', $text['text'], 'Kept as text; the renderer never inserts it as HTML.');
        $this->assertSame('Playfair Display', $text['font']);
        $this->assertSame(200.0, $text['size']);
        $this->assertSame('#abcdef', $text['color']);
        $this->assertSame($prefix.'a.png', $ok['src']);
        $art = Design::sanitize(['elements' => [
            ['type' => 'image', 'src' => '/invitation-assets/floral-corner-blush.svg', 'mask' => 'arch'],
            ['type' => 'image', 'src' => '/invitation-assets/../../.env', 'mask' => 'blob'],
        ]], 148, 210, []);
        $this->assertSame(['/invitation-assets/floral-corner-blush.svg', 'arch'], [$art['elements'][0]['src'], $art['elements'][0]['mask']]);
        $this->assertSame([null, 'rect'], [$art['elements'][1]['src'], $art['elements'][1]['mask']]);
        $this->assertNull($escape['src']);
    }

    public function test_image_upload_whatsapp_send_and_isolation(): void
    {
        Storage::fake('public');
        $wedding = $this->wedding();
        $guest = $wedding->guests()->create(['first_name' => 'Neema', 'phone' => '0712 345 678']);
        $owner = $wedding->user;

        $this->actingAs($owner)->post(route('invitations.upload', $wedding), ['image' => UploadedFile::fake()->image('photo.jpg')])
            ->assertOk()->assertJsonStructure(['url']);
        $this->actingAs($owner)->post(route('invitations.upload', $wedding), ['image' => UploadedFile::fake()->create('x.php', 1, 'application/x-php')])
            ->assertSessionHasErrors('image');

        $this->actingAs($owner)->post(route('invitations.whatsapp', [$wedding, $guest]))
            ->assertRedirectContains('https://wa.me/255712345678?text=');
        $this->assertNotNull($guest->fresh()->invite_sent_at);

        $this->actingAs($owner)->post(route('invitations.store', $wedding));
        $design = $wedding->invitationDesigns()->sole();
        $stranger = $this->wedding();
        $this->actingAs($stranger->user)->get(route('invitations.edit', [$wedding, $design]))->assertForbidden();
        $this->actingAs($stranger->user)->get(route('invitations.edit', [$stranger, $design]))->assertNotFound();
        $this->actingAs($stranger->user)->post(route('invitations.whatsapp', [$stranger, $guest]))->assertNotFound();
    }

    public function test_door_scanner_checks_in_once_and_rejects_other_weddings(): void
    {
        $wedding = $this->wedding();
        $guest = $wedding->guests()->create(['first_name' => 'Neema', 'party_count' => 3]);
        $other = $this->wedding();
        $outsider = $other->guests()->create(['first_name' => 'Zawadi']);
        $owner = $wedding->user;

        $this->actingAs($owner)->get(route('checkin.scanner', $wedding))->assertOk()->assertSee('html5-qrcode');

        $link = route('public.checkin.scan', [$wedding->slug, $guest->checkin_token]);
        $this->actingAs($owner)->postJson(route('checkin.scan', $wedding), ['code' => $link])
            ->assertOk()->assertJson(['status' => 'checked_in', 'name' => 'Neema', 'party' => 3]);
        $this->assertSame(3, $guest->fresh()->checked_in_count);

        $this->actingAs($owner)->postJson(route('checkin.scan', $wedding), ['code' => $guest->checkin_token])
            ->assertOk()->assertJson(['status' => 'already']);

        $this->actingAs($owner)->postJson(route('checkin.scan', $wedding), ['code' => $outsider->checkin_token])
            ->assertNotFound()->assertJson(['status' => 'unknown']);
        $this->assertNull($outsider->fresh()->checked_in_at);
    }
}
