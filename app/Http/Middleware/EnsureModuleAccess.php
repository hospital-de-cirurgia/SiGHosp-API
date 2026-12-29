<?php

namespace App\Http\Middleware;

use App\Modules\ModuleRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    public function __construct(private readonly ModuleRegistry $modules) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_if($this->modules->find($module) === null, 404, 'Módulo não encontrado.');

        $user = $request->user();
        $allowed = $user && (
            $user->canAccessModule($module)
            || (in_array($module, ['admin', 'comunicacao'], true) && $user->isAdmin())
        );
        abort_unless($allowed, 403, 'Você não possui acesso a este módulo.');

        return $next($request);
    }
}
