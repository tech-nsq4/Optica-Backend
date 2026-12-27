<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\JournalTemplate;
use App\Models\Subscriber\LedgerAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JournalTemplate
 */
class JournalTemplateResource extends JsonResource
{
    /**
     * @param  array<int, LedgerAccount>  $accounts
     */
    public function __construct(JournalTemplate $resource, private array $accounts = [])
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'notes' => $this->notes,
            'lines' => array_map(function (array $line): array {
                $account = $this->accounts[(int) $line['account_id']] ?? null;

                return [
                    'account_id' => (int) $line['account_id'],
                    'code' => $account?->code,
                    'name' => $account?->name,
                    'is_active' => $account !== null && $account->is_active && ! $account->is_group,
                    'side' => $line['side'],
                    'amount' => $line['amount'],
                    'description' => $line['description'],
                ];
            }, $this->lines),
            'has_fixed_amounts' => ! in_array(null, array_column($this->lines, 'amount'), true),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
