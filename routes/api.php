<?php

use App\Http\Controllers\SensorController;
use Illuminate\Support\Facades\Route;

Route::post('/sensors/measurements', [SensorController::class, 'store'])->middleware('throttle:120,1');
