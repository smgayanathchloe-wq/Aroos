<?php

namespace App\Outreach;

use App\Models\Pledge;
use App\Models\Wedding;

/**
 * Finds the tenant an inbound message belongs to. Every wedding shares the
 * platform number, so the sender decides: the wedding whose outreach contacted
 * that phone most recently. A phone never contacted falls back to the newest
 * pledge carrying it.
 */
class WeddingLocator
{
    public function bySender(?string $from): ?Wedding
    {
        if (! $from) {
            return null;
        }
        $cc = (string) OutreachConfig::platformBase()['compliance']['country_code'];
        $matches = fn ($query) => $query->whereNotNull('pledger_phone')->where('status', '!=', 'cancelled')->cursor()
            ->first(fn (Pledge $p) => Phone::normalize($p->pledger_phone, $cc) === $from);

        $pledge = $matches(Pledge::whereNotNull('last_contacted_at')->orderByDesc('last_contacted_at')->orderByDesc('id'))
            ?? $matches(Pledge::whereNull('last_contacted_at')->orderByDesc('id'));

        return $pledge?->wedding;
    }
}
