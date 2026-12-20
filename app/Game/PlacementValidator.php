<?php

declare(strict_types=1);

namespace App\Game;

use DomainException;

final class PlacementValidator
{
    /** Accept anchors and orientations only. Derive every occupied cell server-side. */
    public static function validate(mixed $fleet, array $blocked): array
    {
        if (!is_array($fleet) || !array_is_list($fleet) || count($fleet) !== count(FleetManager::LENGTHS)) {
            throw new DomainException('fleet_invalid');
        }
        $normalized = [];
        $used = [];
        foreach ($fleet as $index => $placement) {
            if (!is_array($placement) || !is_bool($placement['vertical'] ?? null)) {
                throw new DomainException('fleet_invalid');
            }
            $cell = BoardManager::check($placement['cell'] ?? null, $blocked);
            $vertical = $placement['vertical'];
            $cells = BoardManager::line($cell, $vertical, FleetManager::LENGTHS[$index], $blocked);
            foreach ($cells as $occupied) {
                if (isset($used[$occupied])) {
                    throw new DomainException('fleet_overlap');
                }
                $used[$occupied] = true;
            }
            $normalized[] = compact('cell', 'vertical');
        }
        return $normalized;
    }
}
