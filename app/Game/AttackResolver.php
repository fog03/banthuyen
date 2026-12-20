<?php

declare(strict_types=1);

namespace App\Game;

use DomainException;

final class AttackResolver
{
    public static function resolve(array &$s, int $actorIndex, int $targetIndex, array $input, int $now): void
    {
        $actor = &$s['players'][$actorIndex];
        $target = &$s['players'][$targetIndex];
        $ability = $input['type'] === 'ability';
        $skill = $ability ? $actor['commander'] : null;
        if ($ability) {
            AbilitySystem::check($actor, $s['mode']);
        }
        $defensive = in_array($skill, AbilitySystem::DEFENSIVE, true);
        if (!$target['alive'] || ($actorIndex === $targetIndex) !== $defensive) {
            throw new DomainException('invalid_target');
        }

        $cell = $skill === 5 ? null : BoardManager::check($input['cell'] ?? null, $s['blocked']);
        $vertical = $input['vertical'] ?? false;
        if (!is_bool($vertical)) {
            throw new DomainException('invalid_input');
        }
        $event = TurnManager::event($s, $actor['id'], $input['type'], $now);
        $event['target'] = $target['id'];
        $event['cell'] = $cell;
        $event['vertical'] = $vertical;
        if (!$ability || $skill === 0 || $skill === 4) {
            $event['cells'] = match ($skill) {
                0 => BoardManager::line($cell, $vertical, 3, $s['blocked']),
                4 => BoardManager::cross($cell, $s['blocked']),
                default => [$cell],
            };
            self::salvo($actor, $target, $event);
        } else {
            $event['cells'] = AbilitySystem::deploy($actor, $target, $cell, $s['blocked']);
            $event['private'] = true;
        }
        if ($ability) {
            AbilitySystem::spend($actor);
        }
        $s['log'][] = $event;
        if ($target['remaining'] === 0) {
            TurnManager::eliminate($s, $targetIndex, $now);
        }
        // Only actual damage earns a follow-up, even for a multi-cell salvo.
        TurnManager::advance($s, $now, keepShooter: $event['hits'] > 0);
    }

    private static function salvo(array &$actor, array &$target, array &$event): void
    {
        if (array_intersect($event['cells'], array_column($target['shots'], 'cell'))) {
            throw new DomainException('already_shot');
        }
        $occupied = FleetManager::cells($target['fleet']);
        foreach ($event['cells'] as $cell) {
            ++$actor['attempts'];
            // A shield absorbs the shot. The cell has not yet resolved and may be fired on again.
            if ($target['shield'] === $cell) {
                $target['shield'] = null;
                $event['absorbed'][] = $cell;
                continue;
            }
            $hit = in_array($cell, $occupied, true);
            $target['shots'][] = [
                'cell' => $cell,
                'by' => $actor['id'],
                'result' => $hit ? 'hit' : 'miss',
            ];
            if ($hit) {
                ++$actor['hits'];
                ++$event['hits'];
            }
        }
        $event['sunk'] = FleetManager::checkSunk($target);
    }
}
