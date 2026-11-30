<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvitationImport extends Model
{
    protected $guarded = [];

    protected $casts = ['paragraphs' => 'array'];
}
