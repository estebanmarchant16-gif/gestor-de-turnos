<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\HttpException;
use App\Middleware\Middleware;
use Closure;

final class Router
{
    /** @var list<array{string, string, Closure(Request): Response, list<Middleware>}> */
    private array $routes = [];

    /**
     * @param Closure(Request): Response $handler
     * @param list<Middleware> $middleware
     */
    public function add(string $method, string $pattern, Closure $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?<$1>[1-9][0-9]{0,8})', $pattern) . '$#D';
        $this->routes[] = [$method, $regex, $handler, $middleware];
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];
        foreach ($this->routes as [$method, $regex, $handler, $middleware]) {
            if (preg_match($regex, $request->path, $matches) !== 1) {
                continue;
            }
            if ($method !== $request->method) {
                $allowed[] = $method;
                continue;
            }
            $params = array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY);

            return self::pipeline($middleware, $handler)($request->withParams($params));
        }

        throw $allowed === []
            ? HttpException::notFound('La ruta solicitada no existe.')
            : HttpException::methodNotAllowed(array_values(array_unique($allowed)));
    }

    /**
     * Encadena los middleware en orden, con el controlador al final.
     *
     * @param list<Middleware> $middleware
     * @param Closure(Request): Response $handler
     * @return Closure(Request): Response
     */
    public static function pipeline(array $middleware, Closure $handler): Closure
    {
        foreach (array_reverse($middleware) as $layer) {
            $next = $handler;
            $handler = static fn (Request $request): Response => $layer->process($request, $next);
        }

        return $handler;
    }
}
