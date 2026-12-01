<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['search' => 'nullable|string|max:255']);
        $products = Product::when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->input('search').'%')->orWhere('sku', 'like', '%'.$request->input('search').'%')))->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return view('products.index', compact('products'));
    }

    public function create(): View
    {
        return view('products.form', ['product' => new Product]);
    }

    public function show(Product $product): View
    {
        return view('products.show', compact('product'));
    }

    public function edit(Product $product): View
    {
        return view('products.form', compact('product'));
    }

    private function data(Request $request, ?Product $product = null): array
    {
        return $request->validate(['sku' => ['required', 'string', 'max:255', Rule::unique('products')->ignore($product)], 'name' => 'required|string|max:255', 'description' => 'nullable|string|max:10000']);
    }

    public function store(Request $request): RedirectResponse
    {
        $product = Product::create($this->data($request));

        return redirect()->route('products.show', $product)->with('status', 'Product created.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($this->data($request, $product));

        return redirect()->route('products.show', $product)->with('status', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        DB::transaction(function () use ($product): void {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            if ($product->batches()->exists() || $product->orderItems()->exists()) {
                throw ValidationException::withMessages(['product' => 'Products with historical cargo or order references cannot be deleted.']);
            } $product->delete();
        });

        return redirect()->route('products.index')->with('status', 'Product deleted.');
    }
}
