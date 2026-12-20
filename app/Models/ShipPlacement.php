<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ShipPlacement extends Model
{
    public $timestamps = false;
    protected $fillable = ['ship_id', 'cell', 'vertical'];
    protected $casts = ['vertical' => 'boolean'];
    protected $hidden = ['cell', 'vertical'];

    public function player(): BelongsTo
    {
        return $this->belongsTo(MatchPlayer::class, 'match_player_id');
    }

    public function ship(): BelongsTo
    {
        return $this->belongsTo(Ship::class);
    }
}
