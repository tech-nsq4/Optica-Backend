<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Treasury;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Treasury\IndexTreasuryRequest;
use App\Http\Requests\Api\V1\Subscriber\Treasury\LockPeriodRequest;
use App\Http\Requests\Api\V1\Subscriber\Treasury\StoreProviderSettlementRequest;
use App\Http\Requests\Api\V1\Subscriber\Treasury\StoreTreasuryEntryRequest;
use App\Http\Requests\Api\V1\Subscriber\Treasury\VoidProviderSettlementRequest;
use App\Http\Resources\Api\V1\Subscriber\CardSettlementResource;
use App\Http\Resources\Api\V1\Subscriber\ProviderSettlementResource;
use App\Http\Resources\Api\V1\Subscriber\TreasuryEntryResource;
use App\Models\Subscriber\ProviderSettlement;
use App\Models\Subscriber\TreasuryEntry;
use App\Models\User;
use App\Services\Subscriber\TreasuryService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TreasuryController extends Controller
{
    public function __construct(private TreasuryService $treasuryService) {}

    public function index(IndexTreasuryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $summary = $this->treasuryService->summary($user, $request->validated());

        return ApiResponse::success(
            'Treasury retrieved successfully.',
            [
                'cash' => $summary['cash'],
                'bank' => $summary['bank'],
                'cards' => $summary['cards'],
                'providers' => $summary['providers'],
                'insurer_receipts' => $summary['insurer_receipts'],
                'total_net' => $summary['total_net'],
                'opening_total' => $summary['opening_total'],
                'closing_total' => $summary['closing_total'],
                'locked_until' => $summary['locked_until'],
                'entries' => TreasuryEntryResource::collection($summary['entries'])->resolve(),
                'provider_settlements' => ProviderSettlementResource::collection($summary['provider_settlements'])->resolve(),
                'provider_balances' => $summary['provider_balances'],
                'card_settlements' => CardSettlementResource::collection($summary['card_settlements'])->resolve(),
            ],
        );
    }

    public function storeEntry(StoreTreasuryEntryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $entry = $this->treasuryService->createEntry($user, $request->validated());

        return ApiResponse::success(
            'Treasury entry created successfully.',
            ['entry' => (new TreasuryEntryResource($entry))->resolve()],
            status: 201,
        );
    }

    public function updateEntry(StoreTreasuryEntryRequest $request, TreasuryEntry $treasuryEntry): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $entry = $this->treasuryService->updateEntry($user, $treasuryEntry, $request->validated());

        return ApiResponse::success(
            'Treasury entry updated successfully.',
            ['entry' => (new TreasuryEntryResource($entry))->resolve()],
        );
    }

    public function destroyEntry(TreasuryEntry $treasuryEntry): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $this->treasuryService->deleteEntry($user, $treasuryEntry);

        return ApiResponse::success('Treasury entry deleted successfully.');
    }

    public function storeSettlement(StoreProviderSettlementRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $settlement = $this->treasuryService->createSettlement($user, $request->validated());

        return ApiResponse::success(
            'Provider settlement created successfully.',
            ['settlement' => (new ProviderSettlementResource($settlement))->resolve()],
            status: 201,
        );
    }

    public function voidSettlement(VoidProviderSettlementRequest $request, ProviderSettlement $providerSettlement): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $settlement = $this->treasuryService->voidSettlement(
            $user,
            $providerSettlement,
            (string) $request->validated('reason'),
        );

        return ApiResponse::success(
            'Provider settlement voided successfully.',
            ['settlement' => (new ProviderSettlementResource($settlement))->resolve()],
        );
    }

    public function lockPeriod(LockPeriodRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $lock = $this->treasuryService->lockPeriod($user, $request->validated());

        return ApiResponse::success(
            'Accounting period locked successfully.',
            [
                'locked_until' => $lock->locked_until?->toDateString(),
            ],
        );
    }
}
