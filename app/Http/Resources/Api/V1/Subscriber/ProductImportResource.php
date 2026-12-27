<?php

namespace App\Http\Resources\Api\V1\Subscriber;

use App\Models\Subscriber\ProductImport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductImport
 */
class ProductImportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'original_filename' => $this->original_filename,
            'total_rows' => (int) $this->total_rows,
            'valid_rows' => (int) $this->valid_rows,
            'error_rows' => (int) $this->error_rows,
            'imported_rows' => (int) $this->imported_rows,
            'rows' => $this->rows,
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
