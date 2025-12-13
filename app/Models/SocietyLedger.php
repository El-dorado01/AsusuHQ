<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocietyLedger extends Model
{
    protected $fillable = [
        'society_id', 
        'user_id', 
        'type', 
        'amount', 
        'description', 
        'waived',
        'waived_by',
        'waived_at',
    ];

    protected $casts = [
        'waived_at' => 'datetime',
    ];

    public function waivedBy()
    {
        return $this->belongsTo(User::class, 'waived_by');
    }
}
