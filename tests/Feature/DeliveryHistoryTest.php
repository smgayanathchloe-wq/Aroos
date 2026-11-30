<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeliveryHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function wedding(): Wedding
    {
        $user = User::create(['name' => 'Owner', 'email' => uniqid().'@example.com', 'password' => bcrypt('p')]);

        return Wedding::create(['user_id' => $user->id, 'partner_a' => 'Asha', 'partner_b' => 'Juma', 'currency' => 'TZS']);
    }

    public function test_sent_failed_and_skipped_are_shown_and_failed_can_be_retried(): void
    {
        Setting::setMany(['sms_driver' => 'sprint', 'sprint_base_url' => 'https://api.tanzaniasms.co.tz', 'sprint_api_id' => 'A', 'sprint_api_password' => 'P', 'sprint_sender_id' => 'SPRINT']);
        $wedding = $this->wedding();
        $ok = $wedding->guests()->create(['first_name' => 'Amina', 'phone' => '0712 000 001']);
        $bad = $wedding->guests()->create(['first_name' => 'Baraka', 'phone' => '0712 000 002']);
        $none = $wedding->guests()->create(['first_name' => 'Chausiku']);
        $reminder = $wedding->reminders()->create(['name' => 'Invite', 'audience' => 'selected', 'channel' => 'sms', 'body' => 'Habari {name}', 'status' => 'draft', 'stage' => 'custom',
            'audience_filter' => ['people' => ["guest:{$ok->id}", "guest:{$bad->id}", "guest:{$none->id}"]]]);

        $gatewayDown = true;
        Http::fake(function ($r) use (&$gatewayDown) {
            return Http::response(['status' => $gatewayDown && $r['phonenumber'] === '255712000002' ? 'F' : 'S', 'remarks' => 'Number blocked']);
        });
        $this->actingAs($wedding->user)->post(route('reminders.send', [$wedding, $reminder]))
            ->assertSessionHas('success', 'Message sent to 1 recipient(s). 1 failed. 1 skipped (no phone/email). See Delivery history.');

        $page = $this->actingAs($wedding->user)->get(route('reminders.deliveries', $wedding))->assertOk();
        $page->assertSee('Amina')->assertSee('Baraka')->assertSee('Chausiku')->assertSee('No phone number')->assertSee('Number blocked')->assertSee('Retry failed');

        $this->actingAs($wedding->user)->get(route('reminders.deliveries', [$wedding, 'status' => 'failed']))
            ->assertOk()->assertSee('0712 000 002')->assertDontSee('0712 000 001');

        $gatewayDown = false;
        $before = count(Http::recorded());
        $this->actingAs($wedding->user)->post(route('reminders.retry', [$wedding, $reminder]))->assertSessionHas('success', 'Retried: 1 sent.');
        $this->assertCount($before + 1, Http::recorded(), 'Only the failed one is sent again.');
        $this->assertSame(['retried' => 1, 'sent' => 2, 'skipped' => 1], $reminder->logs()->get()->countBy('status')->sortKeys()->all());
    }

    public function test_another_weddings_history_is_private(): void
    {
        $wedding = $this->wedding();
        $stranger = $this->wedding();
        $this->actingAs($stranger->user)->get(route('reminders.deliveries', $wedding))->assertForbidden();
    }
}
