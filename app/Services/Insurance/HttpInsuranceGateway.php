<?php

namespace App\Services\Insurance;

use App\Contracts\Insurance\InsuranceGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class HttpInsuranceGateway implements InsuranceGateway
{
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
        $response = $this->post('eligibility', $payload, (string) $payload['request_id']);

        $status = (string) ($response['status'] ?? 'unavailable');
        if (! in_array($status, ['eligible', 'inactive', 'not_found', 'unavailable'], true)) {
            $status = 'unavailable';
        }

        $policies = [];
        foreach (($response['policies'] ?? []) as $policy) {
            if (! is_array($policy)) {
                continue;
            }

            $label = trim((string) ($policy['label'] ?? ''));
            $reference = trim((string) ($policy['reference'] ?? ''));
            if ($label === '' || $reference === '') {
                continue;
            }

            $policies[] = ['label' => $label, 'reference' => $reference];
        }

        return [
            'status' => $status,
            'request_id' => (string) ($response['requestId'] ?? $payload['request_id'] ?? Str::uuid()),
            'policies' => $policies,
            'message' => isset($response['message']) ? (string) $response['message'] : null,
            'raw' => $response,
        ];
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
        $type = (string) ($payload['type'] ?? 'claim');
        $response = $this->post($type, $payload, (string) $payload['request_id']);

        $status = (string) ($response['status'] ?? '');
        if (! in_array($status, ['approved', 'rejected', 'pending', 'paid'], true)) {
            throw new RuntimeException('Insurance gateway returned an invalid claim status.');
        }

        $approvedAmount = array_key_exists('approvedAmount', $response)
            ? (int) $response['approvedAmount']
            : (array_key_exists('approved_amount', $response) ? (int) $response['approved_amount'] : null);

        return [
            'status' => $status,
            'reference' => isset($response['reference']) ? (string) $response['reference'] : null,
            'message' => isset($response['message']) ? (string) $response['message'] : null,
            'approved_amount' => $approvedAmount,
            'raw' => $response,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, string $idempotencyKey): array
    {
        $base = rtrim((string) config('insurance.gateway_url'), '/');
        if ($base === '') {
            throw new RuntimeException('INSURANCE_GATEWAY_URL is not configured.');
        }

        $url = $base.'/'.ltrim($path, '/');
        $timeout = max(1, (int) config('insurance.timeout', 20));
        $token = (string) config('insurance.gateway_token');

        try {
            $pending = Http::timeout($timeout)
                ->acceptJson()
                ->asJson()
                ->withHeaders([
                    'Idempotency-Key' => $idempotencyKey,
                ]);

            if ($token !== '') {
                $pending = $pending->withToken($token);
            }

            $response = $pending->post($url, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Insurance gateway is unreachable.', 0, $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Insurance gateway request failed with HTTP '.$response->status().'.');
        }

        /** @var array<string, mixed> $json */
        $json = $response->json() ?? [];

        return $json;
    }
}
