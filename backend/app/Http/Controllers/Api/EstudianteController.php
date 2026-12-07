<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Estudiante;
use App\Models\EstudianteMilitar;
use App\Models\Usuario;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class EstudianteController extends Controller
{
    private function normalizeCi(string $raw): string
    {
        $clean = str_replace('.', '', strtoupper(trim($raw)));
        $clean = preg_replace('/[\s\-]+/', ' ', $clean);
        $clean = preg_replace('/^(\d{6,10})\s*([A-Z0-9]{2})$/', '$1 $2', trim($clean));
        return trim($clean);
    }

    public function index(Request $request)
    {
        $necesitaNotas = !$request->filled('id_paralelo_destino');

        $relations = [
            'militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
            'inscripciones:id_inscripcion,id_estudiante,id_paralelo,estado_inscripcion',
            'inscripciones.paralelo:id_paralelo,id_nivel,codigo_paralelo',
            'inscripciones.paralelo.nivel:id_nivel,id_programa,nombre_nivel',
            'inscripciones.paralelo.nivel.programa:id_programa,id_idioma',
            'inscripciones.paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
        ];

        if ($necesitaNotas) {
            $relations[] = 'inscripciones.librosAvance:id_inscripcion_libro,id_inscripcion';
            $relations[] = 'inscripciones.librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_final_libro';
        }

        $query = Estudiante::query()
            ->select([
                'id_estudiante',
                'codigo_eie',
                'ci_estudiante',
                'nombre_estudiante',
                'apellido_estudiante',
                'fecha_nacimiento_estudiante',
                'telefono_estudiante',
                'email_estudiante',
                'direccion_estudiante',
                'tipo_estudiante',
            ])
            ->with($relations);

        if ($request->has('tipo') && in_array(strtolower($request->tipo), ['civil', 'militar'])) {
            $query->where('tipo_estudiante', ucfirst(strtolower($request->tipo)));
        }

        if ($request->filled('paralelo')) {
            $paraleloParam = trim($request->paralelo);
            $query->whereHas('inscripciones.paralelo', function ($p) use ($paraleloParam) {
                $p->where('codigo_paralelo', 'ilike', "%{$paraleloParam}%")
                  ->orWhere('id_paralelo', $paraleloParam);
            });
        }

        if ($request->filled('idioma')) {
            $idiomaParam = trim($request->idioma);
            $query->whereHas('inscripciones.paralelo.nivel.programa.idioma', function ($i) use ($idiomaParam) {
                $i->where('nombre_idioma', 'ilike', "%{$idiomaParam}%")
                  ->orWhere('id_idioma', $idiomaParam);
            });
        }

        if ($request->filled('email')) {
            $email = trim($request->email);
            $query->where('email_estudiante', 'ilike', "%{$email}%");
        }

        if ($request->filled('q')) {
            $q = trim($request->q);
            $qCompact = str_replace([' ', '.'], '', strtoupper($q));
            $digits = preg_replace('/\D/', '', $q);
            $query->where(function ($sub) use ($q, $qCompact, $digits) {
                $sub->where('nombre_estudiante', 'ilike', "%{$q}%")
                    ->orWhere('apellido_estudiante', 'ilike', "%{$q}%")
                    ->orWhere('ci_estudiante', 'ilike', "%{$q}%")
                    ->orWhere('email_estudiante', 'ilike', "%{$q}%")
                    ->orWhere('codigo_eie', 'ilike', "%{$q}%")
                    ->orWhereRaw("REPLACE(UPPER(COALESCE(codigo_eie, '')), ' ', '') = ?", [$qCompact])
                    ->orWhereRaw("REPLACE(UPPER(REPLACE(ci_estudiante, '.', '')), ' ', '') = ?", [$qCompact]);

                if (strlen($digits) >= 6 && !str_starts_with(strtoupper($q), 'EIE')) {
                    $sub->orWhereRaw("SPLIT_PART(REPLACE(ci_estudiante, '.', ''), ' ', 1) = ?", [$digits]);
                }
                if (preg_match('/^EIE-\d{4}-(\d+)$/i', $q, $m)) {
                    $sub->orWhere('id_estudiante', (int) $m[1]);
                }
            });
        }

        if ($request->filled('id_paralelo_destino')) {
            $paraleloDestino = \App\Models\Paralelo::query()
                ->select(['id_paralelo', 'id_nivel'])
                ->with([
                    'nivel:id_nivel,id_programa',
                    'nivel.programa:id_programa,id_idioma',
                ])
                ->find((int) $request->id_paralelo_destino);
            if ($paraleloDestino && $paraleloDestino->nivel?->programa) {
                $idIdioma = $paraleloDestino->nivel->programa->id_idioma;

                $query->whereDoesntHave('inscripciones', function ($q) use ($idIdioma) {
                    $q->where('estado_inscripcion', 'Activa')
                      ->whereHas('paralelo.nivel.programa', function ($pq) use ($idIdioma) {
                          $pq->where('id_idioma', $idIdioma);
                      });
                });
            }
        }

        $query->orderBy('apellido_estudiante')
            ->orderBy('nombre_estudiante')
            ->orderBy('id_estudiante');

        $paginated = BatchPaginator::paginate($query, $request);

        $estIdsPagina = $paginated['data']->pluck('id_estudiante')->all();
        $asistenciasPorEst = [];
        if (!empty($estIdsPagina)) {
            $asistRows = DB::table('asistencia')
                ->selectRaw("id_estudiante, COUNT(*) as total, COUNT(*) FILTER (WHERE estado_asistencia IN ('Presente', 'Atraso')) as presentes")
                ->whereIn('id_estudiante', $estIdsPagina)
                ->groupBy('id_estudiante')
                ->get();
            foreach ($asistRows as $ar) {
                $asistenciasPorEst[(int) $ar->id_estudiante] = $ar->total > 0
                    ? round(((int) $ar->presentes / (int) $ar->total) * 100, 1)
                    : null;
            }
        }

        $mejoresData = CalificacionController::obtenerMejoresPorIdioma();
        $mejoresPorEstudiante = $mejoresData['por_estudiante'];

        $paginated['data'] = $paginated['data']->map(function ($est) use ($necesitaNotas, $mejoresPorEstudiante, $asistenciasPorEst) {
            $actIns = $est->inscripciones->where('estado_inscripcion', 'Activa')->first() ?? $est->inscripciones->first();
            $paralelo = $actIns?->paralelo;
            $nivel = $paralelo?->nivel;
            $programa = $nivel?->programa;
            $idioma = $programa?->idioma;

            $nota = null;
            if ($necesitaNotas && $actIns && $actIns->relationLoaded('librosAvance') && $actIns->librosAvance->isNotEmpty()) {
                $eval = $actIns->librosAvance->first()?->evaluacion;
                if ($eval && $eval->nota_final_libro !== null) {
                    $nota = round((float) $eval->nota_final_libro, 1);
                }
            }

            $ciParts = explode(' ', trim($est->ci_estudiante));
            $ciNumero = $ciParts[0] ?? $est->ci_estudiante;
            $expedido = $ciParts[1] ?? 'LP';

            $codigoEie = $est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $est->id_estudiante);
            $honores = $mejoresPorEstudiante[(int) $est->id_estudiante] ?? [];
            $honorPrincipal = $honores[0] ?? null;

            return [
                'id'              => $est->id_estudiante,
                'id_estudiante'   => $est->id_estudiante,
                'codigo_eie'      => $codigoEie,
                'nombre_completo' => "{$est->nombre_estudiante} {$est->apellido_estudiante}",
                'codigoMatricula' => $codigoEie,
                'codigoMilitar'   => $est->militar?->id_militar_estudiante,
                'es_mejor_promedio'     => !empty($honores),
                'mejor_promedio_idioma' => $honorPrincipal['idioma'] ?? null,
                'mejor_promedio_badge'  => $honorPrincipal['badge'] ?? null,
                'honores'               => $honores,
                'nombres'         => $est->nombre_estudiante,
                'nombre_estudiante' => $est->nombre_estudiante,
                'apellidos'       => $est->apellido_estudiante,
                'apellido_estudiante' => $est->apellido_estudiante,
                'ci'              => $ciNumero,
                'expedido'        => $expedido,
                'ci_estudiante'   => $est->ci_estudiante,
                'tipo'            => strtoupper($est->tipo_estudiante),
                'tipo_estudiante' => $est->tipo_estudiante,
                'gradoMilitar'    => $est->militar?->grado_militar,
                'unidadMilitar'   => $est->militar?->unidad_militar,
                'idiomaActual'    => $idioma?->nombre_idioma ?? 'Sin asignar',
                'id_idioma_actual'=> $idioma?->id_idioma ?? null,
                'nivelActual'     => $nivel?->nombre_nivel ?? 'Sin asignar',
                'paralelo'        => $paralelo?->codigo_paralelo ?? 'Sin asignar',
                'id_paralelo_actual' => $paralelo?->id_paralelo ?? null,
                'inscripciones_ids' => $est->inscripciones->pluck('id_paralelo')->filter()->values()->toArray(),
                'idiomas_inscritos' => $est->inscripciones->map(function ($ins) {
                    return $ins->paralelo?->nivel?->programa?->idioma?->nombre_idioma;
                })->filter()->unique()->values()->toArray(),
                'telefono'        => $est->telefono_estudiante ?: 'N/A',
                'correo'          => $est->email_estudiante ?: 'N/A',
                'estado'          => ($actIns && $actIns->estado_inscripcion === 'Concluida') ? 'INACTIVO' : 'ACTIVO',
                'asistencia'      => $asistenciasPorEst[(int) $est->id_estudiante] ?? null,
                'promedio'        => $nota,
                'fecha_nacimiento_estudiante' => $est->fecha_nacimiento_estudiante ? $est->fecha_nacimiento_estudiante->format('Y-m-d') : null,
                'direccion_estudiante'        => $est->direccion_estudiante ?: 'N/A',
                'militar'                     => $est->militar,
            ];
        })->values();

        return response()->json($paginated);
    }

    public function store(Request $request)
    {
        if ($request->filled('ci_estudiante')) {
            $request->merge(['ci_estudiante' => $this->normalizeCi((string) $request->input('ci_estudiante'))]);
        }
        if ($request->filled('telefono_estudiante')) {
            $telNorm = preg_replace('/\D/', '', preg_replace('/^\+?591\s*/', '', trim((string) $request->input('telefono_estudiante'))));
            $request->merge(['telefono_estudiante' => $telNorm]);
        }

        $validated = $request->validate([
            'ci_estudiante'               => ['required', 'string', 'min:6', 'max:13', 'regex:/^\d{6,10}(\s[A-Z0-9]{2})?$/'],
            'nombre_estudiante'           => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'apellido_estudiante'         => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'fecha_nacimiento_estudiante' => 'nullable|date|before_or_equal:today|after:1930-01-01',
            'telefono_estudiante'         => ['required', 'digits:8', 'regex:/^[67][0-9]{7}$/'],
            'email_estudiante'            => 'nullable|email|max:100',
            'direccion_estudiante'        => 'nullable|string|min:4|max:250',
            'tipo_estudiante'             => 'required|in:Civil,Militar',
            'grado_militar'               => 'required_if:tipo_estudiante,Militar|nullable|string|min:3|max:40',
            'unidad_militar'              => 'required_if:tipo_estudiante,Militar|nullable|string|min:3|max:80',
            'id_militar_estudiante'       => 'required_if:tipo_estudiante,Militar|nullable|string|min:3|max:25|unique:estudiante_militar,id_militar_estudiante',
        ], [
            'ci_estudiante.regex'        => 'El CI debe tener entre 6 y 10 dígitos más complemento opcional de 2 caracteres.',
            'nombre_estudiante.min'      => 'El nombre debe tener entre 2 y 60 caracteres alfabéticos.',
            'nombre_estudiante.regex'    => 'El nombre solo admite letras y espacios.',
            'apellido_estudiante.min'    => 'El apellido debe tener entre 2 y 60 caracteres alfabéticos.',
            'apellido_estudiante.regex'  => 'El apellido solo admite letras y espacios.',
            'telefono_estudiante.digits' => 'El celular debe tener exactamente 8 dígitos numéricos.',
            'telefono_estudiante.regex'  => 'El celular debe tener 8 dígitos e iniciar con 6 o 7.',
            'direccion_estudiante.min'   => 'La dirección debe tener al menos 4 caracteres.',
            'direccion_estudiante.max'   => 'La dirección no debe exceder 250 caracteres.',
        ]);

        $ciCompacto = str_replace(' ', '', $validated['ci_estudiante']);
        if (Estudiante::withTrashed()->whereRaw("REPLACE(UPPER(REPLACE(ci_estudiante, '.', '')), ' ', '') = ?", [$ciCompacto])->exists()) {
            return response()->json([
                'error' => "La Cédula de Identidad {$validated['ci_estudiante']} ya se encuentra registrada en el sistema."
            ], 422);
        }

        $resultado = DB::transaction(function () use ($validated) {
            $est = Estudiante::create([
                'ci_estudiante' => $validated['ci_estudiante'],
                'nombre_estudiante' => preg_replace('/\s+/', ' ', trim($validated['nombre_estudiante'])),
                'apellido_estudiante' => preg_replace('/\s+/', ' ', trim($validated['apellido_estudiante'])),
                'fecha_nacimiento_estudiante' => $validated['fecha_nacimiento_estudiante'] ?? null,
                'telefono_estudiante' => $validated['telefono_estudiante'],
                'email_estudiante' => $validated['email_estudiante'] ?? null,
                'direccion_estudiante' => isset($validated['direccion_estudiante']) ? trim($validated['direccion_estudiante']) : null,
                'tipo_estudiante' => $validated['tipo_estudiante'],
            ]);

            $codigoEie = sprintf('EIE-%s-%05d', date('Y'), $est->id_estudiante);
            $est->update(['codigo_eie' => $codigoEie]);

            if ($validated['tipo_estudiante'] === 'Militar') {
                EstudianteMilitar::create([
                    'id_estudiante' => $est->id_estudiante,
                    'grado_militar' => trim($validated['grado_militar']),
                    'unidad_militar' => trim($validated['unidad_militar']),
                    'id_militar_estudiante' => strtoupper(trim($validated['id_militar_estudiante'])),
                ]);
            }

            $ciDigits = preg_replace('/\D/', '', $validated['ci_estudiante']);
            $primerNombre = strtolower(preg_replace('/[^a-z0-9]/i', '', Str::ascii(explode(' ', trim($validated['nombre_estudiante']))[0] ?: 'est')));
            $primerApellido = strtolower(preg_replace('/[^a-z0-9]/i', '', Str::ascii(explode(' ', trim($validated['apellido_estudiante']))[0] ?: 'eie')));
            $baseEmail = "est.{$primerNombre}.{$primerApellido}@idiomas.ejercito.mil.bo";
            $emailUsuario = Usuario::whereRaw('LOWER(email_usuario) = ?', [$baseEmail])->exists()
                ? "est.{$primerNombre}.{$primerApellido}.{$est->id_estudiante}@idiomas.ejercito.mil.bo"
                : $baseEmail;

            $passwordTemporal = 'Eie.' . (substr($ciDigits, -4) ?: '2026') . '*!';

            $cuentaUsuario = Usuario::create([
                'nombre_usuario' => "{$est->nombre_estudiante} {$est->apellido_estudiante}",
                'email_usuario' => $emailUsuario,
                'password_usuario' => Hash::make($passwordTemporal),
                'rol_usuario' => 'ESTUDIANTE',
                'id_estudiante' => $est->id_estudiante,
                'estado_usuario' => 'Activo',
            ]);

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'ESTUDIANTE_REGISTRADO', [
                'id_estudiante' => $est->id_estudiante,
                'codigo_eie' => $codigoEie,
                'ci' => $validated['ci_estudiante'],
                'tipo' => $validated['tipo_estudiante'],
            ], null, 'estudiante', $est->id_estudiante);

            AuditLogger::auth(AuditLogger::LEVEL_INFO, 'CUENTA_ESTUDIANTE_CREADA', [
                'id_usuario' => $cuentaUsuario->id_usuario,
                'email' => $emailUsuario,
                'codigo_eie' => $codigoEie,
                'id_estudiante' => $est->id_estudiante,
            ], $cuentaUsuario->id_usuario);

            return [
                'estudiante' => $est->fresh()->load('militar'),
                'codigo_eie' => $codigoEie,
                'credenciales' => [
                    'id_usuario' => $cuentaUsuario->id_usuario,
                    'codigo_eie' => $codigoEie,
                    'email_institucional' => $emailUsuario,
                    'password_temporal' => $passwordTemporal,
                    'rol' => 'ESTUDIANTE',
                    'instruccion' => 'Entregar de forma reservada al alumno para su primer acceso a la plataforma SACA.',
                ],
            ];
        });

        return response()->json([
            'message' => 'Estudiante matriculado y cuenta institucional creada con éxito.',
            'codigo_eie' => $resultado['codigo_eie'],
            'codigoMatricula' => $resultado['codigo_eie'],
            'data' => $resultado['estudiante'],
            'credenciales_iniciales' => $resultado['credenciales'],
        ], 201);
    }

    public function show($id)
    {
        $estudiante = Estudiante::query()
            ->select([
                'id_estudiante',
                'codigo_eie',
                'ci_estudiante',
                'nombre_estudiante',
                'apellido_estudiante',
                'fecha_nacimiento_estudiante',
                'telefono_estudiante',
                'email_estudiante',
                'direccion_estudiante',
                'tipo_estudiante',
            ])
            ->with([
                'militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
                'inscripciones:id_inscripcion,id_estudiante,id_paralelo,fecha_inscripcion,estado_inscripcion',
                'inscripciones.paralelo:id_paralelo,id_nivel,codigo_paralelo',
                'inscripciones.paralelo.nivel:id_nivel,id_programa,nombre_nivel',
                'inscripciones.paralelo.nivel.programa:id_programa,id_idioma,nombre_programa',
                'inscripciones.paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                'inscripciones.librosAvance:id_inscripcion_libro,id_inscripcion,id_libro,estado_libro',
                'inscripciones.librosAvance.libro:id_libro,numero_libro,nombre_libro',
                'inscripciones.librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_final_libro,id_docente_calificador',
                'inscripciones.librosAvance.evaluacion.docenteCalificador:id_docente,nombre_docente,apellido_docente',
                'pagos:id_pago,numero_recibo,id_estudiante,id_tipo_pago,monto_pago,metodo_pago,estado_pago,observacion_pago,fecha_pago',
                'pagos.tipoPago:id_tipo_pago,nombre_tipo_pago',
            ])
            ->findOrFail($id);

        return response()->json($estudiante);
    }

    public function update(Request $request, $id)
    {
        $estudiante = Estudiante::findOrFail($id);
        if ($request->filled('ci_estudiante')) {
            $request->merge(['ci_estudiante' => $this->normalizeCi((string) $request->input('ci_estudiante'))]);
        }
        if ($request->filled('telefono_estudiante')) {
            $telNorm = preg_replace('/\D/', '', preg_replace('/^\+?591\s*/', '', trim((string) $request->input('telefono_estudiante'))));
            $request->merge(['telefono_estudiante' => $telNorm]);
        }

        $validated = $request->validate([
            'nombre_estudiante'   => ['sometimes', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'apellido_estudiante' => ['sometimes', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'ci_estudiante'       => ['sometimes', 'string', 'min:6', 'max:13', 'regex:/^\d{6,10}(\s[A-Z0-9]{2})?$/'],
            'telefono_estudiante' => ['nullable', 'digits:8', 'regex:/^[67][0-9]{7}$/'],
            'email_estudiante'    => 'nullable|email|max:100',
            'direccion_estudiante'=> 'nullable|string|min:4|max:250',
            'tipo_estudiante'     => 'sometimes|in:Civil,Militar',
            'grado_militar'       => 'nullable|string|min:3|max:40',
            'unidad_militar'      => 'nullable|string|min:3|max:80',
        ], [
            'ci_estudiante.regex'        => 'El CI debe tener entre 6 y 10 dígitos más complemento opcional de 2 caracteres.',
            'telefono_estudiante.digits' => 'El celular debe tener exactamente 8 dígitos numéricos.',
            'telefono_estudiante.regex'  => 'El celular debe tener 8 dígitos e iniciar con 6 o 7.',
        ]);

        DB::transaction(function () use ($estudiante, $validated) {
            $estudiante->update($validated);

            if (($validated['tipo_estudiante'] ?? $estudiante->tipo_estudiante) === 'Militar') {
                if (isset($validated['grado_militar']) || isset($validated['unidad_militar'])) {
                    EstudianteMilitar::updateOrCreate(
                        ['id_estudiante' => $estudiante->id_estudiante],
                        [
                            'grado_militar'         => $validated['grado_militar'] ?? 'Oficial',
                            'unidad_militar'        => $validated['unidad_militar'] ?? 'Sin unidad',
                            'id_militar_estudiante' => $estudiante->militar?->id_militar_estudiante ?? ('MIL-' . $estudiante->id_estudiante),
                        ]
                    );
                }
            }

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'ESTUDIANTE_ACTUALIZADO', [
                'id_estudiante' => $estudiante->id_estudiante,
            ], null, 'estudiante', $estudiante->id_estudiante);
        });

        return response()->json([
            'message' => "Expediente del estudiante {$estudiante->nombre_estudiante} {$estudiante->apellido_estudiante} actualizado.",
            'data'    => $estudiante->load('militar'),
        ]);
    }

    public function destroy($id)
    {
        $estudiante = Estudiante::withTrashed()->findOrFail($id);

        if (!$estudiante->trashed()) {
            return response()->json([
                'error' => 'No se puede ejecutar una baja física sin antes dar de baja lógica al estudiante.'
            ], 422);
        }

        $nombre = "{$estudiante->nombre_estudiante} {$estudiante->apellido_estudiante}";

        DB::transaction(function () use ($estudiante) {
            Usuario::where('id_estudiante', $estudiante->id_estudiante)->delete();
            EstudianteMilitar::where('id_estudiante', $estudiante->id_estudiante)->delete();
            $estudiante->forceDelete();
        });

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'ESTUDIANTE_ELIMINADO', [
            'nombre' => $nombre,
            'id_estudiante' => $id,
        ], null, 'estudiante');

        return response()->json([
            'message' => "Estudiante {$nombre} y su cuenta asociada han sido dados de baja definitiva."
        ]);
    }

    public function bajaLogica($id)
    {
        $estudiante = Estudiante::withTrashed()->findOrFail($id);
        if ($estudiante->trashed()) {
            $estudiante->restore();
            $accion = 'reactivado';
        } else {
            $estudiante->delete();
            $accion = 'dado de baja';
        }

        AuditLogger::academico(AuditLogger::LEVEL_INFO, 'ESTUDIANTE_BAJA_LOGICA', [
            'id_estudiante' => $id,
            'nombre'        => "{$estudiante->nombre_estudiante} {$estudiante->apellido_estudiante}",
            'ci'            => $estudiante->ci_estudiante,
            'accion'        => $accion,
        ], null, 'estudiante', $id);

        return response()->json([
            'message' => "Estudiante {$accion} correctamente.",
            'data'    => $estudiante,
        ]);
    }
}
