<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Customers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Customers\IndexCustomerRequest;
use App\Http\Requests\Api\V1\Subscriber\Customers\LookupCustomerRequest;
use App\Http\Requests\Api\V1\Subscriber\Customers\StoreCustomerRequest;
use App\Http\Requests\Api\V1\Subscriber\Customers\UpdateCustomerRequest;
use App\Http\Resources\Api\V1\Subscriber\CustomerResource;
use App\Models\Subscriber\Customer;
use App\Models\User;
use App\Services\Subscriber\CustomerService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(private CustomerService $customerService) {}

    public function index(IndexCustomerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginator = $this->customerService->list($user, $request->validated());

        return ApiResponse::success(
            'Customers retrieved successfully.',
            [
                'customers' => CustomerResource::collection($paginator->getCollection())->resolve(),
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $customer = $this->customerService->create($user, $request->validated());

        return ApiResponse::success(
            'Customer created successfully.',
            ['customer' => (new CustomerResource($customer))->resolve()],
            status: 201,
        );
    }

    public function show(Request $request, Customer $customer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $customer = $this->customerService->show($user, $customer);

        return ApiResponse::success(
            'Customer retrieved successfully.',
            ['customer' => (new CustomerResource($customer))->resolve()],
        );
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $customer = $this->customerService->update($user, $customer, $request->validated());

        return ApiResponse::success(
            'Customer updated successfully.',
            ['customer' => (new CustomerResource($customer))->resolve()],
        );
    }

    public function destroy(Request $request, Customer $customer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->customerService->archive($user, $customer);

        return ApiResponse::success('Customer archived successfully.');
    }

    public function lookup(LookupCustomerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->customerService->lookupByPhone($user, (string) $request->validated('phone'));

        return ApiResponse::success(
            $result['exists'] ? 'Customer found.' : 'Customer not found.',
            [
                'exists' => $result['exists'],
                'customer' => $result['customer'] === null
                    ? null
                    : (new CustomerResource($result['customer']))->resolve(),
            ],
        );
    }
}
