<?php

use App\Domain\Growth\Attribution;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias(['role' => RoleMiddleware::class, 'permission' => PermissionMiddleware::class]);
        $middleware->api(prepend: SetLocale::class);
        // The website writes this one itself.
        $middleware->encryptCookies(except: [Attribution::COOKIE]);
        // The website shows its own login pages; the API only answers 401.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Every API error carries a stable `code` that the frontend can translate.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if ($request->is('api/*') && $response instanceof JsonResponse) {
                $code = match ($response->getStatusCode()) {
                    401 => 'unauthenticated',
                    403 => 'forbidden',
                    404 => 'not_found',
                    405 => 'method_not_allowed',
                    419 => 'session_expired',
                    422 => 'validation_failed',
                    429 => 'too_many_requests',
                    default => $response->isServerError() ? 'server_error' : 'request_failed',
                };

                $response->setData(['code' => $code, ...$response->getData(true)]);
            }

            return $response;
        });
    })->create();
