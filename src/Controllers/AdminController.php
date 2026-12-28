<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Models\BusinessDay;
use App\Models\Professional;
use App\Models\Service;
use App\Models\TimeRange;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ServiceRepository;
use App\Services\ScheduleService;
use DateTimeZone;

/** Configuración del local: servicios, profesionales, horarios y bloqueos. */
final readonly class AdminController
{
    public function __construct(
        private ServiceRepository $services,
        private ProfessionalRepository $professionals,
        private ScheduleService $schedule,
        private DateTimeZone $timezone,
    ) {
    }

    public function services(Request $request): Response
    {
        return Response::json(['data' => $this->services->all(onlyActive: false)]);
    }

    public function createService(Request $request): Response
    {
        $service = self::readService($request, 0);
        $id = $this->services->create(
            $service->name,
            $service->description,
            $service->durationMinutes,
            $service->price,
            $service->isActive,
        );

        return Response::json(['data' => $this->services->find($id)], 201);
    }

    public function updateService(Request $request): Response
    {
        $id = $request->id();
        if ($this->services->find($id) === null) {
            throw HttpException::notFound('El servicio no existe.');
        }
        $this->services->update(self::readService($request, $id));

        return Response::json(['data' => $this->services->find($id)]);
    }

    public function professionals(Request $request): Response
    {
        return Response::json(['data' => $this->professionals->all(onlyActive: false)]);
    }

    public function createProfessional(Request $request): Response
    {
        $professional = self::readProfessional($request, 0);
        $id = $this->professionals->create($professional->name, $professional->isActive);

        return Response::json(['data' => $this->professionals->find($id)], 201);
    }

    public function updateProfessional(Request $request): Response
    {
        $id = $request->id();
        if ($this->professionals->find($id) === null) {
            throw HttpException::notFound('El profesional no existe.');
        }
        $this->professionals->update(self::readProfessional($request, $id));

        return Response::json(['data' => $this->professionals->find($id)]);
    }

    public function businessHours(Request $request): Response
    {
        return Response::json(['data' => $this->schedule->week()]);
    }

    public function saveBusinessHours(Request $request): Response
    {
        $items = $request->body['days'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 7) {
            throw new ValidationException(['days' => 'Envía entre 1 y 7 días.']);
        }

        $days = [];
        foreach (array_values($items) as $item) {
            $input = new Validator(is_array($item) ? $item : []);
            $day = new BusinessDay(
                $input->int('day_of_week', 0, 6),
                $input->time('start_time'),
                $input->time('end_time'),
                $input->bool('is_open'),
            );
            if ($day->endTime <= $day->startTime) {
                $input->fail('end_time', 'La hora de cierre debe ser posterior a la de apertura.');
            }
            $input->validate();
            $days[] = $day;
        }
        $this->schedule->saveWeek($days);

        return Response::json(['data' => $this->schedule->week()]);
    }

    public function blocks(Request $request): Response
    {
        return Response::json(['data' => $this->schedule->upcomingBlocks()]);
    }

    public function createBlock(Request $request): Response
    {
        $input = new Validator($request->body);
        $professionalId = $input->has('professional_id') ? $input->id('professional_id') : null;
        $start = $input->dateTime('starts_at', $this->timezone);
        $end = $input->dateTime('ends_at', $this->timezone);
        $reason = $input->string('reason', 255);
        $input->validate();
        if ($end <= $start) {
            throw new ValidationException(['ends_at' => 'El fin debe ser posterior al inicio.']);
        }
        $id = $this->schedule->block($professionalId, new TimeRange($start, $end), $reason);

        return Response::json(['data' => ['id' => $id]], 201);
    }

    public function deleteBlock(Request $request): Response
    {
        $this->schedule->unblock($request->id());

        return Response::noContent();
    }

    private static function readService(Request $request, int $id): Service
    {
        $input = new Validator($request->body);
        $service = new Service(
            $id,
            $input->string('name', 100, 2),
            $input->string('description', 500, 0),
            $input->int('duration_minutes', 5, 480),
            $input->price('price'),
            $input->bool('is_active'),
        );
        $input->validate();

        return $service;
    }

    private static function readProfessional(Request $request, int $id): Professional
    {
        $input = new Validator($request->body);
        $professional = new Professional($id, $input->string('name', 100, 2), $input->bool('is_active'));
        $input->validate();

        return $professional;
    }
}
