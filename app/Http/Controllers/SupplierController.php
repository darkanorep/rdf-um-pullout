<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use App\Services\SupplierService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class SupplierController extends Controller
{
    public function __construct(private readonly SupplierService $supplierService) {}

    public function index(Request $request)
    {
        $suppliers = $this->supplierService->getSuppliers();

        if ($suppliers->isEmpty()) {
            return $this->responseNotFound(message: 'No suppliers found.');
        }

        return $suppliers instanceof LengthAwarePaginator
            ? $suppliers->through(fn($supplier) => new SupplierResource($supplier))
            : $this->responseSuccess('Customers retrieved successfully.', SupplierResource::collection($customers));
    }

    public function store(SupplierRequest $request) {
        $data = $request->validated();
        $supplier = $this->supplierService->storeSuppliier($data);

        return $this->responseCreated(
            message: 'Supplier successfully.',
            data: new SupplierResource($supplier)
        );
    }

    public function show(int $id)
    {
        $supplier = $this->supplierService->findById($id);

        if (! $supplier) {
            return $this->responseNotFound(message: 'Supplier not found.');
        }

        return $this->responseSuccess(
            message: 'Supplier retrieved successfully.',
            data: new SupplierResource($supplier)
        );
    }

    public function update(SupplierRequest $request, Supplier $supplier)
    {
        $data = $request->validated();

        $updatedSupplier= $this->supplierService->updateSupplier($data, $supplier);

        return $this->responseAccepted(
            message: 'Supplier updated successfully.',
            data: new SupplierResource($updatedSupplier)
        );
    }

    public function destroy(int $id)
    {
        $this->supplierService->destroySupplier($id);

        return $this->responseAccepted(
            message: 'Supplier status updated successfully.'
        );
    }
}
