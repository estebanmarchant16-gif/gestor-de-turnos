<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Models\Appointment;
use App\Models\AppointmentStatus;
use App\Models\TimeRange;
use App\Models\User;
use App\Repositories\AppointmentRepository;
use App\Repositories\ProfessionalRepository;
use App\Repositories\ServiceRepository;
use DateTimeImmutable;

final readonly class AppointmentService
{
    public function __construct(
        private Database $db,
        private AppointmentRepository $appointments,
        private ProfessionalRepository $professionals,
        private ServiceRepository $services,
        private AvailabilityService $availability,
        private Clock $clock,
        private int $cancellationMinHours,
    ) {
    }

    /**
     * Reserva un turno. El bloqueo sobre el profesional ordena las peticiones simultáneas:
     * la segunda espera, vuelve a comprobar la disponibilidad y recibe un 409.
     */
    public function book(
        User $client,
        int $serviceId,
        int $professionalId,
        DateTimeImmutable $startsAt,
        string $notes,
    ): Appointment {
        return $this->db->transaction(function () use ($client, $serviceId, $professionalId, $startsAt, $notes) {
            // Debe ser la primera lectura: InnoDB fija la "foto" de la transacción en la primera
            // lectura sin bloqueo, y aquí hace falta que sea posterior a obtener el bloqueo.
            $professional = $this->professionals->lock($professionalId);
            if ($professional === null || !$professional->isActive) {
                throw new ValidationException(['professional_id' => 'Este profesional no está disponible.']);
            }
            $service = $this->services->find($serviceId);
            if ($service === null || !$service->isActive) {
                throw new ValidationException(['service_id' => 'Este servicio no está disponible.']);
            }

            $range = TimeRange::fromDuration($startsAt, $service->durationMinutes);
            $this->availability->assertBookable($professionalId, $range);

            $id = $this->appointments->create($client->id, $serviceId, $professionalId, $range, $notes);
            $this->appointments->logStatusChange($id, $client->id, null, AppointmentStatus::Pending, null);

            return $this->get($id);
        });
    }

    /** Un cliente solo ve sus turnos; los ajenos se comportan como si no existieran. */
    public function getFor(User $user, int $id): Appointment
    {
        $appointment = $this->get($id);
        if (!$user->isAdmin() && $appointment->userId !== $user->id) {
            throw self::notFound();
        }

        return $appointment;
    }

    public function cancelOwn(User $client, int $id, ?string $reason): Appointment
    {
        return $this->transition($id, AppointmentStatus::Cancelled, $client, $reason, function (Appointment $a) use (
            $client,
        ): void {
            if ($a->userId !== $client->id) {
                throw self::notFound();
            }
            $deadline = $a->range->start->modify("-{$this->cancellationMinHours} hours");
            if (!$a->status->isFinal() && $this->clock->now() > $deadline) {
                throw HttpException::conflict(
                    'cancelacion_fuera_de_plazo',
                    "Solo puedes cancelar hasta {$this->cancellationMinHours} horas antes. Comunícate con el local.",
                );
            }
        });
    }

    public function changeStatus(User $admin, int $id, AppointmentStatus $to, ?string $reason): Appointment
    {
        return $this->transition($id, $to, $admin, $reason);
    }

    /** @param (callable(Appointment): void)|null $guard comprobaciones propias de quien hace el cambio */
    private function transition(
        int $id,
        AppointmentStatus $to,
        User $actor,
        ?string $reason,
        ?callable $guard = null,
    ): Appointment {
        return $this->db->transaction(function () use ($id, $to, $actor, $reason, $guard) {
            $appointment = $this->appointments->lock($id) ?? throw self::notFound();
            if ($guard !== null) {
                $guard($appointment);
            }

            $from = $appointment->status;
            if (!$from->canTransitionTo($to)) {
                throw HttpException::conflict(
                    'transicion_invalida',
                    "Un turno en estado «{$from->value}» no puede pasar a «{$to->value}».",
                );
            }
            if ($to->requiresStarted() && $this->clock->now() < $appointment->range->start) {
                throw HttpException::conflict(
                    'turno_no_iniciado',
                    "No se puede marcar como «{$to->value}» un turno que aún no empieza.",
                );
            }

            $this->appointments->updateStatus($id, $to);
            $this->appointments->logStatusChange($id, $actor->id, $from, $to, $reason);

            return $this->get($id);
        });
    }

    private function get(int $id): Appointment
    {
        return $this->appointments->find($id) ?? throw self::notFound();
    }

    private static function notFound(): HttpException
    {
        return HttpException::notFound('El turno no existe.');
    }
}
