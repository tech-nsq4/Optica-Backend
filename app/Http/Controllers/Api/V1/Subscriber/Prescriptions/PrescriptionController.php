<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Prescriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Prescriptions\AmendPrescriptionRequest;
use App\Http\Requests\Api\V1\Subscriber\Prescriptions\CreatePrescriptionContextRequest;
use App\Http\Requests\Api\V1\Subscriber\Prescriptions\IndexPrescriptionRequest;
use App\Http\Requests\Api\V1\Subscriber\Prescriptions\StorePrescriptionRequest;
use App\Http\Requests\Api\V1\Subscriber\Prescriptions\UpdatePrescriptionRequest;
use App\Http\Resources\Api\V1\Subscriber\AppointmentResource;
use App\Http\Resources\Api\V1\Subscriber\CustomerResource;
use App\Http\Resources\Api\V1\Subscriber\PrescriptionResource;
use App\Models\Subscriber\Prescription;
use App\Models\User;
use App\Services\Subscriber\PrescriptionService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class PrescriptionController extends Controller
{
    public function __construct(private PrescriptionService $prescriptionService) {}

    public function index(IndexPrescriptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->prescriptionService->list($user, $request->validated());
        $paginator = $result['paginator'];

        return ApiResponse::success(
            'Prescriptions retrieved successfully.',
            [
                'prescriptions' => PrescriptionResource::collection($paginator->getCollection())->resolve(),
                'kpis' => $result['kpis'],
            ],
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function create(CreatePrescriptionContextRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $context = $this->prescriptionService->createContext($user, $request->validated());

        return ApiResponse::success(
            'Prescription form context retrieved successfully.',
            [
                'customer' => $context['customer'] === null
                    ? null
                    : (new CustomerResource($context['customer']))->resolve(),
                'appointment' => $context['appointment'] === null
                    ? null
                    : (new AppointmentResource($context['appointment']))->resolve(),
                'previous' => $context['previous'] === null
                    ? null
                    : (new PrescriptionResource($context['previous']))->resolve(),
                'examiners' => $context['examiners']->map(fn (User $examiner): array => [
                    'id' => $examiner->id,
                    'name' => $examiner->name,
                    'title' => $examiner->title,
                ])->values()->all(),
                'defaults' => $context['defaults'],
            ],
        );
    }

    public function store(StorePrescriptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $prescription = $this->prescriptionService->create($user, $request->validated());

        return ApiResponse::success(
            'Prescription saved successfully.',
            ['prescription' => (new PrescriptionResource($prescription))->resolve()],
            status: 201,
        );
    }

    public function show(Prescription $prescription): JsonResponse
    {
        /** @var User $user */
        $user = request()->user();

        $prescription = $this->prescriptionService->findForSubscriber($user, $prescription);

        return ApiResponse::success(
            'Prescription retrieved successfully.',
            ['prescription' => (new PrescriptionResource($prescription))->resolve()],
        );
    }

    public function update(UpdatePrescriptionRequest $request, Prescription $prescription): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $prescription = $this->prescriptionService->updateDraft($user, $prescription, $request->validated());

        return ApiResponse::success(
            'Prescription updated successfully.',
            ['prescription' => (new PrescriptionResource($prescription))->resolve()],
        );
    }

    public function amend(AmendPrescriptionRequest $request, Prescription $prescription): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $amended = $this->prescriptionService->amend($user, $prescription, $request->validated());

        return ApiResponse::success(
            'Prescription amendment created successfully.',
            ['prescription' => (new PrescriptionResource($amended))->resolve()],
            status: 201,
        );
    }
}
