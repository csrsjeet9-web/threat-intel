<?php

declare(strict_types=1);

namespace Tests\Support\Abac;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Finds controller actions that never make an authorization call.
 *
 * A route action passes when any of these is true:
 *   - the route has `can:` (Authorize) middleware;
 *   - the method body calls authorize(), Gate::authorize/allows/denies/check/inspect/any/none,
 *     ->can()/->cannot()/->canAny(), or whereAccessible();
 *   - a FormRequest parameter's authorize() method does one of those;
 *   - the action matches an allowlist pattern ("Class@method", Str::is).
 * Comments are stripped first, so a commented-out authorize() does not count.
 */
final class AuthorizationScanner
{
    private const string CALLS = '/(->|::)\s*(authorize|authorizeResource|can|cannot|canAny|whereAccessible)\s*\(|Gate::(authorize|allows|denies|check|inspect|any|none)\s*\(/';

    /**
     * @param  iterable<Route>  $routes
     * @param  list<string>  $allow
     * @param  list<string>  $namespaces  only controllers in these namespaces are checked
     * @return list<string>
     */
    public function violations(iterable $routes, array $allow, array $namespaces = ['App\\Http\\Controllers\\']): array
    {
        $violations = [];
        foreach ($routes as $route) {
            $action = $route->getActionName();
            if (! str_contains($action, '@')) {
                continue; // closures and view routes
            }
            [$class, $method] = explode('@', $action, 2);
            if (! Str::startsWith($class, $namespaces) || ! method_exists($class, $method)) {
                continue;
            }
            if (Str::is($allow, $action) || $this->hasCanMiddleware($route)) {
                continue;
            }
            $reflection = new ReflectionMethod($class, $method);
            if ($this->callsAuthorization($reflection) || $this->formRequestAuthorizes($reflection)) {
                continue;
            }
            $violations[] = implode('|', $route->methods()).' '.$route->uri().' -> '.$action;
        }

        return $violations;
    }

    private function hasCanMiddleware(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && (str_starts_with($middleware, 'can:') || str_contains($middleware, 'Middleware\\Authorize'))) {
                return true;
            }
        }

        return false;
    }

    private function formRequestAuthorizes(ReflectionMethod $method): bool
    {
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            if (! $type instanceof ReflectionNamedType || $type->isBuiltin() || ! is_subclass_of($type->getName(), FormRequest::class)) {
                continue;
            }
            $class = new ReflectionClass($type->getName());
            if ($class->hasMethod('authorize') && $this->callsAuthorization($class->getMethod('authorize'))) {
                return true;
            }
        }

        return false;
    }

    private function callsAuthorization(ReflectionFunctionAbstract $function): bool
    {
        $file = $function->getFileName();
        if ($file === false) {
            return false;
        }
        $lines = file($file);
        if ($lines === false) {
            return false;
        }
        $start = (int) $function->getStartLine();
        $end = (int) $function->getEndLine();
        $body = implode('', array_slice($lines, $start - 1, $end - $start + 1));

        $code = '';
        foreach (token_get_all('<?php '.$body) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        return preg_match(self::CALLS, $code) === 1;
    }
}
