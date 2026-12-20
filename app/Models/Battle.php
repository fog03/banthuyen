<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Battle extends Model
{
    protected $table = 'matches';
    public $timestamps = false;
    protected $fillable = ['room_id', 'code', 'mode', 'capacity', 'map_id', 'ranked', 'phase', 'started_at'];
    protected $casts = ['ranked' => 'boolean'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function map(): BelongsTo
    {
        return $this->belongsTo(Map::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(MatchPlayer::class, 'match_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(MatchAction::class, 'match_id')->orderBy('sequence');
    }
}
