<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\SequenceType;
use App\Models\Subscriber\Branch;
use App\Models\Subscriber\JournalEntry;
use App\Models\Subscriber\Sequence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class SequenceService
{
    public function next(int $subscriberId, int $branchId, SequenceType $type): int
    {
        return DB::transaction(function () use ($subscriberId, $branchId, $type): int {
            $sequence = Sequence::query()->firstOrCreate(
                [
                    'subscriber_id' => $subscriberId,
                    'branch_id' => $branchId,
                    'type' => $type,
                ],
                [
                    'next_value' => 1,
                ],
            );

            $locked = Sequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
            $value = (int) $locked->next_value;
            $locked->forceFill(['next_value' => $value + 1])->save();

            return $value;
        });
    }

    public function formatInvoiceNumber(int $branchId, string $branchCode, int $sequence): string
    {
        $code = strtoupper(trim($branchCode));
        $code = $code !== '' ? $code : 'B'.$branchId;

        return sprintf('INV-%s-%06d', $code, $sequence);
    }

    public function formatOrderNumber(int $sequence): string
    {
        return sprintf('J-%d', $sequence);
    }

    public function formatCreditNumber(int $branchId, string $branchCode, int $sequence): string
    {
        $code = strtoupper(trim($branchCode));
        $code = $code !== '' ? $code : 'B'.$branchId;

        return sprintf('CN-%s-%06d', $code, $sequence);
    }

    public function formatDebitNumber(int $branchId, string $branchCode, int $sequence): string
    {
        $code = strtoupper(trim($branchCode));
        $code = $code !== '' ? $code : 'B'.$branchId;

        return sprintf('DN-%s-%06d', $code, $sequence);
    }

    public function formatTransferNumber(int $sequence): string
    {
        return sprintf('TR-%04d', $sequence);
    }

    public function formatStockReceiptNumber(int $sequence): string
    {
        return sprintf('RC-%04d', $sequence);
    }

    public function formatClaimNumber(int $sequence): string
    {
        return sprintf('CLM-%04d', $sequence);
    }

    public function formatPurchaseNumber(int $sequence): string
    {
        return sprintf('PO-%04d', $sequence);
    }

    public function formatPurchaseReturnNumber(int $sequence): string
    {
        return sprintf('PR-%04d', $sequence);
    }

    public function formatJournalNumber(int $sequence): string
    {
        return sprintf('JE-%04d', $sequence);
    }

    public function nextJournalNumber(int $subscriberId): string
    {
        return $this->nextSubscriberNumber($subscriberId, SequenceType::Journal, $this->formatJournalNumber(...), JournalEntry::class);
    }

    /**
     * Numbers unique per subscriber (not per branch) share one counter anchored on the first branch.
     * Numbers already taken, e.g. by the former per-branch counters, are skipped.
     *
     * @param  callable(int): string  $format
     * @param  class-string<Model>  $model
     */
    public function nextSubscriberNumber(int $subscriberId, SequenceType $type, callable $format, string $model): string
    {
        $anchorBranchId = (int) Branch::withTrashed()
            ->where('subscriber_id', $subscriberId)
            ->min('id');

        do {
            $number = $format($this->next($subscriberId, $anchorBranchId, $type));
        } while ($model::query()->where('subscriber_id', $subscriberId)->where('number', $number)->exists());

        return $number;
    }
}
