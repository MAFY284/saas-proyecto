<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuadrangularSchedule extends Model
{
    protected $fillable = [
        'tournament_id',
        'semifinal_1_time',
        'semifinal_2_time',
        'final_time',
    ];
}