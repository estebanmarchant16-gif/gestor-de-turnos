<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use App\Exceptions\HttpException;
use App\Models\Role;
use App\Models\User;
use App\Repositories\UserRepository;
use PDOException;
use RuntimeException;

final readonly class AuthService
{
    private const DUPLICATE_ENTRY = 1062;

    private const HASH_COST = 12;

    /** Hash de una contraseña al azar, con el mismo costo que los reales. */
    private const DUMMY_HASH = '$2y$12$MnimjQ44va3GF5OJsAbm6eLkQiKbowTGRIu.6CpysQPIeSbkBri2u';

    public function __construct(
        private UserRepository $users,
        private Session $session,
        private LoginThrottle $throttle,
    ) {
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => self::HASH_COST]);
    }

    /** Se consulta la base en cada petición, así un cambio de rol se aplica de inmediato. */
    public function currentUser(): ?User
    {
        $id = $this->session->userId();

        return $id === null ? null : $this->users->find($id);
    }

    /** Quien se registra por la web siempre es cliente; el rol no se acepta como dato de entrada. */
    public function register(string $name, string $email, string $password): User
    {
        try {
            $id = $this->users->create($name, $email, self::hashPassword($password), Role::Client);
        } catch (PDOException $e) {
            // El índice único decide, sin una consulta previa que dejaría una carrera abierta.
            if (($e->errorInfo[1] ?? null) === self::DUPLICATE_ENTRY) {
                throw HttpException::conflict('correo_en_uso', 'Ya existe una cuenta con ese correo.');
            }
            throw $e;
        }
        $this->session->login($id);

        return $this->users->find($id) ?? throw new RuntimeException('No se pudo leer el usuario recién creado.');
    }

    public function login(string $email, string $password, string $ip): User
    {
        $this->throttle->registerAttempt($email, $ip);
        $user = $this->users->findByEmail($email);
        // Con un correo desconocido se hace el mismo trabajo, para que el tiempo de respuesta
        // no revele qué correos están registrados.
        $matches = password_verify($password, $user->passwordHash ?? self::DUMMY_HASH);
        if ($user === null || !$matches) {
            throw HttpException::unauthorized('El correo o la contraseña no son correctos.');
        }
        $this->throttle->clear($email, $ip);
        $this->session->login($user->id);

        return $user;
    }

    public function logout(): void
    {
        $this->session->logout();
    }
}
