<?php

declare(strict_types=1);

namespace App\Game;

/** Explicit allowlists keep new server fields private by default, including after a win. */
final class RoomView
{
    private const ROOM = [
        'code', 'name', 'capacity', 'private', 'ranked', 'mode', 'map', 'host', 'phase',
        'chat', 'turn', 'current', 'deadline', 'followUp', 'order', 'blocked', 'startedAt', 'endedAt',
    ];
    private const PLAYER = [
        'id', 'name', 'avatar', 'commander', 'ready', 'connected', 'disconnectedAt',
        'alive', 'rank', 'shots', 'sunk', 'remaining', 'hits', 'attempts', 'energy', 'cooldown', 'uses',
    ];
    private const EVENT = [
        'turn', 'id', 'target', 'type', 'hits', 'sunk', 'absorbed', 'at',
    ];

    public static function forPlayer(array $s, int $userId): array
    {
        $view = array_intersect_key($s, array_flip(self::ROOM));
        $view['players'] = [];
        foreach ($s['players'] as $p) {
            $own = $p['id'] === $userId;
            $view['players'][] = array_intersect_key($p, array_flip(self::PLAYER)) + [
                'fleet' => $own ? $p['fleet'] : [],
                'shield' => $own ? $p['shield'] : null,
                'jam' => $own ? $p['jam'] : [],
                'decoy' => $own && $p['decoy'],
                'scans' => $own ? $p['scans'] : [],
            ];
        }
        $view['log'] = [];
        foreach (array_slice($s['log'], -50) as $event) {
            $public = array_intersect_key($event, array_flip(self::EVENT));
            $public['cells'] = !empty($event['private']) && $event['id'] !== $userId ? [] : $event['cells'];
            $view['log'][] = $public;
        }
        return $view;
    }
}
