<?php

namespace App\Http\Controllers;

use App\Http\Requests\CargoRequest;
use App\Models\Cargo;
use App\Models\Product;
use App\Models\StorageLocation;
use App\Services\WarehouseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CargoController extends Controller
{
    public function index(): View
    {
        return view('cargo.index', ['cargo' => Cargo::withSum('batches', 'received_quantity')->latest('id')->paginate(15)]);
    }

    public function create(): View
    {
        return view('cargo.create', ['products' => Product::orderBy('name')->get(), 'locations' => StorageLocation::orderBy('name')->get()]);
    }

    public function store(CargoRequest $request, WarehouseService $warehouse): RedirectResponse
    {
        $cargo = $warehouse->registerCargo($request->validated(), $request->user());

        return redirect()->route('cargo.show', $cargo)->with('status', 'Cargo registered. Review and confirm receipt to add stock.');
    }

    public function show(Cargo $cargo): View
    {
        $cargo->load('batches.product', 'batches.storageLocation', 'creator');

        return view('cargo.show', compact('cargo'));
    }

    public function receive(Request $request, Cargo $cargo, WarehouseService $warehouse): RedirectResponse
    {
        $warehouse->receive($cargo, $request->user());

        return back()->with('status', 'Cargo received into inventory.');
    }

    public function location(Request $request): RedirectResponse
    {
        StorageLocation::create($request->validate(['name' => 'required|string|max:255|unique:storage_locations']));

        return back()->with('status', 'Storage location created.');
    }
}
