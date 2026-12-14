<?php

namespace App\Modules\PurchaseOrders\Policies;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        if (! $user->is_active || $purchaseOrder->status !== PurchaseOrderStatus::Pending) {
            return false;
        }

        return $user->isAdmin()
            || $purchaseOrder->created_by === $user->user_id;
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        if (! $user->is_active || $purchaseOrder->status !== PurchaseOrderStatus::Pending) {
            return false;
        }

        return $user->isAdmin()
            || $purchaseOrder->created_by === $user->user_id;
    }

    public function approve(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function markOrdered(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->is_active && $user->isAdmin();
    }

    public function receive(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->is_active;
    }

    public function cancel(User $user, PurchaseOrder $purchaseOrder): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $purchaseOrder->created_by === $user->user_id
            && $purchaseOrder->status === PurchaseOrderStatus::Pending;
    }
}
