<?php

declare(strict_types=1);

namespace App\Game;

use DomainException;

/**
 * The caller owns the transaction and supplies the authenticated user and
 * server time (Unix seconds). Only view() may cross the client boundary.
 */
final class GameEngine
{
    public const SILENCE_SECONDS = 15;
    public const GRACE_SECONDS = 60;

    public static function create(array $options, array $user, int $now): array
    {
        $code = $options['code'] ?? null;
        $name = $options['name'] ?? null;
        $capacity = $options['capacity'] ?? 2;
        $private = $options['private'] ?? false;
        $ranked = $options['ranked'] ?? false;
        $mode = $options['mode'] ?? 'standard';
        $map = $options['map'] ?? 0;
        if (!is_string($code) || !preg_match('/^[a-zA-Z0-9_-]{4,16}$/D', $code)
            || !is_string($name) || trim($name) === '' || mb_strlen($name) > 50
            || !in_array($capacity, [2, 3], true) || !is_bool($private) || !is_bool($ranked)
            || !in_array($mode, ['standard', 'tactical'], true)
            || !is_int($map) || !isset(BoardManager::BLOCKED[$map])) {
            throw new DomainException('invalid_room');
        }
        return [
            'code' => $code, 'name' => trim($name), 'capacity' => $capacity, 'private' => $private,
            'ranked' => $ranked, 'mode' => $mode, 'map' => $map, 'host' => $user['id'],
            'phase' => 'LOBBY', 'players' => [self::player($user, $mode, $now)],
            'chat' => [], 'order' => [], 'turn' => 0, 'current' => 0, 'deadline' => 0, 'followUp' => false, 'log' => [],
            'blocked' => $mode === 'tactical' ? BoardManager::BLOCKED[$map] : [],
            'startedAt' => null, 'endedAt' => null,
        ];
    }

    private static function player(array $user, string $mode, int $now): array
    {
        return [
            'id' => $user['id'], 'name' => $user['name'], 'avatar' => $user['avatar'],
            'commander' => 0, 'ready' => false, 'connected' => true, 'disconnectedAt' => null,
            'alive' => true, 'rank' => null, 'fleet' => [], 'shots' => [], 'sunk' => [],
            'shield' => null, 'jam' => [], 'decoy' => false, 'scans' => [],
            'remaining' => count(FleetManager::LENGTHS), 'hits' => 0, 'attempts' => 0,
            'energy' => $mode === 'tactical' ? 2 : 0, 'cooldown' => 0, 'uses' => 0,
            'lastSeen' => $now, 'left' => false, 'turns' => 0, 'lastChat' => null,
        ];
    }

    public static function join(array &$s, array $user, int $now): void
    {
        self::tick($s, $now);
        if ($s['phase'] !== 'LOBBY') {
            throw new DomainException('room_closed');
        }
        if (in_array($user['id'], array_column($s['players'], 'id'), true)) {
            throw new DomainException('already_joined');
        }
        if (count($s['players']) >= $s['capacity']) {
            throw new DomainException('room_full');
        }
        $s['players'][] = self::player($user, $s['mode'], $now);
    }

    private static function member(array $s, int $userId): int
    {
        $index = array_search($userId, array_column($s['players'], 'id'), true);
        if ($index === false) {
            throw new DomainException('not_member');
        }
        return $index;
    }

    public static function act(array &$s, int $userId, array $input, int $now): void
    {
        self::tick($s, $now);
        $index = self::member($s, $userId);
        $player = &$s['players'][$index];
        $type = $input['type'] ?? null;
        if ($player['left']) {
            throw new DomainException('not_member');
        }
        if ($type === 'disconnect') {
            $player['connected'] = false;
            $player['disconnectedAt'] ??= $now;
            return;
        }
        if ($type === 'leave') {
            self::leave($s, $index, $now);
            return;
        }
        if ($type === 'ping') {
            $player['connected'] = true;
            $player['disconnectedAt'] = null;
        } elseif (!$player['connected']) {
            throw new DomainException('not_playing');
        } elseif ($type === 'chat') {
            self::chat($s, $index, $input['text'] ?? null, $now);
        } elseif ($type === 'fire' || $type === 'ability') {
            if ($s['phase'] !== 'IN_PROGRESS') {
                throw new DomainException('not_playing');
            }
            if (!$player['alive']) {
                throw new DomainException('eliminated');
            }
            if (($input['turn'] ?? null) !== $s['turn']) {
                throw new DomainException('stale_turn');
            }
            if ($s['current'] !== $userId) {
                throw new DomainException('wrong_turn');
            }
            $target = array_search($input['target'] ?? null, array_column($s['players'], 'id'), true);
            if ($target === false) {
                throw new DomainException('invalid_target');
            }
            AttackResolver::resolve($s, $index, $target, $input, $now);
        } else {
            self::lobbyAction($s, $index, $input, $now);
        }
        $player['lastSeen'] = $now;
    }

    private static function chat(array &$s, int $index, mixed $text, int $now): void
    {
        $player = &$s['players'][$index];
        if (!is_string($text) || mb_strlen($text) > 240) {
            throw new DomainException('invalid_input');
        }
        $text = trim((string) preg_replace('/[\p{Cc}\p{Cf}]/u', ' ', $text));
        if ($text === '') {
            throw new DomainException('empty_chat');
        }
        if ($player['lastChat'] !== null && $player['lastChat'] >= $now) {
            throw new DomainException('chat_limited');
        }
        $s['chat'][] = ['id' => $player['id'], 'text' => $text, 'at' => $now];
        $s['chat'] = array_slice($s['chat'], -50);
        $player['lastChat'] = $now;
    }

    private static function lobbyAction(array &$s, int $index, array $input, int $now): void
    {
        if ($s['phase'] !== 'LOBBY') {
            throw new DomainException('room_closed');
        }
        $player = &$s['players'][$index];
        $type = $input['type'] ?? null;
        if (in_array($type, ['map', 'start'], true) && $player['id'] !== $s['host']) {
            throw new DomainException('host_only');
        }
        if ($type === 'start') {
            TurnManager::begin($s, $now);
        } elseif ($type === 'ready') {
            $player['fleet'] = PlacementValidator::validate($input['fleet'] ?? null, $s['blocked']);
            $player['ready'] = true;
        } elseif ($type === 'unready') {
            $player['ready'] = false;
        } elseif ($type === 'commander') {
            $commander = $input['commander'] ?? null;
            if (!is_int($commander) || !isset(AbilitySystem::COST[$commander])) {
                throw new DomainException('invalid_input');
            }
            if ($player['commander'] !== $commander) {
                $player['commander'] = $commander;
                $player['ready'] = false;
            }
        } elseif ($type === 'map') {
            $map = $input['map'] ?? null;
            if (!is_int($map) || !isset(BoardManager::BLOCKED[$map])) {
                throw new DomainException('invalid_input');
            }
            if ($s['map'] !== $map) {
                $s['map'] = $map;
                $s['blocked'] = $s['mode'] === 'tactical' ? BoardManager::BLOCKED[$map] : [];
                foreach ($s['players'] as &$seat) {
                    $seat['ready'] = false;
                    $seat['fleet'] = [];
                }
                unset($seat);
            }
        } else {
            throw new DomainException('invalid_input');
        }
    }

    private static function leave(array &$s, int $index, int $now): void
    {
        if ($s['phase'] === 'LOBBY') {
            array_splice($s['players'], $index, 1);
            self::reassignHost($s, $now);
            return;
        }
        $player = &$s['players'][$index];
        $player['connected'] = false;
        $player['disconnectedAt'] ??= $now;
        $player['left'] = true;
        if ($s['phase'] === 'IN_PROGRESS' && $player['alive']) {
            $s['log'][] = TurnManager::event($s, $player['id'], 'leave', $now);
            TurnManager::eliminate($s, $index, $now);
            if ($s['current'] === $player['id']) {
                TurnManager::advance($s, $now);
            }
        }
    }

    private static function reassignHost(array &$s, int $now): void
    {
        if (!$s['players']) {
            TurnManager::finish($s, 'ABANDONED', $now);
        } elseif (!in_array($s['host'], array_column($s['players'], 'id'), true)) {
            $online = array_filter($s['players'], static fn (array $p) => $p['connected']);
            $s['host'] = ($online ? reset($online) : $s['players'][0])['id'];
        }
    }

    public static function tick(array &$s, int $now): void
    {
        if (!in_array($s['phase'], ['LOBBY', 'IN_PROGRESS'], true)) {
            return;
        }
        foreach ($s['players'] as &$player) {
            $silentAt = $player['lastSeen'] + self::SILENCE_SECONDS;
            if ($player['connected'] && $now >= $silentAt) {
                $player['connected'] = false;
                $player['disconnectedAt'] = $silentAt;
            }
        }
        unset($player);
        if ($s['phase'] === 'LOBBY') {
            $s['players'] = array_values(array_filter($s['players'], static fn (array $player) =>
                $player['connected'] || $player['disconnectedAt'] + self::GRACE_SECONDS > $now
            ));
            self::reassignHost($s, $now);
        } else {
            TurnManager::tick($s, $now);
        }
    }

    public static function view(array $s, int $userId): array
    {
        self::member($s, $userId);
        return RoomView::forPlayer($s, $userId);
    }
}
