<?php

use App\Http\Controllers\CargoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\SensorController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : view('auth.login'));
Route::middleware('guest')->group(function (): void {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:30,1')->name('login.store');
});
Route::middleware('auth')->post('/logout', [SessionController::class, 'logout'])->name('logout');
Route::middleware(['auth', 'active', 'auth.session'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function (): void {
        Route::resource('users', UserController::class)->except('destroy');
    });
});

Route::middleware(['auth', 'active', 'auth.session'])->group(function (): void {
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::middleware('admin')->group(function (): void {
        Route::resource('products', ProductController::class)->except(['index', 'show']);
        Route::post('storage-locations', [CargoController::class, 'location'])->name('locations.store');
    });
    Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::resource('cargo', CargoController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('cargo/{cargo}/receive', [CargoController::class, 'receive'])->name('cargo.receive');
    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('picking', [OrderController::class, 'picking'])->name('picking.index');
    Route::resource('orders', OrderController::class)->except('destroy');
    Route::post('orders/{order}/reserve', [OrderController::class, 'reserve'])->name('orders.reserve');
    Route::post('orders/{order}/ready', [OrderController::class, 'ready'])->name('orders.ready');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::get('dispatch', [DispatchController::class, 'index'])->name('dispatch.index');
    Route::post('dispatch/{order}', [DispatchController::class, 'store'])->name('dispatch.store');
});

Route::middleware(['auth', 'active', 'auth.session'])->group(function (): void {
    Route::get('/inspections', [InspectionController::class, 'index'])->name('inspections.index');
    Route::get('/inspections/{type}', [InspectionController::class, 'create'])->whereIn('type', ['receiving', 'pre-departure'])->name('inspections.create');
    Route::post('/inspections/{type}', [InspectionController::class, 'store'])->whereIn('type', ['receiving', 'pre-departure'])->name('inspections.store');
    Route::resource('inspections', InspectionController::class)->only(['show', 'edit', 'update', 'destroy'])->withTrashed(['show'])->where(['inspection' => '[0-9]+']);
});

Route::middleware(['auth', 'active', 'auth.session'])->group(function (): void {
    Route::get('/qr/{type}/{id}', [QrController::class, 'show'])->whereNumber('id')->name('qr.show');
    Route::get('/qr-image/{code}', [QrController::class, 'image'])->name('qr.image');
    Route::get('/q/{token}', [QrController::class, 'lookup'])->name('qr.lookup');
    Route::get('/scan', [QrController::class, 'scan'])->name('scan.index');
    Route::post('/scan', [QrController::class, 'resolve'])->name('qr.resolve');
});

Route::get('/sensors', [SensorController::class, 'index'])->middleware(['auth', 'active', 'auth.session'])->name('sensors.index');
