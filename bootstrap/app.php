<?php

use App\Http\Middleware\BlockMaliciousPayloads;
use App\Http\Middleware\CheckPlatformMaintenance;
use App\Http\Middleware\EnforceHttps;
use App\Http\Middleware\EnsureApiRole;
use App\Http\Middleware\EnsureInstitutionPermission;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'api.role' => EnsureApiRole::class,
            'institution.permission' => EnsureInstitutionPermission::class,
        ]);

        $middleware->append([
            EnforceHttps::class,
            SecurityHeaders::class,
            BlockMaliciousPayloads::class,
            CheckPlatformMaintenance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof HttpExceptionInterface) {
                return null;
            }

            Log::error('Unhandled API exception', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'path' => $request->path(),
                'method' => $request->method(),
                'user_id' => $request->user()?->id,
                'ip' => $request->ip(),
            ]);

            if (! config('app.debug')) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'server_error',
                    'message' => 'সার্ভারে সাময়িক সমস্যা হয়েছে। অনুগ্রহ করে কিছুক্ষণ পর আবার চেষ্টা করুন।',
                ], 500);
            }

            return null;
        });
    })->create();
