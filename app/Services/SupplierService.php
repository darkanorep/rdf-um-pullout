<?php

namespace App\Services;

use App\Models\Supplier;

class SupplierService
{
    public function __construct(private readonly Supplier $supplier) {}

    public function getSuppliers()
    {
        return $this->supplier->query()
            ->orderBy('updated_at', 'desc')
            ->useFilters()->dynamicPaginate();
    }

    public function storeSuppliier(array $data): Supplier
    {
        return $this->supplier->create($data);
    }

    public function findById(int $id): ?Supplier
    {
        return $this->supplier->find($id);
    }

    public function updateSupplier(array $data, Supplier $supplier): Supplier {
        $supplier->update($data);
        return $supplier;
    }

    public function destroySupplier(int $id): void
    {
        $supplier = $this->supplier->withTrashed()->find($id);
        if ($supplier->trashed()) {
            $supplier->restore();
        } else {
            $supplier->delete();
        }
    }
}
