<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class MatchPlayer extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'name', 'commander_id'];

    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class, 'match_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function commander(): BelongsTo
    {
        return $this->belongsTo(Commander::class);
    }

    public function placements(): HasMany
    {
        return $this->hasMany(ShipPlacement::class);
    }
}
