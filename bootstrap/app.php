<?php

require __DIR__.'/force-dotenv-db.php';

use App\Http\Middleware\CheckActive;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Headers de sécurité HTTP sur toutes les réponses
        $middleware->append(SecurityHeaders::class);

        $middleware->validateCsrfTokens(except: ['cron']);

        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && $trustedProxies !== '') {
            $middleware->trustProxies(at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)));
        }

        // Désactiver la vérification CSRF en environnement de test
        if (env('APP_ENV') === 'testing') {
            $middleware->validateCsrfTokens(except: ['*']);
        }

        $middleware->alias([
            'role' => CheckRole::class,
            'active' => CheckActive::class,
            'password.changed' => EnsurePasswordIsChanged::class,
        ]);

        $middleware->appendToGroup('web', [
            CheckActive::class,
            EnsurePasswordIsChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (HttpException $e, Request $request) {
            $code = $e->getStatusCode();
            if (in_array($code, [403, 404, 429, 500]) && ! $request->expectsJson()) {
                return response()->view("errors.{$code}", ['exception' => $e], $code);
            }
        });
    })
    ->create();
