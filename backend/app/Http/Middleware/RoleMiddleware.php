<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public static function normalizarRol(?string $rol): string
    {
        $clean = strtoupper(str_replace(['_', ' ', '-'], '', trim((string) $rol)));
        return match ($clean) {
            'ADMIN', 'ADMINISTRADOR', 'SECRETARIA' => 'ADMIN',
            'JEFEACADEMICO'                        => 'JEFE_ACADEMICO',
            'DOCENTE'                              => 'DOCENTE',
            'CAJERO'                               => 'CAJERO',
            'ALMACENERO'                           => 'ALMACENERO',
            'ESTUDIANTE'                           => 'ESTUDIANTE',
            default                                => strtoupper(trim((string) $rol)),
        };
    }

    public function handle(Request $request, Closure $next, string ...$rolesPermitidos): Response
    {
        $usuario = $request->user();
        if (!$usuario) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rolActual = self::normalizarRol($usuario->rol_usuario);
        $permitidosNorm = array_map(fn ($r) => self::normalizarRol($r), $rolesPermitidos);

        if (!in_array($rolActual, $permitidosNorm, true)) {
            return response()->json([
                'error' => 'Acceso denegado: no cuenta con permisos suficientes para esta operación.',
            ], 403);
        }

        return $next($request);
    }
}
