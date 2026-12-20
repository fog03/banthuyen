<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MatchPlayer;
use App\Models\Ranking;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AccountController
{
    private const PROFILE = [
        'name' => ['sometimes', 'required', 'string', 'max:20', "regex:/^[\\pL\\pM\\pN][\\pL\\pM\\pN ._'-]*$/uD"],
        'avatar' => ['sometimes', 'required', 'integer', 'between:0,5'],
    ];

    private const SETTINGS = [
        'lang' => 'in:vi,en',
        'graphics' => 'boolean',
        'animation' => 'boolean',
        'shake' => 'boolean',
        'mute' => 'boolean',
        'music' => 'integer|between:0,100',
        'ambience' => 'integer|between:0,100',
        'effects' => 'integer|between:0,100',
    ];

    public static function user(Request $r, bool $lock = false): User
    {
        $token = $r->bearerToken();
        abort_unless(is_string($token) && strlen($token) === 64, 401, 'Unauthenticated.');
        $query = User::where('token_hash', hash('sha256', $token))
            ->where('token_expires_at', '>', now());
        if ($lock) {
            $query->lockForUpdate();
        }
        $user = $query->first();
        abort_unless($user, 401, 'Unauthenticated.');

        return $user;
    }

    public function guest(Request $r): array
    {
        $data = $r->validate(self::PROFILE);

        return DB::transaction(fn () => $this->createIdentity($data));
    }

    public function register(Request $r): array
    {
        $data = $r->validate(self::PROFILE + [
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:8', $this->passwordLimit(...)],
        ]);
        $data['email'] = mb_strtolower($data['email']);
        $data['password'] = Hash::make($data['password']);

        try {
            return DB::transaction(function () use ($data, $r) {
                // Upgrading an existing guest retains match history and ranking.
                $guest = $r->bearerToken() ? self::user($r, true) : null;
                abort_if($guest && !$guest->guest, 409, 'Already registered.');

                return $this->createIdentity($data, $guest);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => ['Email đã được đăng ký.']]);
        }
    }

    private function passwordLimit(string $field, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
            $fail('Mật khẩu không hợp lệ hoặc dài quá 72 byte.');
        }
    }

    private function createIdentity(array $data, ?User $guest = null): array
    {
        $user = $guest ?? new User;
        $user->guest = !isset($data['email']);
        $user->email = $data['email'] ?? null;
        $user->password = $data['password'] ?? null;
        $user->save();

        if (!$guest) {
            $user->statistics()->create();
            $user->ranking()->create();
            $user->settings()->create(['preferences' => []]);
            $user->profile()->create([
                'name' => $data['name'] ?? 'Đô đốc '.random_int(10000, 99999),
                'avatar' => $data['avatar'] ?? random_int(0, 5),
            ]);
        } else {
            $user->profile->update(array_intersect_key($data, self::PROFILE));
        }

        return $this->issueToken($user);
    }

    public function login(Request $r): array
    {
        $data = $r->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', $this->passwordLimit(...)],
        ]);
        $user = User::where('email', mb_strtolower($data['email']))->where('guest', false)->first();
        if (!$user) {
            // Keep the expensive hash operation on the unknown-address path too.
            Hash::make($data['password']);
        }
        if (!$user || !Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Email hoặc mật khẩu không đúng.']]);
        }
        if (Hash::needsRehash($user->password)) {
            $user->password = Hash::make($data['password']);
        }

        return $this->issueToken($user);
    }

    private function issueToken(User $user): array
    {
        $token = bin2hex(random_bytes(32));
        $user->token_hash = hash('sha256', $token);
        $user->token_expires_at = now()->addDays(30);
        $user->save();

        return ['token' => $token, 'user' => $this->details($user)];
    }

    public function logout(Request $r): array
    {
        $user = self::user($r);
        User::whereKey($user->id)->where('token_hash', $user->token_hash)
            ->update(['token_hash' => null, 'token_expires_at' => null]);

        return ['ok' => true];
    }

    public function me(Request $r): array
    {
        return ['user' => $this->details(self::user($r))];
    }

    public function profile(Request $r): array
    {
        $user = self::user($r);
        $data = $r->validate(self::PROFILE);
        $user->profile->update($data);

        return ['user' => $this->details($user)];
    }

    public function settings(Request $r): array
    {
        $user = self::user($r);
        $rules = ['settings' => ['required', 'array:'.implode(',', array_keys(self::SETTINGS))]];
        foreach (self::SETTINGS as $key => $rule) {
            $rules['settings.'.$key] = $rule;
        }
        $preferences = $r->validate($rules)['settings'];
        foreach ($preferences as $key => $value) {
            $preferences[$key] = match ($key) {
                'lang' => $value,
                'music', 'ambience', 'effects' => (int) $value,
                default => (bool) $value,
            };
        }
        $user->settings->update(['preferences' => array_replace($user->settings->preferences, $preferences)]);

        return ['user' => $this->details($user)];
    }

    private function details(User $user): array
    {
        $stats = $user->statistics;

        return [
            'id' => $user->id,
            'name' => $user->profile->name,
            'avatar' => $user->profile->avatar,
            'guest' => $user->guest,
            'level' => 1 + intdiv($stats->xp, 500),
            'xp' => $stats->xp,
            'wins' => $stats->wins,
            'losses' => $stats->losses,
            'streak' => $stats->streak,
            'elo' => $user->ranking->elo,
            'achievements' => $user->achievements->pluck('id')->all(),
            'settings' => (object) $user->settings->preferences,
        ];
    }

    public function rankings(): array
    {
        $leaders = Ranking::query()
            ->join('player_profiles', 'rankings.user_id', '=', 'player_profiles.user_id')
            ->where(fn ($q) => $q->where('wins', '>', 0)->orWhere('losses', '>', 0))
            ->orderByDesc('elo')->orderByDesc('wins')->orderBy('rankings.user_id')
            ->limit(100)->get(['rankings.user_id as id', 'name', 'avatar', 'elo', 'wins', 'losses']);

        return ['rankings' => $leaders->toArray()];
    }

    public function history(Request $r): array
    {
        $user = self::user($r);
        $rows = $user->participations()
            ->whereHas('battle', fn ($query) => $query->where('phase', 'FINISHED'))
            ->with('battle.players:match_id,user_id,name')->orderByDesc('match_id')
            ->forPage(max(1, min(100000, $r->integer('page', 1))), 50)->get();

        return ['history' => $rows->map(function (MatchPlayer $p) {
            $match = $p->battle;

            return [
                'code' => $match->code,
                'mode' => $match->mode,
                'map' => $match->map_id,
                'ranked' => $match->ranked,
                'capacity' => $match->capacity,
                'rank' => $p->rank,
                'commander' => $p->commander_id,
                'hits' => $p->hits,
                'attempts' => $p->attempts,
                'eloDelta' => $p->elo_delta,
                'xp' => $p->xp,
                'startedAt' => $match->started_at,
                'endedAt' => $match->ended_at,
                'opponents' => $match->players->where('user_id', '!=', $p->user_id)
                    ->pluck('name')->values()->all(),
            ];
        })->all()];
    }
}
