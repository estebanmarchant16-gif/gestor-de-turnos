<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Models\Role;
use App\Services\AuthService;
use Closure;

/** Exige sesión iniciada y, si se indica, un rol concreto. */
final readonly class RequireAuth implements Middleware
{
    public function __construct(private AuthService $auth, private ?Role $role = null)
    {
    }

    public function process(Request $request, Closure $next): Response
    {
        $user = $this->auth->currentUser() ?? throw HttpException::unauthorized();
        if ($this->role !== null && $user->role !== $this->role) {
            throw HttpException::forbidden();
        }

        return $next($request->withUser($user));
    }
}
