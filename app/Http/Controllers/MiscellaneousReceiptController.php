<?php

namespace App\Http\Controllers;

use App\Http\Requests\MiscellaneousReceiptRequest;
use App\Http\Resources\MiscellaneousReceiptResource;
use App\Models\MiscellaneousReceipt;
use App\Services\MiscellaneousReceiptsService;
use Illuminate\Http\Request;

class MiscellaneousReceiptController extends Controller
{
    public function __construct(
        private readonly MiscellaneousReceiptsService $miscellaneousReceiptsService
    ) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['sometimes', 'integer', 'exists:warehouses,id'],
        ]);

        $warehouseId = isset($validated['warehouse_id'])
            ? (int) $validated['warehouse_id']
            : null;

        $miscellaneousReceipts = $this->miscellaneousReceiptsService
            ->getMiscellaneousReceipts($warehouseId);

        if ($miscellaneousReceipts->isEmpty()) {
            return $this->responseNotFound(
                message: 'No miscellaneous receipts found.'
            );
        }

        return $this->responseSuccess(
            message: 'Miscellaneous Receipts retrieved successfully.',
            data: MiscellaneousReceiptResource::collection(
                $miscellaneousReceipts
            )
        );
    }

    public function store(MiscellaneousReceiptRequest $request)
    {
        $miscellaneousReceipt = $this->miscellaneousReceiptsService
            ->storeMiscellaneousReceipt($request->validated());

        return $this->responseCreated(
            message: 'Miscellaneous Receipt created successfully.',
            data: new MiscellaneousReceiptResource($miscellaneousReceipt)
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

        $miscellaneousReceipt = $this->miscellaneousReceiptsService
            ->findById($id, $warehouseId);

        if (!$miscellaneousReceipt) {
            return $this->responseNotFound(
                message: 'Miscellaneous Receipt not found.'
            );
        }

        return $this->responseSuccess(
            message: 'Miscellaneous Receipt retrieved successfully.',
            data: new MiscellaneousReceiptResource($miscellaneousReceipt)
        );
    }

    public function update(
        MiscellaneousReceiptRequest $request,
        MiscellaneousReceipt $miscellaneousReceipt
    ) {
        $updatedMiscellaneousReceipt = $this->miscellaneousReceiptsService
            ->updateMiscellaneousReceipt(
                $request->validated(),
                $miscellaneousReceipt
            );

        return $this->responseAccepted(
            message: 'Miscellaneous Receipt updated successfully.',
            data: new MiscellaneousReceiptResource(
                $updatedMiscellaneousReceipt
            )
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

        $this->miscellaneousReceiptsService
            ->deleteMiscellaneousReceipt($id, $warehouseId);

        return $this->responseAccepted(
            message: 'Miscellaneous Receipt status updated successfully.'
        );
    }
}
