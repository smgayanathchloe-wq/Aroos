<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\User;
use App\Models\Wedding;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageRecipientsTest extends TestCase
{
    use RefreshDatabase;

    private function wedding(): Wedding
    {
        $user = User::create(['name' => 'Owner', 'email' => uniqid().'@example.com', 'password' => bcrypt('p')]);

        return Wedding::create(['user_id' => $user->id, 'partner_a' => 'Asha', 'partner_b' => 'Juma', 'currency' => 'TZS']);
    }

    public function test_people_picked_by_name_across_groups_receive_it_once(): void
    {
        $wedding = $this->wedding();
        $amina = $wedding->guests()->create(['first_name' => 'Amina', 'phone' => '0712 000 001']);
        $wedding->guests()->create(['first_name' => 'Not', 'last_name' => 'Chosen', 'phone' => '0712 000 009']);
        $sameAsAmina = $wedding->pledges()->create(['pledger_name' => 'Amina', 'pledger_phone' => '0712000001', 'amount' => 0, 'status' => 'none']);
        $hamisi = $wedding->pledges()->create(['pledger_name' => 'Hamisi', 'pledger_phone' => '0754 000 002', 'amount' => 100000, 'status' => 'pledged']);
        $vendor = $wedding->vendors()->create(['name' => 'DJ Baraka', 'category' => 'Music', 'phone' => '0765 000 003']);

        $other = $this->wedding();
        $outsider = $other->guests()->create(['first_name' => 'Outsider', 'phone' => '0700 000 000']);

        $this->actingAs($wedding->user)->post(route('reminders.store', $wedding), [
            'name' => 'Chosen few', 'audience' => 'selected', 'channel' => 'sms', 'body' => 'Habari {name}',
            'people' => ["guest:{$amina->id}", "pledge:{$sameAsAmina->id}", "pledge:{$hamisi->id}", "vendor:{$vendor->id}", "guest:{$outsider->id}"],
        ])->assertSessionHasNoErrors();

        $names = collect(ReminderService::recipients(Reminder::sole()))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Amina', 'DJ Baraka', 'Hamisi'], $names, 'Other weddings are excluded and duplicates collapse.');

        $this->actingAs($wedding->user)->get(route('reminders.index', $wedding))->assertOk()->assertSee('Not Chosen')->assertSee('DJ Baraka');
    }

    public function test_choosing_people_requires_at_least_one_and_groups_can_target_unpledged(): void
    {
        $wedding = $this->wedding();
        $this->actingAs($wedding->user)->post(route('reminders.store', $wedding), [
            'name' => 'x', 'audience' => 'selected', 'channel' => 'sms', 'body' => 'Hi',
        ])->assertSessionHasErrors('people');

        $wedding->pledges()->create(['pledger_name' => 'Zero', 'pledger_phone' => '0712 000 004', 'amount' => 0, 'status' => 'none']);
        $wedding->pledges()->create(['pledger_name' => 'Paid', 'pledger_phone' => '0712 000 005', 'amount' => 10, 'status' => 'fulfilled']);
        $this->actingAs($wedding->user)->post(route('reminders.store', $wedding), [
            'name' => 'Ask to pledge', 'audience' => 'pledgers', 'channel' => 'sms', 'body' => 'Hi', 'target_pledge_statuses' => ['none'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Zero'], collect(ReminderService::recipients(Reminder::latest('id')->first()))->pluck('name')->all());
    }
}
