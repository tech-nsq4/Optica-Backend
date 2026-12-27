<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Journal\ClearBankBookLineRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\MatchBankLineRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\StoreBankReconciliationRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\UnmatchBankLineRequest;
use App\Http\Resources\Api\V1\Subscriber\BankReconciliationResource;
use App\Models\Subscriber\BankReconciliation;
use App\Models\User;
use App\Services\Subscriber\BankReconciliationService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankReconciliationController extends Controller
{
    public function __construct(private BankReconciliationService $bankReconciliationService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success('Bank reconciliations retrieved successfully.', [
            'reconciliations' => BankReconciliationResource::collection($this->bankReconciliationService->index($user))->resolve(),
        ]);
    }

    public function store(StoreBankReconciliationRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reconciliation = $this->bankReconciliationService->create($user, $request->safe()->except('file'), $request->file('file'));

        return ApiResponse::success('Bank statement uploaded successfully.', $this->detail($user, $reconciliation), status: 201);
    }

    public function show(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success('Bank reconciliation retrieved successfully.', $this->detail($user, $bankReconciliation));
    }

    public function autoMatch(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $matched = $this->bankReconciliationService->autoMatch($user, $bankReconciliation);

        return ApiResponse::success('Auto matching finished.', ['matched' => $matched, ...$this->detail($user, $bankReconciliation)]);
    }

    public function match(MatchBankLineRequest $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->bankReconciliationService->match($user, $bankReconciliation, (int) $request->validated('statement_line_id'), (int) $request->validated('journal_line_id'));

        return ApiResponse::success('Statement line matched successfully.', $this->detail($user, $bankReconciliation));
    }

    public function unmatch(UnmatchBankLineRequest $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->bankReconciliationService->unmatch($user, $bankReconciliation, (int) $request->validated('statement_line_id'));

        return ApiResponse::success('Statement line unmatched successfully.', $this->detail($user, $bankReconciliation));
    }

    public function clear(ClearBankBookLineRequest $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->bankReconciliationService->clear($user, $bankReconciliation, (int) $request->validated('journal_line_id'), $request->validated('reason'));

        return ApiResponse::success('Book entry cleared successfully.', $this->detail($user, $bankReconciliation));
    }

    public function unclear(ClearBankBookLineRequest $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->bankReconciliationService->unclear($user, $bankReconciliation, (int) $request->validated('journal_line_id'));

        return ApiResponse::success('Book entry restored successfully.', $this->detail($user, $bankReconciliation));
    }

    public function close(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reconciliation = $this->bankReconciliationService->close($user, $bankReconciliation);

        return ApiResponse::success('Bank reconciliation closed successfully.', $this->detail($user, $reconciliation));
    }

    public function reopen(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reconciliation = $this->bankReconciliationService->reopen($user, $bankReconciliation);

        return ApiResponse::success('Bank reconciliation reopened successfully.', $this->detail($user, $reconciliation));
    }

    public function destroy(Request $request, BankReconciliation $bankReconciliation): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->bankReconciliationService->delete($user, $bankReconciliation);

        return ApiResponse::success('Bank reconciliation deleted successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(User $user, BankReconciliation $reconciliation): array
    {
        $reconciliation->refresh()->load(['account', 'creator', 'closer']);

        return [
            'reconciliation' => (new BankReconciliationResource($reconciliation))->resolve(),
            ...$this->bankReconciliationService->show($user, $reconciliation),
        ];
    }
}
