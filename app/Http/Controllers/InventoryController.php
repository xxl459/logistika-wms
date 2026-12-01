<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StorageLocation;
use App\Services\WarehouseService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request, WarehouseService $warehouse): View
    {
        $request->validate(['search' => 'nullable|string|max:255', 'product_id' => 'nullable|integer|exists:products,id', 'storage_location_id' => 'nullable|integer|exists:storage_locations,id']);
        $query = Batch::with('product', 'storageLocation')->whereHas('cargo', fn ($q) => $q->whereNotNull('received_at'))->withSum(['allocations as reserved_quantity' => fn ($q) => $q->where('status', 'active')], 'quantity')->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->input('product_id')))->when($request->filled('storage_location_id'), fn ($q) => $q->where('storage_location_id', $request->input('storage_location_id')))->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', '%'.$request->input('search').'%')->orWhereHas('product', fn ($q) => $q->where('name', 'like', '%'.$request->input('search').'%')->orWhere('sku', 'like', '%'.$request->input('search').'%'))));
        $batches = $query->orderBy('id')->paginate(15)->withQueryString();

        return view('inventory.index', ['batches' => $batches, 'totals' => $warehouse->totals(), 'products' => Product::orderBy('name')->get(), 'locations' => StorageLocation::orderBy('name')->get(), 'movements' => InventoryMovement::with('batch.product', 'creator', 'order')->latest('id')->paginate(20, ['*'], 'movements_page')->withQueryString()]);
    }
}
