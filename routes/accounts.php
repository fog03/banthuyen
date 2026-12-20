<?php

use App\Http\Controllers\AccountController;
use Illuminate\Support\Facades\Route;

Route::controller(AccountController::class)->group(function () {
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('guest', 'guest');
        Route::post('register', 'register');
        Route::post('login', 'login');
    });
    Route::post('logout', 'logout');
    Route::post('profile', 'profile');
    Route::post('settings', 'settings');
    Route::get('me', 'me');
    Route::get('history', 'history');
    Route::get('rankings', 'rankings');
});
