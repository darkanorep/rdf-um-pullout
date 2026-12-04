<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoveOrderRequest;
use App\Http\Resources\MoveOrderResource;
use App\Models\MoveOrder;
use App\Services\MoveOrderService;
use Illuminate\Http\Request;

class MoveOrderController extends Controller
{
    public function __construct(
        private readonly MoveOrderService $moveOrderService
    ) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
        ]);

        $warehouseId = isset($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : null;

        $moveOrders = $this->moveOrderService->getMoveOrders($warehouseId);

        if ($moveOrders->isEmpty()) {
            return $this->responseNotFound(
                message: 'No move orders found.'
            );
        }

        return $this->responseSuccess(
            message: 'Move orders retrieved successfully.',
            data: MoveOrderResource::collection($moveOrders)
        );
    }

    public function store(MoveOrderRequest $request)
    {
        $moveOrder = $this->moveOrderService
            ->storeMoveOrder($request->validated());

        return $this->responseCreated(
            message: 'Move Order created successfully.',
            data: new MoveOrderResource($moveOrder)
        );
    }

    public function show(Request $request, int $id)
    {
        $validated = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
        ]);

        $warehouseId = isset($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : null;

        $moveOrder = $this->moveOrderService->findById($id, $warehouseId);

        if (!$moveOrder) {
            return $this->responseNotFound(
                message: 'Move order not found.'
            );
        }

        return $this->responseSuccess(
            message: 'Move order retrieved successfully.',
            data: new MoveOrderResource($moveOrder)
        );
    }

    public function update(
        MoveOrderRequest $request,
        MoveOrder $moveOrder
    ) {
        $updatedMoveOrder = $this->moveOrderService->updateMoveOrder(
            $request->validated(),
            $moveOrder
        );

        return $this->responseAccepted(
            message: 'Move order updated successfully.',
            data: new MoveOrderResource($updatedMoveOrder)
        );
    }

    public function destroy(Request $request, int $id)
    {
        $validated = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
        ]);

        $warehouseId = isset($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : null;

        $this->moveOrderService->deleteMoveOrder($id, $warehouseId);

        return $this->responseAccepted(
            message: 'Move order status updated successfully.'
        );
    }
}
