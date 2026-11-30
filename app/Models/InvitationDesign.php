<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvitationDesign extends Model
{
    protected $guarded = [];

    protected $casts = ['design' => 'array', 'is_primary' => 'boolean', 'width_mm' => 'float', 'height_mm' => 'float'];

    public function wedding(): BelongsTo { return $this->belongsTo(Wedding::class); }
    public function template(): BelongsTo { return $this->belongsTo(InvitationTemplate::class); }

    /** What the card renderer needs: size + elements. */
    public function card(): array
    {
        return ['width' => $this->width_mm, 'height' => $this->height_mm] + $this->design;
    }
}
