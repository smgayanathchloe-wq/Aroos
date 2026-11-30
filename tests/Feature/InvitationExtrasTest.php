<?php

namespace Tests\Feature;

use App\Invitations\Design;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvitationExtrasTest extends TestCase
{
    use RefreshDatabase;

    private function wedding(): Wedding
    {
        $user = User::create(['name' => 'Owner', 'email' => uniqid().'@example.com', 'password' => bcrypt('p')]);

        return Wedding::create(['user_id' => $user->id, 'partner_a' => 'Asha', 'partner_b' => 'Juma', 'currency' => 'TZS']);
    }

    public function test_guest_import_previews_flags_duplicates_and_imports_only_new(): void
    {
        $wedding = $this->wedding();
        $wedding->guests()->create(['first_name' => 'Existing', 'last_name' => 'Guest', 'phone' => '0700 111 222']);
        $csv = "Guest Name,Invitation Type,Phone,Party,Side\n"
            ."John Mwakyusa,Family,0712345678,2,Bride\n"
            ."Peter Joseph,Friend,0712345679,,Groom\n"
            ."John Mwakyusa,Family,+255 712 345 678,1,\n"   // same person again
            ."Someone Else,Friend,0700111222,1,\n"          // phone already on the list
            .",Friend,0712000000,1,\n";                       // no name
        $file = UploadedFile::fake()->createWithContent('guests.csv', $csv);
        $owner = $wedding->user;

        $this->actingAs($owner)->post(route('guests.import.preview', $wedding), ['file' => $file])
            ->assertOk()->assertSee('2 new')->assertSee('Duplicate of row 2')->assertSee('Already on the guest list')->assertSee('No name');
        $this->actingAs($owner)->post(route('guests.import.store', $wedding))->assertRedirect(route('guests.index', $wedding))->assertSessionHas('success');

        $john = $wedding->guests()->where('first_name', 'John')->sole();
        $this->assertSame(['Mwakyusa', 2, 'Family', 'partner_a'], [$john->last_name, $john->party_count, $john->group_label, $john->side]);
        $this->assertNotNull($john->checkin_token, 'Imported guests get an entrance QR token.');
        $this->assertSame('partner_b', $wedding->guests()->where('first_name', 'Peter')->value('side'));
        $this->assertSame(3, $wedding->guests()->count());

        // The preview is single-use.
        $this->actingAs($owner)->post(route('guests.import.store', $wedding))->assertRedirect(route('guests.import.index', $wedding));
    }

    public function test_wording_extraction_from_docx_and_txt(): void
    {
        $wedding = $this->wedding();
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Wedding Invitation</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t xml:space="preserve">Mr &amp; Mrs Mushi </w:t></w:r><w:r><w:t>invite you</w:t></w:r></w:p>'
            .'<w:p/><w:p><w:r><w:t>Love is patient</w:t></w:r><w:r><w:br/></w:r><w:r><w:t>1 Corinthians 13:4</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        $this->actingAs($wedding->user)->post(route('invitations.extract', $wedding), ['file' => new UploadedFile($path, 'card.docx', null, null, true)])
            ->assertOk()->assertExactJson(['paragraphs' => [
                ['text' => 'Wedding Invitation', 'heading' => true],
                ['text' => 'Mr & Mrs Mushi invite you', 'heading' => false],
                ['text' => "Love is patient\n1 Corinthians 13:4", 'heading' => false],
            ]]);

        $txt = UploadedFile::fake()->createWithContent('w.txt', "Karibu\r\n\r\nTunawakaribisha\nkwenye harusi\n\n\n");
        $this->actingAs($wedding->user)->post(route('invitations.extract', $wedding), ['file' => $txt])
            ->assertOk()->assertJsonPath('paragraphs.1.text', "Tunawakaribisha\nkwenye harusi");

        $this->actingAs($wedding->user)->postJson(route('invitations.extract', $wedding), ['file' => UploadedFile::fake()->create('x.exe', 1)])->assertUnprocessable();
    }

    public function test_import_page_back_side_rotation_and_duplex_print(): void
    {
        $wedding = $this->wedding();
        $wedding->guests()->create(['first_name' => 'Neema']);
        $this->actingAs($wedding->user)->post(route('invitations.store', $wedding));
        $design = $wedding->invitationDesigns()->sole();

        $this->actingAs($wedding->user)->get(route('invitations.import', [$wedding, $design]))->assertOk()->assertSee('tesseract.js')->assertSee('invitation-import.js');

        $card = $design->card();
        $card['elements'][] = ['type' => 'text', 'text' => 'Hi', 'rotation' => 400];
        $card['back'] = ['background' => ['color' => '#000000'], 'elements' => [['type' => 'qr', 'x' => 10, 'y' => 10, 'w' => 30, 'h' => 30]]];
        $this->actingAs($wedding->user)->putJson(route('invitations.update', [$wedding, $design]), $card)
            ->assertOk()->assertJsonPath('card.elements.0.rotation', 180)->assertJsonPath('card.back.elements.0.type', 'qr');

        $this->actingAs($wedding->user)->get(route('invitations.print', [$wedding, $design]))
            ->assertOk()->assertSee('data-side="back"', false)->assertSee('two-sided');

        $this->assertNull(Design::sanitize([], 148, 210, [])['back']);
    }

    public function test_sms_with_invitation_link_marks_guest_invited(): void
    {
        Setting::setMany(['sms_driver' => 'sprint', 'sprint_base_url' => 'https://api.tanzaniasms.co.tz', 'sprint_api_id' => 'A', 'sprint_api_password' => 'P', 'sprint_sender_id' => 'SPRINT']);
        Http::fake(fn () => Http::response(['status' => 'S']));
        $wedding = $this->wedding();
        $guest = $wedding->guests()->create(['first_name' => 'Neema', 'phone' => '0712 000 001']);
        $reminder = $wedding->reminders()->create(['name' => 'Cards', 'audience' => 'selected', 'channel' => 'sms', 'stage' => 'custom', 'status' => 'draft',
            'body' => 'Habari {name}, kadi yako: {invitation_link}', 'audience_filter' => ['people' => ["guest:{$guest->id}"]]]);

        $this->actingAs($wedding->user)->post(route('reminders.send', [$wedding, $reminder]))->assertSessionHas('success');

        Http::assertSent(fn ($r) => str_contains((string) $r['textmessage'], route('public.invitation', [$wedding->slug, $guest->invite_token])));
        $this->assertNotNull($guest->fresh()->invite_sent_at);
    }
}
