CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'client') NOT NULL DEFAULT 'client',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE services (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(100) NOT NULL,
    description      VARCHAR(500) NOT NULL DEFAULT '',
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    price            DECIMAL(10, 2) NOT NULL,
    is_active        BOOLEAN NOT NULL DEFAULT TRUE,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_services_duration CHECK (duration_minutes > 0),
    CONSTRAINT chk_services_price CHECK (price >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- El recurso que se reserva. Dos turnos solo chocan si son del mismo profesional.
CREATE TABLE professionals (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(100) NOT NULL,
    is_active  BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Una fila por día de la semana: 0 = domingo ... 6 = sábado, como date('w') en PHP.
CREATE TABLE business_hours (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    day_of_week TINYINT UNSIGNED NOT NULL,
    start_time  TIME NOT NULL,
    end_time    TIME NOT NULL,
    is_open     BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id),
    UNIQUE KEY uq_business_hours_day (day_of_week),
    CONSTRAINT chk_business_hours_day CHECK (day_of_week BETWEEN 0 AND 6),
    CONSTRAINT chk_business_hours_range CHECK (end_time > start_time)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Feriados, mantenimiento, vacaciones. Sin profesional, el bloqueo afecta a todo el local.
CREATE TABLE blocked_periods (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    professional_id INT UNSIGNED NULL,
    starts_at       DATETIME NOT NULL,
    ends_at         DATETIME NOT NULL,
    reason          VARCHAR(255) NOT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_blocked_periods_range (starts_at, ends_at),
    CONSTRAINT fk_blocked_periods_professional FOREIGN KEY (professional_id) REFERENCES professionals (id),
    CONSTRAINT chk_blocked_periods_range CHECK (ends_at > starts_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

CREATE TABLE appointments (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    service_id      INT UNSIGNED NOT NULL,
    professional_id INT UNSIGNED NOT NULL,
    starts_at       DATETIME NOT NULL,
    ends_at         DATETIME NOT NULL,
    status          ENUM('pendiente', 'confirmada', 'completada', 'cancelada', 'no_asistio') NOT NULL DEFAULT 'pendiente',
    notes           VARCHAR(500) NOT NULL DEFAULT '',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_appointments_agenda (professional_id, starts_at, ends_at),
    KEY idx_appointments_user (user_id, starts_at),
    KEY idx_appointments_status (status, starts_at),
    CONSTRAINT fk_appointments_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_appointments_service FOREIGN KEY (service_id) REFERENCES services (id),
    CONSTRAINT fk_appointments_professional FOREIGN KEY (professional_id) REFERENCES professionals (id),
    CONSTRAINT chk_appointments_range CHECK (ends_at > starts_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;

-- Auditoría: quién cambió el estado, cuándo y por qué. from_status es NULL al crear el turno.
CREATE TABLE appointment_status_logs (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id INT UNSIGNED NOT NULL,
    changed_by     INT UNSIGNED NOT NULL,
    from_status    ENUM('pendiente', 'confirmada', 'completada', 'cancelada', 'no_asistio') NULL,
    to_status      ENUM('pendiente', 'confirmada', 'completada', 'cancelada', 'no_asistio') NOT NULL,
    reason         VARCHAR(255) NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_status_logs_appointment (appointment_id, id),
    CONSTRAINT fk_status_logs_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id),
    CONSTRAINT fk_status_logs_user FOREIGN KEY (changed_by) REFERENCES users (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4;
