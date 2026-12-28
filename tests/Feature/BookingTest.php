<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

final class BookingTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->clientId);
    }

    public function testBookingCreatesAPendingAppointmentAndTakesTheSlot(): void
    {
        self::assertSame(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00'], $this->freeTimes());

        $response = $this->book('10:00', ['notes' => 'Primera vez']);

        self::assertSame(201, $response['status']);
        self::assertSame('pendiente', $response['json']['data']['status']);
        self::assertSame('2026-01-06T11:00', $response['json']['data']['ends_at']);
        self::assertSame(['09:00', '11:00', '11:30', '12:00'], $this->freeTimes());
    }

    #[DataProvider('overlappingTimes')]
    public function testRejectsOverlaps(string $time): void
    {
        $this->book('10:00');
        $response = $this->actingAs($this->otherClientId)->book($time);

        self::assertSame(409, $response['status']);
        self::assertSame('horario_ocupado', $response['json']['error']['code']);
    }

    /** @return list<array{string}> */
    public static function overlappingTimes(): array
    {
        return [['09:30'], ['10:00'], ['10:30']];
    }

    public function testAllowsAdjacentTimesAndOtherProfessionals(): void
    {
        $this->book('10:00');

        self::assertSame(201, $this->book('09:00')['status']);
        self::assertSame(201, $this->book('11:00')['status']);
        self::assertSame(201, $this->book('10:00', ['professional_id' => $this->otherProfessionalId])['status']);
    }

    public function testCancellingFreesTheSlot(): void
    {
        $this->clock->time = $this->clock->time->modify('-1 day');
        $id = $this->book('10:00')['json']['data']['id'];
        $cancelled = $this->call('POST', "/api/appointments/{$id}/cancel", ['reason' => 'No puedo ir']);

        self::assertSame('cancelada', $cancelled['json']['data']['status']);
        self::assertSame(201, $this->book('10:00')['status']);
    }

    /** @param array<string, mixed> $overrides */
    #[DataProvider('invalidBookings')]
    public function testRejectsInvalidBookings(array $overrides, string $field): void
    {
        $response = $this->book('10:00', $overrides);

        self::assertSame(422, $response['status']);
        self::assertSame([$field], array_keys($response['json']['error']['fields']));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidBookings(): iterable
    {
        yield 'en el pasado' => [['starts_at' => '2026-01-03T10:00'], 'starts_at'];
        yield 'antes de abrir' => [['starts_at' => '2026-01-06T08:00'], 'starts_at'];
        yield 'termina después del cierre' => [['starts_at' => '2026-01-06T12:30'], 'starts_at'];
        yield 'día cerrado' => [['starts_at' => '2026-01-11T10:00'], 'starts_at'];
        yield 'fuera de la grilla' => [['starts_at' => '2026-01-06T10:10'], 'starts_at'];
        yield 'demasiado lejos' => [['starts_at' => '2026-06-02T10:00'], 'starts_at'];
        yield 'fecha mal escrita' => [['starts_at' => 'mañana'], 'starts_at'];
        yield 'servicio inexistente' => [['service_id' => 999999], 'service_id'];
        yield 'profesional inexistente' => [['professional_id' => 999999], 'professional_id'];
    }

    public function testInactiveServiceCannotBeBooked(): void
    {
        self::$db->execute('UPDATE services SET is_active = 0');

        self::assertSame(422, $this->book('10:00')['status']);
        self::assertSame([], $this->call('GET', '/api/services')['json']['data']);
    }

    public function testClientsOnlySeeTheirOwnAppointments(): void
    {
        $id = $this->book('10:00')['json']['data']['id'];
        $this->actingAs($this->otherClientId);

        self::assertSame(0, $this->call('GET', '/api/appointments')['json']['meta']['total']);
        self::assertSame(404, $this->call('GET', "/api/appointments/{$id}")['status']);
        self::assertSame(404, $this->call('POST', "/api/appointments/{$id}/cancel")['status']);
    }

    public function testClientCannotCancelTooLate(): void
    {
        $id = $this->book('10:00')['json']['data']['id'];
        $this->clock->time = $this->clock->time->modify('+3 hours');
        $response = $this->call('POST', "/api/appointments/{$id}/cancel");

        self::assertSame(409, $response['status']);
        self::assertSame('cancelacion_fuera_de_plazo', $response['json']['error']['code']);
    }
}
