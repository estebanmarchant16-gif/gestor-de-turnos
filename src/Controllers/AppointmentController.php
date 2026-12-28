<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\AppointmentFilter;
use App\Models\AppointmentStatus;
use App\Repositories\AppointmentRepository;
use App\Services\AppointmentService;
use DateTimeZone;

final readonly class AppointmentController
{
    public function __construct(
        private AppointmentService $service,
        private AppointmentRepository $appointments,
        private DateTimeZone $timezone,
    ) {
    }

    public function create(Request $request): Response
    {
        $input = new Validator($request->body);
        $serviceId = $input->id('service_id');
        $professionalId = $input->id('professional_id');
        $startsAt = $input->dateTime('starts_at', $this->timezone);
        $notes = $input->string('notes', 500, 0);
        $input->validate();

        $appointment = $this->service->book(
            $request->requireUser(),
            $serviceId,
            $professionalId,
            $startsAt,
            $notes,
        );

        return Response::json(['data' => $appointment], 201);
    }

    public function listOwn(Request $request): Response
    {
        $input = new Validator($request->query);
        [$page, $perPage] = self::pagination($input);
        $input->validate();

        return $this->paginated(new AppointmentFilter(
            userId: $request->requireUser()->id,
            newestFirst: true,
            page: $page,
            perPage: $perPage,
        ));
    }

    public function listAll(Request $request): Response
    {
        $input = new Validator($request->query);
        [$page, $perPage] = self::pagination($input);
        $filter = new AppointmentFilter(
            from: $input->has('date_from') ? $input->date('date_from', $this->timezone) : null,
            to: $input->has('date_to') ? $input->date('date_to', $this->timezone) : null,
            status: $input->has('status') ? $input->enum('status', AppointmentStatus::class) : null,
            serviceId: $input->has('service_id') ? $input->id('service_id') : null,
            professionalId: $input->has('professional_id') ? $input->id('professional_id') : null,
            client: $input->has('client') ? $input->string('client', 100) : null,
            page: $page,
            perPage: $perPage,
        );
        $input->validate();

        return $this->paginated($filter);
    }

    public function show(Request $request): Response
    {
        $appointment = $this->service->getFor($request->requireUser(), $request->id());

        return Response::json([
            'data' => $appointment,
            'history' => $this->appointments->history($appointment->id),
        ]);
    }

    public function cancel(Request $request): Response
    {
        $reason = self::reason($request);

        return Response::json([
            'data' => $this->service->cancelOwn($request->requireUser(), $request->id(), $reason),
        ]);
    }

    public function changeStatus(Request $request): Response
    {
        $input = new Validator($request->body);
        $status = $input->enum('status', AppointmentStatus::class);
        $input->validate();
        $reason = self::reason($request);

        return Response::json([
            'data' => $this->service->changeStatus($request->requireUser(), $request->id(), $status, $reason),
        ]);
    }

    private static function reason(Request $request): ?string
    {
        $input = new Validator($request->body);
        $reason = $input->string('reason', 255, 0);
        $input->validate();

        return $reason === '' ? null : $reason;
    }

    /** @return array{int, int} */
    private static function pagination(Validator $input): array
    {
        return [
            $input->has('page') ? $input->int('page', 1, 100_000) : 1,
            $input->has('per_page') ? $input->int('per_page', 1, AppointmentFilter::MAX_PER_PAGE) : 20,
        ];
    }

    private function paginated(AppointmentFilter $filter): Response
    {
        $result = $this->appointments->search($filter);

        return Response::json(['data' => $result['items'], 'meta' => [
            'page' => $filter->page,
            'per_page' => $filter->perPage,
            'total' => $result['total'],
            'pages' => (int) ceil($result['total'] / $filter->perPage),
        ]]);
    }
}
