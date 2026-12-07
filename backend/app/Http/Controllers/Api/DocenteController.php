<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Docente;
use App\Models\AsignacionDocenteParalelo;
use App\Models\Paralelo;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DocenteController extends Controller
{
    public function index(Request $request)
    {
        $query = Docente::query()
            ->select([
                'id_docente',
                'ci_docente',
                'nombre_docente',
                'apellido_docente',
                'telefono_docente',
                'email_docente',
                'estado_docente',
            ])
            ->where('estado_docente', '!=', 'Inactivo')
            ->with([
                'idiomas:idioma.id_idioma,idioma.nombre_idioma',
                'asignacionActiva:id_asignacion,id_paralelo,id_docente,fecha_inicio_asignacion,fecha_fin_asignacion',
                'asignacionActiva.paralelo:id_paralelo,codigo_paralelo',
            ]);

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('nombre_docente', 'ilike', "%{$search}%")
                    ->orWhere('apellido_docente', 'ilike', "%{$search}%")
                    ->orWhere('ci_docente', 'ilike', "%{$search}%")
                    ->orWhere('email_docente', 'ilike', "%{$search}%")
                    ->orWhereHas('idiomas', fn ($i) => $i->where('nombre_idioma', 'ilike', "%{$search}%"));
            });
        }

        $query->orderBy('apellido_docente')
            ->orderBy('nombre_docente')
            ->orderBy('id_docente');

        $paginated = BatchPaginator::paginate($query, $request, function ($d) {
            $asignacion = $d->asignacionActiva;
            $diasEnAula = $asignacion ? $asignacion->dias_en_aula : 0;
            $requiereRelevo = $diasEnAula >= 14;

            return [
                'id_docente'              => $d->id_docente,
                'ci_docente'              => $d->ci_docente,
                'nombre_completo'         => "{$d->nombre_docente} {$d->apellido_docente}",
                'telefono'                => $d->telefono_docente,
                'email'                   => $d->email_docente,
                'estado'                  => $d->estado_docente,
                'idiomas'                 => $d->idiomas->pluck('nombre_idioma'),
                'paralelo_actual'         => ($asignacion && $asignacion->paralelo) ? $asignacion->paralelo->codigo_paralelo : null,
                'dias_en_aula'            => $diasEnAula,
                'alerta_rotacion_15_dias' => $requiereRelevo,
            ];
        });

        return response()->json($paginated);
    }

    public function alertarRotaciones()
    {
        $fechaCorte = Carbon::now()->subDays(14)->toDateString();

        $asignaciones = AsignacionDocenteParalelo::query()
            ->select([
                'id_asignacion',
                'id_paralelo',
                'id_docente',
                'fecha_inicio_asignacion',
                'fecha_fin_asignacion',
            ])
            ->with([
                'docente:id_docente,nombre_docente,apellido_docente',
                'paralelo:id_paralelo,id_nivel,codigo_paralelo',
                'paralelo.nivel:id_nivel,id_programa',
                'paralelo.nivel.programa:id_programa,id_idioma',
                'paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
            ])
            ->whereNull('fecha_fin_asignacion')
            ->where('fecha_inicio_asignacion', '<=', $fechaCorte)
            ->whereHas('docente', fn($q) => $q->where('estado_docente', 'Activo'))
            ->whereHas('paralelo')
            ->orderBy('fecha_inicio_asignacion')
            ->orderBy('id_asignacion')
            ->get();

        $alertas = $asignaciones->map(function ($asig) {
            return [
                'id_asignacion' => $asig->id_asignacion,
                'id_paralelo' => $asig->id_paralelo,
                'paralelo' => $asig->paralelo ? $asig->paralelo->codigo_paralelo : 'Sin código',
                'idioma' => $asig->paralelo && $asig->paralelo->nivel && $asig->paralelo->nivel->programa && $asig->paralelo->nivel->programa->idioma
                    ? $asig->paralelo->nivel->programa->idioma->nombre_idioma
                    : 'Inglés',
                'id_docente' => $asig->id_docente,
                'docente_actual' => $asig->docente ? "{$asig->docente->nombre_docente} {$asig->docente->apellido_docente}" : 'Sin asignar',
                'dias_en_aula' => $asig->dias_en_aula,
                'estado' => $asig->dias_en_aula >= 15 ? 'RELEVO_OBLIGATORIO_CUMPLIDO' : 'RELEVO_INMINENTE_14_DIAS',
            ];
        })->values();

        return response()->json([
            'total_alertas' => $alertas->count(),
            'alertas' => $alertas,
        ]);
    }

    public function rotarTodasPendientes(Request $request)
    {
        return DB::transaction(function () {
            $fechaCorte = Carbon::now()->subDays(14)->toDateString();

            $asignacionesPendientes = AsignacionDocenteParalelo::query()
                ->select(['id_asignacion', 'id_paralelo', 'id_docente', 'fecha_inicio_asignacion', 'fecha_fin_asignacion'])
                ->with([
                    'docente:id_docente,nombre_docente,apellido_docente',
                    'paralelo:id_paralelo,id_nivel,codigo_paralelo',
                    'paralelo.nivel:id_nivel,id_programa',
                    'paralelo.nivel.programa:id_programa,id_idioma',
                    'paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                ])
                ->whereNull('fecha_fin_asignacion')
                ->where('fecha_inicio_asignacion', '<=', $fechaCorte)
                ->whereHas('docente', fn($q) => $q->where('estado_docente', 'Activo'))
                ->whereHas('paralelo')
                ->orderBy('fecha_inicio_asignacion')
                ->get();

            if ($asignacionesPendientes->isEmpty()) {
                return response()->json([
                    'message' => 'No existen rotaciones o relevos de docentes pendientes en este momento.',
                    'total_rotados' => 0,
                    'rotaciones' => [],
                    'no_rotados' => [],
                ]);
            }

            $rotacionesRealizadas = [];
            $noRotados = [];

            $docentesActivos = Docente::query()
                ->select(['id_docente', 'nombre_docente', 'apellido_docente', 'estado_docente'])
                ->with('idiomas:idioma.id_idioma')
                ->where('estado_docente', 'Activo')
                ->get();

            $cargasPorDocente = AsignacionDocenteParalelo::query()
                ->whereNull('fecha_fin_asignacion')
                ->selectRaw('id_docente, COUNT(*) as carga')
                ->groupBy('id_docente')
                ->pluck('carga', 'id_docente')
                ->map(fn($c) => (int) $c)
                ->toArray();

            foreach ($asignacionesPendientes as $asig) {
                $paralelo = $asig->paralelo;
                if (!$paralelo || !$paralelo->nivel || !$paralelo->nivel->programa) {
                    continue;
                }

                $idIdiomaRequerido = $paralelo->nivel->programa->id_idioma;
                $nombreIdioma = $paralelo->nivel->programa->idioma->nombre_idioma ?? 'Idioma';
                $idDocenteActual = $asig->id_docente;

                $candidatos = $docentesActivos->filter(function ($doc) use ($idIdiomaRequerido, $idDocenteActual) {
                    return $doc->id_docente !== $idDocenteActual && $doc->idiomas->contains('id_idioma', $idIdiomaRequerido);
                });

                if ($candidatos->isEmpty()) {
                    $noRotados[] = [
                        'paralelo' => $paralelo->codigo_paralelo,
                        'idioma' => $nombreIdioma,
                        'motivo' => "No se encontró otro docente activo habilitado en {$nombreIdioma}.",
                    ];
                    continue;
                }

                $docenteSeleccionado = null;
                $menorCarga = PHP_INT_MAX;

                foreach ($candidatos as $doc) {
                    $carga = $cargasPorDocente[$doc->id_docente] ?? 0;

                    if ($carga < $menorCarga) {
                        $menorCarga = $carga;
                        $docenteSeleccionado = $doc;
                    }
                }

                if (!$docenteSeleccionado) {
                    continue;
                }

                $asig->update([
                    'fecha_fin_asignacion' => Carbon::now()->toDateString(),
                ]);
                if (isset($cargasPorDocente[$idDocenteActual])) {
                    $cargasPorDocente[$idDocenteActual] = max(0, $cargasPorDocente[$idDocenteActual] - 1);
                }

                $nuevaAsignacion = AsignacionDocenteParalelo::create([
                    'id_paralelo' => $paralelo->id_paralelo,
                    'id_docente' => $docenteSeleccionado->id_docente,
                    'fecha_inicio_asignacion' => Carbon::now()->toDateString(),
                    'fecha_fin_asignacion' => null,
                ]);
                $cargasPorDocente[$docenteSeleccionado->id_docente] = ($cargasPorDocente[$docenteSeleccionado->id_docente] ?? 0) + 1;

                AuditLogger::academico(AuditLogger::LEVEL_INFO, 'ROTACION_AUTOMATICA_MASIVA_DOCENTE', [
                    'id_paralelo' => $paralelo->id_paralelo,
                    'codigo_paralelo' => $paralelo->codigo_paralelo,
                    'id_docente_anterior' => $idDocenteActual,
                    'id_docente_nuevo' => $docenteSeleccionado->id_docente,
                    'idioma' => $nombreIdioma,
                ], null, 'asignacion_docente_paralelo', $nuevaAsignacion->id_asignacion);

                $rotacionesRealizadas[] = [
                    'paralelo' => $paralelo->codigo_paralelo,
                    'idioma' => $nombreIdioma,
                    'docente_saliente' => $asig->docente ? "{$asig->docente->nombre_docente} {$asig->docente->apellido_docente}" : 'Docente',
                    'docente_entrante' => "{$docenteSeleccionado->nombre_docente} {$docenteSeleccionado->apellido_docente}",
                    'dias_anteriores' => $asig->dias_en_aula,
                ];
            }

            return response()->json([
                'message' => 'Proceso de rotación automática masiva ejecutado exitosamente según idioma del paralelo.',
                'total_rotados' => count($rotacionesRealizadas),
                'rotaciones' => $rotacionesRealizadas,
                'no_rotados' => $noRotados,
            ]);
        });
    }

    public function rotarDocente(Request $request)
    {
        $validated = $request->validate([
            'id_paralelo' => 'required|exists:paralelo,id_paralelo',
            'id_docente_nuevo' => 'required|exists:docente,id_docente',
        ]);

        return DB::transaction(function () use ($validated) {
            $paralelo = Paralelo::with('nivel.programa.idioma')->findOrFail($validated['id_paralelo']);
            $idIdiomaRequerido = $paralelo->nivel->programa->id_idioma;

            $tieneIdioma = DB::table('docente_idioma')
                ->where('id_docente', $validated['id_docente_nuevo'])
                ->where('id_idioma', $idIdiomaRequerido)
                ->exists();

            if (!$tieneIdioma) {
                AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'ROTACION_FALLIDA_IDIOMA_NO_HABILITADO', [
                    'id_paralelo' => $validated['id_paralelo'],
                    'id_docente' => $validated['id_docente_nuevo'],
                ], null, 'asignacion_docente_paralelo');

                return response()->json([
                    'error' => 'El docente seleccionado no cuenta con la habilitación idiomática requerida para este paralelo.'
                ], 422);
            }

            AsignacionDocenteParalelo::where('id_paralelo', $validated['id_paralelo'])
                ->whereNull('fecha_fin_asignacion')
                ->update(['fecha_fin_asignacion' => Carbon::now()->toDateString()]);

            $nuevaAsignacion = AsignacionDocenteParalelo::create([
                'id_paralelo' => $validated['id_paralelo'],
                'id_docente' => $validated['id_docente_nuevo'],
                'fecha_inicio_asignacion' => Carbon::now()->toDateString(),
                'fecha_fin_asignacion' => null,
            ]);

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'ROTACION_DOCENTE_EXITOSA', [
                'id_paralelo' => $validated['id_paralelo'],
                'id_docente' => $validated['id_docente_nuevo'],
                'id_asignacion' => $nuevaAsignacion->id_asignacion,
            ], null, 'asignacion_docente_paralelo', $nuevaAsignacion->id_asignacion);

            return response()->json([
                'message' => 'Orden de relevo quincenal ejecutada exitosamente.',
                'data' => $nuevaAsignacion->load(['docente', 'paralelo']),
            ]);
        });
    }

    public function asignacionAutomatica(Request $request)
    {
        return DB::transaction(function () {
            $paralelosSinDocente = Paralelo::query()
                ->select(['id_paralelo', 'id_nivel', 'id_horario', 'id_aula', 'codigo_paralelo', 'estado_paralelo'])
                ->with([
                    'nivel:id_nivel,id_programa',
                    'nivel.programa:id_programa,id_idioma',
                    'nivel.programa.idioma:id_idioma,nombre_idioma',
                    'aula:id_aula,nombre_aula',
                ])
                ->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
                ->whereDoesntHave('asignacionesDocente', function ($q) {
                    $q->whereNull('fecha_fin_asignacion');
                })
                ->orderBy('id_paralelo')
                ->get();

            if ($paralelosSinDocente->isEmpty()) {
                return response()->json([
                    'message' => 'Todos los paralelos activos ya cuentan con docentes asignados.',
                    'total_asignados' => 0,
                    'asignaciones' => [],
                ]);
            }

            $docentesActivos = Docente::query()
                ->select(['id_docente', 'nombre_docente', 'apellido_docente', 'estado_docente'])
                ->with('idiomas:idioma.id_idioma')
                ->where('estado_docente', 'Activo')
                ->get();

            $asignacionesVigentes = AsignacionDocenteParalelo::query()
                ->select(['id_docente', 'id_paralelo'])
                ->with('paralelo:id_paralelo,id_horario')
                ->whereNull('fecha_fin_asignacion')
                ->get();

            $cargasPorDocente = [];
            $horariosPorDocente = [];
            foreach ($asignacionesVigentes as $av) {
                $cargasPorDocente[$av->id_docente] = ($cargasPorDocente[$av->id_docente] ?? 0) + 1;
                if ($av->paralelo) {
                    $horariosPorDocente[$av->id_docente][$av->paralelo->id_horario] = true;
                }
            }

            $aulas = DB::table('aula')
                ->select(['id_aula', 'nombre_aula'])
                ->where('estado_aula', 'Activo')
                ->whereNull('deleted_at')
                ->get();

            $aulasOcupadas = Paralelo::query()
                ->select(['id_aula', 'id_horario'])
                ->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
                ->whereNotNull('id_aula')
                ->get()
                ->mapWithKeys(fn($p) => ["{$p->id_aula}:{$p->id_horario}" => true])
                ->toArray();

            $asignacionesRealizadas = [];

            foreach ($paralelosSinDocente as $paralelo) {
                if (!$paralelo->nivel || !$paralelo->nivel->programa) {
                    continue;
                }
                $idIdioma = $paralelo->nivel->programa->id_idioma;

                $candidatos = $docentesActivos->filter(function ($doc) use ($idIdioma) {
                    return $doc->idiomas->contains('id_idioma', $idIdioma);
                });

                if ($candidatos->isEmpty()) {
                    continue;
                }

                $docenteSeleccionado = null;
                $menorCarga = PHP_INT_MAX;

                foreach ($candidatos as $doc) {
                    $carga = $cargasPorDocente[$doc->id_docente] ?? 0;
                    $conflictoHorario = !empty($horariosPorDocente[$doc->id_docente][$paralelo->id_horario]);

                    if (!$conflictoHorario && $carga < $menorCarga) {
                        $menorCarga = $carga;
                        $docenteSeleccionado = $doc;
                    }
                }

                if (!$docenteSeleccionado) {
                    $docenteSeleccionado = $candidatos->first();
                }

                if (!$paralelo->id_aula && $aulas->isNotEmpty()) {
                    $aulaDisponible = $aulas->first(function ($a) use ($paralelo, $aulasOcupadas) {
                        return empty($aulasOcupadas["{$a->id_aula}:{$paralelo->id_horario}"]);
                    });

                    if ($aulaDisponible) {
                        $paralelo->update(['id_aula' => $aulaDisponible->id_aula]);
                        $aulasOcupadas["{$aulaDisponible->id_aula}:{$paralelo->id_horario}"] = true;
                    }
                }

                $asignacion = AsignacionDocenteParalelo::create([
                    'id_paralelo' => $paralelo->id_paralelo,
                    'id_docente' => $docenteSeleccionado->id_docente,
                    'fecha_inicio_asignacion' => Carbon::now()->toDateString(),
                    'fecha_fin_asignacion' => null,
                ]);

                $cargasPorDocente[$docenteSeleccionado->id_docente] = ($cargasPorDocente[$docenteSeleccionado->id_docente] ?? 0) + 1;
                $horariosPorDocente[$docenteSeleccionado->id_docente][$paralelo->id_horario] = true;

                AuditLogger::academico(AuditLogger::LEVEL_INFO, 'ASIGNACION_AUTOMATICA_DOCENTE', [
                    'id_paralelo' => $paralelo->id_paralelo,
                    'codigo_paralelo' => $paralelo->codigo_paralelo,
                    'id_docente' => $docenteSeleccionado->id_docente,
                    'nombre_docente' => "{$docenteSeleccionado->nombre_docente} {$docenteSeleccionado->apellido_docente}",
                    'idioma' => $paralelo->nivel->programa->idioma->nombre_idioma,
                ], null, 'asignacion_docente_paralelo', $asignacion->id_asignacion);

                $asignacionesRealizadas[] = [
                    'id_asignacion' => $asignacion->id_asignacion,
                    'paralelo' => $paralelo->codigo_paralelo,
                    'idioma' => $paralelo->nivel->programa->idioma->nombre_idioma,
                    'docente' => "{$docenteSeleccionado->nombre_docente} {$docenteSeleccionado->apellido_docente}",
                    'aula' => $paralelo->aula ? $paralelo->aula->nombre_aula : 'Aula Asignada',
                    'fecha_inicio' => $asignacion->fecha_inicio_asignacion->toDateString(),
                ];
            }

            return response()->json([
                'message' => 'Proceso de asignación docente automatizada concluido satisfactoriamente.',
                'total_asignados' => count($asignacionesRealizadas),
                'asignaciones' => $asignacionesRealizadas,
            ]);
        });
    }

    public function store(Request $request)
    {
        if ($request->filled('ci_docente')) {
            $ciNorm = preg_replace('/\s+/', ' ', str_replace('.', '', strtoupper(trim((string) $request->input('ci_docente')))));
            $request->merge(['ci_docente' => $ciNorm]);
        }
        if ($request->filled('telefono_docente')) {
            $telNorm = preg_replace('/\D/', '', preg_replace('/^\+?591\s*/', '', trim((string) $request->input('telefono_docente'))));
            $request->merge(['telefono_docente' => $telNorm]);
        }

        $validated = $request->validate([
            'ci_docente' => ['required', 'string', 'min:6', 'max:13', 'unique:docente,ci_docente', 'regex:/^\d{6,10}(\s?[A-Z0-9]{2})?$/'],
            'nombre_docente' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'apellido_docente' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'telefono_docente' => ['required', 'digits:8', 'regex:/^[67][0-9]{7}$/'],
            'email_docente' => 'nullable|email|max:100',
            'idiomas_ids' => 'required|array|min:1',
            'idiomas_ids.*' => 'exists:idioma,id_idioma',
        ], [
            'ci_docente.regex'       => 'El CI debe tener entre 6 y 10 dígitos más complemento opcional de 2 caracteres.',
            'nombre_docente.min'     => 'El nombre del docente debe tener entre 2 y 60 caracteres alfabéticos.',
            'nombre_docente.regex'   => 'El nombre del docente solo admite letras y espacios.',
            'apellido_docente.min'   => 'El apellido del docente debe tener entre 2 y 60 caracteres alfabéticos.',
            'apellido_docente.regex' => 'El apellido del docente solo admite letras y espacios.',
            'telefono_docente.digits'=> 'El celular del docente debe tener exactamente 8 dígitos numéricos.',
            'telefono_docente.regex' => 'El celular debe tener 8 dígitos e iniciar con 6 o 7.',
        ]);

        $docente = DB::transaction(function () use ($validated) {
            $doc = Docente::create([
                'ci_docente' => $validated['ci_docente'],
                'nombre_docente' => $validated['nombre_docente'],
                'apellido_docente' => $validated['apellido_docente'],
                'telefono_docente' => $validated['telefono_docente'] ?? null,
                'email_docente' => $validated['email_docente'] ?? null,
                'estado_docente' => 'Activo',
            ]);

            $doc->idiomas()->sync($validated['idiomas_ids']);

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'DOCENTE_CREADO', [
                'id_docente' => $doc->id_docente,
                'nombre' => "{$doc->nombre_docente} {$doc->apellido_docente}",
            ], null, 'docente', $doc->id_docente);

            return $doc;
        });

        return response()->json(['message' => 'Docente registrado con éxito', 'data' => $docente->load('idiomas')], 201);
    }

    public function show($id)
    {
        $docente = Docente::with(['idiomas', 'asignacionesParalelo.paralelo.nivel.programa'])->findOrFail($id);
        return response()->json($docente);
    }

    public function update(Request $request, $id)
    {
        $docente = Docente::findOrFail($id);
        if ($request->filled('ci_docente')) {
            $ciNorm = preg_replace('/\s+/', ' ', str_replace('.', '', strtoupper(trim((string) $request->input('ci_docente')))));
            $request->merge(['ci_docente' => $ciNorm]);
        }
        if ($request->filled('telefono_docente')) {
            $telNorm = preg_replace('/\D/', '', preg_replace('/^\+?591\s*/', '', trim((string) $request->input('telefono_docente'))));
            $request->merge(['telefono_docente' => $telNorm]);
        }

        $validated = $request->validate([
            'ci_docente'       => ['sometimes', 'string', 'min:6', 'max:13', 'regex:/^\d{6,10}(\s?[A-Z0-9]{2})?$/'],
            'nombre_docente'   => ['sometimes', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'apellido_docente' => ['sometimes', 'string', 'min:2', 'max:60', 'regex:/^[\p{L}\s]+$/u'],
            'telefono_docente' => ['nullable', 'digits:8', 'regex:/^[67][0-9]{7}$/'],
            'email_docente'    => 'nullable|email|max:100',
            'estado_docente'   => 'sometimes|in:Activo,Inactivo,Licencia',
            'idiomas_ids'      => 'nullable|array',
            'idiomas_ids.*'    => 'exists:idioma,id_idioma',
        ], [
            'ci_docente.regex'       => 'El CI debe tener entre 6 y 10 dígitos más complemento opcional de 2 caracteres.',
            'telefono_docente.digits'=> 'El celular debe tener exactamente 8 dígitos numéricos.',
            'telefono_docente.regex' => 'El celular debe tener 8 dígitos e iniciar con 6 o 7.',
        ]);

        DB::transaction(function () use ($docente, $validated) {
            $docente->update($validated);
            if (isset($validated['idiomas_ids'])) {
                $docente->idiomas()->sync($validated['idiomas_ids']);
            }

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'DOCENTE_ACTUALIZADO', [
                'id_docente' => $docente->id_docente,
            ], null, 'docente', $docente->id_docente);
        });

        return response()->json([
            'message' => "Ficha del docente {$docente->nombre_docente} actualizada exitosamente.",
            'data'    => $docente->load('idiomas'),
        ]);
    }

    public function bajaLogica($id)
    {
        $docente = Docente::withTrashed()->findOrFail($id);
        if ($docente->trashed() || $docente->estado_docente === 'Inactivo') {
            $docente->restore();
            $docente->update(['estado_docente' => 'Activo']);
            $nuevoEstado = 'Activo';
        } else {
            $docente->update(['estado_docente' => 'Inactivo']);
            $docente->delete();
            $nuevoEstado = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'DOCENTE_ESTADO_CAMBIADO', [
            'id_docente' => $docente->id_docente,
            'nombre' => "{$docente->nombre_docente} {$docente->apellido_docente}",
            'nuevo_estado' => $nuevoEstado,
        ], null, 'docente', $docente->id_docente);

        return response()->json([
            'message' => "Baja lógica procesada: Docente {$docente->nombre_docente} cambiado a estado {$nuevoEstado}.",
            'estado'  => $nuevoEstado,
        ]);
    }

    public function destroy($id)
    {
        $docente = Docente::withTrashed()->findOrFail($id);

        if ($docente->estado_docente !== 'Inactivo' && !$docente->trashed()) {
            return response()->json([
                'error' => 'No se puede ejecutar una baja física sin antes dar de baja lógica al docente.'
            ], 422);
        }

        $nombre = "{$docente->nombre_docente} {$docente->apellido_docente}";

        DB::transaction(function () use ($docente) {
            $docente->idiomas()->detach();
            AsignacionDocenteParalelo::where('id_docente', $docente->id_docente)->delete();
            $docente->forceDelete();
        });

        AuditLogger::academico(AuditLogger::LEVEL_CRITICAL, 'DOCENTE_ELIMINADO_DEFINITIVO', [
            'nombre' => $nombre,
        ], null, 'docente');

        return response()->json([
            'message' => "Baja física definitiva ejecutada para el docente {$nombre}."
        ]);
    }
}
