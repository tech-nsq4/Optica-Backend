<?php

namespace App\Contracts\Insurance;

interface InsuranceGateway
{
    /**
     * @param  array{
     *     request_id: string,
     *     provider_id: string|null,
     *     identity_type: string,
     *     identity: string,
     *     customer?: array<string, mixed>|null,
     * }  $payload
     * @return array{
     *     status: 'eligible'|'inactive'|'not_found'|'unavailable',
     *     request_id: string,
     *     policies: list<array{label: string, reference: string}>,
     *     message: string|null,
     *     raw: array<string, mixed>|null
     * }
     */
    public function checkEligibility(array $payload): array;

    /**
     * @param  array{
     *     request_id: string,
     *     type: 'preauthorization'|'claim'|'eligibility',
     *     provider_id: string|null,
     *     customer: array<string, mixed>,
     *     exam: array<string, mixed>|null,
     *     invoice: array<string, mixed>|null,
     *     preauthorization: array<string, mixed>|null,
     *     lines: list<array<string, mixed>>,
     *     amount: int,
     *     currency: string
     * }  $payload
     * @return array{
     *     status: 'approved'|'rejected'|'pending'|'paid',
     *     reference: string|null,
     *     message: string|null,
     *     approved_amount: int|null,
     *     raw: array<string, mixed>|null
     * }
     */
    public function submitClaim(array $payload): array;
}
