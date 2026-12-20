<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Game\AbilitySystem;
use App\Game\BoardManager;
use App\Game\FleetManager;
use App\Models\Achievement;
use App\Models\Commander;
use App\Models\Map;
use App\Models\Ship;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $commanders = ['Vanguard', 'Specter', 'Sentinel', 'Tempest', 'Leviathan', 'Phantom'];
        foreach ($commanders as $id => $name) {
            Commander::updateOrCreate(['id' => $id], [
                'name' => $name,
                'cost' => AbilitySystem::COST[$id],
                'cooldown' => AbilitySystem::COOLDOWN[$id],
                'max_uses' => AbilitySystem::MAX_USES[$id],
            ]);
        }

        $maps = ['Open Ocean', 'Frozen Strait', 'Storm Horizon', 'Midnight Waters', 'Crimson Archipelago'];
        foreach ($maps as $id => $name) {
            Map::updateOrCreate(['id' => $id], [
                'name' => $name, 'blocked' => BoardManager::BLOCKED[$id],
            ]);
        }

        $ships = [
            ['Tàu sân bay', 'Aircraft carrier'],
            ['Thiết giáp hạm', 'Battleship'],
            ['Tàu tuần dương', 'Cruiser'],
            ['Tàu ngầm', 'Submarine'],
            ['Tàu khu trục', 'Destroyer'],
        ];
        foreach ($ships as $id => [$vi, $en]) {
            Ship::updateOrCreate(['id' => $id], [
                'name_vi' => $vi, 'name_en' => $en, 'length' => FleetManager::LENGTHS[$id],
            ]);
        }

        $achievements = [
            'first_battle' => ['Lần đầu xuất trận', 'First engagement'],
            'first_win' => ['Chiến thắng đầu tiên', 'First victory'],
            'survivor' => ['Sống sót cuối cùng', 'Last fleet standing'],
            'streak_3' => ['Ba trận toàn thắng', 'Three in a row'],
            'veteran' => ['Mười lần xuất trận', 'Ten engagements'],
        ];
        foreach ($achievements as $id => [$vi, $en]) {
            Achievement::updateOrCreate(['id' => $id], ['name_vi' => $vi, 'name_en' => $en]);
        }
    }
}
