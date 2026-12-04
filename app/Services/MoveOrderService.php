<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\MoveInventory;
use App\Models\MoveOrder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MoveOrderService
{
    private $wareHouseID;

    public function __construct(
        private readonly MoveOrder $moveOrder
    ) {
        $this->wareHouseID = auth()->user()?->warehouses()->first()?->id;
    }

    public function getMoveOrders(?int $warehouseId = null)
    {
        $query = $this->moveOrder->query()
            ->with('moveInventory');

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query
            ->orderByDesc('updated_at')
            ->useFilters()
            ->dynamicPaginate();
    }

    public function storeMoveOrder(array $data): MoveOrder
    {
        return DB::transaction(function () use ($data): MoveOrder {
            $warehouseId = isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : $this->defaultWarehouseId();

            $moveOrder = $this->moveOrder->create(
                array_merge(
                    Arr::except($data, [
                        'move_inventory',
                        'warehouse_id',
                    ]),
                    ['warehouse_id' => $warehouseId]
                )
            );

            $this->allocateInventory(
                $moveOrder,
                $data['move_inventory']
            );

            return $moveOrder->load('moveInventory');
        }, 3);
    }

    public function findById(
        int $id,
        ?int $warehouseId = null
    ): ?MoveOrder {
        $query = $this->moveOrder->query()
            ->with('moveInventory');

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query->find($id);
    }

    public function updateMoveOrder(
        array $data,
        MoveOrder $moveOrder
    ): MoveOrder {
        return DB::transaction(function () use (
            $data,
            $moveOrder
        ): MoveOrder {
            $lockedMoveOrder = $this->moveOrder
                ->whereKey($moveOrder->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $warehouseId = isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : (int) $lockedMoveOrder->warehouse_id;

            $lockedMoveOrder->update(
                array_merge(
                    Arr::except($data, [
                        'move_inventory',
                        'warehouse_id',
                    ]),
                    ['warehouse_id' => $warehouseId]
                )
            );

            if (array_key_exists('move_inventory', $data)) {
                $lockedMoveOrder->moveInventory()->delete();

                $this->allocateInventory(
                    $lockedMoveOrder,
                    $data['move_inventory']
                );
            }

            return $lockedMoveOrder->load('moveInventory');
        }, 3);
    }

    public function deleteMoveOrder(
        int $id,
        ?int $warehouseId = null
    ): void {
        DB::transaction(function () use ($id, $warehouseId): void {
            $query = $this->moveOrder
                ->withTrashed()
                ->whereKey($id);

            if ($warehouseId !== null) {
                $query->where('warehouse_id', $warehouseId);
            }

            $moveOrder = $query
                ->lockForUpdate()
                ->firstOrFail();

            $moveInventory = $moveOrder
                ->moveInventory()
                ->withTrashed();

            if ($moveOrder->trashed()) {
                $moveInventory->restore();
                $moveOrder->restore();

                return;
            }

            $moveInventory->delete();
            $moveOrder->delete();
        });
    }

    /**
     * Allocate requested quantities across batches,
     * newest received batch first.
     *
     * Zero available stock is allowed. Positive but insufficient stock
     * raises a validation error.
     *
     * @param array<int, array{item_id: int, quantity: int|float|string}> $lines
     */
    private function allocateInventory(
        MoveOrder $moveOrder,
        array $lines
    ): void {
        foreach ($lines as $index => $line) {
            $quantityRequested = round((float) $line['quantity'], 3);

            $inventories = Inventory::query()
                ->join('stocks', 'stocks.id', '=', 'inventories.stock_id')
                ->where('stocks.warehouse_id', $moveOrder->warehouse_id)
                ->where('inventories.item_id', $line['item_id'])
                ->whereNull('stocks.deleted_at')
                ->orderByDesc('stocks.received_date')
                ->orderByDesc('inventories.id')
                ->select('inventories.*')
                ->lockForUpdate()
                ->get();

            $availableByInventory = [];
            $totalAvailable = 0.0;

            foreach ($inventories as $inventory) {
                $alreadyMoved = (float) MoveInventory::query()
                    ->where('inventory_id', $inventory->id)
                    ->whereNull('deleted_at')
                    ->sum('quantity');

                $available = round(
                    (float) $inventory->actual_received - $alreadyMoved,
                    3
                );

                if ($available <= 0) {
                    continue;
                }

                $availableByInventory[] = [$inventory, $available];
                $totalAvailable = round(
                    $totalAvailable + $available,
                    3
                );
            }

            if (
                $totalAvailable > 0
                && $totalAvailable < $quantityRequested
            ) {
                throw ValidationException::withMessages([
                    "move_inventory.{$index}.quantity" =>
                        'The requested quantity exceeds the available stock for this item.',
                ]);
            }

            if ($totalAvailable <= 0) {
                continue;
            }

            $quantityLeft = $quantityRequested;

            foreach ($availableByInventory as [$inventory, $available]) {
                $allocated = round(
                    min($available, $quantityLeft),
                    3
                );

                $moveOrder->moveInventory()->create([
                    'inventory_id' => $inventory->id,
                    'quantity' => $allocated,
                ]);

                $quantityLeft = round(
                    $quantityLeft - $allocated,
                    3
                );

                if ($quantityLeft <= 0) {
                    break;
                }
            }
        }
    }

    private function defaultWarehouseId(): int
    {
        if ($this->wareHouseID === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'A warehouse is required.',
            ]);
        }

        return (int) $this->wareHouseID;
    }
}
