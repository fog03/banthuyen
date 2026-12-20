<?php

namespace App\Services;

use App\Game\GameEngine;
use App\Models\Room;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

final class RoomService
{
    public static function member(User $user): array
    {
        return ['id'=>$user->id, 'name'=>$user->profile->name, 'avatar'=>$user->profile->avatar];
    }

    public static function snapshot(Room $room, int $id): array
    {
        return ['room'=>GameEngine::view($room->state, $id), 'version'=>$room->version, 'now'=>time()];
    }

    public static function active(int $id): ?Room
    {
        return Room::find(DB::table('room_members')->where('user_id', $id)->value('room_id'));
    }

    public static function lockUser(int $id): void
    {
        User::lockForUpdate()->findOrFail($id);
        if (DB::table('room_members')->where('user_id', $id)->lockForUpdate()->exists()) {
            throw new DomainException('already_joined');
        }
    }

    public static function create(array $options, User $user, ?array $invited = null): Room
    {
        do {
            $code = '';
            for ($i=0; $i<6; $i++) $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0,31)];
        } while (Room::where('code', $code)->exists());

        $options['code'] = $code;
        $state = GameEngine::create($options, self::member($user), time());
        if ($invited) $state['invited'] = $invited;
        $room = Room::create(['code'=>$code,'state'=>$state,'phase'=>'LOBBY','version'=>1]);
        DB::table('room_members')->insert(['room_id'=>$room->id, 'user_id'=>$user->id]);
        return $room;
    }

    /** Called while holding the room row lock. */
    public static function join(Room $room, User $user): Room
    {
        self::advance($room);
        $state = $room->state;
        if (isset($state['invited']) && !in_array($user->id, $state['invited'], true)) {
            throw new DomainException('room_closed');
        }
        GameEngine::join($state, self::member($user), time());
        DB::table('room_members')->insert(['room_id'=>$room->id, 'user_id'=>$user->id]);
        self::save($room, $state);
        return $room;
    }

    public static function advance(Room $room): void
    {
        if (!in_array($room->phase, ['LOBBY','IN_PROGRESS'])) return;
        $state = $room->state;
        GameEngine::tick($state, time());
        if ($state !== $room->state) self::save($room, $state);
    }

    public static function action(string $code, int $id, array $action, ?string $nonce): array
    {
        $response = DB::transaction(function () use ($code, $id, $action, $nonce) {
            $room = Room::where('code', $code)->lockForUpdate()->firstOrFail();
            self::advance($room);
            $s = $room->state;
            $key = $id.'-'.$nonce;
            if ($nonce !== null && in_array($key, $s['receipts'] ?? [], true)) {
                return $action['type']==='leave' ? ['room'=>null] : self::snapshot($room, $id);
            }
            $i = array_search($id, array_column($s['players'], 'id'), true);
            if ($i===false) return new DomainException('not_member');
            $quiet = $action['type']==='ping' && $s['players'][$i]['connected'];
            try {
                GameEngine::act($s, $id, $action, time());
            } catch (DomainException $e) {
                return $e; // commit any elapsed turn even if this request was too late
            }
            if ($nonce !== null) {
                $s['receipts'] = array_slice([...($s['receipts'] ?? []), $key], -96);
            }
            if ($s !== $room->state) self::save($room, $s, $quiet);
            if ($action['type']==='leave') {
                DB::table('room_members')->where(['room_id'=>$room->id,'user_id'=>$id])->delete();
                return ['room'=>null];
            }
            return self::snapshot($room, $id);
        }, 4);
        if ($response instanceof DomainException) throw $response;
        return $response;
    }

    private static function save(Room $room, array $s, bool $quiet = false): void
    {
        $before = $room->state;
        $room->phase = $s['phase'];
        $room->state = $s;
        if (!$quiet) $room->version++;
        $room->save();
        if ($quiet) return;
        $active = in_array($s['phase'], ['LOBBY', 'IN_PROGRESS']);
        $live = array_filter($s['players'], fn($p) => empty($p['left']) && ($p['alive'] || $s['phase']==='LOBBY'));
        DB::table('room_members')->where('room_id', $room->id)
            ->whereNotIn('user_id', $active ? array_column($live,'id') : [])->delete();

        if ($s['startedAt'] && ($before['phase'] !== $s['phase'] || $before['log'] !== $s['log'])) {
            Records::sync($room);
        }
        MultiplayerSync::changed($room);
    }
}
