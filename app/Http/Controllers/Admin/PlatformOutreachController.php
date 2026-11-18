<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Outreach\OutreachConfig;
use Illuminate\Http\Request;

/**
 * Super admin: the AI model, the shared WhatsApp/SMS/voice number, credentials,
 * pledge and compliance rules used by every wedding.
 */
class PlatformOutreachController extends Controller
{
    public function show()
    {
        $set = array_keys(array_filter(OutreachConfig::platformSecrets()));

        return view('admin.outreach', [
            'configJson' => json_encode(OutreachConfig::platformPart(OutreachConfig::platformBase()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'secretKeys' => OutreachConfig::SECRET_KEYS,
            'secretsSet' => $set,
            'fromEnv' => array_values(array_filter(OutreachConfig::SECRET_KEYS, fn ($k) => ! in_array($k, $set, true) && config("outreach.secrets.$k"))),
            'webhooks' => [
                'WhatsApp Cloud (Meta)' => route('webhooks.whatsapp.cloud'),
                'Twilio WhatsApp / SMS' => route('webhooks.twilio.messaging'),
                'ClickPesa' => route('webhooks.clickpesa'),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $request->validate(['config' => ['required', 'string']]);
        $config = json_decode($request->input('config'), true);
        if (! is_array($config)) {
            return back()->withInput()->withErrors(['config' => 'The configuration is not valid JSON.']);
        }
        $config = OutreachConfig::platformPart($config);
        if ($errors = OutreachConfig::validate(OutreachConfig::merge(OutreachConfig::defaults(), $config))) {
            return back()->withInput()->withErrors(collect($errors)->map(fn ($m, $k) => $k.': '.implode(' ', $m))->values()->all());
        }

        OutreachConfig::savePlatform($config);

        return back()->with('success', 'Platform outreach settings saved. They apply to every wedding.');
    }

    public function updateSecrets(Request $request)
    {
        $keys = OutreachConfig::SECRET_KEYS;
        $data = $request->validate(collect($keys)->mapWithKeys(fn ($k) => [$k => ['nullable', 'string', 'max:2000']])->all());
        $secrets = OutreachConfig::platformSecrets();
        foreach ($keys as $key) {
            if ($request->boolean("clear_$key")) {
                unset($secrets[$key]);
            } elseif (($data[$key] ?? '') !== '') {
                $secrets[$key] = $data[$key]; // blank input keeps the stored value
            }
        }
        OutreachConfig::savePlatformSecrets($secrets);

        return back()->with('success', 'Credentials saved.');
    }
}
