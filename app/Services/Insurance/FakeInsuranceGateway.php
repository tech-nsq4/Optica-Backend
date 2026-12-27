<?php

namespace App\Services\Insurance;

use App\Contracts\Insurance\InsuranceGateway;
use Illuminate\Support\Str;

class FakeInsuranceGateway implements InsuranceGateway
{
    /**
     * @var list<array{method: string, payload: array<string, mixed>}>
     */
    public array $calls = [];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     status: 'eligible'|'inactive'|'not_found'|'unavailable',
     *     request_id: string,
     *     policies: list<array{label: string, reference: string}>,
     *     message: string|null,
     *     raw: array<string, mixed>|null
     * }
     */
    public function checkEligibility(array $payload): array
    {
        $this->calls[] = ['method' => 'checkEligibility', 'payload' => $payload];

        $requestId = (string) ($payload['request_id'] ?? Str::uuid());
        $identity = preg_replace('/\D+/', '', (string) ($payload['identity'] ?? '')) ?? '';
        $forced = $payload['force_status'] ?? null;

        if (is_string($forced) && in_array($forced, ['eligible', 'inactive', 'not_found', 'unavailable'], true)) {
            return $this->eligibilityResponse($requestId, $forced);
        }

        if ($identity === '') {
            return $this->eligibilityResponse($requestId, 'unavailable', 'Identity is required.');
        }

        if (str_starts_with($identity, '2') && str_ends_with($identity, '0000')) {
            return $this->eligibilityResponse($requestId, 'not_found');
        }

        if (str_starts_with($identity, '2') && str_ends_with($identity, '1111')) {
            return $this->eligibilityResponse($requestId, 'inactive');
        }

        return $this->eligibilityResponse($requestId, 'eligible');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     status: 'approved'|'rejected'|'pending'|'paid',
     *     reference: string|null,
     *     message: string|null,
     *     approved_amount: int|null,
     *     raw: array<string, mixed>|null
     * }
     */
    public function submitClaim(array $payload): array
    {
        $this->calls[] = ['method' => 'submitClaim', 'payload' => $payload];

        $forced = $payload['force_status'] ?? null;
        $amount = (int) ($payload['amount'] ?? 0);
        $reference = 'FAKE-'.Str::upper(Str::random(8));

        if (is_string($forced) && in_array($forced, ['approved', 'rejected', 'pending', 'paid'], true)) {
            return [
                'status' => $forced,
                'reference' => $reference,
                'message' => null,
                'approved_amount' => in_array($forced, ['approved', 'paid'], true) ? $amount : ($forced === 'pending' ? null : 0),
                'raw' => ['driver' => 'fake', 'forced' => $forced],
            ];
        }

        if ($amount <= 0) {
            return [
                'status' => 'rejected',
                'reference' => $reference,
                'message' => 'Amount must be greater than zero.',
                'approved_amount' => 0,
                'raw' => ['driver' => 'fake'],
            ];
        }

        return [
            'status' => 'approved',
            'reference' => $reference,
            'message' => null,
            'approved_amount' => $amount,
            'raw' => ['driver' => 'fake'],
        ];
    }

    /**
     * @return array{
     *     status: 'eligible'|'inactive'|'not_found'|'unavailable',
     *     request_id: string,
     *     policies: list<array{label: string, reference: string}>,
     *     message: string|null,
     *     raw: array<string, mixed>|null
     * }
     */
    private function eligibilityResponse(string $requestId, string $status, ?string $message = null): array
    {
        $policies = $status === 'eligible'
            ? [['label' => 'Optical Cover', 'reference' => 'POL-FAKE-001']]
            : [];

        return [
            'status' => $status,
            'request_id' => $requestId,
            'policies' => $policies,
            'message' => $message,
            'raw' => ['driver' => 'fake', 'status' => $status],
        ];
    }
}
