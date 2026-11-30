<?php

namespace App\Http\Controllers;

use App\Models\Reminder;
use App\Models\ReminderLog;
use App\Models\Wedding;
use App\Services\ReminderService;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    public function index(Wedding $wedding)
    {
        $reminders = $wedding->reminders()->withCount([
            'logs as sent_count' => fn ($q) => $q->where('status', 'sent'),
            'logs as failed_count' => fn ($q) => $q->where('status', 'failed'),
            'logs as skipped_count' => fn ($q) => $q->where('status', 'skipped'),
        ])->latest()->get();
        $wedding->load(['vendors', 'crewTeams.members']);
        $people = ReminderService::directory($wedding);

        return view('reminders.index', compact('wedding', 'reminders', 'people'));
    }

    public function store(Request $request, Wedding $wedding)
    {
        $wedding->reminders()->create($this->validated($request));

        return back()->with('success', 'Message created. Review it below, then press Send.');
    }

    public function update(Request $request, Wedding $wedding, Reminder $reminder)
    {
        abort_unless($reminder->wedding_id === $wedding->id, 404);
        $reminder->update($this->validated($request));

        return back()->with('success', 'Message updated.');
    }

    public function destroy(Wedding $wedding, Reminder $reminder)
    {
        abort_unless($reminder->wedding_id === $wedding->id, 404);
        $reminder->delete();

        return back()->with('success', 'Message deleted.');
    }

    public function preview(Wedding $wedding, Reminder $reminder)
    {
        abort_unless($reminder->wedding_id === $wedding->id, 404);
        $recipients = ReminderService::recipients($reminder);

        return view('reminders.preview', compact('wedding', 'reminder', 'recipients'));
    }

    public function send(Wedding $wedding, Reminder $reminder)
    {
        abort_unless($reminder->wedding_id === $wedding->id, 404);

        [$sent, $failed, $skipped] = ReminderService::send($reminder);

        $msg = "Message sent to {$sent} recipient(s).";
        if ($failed > 0) {
            $msg .= " {$failed} failed.";
        }
        if ($skipped > 0) {
            $msg .= " {$skipped} skipped (no phone/email).";
        }
        if ($failed || $skipped) {
            $msg .= ' See Delivery history.';
        }

        return back()->with('success', $msg);
    }

    public function retry(Wedding $wedding, Reminder $reminder)
    {
        abort_unless($reminder->wedding_id === $wedding->id, 404);
        [$sent, $failed] = ReminderService::retryFailed($reminder);

        return back()->with('success', "Retried: {$sent} sent".($failed ? ", {$failed} still failing." : '.'));
    }

    /** Every SMS/email this wedding sent, with filters for status, channel, message and name/number. */
    public function deliveries(Request $request, Wedding $wedding)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:sent,failed,skipped,retried'],
            'channel' => ['nullable', 'in:sms,email'],
            'reminder' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $scope = fn () => ReminderLog::whereIn('reminder_id', $wedding->reminders()->select('id'))
            ->when($filters['channel'] ?? null, fn ($q, $c) => $q->where('channel', $c))
            ->when($filters['reminder'] ?? null, fn ($q, $id) => $q->where('reminder_id', $id));

        $counts = $scope()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $logs = $scope()->with(['reminder:id,name', 'guest:id,first_name,last_name', 'pledge:id,pledger_name'])
            ->when($filters['status'] ?? null, fn ($q, $st) => $q->where('status', $st))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('recipient_name', 'like', "%{$term}%")->orWhere('recipient', 'like', "%{$term}%")))
            ->latest('id')->paginate(50)->withQueryString();

        $withFailures = $wedding->reminders()->withCount(['logs as failed_count' => fn ($q) => $q->where('status', 'failed')])
            ->get(['id', 'name'])->where('failed_count', '>', 0)->values();

        return view('reminders.deliveries', [
            'wedding' => $wedding, 'logs' => $logs, 'counts' => $counts, 'filters' => $filters,
            'withFailures' => $withFailures, 'reminders' => $wedding->reminders()->latest()->get(['id', 'name']),
        ]);
    }

    public function logs(Wedding $wedding, Reminder $reminder)
    {
        abort_unless($reminder->wedding_id === $wedding->id, 404);
        $logs = $reminder->logs()->with(['guest', 'pledge'])->latest()->get();

        return view('reminders.logs', compact('wedding', 'reminder', 'logs'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'audience' => ['required', 'in:guests,pledgers,vendors,crew,person,selected'],
            'people' => ['exclude_unless:audience,selected', 'required', 'array', 'min:1', 'max:5000'],
            'people.*' => ['string', 'regex:/^('.implode('|', ReminderService::PERSON_TYPES).'):\d+$/'],
            'stage' => ['nullable', 'string', 'max:50'],
            'channel' => ['required', 'in:email,sms,both'],
            'target_rsvp_statuses' => ['nullable', 'array'],
            'target_rsvp_statuses.*' => ['in:pending,attending,declined,maybe'],
            'target_pledge_statuses' => ['nullable', 'array'],
            'target_pledge_statuses.*' => ['in:none,pledged,partial,fulfilled'],
            'attendance' => ['nullable', 'in:any,checked_in,not_checked_in'],
            'vendor_status' => ['nullable', 'string', 'max:50'],
            'person_name' => ['nullable', 'string', 'max:255'],
            'person_email' => ['nullable', 'email', 'max:255'],
            'person_phone' => ['nullable', 'string', 'max:30'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $filter = [];
        if (($data['attendance'] ?? 'any') !== 'any') {
            $filter['attendance'] = $data['attendance'];
        }
        if (! empty($data['vendor_status'])) {
            $filter['vendor_status'] = $data['vendor_status'];
        }

        if ($data['audience'] === 'selected') {
            $filter = ['people' => array_values(array_unique($data['people']))];
        }

        unset($data['attendance'], $data['vendor_status'], $data['people']);
        $data['audience_filter'] = $filter ?: null;
        $data['stage'] = $data['stage'] ?? 'custom';
        $data['status'] = 'draft';

        return $data;
    }
}
