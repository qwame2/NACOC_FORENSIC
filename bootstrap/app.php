<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->web(append: [
            \App\Http\Middleware\EnforceStaffAccountStatus::class,
            \App\Http\Middleware\LogStaffActivity::class,
            \App\Http\Middleware\InjectFaviconMiddleware::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'api/*',
            'login',
            'logout',
            'cases',
            'cases/*',
            'Forensic_Head/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
