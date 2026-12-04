<?php

namespace App\Http\Controllers;

use App\Exports\StockHistoryExport;
use App\Exports\StockWarehouseHistoryExport;
use App\Http\Requests\StockRequest;
use App\Http\Resources\StockResource;
use App\Models\Stock;
use App\Services\StockHistorySummaryService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;

class StockController extends Controller
{
    public function __construct(
        private readonly StockService $stockService,
        private readonly StockHistorySummaryService $stockHistorySummaryService
    ) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
        ]);

        $warehouseId = isset($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : null;

        $stocks = $this->stockService->getStock($warehouseId);

        if ($stocks->isEmpty()) {
            return $this->responseNotFound(message: 'No stocks found.');
        }

        return $stocks instanceof LengthAwarePaginator
            ? $stocks->through(fn ($item) => new StockResource($item))
            : $this->responseSuccess(
                'Stocks retrieved successfully.',
                StockResource::collection($stocks)
            );
    }

    public function store(StockRequest $request) {
        $data = $request->validated();
        $stock = $this->stockService->storeStock($data);

        return $this->responseCreated(
            message: 'Stock created successfully.',
            data: new StockResource($stock)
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

        $stock = $this->stockService->findById($id, $warehouseId);

        if (!$stock) {
            return $this->responseNotFound(message: 'Stock not found.');
        }

        return $this->responseSuccess(
            message: 'Stock retrieved successfully.',
            data: new StockResource($stock)
        );
    }

    public function update(StockRequest $request, Stock $stock)
    {
        $data = $request->validated();

        $updatedRole = $this->stockService->updateStock($data, $stock);

        return $this->responseAccepted(
            message: 'Stock updated successfully.',
            data: new StockResource($updatedRole)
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

        $this->stockService->destroyStock($id, $warehouseId);

        return $this->responseAccepted(
            message: 'Stock status updated successfully.'
        );
    }

    public function getStockOnHand(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
        ]);

        $warehouseId = isset($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : null;

        $stockOnHand = $this->stockService->getStockOnHand($warehouseId);

        if ($stockOnHand->isEmpty()) {
            return $this->responseNotFound(
                message: 'No stock on hand found.'
            );
        }

        return $this->responseSuccess(
            message: 'Stock on hand retrieved successfully.',
            data: $stockOnHand
        );
    }

    public function getWarehouseStockOnHand(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ]);

        $stockOnHand = $this->stockService->getStockOnHandByWarehouse(
            (int) $validated['warehouse_id']
        );

        if ($stockOnHand['items']->isEmpty()) {
            return $this->responseNotFound(
                message: 'No stock on hand found for the specified warehouse.'
            );
        }

        return $this->responseSuccess(
            message: 'Stock on hand for the specified warehouse retrieved successfully.',
            data: $stockOnHand
        );
    }

    public function stockOnHandWarehouseSummary(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ]);

        $summary = $this->stockHistorySummaryService
            ->getStockOnHandSummaryForAllWarehouses(
                (int) $validated['warehouse_id'],
                data_get($validated, 'per_page'),
                $request->boolean('include_history'),
            );

        if ($summary->isEmpty()) {
            return $this->responseNotFound(
                message: 'No warehouse stock summary found.'
            );
        }

        return response()->json(array_merge(
            [
                'status' => 200,
                'message' => 'Warehouse stock summary retrieved successfully.',
            ],
            $summary->toArray(),
        ));
    }

    public function stockOnHandSummary(Request $request)
    {
        $summary = $this->stockHistorySummaryService
            ->getStockOnHandSummary($request->boolean('include_history'));

        if ($summary->isEmpty()) {
            return $this->responseNotFound(
                message: 'No stock on hand summary found.'
            );
        }

        return response()->json(array_merge(
            [
                'status' => 200,
                'message' => 'Stock on hand summary retrieved successfully.',
            ],
            $summary->toArray(),
        ));
    }

    public function exportStockHistory(Request $request)
    {
        return Excel::download(
            new StockHistoryExport((int) $request->user()->id),
            'stock-history.xlsx'
        );
    }

    public function exportStockWarehouseSummary(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ]);

        return Excel::download(
            new StockWarehouseHistoryExport((int) $validated['warehouse_id']),
            'warehouse-stock-summary.xlsx'
        );
    }

    public function truncate()
    {
        $this->stockService->truncateStocks();

        return $this->responseAccepted(
            message: 'Stocks truncated successfully.'
        );
    }
}
