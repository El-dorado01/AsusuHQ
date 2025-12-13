<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocietyRequest extends Model
{
    protected $fillable = ['society_id', 'user_id', 'type', 'status', 'details'];
}