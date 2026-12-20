<?php

declare(strict_types=1);

namespace App\Game;

use DomainException;

final class TurnManager
{
    public const TURN_SECONDS = 30;

    public static function begin(array &$s, int $now): void
    {
        if (count($s['players']) !== $s['capacity']) {
            throw new DomainException('not_ready');
        }
        foreach ($s['players'] as $player) {
            if (!$player['connected'] || !$player['ready']) {
                throw new DomainException('not_ready');
            }
            PlacementValidator::validate($player['fleet'], $s['blocked']);
        }
        $s['phase'] = 'IN_PROGRESS';
        $s['startedAt'] = $now;
        $order = array_column($s['players'], 'id');
        for ($i = count($order) - 1; $i > 0; --$i) {
            $j = random_int(0, $i);
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }
        $s['order'] = $order;
        self::advance($s, $now);
    }

    public static function advance(array &$s, int $now, bool $keepShooter = false): void
    {
        if ($s['phase'] !== 'IN_PROGRESS') {
            return;
        }
        // A follow-up needs its own turn number to reject replays, and a fresh clock.
        // Only a change of player advances energy, cooldowns and defensive effects.
        $s['deadline'] = $now + self::TURN_SECONDS;
        $s['followUp'] = $keepShooter;
        ++$s['turn'];
        if ($keepShooter) {
            return;
        }
        $length = count($s['order']);
        $cursor = $s['turn'] === 1 ? -1 : array_search($s['current'], $s['order'], true);
        do {
            $cursor = ($cursor + 1) % $length;
            $id = $s['order'][$cursor];
            $index = array_search($id, array_column($s['players'], 'id'), true);
        } while (!$s['players'][$index]['alive']);

        $s['current'] = $id;
        $player = &$s['players'][$index];
        $player['jam'] = [];
        if ($s['mode'] === 'tactical' && $player['turns'] > 0) {
            $player['energy'] = min(6, $player['energy'] + 1);
            $player['cooldown'] = max(0, $player['cooldown'] - 1);
        }
        ++$player['turns'];
    }

    public static function event(array $s, int $id, string $type, int $at): array
    {
        return [
            'turn' => $s['turn'], 'id' => $id, 'type' => $type, 'at' => $at,
            'target' => null, 'cells' => [], 'hits' => 0, 'sunk' => [], 'absorbed' => [],
        ];
    }

    public static function eliminate(array &$s, int $index, int $now): void
    {
        $survivors = array_keys(array_filter($s['players'], static fn (array $p) => $p['alive']));
        $s['players'][$index]['rank'] = count($survivors);
        $s['players'][$index]['alive'] = false;
        if (count($survivors) === 2) {
            $winner = $survivors[0] === $index ? $survivors[1] : $survivors[0];
            $s['players'][$winner]['rank'] = 1;
            self::finish($s, 'FINISHED', $now);
        }
    }

    public static function finish(array &$s, string $phase, int $now): void
    {
        $s['phase'] = $phase;
        $s['endedAt'] = $now;
        $s['current'] = 0;
        $s['followUp'] = false;
        $s['deadline'] = 0;
    }

    /**
     * Replay expired deadlines chronologically even if no client was polling.
     * A forfeit wins a tie with a turn deadline. Never invent a winner if
     * every remaining player's reconnect window expires at the same instant.
     */
    public static function tick(array &$s, int $now): void
    {
        while ($s['phase'] === 'IN_PROGRESS') {
            $expiry = [];
            $alive = 0;
            foreach ($s['players'] as $index => $player) {
                if ($player['alive']) {
                    ++$alive;
                    if (!$player['connected']) {
                        $expiry[$index] = $player['disconnectedAt'] + GameEngine::GRACE_SECONDS;
                    }
                }
            }
            $nextForfeit = $expiry ? min($expiry) : PHP_INT_MAX;
            $at = min($nextForfeit, $s['deadline']);
            if ($at > $now) {
                return;
            }
            if ($nextForfeit > $at) {
                $s['log'][] = self::event($s, $s['current'], 'timeout', $at);
                self::advance($s, $at);
                continue;
            }
            $expired = array_keys($expiry, $at, true);
            $skip = false;
            foreach ($expired as $index) {
                $playerId = $s['players'][$index]['id'];
                $s['log'][] = self::event($s, $playerId, 'disconnect', $at);
                $skip = $skip || $s['current'] === $playerId;
                if (count($expired) === $alive) {
                    $s['players'][$index]['alive'] = false;
                } else {
                    self::eliminate($s, $index, $at);
                }
            }
            if (count($expired) === $alive) {
                self::finish($s, 'ABANDONED', $at);
            } elseif ($skip) {
                self::advance($s, $at);
            }
        }
    }
}
