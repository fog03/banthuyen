<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Battle;
use App\Models\PlayerStatistic;
use App\Models\Ranking;
use App\Models\Room;
use Illuminate\Support\Facades\DB;

/**
 * Called under the room's write lock, inside the same transaction as the
 * engine update. One room hosts one match. A rematch has its own room.
 */
final class Records
{
    public static function sync(Room $room): void
    {
        $s = $room->state;
        if (!isset($s['startedAt']) || $s['phase'] === 'LOBBY') {
            return;
        }

        $battle = Battle::where('room_id', $room->id)->lockForUpdate()->first();
        if (!$battle) {
            $battle = self::start($room, $s);
        }
        if ($battle->ended_at !== null) {
            return;
        }

        // Multiple forfeits can share a turn. Sequence numbers are unique.
        foreach (array_slice($s['log'], (int) $battle->logged) as $event) {
            $battle->actions()->create([
                'sequence' => ++$battle->logged,
                'user_id' => $event['id'],
                'event' => $event,
            ]);
        }
        if ($s['phase'] === 'FINISHED') {
            self::finish($battle, array_column($s['players'], null, 'id'));
        }
        // An abandoned battle keeps its journal but awards no XP or rating.
        $battle->phase = $s['phase'];
        $battle->ended_at = $s['endedAt'] ?? null;
        $battle->save();
    }

    private static function start(Room $room, array $s): Battle
    {
        $battle = Battle::create([
            'room_id' => $room->id,
            'code' => $room->code,
            'mode' => $s['mode'],
            'capacity' => $s['capacity'],
            'map_id' => $s['map'],
            'ranked' => $s['ranked'],
            'phase' => 'IN_PROGRESS',
            'started_at' => $s['startedAt'],
        ]);
        $battle->logged = 0;
        foreach ($s['players'] as $p) {
            $participant = $battle->players()->create([
                'user_id' => $p['id'], 'name' => $p['name'], 'commander_id' => $p['commander'],
            ]);
            foreach ($p['fleet'] as $ship => $placement) {
                $participant->placements()->create([
                    'ship_id' => $ship,
                    'cell' => $placement['cell'],
                    'vertical' => $placement['vertical'],
                ]);
            }
        }

        return $battle;
    }

    private static function finish(Battle $battle, array $players): void
    {
        $ids = array_keys($players);
        $stats = PlayerStatistic::whereIn('user_id', $ids)->orderBy('user_id')
            ->lockForUpdate()->get()->keyBy('user_id');
        if ($battle->ranked) {
            $rankings = Ranking::whereIn('user_id', $ids)->orderBy('user_id')
                ->lockForUpdate()->get()->keyBy('user_id');
            $ratings = $rankings->pluck('elo', 'user_id')->all();
        }

        foreach ($battle->players as $participant) {
            $id = $participant->user_id;
            $player = $players[$id];
            $won = $player['rank'] === 1;
            $result = $won ? 'wins' : 'losses';
            $participant->rank = $player['rank'];
            $participant->hits = $player['hits'];
            $participant->attempts = $player['attempts'];
            $participant->xp = $won ? 100 : 40;

            if ($battle->ranked) {
                $ranking = $rankings[$id];
                $participant->elo_delta = self::eloDelta($id, $ratings, $players);
                $ranking->elo += $participant->elo_delta;
                $ranking->$result += 1;
                $ranking->save();
            }
            $participant->save();
            $record = $stats[$id];
            $record->$result += 1;
            $record->streak = $won ? $record->streak + 1 : 0;
            $record->xp += $participant->xp;
            $record->hits += $participant->hits;
            $record->attempts += $participant->attempts;
            $record->save();
            self::unlock($record, $won && count($players) === 3);
        }
    }

    /** Pairwise Elo, K=32 shared equally across all opponents. */
    private static function eloDelta(int $id, array $ratings, array $players): int
    {
        $delta = 0;
        foreach ($ratings as $other => $rating) {
            if ($other === $id) {
                continue;
            }
            $actual = $players[$id]['rank'] < $players[$other]['rank'] ? 1 : 0;
            $expected = 1 / (1 + 10 ** (($rating - $ratings[$id]) / 400));
            $delta += (int) round(32 * ($actual - $expected) / (count($ratings) - 1));
        }

        return max(-$ratings[$id], $delta);
    }

    private static function unlock(PlayerStatistic $stats, bool $survivor): void
    {
        $unlocked = array_keys(array_filter([
            'first_battle' => true,
            'first_win' => $stats->wins > 0,
            'survivor' => $survivor,
            'streak_3' => $stats->streak >= 3,
            'veteran' => $stats->wins + $stats->losses >= 10,
        ]));
        $stats->user->achievements()->syncWithoutDetaching($unlocked);
    }
}
