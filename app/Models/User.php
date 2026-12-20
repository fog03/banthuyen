<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $hidden = ['email', 'password', 'token_hash', 'token_expires_at'];
    protected $casts = ['guest' => 'boolean', 'token_expires_at' => 'datetime'];

    public function profile(): HasOne
    {
        return $this->hasOne(PlayerProfile::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    public function statistics(): HasOne
    {
        return $this->hasOne(PlayerStatistic::class);
    }

    public function ranking(): HasOne
    {
        return $this->hasOne(Ranking::class);
    }

    public function achievements(): BelongsToMany
    {
        return $this->belongsToMany(Achievement::class, 'user_achievements')
            ->using(UserAchievement::class)->withPivot('earned_at');
    }

    public function participations(): HasMany
    {
        return $this->hasMany(MatchPlayer::class);
    }
}
