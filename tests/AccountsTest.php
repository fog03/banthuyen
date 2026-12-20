<?php

declare(strict_types=1);

use App\Game\GameEngine;
use App\Models\Map;
use App\Models\Room;
use App\Models\Ship;
use App\Models\User;
use App\Services\Records;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

// Run with "php tests/AccountsTest.php". The HTTP kernel and database are
// isolated from the running server, even if a local .env selects MySQL.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';

function checkAccount(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function accountApi(string $path, array $data = [], ?string $token = null, int $expected = 200): array
{
    $method = in_array($path, ['me', 'history', 'rankings'], true) ? 'GET' : 'POST';
    $request = Request::create('/api/'.$path, $method, $data, [], [], [
        'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
    ]);
    $kernel = app(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $status = $response->getStatusCode();
    checkAccount($status === $expected, "Unexpected HTTP $status for $path (expected $expected)");

    return json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
}

function persistBattle(array $state, ?Room $room = null): Room
{
    return DB::transaction(function () use ($state, $room) {
        $room ??= new Room;
        $room->fill(['code' => $state['code'], 'state' => $state, 'phase' => $state['phase']])->save();
        Records::sync($room);
        Records::sync($room); // A retry must never duplicate actions or rewards.

        return $room;
    });
}

function startBattle(string $code, array $team, bool $ranked): array
{
    $now = time();
    $fleet = array_map(fn ($cell) => ['cell' => $cell, 'vertical' => false], [0, 10, 20, 30, 40]);
    $state = GameEngine::create([
        'code' => $code, 'name' => 'Test room', 'capacity' => count($team), 'ranked' => $ranked,
    ], $team[0], $now);
    foreach (array_slice($team, 1) as $player) {
        GameEngine::join($state, $player, $now);
    }
    foreach ($team as $player) {
        GameEngine::act($state, $player['id'], ['type' => 'ready', 'fleet' => $fleet], $now);
    }
    GameEngine::act($state, $team[0]['id'], ['type' => 'start'], $now);

    return [$state, persistBattle($state)];
}

function testAccounts(): array
{
    $guest = accountApi('guest');
    $second = accountApi('guest', ['name' => 'Vương Ái', 'avatar' => 0]);
    $third = accountApi('guest', ['name' => 'Santiago', 'avatar' => 1]);
    $token = $guest['token'];
    checkAccount($guest['user']['guest'] && accountApi('me', [], $token)['user'] === $guest['user'], 'Guest');
    $edited = accountApi('profile', ['name' => 'Đại úy', 'avatar' => 5], $token);
    checkAccount($edited['user']['avatar'] === 5, 'Profile');
    accountApi('settings', ['settings' => ['lang' => 'en', 'effects' => 0, 'animation' => false]], $token);
    accountApi('settings', ['settings' => ['elo' => 5000]], $token, 422);
    accountApi('settings', ['settings' => ['lang' => 'zh']], $token, 422);
    accountApi('profile', ['name' => '<bad input>'], $token, 422);

    $fields = ['email' => 'Fleet@wave.test', 'password' => 'a test password'];
    $main = accountApi('register', $fields, $token);
    checkAccount($main['user']['name'] === 'Đại úy' && !$main['user']['guest'], 'Guest conversion');
    $record = User::findOrFail($guest['user']['id']);
    checkAccount(Hash::check($fields['password'], $record->password), 'Password hashing');
    checkAccount($record->token_hash !== $main['token'], 'Token hashing');
    accountApi('register', $fields, null, 422);
    accountApi('me', [], $token, 401);
    accountApi('logout', [], $main['token']);
    accountApi('me', [], $main['token'], 401);
    accountApi('login', ['email' => $fields['email'], 'password' => 'incorrect'], null, 422);
    $main = accountApi('login', $fields);
    $settings = $main['user']['settings'];
    checkAccount($settings['effects'] === 0 && $settings['animation'] === false, 'Settings persistence');
    checkAccount(accountApi('history', [], $main['token'])['history'] === [], 'Empty history');
    checkAccount(accountApi('rankings')['rankings'] === [], 'Empty rankings');

    return [$main['token'], [$main['user'], $second['user'], $third['user']]];
}

function testBattleRecords(string $token, array $team): void
{
    [$state, $room] = startBattle('RANK01', $team, true);
    checkAccount(DB::table('ship_placements')->count() === 15, 'Three fleets');
    $target = $state['current'] === $team[0]['id'] ? $team[1]['id'] : $team[0]['id'];
    GameEngine::act($state, $state['current'], [
        'type' => 'fire', 'target' => $target, 'turn' => 1, 'cell' => 0,
    ], time());
    persistBattle($state, $room);
    checkAccount(DB::table('match_actions')->count() === 1, 'Unique journal entry');
    checkAccount(accountApi('history', [], $token)['history'] === [], 'In-progress game hidden');
    foreach ([2, 1] as $index) {
        GameEngine::act($state, $team[$index]['id'], ['type' => 'leave'], time());
    }
    persistBattle($state, $room);
    checkAccount(DB::table('match_actions')->count() === 3, 'Forfeit journal');
    $history = accountApi('history', [], $token)['history'];
    checkAccount(count($history) === 1 && $history[0]['rank'] === 1 && $history[0]['eloDelta'] === 16, 'History');
    checkAccount(!isset($history[0]['fleet']) && count($history[0]['opponents']) === 2, 'History scope');
    $leaders = accountApi('rankings')['rankings'];
    checkAccount(array_column($leaders, 'elo') === [1016, 1000, 984], 'Three-way Elo');
    $profile = accountApi('me', [], $token)['user'];
    checkAccount($profile['xp'] === 100 && in_array('survivor', $profile['achievements']), 'Winner reward');

    for ($i = 1; $i < 10; ++$i) {
        [$state, $room] = startBattle('DUEL0'.$i, array_slice($team, 0, 2), false);
        GameEngine::act($state, $team[1]['id'], ['type' => 'leave'], time());
        persistBattle($state, $room);
    }
    $profile = accountApi('me', [], $token)['user'];
    checkAccount($profile['xp'] === 1000 && $profile['level'] === 3 && $profile['streak'] === 10, 'Progression');
    checkAccount(count($profile['achievements']) === 5, 'Achievements');
    checkAccount(accountApi('rankings')['rankings'] === $leaders, 'Unranked games preserve Elo');

    [$state, $room] = startBattle('SIMULT', $team, true);
    GameEngine::tick($state, time() + 80);
    checkAccount($state['phase'] === 'ABANDONED', 'Simultaneous timeout');
    persistBattle($state, $room);
    checkAccount(accountApi('me', [], $token)['user'] === $profile, 'Abandoned games award no XP');
    checkAccount(count(accountApi('history', [], $token)['history']) === 10, 'Only completed battles count');
}

$prefix = sys_get_temp_dir().DIRECTORY_SEPARATOR.'naval-test-'.bin2hex(random_bytes(12));
$environment = [
    'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'BCRYPT_ROUNDS' => '4',
    'APP_SERVICES_CACHE' => $prefix.'-services.php', 'APP_PACKAGES_CACHE' => $prefix.'-packages.php',
    'APP_CONFIG_CACHE' => $prefix.'-config.php', 'APP_ROUTES_CACHE' => $prefix.'-routes.php',
];
foreach ($environment as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv($key.'='.$value);
}

try {
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->addAbsoluteCachePathPrefix(sys_get_temp_dir());
    $app->make(Kernel::class)->bootstrap();
    checkAccount(DB::getDriverName() === 'sqlite' && DB::getDatabaseName() === ':memory:', 'Unsafe DB target');
    $migrations = [];
    foreach (glob(dirname(__DIR__).'/database/migrations/*.php') as $file) {
        $migration = require $file;
        $migration->up();
        $migrations[] = $migration;
    }
    $seeder = new DatabaseSeeder;
    $seeder->run();
    $seeder->run();
    checkAccount(Ship::count() === 5 && Map::findOrFail(0)->blocked === [], 'Idempotent seeds');
    testBattleRecords(...testAccounts());
    foreach (array_reverse($migrations) as $migration) {
        $migration->down();
    }
    checkAccount(!Schema::hasTable('users'), 'Rollback');
    echo "Accounts, progression, rankings, history and migration rollback passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, (string) $exception."\n");
    $failed = true;
} finally {
    foreach (['APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE'] as $key) {
        if (is_file($environment[$key])) {
            unlink($environment[$key]);
        }
    }
}
exit(isset($failed) ? 1 : 0);
