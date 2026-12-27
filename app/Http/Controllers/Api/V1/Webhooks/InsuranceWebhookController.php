<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Subscriber\ClaimResource;
use App\Services\Subscriber\InsuranceClaimService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class InsuranceWebhookController extends Controller
{
    public function __construct(private InsuranceClaimService $insuranceClaimService) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('insurance.webhook_secret');
        if ($secret === '') {
            throw new AccessDeniedHttpException('Insurance webhook is not configured.');
        }

        $signature = (string) $request->header('X-Insurance-Signature', '');
        $payload = $request->getContent();
        $expected = hash_hmac('sha256', $payload, $secret);

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new AccessDeniedHttpException('Invalid insurance webhook signature.');
        }

        $data = $request->validate([
            'request_id' => ['required', 'uuid'],
            'status' => ['required', 'string', 'in:approved,rejected,pending,paid'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'message' => ['sometimes', 'nullable', 'string', 'max:500'],
            'approved_amount' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'approvedAmount' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);

        $claim = $this->insuranceClaimService->applyWebhook(
            (string) $data['request_id'],
            $data,
        );

        return ApiResponse::success(
            'Insurance webhook processed successfully.',
            ['claim' => (new ClaimResource($claim))->resolve()],
        );
    }
}
