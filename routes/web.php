<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'game');
Route::view('/join/{code}', 'game')->where('code', '[A-Za-z0-9]{6}');
