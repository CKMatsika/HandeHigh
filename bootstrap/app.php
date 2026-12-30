<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'audit' => \App\Http\Middleware\AuditMiddleware::class,
            'smart.rules' => \App\Http\Middleware\SmartRulesMiddleware::class,
            'currency' => \App\Http\Middleware\CurrencyMiddleware::class,
            'tenant' => \App\Http\Middleware\ResolveTenant::class,
        ]);
        
        // Register currency & first-login password change middleware globally for web routes
        $middleware->web(append: [
            \App\Http\Middleware\CurrencyMiddleware::class,
            \App\Http\Middleware\EnsurePasswordChanged::class,
        ]);

        $middleware->appendToPriorityList(
            [
                \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
                \Illuminate\Auth\Middleware\Authenticate::class,
            ],
            \App\Http\Middleware\ResolveTenant::class
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
