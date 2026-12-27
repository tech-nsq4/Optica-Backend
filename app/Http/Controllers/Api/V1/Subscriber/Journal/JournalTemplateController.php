<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Journal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Journal\StoreJournalTemplateRequest;
use App\Http\Resources\Api\V1\Subscriber\JournalTemplateResource;
use App\Models\Subscriber\JournalTemplate;
use App\Models\User;
use App\Services\Subscriber\JournalTemplateService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JournalTemplateController extends Controller
{
    public function __construct(private JournalTemplateService $journalTemplateService) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $templates = $this->journalTemplateService->index($user);
        $accounts = $this->journalTemplateService->accountsFor($templates);

        return ApiResponse::success('Journal templates retrieved successfully.', [
            'templates' => $templates->map(fn (JournalTemplate $template): array => (new JournalTemplateResource($template, $accounts))->resolve())->values()->all(),
        ]);
    }

    public function store(StoreJournalTemplateRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $template = $this->journalTemplateService->create($user, $request->validated());

        return ApiResponse::success('Journal template created successfully.', [
            'template' => $this->present($template),
        ], status: 201);
    }

    public function update(StoreJournalTemplateRequest $request, JournalTemplate $journalTemplate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $template = $this->journalTemplateService->update($user, $journalTemplate, $request->validated());

        return ApiResponse::success('Journal template updated successfully.', [
            'template' => $this->present($template),
        ]);
    }

    public function destroy(Request $request, JournalTemplate $journalTemplate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->journalTemplateService->delete($user, $journalTemplate);

        return ApiResponse::success('Journal template deleted successfully.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(JournalTemplate $template): array
    {
        return (new JournalTemplateResource($template, $this->journalTemplateService->accountsFor([$template])))->resolve();
    }
}
