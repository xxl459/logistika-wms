<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\SensorMeasurement;
use App\Models\Shipment;
use App\Services\WarehouseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(WarehouseService $warehouse): View
    {
        return view('dashboard', ['latest' => SensorMeasurement::orderByDesc('recorded_at')->orderByDesc('id')->first(), 'databaseReady' => DB::connection()->getDriverName() === 'mariadb' && Schema::hasColumns('users', ['role', 'active']), 'totals' => $warehouse->totals(), 'productCount' => Product::count(), 'cargoCount' => Cargo::whereNotNull('received_at')->count(), 'orderCount' => Order::whereIn('status', ['Pending', 'Picking', 'Ready'])->count(), 'shipmentCount' => Shipment::count(), 'movements' => InventoryMovement::with('batch.product', 'order', 'creator')->latest('id')->limit(10)->get()]);
    }
}
