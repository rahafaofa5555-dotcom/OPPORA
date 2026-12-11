<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user('web');

        abort_if($user === null, 401);
        abort_unless(in_array($role, ['student', 'company'], true) && $user->role === $role, 403);

        return $next($request);
    }
}
