<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Exceptions\HttpException;
use App\Models\TimeRange;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ServiceRepository;
use App\Services\AvailabilityService;
use DateTimeZone;

/** Lo que se puede consultar sin iniciar sesión. */
final readonly class CatalogController
{
    public function __construct(
        private ServiceRepository $services,
        private ProfessionalRepository $professionals,
        private AvailabilityService $availability,
        private DateTimeZone $timezone,
    ) {
    }

    public function services(Request $request): Response
    {
        return Response::json(['data' => $this->services->all(onlyActive: true)]);
    }

    public function professionals(Request $request): Response
    {
        return Response::json(['data' => $this->professionals->all(onlyActive: true)]);
    }

    public function availability(Request $request): Response
    {
        $input = new Validator($request->query);
        $serviceId = $input->id('service_id');
        $professionalId = $input->id('professional_id');
        $date = $input->date('date', $this->timezone);
        $input->validate();

        $service = $this->services->find($serviceId);
        if ($service === null || !$service->isActive) {
            throw HttpException::notFound('El servicio no existe.');
        }
        if ($this->professionals->find($professionalId)?->isActive !== true) {
            throw HttpException::notFound('El profesional no existe.');
        }

        return Response::json(['data' => array_map(static fn (TimeRange $slot) => [
            'starts_at' => $slot->start->format('Y-m-d\TH:i'),
            'ends_at' => $slot->end->format('Y-m-d\TH:i'),
        ], $this->availability->freeSlots($service, $professionalId, $date))]);
    }
}
