<?php

declare(strict_types=1);

namespace App\Game;

use DomainException;

/** Row-major cell indices, from A1 = 0 through J10 = 99. */
final class BoardManager
{
    public const SIZE = 10;
    public const BLOCKED = [[], [6, 93], [13, 86], [27, 72], [11, 28, 71, 88]];

    public static function check(mixed $cell, array $blocked): int
    {
        if (!is_int($cell) || $cell < 0 || $cell >= self::SIZE ** 2) {
            throw new DomainException('out_of_bounds');
        }
        if (in_array($cell, $blocked, true)) {
            throw new DomainException('blocked_cell');
        }
        return $cell;
    }

    /** A ship or salvo may never wrap around a board edge. */
    public static function line(int $cell, bool $vertical, int $length, array $blocked = []): array
    {
        $start = $vertical ? intdiv($cell, self::SIZE) : $cell % self::SIZE;
        if ($start + $length > self::SIZE) {
            throw new DomainException('out_of_bounds');
        }
        $cells = [];
        for ($i = 0; $i < $length; $i++) {
            $cells[] = self::check($cell + $i * ($vertical ? self::SIZE : 1), $blocked);
        }
        return $cells;
    }

    public static function cross(int $cell, array $blocked): array
    {
        return array_values(array_unique(array_merge(
            self::line($cell - 1, false, 3, $blocked),
            self::line($cell - self::SIZE, true, 3, $blocked)
        )));
    }

    /** Reconnaissance and interference use only open cells inside the map. */
    public static function area(int $cell, array $blocked): array
    {
        $x = $cell % self::SIZE;
        $y = intdiv($cell, self::SIZE);
        $cells = [];
        for ($r = max(0, $y - 1); $r <= min(self::SIZE - 1, $y + 1); ++$r) {
            for ($c = max(0, $x - 1); $c <= min(self::SIZE - 1, $x + 1); ++$c) {
                $index = $r * self::SIZE + $c;
                if (!in_array($index, $blocked, true)) {
                    $cells[] = $index;
                }
            }
        }
        return $cells;
    }
}
