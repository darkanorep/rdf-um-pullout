<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customerService) {}

    public function index(Request $request)
    {
        $customers = $this->customerService->getCustomers();

        if ($customers->isEmpty()) {
            return $this->responseNotFound(message: 'No customers found.');
        }

        return $customers instanceof LengthAwarePaginator
            ? $customers->through(fn($customer) => new CustomerResource($customer))
            : $this->responseSuccess('Customers retrieved successfully.', CustomerResource::collection($customers));
    }

    public function store(CustomerRequest $request) {
        $data = $request->validated();
        $customer = $this->customerService->storeCustomer($data);

        return $this->responseCreated(
            message: 'Customer successfully.',
            data: new CustomerResource($customer)
        );
    }

    public function show(int $id)
    {
        $customer = $this->customerService->findById($id);

        if (! $customer) {
            return $this->responseNotFound(message: 'Customer not found.');
        }

        return $this->responseSuccess(
            message: 'Customer retrieved successfully.',
            data: new CustomerResource($customer)
        );
    }

    public function update(CustomerRequest $request, Customer $customer)
    {
        $data = $request->validated();

        $updatedCustomer= $this->customerService->updateCustomer($data, $customer);

        return $this->responseAccepted(
            message: 'Customer updated successfully.',
            data: new CustomerResource($updatedCustomer)
        );
    }

    public function destroy(int $id)
    {
        $this->customerService->destroyCustomer($id);

        return $this->responseAccepted(
            message: 'Customer status updated successfully.'
        );
    }
}
