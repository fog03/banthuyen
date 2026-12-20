<?php

declare(strict_types=1);

namespace App\Game;

use DomainException;

final class AbilitySystem
{
    // Vanguard, Specter, Sentinel, Tempest, Leviathan, Phantom.
    public const COST = [4, 2, 2, 2, 6, 1];
    public const COOLDOWN = [3, 2, 3, 2, 4, 1];
    public const MAX_USES = [3, 4, 3, 4, 2, 4];
    public const DEFENSIVE = [2, 3, 5];

    public static function check(array $actor, string $mode): void
    {
        if ($mode !== 'tactical') {
            throw new DomainException('standard_only_fire');
        }
        $commander = $actor['commander'];
        if ($actor['uses'] >= self::MAX_USES[$commander]) {
            throw new DomainException('ability_limit');
        }
        if ($actor['cooldown'] > 0) {
            throw new DomainException('cooldown');
        }
        if ($actor['energy'] < self::COST[$commander]) {
            throw new DomainException('energy');
        }
        if ($actor['shield'] !== null || $actor['decoy']) {
            throw new DomainException('ability_active');
        }
    }

    public static function spend(array &$actor): void
    {
        $commander = $actor['commander'];
        $actor['energy'] -= self::COST[$commander];
        $actor['cooldown'] = self::COOLDOWN[$commander];
        ++$actor['uses'];
    }

    public static function deploy(array &$actor, array &$target, ?int $cell, array $blocked): array
    {
        switch ($actor['commander']) {
            case 1:
                $cells = BoardManager::area($cell, $blocked);
                $count = null;
                if (!array_intersect($cells, $target['jam'])) {
                    $count = count(array_intersect($cells, FleetManager::cells($target['fleet'])));
                    if ($target['decoy']) {
                        // Distort one successful scan without reporting an impossible count.
                        $count = $count === count($cells) ? $count - 1 : $count + 1;
                        $target['decoy'] = false;
                    }
                }
                $actor['scans'][] = ['target' => $target['id'], 'cells' => $cells, 'count' => $count];
                return $cells;
            case 2:
                if (!in_array($cell, FleetManager::cells($actor['fleet']), true)
                    || in_array($cell, array_column($actor['shots'], 'cell'), true)) {
                    throw new DomainException('ship_required');
                }
                $actor['shield'] = $cell;
                return [$cell];
            case 3:
                $actor['jam'] = BoardManager::area($cell, $blocked);
                return $actor['jam'];
            case 5:
                $actor['decoy'] = true;
                return [];
            default:
                throw new DomainException('invalid_input');
        }
    }
}
