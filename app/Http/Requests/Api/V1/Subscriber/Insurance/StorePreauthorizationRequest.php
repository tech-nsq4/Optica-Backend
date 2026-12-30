<?php

namespace App\Http\Requests\Api\V1\Subscriber\Insurance;

use App\Models\User;
use App\Support\Subscriber\SubscriberPermissionChecker;
use Illuminate\Foundation\Http\FormRequest;

class StorePreauthorizationRequest extends FormRequest
{
    /**
     * The examiner asks for the approval from the exam; whoever handles the claims may ask for it too.
     */
    public function authorize(SubscriberPermissionChecker $checker): bool
    {
        $user = $this->user();

        return $user instanceof User
            && ($checker->allows($user, 'prescriptions.create') || $checker->allows($user, 'insurance.submit'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'prescription_id' => ['required', 'integer'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
        ];
    }
}
