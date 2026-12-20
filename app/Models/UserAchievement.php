<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

final class UserAchievement extends Pivot
{
    protected $table = 'user_achievements';
    public $timestamps = false;
    protected $casts = ['earned_at' => 'datetime'];
}
