<?php

declare(strict_types=1);

// Standalone suite. No framework, DB, network, sleep(), or assert configuration required.
use App\Game\BoardManager;
use App\Game\FleetManager;
use App\Game\GameEngine;

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\Game\\')) {
        require_once dirname(__DIR__).'/app/Game/'.substr($class, 9).'.php';
    }
});

final class EngineTest
{
    private const AT = 1720000000;
    private static int $checks = 0;

    public static function run(): void
    {
        foreach (get_class_methods(self::class) as $name) {
            if (str_starts_with($name, 'test')) {
                self::$name();
                echo "OK  $name\n";
            }
        }
        echo self::$checks." assertions passed.\n";
    }

    private static function eq(mixed $actual, mixed $expected): void
    {
        ++self::$checks;
        if ($actual !== $expected) {
            throw new RuntimeException('Expected '.var_export($expected, true).', got '.var_export($actual, true));
        }
    }

    private static function throws(string $error, callable $callback): void
    {
        try {
            $callback();
        } catch (DomainException $e) {
            self::eq($e->getMessage(), $error);
            return;
        }
        throw new RuntimeException('Expected failure: '.$error);
    }

    private static function user(int $id): array
    {
        return ['id' => $id, 'name' => 'Player '.$id, 'avatar' => $id % 6];
    }

    private static function fleet(): array
    {
        return array_map(static fn ($cell) => ['cell' => $cell, 'vertical' => false], [0, 30, 40, 50, 60]);
    }

    private static function room(int $capacity = 2, string $mode = 'standard', int $map = 0): array
    {
        return GameEngine::create([
            'name' => 'Biển Đông', 'code' => 'ABC123', 'capacity' => $capacity,
            'mode' => $mode, 'map' => $map, 'private' => true, 'ranked' => false,
        ], self::user(11), self::AT);
    }

    private static function battle(array $roles = [0, 0], string $mode = 'standard', int $map = 0): array
    {
        $s = self::room(count($roles), $mode, $map);
        foreach ($roles as $i => $role) {
            $id = 11 + $i;
            if ($i) {
                GameEngine::join($s, self::user($id), self::AT);
            }
            GameEngine::act($s, $id, ['type' => 'commander', 'commander' => $role], self::AT);
            GameEngine::act($s, $id, ['type' => 'ready', 'fleet' => self::fleet()], self::AT);
        }
        GameEngine::act($s, 11, ['type' => 'start'], self::AT);
        return $s;
    }

    private static function reject(array &$s, int $id, array $input, string $code): void
    {
        $before = serialize($s);
        self::throws($code, static function () use (&$s, $id, $input) {
            GameEngine::act($s, $id, $input, self::AT);
        });
        self::eq(serialize($s) === $before, true);
    }

    private static function shot(array &$s, int $target, int $cell, string $type = 'fire', bool $vertical = false): void
    {
        $input = ['type' => $type, 'turn' => $s['turn'], 'target' => $target, 'cell' => $cell, 'vertical' => $vertical];
        GameEngine::act($s, $s['current'], $input, self::AT);
    }

    private static function player(array $s, int $id): array
    {
        return array_column($s['players'], null, 'id')[$id];
    }

    private static function testLobby(): void
    {
        self::throws('invalid_room', static fn () => self::room(1));
        self::throws('invalid_room', static fn () => self::room(4));
        $s = self::room(3);
        self::throws('already_joined', static fn () => GameEngine::join($s, self::user(11), self::AT));
        self::throws('not_member', static fn () => GameEngine::view($s, 12));
        GameEngine::join($s, self::user(12), self::AT);
        self::reject($s, 12, ['type' => 'start'], 'host_only');
        self::reject($s, 12, ['type' => 'map', 'map' => 1], 'host_only');
        self::reject($s, 11, ['type' => 'start'], 'not_ready');
        GameEngine::join($s, self::user(13), self::AT);
        self::throws('room_full', static fn () => GameEngine::join($s, self::user(14), self::AT));
        GameEngine::act($s, 12, ['type' => 'ready', 'fleet' => self::fleet()], self::AT);
        self::reject($s, 11, ['type' => 'start'], 'not_ready');
        self::eq(self::player(GameEngine::view($s, 11), 12)['fleet'], []);
        GameEngine::act($s, 11, ['type' => 'map', 'map' => 4], self::AT);
        self::eq(self::player($s, 12)['ready'], false);
        self::eq(self::player($s, 12)['fleet'], []);
        self::reject($s, 12, ['type' => 'commander', 'commander' => 6], 'invalid_input');
        self::reject($s, 12, ['type' => 'chat', 'text' => " \n "], 'empty_chat');
        GameEngine::act($s, 12, ['type' => 'chat', 'text' => ' Xin chào! '], self::AT);
        self::eq($s['chat'][0]['text'], 'Xin chào!');
        self::reject($s, 12, ['type' => 'chat', 'text' => 'Again'], 'chat_limited');
        GameEngine::act($s, 11, ['type' => 'leave'], self::AT);
        self::eq($s['host'], 12);
        self::eq(array_is_list($s['players']), true);
        GameEngine::tick($s, self::AT + 75);
        self::eq($s['phase'], 'ABANDONED');
        self::eq($s['players'], []);
    }

    private static function testDeployment(): void
    {
        foreach (BoardManager::BLOCKED as $map => $blocked) {
            self::eq(self::battle([0, 1], 'tactical', $map)['blocked'], $blocked);
            self::eq(self::battle([0, 1], 'standard', $map)['blocked'], []);
        }
        $s = self::room(2, 'tactical', 1);
        self::reject($s, 11, ['type' => 'ready', 'fleet' => []], 'fleet_invalid');
        foreach ([
            [8, false, 'out_of_bounds'], [60, true, 'out_of_bounds'], [2, false, 'blocked_cell'],
            [30, false, 'fleet_overlap'], [-1, true, 'out_of_bounds'], ['0', true, 'out_of_bounds'],
            [0, 0, 'fleet_invalid'],
        ] as [$cell, $vertical, $error]) {
            $fleet = self::fleet();
            $fleet[0] = compact('cell', 'vertical');
            self::reject($s, 11, ['type' => 'ready', 'fleet' => $fleet], $error);
        }
        $fleet = self::fleet();
        $fleet[0]['isAdmin'] = true;
        GameEngine::act($s, 11, ['type' => 'ready', 'fleet' => $fleet], self::AT);
        self::eq(self::player($s, 11)['fleet'], self::fleet());
        GameEngine::join($s, self::user(12), self::AT);
        GameEngine::act($s, 12, ['type' => 'ready', 'fleet' => $fleet], self::AT);
        GameEngine::act($s, 12, ['type' => 'disconnect'], self::AT);
        self::reject($s, 11, ['type' => 'start'], 'not_ready');
    }

    private static function testTurnOwnershipAndReplay(): void
    {
        $s = self::battle();
        [$a, $b] = $s['order'];
        self::eq($s['current'], $a);
        self::eq($s['deadline'], self::AT + 30);
        self::reject($s, 11, ['type' => 'map', 'map' => 4], 'room_closed');
        self::throws('room_closed', static fn () => GameEngine::join($s, self::user(16), self::AT));
        $request = ['turn' => 1, 'type' => 'fire', 'target' => $b, 'cell' => 0];
        self::reject($s, $b, $request, 'wrong_turn');
        self::reject($s, $a, ['target' => $a] + $request, 'invalid_target');
        self::reject($s, $a, ['type' => 'ability'] + $request, 'standard_only_fire');
        self::reject($s, $a, ['cell' => 100] + $request, 'out_of_bounds');
        self::reject($s, $a, ['turn' => '1'] + $request, 'stale_turn');
        GameEngine::act($s, $a, $request + ['hits' => 99, 'rank' => 1, 'id' => $b], self::AT);
        self::eq(self::player($s, $a)['hits'], 1);
        self::eq(self::player($s, $a)['rank'], null);
        self::eq($s['current'], $a);
        self::eq(GameEngine::view($s, $b)['followUp'], true);
        self::reject($s, $a, $request, 'stale_turn');
        self::reject($s, $a, ['turn' => 2] + $request, 'already_shot');
        self::shot($s, $b, 98);
        self::eq($s['current'], $b);
        self::eq($s['followUp'], false);
        self::shot($s, $a, 99);
        self::eq(self::player($s, $a)['shots'][0]['result'], 'miss');
        self::reject($s, $a, $request, 'stale_turn');
        self::reject($s, $a, ['turn' => $s['turn']] + $request, 'already_shot');
        $restored = json_decode(json_encode($s, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        self::eq(GameEngine::view($restored, $a), GameEngine::view($s, $a));
        self::eq(self::player(GameEngine::view($s, $a), $b)['fleet'], []);
    }

    private static function testLastFleetStanding(): void
    {
        foreach ([[0, 1], [0, 1, 2]] as $roles) {
            $s = self::battle($roles);
            $winner = $s['order'][0];
            $losers = array_slice($s['order'], 1);
            foreach ($losers as $index => $loser) {
                foreach (FleetManager::cells(self::fleet()) as $cell) {
                    self::eq($s['current'], $winner);
                    self::shot($s, $loser, $cell);
                }
                $seat = self::player($s, $loser);
                self::eq($seat['remaining'], 0);
                self::eq(count($seat['sunk']), 5);
                self::eq(array_unique(array_column($seat['shots'], 'result')), ['sunk']);
                self::eq($seat['rank'], count($roles) - $index);
                if ($s['phase'] === 'IN_PROGRESS') {
                    self::eq($s['current'], $winner);
                    self::eq($s['followUp'], true);
                    self::reject($s, $loser, ['type' => 'fire'], 'eliminated');
                    self::reject($s, $s['current'], ['type' => 'fire', 'turn' => $s['turn'], 'target' => $loser], 'invalid_target');
                    self::eq(self::player(GameEngine::view($s, $loser), $winner)['fleet'], []);
                }
            }
            self::eq($s['phase'], 'FINISHED');
            self::eq($s['current'], 0);
            self::eq($s['deadline'], 0);
            self::eq($s['followUp'], false);
            self::eq(self::player($s, $winner)['rank'], 1);
            self::eq(self::player(GameEngine::view($s, $losers[0]), $winner)['fleet'], []);
            self::eq(count(GameEngine::view($s, $winner)['log']), min(50, count($s['log'])));
        }
    }

    private static function testFollowUpClock(): void
    {
        $s = self::battle([0, 0, 0], 'tactical');
        [$a, $b, $c] = $s['order'];
        foreach ([[7, $b, 60], [10, $c, 0], [12, $b, 61]] as [$elapsed, $target, $cell]) {
            GameEngine::act($s, $a, [
                'turn' => $s['turn'], 'type' => 'fire', 'target' => $target, 'cell' => $cell,
            ], self::AT + $elapsed);
            self::eq($s['current'], $a);
            self::eq($s['deadline'], self::AT + $elapsed + 30);
            self::eq(self::player($s, $a)['energy'], 2);
        }
        self::eq(self::player($s, $b)['remaining'], 4);
        foreach ([14, 27, 40] as $elapsed) {
            foreach ($s['order'] as $id) {
                GameEngine::act($s, $id, ['type' => 'ping'], self::AT + $elapsed);
            }
        }
        GameEngine::tick($s, self::AT + 41);
        self::eq($s['current'], $a);
        self::eq($s['turn'], 4);
        self::eq($s['followUp'], true);
        GameEngine::tick($s, self::AT + 42);
        self::eq($s['current'], $b);
        self::eq($s['followUp'], false);
        self::eq($s['log'][3]['type'], 'timeout');
    }

    private static function testTimersAndReconnect(): void
    {
        $s = self::battle();
        [$a, $b] = $s['order'];
        for ($t = 5; $t <= 30; $t += 5) {
            foreach ([$a, $b] as $id) {
                GameEngine::act($s, $id, ['type' => 'ping'], self::AT + $t);
            }
        }
        self::eq($s['turn'], 2);
        self::eq($s['current'], $b);
        self::eq($s['log'][0]['type'], 'timeout');
        self::eq($s['deadline'], self::AT + 60);
        $s = self::battle([0, 1, 2]);
        [$a, $b, $c] = $s['order'];
        GameEngine::act($s, $a, ['type' => 'disconnect'], self::AT);
        GameEngine::act($s, $a, ['type' => 'disconnect'], self::AT + 1);
        self::eq(self::player($s, $a)['disconnectedAt'], self::AT);
        GameEngine::tick($s, self::AT + 59);
        self::eq(self::player($s, $a)['alive'], true);
        $rejoining = $s;
        GameEngine::act($rejoining, $a, ['type' => 'ping'], self::AT + 59);
        GameEngine::tick($rejoining, self::AT + 60);
        self::eq(self::player($rejoining, $a)['alive'], true);
        self::eq(self::player($rejoining, $a)['connected'], true);
        GameEngine::tick($s, self::AT + 60);
        self::eq(self::player($s, $a)['rank'], 3);
        self::eq($s['current'], $c);
        GameEngine::act($s, $a, ['type' => 'ping'], self::AT + 61);
        self::eq(self::player($s, $a)['alive'], false);
        GameEngine::act($s, $b, ['type' => 'leave'], self::AT + 62);
        self::eq(self::player($s, $c)['rank'], 1);
        $s = self::battle();
        GameEngine::tick($s, self::AT + 15);
        self::eq(self::player($s, 12)['connected'], false);
        GameEngine::act($s, 11, ['type' => 'ping'], self::AT + 70);
        GameEngine::tick($s, self::AT + 75);
        self::eq($s['phase'], 'FINISHED');
        self::eq(self::player($s, 12)['rank'], 2);
        $s = self::battle();
        GameEngine::tick($s, self::AT + 300);
        self::eq($s['phase'], 'ABANDONED');
        self::eq($s['endedAt'], self::AT + 75);
        $s = self::battle([1, 2, 3]);
        [$a, $b, $c] = $s['order'];
        GameEngine::act($s, $a, ['type' => 'leave'], self::AT);
        self::eq($s['current'], $b);
        self::eq(self::player($s, $a)['rank'], 3);
    }

    private static function testOffensiveAbilities(): void
    {
        foreach ([0, 4] as $role) {
            $s = self::battle([$role, $role], 'tactical', 1);
            [$a, $b] = $s['order'];
            $ability = ['type' => 'ability', 'target' => $b, 'cell' => 31];
            self::reject($s, $a, $ability + ['turn' => 1], 'energy');
            self::reject($s, $a, ['type' => 'fire', 'target' => $b, 'cell' => 6, 'turn' => 1], 'blocked_cell');
            for ($i = 0; $i < 4; ++$i) {
                self::shot($s, $b, 90 + $i + 5);
                self::shot($s, $a, 90 + $i + 5);
            }
            self::eq(self::player($s, $a)['energy'], 6);
            self::reject($s, $a, ['turn' => $s['turn'], 'cell' => 9] + $ability, 'out_of_bounds');
            self::shot($s, $b, 31, 'ability');
            self::eq(count(self::player($s, $b)['shots']), $role === 0 ? 7 : 9);
            self::eq(self::player($s, $a)['hits'], $role === 0 ? 3 : 4);
            self::eq($s['current'], $a);
            self::eq(self::player($s, $a)['energy'], $role === 0 ? 2 : 0);
            self::eq(self::player($s, $a)['cooldown'], $role === 0 ? 3 : 4);
            self::shot($s, $b, 80);
            self::eq($s['current'], $b);
            self::shot($s, $a, 80);
            self::reject($s, $a, ['turn' => $s['turn']] + $ability, 'cooldown');
            for ($i = 0; $i < 6; ++$i) {
                self::shot($s, $b, 70 + $i);
                self::shot($s, $a, 70 + $i);
            }
            self::reject($s, $a, ['turn' => $s['turn']] + $ability, 'already_shot');
        }
    }

    private static function testDefensesAndPrivateScans(): void
    {
        $s = self::battle([2, 2], 'tactical');
        [$a, $b] = $s['order'];
        self::reject($s, $a, ['type' => 'ability', 'target' => $a, 'turn' => 1, 'cell' => 9], 'ship_required');
        self::shot($s, $a, 0, 'ability');
        $hidden = GameEngine::view($s, $b);
        self::eq(self::player($hidden, $a)['shield'], null);
        self::eq($hidden['log'][0]['cells'], []);
        self::eq(array_key_exists('cell', $hidden['log'][0]), false);
        self::shot($s, $a, 0);
        self::eq($s['log'][1]['absorbed'], [0]);
        self::eq($s['followUp'], false);
        self::eq($s['current'], $a);
        self::eq(self::player($s, $a)['shots'], []);
        self::shot($s, $b, 99);
        self::shot($s, $a, 0);
        self::eq(self::player($s, $a)['shots'][0]['result'], 'hit');
        foreach ([0 => 2, 3 => null, 5 => 3] as $role => $expectedCount) {
            $s = self::battle([$role, 1], 'tactical');
            if ($s['current'] !== 11) {
                self::shot($s, 11, 99);
            }
            if ($role !== 0) {
                self::shot($s, 11, 0, 'ability');
                $hidden = self::player(GameEngine::view($s, 12), 11);
                self::eq($hidden['decoy'], false);
                self::eq($hidden['jam'], []);
            } else {
                self::shot($s, 12, 99);
            }
            self::shot($s, 11, 0, 'ability');
            self::eq(self::player($s, 12)['scans'][0]['count'], $expectedCount);
            self::eq(self::player(GameEngine::view($s, 11), 12)['scans'], []);
            self::eq(self::player($s, 11)['jam'], []);
            self::eq(self::player($s, 11)['decoy'], false);
        }
    }
}

EngineTest::run();
