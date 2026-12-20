<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MatchAction extends Model
{
    public $timestamps = false;
    protected $fillable = ['sequence', 'user_id', 'event'];
    protected $casts = ['event' => 'array'];
    protected $hidden = ['event'];

    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class, 'match_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
