<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Map extends Model
{
    public $timestamps = false;
    public $incrementing = false;
    protected $fillable = ['id', 'name', 'blocked'];
    protected $casts = ['blocked' => 'array'];

    public function battles(): HasMany
    {
        return $this->hasMany(Battle::class);
    }
}
