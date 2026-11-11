<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * @param  string  ...$roles  admin|expert
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_active) {
            abort(Response::HTTP_FORBIDDEN);
        }

        if ($roles === [] || ! in_array($user->role, $roles, true)) {
            // Admins following old e-mail links to /expert/rechnungen/{id} → admin invoice.
            if (in_array('expert', $roles, true)
                && $user->isAdmin()
                && $request->routeIs('expert.invoices.show')
                && $request->route('invoice')) {
                return redirect()->route('admin.invoices.show', $request->route('invoice'));
            }

            abort(Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
