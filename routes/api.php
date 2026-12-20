<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\RoomController;
use App\Services\MultiplayerSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require __DIR__.'/accounts.php';

Route::get('signal', fn() => [
    'key'=>config('broadcasting.connections.reverb.key'),
    'port'=>config('naval.port'), 'now'=>time(),
]);
Route::middleware('throttle:360,1,rooms')->controller(RoomController::class)->group(function () {
    Route::get('rooms', 'index');
    Route::post('rooms', 'create');
    Route::post('quick', 'quick');
    Route::get('current', 'current');
    Route::get('rooms/{code}', 'show');
    Route::post('rooms/{code}/join', 'join')->middleware('throttle:30,1,join');
    Route::post('rooms/{code}/rematch', 'rematch');
    Route::post('rooms/{code}/actions', 'action');
    Route::post('subscribe', fn(Request $r) => MultiplayerSync::authorize($r, AccountController::user($r)->id));
});
