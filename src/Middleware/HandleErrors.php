<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use Closure;
use Throwable;

/** Convierte cualquier excepción en una respuesta JSON con la misma forma. */
final readonly class HandleErrors implements Middleware
{
    public function __construct(private bool $debug)
    {
    }

    public function process(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } catch (Throwable $e) {
            return self::render($e, $this->debug);
        }
    }

    public static function render(Throwable $e, bool $debug): Response
    {
        if ($e instanceof HttpException) {
            $error = ['code' => $e->errorCode, 'message' => $e->getMessage()];
            if ($e instanceof ValidationException) {
                $error['fields'] = $e->errors;
            }

            return Response::json(['error' => $error], $e->status)->withHeaders($e->headers);
        }

        error_log((string) $e);

        return Response::json(['error' => [
            'code' => 'error_interno',
            'message' => $debug ? $e->getMessage() : 'Ocurrió un error inesperado. Inténtalo de nuevo.',
        ]], 500);
    }
}
