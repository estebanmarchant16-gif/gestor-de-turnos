<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Exceptions\HttpException;
use Closure;

/** Exige en toda petición que modifica datos el token entregado por GET /api/auth/me. */
final readonly class VerifyCsrf implements Middleware
{
    public function __construct(private Session $session)
    {
    }

    public function process(Request $request, Closure $next): Response
    {
        $safe = in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true);
        if (!$safe && !hash_equals($this->session->csrfToken(), $request->header('X-CSRF-Token'))) {
            throw new HttpException(403, 'csrf_invalido', 'La sesión caducó. Recarga la página e inténtalo de nuevo.');
        }

        return $next($request);
    }
}
