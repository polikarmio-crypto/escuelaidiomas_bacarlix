<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PersonalAdministrativo;
use App\Models\Usuario;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class PersonalAdministrativoController extends Controller
{
    private const ROLES_PERMITIDOS_ACCESO = ['ADMIN', 'JEFE_ACADEMICO'];
    private const ROLES_VALIDOS           = ['administrador', 'jefe_academico', 'cajero', 'almacenero'];
    private const ROLES_JEFE              = ['cajero', 'almacenero'];

    private function normalizarRolSistema(?string $rol): string
    {
        return \App\Http\Middleware\RoleMiddleware::normalizarRol($rol);
    }

    private function autenticarSolicitante(Request $request): ?array
    {
        $usuario = $request->user();

        if (!$usuario instanceof Usuario || strtolower((string) $usuario->estado_usuario) !== 'activo') {
            return null;
        }

        $rolNorm = $this->normalizarRolSistema($usuario->rol_usuario);

        return ['usuario' => $usuario, 'rol' => $rolNorm];
    }

    private function puedeGestionarRol(string $rolSolicitante, string $rolObjetivo): bool
    {
        $rolObj = strtolower(trim($rolObjetivo));
        if ($rolSolicitante === 'ADMIN') {
            return in_array($rolObj, self::ROLES_VALIDOS, true);
        }
        if ($rolSolicitante === 'JEFE_ACADEMICO') {
            return in_array($rolObj, self::ROLES_JEFE, true);
        }
        return false;
    }

    public function index(Request $request)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        if (!in_array($auth['rol'], self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado. Se requiere rol Administrador o Jefe Académico.'], 403);
        }

        $query = PersonalAdministrativo::query()
            ->select([
                'id',
                'usuario_id',
                'nombres',
                'apellidos',
                'grado_cargo',
                'ci',
                'telefono',
                'email',
                'rol',
                'area_asignada',
                'estado',
                'created_at',
                'updated_at',
            ])
            ->with('usuario:id_usuario,email_usuario,rol_usuario,estado_usuario,ultimo_acceso_usuario');

        if ($request->filled('rol')) {
            $query->where('rol', strtolower(trim($request->rol)));
        }

        if ($request->filled('estado')) {
            $query->where('estado', strtolower(trim($request->estado)));
        }

        $s = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($s !== '') {
            $query->where(function ($q) use ($s) {
                $q->where('nombres', 'ilike', "%{$s}%")
                  ->orWhere('apellidos', 'ilike', "%{$s}%")
                  ->orWhere('ci', 'ilike', "%{$s}%")
                  ->orWhere('email', 'ilike', "%{$s}%")
                  ->orWhere('grado_cargo', 'ilike', "%{$s}%")
                  ->orWhere('area_asignada', 'ilike', "%{$s}%");
            });
        }

        $query->orderBy('apellidos')->orderBy('nombres')->orderBy('id');

        return response()->json(BatchPaginator::paginate($query, $request));
    }

    public function show(Request $request, $id)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        if (!in_array($auth['rol'], self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado.'], 403);
        }

        $personal = PersonalAdministrativo::with('usuario:id_usuario,email_usuario,rol_usuario,estado_usuario,ultimo_acceso_usuario')
            ->find((int) $id);

        if (!$personal) {
            return response()->json(['error' => 'Registro de personal no encontrado.'], 404);
        }

        return response()->json(['data' => $personal]);
    }

    public function store(Request $request)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rolSolicitante = $auth['rol'];
        $solicitante    = $auth['usuario'];

        if (!in_array($rolSolicitante, self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado.'], 403);
        }

        $rolObjetivo = strtolower(trim((string) $request->input('rol', '')));
        if (!in_array($rolObjetivo, self::ROLES_VALIDOS, true)) {
            return response()->json(['error' => 'Rol no válido.'], 422);
        }

        if (!$this->puedeGestionarRol($rolSolicitante, $rolObjetivo)) {
            return response()->json([
                'error' => "Permisos insuficientes: su rol ({$rolSolicitante}) no puede crear cuentas con rol {$rolObjetivo}."
            ], 403);
        }

        $validated = $request->validate([
            'nombres'       => 'required|string|min:2|max:60',
            'apellidos'     => 'required|string|min:2|max:60',
            'grado_cargo'   => 'nullable|string|max:60',
            'ci'            => ['required', 'string', 'regex:/^\d{6,10}$/', 'unique:personal_administrativo,ci'],
            'telefono'      => ['required', 'string', 'regex:/^\d{8}$/'],
            'email'         => 'required|email|max:120|unique:personal_administrativo,email|unique:usuario,email_usuario',
            'rol'           => 'required|in:administrador,jefe_academico,cajero,almacenero',
            'area_asignada' => 'nullable|string|max:60',
            'password'      => 'required|string|min:8',
        ], [
            'ci.regex'       => 'El CI debe tener entre 6 y 10 dígitos numéricos.',
            'telefono.regex' => 'El teléfono debe tener exactamente 8 dígitos numéricos.',
            'password.min'   => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        $personal = DB::transaction(function () use ($validated, $rolObjetivo, $solicitante, $rolSolicitante) {
            $nombreCompleto = trim(
                (!empty($validated['grado_cargo']) ? $validated['grado_cargo'] . ' ' : '')
                . $validated['nombres'] . ' ' . $validated['apellidos']
            );

            $usuario = Usuario::create([
                'nombre_usuario'   => mb_substr($nombreCompleto, 0, 100),
                'email_usuario'    => strtolower(trim($validated['email'])),
                'password_usuario' => Hash::make($validated['password']),
                'rol_usuario'      => $this->normalizarRolSistema($rolObjetivo),
                'estado_usuario'   => 'Activo',
            ]);

            $registro = PersonalAdministrativo::create([
                'usuario_id'    => $usuario->id_usuario,
                'nombres'       => trim($validated['nombres']),
                'apellidos'     => trim($validated['apellidos']),
                'grado_cargo'   => $validated['grado_cargo'] ? trim($validated['grado_cargo']) : null,
                'ci'            => trim($validated['ci']),
                'telefono'      => trim($validated['telefono']),
                'email'         => strtolower(trim($validated['email'])),
                'rol'           => $rolObjetivo,
                'area_asignada' => $validated['area_asignada'] ? trim($validated['area_asignada']) : null,
                'estado'        => 'activo',
            ]);

            AuditLogger::auth(
                AuditLogger::LEVEL_AUDIT,
                'PERSONAL_CREADO',
                [
                    'creado_por_id'  => $solicitante->id_usuario,
                    'creado_por_rol' => $rolSolicitante,
                    'personal_id'    => $registro->id,
                    'usuario_id'     => $usuario->id_usuario,
                    'email'          => $registro->email,
                    'rol_asignado'   => $rolObjetivo,
                ],
                $solicitante->id_usuario,
                'personal_administrativo',
                $registro->id
            );

            return $registro->load('usuario:id_usuario,email_usuario,rol_usuario,estado_usuario,ultimo_acceso_usuario');
        });

        return response()->json([
            'message' => 'Personal administrativo registrado exitosamente.',
            'data'    => $personal,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rolSolicitante = $auth['rol'];
        $solicitante    = $auth['usuario'];

        if (!in_array($rolSolicitante, self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado.'], 403);
        }

        $personal = PersonalAdministrativo::find((int) $id);
        if (!$personal) {
            return response()->json(['error' => 'Registro de personal no encontrado.'], 404);
        }

        if (!$this->puedeGestionarRol($rolSolicitante, $personal->rol)) {
            return response()->json(['error' => 'No tiene permiso para editar a un funcionario de rango igual o superior.'], 403);
        }

        $rolNuevo = $request->filled('rol')
            ? strtolower(trim($request->input('rol')))
            : $personal->rol;

        if (!$this->puedeGestionarRol($rolSolicitante, $rolNuevo)) {
            return response()->json(['error' => "No puede asignar el rol {$rolNuevo}."], 403);
        }

        $usuarioId = $personal->usuario_id;
        $uniqueUserEmailRule = $usuarioId
            ? 'unique:usuario,email_usuario,' . $usuarioId . ',id_usuario'
            : 'unique:usuario,email_usuario';

        $validated = $request->validate([
            'nombres'       => 'sometimes|required|string|min:2|max:60',
            'apellidos'     => 'sometimes|required|string|min:2|max:60',
            'grado_cargo'   => 'nullable|string|max:60',
            'ci'            => ['sometimes', 'required', 'string', 'regex:/^\d{6,10}$/', 'unique:personal_administrativo,ci,' . $personal->id],
            'telefono'      => ['sometimes', 'required', 'string', 'regex:/^\d{8}$/'],
            'email'         => ['sometimes', 'required', 'email', 'max:120', 'unique:personal_administrativo,email,' . $personal->id, $uniqueUserEmailRule],
            'rol'           => 'sometimes|required|in:administrador,jefe_academico,cajero,almacenero',
            'area_asignada' => 'nullable|string|max:60',
            'password'      => 'nullable|string|min:8',
        ], [
            'ci.regex'       => 'El CI debe tener entre 6 y 10 dígitos numéricos.',
            'telefono.regex' => 'El teléfono debe tener exactamente 8 dígitos numéricos.',
            'password.min'   => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        DB::transaction(function () use ($personal, $validated, $rolNuevo, $solicitante) {
            $datosAnteriores = $personal->toArray();

            $personal->update([
                'nombres'       => array_key_exists('nombres', $validated) ? trim($validated['nombres']) : $personal->nombres,
                'apellidos'     => array_key_exists('apellidos', $validated) ? trim($validated['apellidos']) : $personal->apellidos,
                'grado_cargo'   => array_key_exists('grado_cargo', $validated) ? ($validated['grado_cargo'] ? trim($validated['grado_cargo']) : null) : $personal->grado_cargo,
                'ci'            => array_key_exists('ci', $validated) ? trim($validated['ci']) : $personal->ci,
                'telefono'      => array_key_exists('telefono', $validated) ? trim($validated['telefono']) : $personal->telefono,
                'email'         => array_key_exists('email', $validated) ? strtolower(trim($validated['email'])) : $personal->email,
                'rol'           => $rolNuevo,
                'area_asignada' => array_key_exists('area_asignada', $validated) ? ($validated['area_asignada'] ? trim($validated['area_asignada']) : null) : $personal->area_asignada,
            ]);

            if ($personal->usuario_id) {
                $usuario = Usuario::find($personal->usuario_id);
                if ($usuario) {
                    $nombreCompleto = trim(
                        ($personal->grado_cargo ? $personal->grado_cargo . ' ' : '')
                        . $personal->nombres . ' ' . $personal->apellidos
                    );
                    $updateUsuario = [
                        'nombre_usuario' => mb_substr($nombreCompleto, 0, 100),
                        'email_usuario'  => $personal->email,
                        'rol_usuario'    => $this->normalizarRolSistema($rolNuevo),
                    ];
                    if (!empty($validated['password'])) {
                        $updateUsuario['password_usuario'] = Hash::make($validated['password']);
                    }
                    $usuario->update($updateUsuario);
                }
            }

            AuditLogger::auth(
                AuditLogger::LEVEL_AUDIT,
                'PERSONAL_ACTUALIZADO',
                [
                    'editado_por_id'   => $solicitante->id_usuario,
                    'personal_id'      => $personal->id,
                    'datos_anteriores' => $datosAnteriores,
                    'datos_nuevos'     => $personal->fresh()->toArray(),
                ],
                $solicitante->id_usuario,
                'personal_administrativo',
                $personal->id
            );
        });

        return response()->json([
            'message' => 'Datos de personal actualizados correctamente.',
            'data'    => $personal->fresh()->load('usuario:id_usuario,email_usuario,rol_usuario,estado_usuario,ultimo_acceso_usuario'),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        return $this->baja($request, $id);
    }

    public function baja(Request $request, $id)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rolSolicitante = $auth['rol'];
        $solicitante    = $auth['usuario'];

        if (!in_array($rolSolicitante, self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado.'], 403);
        }

        $personal = PersonalAdministrativo::find((int) $id);
        if (!$personal) {
            return response()->json(['error' => 'Registro de personal no encontrado.'], 404);
        }

        if ($personal->usuario_id && $personal->usuario_id === $solicitante->id_usuario) {
            return response()->json(['error' => 'No puede dar de baja su propia cuenta activa.'], 422);
        }

        if (!$this->puedeGestionarRol($rolSolicitante, $personal->rol)) {
            return response()->json(['error' => 'No tiene permiso para dar de baja a un funcionario de este rango.'], 403);
        }

        $motivo = trim((string) $request->input('motivo', 'Baja por cambio de destino o despido'));

        DB::transaction(function () use ($personal, $solicitante, $motivo) {
            $personal->update(['estado' => 'baja']);
            $personal->delete();

            if ($personal->usuario_id) {
                Usuario::where('id_usuario', $personal->usuario_id)->update(['estado_usuario' => 'Baja']);

                if (Schema::hasTable('personal_access_tokens')) {
                    DB::table('personal_access_tokens')
                        ->where('tokenable_id', $personal->usuario_id)
                        ->delete();
                }
            }

            AuditLogger::auth(
                AuditLogger::LEVEL_WARNING,
                'PERSONAL_BAJA_LOGICA',
                [
                    'ejecutado_por_id' => $solicitante->id_usuario,
                    'personal_id'      => $personal->id,
                    'usuario_id'       => $personal->usuario_id,
                    'email'            => $personal->email,
                    'rol'              => $personal->rol,
                    'motivo'           => $motivo,
                ],
                $solicitante->id_usuario,
                'personal_administrativo',
                $personal->id
            );
        });

        return response()->json([
            'message' => "{$personal->nombres} {$personal->apellidos} fue dado de baja y su acceso fue revocado.",
        ]);
    }

    public function reactivar(Request $request, $id)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rolSolicitante = $auth['rol'];
        $solicitante    = $auth['usuario'];

        if (!in_array($rolSolicitante, self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado.'], 403);
        }

        $personal = PersonalAdministrativo::withTrashed()->find((int) $id);
        if (!$personal) {
            return response()->json(['error' => 'Registro de personal no encontrado.'], 404);
        }

        if (!$this->puedeGestionarRol($rolSolicitante, $personal->rol)) {
            return response()->json(['error' => 'No tiene permiso para reactivar este funcionario.'], 403);
        }

        DB::transaction(function () use ($personal, $solicitante) {
            if ($personal->trashed()) {
                $personal->restore();
            }
            $personal->update(['estado' => 'activo']);

            if ($personal->usuario_id) {
                Usuario::where('id_usuario', $personal->usuario_id)->update(['estado_usuario' => 'Activo']);
            }

            AuditLogger::auth(
                AuditLogger::LEVEL_INFO,
                'PERSONAL_REACTIVADO',
                [
                    'reactivado_por_id' => $solicitante->id_usuario,
                    'personal_id'       => $personal->id,
                    'usuario_id'        => $personal->usuario_id,
                    'email'             => $personal->email,
                ],
                $solicitante->id_usuario,
                'personal_administrativo',
                $personal->id
            );
        });

        return response()->json([
            'message' => "{$personal->nombres} {$personal->apellidos} fue reactivado exitosamente.",
            'data'    => $personal->fresh()->load('usuario:id_usuario,email_usuario,rol_usuario,estado_usuario,ultimo_acceso_usuario'),
        ]);
    }

    public function resetPassword(Request $request, $id)
    {
        $auth = $this->autenticarSolicitante($request);
        if (!$auth) {
            return response()->json(['error' => 'No autenticado.'], 401);
        }

        $rolSolicitante = $auth['rol'];
        $solicitante    = $auth['usuario'];

        if (!in_array($rolSolicitante, self::ROLES_PERMITIDOS_ACCESO, true)) {
            return response()->json(['error' => 'Acceso denegado.'], 403);
        }

        $personal = PersonalAdministrativo::find((int) $id);
        if (!$personal || !$personal->usuario_id) {
            return response()->json(['error' => 'Usuario vinculado no encontrado.'], 404);
        }

        if (!$this->puedeGestionarRol($rolSolicitante, $personal->rol)) {
            return response()->json(['error' => 'No tiene permiso para restablecer la contraseña de este funcionario.'], 403);
        }

        $validated = $request->validate([
            'nueva_password' => 'required|string|min:8',
        ], [
            'nueva_password.min' => 'La contraseña debe tener al menos 8 caracteres.',
        ]);

        Usuario::where('id_usuario', $personal->usuario_id)->update([
            'password_usuario' => Hash::make($validated['nueva_password']),
        ]);

        AuditLogger::auth(
            AuditLogger::LEVEL_AUDIT,
            'PERSONAL_PASSWORD_RESET',
            [
                'ejecutado_por_id' => $solicitante->id_usuario,
                'personal_id'      => $personal->id,
                'usuario_id'       => $personal->usuario_id,
                'email'            => $personal->email,
            ],
            $solicitante->id_usuario,
            'personal_administrativo',
            $personal->id
        );

        return response()->json(['message' => 'Contraseña restablecida exitosamente.']);
    }
}
