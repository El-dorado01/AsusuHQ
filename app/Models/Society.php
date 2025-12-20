<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Society extends Model
{
    protected $fillable = [
        'name', 
        'description', 
        'founder_id', 
        'co_founder_id', 
        'is_public', 
        'verified', 
        'avatar',
    ];

    // In Society model
    protected $appends = ['avatar_url'];

    public function founder() 
    { 
        return $this->belongsTo(User::class, 'founder_id'); 
    }
    public function coFounder() 
    { 
        return $this->belongsTo(User::class, 'co_founder_id'); 
    }
    public function members() 
    { 
        return $this->belongsToMany(User::class, 'society_members')->withPivot('role', 'status'); 
    }
    public function settings() 
    { 
        return $this->hasOne(SocietySettings::class); 
    }
    public function requests() { 
        return $this->hasMany(SocietyRequest::class); 
    }
    public function ledgers() { 
        return $this->hasMany(SocietyLedger::class); 
    }

    // Accessor for full avatar URL
    public function getAvatarUrlAttribute(): ?string
    {
        if ($this->avatar) {
            return asset('storage/' . $this->avatar);
        }
        return asset('images/default-society-avatar.jpg'); // Optional: provide a default
    }

    public function documents()
    {
        return $this->hasMany(SocietyDocument::class);
    }

}
