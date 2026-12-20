<?php

declare(strict_types=1);

namespace App\Game;

final class FleetManager
{
    public const LENGTHS = [5, 4, 3, 3, 2];

    public static function ships(array $fleet): array
    {
        $ships = [];
        foreach ($fleet as $index => $placement) {
            $ships[] = BoardManager::line($placement['cell'], $placement['vertical'], self::LENGTHS[$index]);
        }
        return $ships;
    }

    public static function cells(array $fleet): array
    {
        return array_merge(...self::ships($fleet));
    }

    /** Update the entire ship only after every segment has been hit. */
    public static function checkSunk(array &$player): array
    {
        $shots = array_column($player['shots'], 'result', 'cell');
        $newlySunk = [];
        foreach (self::ships($player['fleet']) as $index => $cells) {
            foreach ($cells as $cell) {
                if (($shots[$cell] ?? null) !== 'hit') {
                    continue 2;
                }
            }
            foreach ($player['shots'] as &$shot) {
                if (in_array($shot['cell'], $cells, true)) {
                    $shot['result'] = 'sunk';
                }
            }
            unset($shot);
            $newlySunk[] = $index;
            $player['sunk'][] = ['ship' => $index, 'cells' => $cells];
            --$player['remaining'];
        }
        return $newlySunk;
    }
}
