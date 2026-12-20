<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Commander extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $fillable = ['id', 'name', 'cost', 'cooldown', 'max_uses'];

    public function players(): HasMany
    {
        return $this->hasMany(MatchPlayer::class);
    }
}
