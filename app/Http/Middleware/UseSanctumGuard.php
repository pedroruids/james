<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Na API, quem manda um token é reconhecido mesmo nas rotas públicas (vê também
 * o que é seu); quem não manda continua como visitante.
 */
class UseSanctumGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $default = Auth::getDefaultDriver();
        Auth::shouldUse('sanctum');

        try {
            return $next($request);
        } finally {
            // Num processo que serve vários pedidos, o seguinte pode ser do site.
            Auth::shouldUse($default);
        }
    }
}
