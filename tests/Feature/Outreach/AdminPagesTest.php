<?php

namespace Tests\Feature\Outreach;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OutreachFixtures;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use OutreachFixtures, RefreshDatabase;

    public function test_pages_render_for_the_owner(): void
    {
        $wedding = $this->makeWedding();
        $pledge = $this->makePledge($wedding);
        $conversation = $pledge->conversations()->create(['wedding_id' => $wedding->id, 'channel' => 'whatsapp', 'status' => 'open', 'extracted' => ['intent' => 'promise_date']]);
        $conversation->addTurn('assistant', 'Habari Baraka');

        foreach (['outreach.index', 'outreach.settings', 'outreach.conversations', 'outreach.followups'] as $route) {
            $this->actingAs($wedding->user)->get(route($route, $wedding))->assertOk();
        }
        $this->actingAs($wedding->user)->get(route('outreach.conversation', [$wedding, $conversation]))->assertOk()->assertSee('promise_date');
    }

    public function test_other_users_cannot_see_a_weddings_outreach(): void
    {
        $wedding = $this->makeWedding();
        $stranger = User::create(['name' => 'X', 'email' => 'x@example.com', 'password' => bcrypt('p')]);

        $this->actingAs($stranger)->get(route('outreach.index', $wedding))->assertForbidden();
    }

    public function test_wedding_edits_only_its_own_keys_and_provider_settings_stay_with_the_platform(): void
    {
        $wedding = $this->makeWedding();
        $wedding->update(['outreach_config' => $wedding->outreach_config + ['ai' => ['provider' => 'openai', 'model' => 'x']]]);
        $this->assertSame('anthropic', $wedding->fresh()->outreach()->get('ai.provider'), 'Stale per-wedding provider settings are ignored.');

        $this->actingAs($wedding->user)->put(route('outreach.settings.update', $wedding), [
            'enabled' => '1', 'language' => 'sw', 'org_name' => 'Kamati ya Asha',
            'wedding' => ['dress_code' => 'Kitenge'],
            'faqs' => [['q' => 'Kuna maegesho?', 'a' => 'Ndiyo, bure.']],
            'templates' => ['sw' => ['reminder' => 'Habari {{guest_name}}, ukumbusho mpya.', 'thank_you' => '']],
            'ai' => ['provider' => 'openai'], 'messaging' => ['phone_number_id' => 'MINE'],
        ])->assertSessionHasNoErrors();

        $config = $wedding->fresh()->outreach();
        $this->assertSame('Habari {{guest_name}}, ukumbusho mpya.', $config->template('reminder', 'sw'));
        $this->assertSame(\App\Outreach\OutreachConfig::defaults()['message_templates']['sw']['thank_you'], $config->template('thank_you', 'sw'), 'Blank resets to the standard text.');
        $this->assertSame('Kitenge', $config->get('wedding.dress_code'));
        $this->assertSame('Kuna maegesho?', $config->get('wedding.extra_faqs.0.q'));
        $this->assertSame('anthropic', $config->get('ai.provider'));
        $this->assertSame('PNID1', $config->get('messaging.phone_number_id'));
        $this->assertSame(['enabled', 'wedding', 'branding', 'message_templates'], array_keys($wedding->fresh()->outreach_config));

        $this->actingAs($wedding->user)->get(route('outreach.settings', $wedding))->assertOk()->assertDontSee('wa-secret')->assertDontSee('sk-test');
    }

    public function test_saving_settings_keeps_wedding_facts_live(): void
    {
        $wedding = $this->makeWedding();

        $this->actingAs($wedding->user)->put(route('outreach.settings.update', $wedding), ['language' => 'sw', 'enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('couple_names', $wedding->fresh()->outreach_config['wedding'] ?? []);

        $wedding->update(['partner_b' => 'Hamisi']);
        $this->assertSame('Asha & Hamisi', $wedding->fresh()->outreach()->get('wedding.couple_names'));
    }

    public function test_only_the_super_admin_configures_the_platform_and_secrets_are_never_echoed(): void
    {
        $wedding = $this->makeWedding();
        $this->actingAs($wedding->user)->get(route('admin.outreach'))->assertForbidden();
        $this->actingAs($wedding->user)->put(route('admin.outreach.secrets'), ['openai_api_key' => 'sk-x'])->assertForbidden();

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => bcrypt('p'), 'role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($admin)->get(route('admin.outreach'))->assertOk()->assertDontSee('wa-secret');

        $this->actingAs($admin)->put(route('admin.outreach'), ['config' => json_encode(['ai' => ['provider' => 'nope']])])->assertSessionHasErrors();
        $this->actingAs($admin)->put(route('admin.outreach'), ['config' => json_encode(['ai' => ['provider' => 'self_hosted', 'model' => 'swahili-8b', 'base_url' => 'https://llm.example.test/v1'], 'enabled' => true])])
            ->assertSessionHasNoErrors();
        $this->assertSame('swahili-8b', $wedding->fresh()->outreach()->get('ai.model'), 'Platform settings reach every wedding.');

        $this->actingAs($admin)->put(route('admin.outreach.secrets'), ['self_hosted_api_key' => 'sk-super-secret'])->assertRedirect();
        $this->assertSame('sk-super-secret', $wedding->fresh()->outreach()->secret('self_hosted_api_key'));
        $this->assertSame('wa-secret', $wedding->fresh()->outreach()->secret('whatsapp_app_secret'), 'Blank fields keep stored values.');
        $this->assertStringNotContainsString('sk-super-secret', (string) \App\Models\Setting::where('key', 'outreach_secrets')->value('value'), 'Stored encrypted.');
        $this->actingAs($admin)->get(route('admin.outreach'))->assertDontSee('sk-super-secret');
    }
}
