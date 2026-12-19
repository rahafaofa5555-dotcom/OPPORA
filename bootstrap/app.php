<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ExpireIdleSession;
use App\Http\Middleware\UseProxyClientIpHeader;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(UseProxyClientIpHeader::class);
        $middleware->append(AddSecurityHeaders::class);
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->web(append: [ExpireIdleSession::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ExpireIdleSession::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
