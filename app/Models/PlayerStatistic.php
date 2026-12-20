<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PlayerStatistic extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'user_id';
    protected $table = 'player_statistics';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
