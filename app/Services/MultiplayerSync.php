<?php

namespace App\Services;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class MultiplayerSync
{
    /** Only ever publish a revision marker. Each client fetches its own redacted projection. */
    public static function changed(Room $room): void
    {
        $channel = 'private-fleet.'.$room->code;
        $version = $room->version;
        DB::afterCommit(function () use ($channel, $version) {
            try {
                Broadcast::connection('reverb')->getPusher()->trigger($channel, 'changed', ['version'=>$version]);
            } catch (\Throwable $e) {
                // An unavailable broker must never make clients repeat a committed turn.
                Log::warning('Reverb unavailable', ['reason'=>$e->getMessage()]);
            }
        });
    }

    public static function authorize(Request $request, int $id)
    {
        $channel = $request->string('channel_name')->value();
        $socket = $request->string('socket_id')->value();
        abort_unless(preg_match('/^private-fleet\.([A-Z0-9]{6})$/D', $channel, $m)
            && preg_match('/^\d+\.\d+$/D', $socket), 403);
        $room = Room::where('code', $m[1])->firstOrFail();
        abort_unless(in_array($id, array_column($room->state['players'], 'id'), true), 403);

        return response(Broadcast::connection('reverb')->getPusher()->authorizeChannel($channel, $socket))
            ->header('Content-Type', 'application/json');
    }
}
