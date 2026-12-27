<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Payroll;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Payroll\CancelPayrollRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\IndexEmployeeAdvanceRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\IndexPayrollRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\PayPayrollRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\PreviewPayrollRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\StoreEmployeeAdvanceRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\StorePayrollRequest;
use App\Http\Requests\Api\V1\Subscriber\Payroll\VoidEmployeeAdvanceRequest;
use App\Http\Resources\Api\V1\Subscriber\EmployeeAdvanceResource;
use App\Http\Resources\Api\V1\Subscriber\PayrollRunResource;
use App\Models\Subscriber\EmployeeAdvance;
use App\Models\Subscriber\PayrollRun;
use App\Models\User;
use App\Services\Subscriber\PayrollService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PayrollController extends Controller
{
    public function __construct(private PayrollService $payrollService) {}

    public function index(IndexPayrollRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success('Payrolls retrieved successfully.', [
            'payrolls' => PayrollRunResource::collection($this->payrollService->index($user, $request->validated()))->resolve(),
        ]);
    }

    public function preview(PreviewPayrollRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Payroll preview retrieved successfully.',
            $this->payrollService->preview($user, (int) $request->validated('branch_id'), (string) $request->validated('month')),
        );
    }

    public function store(StorePayrollRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $run = $this->payrollService->create($user, $request->validated());

        return ApiResponse::success(
            'Payroll recorded successfully.',
            ['payroll' => (new PayrollRunResource($run))->resolve()],
            status: 201,
        );
    }

    public function pay(PayPayrollRequest $request, PayrollRun $payrollRun): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $run = $this->payrollService->pay($user, $payrollRun, $request->validated());

        return ApiResponse::success('Payroll paid successfully.', ['payroll' => (new PayrollRunResource($run))->resolve()]);
    }

    public function cancel(CancelPayrollRequest $request, PayrollRun $payrollRun): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $run = $this->payrollService->cancel($user, $payrollRun, $request->validated('reason'));

        return ApiResponse::success('Payroll cancelled successfully.', ['payroll' => (new PayrollRunResource($run))->resolve()]);
    }

    public function advances(IndexEmployeeAdvanceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->payrollService->advances($user, $request->validated());

        return ApiResponse::success('Employee advances retrieved successfully.', [
            'balances' => $result['balances'],
            'advances' => EmployeeAdvanceResource::collection($result['advances'])->resolve(),
        ]);
    }

    public function storeAdvance(StoreEmployeeAdvanceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $advance = $this->payrollService->createAdvance($user, $request->validated());

        return ApiResponse::success(
            'Employee advance recorded successfully.',
            ['advance' => (new EmployeeAdvanceResource($advance))->resolve()],
            status: 201,
        );
    }

    public function voidAdvance(VoidEmployeeAdvanceRequest $request, EmployeeAdvance $employeeAdvance): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $advance = $this->payrollService->voidAdvance($user, $employeeAdvance, (string) $request->validated('reason'));

        return ApiResponse::success('Employee advance voided successfully.', ['advance' => (new EmployeeAdvanceResource($advance))->resolve()]);
    }
}
