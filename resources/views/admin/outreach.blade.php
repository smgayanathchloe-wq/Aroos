@extends('layouts.app')

@section('title', 'AI Outreach (platform)')

@section('content')
<div class="mb-6">
    <p class="eyebrow">Platform configuration</p>
    <h1 class="font-serif text-3xl mt-1 text-inktext">AI Outreach</h1>
    <p class="text-sm text-muted mt-1">One number and one set of accounts serve every wedding. Each wedding adds only its own details, FAQs and message templates; replies are matched to the wedding that last contacted that phone.</p>
</div>

<div class="grid xl:grid-cols-2 gap-6">
    <form method="POST" action="{{ route('admin.outreach.update') }}" class="card p-5">
        @csrf @method('PUT')
        <p class="eyebrow mb-1">Configuration (all weddings)</p>
        <p class="text-xs text-muted mb-3">
            <code>ai</code>: provider (<code>anthropic</code>, <code>openai</code>, <code>azure_openai</code>, <code>self_hosted</code>), model, base_url.
            <code>messaging</code>: provider (<code>whatsapp_cloud</code>, <code>twilio_whatsapp</code>, <code>sms</code>) and <code>phone_number_id</code>.
            Invitation cards by WhatsApp: <code>invitation_template</code> (an approved Meta template with an <b>Image</b> header and body variables @{{1}} guest, @{{2}} couple, @{{3}} date, @{{4}} card link) and <code>invitation_template_language</code> (e.g. <code>en</code>, <code>sw</code>).
            <code>branding</code>: assistant name, <code>whatsapp_number</code>, <code>caller_id</code>.
            Also <code>voice</code>, <code>pledge_rules</code>, <code>compliance</code> and default <code>message_templates</code>.
            SMS uses the gateway under <a href="{{ route('admin.settings') }}" class="text-gold hover:underline">Gateways & Payments</a>.
        </p>
        <textarea name="config" rows="40" spellcheck="false" class="lux-input w-full font-mono text-xs" aria-label="Platform outreach configuration JSON">{{ old('config', $configJson) }}</textarea>
        <button class="btn-gold mt-3">Save configuration</button>
    </form>

    <div class="space-y-6">
        <form method="POST" action="{{ route('admin.outreach.secrets') }}" class="card p-5" autocomplete="off">
            @csrf @method('PUT')
            <p class="eyebrow mb-1">Credentials</p>
            <p class="text-xs text-muted mb-4">Stored encrypted and never shown again. Leave a field blank to keep its value. Empty values fall back to <code>.env</code>.</p>
            <div class="grid md:grid-cols-2 gap-3">
                @foreach($secretKeys as $key)
                    <label class="text-xs text-muted">
                        {{ str_replace('_', ' ', $key) }}
                        @if(in_array($key, $secretsSet, true))<span class="text-gold">· set</span>@elseif(in_array($key, $fromEnv, true))<span>· from .env</span>@endif
                        <input type="password" name="{{ $key }}" class="lux-input w-full mt-1" autocomplete="new-password">
                        @if(in_array($key, $secretsSet, true))<span class="flex items-center gap-1 mt-1"><input type="checkbox" name="clear_{{ $key }}" value="1"> clear</span>@endif
                    </label>
                @endforeach
            </div>
            <button class="btn-gold mt-4">Save credentials</button>
        </form>

        <div class="card p-5">
            <p class="eyebrow mb-2">Webhook URLs to register with providers</p>
            @foreach($webhooks as $label => $url)
                <p class="text-xs mb-1"><span class="text-muted">{{ $label }}:</span> <code>{{ $url }}</code></p>
            @endforeach
            <p class="text-xs text-muted mt-2">Meta: use the <em>whatsapp verify token</em> above and subscribe to <code>messages</code>. Voice call URLs are generated per call.</p>
        </div>
    </div>
</div>
@endsection
