<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingTimeBlock extends Model
{
    protected $fillable = ['starts_at', 'ends_at'];
}
