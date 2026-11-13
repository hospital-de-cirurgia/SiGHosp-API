<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permite abrir o PDF no navegador (sem header Authorization) passando ?token=.
 * Só age em rotas /pdf e só se o header ainda não veio.
 */
class LiftBearerFromQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            ! $request->headers->has('Authorization')
            && is_string($request->query('token'))
            && $request->query('token') !== ''
            && str_ends_with($request->path(), '/pdf')
        ) {
            $request->headers->set('Authorization', 'Bearer '.$request->query('token'));
        }

        return $next($request);
    }
}
