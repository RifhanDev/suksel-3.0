<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PasswordReminder extends Model
{
   /** Table only has email, token, created_at — no updated_at. */
   public $timestamps = false;

   protected $fillable = ['email', 'token', 'created_at'];

   protected $dates = ['created_at'];
}
