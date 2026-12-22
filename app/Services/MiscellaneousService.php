<?php

namespace App\Services;

use App\Models\Inventory;
use App\Models\Miscellaneous;
use App\Models\MiscellaneousIssue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MiscellaneousService
{
    public function __construct(private readonly Miscellaneous $miscellaneous) {}

    public function getMiscellaneous(?int $warehouseId = null)
    {
        $query = $this->miscellaneous->query()
            ->with(['miscellaneousIssue']);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query
            ->orderBy('updated_at', 'desc')
            ->useFilters()
            ->dynamicPaginate();
    }

    public function storeMiscellaneous(array $data): Miscellaneous
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction(function () use ($data): Miscellaneous {
                    $user = auth()->user();

                    $warehouseId = isset($data['warehouse_id'])
                        ? (int) $data['warehouse_id']
                        : $this->warehouseId();

                    // Only allow the user to issue stock from an assigned warehouse.
//                    $canUseWarehouse = $user?->warehouses()
//                        ->whereKey($warehouseId)
//                        ->exists();
//
//                    if (!$canUseWarehouse) {
//                        throw new \Illuminate\Auth\Access\AuthorizationException(
//                            'You are not allowed to issue stock from this warehouse.'
//                        );
//                    }

                    $miscellaneous = $this->miscellaneous->create(
                        array_merge(
                            Arr::except($data, [
                                'miscellaneous_issue',
                                'warehouse_id',
                            ]),
                            ['warehouse_id' => $warehouseId]
                        )
                    );

                    $lines = array_map(
                        static fn (array $line): array => Arr::except(
                            $line,
                            ['id', 'user_id', 'warehouse_id']
                        ),
                        $data['miscellaneous_issue'],
                    );

                    foreach ($lines as $line) {
                        $quantity = $line['quantity'];

                        $inventory = Inventory::query()
                            ->whereKey($line['inventory_id'])
                            ->whereHas(
                                'stock',
                                fn ($query) => $query->where(
                                    'warehouse_id',
                                    $warehouseId
                                )
                            )
                            ->lockForUpdate()
                            ->firstOrFail();

                        $updated = Inventory::query()
                            ->whereKey($inventory->getKey())
                            ->where('quantity_on_hand', '>=', $quantity)
                            ->decrement('quantity_on_hand', $quantity);

                        if ($updated !== 1) {
                            throw ValidationException::withMessages([
                                'miscellaneous_issue' =>
                                    "Insufficient quantity for inventory {$inventory->getKey()}.",
                            ]);
                        }
                    }

                    $miscellaneous->miscellaneousIssue()->createMany($lines);

                    return $miscellaneous->load('miscellaneousIssue');
                });
            } catch (QueryException $exception) {
                if ($attempt === 3) {
                    throw $exception;
                }
            }
        }

        throw new \LogicException('Unable to create miscellaneous issue.');
    }

    public function findById(
        int $id,
        ?int $warehouseId = null
    ): ?Miscellaneous {
        $query = $this->miscellaneous->query()
            ->with(['miscellaneousIssue']);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return $query->find($id);
    }

    public function updateMiscellaneous(
        array $data,
        Miscellaneous $miscellaneous
    ): Miscellaneous {
        return DB::transaction(function () use (
            $data,
            $miscellaneous
        ): Miscellaneous {
            $warehouseId = isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : (int) $miscellaneous->warehouse_id;

//            $canUseWarehouse = auth()->user()?->warehouses()
//                ->whereKey($warehouseId)
//                ->exists();
//
//            if (!$canUseWarehouse) {
//                throw new \Illuminate\Auth\Access\AuthorizationException(
//                    'You are not allowed to update an issue for this warehouse.'
//                );
//            }

            $issue = $this->miscellaneous->query()
                ->whereKey($miscellaneous->getKey())
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->firstOrFail();

            $issue->update(
                array_merge(
                    Arr::except($data, [
                        'miscellaneous_issue',
                        'warehouse_id',
                    ]),
                    ['warehouse_id' => $warehouseId]
                )
            );

            if (array_key_exists('miscellaneous_issue', $data)) {
                $this->syncInventories(
                    $issue,
                    $data['miscellaneous_issue']
                );
            }

            return $issue->load('miscellaneousIssue');
        });
    }

    private function syncInventories(Miscellaneous $issue, array $lines): void
    {
        $existing = $issue->miscellaneousIssue()
            ->get()
            ->keyBy('id');

        $keepIds = [];

        foreach ($lines as $line) {
            $id = $line['id'] ?? null;

            if ($id === null) {
                // The parent relationship sets the foreign key; ownership is the parent warehouse.
                $keepIds[] = $issue->miscellaneousIssue()
                    ->create(Arr::except($line, ['user_id', 'warehouse_id']))
                    ->id;

                continue;
            }

            $detail = $existing->get($id)
                ?? throw (new ModelNotFoundException)
                    ->setModel(MiscellaneousIssue::class, [$id]);

            $detail->update(Arr::except($line, ['id', 'user_id', 'warehouse_id']));
            $keepIds[] = $detail->id;
        }

        $issue->miscellaneousIssue()
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    public function deleteMiscellaneousReceipt(int $id): void
    {
        $issue = $this->miscellaneous->withTrashed()
            ->where('warehouse_id', $this->warehouseId())
            ->findOrFail($id);

        if ($issue->trashed()) {
            $issue->restore();
        } else {
            $issue->delete();
        }
    }

    private function warehouseId(): int
    {
        return (int) auth()->user()->warehouses()->firstOrFail()->getKey();
    }
}
