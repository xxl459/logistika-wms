<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\WarehouseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DispatchController extends Controller
{
    public function index(): View
    {
        return view('dispatch.index', ['orders' => Order::with('store', 'items.product', 'items.allocations.batch')->where('status', 'Ready')->latest('id')->paginate(15, ['*'], 'ready_page'), 'shipments' => Shipment::with('order.store', 'creator')->latest('id')->paginate(15)]);
    }

    public function store(Request $request, Order $order, WarehouseService $warehouse): RedirectResponse
    {
        $warehouse->dispatch($order, $request->user());

        return redirect()->route('orders.show', $order)->with('status', 'Shipment dispatched.');
    }
}
