<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeZone;

final readonly class Config
{
    public function __construct(
        public bool $debug,
        public DateTimeZone $timezone,
        public bool $secureCookies,
        public string $dbHost,
        public int $dbPort,
        public string $dbName,
        public string $dbUser,
        public string $dbPassword,
        public int $slotStepMinutes,
        public int $bookingMaxDays,
        public int $cancellationMinHours,
        public string $clientIpHeader = '',
        public bool $demo = false,
    ) {
    }

    public static function fromEnv(Env $env): self
    {
        return new self(
            debug: $env->string('APP_ENV', 'production') === 'development',
            timezone: new DateTimeZone($env->string('APP_TIMEZONE', 'UTC')),
            secureCookies: $env->bool('SESSION_SECURE', false),
            dbHost: $env->string('DB_HOST', '127.0.0.1'),
            dbPort: $env->int('DB_PORT', 3306),
            dbName: $env->string('DB_NAME'),
            dbUser: $env->string('DB_USER'),
            dbPassword: $env->string('DB_PASSWORD'),
            slotStepMinutes: max(5, $env->int('SLOT_STEP_MINUTES', 30)),
            bookingMaxDays: $env->int('BOOKING_MAX_DAYS', 60),
            cancellationMinHours: $env->int('CANCELLATION_MIN_HOURS', 24),
            clientIpHeader: $env->string('CLIENT_IP_HEADER', ''),
            demo: $env->bool('DEMO_MODE', false),
        );
    }
}
