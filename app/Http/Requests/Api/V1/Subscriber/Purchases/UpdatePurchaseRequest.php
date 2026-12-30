<?php

namespace App\Http\Requests\Api\V1\Subscriber\Purchases;

use Illuminate\Support\Arr;

/**
 * Replaces a draft: same fields as creating one, without posting or paying it.
 */
class UpdatePurchaseRequest extends StorePurchaseRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return Arr::except(parent::rules(), [
            'status',
            'payment',
            'payment.amount',
            'payment.method',
            'payment.reference',
        ]);
    }
}
