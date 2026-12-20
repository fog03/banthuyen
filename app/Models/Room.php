<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Room extends Model
{
    protected $fillable = ['code', 'state', 'phase', 'version'];
    protected $casts = ['state' => 'array', 'version' => 'integer'];
    protected $hidden = ['state'];

    public function battle(): HasOne
    {
        return $this->hasOne(Battle::class);
    }
}
