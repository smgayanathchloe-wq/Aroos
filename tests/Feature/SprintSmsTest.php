<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SprintSmsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'admin@example.com'], ['name' => 'Admin', 'password' => bcrypt('p'), 'role' => User::ROLE_SUPER_ADMIN]);
    }

    private function save(array $extra = [])
    {
        return $this->actingAs($this->admin())->post(route('admin.settings.save'), $extra + [
            'sms_driver' => 'sprint', 'mail_driver' => 'log',
            'sprint_base_url' => 'https://api.tanzaniasms.co.tz', 'sprint_api_id' => 'API1', 'sprint_api_password' => 'pw-secret',
            'sprint_sender_id' => 'SPRINT', 'sprint_sms_type' => 'T', 'sprint_encoding' => 'T',
        ]);
    }

    public function test_sprint_can_be_selected_and_password_is_kept_when_left_blank(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $this->assertSame('sprint', Setting::get('sms_driver'));

        $this->save(['sprint_api_password' => ''])->assertSessionHasNoErrors();
        $this->assertSame('pw-secret', Setting::get('sprint_api_password'));
    }

    public function test_sends_in_international_format_and_falls_back_to_get(): void
    {
        $this->save();
        Http::fake(['api.tanzaniasms.co.tz/*' => Http::sequence()->push('', 405)->push(['status' => 'S'])]);

        ReminderService::sendSms('0766 221 616', 'Habari');

        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['phonenumber'] === '255766221616' && $r['sender_id'] === 'SPRINT' && $r['textmessage'] === 'Habari');
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), 'phonenumber=255766221616'));
    }

    public function test_a_rejected_message_fails_without_leaking_the_password(): void
    {
        $this->save();
        Http::fake(['api.tanzaniasms.co.tz/*' => Http::response(['status' => 'F', 'remarks' => 'Invalid sender'])]);

        try {
            ReminderService::sendSms('255766221616', 'Habari');
            $this->fail('Expected an exception');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Invalid sender', $e->getMessage());
            $this->assertStringNotContainsString('pw-secret', $e->getMessage());
        }
    }
}
