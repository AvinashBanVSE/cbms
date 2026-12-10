<?php

declare(strict_types=1);

use App\Http\SafeApiError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API-only: always render exceptions as JSON.
        $exceptions->shouldRenderJsonWhen(fn () => true);
        $exceptions->render(function (Throwable $error) {
            return SafeApiError::render($error);
        });
    })->create();
