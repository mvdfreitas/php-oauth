<?php

declare(strict_types=1);

namespace App\Core;

use App\Attributes\Middleware;
use App\Attributes\Route;
use App\Contracts\MiddlewareInterface;
use App\Enums\HttpMethod;
use InvalidArgumentException;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;

final class Router
{
    /** @var list<array{method: string, pattern: string, handler: callable, middlewares: list<callable>}> */
    private array $routes = [];

    /** @var list<callable(Request, callable): Response> */
    private array $globalMiddlewares = [];

    public function __construct(private readonly ?Container $container = null)
    {
    }

    public function middleware(MiddlewareInterface $middleware): void
    {
        $this->globalMiddlewares[] = static fn(Request $request, callable $next): Response
            => $middleware->handle($request, $next);
    }

    /** @param list<callable> $middlewares */
    public function register(string $method, string $path, callable $handler, array $middlewares = []): void
    {
        $this->routes[] = [
            'method' => HttpMethod::normalize($method)->value,
            'pattern' => $this->compilePath($path),
            'handler' => $handler,
            'middlewares' => [...$this->globalMiddlewares, ...$middlewares],
        ];
    }

    public function registerController(string $controllerClass): void
    {
        $reflection = new ReflectionClass($controllerClass);

        if (!$reflection->isSubclassOf(Controller::class)) {
            throw new InvalidArgumentException(sprintf('%s deve estender %s', $controllerClass, Controller::class));
        }

        $classMiddlewares = $this->middlewaresFrom($reflection);

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === Controller::class) {
                continue;
            }

            $attributes = $method->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF);

            if ($attributes === []) {
                continue;
            }

            $middlewares = array_merge($classMiddlewares, $this->middlewaresFrom($method));

            foreach ($attributes as $attribute) {
                $route = $attribute->newInstance();
                $handler = fn(Request $request, mixed ...$parameters): mixed
                    => $this->resolveController($controllerClass, $request)->{$method->getName()}(...$parameters);

                $this->register($route->method, $route->path, $handler, $middlewares);
            }
        }
    }

    public function dispatch(Request $request): Response
    {
        $allowed = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $request->path(), $matches) !== 1) {
                continue;
            }

            $allowed[] = $route['method'];

            if ($route['method'] !== $request->method()) {
                continue;
            }

            $parameters = [];

            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    $parameters[$key] = rawurldecode($value);
                }
            }

            return $this->runPipeline($route['middlewares'], $request, $route['handler'], $parameters);
        }

        if ($allowed !== []) {
            return Response::json(
                ['error' => 'method_not_allowed'],
                405,
                ['Allow' => implode(', ', array_values(array_unique($allowed)))],
            );
        }

        return Response::json(['error' => 'not_found'], 404);
    }

    private function runPipeline(array $middlewares, Request $request, callable $handler, array $parameters): Response
    {
        $next = fn(Request $current): Response => $this->invoke($handler, $current, $parameters);

        foreach (array_reverse($middlewares) as $middleware) {
            $previous = $next;
            $next = static fn(Request $current): Response => $middleware($current, $previous);
        }

        return $next($request);
    }

    private function invoke(callable $handler, Request $request, array $parameters): Response
    {
        $result = $handler($request, ...array_values($parameters));

        return match (true) {
            $result instanceof Response => $result,
            $result === null => new Response(),
            default => Response::json($result),
        };
    }

    private function resolveController(string $controllerClass, Request $request): Controller
    {
        $controller = $this->container !== null
            ? $this->container->make($controllerClass, ['request' => $request])
            : new $controllerClass($request);

        if (!$controller instanceof Controller) {
            throw new InvalidArgumentException(sprintf('%s não é um Controller', $controllerClass));
        }

        return $controller;
    }

    private function middlewaresFrom(ReflectionClass|ReflectionMethod $target): array
    {
        $middlewares = [];

        foreach ($target->getAttributes(Middleware::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $class = $attribute->newInstance()->class;

            if (!class_exists($class) || !is_subclass_of($class, MiddlewareInterface::class)) {
                throw new InvalidArgumentException(sprintf('Middleware inválido: %s', $class));
            }

            $instance = new $class();
            $middlewares[] = static fn(Request $request, callable $next): Response => $instance->handle($request, $next);
        }

        return $middlewares;
    }

    private function compilePath(string $path): string
    {
        $path = $path === '' ? '/' : $path;
        $segments = preg_split('/(\{[a-zA-Z_][a-zA-Z0-9_]*\})/', $path, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($segments === false) {
            throw new InvalidArgumentException(sprintf('Rota inválida: %s', $path));
        }

        $pattern = '';

        foreach ($segments as $segment) {
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $segment, $matches) === 1) {
                $pattern .= '(?P<' . $matches[1] . '>[^/]+)';
                continue;
            }

            $pattern .= preg_quote($segment, '~');
        }

        return '~^' . $pattern . '$~';
    }
}
