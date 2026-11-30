<?php

namespace App\Services;

use App\Models\CrewMember;
use App\Models\CrewTeam;
use App\Models\Guest;
use App\Models\Pledge;
use App\Models\Reminder;
use App\Models\Setting;
use App\Models\Vendor;
use App\Models\Wedding;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ReminderService
{
    /**
     * Send a reminder to all recipients matching its audience.
     * Returns [sentCount, failCount, skippedCount]; skipped = no phone/email for that channel.
     */
    public static function send(Reminder $reminder): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach (self::recipients($reminder) as $recipient) {
            foreach (self::channels($reminder) as $channel) {
                $counts[self::deliverTo($reminder, $recipient, $channel)]++;
            }
        }

        $reminder->update(['status' => 'sent', 'sent_at' => now()]);

        return array_values($counts);
    }

    /**
     * Send again to everyone whose last attempt failed. The old failed rows become
     * "retried" and each new attempt is logged as sent or failed.
     * Returns [sentCount, failCount].
     */
    public static function retryFailed(Reminder $reminder): array
    {
        $failed = $reminder->logs()->where('status', 'failed')->get();
        if ($failed->isEmpty()) {
            return [0, 0];
        }
        $targets = $failed->mapWithKeys(fn ($log) => [$log->channel.'|'.$log->recipient => true]);
        $reminder->logs()->whereIn('id', $failed->pluck('id'))->update(['status' => 'retried']);

        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach (self::recipients($reminder) as $recipient) {
            foreach (self::channels($reminder) as $channel) {
                $address = $channel === 'email' ? $recipient['email'] : $recipient['phone'];
                if ($address && $targets->pull($channel.'|'.$address)) {
                    $counts[self::deliverTo($reminder, $recipient, $channel)]++;
                }
            }
        }

        return [$counts['sent'], $counts['failed']];
    }

    /** Prefixes used to pick individual people: "guest:12", "pledge:5", "vendor:3", "crew:7". */
    public const PERSON_TYPES = ['guest', 'pledge', 'vendor', 'crew'];

    /**
     * Resolve the recipient list for a reminder based on its audience.
     * Each recipient: [name, email, phone, guest_id, pledge_id, placeholders].
     */
    public static function recipients(Reminder $reminder): array
    {
        $wedding = $reminder->wedding;
        $base = self::basePlaceholders($wedding);
        $filter = $reminder->audience_filter ?? [];
        $out = [];

        switch ($reminder->audience) {
            case 'selected':
                return self::selected($wedding, $filter['people'] ?? [], $base);

            case 'pledgers':
                $statuses = $reminder->target_pledge_statuses ?: ['pledged', 'partial'];
                foreach ($wedding->pledges()->whereIn('status', $statuses)->get() as $pledge) {
                    $out[] = self::pledgeRow($pledge, $base);
                }
                break;

            case 'vendors':
                $query = $wedding->vendors();
                if (! empty($filter['vendor_status'])) {
                    $query->where('status', $filter['vendor_status']);
                }
                foreach ($query->get() as $vendor) {
                    $out[] = self::vendorRow($vendor, $base);
                }
                break;

            case 'crew':
                foreach ($wedding->crewTeams()->with('members')->get() as $team) {
                    foreach ($team->members as $member) {
                        $out[] = self::crewRow($member, $team, $base);
                    }
                }
                break;

            case 'person':
                if ($reminder->person_name) {
                    $out[] = [
                        'name' => $reminder->person_name,
                        'email' => $reminder->person_email,
                        'phone' => $reminder->person_phone,
                        'guest_id' => null,
                        'pledge_id' => null,
                        'placeholders' => $base + ['{name}' => $reminder->person_name],
                    ];
                }
                break;

            default: // guests
                $query = $wedding->guests()->with('seatingTable');
                $statuses = $reminder->target_rsvp_statuses ?: null;
                if ($statuses) {
                    $query->whereIn('rsvp_status', $statuses);
                }
                if (($filter['attendance'] ?? null) === 'checked_in') {
                    $query->whereNotNull('checked_in_at');
                } elseif (($filter['attendance'] ?? null) === 'not_checked_in') {
                    $query->whereNull('checked_in_at');
                }
                foreach ($query->get() as $guest) {
                    $out[] = self::guestRow($guest, $wedding, $base);
                }
        }

        return $out;
    }

    /**
     * Everyone in the wedding who can be picked by name, for the "Choose people" list.
     * @return array<int, array{key: string, type: string, name: string, phone: ?string, email: ?string, detail: string}>
     */
    public static function directory(Wedding $wedding): array
    {
        $people = [];
        foreach ($wedding->guests()->orderBy('first_name')->get() as $g) {
            $people[] = ['key' => "guest:{$g->id}", 'type' => 'guest', 'name' => $g->fullName(), 'phone' => $g->phone, 'email' => $g->email,
                'detail' => trim(ucfirst((string) $g->rsvp_status).($g->group_label ? ' · '.$g->group_label : ''))];
        }
        foreach ($wedding->pledges()->where('status', '!=', 'cancelled')->orderBy('pledger_name')->get() as $p) {
            $people[] = ['key' => "pledge:{$p->id}", 'type' => 'pledge', 'name' => $p->pledger_name, 'phone' => $p->pledger_phone, 'email' => $p->pledger_email,
                'detail' => ucfirst((string) $p->status)];
        }
        foreach ($wedding->vendors()->orderBy('name')->get() as $v) {
            $people[] = ['key' => "vendor:{$v->id}", 'type' => 'vendor', 'name' => $v->name, 'phone' => $v->phone, 'email' => $v->email,
                'detail' => ucfirst((string) $v->status)];
        }
        foreach ($wedding->crewTeams()->with('members')->get() as $team) {
            foreach ($team->members as $m) {
                $people[] = ['key' => "crew:{$m->id}", 'type' => 'crew', 'name' => $m->name, 'phone' => $m->phone, 'email' => null, 'detail' => $team->name];
            }
        }

        return $people;
    }

    /** Recipients picked by name, limited to this wedding; one message per phone/email. */
    private static function selected(Wedding $wedding, array $keys, array $base): array
    {
        $ids = array_fill_keys(self::PERSON_TYPES, []);
        foreach ($keys as $key) {
            [$type, $id] = array_pad(explode(':', (string) $key, 2), 2, null);
            if (isset($ids[$type]) && ctype_digit((string) $id)) {
                $ids[$type][] = (int) $id;
            }
        }

        $rows = [];
        if ($ids['guest']) {
            foreach ($wedding->guests()->with('seatingTable')->whereIn('id', $ids['guest'])->get() as $guest) {
                $rows[] = self::guestRow($guest, $wedding, $base);
            }
        }
        if ($ids['pledge']) {
            foreach ($wedding->pledges()->whereIn('id', $ids['pledge'])->get() as $pledge) {
                $rows[] = self::pledgeRow($pledge, $base);
            }
        }
        if ($ids['vendor']) {
            foreach ($wedding->vendors()->whereIn('id', $ids['vendor'])->get() as $vendor) {
                $rows[] = self::vendorRow($vendor, $base);
            }
        }
        if ($ids['crew']) {
            foreach ($wedding->crewTeams()->with(['members' => fn ($q) => $q->whereIn('id', $ids['crew'])])->get() as $team) {
                foreach ($team->members as $member) {
                    $rows[] = self::crewRow($member, $team, $base);
                }
            }
        }

        // The same person picked as guest and pledger gets one message, not two.
        $seen = [];

        return array_values(array_filter($rows, function ($r) use (&$seen) {
            $id = preg_replace('/\D/', '', (string) $r['phone']) ?: strtolower((string) $r['email']) ?: 'name:'.$r['name'];
            if (isset($seen[$id])) {
                return false;
            }

            return $seen[$id] = true;
        }));
    }

    private static function basePlaceholders(Wedding $wedding): array
    {
        return [
            '{couple}' => $wedding->coupleNames(),
            '{date}' => optional($wedding->wedding_date)->format('F j, Y') ?? 'TBA',
            '{venue}' => $wedding->venue_name ?? 'TBA',
            '{currency}' => $wedding->currency,
        ];
    }

    private static function guestRow(Guest $guest, Wedding $wedding, array $base): array
    {
        return [
            'name' => $guest->fullName(),
            'email' => $guest->email,
            'phone' => $guest->phone,
            'guest_id' => $guest->id,
            'pledge_id' => null,
            'placeholders' => $base + [
                '{name}' => $guest->fullName(),
                '{rsvp_link}' => route('public.rsvp', [$wedding->slug, $guest->invite_token]),
                '{invitation_link}' => route('public.invitation', [$wedding->slug, $guest->invite_token]),
                '{table}' => $guest->seatingTable?->name ?? 'TBA',
            ],
        ];
    }

    private static function pledgeRow(Pledge $pledge, array $base): array
    {
        return [
            'name' => $pledge->pledger_name,
            'email' => $pledge->pledger_email,
            'phone' => $pledge->pledger_phone,
            'guest_id' => $pledge->guest_id,
            'pledge_id' => $pledge->id,
            'placeholders' => $base + [
                '{name}' => $pledge->pledger_name,
                '{amount}' => number_format((float) $pledge->amount, 2),
                '{balance}' => number_format($pledge->balance(), 2),
            ],
        ];
    }

    private static function vendorRow(Vendor $vendor, array $base): array
    {
        return ['name' => $vendor->name, 'email' => $vendor->email, 'phone' => $vendor->phone, 'guest_id' => null, 'pledge_id' => null,
            'placeholders' => $base + ['{name}' => $vendor->name]];
    }

    private static function crewRow(CrewMember $member, CrewTeam $team, array $base): array
    {
        return ['name' => $member->name, 'email' => null, 'phone' => $member->phone, 'guest_id' => null, 'pledge_id' => null,
            'placeholders' => $base + ['{name}' => $member->name, '{team}' => $team->name]];
    }

    private static function channels(Reminder $reminder): array
    {
        return $reminder->channel === 'both' ? ['email', 'sms'] : [$reminder->channel];
    }

    /** Deliver on one channel and log the outcome. Returns sent, failed or skipped. */
    private static function deliverTo(Reminder $reminder, array $recipient, string $channel): string
    {
        $address = $channel === 'email' ? $recipient['email'] : $recipient['phone'];
        $log = [
            'guest_id' => $recipient['guest_id'],
            'pledge_id' => $recipient['pledge_id'],
            'channel' => $channel,
            'recipient' => $address ?: '—',
            'recipient_name' => mb_substr((string) $recipient['name'], 0, 255),
        ];

        if (! $address) {
            $reminder->logs()->create($log + ['status' => 'skipped', 'error' => $channel === 'email' ? 'No email address' : 'No phone number']);

            return 'skipped';
        }

        $body = strtr($reminder->body, $recipient['placeholders']);
        $subject = strtr($reminder->subject ?? 'A message about the wedding', $recipient['placeholders']);

        try {
            if ($channel === 'email') {
                Mail::raw($body, fn ($message) => $message->to($address)->subject($subject));
            } else {
                self::sendSms($address, $body);
            }
            $reminder->logs()->create($log + ['status' => 'sent']);
            // A guest who received their card link counts as invited (Invitation Cards page).
            if ($recipient['guest_id'] && str_contains($reminder->body, '{invitation_link}')) {
                Guest::whereKey($recipient['guest_id'])->update(['invite_sent_at' => now()]);
            }

            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('Reminder delivery failed', ['error' => $e->getMessage()]);
            $reminder->logs()->create($log + ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return 'failed';
        }
    }

    /**
     * Send SMS through the gateway configured in admin settings.
     * Supported: beem (Tanzania), sprint (Tanzania), twilio, africastalking, none (log only).
     */
    public static function sendSms(string $phone, string $body): void
    {
        $driver = Setting::get('sms_driver', 'none');

        if ($driver === 'beem') {
            $key = Setting::get('beem_api_key');
            $secret = Setting::get('beem_secret_key');
            $sender = Setting::get('sms_sender_id', 'AROOS');

            if (! $key || ! $secret) {
                throw new \RuntimeException('Beem gateway not configured.');
            }

            $response = Http::withBasicAuth($key, $secret)
                ->post('https://apisms.beem.africa/v1/send', [
                    'source_addr' => $sender,
                    'schedule_time' => '',
                    'encoding' => 0,
                    'message' => $body,
                    'recipients' => [['recipient_id' => 1, 'dest_addr' => preg_replace('/[^0-9]/', '', $phone)]],
                ]);

            if ($response->failed()) {
                throw new \RuntimeException('Beem error: '.$response->body());
            }

            return;
        }

        if ($driver === 'sprint') {
            self::sendSprint($phone, $body);

            return;
        }

        if ($driver === 'twilio') {
            $sid = Setting::get('twilio_sid');
            $token = Setting::get('twilio_token');
            $from = Setting::get('twilio_from');

            if (! $sid || ! $token || ! $from) {
                throw new \RuntimeException('Twilio gateway not configured.');
            }

            $response = Http::asForm()
                ->withBasicAuth($sid, $token)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'From' => $from,
                    'To' => $phone,
                    'Body' => $body,
                ]);

            if ($response->failed()) {
                throw new \RuntimeException('Twilio error: '.$response->body());
            }

            return;
        }

        if ($driver === 'africastalking') {
            $username = Setting::get('at_username');
            $apiKey = Setting::get('at_api_key');
            $sender = Setting::get('sms_sender_id');

            if (! $username || ! $apiKey) {
                throw new \RuntimeException("Africa's Talking gateway not configured.");
            }

            $response = Http::asForm()
                ->withHeaders(['apiKey' => $apiKey, 'Accept' => 'application/json'])
                ->post('https://api.africastalking.com/version1/messaging', array_filter([
                    'username' => $username,
                    'to' => $phone,
                    'message' => $body,
                    'from' => $sender,
                ]));

            if ($response->failed()) {
                throw new \RuntimeException("Africa's Talking error: ".$response->body());
            }

            return;
        }

        // No gateway configured: log-only so flows stay testable.
        Log::info('SMS (log-only, configure a gateway in Admin → Gateways)', ['to' => $phone, 'body' => $body]);
    }

    /**
     * Sprint SMS (api.tanzaniasms.co.tz). POSTs JSON to /api/SendSMS, retrying as
     * GET when the endpoint refuses POST; success is {"status": "S"}.
     */
    private static function sendSprint(string $phone, string $body): void
    {
        $cfg = config('gateways.drivers.sprint');
        $baseUrl = rtrim((string) (Setting::get('sprint_base_url') ?: $cfg['base_url']), '/');
        $apiId = (string) (Setting::get('sprint_api_id') ?: $cfg['api_id']);
        $password = (string) (Setting::get('sprint_api_password') ?: $cfg['api_password']);
        $sender = (string) (Setting::get('sprint_sender_id') ?: Setting::get('sms_sender_id') ?: $cfg['sender_id']);

        if ($baseUrl === '' || $apiId === '' || $password === '' || $sender === '') {
            throw new \RuntimeException('Sprint SMS gateway not configured (base URL, API ID, password and sender ID are required).');
        }
        $to = \App\Outreach\Phone::normalize($phone);
        if (! $to) {
            throw new \RuntimeException('Invalid phone number.');
        }

        $payload = [
            'api_id' => $apiId,
            'api_password' => $password,
            'sms_type' => in_array($type = strtoupper((string) (Setting::get('sprint_sms_type') ?: $cfg['sms_type'])), ['P', 'T'], true) ? $type : 'T',
            'encoding' => in_array($enc = strtoupper((string) (Setting::get('sprint_encoding') ?: $cfg['encoding'])), ['T', 'U', 'FS', 'UFS'], true) ? $enc : 'T',
            'sender_id' => $sender,
            'phonenumber' => $to,
            'textmessage' => $body,
        ];
        $endpoint = $baseUrl.'/api/SendSMS';
        $timeout = (int) ($cfg['timeout_seconds'] ?? 30);

        $response = Http::timeout($timeout)->acceptJson()->asJson()->post($endpoint, $payload);
        if (in_array($response->status(), [405, 415], true)) {
            $response = Http::timeout($timeout)->acceptJson()->get($endpoint, $payload);
        }

        if (! $response->successful() || strtoupper((string) $response->json('status')) !== 'S') {
            // Never include the request (it carries the API password) in the error.
            throw new \RuntimeException('Sprint SMS error ('.$response->status().'): '.mb_substr($response->body(), 0, 300));
        }
    }
}
