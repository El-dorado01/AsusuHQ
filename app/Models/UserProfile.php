<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'bio',
        'avatar',
        'birth_date',
        'gender',
        'location',
        'website',
        'occupation',
        'twitter',
        'github',
        'linkedin',
    ];

    protected $casts = [
        'birth_date' => 'date',
    ];

    /**
     * Get the user that owns the profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Helper to get full avatar URL
     */
    public function getAvatarUrlAttribute(): string
{
    if ($this->avatar) {
        return asset('storage/' . $this->avatar);
    }

    // Default placeholder (you can use ui-avatars or a local image)
    return 'https://ui-avatars.com/api/?name=' . urlencode($this->user->name) . '&background=6366f1&color=fff&size=128';
}
}
