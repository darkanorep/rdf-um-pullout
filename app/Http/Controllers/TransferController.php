<?php

namespace App\Http\Controllers;

use App\Models\BondedWarehouse;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TransferController extends Controller
{
    public function __construct(private readonly TransferService $transfers) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,accepted,rejected'],
            'direction' => ['nullable', 'in:all,incoming,outgoing'],
        ]);

        $warehouse = $request->user()->warehouses()->firstOrFail();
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

        $response = [
            'status' => 200,
            'message' => 'Transfers retrieved successfully.',
        ];

        if ($results instanceof LengthAwarePaginator) {
            return response()->json(array_merge($response, $results->toArray()));
        }

        return response()->json(array_merge($response, ['data' => $results]));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'transferred_to' => ['required', 'integer', 'exists:warehouses,id'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_id' => ['required', 'integer', 'distinct', 'exists:inventories,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ]);

        $senderWarehouse = $request->user()->warehouses()->firstOrFail();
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
        $warehouse = $request->user()->warehouses()->firstOrFail();
        $transfer = $this->transfers->showById($id, $warehouse);

        return $this->responseSuccess('Transfer retrieved successfully.', $transfer);
    }

    public function accept(Request $request, BondedWarehouse $bondedWarehouse): JsonResponse
    {
        $warehouse = $request->user()->warehouses()->firstOrFail();
        $transfer = $this->transfers->accept(
            $bondedWarehouse,
            $warehouse,
            $request->user(),
        );

        return response()->json(['data' => $transfer], 200);
    }

    public function reject(Request $request, BondedWarehouse $bondedWarehouse): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $warehouse = $request->user()->warehouses()->firstOrFail();
        $result = $this->transfers->reject(
            $bondedWarehouse,
            $warehouse,
            $request->user(),
            $data['reason'] ?? null,
        );

        return response()->json(['data' => $result], 200);
    }
}
