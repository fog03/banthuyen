<?php

use App\Models\Room;
use App\Services\RoomService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('fleet:clock {--once}', function () {
    do {
        try {
            Room::whereIn('phase',['LOBBY','IN_PROGRESS'])->select('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row) {
                        $room = Room::lockForUpdate()->find($row->id);
                        if ($room) RoomService::advance($room);
                    }, 4);
                }
            });
        } catch (Throwable $e) {
            report($e);
            if ($this->option('once')) throw $e;
        }
        if ($this->option('once')) return;
        usleep(500000);
    } while (true);
})->purpose('Resolve deadlines and connection timeouts, including rooms with no connected browser');
