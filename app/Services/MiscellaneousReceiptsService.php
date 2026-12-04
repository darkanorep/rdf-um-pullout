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
    public function __construct(
        private readonly MiscellaneousReceipt $miscellaneousReceipt
    ) {}

    public function getMiscellaneousReceipts(?int $warehouseId = null)
    {
        $query = $this->miscellaneousReceipt->query()
            ->with(['miscellaneousInventory']);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query
            ->orderBy('updated_at', 'desc')
            ->useFilters()
            ->dynamicPaginate();
    }

    public function storeMiscellaneousReceipt(
        array $data
    ): MiscellaneousReceipt {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction(function () use ($data): MiscellaneousReceipt {
                    $warehouseId = isset($data['warehouse_id'])
                        ? (int) $data['warehouse_id']
                        : $this->warehouseId();

                    $receipt = $this->miscellaneousReceipt->create(
                        array_merge(
                            Arr::except($data, [
                                'miscellaneous_inventory',
                                'warehouse_id',
                            ]),
                            ['warehouse_id' => $warehouseId]
                        )
                    );

                    // warehouse_id belongs to the receipt, not its relationship rows.
                    $lines = array_map(
                        static fn (array $line): array => Arr::except(
                            $line,
                            ['warehouse_id']
                        ),
                        $data['miscellaneous_inventory']
                    );

                    $receipt->miscellaneousInventory()->createMany($lines);

                    foreach ($lines as $line) {
                        $inventory = Inventory::query()
                            ->where('item_id', $line['item_id'])
                            ->where('uom_id', $line['uom_id'])
                            ->whereHas(
                                'stock',
                                fn ($query) => $query->where(
                                    'warehouse_id',
                                    $warehouseId
                                )
                            )
                            ->lockForUpdate()
                            ->first();

                        if (!$inventory) {
                            throw ValidationException::withMessages([
                                'miscellaneous_inventory' =>
                                    "No existing inventory row found for item {$line['item_id']} in this warehouse.",
                            ]);
                        }

                        $inventory->increment(
                            'quantity_on_hand',
                            $line['quantity']
                        );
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

    public function findById(
        int $id,
        ?int $warehouseId = null
    ): ?MiscellaneousReceipt {
        $query = $this->miscellaneousReceipt->query()
            ->with(['miscellaneousInventory']);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query->find($id);
    }

    public function updateMiscellaneousReceipt(
        array $data,
        MiscellaneousReceipt $miscellaneousReceipt
    ): MiscellaneousReceipt {
        return DB::transaction(function () use (
            $data,
            $miscellaneousReceipt
        ): MiscellaneousReceipt {
            $warehouseId = isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : (int) $miscellaneousReceipt->warehouse_id;

            $receipt = $this->miscellaneousReceipt
                ->whereKey($miscellaneousReceipt->getKey())
                ->where('warehouse_id', $miscellaneousReceipt->warehouse_id)
                ->lockForUpdate()
                ->firstOrFail();

            $receipt->update(
                array_merge(
                    Arr::except($data, [
                        'miscellaneous_inventory',
                        'warehouse_id',
                    ]),
                    ['warehouse_id' => $warehouseId]
                )
            );

            if (array_key_exists('miscellaneous_inventory', $data)) {
                $this->syncInventories(
                    $receipt,
                    $data['miscellaneous_inventory']
                );
            }

            return $receipt->load('miscellaneousInventory');
        });
    }

    private function syncInventories(
        MiscellaneousReceipt $receipt,
        array $lines
    ): void {
        $existing = $receipt->miscellaneousInventory()
            ->get()
            ->keyBy('id');

        $keepIds = [];

        foreach ($lines as $line) {
            $id = $line['id'] ?? null;
            $line = Arr::except($line, ['warehouse_id']);

            if ($id === null) {
                $keepIds[] = $receipt
                    ->miscellaneousInventory()
                    ->create($line)
                    ->id;

                continue;
            }

            $inventory = $existing->get($id)
                ?? throw (new ModelNotFoundException)
                    ->setModel(MiscellaneousInventory::class, [$id]);

            $inventory->update(Arr::except($line, ['id']));
            $keepIds[] = $inventory->id;
        }

        $receipt->miscellaneousInventory()
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    public function deleteMiscellaneousReceipt(
        int $id,
        ?int $warehouseId = null
    ): void {
        $query = $this->miscellaneousReceipt
            ->withTrashed()
            ->whereKey($id);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        $receipt = $query->firstOrFail();

        if ($receipt->trashed()) {
            $receipt->restore();
        } else {
            $receipt->delete();
        }
    }

    private function warehouseId(): int
    {
        return (int) auth()
            ->user()
            ->warehouses()
            ->firstOrFail()
            ->getKey();
    }
}
