<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Journal\IndexJournalRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\LedgerStatementRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\StoreJournalEntryRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\StoreLedgerAccountRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\UpdateLedgerAccountRequest;
use App\Http\Requests\Api\V1\Subscriber\Journal\VoidJournalEntryRequest;
use App\Http\Resources\Api\V1\Subscriber\JournalEntryResource;
use App\Http\Resources\Api\V1\Subscriber\LedgerAccountResource;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\LedgerAccount;
use App\Models\User;
use App\Services\Subscriber\JournalService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class JournalController extends Controller
{
    public function __construct(private JournalService $journalService) {}

    public function index(IndexJournalRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->journalService->index($user, $request->validated());

        return ApiResponse::success(
            'Journal retrieved successfully.',
            [
                'entries' => JournalEntryResource::collection($result['entries'])->resolve(),
                'accounts' => LedgerAccountResource::collection(collect($result['accounts']))->resolve(),
                'locked_until' => $result['locked_until'],
            ],
        );
    }

    public function accounts(): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        return ApiResponse::success(
            'Ledger accounts retrieved successfully.',
            ['accounts' => LedgerAccountResource::collection(collect($this->journalService->listAccounts($user)))->resolve()],
        );
    }

    public function storeAccount(StoreLedgerAccountRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $account = $this->journalService->createAccount($user, $request->validated());
        $payload = $this->journalService->listAccounts($user);
        $row = collect($payload)->firstWhere('id', $account->id);

        return ApiResponse::success(
            'Ledger account created successfully.',
            ['account' => $row],
            status: 201,
        );
    }

    public function updateAccount(UpdateLedgerAccountRequest $request, LedgerAccount $ledgerAccount): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $account = $this->journalService->updateAccount($user, $ledgerAccount, $request->validated());
        $payload = $this->journalService->listAccounts($user);
        $row = collect($payload)->firstWhere('id', $account->id);

        return ApiResponse::success(
            'Ledger account updated successfully.',
            ['account' => $row],
        );
    }

    public function ledger(LedgerStatementRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->journalService->ledger($user, $request->validated());

        return ApiResponse::success(
            'Ledger statement retrieved successfully.',
            [
                'account' => $result['account'],
                'opening' => $result['opening'],
                'closing' => $result['closing'],
                'lines' => $result['lines'],
                'accounts' => $result['accounts'],
            ],
        );
    }

    public function storeEntry(StoreJournalEntryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $entry = $this->journalService->createEntry($user, $request->validated());

        return ApiResponse::success(
            'Journal entry created successfully.',
            ['entry' => (new JournalEntryResource($entry))->resolve()],
            status: 201,
        );
    }

    public function showEntry(JournalEntry $journalEntry): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $entry = $this->journalService->findEntry($user, $journalEntry);

        return ApiResponse::success(
            'Journal entry retrieved successfully.',
            ['entry' => (new JournalEntryResource($entry))->resolve()],
        );
    }

    public function voidEntry(VoidJournalEntryRequest $request, JournalEntry $journalEntry): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $entry = $this->journalService->voidEntry($user, $journalEntry, (string) $request->validated('reason'));

        return ApiResponse::success(
            'Journal entry voided successfully.',
            ['entry' => (new JournalEntryResource($entry))->resolve()],
        );
    }
}
