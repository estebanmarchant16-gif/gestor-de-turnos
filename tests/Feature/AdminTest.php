<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

final class AdminTest extends ApiTestCase
{
    public function testStatusChangesFollowTheStateMachineAndAreAudited(): void
    {
        $id = $this->bookAsClient('10:00');
        $this->actingAs($this->adminId);

        $skipped = $this->changeStatus($id, 'completada');
        self::assertSame(409, $skipped['status']);
        self::assertSame('transicion_invalida', $skipped['json']['error']['code']);

        self::assertSame(200, $this->changeStatus($id, 'confirmada')['status']);
        self::assertSame('turno_no_iniciado', $this->changeStatus($id, 'no_asistio')['json']['error']['code']);

        $this->clock->time = $this->clock->time->modify('+2 days');
        self::assertSame(200, $this->changeStatus($id, 'no_asistio', 'No llegó')['status']);
        self::assertSame(409, $this->changeStatus($id, 'cancelada')['status']);

        $history = $this->call('GET', "/api/appointments/{$id}")['json']['history'];
        self::assertSame(
            [
                [null, 'pendiente', null, 'Ana Pérez'],
                ['pendiente', 'confirmada', null, 'Admin'],
                ['confirmada', 'no_asistio', 'No llegó', 'Admin'],
            ],
            array_map(static fn (array $entry) => [
                $entry['from_status'],
                $entry['to_status'],
                $entry['reason'],
                $entry['changed_by'],
            ], $history),
        );
    }

    public function testListFiltersAndPaginates(): void
    {
        $first = $this->bookAsClient('09:00');
        $this->bookAsClient('10:00', $this->otherClientId);
        $this->bookAsClient('11:00');
        $this->actingAs($this->adminId);
        $this->changeStatus($first, 'confirmada');

        self::assertSame(3, $this->total(''));
        self::assertSame(1, $this->total('status=confirmada'));
        self::assertSame(1, $this->total('client=bruno'));
        self::assertSame(0, $this->total('client=%25'), 'El comodín de LIKE debe tratarse como texto.');
        self::assertSame(3, $this->total('date_from=2026-01-06&date_to=2026-01-06'));
        self::assertSame(0, $this->total('date_from=2026-01-07'));
        self::assertSame(3, $this->total("service_id={$this->serviceId}"));
        self::assertSame(0, $this->total("professional_id={$this->otherProfessionalId}"));

        $page = $this->call('GET', '/api/admin/appointments?per_page=2&page=2')['json'];
        self::assertCount(1, $page['data']);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 3, 'pages' => 2], $page['meta']);
        self::assertSame(422, $this->call('GET', '/api/admin/appointments?status=otra')['status']);
    }

    public function testServicesCanBeCreatedAndDeactivated(): void
    {
        $this->actingAs($this->adminId);
        $data = [
            'name' => 'Barba',
            'description' => '',
            'duration_minutes' => 30,
            'price' => '8.50',
            'is_active' => true,
        ];
        $created = $this->call('POST', '/api/admin/services', $data);
        self::assertSame(201, $created['status']);
        self::assertCount(2, $this->call('GET', '/api/services')['json']['data']);

        $id = $created['json']['data']['id'];
        $this->call('PUT', "/api/admin/services/{$id}", [...$data, 'is_active' => false]);
        self::assertCount(1, $this->call('GET', '/api/services')['json']['data']);
        self::assertCount(2, $this->call('GET', '/api/admin/services')['json']['data']);

        $invalid = $this->call('POST', '/api/admin/services', [...$data, 'duration_minutes' => 0]);
        self::assertSame(422, $invalid['status']);
        self::assertSame(404, $this->call('PUT', '/api/admin/services/999999', $data)['status']);
    }

    public function testBlocksRemoveAvailability(): void
    {
        $this->actingAs($this->adminId);
        $block = $this->call('POST', '/api/admin/blocks', [
            'starts_at' => self::TUESDAY . 'T10:00',
            'ends_at' => self::TUESDAY . 'T12:00',
            'reason' => 'Mantenimiento',
        ]);
        self::assertSame(201, $block['status']);
        self::assertSame(['09:00', '12:00'], $this->freeTimes());
        self::assertSame(409, $this->actingAs($this->clientId)->book('10:30')['status']);

        $this->actingAs($this->adminId);
        $id = $block['json']['data']['id'];
        self::assertSame(204, $this->call('DELETE', "/api/admin/blocks/{$id}")['status']);
        self::assertCount(7, $this->freeTimes());
    }

    public function testCannotBlockAPeriodWithActiveAppointments(): void
    {
        $this->bookAsClient('10:00');
        $this->actingAs($this->adminId);
        $period = ['starts_at' => '2026-01-06T00:00', 'ends_at' => '2026-01-07T00:00', 'reason' => 'Feriado'];

        self::assertSame(409, $this->call('POST', '/api/admin/blocks', $period)['status']);
        $other = [...$period, 'professional_id' => $this->otherProfessionalId];
        self::assertSame(201, $this->call('POST', '/api/admin/blocks', $other)['status']);
    }

    public function testBusinessHoursDefineAvailability(): void
    {
        $this->actingAs($this->adminId);
        $tuesday = ['day_of_week' => 2, 'start_time' => '15:00', 'end_time' => '17:00', 'is_open' => true];

        self::assertSame(200, $this->call('PUT', '/api/admin/business-hours', ['days' => [$tuesday]])['status']);
        self::assertSame(['15:00', '15:30', '16:00'], $this->freeTimes());

        $this->call('PUT', '/api/admin/business-hours', ['days' => [[...$tuesday, 'is_open' => false]]]);
        self::assertSame([], $this->freeTimes());

        $inverted = [...$tuesday, 'end_time' => '14:00'];
        self::assertSame(422, $this->call('PUT', '/api/admin/business-hours', ['days' => [$inverted]])['status']);
    }

    private function bookAsClient(string $time, ?int $clientId = null): int
    {
        $response = $this->actingAs($clientId ?? $this->clientId)->book($time);
        self::assertSame(201, $response['status']);

        return $response['json']['data']['id'];
    }

    /** @return array{status: int, json: array<string, mixed>} */
    private function changeStatus(int $id, string $status, string $reason = ''): array
    {
        return $this->call('PATCH', "/api/admin/appointments/{$id}/status", [
            'status' => $status,
            'reason' => $reason,
        ]);
    }

    private function total(string $query): int
    {
        return $this->call('GET', "/api/admin/appointments?{$query}")['json']['meta']['total'];
    }
}
