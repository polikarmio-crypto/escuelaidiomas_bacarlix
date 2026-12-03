<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class AuthTokenMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['error' => 'No autenticado. Se requiere token de acceso.'], 401);
        }

        $tokenData = Cache::get("auth_token:{$token}");
        if (!$tokenData || empty($tokenData['id_usuario'])) {
            return response()->json(['error' => 'Token inválido o expirado.'], 401);
        }

        $usuario = Usuario::find($tokenData['id_usuario']);
        if (!$usuario || strtolower((string) $usuario->estado_usuario) !== 'activo') {
            return response()->json(['error' => 'Cuenta institucional inactiva o dada de baja.'], 403);
        }

        $request->setUserResolver(fn () => $usuario);

        return $next($request);
    }
}
