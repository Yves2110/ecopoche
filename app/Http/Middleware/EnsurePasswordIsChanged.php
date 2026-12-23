<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            $allowed = [
                'logout',
                'profil.index',
                'profil.update.password',
                'admin.stop_impersonner',
            ];

            if (! $request->routeIs(...$allowed)) {
                return redirect()
                    ->route('profil.index')
                    ->with('warning', 'Veuillez définir un nouveau mot de passe avant de continuer.');
            }
        }

        return $next($request);
    }
}
