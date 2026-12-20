<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Ship extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $fillable = ['id', 'name_vi', 'name_en', 'length'];

    public function placements(): HasMany
    {
        return $this->hasMany(ShipPlacement::class);
    }
}
