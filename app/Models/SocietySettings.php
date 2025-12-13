<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocietySettings extends Model
{
    protected $fillable = [
        'society_id', 
        'contribution_amount', 
        'frequency', 
        'payout_cycle', 
        'late_fee', 
        'rotation_queue'
    ];
    
    protected $casts = ['rotation_queue' => 'array'];
}
