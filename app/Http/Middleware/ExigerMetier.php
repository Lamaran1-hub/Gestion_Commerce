<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Réserve un écran métier (réparation, pharmacie...) aux boutiques dont le secteur correspond et dont la formule l'inclut. */
class ExigerMetier
{
    public function handle(Request $request, Closure $next, string $cle): Response
    {
        abort_unless(metier($cle), 404);

        return $next($request);
    }
}
