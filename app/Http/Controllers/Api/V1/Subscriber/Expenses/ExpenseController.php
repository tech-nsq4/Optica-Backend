<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Expenses;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Expenses\IndexExpenseRequest;
use App\Http\Requests\Api\V1\Subscriber\Expenses\StoreExpenseRequest;
use App\Http\Requests\Api\V1\Subscriber\Expenses\UpdateExpenseRequest;
use App\Http\Resources\Api\V1\Subscriber\ExpenseResource;
use App\Models\Subscriber\Expense;
use App\Models\User;
use App\Services\Subscriber\ExpenseService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $expenseService) {}

    public function index(IndexExpenseRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->expenseService->list($user, $request->validated());
        $paginator = $result['paginator'];
        $kpis = $result['kpis'];

        return ApiResponse::success(
            'Expenses retrieved successfully.',
            [
                'expenses' => ExpenseResource::collection($paginator->getCollection())->resolve(),
                'locked_until' => $kpis['locked_until'],
                'total_net' => $kpis['total_net'],
                'total_tax' => $kpis['total_tax'],
                'total_gross' => $kpis['total_gross'],
                'by_category' => $kpis['by_category'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function categories(): JsonResponse
    {
        return ApiResponse::success(
            'Expense categories retrieved successfully.',
            ['categories' => $this->expenseService->categories()],
        );
    }

    public function store(StoreExpenseRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $expense = $this->expenseService->create($user, $request->validated());

        return ApiResponse::success(
            'Expense created successfully.',
            ['expense' => (new ExpenseResource($expense))->resolve()],
            status: 201,
        );
    }

    public function show(Expense $expense): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $expense = $this->expenseService->find($user, $expense);

        return ApiResponse::success(
            'Expense retrieved successfully.',
            ['expense' => (new ExpenseResource($expense))->resolve()],
        );
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $expense = $this->expenseService->update($user, $expense, $request->validated());

        return ApiResponse::success(
            'Expense updated successfully.',
            ['expense' => (new ExpenseResource($expense))->resolve()],
        );
    }

    public function destroy(Expense $expense): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $this->expenseService->delete($user, $expense);

        return ApiResponse::success('Expense deleted successfully.');
    }
}
