<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvitationDelivery extends Model
{
    /** Statuses that mean the card already went out (a resend must be asked for). */
    public const DONE = ['queued', 'sending', 'sent', 'delivered', 'read'];

    /** Meta status order; webhooks never move a delivery backwards. */
    private const RANK = ['queued' => 0, 'sending' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4];

    protected $guarded = [];

    public function wedding(): BelongsTo { return $this->belongsTo(Wedding::class); }
    public function guest(): BelongsTo { return $this->belongsTo(Guest::class); }
    public function design(): BelongsTo { return $this->belongsTo(InvitationDesign::class); }

    /** Apply a provider status callback (sent / delivered / read / failed). */
    public function applyStatus(string $status, ?string $error = null): void
    {
        if ($status === 'failed') {
            $this->update(['status' => 'failed', 'error' => $error ?: 'Delivery failed']);
        } elseif (isset(self::RANK[$status]) && (self::RANK[$this->status] ?? -1) < self::RANK[$status]) {
            $this->update(['status' => $status]);
        }
    }
}
