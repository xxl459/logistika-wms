<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderRequest;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Services\WarehouseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['search' => 'nullable|string|max:255', 'status' => 'nullable|in:Pending,Picking,Ready,Dispatched,Cancelled']);
        $orders = Order::with('store', 'creator')->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', '%'.$request->input('search').'%')->orWhereHas('store', fn ($q) => $q->where('name', 'like', '%'.$request->input('search').'%'))))->latest('id')->paginate(15)->withQueryString();

        return view('orders.index', compact('orders'));
    }

    public function create(): View
    {
        return view('orders.form', ['order' => new Order, 'products' => Product::orderBy('name')->get(), 'stores' => Store::orderBy('name')->get()]);
    }

    public function store(OrderRequest $request, WarehouseService $warehouse): RedirectResponse
    {
        $order = $warehouse->saveOrder($request->validated(), $request->user());

        return redirect()->route('orders.show', $order)->with('status', 'Order created.');
    }

    public function edit(Order $order): View
    {
        abort_unless($order->status === 'Pending', 403);
        $order->load('items', 'store');

        return view('orders.form', ['order' => $order, 'products' => Product::orderBy('name')->get(), 'stores' => Store::orderBy('name')->get()]);
    }

    public function update(OrderRequest $request, Order $order, WarehouseService $warehouse): RedirectResponse
    {
        $warehouse->saveOrder($request->validated(), $request->user(), $order);

        return redirect()->route('orders.show', $order)->with('status', 'Order updated.');
    }

    public function show(Order $order): View
    {
        $order->load('store', 'creator', 'picker', 'shipment', 'items.product', 'items.allocations.batch.storageLocation');
        $batches = Batch::with('product', 'storageLocation')->withSum(['allocations as reserved_quantity' => fn ($q) => $q->where('status', 'active')], 'quantity')->where('physical_quantity', '>', 0)->whereIn('product_id', $order->items->pluck('product_id'))->orderBy('id')->get();

        return view('orders.show', compact('order', 'batches'));
    }

    public function reserve(Request $request, Order $order, WarehouseService $warehouse): RedirectResponse
    {
        $data = $request->validate(['allocations' => 'required|array|min:1|max:100', 'allocations.*.order_item_id' => 'required|integer|exists:order_items,id', 'allocations.*.batch_id' => 'required|integer|exists:batches,id', 'allocations.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:99999999999.999', 'regex:/^\d+(?:\.\d{1,3})?$/D']]);
        $warehouse->reserve($order, $data['allocations'], $request->user());

        return back()->with('status', 'Stock reserved.');
    }

    public function ready(Request $request, Order $order, WarehouseService $warehouse): RedirectResponse
    {
        $warehouse->ready($order, $request->user());

        return back()->with('status', 'Picking confirmed. Order is Ready.');
    }

    public function cancel(Request $request, Order $order, WarehouseService $warehouse): RedirectResponse
    {
        $warehouse->cancel($order, $request->user());

        return back()->with('status', 'Order cancelled and reservations released.');
    }

    public function picking(): View
    {
        return view('orders.picking', ['orders' => Order::with('store')->whereIn('status', ['Pending', 'Picking'])->latest('id')->paginate(15)]);
    }
}
