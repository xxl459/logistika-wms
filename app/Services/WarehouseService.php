<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Cargo;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\StockAllocation;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['warehouse' => $message]);
        }
    }

    private function movement(Batch $batch, string $type, string $quantity, User $actor, ?Order $order = null): void
    {
        InventoryMovement::create(['batch_id' => $batch->id, 'order_id' => $order?->id, 'type' => $type, 'quantity' => $quantity, 'created_by' => $actor->id]);
    }

    public function registerCargo(array $data, User $actor): Cargo
    {
        return DB::transaction(function () use ($data, $actor): Cargo {
            $cargo = Cargo::create(['reference' => (string) Str::uuid(), 'supplier_name' => $data['supplier_name'], 'arrival_date' => $data['arrival_date'], 'created_by' => $actor->id, 'pallet_count' => $data['pallet_count'] ?? null, 'drum_count' => $data['drum_count'] ?? null]);
            foreach ($data['items'] as $item) {
                $this->ensure(StockQuantity::grams($item['quantity']) > 0, 'Received quantity must be positive.');
                $cargo->batches()->create(['product_id' => $item['product_id'], 'storage_location_id' => $item['storage_location_id'], 'reference' => $item['reference'], 'received_quantity' => $item['quantity'], 'physical_quantity' => 0]);
            }

            return $cargo;
        }, 3);
    }

    public function receive(Cargo $cargo, User $actor): void
    {
        DB::transaction(function () use ($cargo, $actor): void {
            $cargo = Cargo::whereKey($cargo->id)->lockForUpdate()->firstOrFail();
            $this->ensure(! $cargo->received_at, 'This cargo has already been received.');
            foreach ($cargo->batches()->orderBy('id')->lockForUpdate()->get() as $batch) {
                $batch->update(['physical_quantity' => $batch->received_quantity]);
                $this->movement($batch, 'receiving', $batch->received_quantity, $actor);
            }
            $cargo->update(['received_at' => now()]);
        }, 3);
    }

    public function saveOrder(array $data, User $actor, ?Order $order = null): Order
    {
        return DB::transaction(function () use ($data, $actor, $order): Order {
            if ($order) {
                $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $this->ensure($order->status === 'Pending', 'Only pending orders can be edited.');
                $order->items()->delete();
            }
            $store = Store::firstOrCreate(['name' => $data['store_name']]);
            if (! $order) {
                $order = Order::create(['reference' => (string) Str::uuid(), 'store_id' => $store->id, 'created_by' => $actor->id]);
            } else {
                $order->update(['store_id' => $store->id]);
            }
            foreach ($data['items'] as $item) {
                $this->ensure(StockQuantity::grams($item['quantity']) > 0, 'Order quantity must be positive.');
                $order->items()->create(['product_id' => $item['product_id'], 'quantity' => $item['quantity']]);
            }

            return $order;
        }, 3);
    }

    public function reserve(Order $order, array $rows, User $actor): void
    {
        DB::transaction(function () use ($order, $rows, $actor): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensure(in_array($order->status, ['Pending', 'Picking']), 'Only pending or picking orders accept reservations.');
            $items = $order->items()->get()->keyBy('id');
            $batches = Batch::whereIn('id', array_column($rows, 'batch_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($rows as $row) {
                $item = $items->get($row['order_item_id']);
                $batch = $batches->get($row['batch_id']);
                $this->ensure($item && $batch && $item->product_id === $batch->product_id, 'Select a batch matching an item on this order.');
                $quantity = StockQuantity::grams($row['quantity']);
                $this->ensure($quantity > 0, 'Reservation quantity must be positive.');
                $allocated = $item->allocations()->where('status', 'active')->lockForUpdate()->get()->sum(fn ($allocation) => StockQuantity::grams($allocation->quantity));
                $reserved = $batch->allocations()->where('status', 'active')->lockForUpdate()->get()->sum(fn ($allocation) => StockQuantity::grams($allocation->quantity));
                $this->ensure($allocated + $quantity <= StockQuantity::grams($item->quantity), 'Allocation exceeds the ordered quantity.');
                $this->ensure($quantity <= StockQuantity::grams($batch->physical_quantity) - $reserved, 'Insufficient available inventory.');
                $item->allocations()->create(['batch_id' => $batch->id, 'quantity' => $row['quantity'], 'created_by' => $actor->id]);
                $this->movement($batch, 'reservation', $row['quantity'], $actor, $order);
            }
            $order->update(['status' => 'Picking']);
        }, 3);
    }

    private function verifyComplete(Order $order): void
    {
        $this->ensure($order->items()->exists(), 'The order has no items.');
        foreach ($order->items()->get() as $item) {
            $total = $item->allocations()->where('status', 'active')->get()->sum(fn ($allocation) => StockQuantity::grams($allocation->quantity));
            $this->ensure($total === StockQuantity::grams($item->quantity), 'Allocate every ordered quantity before confirming picking.');
        }
    }

    public function ready(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensure($order->status === 'Picking', 'Only picking orders can become Ready.');
            $this->verifyComplete($order);
            $order->update(['status' => 'Ready', 'picked_by' => $actor->id, 'picked_at' => now()]);
        }, 3);
    }

    public function cancel(Order $order, User $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensure(! in_array($order->status, ['Dispatched', 'Cancelled']), 'This order cannot be cancelled.');
            $allocations = StockAllocation::whereIn('order_item_id', $order->items()->select('id'))->where('status', 'active')->get();
            $batches = Batch::whereIn('id', $allocations->pluck('batch_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($allocations as $allocation) {
                $allocation->update(['status' => 'released']);
                $this->movement($batches[$allocation->batch_id], 'release', $allocation->quantity, $actor, $order);
            }
            $order->update(['status' => 'Cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now()]);
        }, 3);
    }

    public function dispatch(Order $order, User $actor): Shipment
    {
        return DB::transaction(function () use ($order, $actor): Shipment {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensure($order->status === 'Ready', 'Only Ready orders can be dispatched.');
            $this->verifyComplete($order);
            $allocations = StockAllocation::whereIn('order_item_id', $order->items()->select('id'))->where('status', 'active')->get();
            $batches = Batch::whereIn('id', $allocations->pluck('batch_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $total = 0;
            foreach ($allocations as $allocation) {
                $batch = $batches[$allocation->batch_id];
                $quantity = StockQuantity::grams($allocation->quantity);
                $reserved = $batch->allocations()->where('status', 'active')->lockForUpdate()->get()->sum(fn ($allocation) => StockQuantity::grams($allocation->quantity));
                $this->ensure(StockQuantity::grams($batch->physical_quantity) >= $reserved, 'Physical stock cannot cover active reservations.');
                $this->ensure($batch->product_id === $allocation->orderItem->product_id, 'Allocation product mismatch.');
                $batch->update(['physical_quantity' => StockQuantity::kg(StockQuantity::grams($batch->physical_quantity) - $quantity)]);
                $allocation->update(['status' => 'fulfilled']);
                $this->movement($batch, 'dispatch', $allocation->quantity, $actor, $order);
                $total += $quantity;
            }
            $shipment = Shipment::create(['reference' => (string) Str::uuid(), 'order_id' => $order->id, 'quantity' => StockQuantity::kg($total), 'created_by' => $actor->id, 'dispatched_at' => now()]);
            $order->update(['status' => 'Dispatched']);

            return $shipment;
        }, 3);
    }

    public function totals(): array
    {
        return DB::transaction(function (): array {
            $physical = StockQuantity::grams((string) Batch::sum('physical_quantity'));
            $reserved = StockQuantity::grams((string) StockAllocation::where('status', 'active')->sum('quantity'));

            return ['physical' => StockQuantity::kg($physical), 'reserved' => StockQuantity::kg($reserved), 'available' => StockQuantity::kg($physical - $reserved), 'dispatched' => Shipment::sum('quantity')];
        });
    }
}
