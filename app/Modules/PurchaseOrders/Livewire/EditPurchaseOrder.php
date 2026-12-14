<?php

namespace App\Modules\PurchaseOrders\Livewire;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\WithToasts;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Modules\PurchaseOrders\Requests\StorePurchaseOrderRequest;
use App\Modules\PurchaseOrders\Services\PurchaseOrderService;
use App\Services\Decimal;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

class EditPurchaseOrder extends Component
{
    use WithToasts;

    #[Locked]
    public int $purchaseOrderId;

    public string $supplier_id = '';

    /** @var array<int, array{supplier_item_id: string, quantity: string}> */
    public array $lines = [];

    public string $notes = '';

    public function mount(PurchaseOrder $purchaseOrder): void
    {
        $this->authorize('update', $purchaseOrder);

        abort_unless(
            $purchaseOrder->status === PurchaseOrderStatus::Pending,
            403
        );

        $this->purchaseOrderId = $purchaseOrder->purchase_order_id;
        $this->supplier_id = (string) $purchaseOrder->supplier_id;
        $this->notes = $purchaseOrder->notes ?? '';

        $purchaseOrder->load('items');

        $this->lines = $purchaseOrder->items
            ->map(fn ($item) => [
                'supplier_item_id' => (string) $item->supplier_item_id,
                'quantity' => (string) $item->quantity_ordered,
            ])
            ->values()
            ->all();

        if ($this->lines === []) {
            $this->addLine();
        }
    }

    private function order(): PurchaseOrder
    {
        return PurchaseOrder::query()->findOrFail($this->purchaseOrderId);
    }

    #[Computed]
    public function suppliers(): Collection
    {
        return Supplier::query()
            ->active()
            ->orderBy('supplier_name')
            ->get();
    }

    #[Computed]
    public function supplierItems(): Collection
    {
        if ($this->supplier_id === '') {
            return new Collection;
        }

        return SupplierItem::query()
            ->with('item')
            ->where('supplier_id', (int) $this->supplier_id)
            ->active()
            ->whereHas('item', fn (Builder $query) => $query->where('is_active', true))
            ->get()
            ->sortBy(fn (SupplierItem $item): string => $item->item->item_name)
            ->values();
    }

    public function updatedSupplierId(): void
    {
        $this->resetValidation();
        unset($this->supplierItems);

        $this->lines = [
            ['supplier_item_id' => '', 'quantity' => ''],
        ];
    }

    public function addLine(): void
    {
        $this->lines[] = [
            'supplier_item_id' => '',
            'quantity' => '',
        ];
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);

        if ($this->lines === []) {
            $this->addLine();
        }
    }

    private function quote(PurchaseOrderService $orders): array
    {
        $supplier = $this->supplier_id !== ''
            ? Supplier::query()->find((int) $this->supplier_id)
            : null;

        if ($supplier === null) {
            return ['lines' => [], 'total' => '0.00'];
        }

        return $orders->quote(
            $supplier,
            array_values(array_filter(
                $this->lines,
                fn (array $line): bool => $line['supplier_item_id'] !== ''
            ))
        );
    }

    public function save(PurchaseOrderService $orders): void
    {
        $purchaseOrder = $this->order();

        $this->authorize('update', $purchaseOrder);

        $this->lines = array_values(array_filter(
            $this->lines,
            fn (array $line): bool =>
                $line['supplier_item_id'] !== '' || $line['quantity'] !== ''
        ));

        foreach ($this->lines as $index => $line) {
            $this->lines[$index]['quantity'] = str_replace(
                ',',
                '',
                trim((string) $line['quantity'])
            );
        }

        $data = $this->validate(
            StorePurchaseOrderRequest::rulesFor(
                $this->supplier_id !== '' ? (int) $this->supplier_id : null
            ),
            StorePurchaseOrderRequest::messageList(),
            StorePurchaseOrderRequest::attributeNames(),
        );

        try {
            $order = $orders->updatePending(
                $purchaseOrder,
                Supplier::query()->findOrFail((int) $data['supplier_id']),
                array_map(
                    fn (array $line): array => [
                        'supplier_item_id' => (int) $line['supplier_item_id'],
                        'quantity' => $line['quantity'],
                    ],
                    $data['lines']
                ),
                $data['notes'] ?? null,
                auth()->user(),
            );
        } catch (BusinessRuleException $exception) {
            $this->addError('lines', $exception->getMessage());
            $this->toast($exception->getMessage(), 'error');

            return;
        }

        $this->flashToast(
            "{$order->reference()} updated successfully. Status: PENDING approval."
        );

        $this->redirectRoute('purchase-orders.show', $order);
    }

    public function render(): View
    {
        $quote = $this->quote(app(PurchaseOrderService::class));
        $quotedLines = collect($quote['lines'])->keyBy('supplier_item_id');

        return view('purchase-orders::livewire.edit-purchase-order', [
            'quote' => $quote,
            'quotedLines' => $quotedLines,
        ]);
    }
}
