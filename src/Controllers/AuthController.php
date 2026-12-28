<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Clock;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Models\User;
use App\Services\AuthService;

final readonly class AuthController
{
    public function __construct(private AuthService $auth, private Session $session, private Clock $clock)
    {
    }

    public function me(Request $request): Response
    {
        return $this->sessionResponse($this->auth->currentUser());
    }

    public function register(Request $request): Response
    {
        $input = new Validator($request->body);
        $name = $input->string('name', 100, 2);
        $email = $input->email('email');
        $password = $input->newPassword('password');
        $input->validate();

        return $this->sessionResponse($this->auth->register($name, $email, $password), 201);
    }

    public function login(Request $request): Response
    {
        $input = new Validator($request->body);
        $email = $input->email('email');
        $password = $request->body['password'] ?? '';
        if (!is_string($password) || $password === '') {
            $input->fail('password', 'Este campo es obligatorio.');
        }
        $input->validate();

        return $this->sessionResponse($this->auth->login($email, (string) $password));
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        return $this->sessionResponse(null);
    }

    /** El token CSRF cambia al entrar y al salir, así que siempre se devuelve el vigente. */
    private function sessionResponse(?User $user, int $status = 200): Response
    {
        return Response::json([
            'user' => $user,
            'csrf_token' => $this->session->csrfToken(),
            'today' => $this->clock->now()->format('Y-m-d'),
        ], $status);
    }
}
