<?php
namespace App\Services;

use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class MatchmakingService
{
    public static function discover()
    {
        return Room::where('phase','LOBBY')->where('state->private',false)
            ->orderByDesc('updated_at')->limit(200)->get()->filter(function ($room) {
                $s = $room->state;
                return count($s['players']) < $s['capacity'] && collect($s['players'])->every('connected');
            });
    }

    public static function quick(User $user, array $options): Room
    {
        $pool = implode('-', [$options['capacity'], $options['mode'], (int)$options['ranked']]);
        return Cache::lock('pairing:'.$pool, 10)->block(4, function () use ($user, $options) {
            return DB::transaction(function () use ($user, $options) {
                RoomService::lockUser($user->id);
                foreach (self::discover()->shuffle() as $candidate) {
                    $s = $candidate->state;
                    if (array_diff_assoc($options, $s)) continue;
                    $locked = Room::whereKey($candidate->id)->where('phase','LOBBY')->lockForUpdate()->first();
                    if (!$locked) continue;
                    RoomService::advance($locked);
                    if ($locked->phase==='LOBBY' && count($locked->state['players']) < $s['capacity']
                        && collect($locked->state['players'])->every('connected')) {
                        return RoomService::join($locked, $user);
                    }
                }
                return RoomService::create($options + ['name'=>'Task Force '.random_int(100,999), 'map'=>random_int(0,4),'private'=>false], $user);
            }, 4);
        });
    }
}
