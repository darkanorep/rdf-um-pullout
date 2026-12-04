<?php

namespace App\Http\Controllers;

use App\Models\BondedWarehouse;
use App\Models\Warehouse;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TransferController extends Controller
{
    public function __construct(
        private readonly TransferService $transfers
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = validator($request->query(), [
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'status' => ['nullable', 'in:pending,accepted,rejected'],
            'direction' => ['nullable', 'in:all,incoming,outgoing'],
        ])->validate();

        $warehouse = $this->resolveUserWarehouse(
            $request,
            (int) $filters['warehouse_id']
        );

        $results = $this->transfers->listForWarehouse(
            $warehouse,
            $filters['status'] ?? null,
            $filters['direction'] ?? 'all',
        );

        if ($results->isEmpty()) {
            return response()->json([
                'status' => 404,
                'message' => 'No transfers found.',
            ], 404);
        }

        return response()->json(array_merge(
            [
                'status' => 200,
                'message' => 'Transfers retrieved successfully.',
            ],
            $results->toArray(),
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_id' => [
                'sometimes',
                'integer',
                'exists:warehouses,id',
            ],
            'transferred_to' => [
                'required',
                'integer',
                'exists:warehouses,id',
            ],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_id' => [
                'required',
                'integer',
                'distinct',
                'exists:inventories,id',
            ],
            'items.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,3',
            ],
        ]);

        $senderWarehouse = $this->resolveUserWarehouse(
            $request,
            isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : null
        );

        $transferRequest = $this->transfers->requestTransfer(
            $senderWarehouse,
            (int) $data['transferred_to'],
            $data['items'],
            $data['remarks'] ?? null,
        );

        return response()->json(['data' => $transferRequest], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $data = validator($request->query(), [
            'warehouse_id' => [
                'required',
                'integer',
                'exists:warehouses,id',
            ],
        ])->validate();

        $warehouse = Warehouse::query()->findOrFail(
            (int) $data['warehouse_id']
        );

        $transfer = $this->transfers->showById($id, $warehouse);

        return $this->responseSuccess(
            'Transfer retrieved successfully.',
            $transfer
        );
    }

    public function accept(
        Request $request,
        BondedWarehouse $bondedWarehouse
    ): JsonResponse {
        $data = $request->validate([
            'warehouse_id' => [
                'sometimes',
                'integer',
                'exists:warehouses,id',
            ],
        ]);

        $warehouse = $this->resolveUserWarehouse(
            $request,
            isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : null
        );

        $transfer = $this->transfers->accept(
            $bondedWarehouse,
            $warehouse,
            $request->user(),
        );

        return response()->json(['data' => $transfer], 200);
    }

    public function reject(
        Request $request,
        BondedWarehouse $bondedWarehouse
    ): JsonResponse {
        $data = $request->validate([
            'warehouse_id' => [
                'sometimes',
                'integer',
                'exists:warehouses,id',
            ],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $warehouse = $this->resolveUserWarehouse(
            $request,
            isset($data['warehouse_id'])
                ? (int) $data['warehouse_id']
                : null
        );

        $result = $this->transfers->reject(
            $bondedWarehouse,
            $warehouse,
            $request->user(),
            $data['reason'] ?? null,
        );

        return response()->json(['data' => $result], 200);
    }

    private function resolveUserWarehouse(
        Request $request,
        ?int $warehouseId = null
    ): Warehouse {
        if ($warehouseId !== null) {
            return Warehouse::query()->findOrFail($warehouseId);
        }

        return $request->user()
            ->warehouses()
            ->firstOrFail();
    }
}
