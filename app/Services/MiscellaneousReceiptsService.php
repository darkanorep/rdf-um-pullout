<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\MiscellaneousInventory;
use App\Models\MiscellaneousReceipt;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MiscellaneousReceiptsService
{
    public function __construct(private readonly MiscellaneousReceipt $miscellaneousReceipt) {}

    public function getMiscellaneousReceipts()
    {
        return $this->miscellaneousReceipt->query()
            ->with(['miscellaneousInventory'])
            ->where('warehouse_id', $this->warehouseId())
            ->orderBy('updated_at', 'desc')
            ->useFilters()
            ->dynamicPaginate();
    }

    public function storeMiscellaneousReceipt(array $data): MiscellaneousReceipt
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction(function () use ($data): MiscellaneousReceipt {
                    $warehouseId = $this->warehouseId();
                    $receipt = $this->miscellaneousReceipt->create(
                        array_merge(
                            Arr::except($data, 'miscellaneous_inventory'),
                            ['warehouse_id' => $warehouseId]
                        )
                    );

                    $lines = $data['miscellaneous_inventory'];
                    $receipt->miscellaneousInventory()->createMany($lines);

                    foreach ($lines as $line) {
                        $quantity = $line['quantity'];

                        $inventory = Inventory::query()
                            ->where('item_id', $line['item_id'])
                            ->where('uom_id', $line['uom_id'])
                            // The warehouse is stored on stocks, which owns the inventory rows.
                            ->whereHas('stock', fn ($query) =>
                            $query->where('warehouse_id', $warehouseId)
                            )
                            ->lockForUpdate()
                            ->first();

                        if (! $inventory) {
                            throw ValidationException::withMessages([
                                'miscellaneous_inventory' =>
                                    "No existing inventory row found for item {$line['item_id']} in this warehouse.",
                            ]);
                        }

                        $inventory->increment('quantity_on_hand', $quantity);
                    }

                    return $receipt->load('miscellaneousInventory');
                });
            } catch (QueryException $exception) {
                if ($attempt === 3) {
                    throw $exception;
                }
            }
        }

        throw new \LogicException('Unable to create receipt.');
    }

    public function findById(int $id): ?MiscellaneousReceipt
    {
        return $this->miscellaneousReceipt
            ->with(['miscellaneousInventory'])
            ->where('warehouse_id', $this->warehouseId())
            ->find($id);
    }

    public function updateMiscellaneousReceipt(
        array $data,
        MiscellaneousReceipt $miscellaneousReceipt
    ): MiscellaneousReceipt {
        return DB::transaction(function () use ($data, $miscellaneousReceipt): MiscellaneousReceipt {
            $warehouseId = $this->warehouseId();

            // Lock and scope the receipt to the authenticated user's warehouse.
            $receipt = $this->miscellaneousReceipt
                ->whereKey($miscellaneousReceipt->getKey())
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->firstOrFail();

            $receipt->update(
                array_merge(
                    Arr::except($data, 'miscellaneous_inventory'),
                    ['warehouse_id' => $warehouseId]
                )
            );

            if (array_key_exists('miscellaneous_inventory', $data)) {
                $this->syncInventories($receipt, $data['miscellaneous_inventory'], $warehouseId);
            }

            return $receipt->load('miscellaneousInventory');
        });
    }

    private function syncInventories(
        MiscellaneousReceipt $receipt,
        array $lines,
        int $warehouseId,
    ): void {
        $existing = $receipt->miscellaneousInventory()
            ->get()
            ->keyBy('id');

        $keepIds = [];

        foreach ($lines as $line) {
            $id = $line['id'] ?? null;

            if ($id === null) {
                $line['warehouse_id'] = $warehouseId;
                $keepIds[] = $receipt->miscellaneousInventory()->create($line)->id;
                continue;
            }

            $inventory = $existing->get($id)
                ?? throw (new ModelNotFoundException)
                    ->setModel(MiscellaneousInventory::class, [$id]);

            $inventory->update(Arr::except($line, 'id'));
            $keepIds[] = $inventory->id;
        }

        $receipt->miscellaneousInventory()
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    public function deleteMiscellaneousReceipt(int $id): void
    {
        $receipt = $this->miscellaneousReceipt
            ->withTrashed()
            ->where('warehouse_id', $this->warehouseId())
            ->findOrFail($id);

        if ($receipt->trashed()) {
            $receipt->restore();
        } else {
            $receipt->delete();
        }
    }

    private function warehouseId(): int
    {
        return (int) auth()->user()->warehouses()->firstOrFail()->getKey();
    }
}
