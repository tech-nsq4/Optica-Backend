<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Subscriber\JournalEntryResource;
use App\Models\User;
use App\Services\Subscriber\AutoJournalStartService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AutoJournalController extends Controller
{
    public function __construct(private AutoJournalStartService $autoJournalStartService) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Automatic journal status retrieved successfully.',
            $this->payload($this->autoJournalStartService->status($user)),
        );
    }

    public function start(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(
            'Automatic journal entries started successfully.',
            $this->payload($this->autoJournalStartService->start($user)),
        );
    }

    /**
     * @param  array{started_at: string|null, opening_entries: mixed}  $status
     * @return array<string, mixed>
     */
    private function payload(array $status): array
    {
        return [
            'started' => $status['started_at'] !== null,
            'started_at' => $status['started_at'],
            'opening_entries' => JournalEntryResource::collection($status['opening_entries'])->resolve(),
        ];
    }
}
