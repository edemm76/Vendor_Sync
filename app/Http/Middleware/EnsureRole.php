<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if ($user && $user->hasRole(...$roles)) return $next($request);
        // Suppliers only have the portal; send them there instead of an error page.
        if ($user?->isSupplier() && $request->isMethod('GET')) return redirect()->route('portal.orders.index');
        abort(403, 'Your account does not have access to this page.');
    }
}
