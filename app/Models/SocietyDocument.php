<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocietyDocument extends Model
{
    protected $fillable = [
        'society_id',
        'uploaded_by',
        'type',
        'file_path',
        'description',
        'approved',
        'approved_at',
        'approved_by',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    public function society()
    {
        return $this->belongsTo(Society::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getFileUrlAttribute()
    {
        return asset('storage/' . $this->file_path);
    }
}
