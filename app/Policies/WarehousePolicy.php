<?php

namespace App\Policies;

use App\Models\InspectionChecklist;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;

class WarehousePolicy
{
    public function access(User $user, string $area, ?object $record = null): bool
    {
        if (! $user->active) {
            return false;
        }
        if ($user->role === 'administrator') {
            return true;
        }
        if ($user->role === 'inspector') {
            if ($area === 'inspection-edit') {
                return $record instanceof InspectionChecklist && $record->user_id === $user->id;
            }

            return in_array($area, ['warehouse', 'view', 'inspect', 'dashboard']);
        }

        return $user->role === 'store' && $user->store_id && in_array($area, ['orders', 'shipments', 'delivery', 'dashboard']) && (! $record || (($record instanceof Order || $record instanceof Shipment) && $record->store_id == $user->store_id));
    }
}
