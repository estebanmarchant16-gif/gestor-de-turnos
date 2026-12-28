<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use App\Exceptions\ValidationException;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testCollectsOneErrorPerInvalidField(): void
    {
        $input = new Validator([
            'name' => '   ',
            'email' => 'no-es-un-correo',
            'date' => '2026-02-31',
            'time' => '25:00',
            'price' => '10.999',
            'amount' => ['1'],
        ]);
        $input->string('name', 100);
        $input->email('email');
        $input->date('date', new DateTimeZone('UTC'));
        $input->time('time');
        $input->price('price');
        $input->int('amount', 1, 10);

        try {
            $input->validate();
            self::fail('Se esperaba una ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(['name', 'email', 'date', 'time', 'price', 'amount'], array_keys($e->errors));
        }
    }

    public function testNormalizesValidValues(): void
    {
        $input = new Validator(['name' => '  Ana ', 'email' => ' ANA@Test.dev ', 'price' => 12.5]);

        self::assertSame('Ana', $input->string('name', 100));
        self::assertSame('ana@test.dev', $input->email('email'));
        self::assertSame('12.5', $input->price('price'));
        $input->validate();
    }
}
