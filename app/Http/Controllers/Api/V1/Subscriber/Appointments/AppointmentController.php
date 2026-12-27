<?php

namespace App\Http\Controllers\Api\V1\Subscriber\Appointments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Subscriber\Appointments\IndexAppointmentRequest;
use App\Http\Requests\Api\V1\Subscriber\Appointments\SlotsAppointmentRequest;
use App\Http\Requests\Api\V1\Subscriber\Appointments\StoreAppointmentRequest;
use App\Http\Requests\Api\V1\Subscriber\Appointments\UpdateAppointmentRequest;
use App\Http\Resources\Api\V1\Subscriber\AppointmentResource;
use App\Models\Subscriber\Appointment;
use App\Models\User;
use App\Services\Subscriber\AppointmentService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class AppointmentController extends Controller
{
    public function __construct(private AppointmentService $appointmentService) {}

    public function index(IndexAppointmentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $board = $this->appointmentService->dayBoard($user, $request->validated());

        $examiners = array_map(function (array $column): array {
            return [
                'id' => $column['id'],
                'name' => $column['name'],
                'title' => $column['title'],
                'schedule' => $column['schedule'],
                'appointments' => AppointmentResource::collection(collect($column['appointments']))->resolve(),
            ];
        }, $board['examiners']);

        return ApiResponse::success(
            'Appointments retrieved successfully.',
            [
                'date' => $board['date'],
                'view' => $board['view'],
                'from' => $board['from'],
                'to' => $board['to'],
                'branch' => $board['branch'] === null ? null : [
                    'id' => $board['branch']->id,
                    'code' => $board['branch']->code,
                    'name' => $board['branch']->name,
                ],
                'examiners' => $examiners,
                'count' => $board['count'],
            ],
        );
    }

    public function slots(SlotsAppointmentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $slots = $this->appointmentService->slots($user, $request->validated());

        return ApiResponse::success(
            'Appointment slots retrieved successfully.',
            $slots,
        );
    }

    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $appointment = $this->appointmentService->create($user, $request->validated());

        return ApiResponse::success(
            'Appointment booked successfully.',
            ['appointment' => (new AppointmentResource($appointment))->resolve()],
            status: 201,
        );
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $appointment = $this->appointmentService->update($user, $appointment, $request->validated());

        return ApiResponse::success(
            'Appointment updated successfully.',
            ['appointment' => (new AppointmentResource($appointment))->resolve()],
        );
    }
}
