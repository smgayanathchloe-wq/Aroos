<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvitationTemplate extends Model
{
    public const CATEGORIES = [
        'luxury' => 'Luxury', 'minimal' => 'Minimalist', 'modern' => 'Modern', 'floral' => 'Floral',
        'african' => 'Traditional African', 'islamic' => 'Islamic', 'christian' => 'Christian',
        'photo' => 'With photo', 'greenery' => 'Greenery', 'boho' => 'Boho & rustic', 'vintage' => 'Vintage',
        'seasonal' => 'Beach & seasonal', 'indian' => 'Indian & Mehndi',
    ];

    protected $guarded = [];

    protected $casts = ['design' => 'array', 'is_active' => 'boolean', 'width_mm' => 'float', 'height_mm' => 'float'];
}
