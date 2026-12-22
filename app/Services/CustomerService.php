<?php

namespace App\Services;

use App\Models\Customer;

class CustomerService
{
    public function __construct(private readonly Customer $customer) {}

    public function getCustomers($warehouseId = null)
    {
        return $this->customer->query()
            ->orderBy('updated_at', 'desc')
            ->useFilters()->dynamicPaginate();
    }

    public function storeCustomer(array $data): Customer
    {
        return $this->customer->create($data);
    }

    public function findById(int $id): ?Customer
    {
        return $this->customer->find($id);
    }

    public function updateCustomer(array $data, Customer $customer): Customer {
        $customer->update($data);
        return $customer;
    }

    public function destroyCustomer(int $id): void
    {
        $customer = $this->customer->withTrashed()->find($id);
        if ($customer->trashed()) {
            $customer->restore();
        } else {
            $customer->delete();
        }
    }
}
