<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocietyMember extends Model
{
    protected $fillable = ['society_id', 'user_id', 'role', 'status'];
}
