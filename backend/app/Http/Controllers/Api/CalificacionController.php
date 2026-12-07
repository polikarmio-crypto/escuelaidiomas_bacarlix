<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\EvaluacionLibro;
use App\Models\InscripcionLibro;
use App\Models\ExamenNivel;
use App\Models\Paralelo;
use App\Models\AsignacionDocenteParalelo;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CalificacionController extends Controller
{

    public static function obtenerMejoresPorIdioma(?int $idIdioma = null, ?array $paraleloIds = null): array
    {
        $query = DB::table('evaluacion_libro')
            ->join('inscripcion_libro', 'evaluacion_libro.id_inscripcion_libro', '=', 'inscripcion_libro.id_inscripcion_libro')
            ->join('inscripcion', 'inscripcion_libro.id_inscripcion', '=', 'inscripcion.id_inscripcion')
            ->join('estudiante', 'inscripcion.id_estudiante', '=', 'estudiante.id_estudiante')
            ->join('paralelo', 'inscripcion.id_paralelo', '=', 'paralelo.id_paralelo')
            ->join('nivel', 'paralelo.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->join('idioma', 'programa.id_idioma', '=', 'idioma.id_idioma')
            ->leftJoin('estudiante_militar', 'estudiante.id_estudiante', '=', 'estudiante_militar.id_estudiante')
            ->whereNull('estudiante.deleted_at')
            ->whereNull('paralelo.deleted_at')
            ->whereNull('idioma.deleted_at')
            ->where('idioma.estado_idioma', 'Activo')
            ->whereIn('paralelo.estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
            ->whereIn('inscripcion.estado_inscripcion', ['Activa', 'En curso'])
            ->whereNotNull('evaluacion_libro.nota_final_libro');

        if ($idIdioma) {
            $query->where('idioma.id_idioma', $idIdioma);
        }

        if ($paraleloIds !== null) {
            if (empty($paraleloIds)) {
                return ['cuadro_honor' => [], 'por_estudiante' => []];
            }
            $query->whereIn('paralelo.id_paralelo', $paraleloIds);
        }

        $rows = $query
            ->groupBy(
                'idioma.id_idioma',
                'idioma.nombre_idioma',
                'estudiante.id_estudiante',
                'estudiante.codigo_eie',
                'estudiante.nombre_estudiante',
                'estudiante.apellido_estudiante',
                'estudiante.tipo_estudiante',
                'estudiante_militar.grado_militar'
            )
            ->selectRaw('
                idioma.id_idioma,
                idioma.nombre_idioma,
                estudiante.id_estudiante,
                estudiante.codigo_eie,
                estudiante.nombre_estudiante,
                estudiante.apellido_estudiante,
                estudiante.tipo_estudiante,
                estudiante_militar.grado_militar,
                ROUND(AVG(evaluacion_libro.nota_final_libro)::numeric, 2) as promedio
            ')
            ->havingRaw('AVG(evaluacion_libro.nota_final_libro) >= 71.0')
            ->orderByDesc('promedio')
            ->orderBy('estudiante.id_estudiante')
            ->get();

        $cuadroHonor = [];
        $porEstudiante = [];
        $idiomasVistos = [];

        foreach ($rows as $row) {
            $idmId = (int) $row->id_idioma;
            if (isset($idiomasVistos[$idmId])) {
                continue;
            }
            $idiomasVistos[$idmId] = true;

            $idiomaUpper = mb_strtoupper($row->nombre_idioma, 'UTF-8');
            $badge = "MEJOR PROMEDIO - {$idiomaUpper}";
            $estId = (int) $row->id_estudiante;

            $item = [
                'id_idioma'       => $idmId,
                'idioma'          => $row->nombre_idioma,
                'id_estudiante'   => $estId,
                'codigo_eie'      => $row->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId),
                'nombre_completo' => "{$row->nombre_estudiante} {$row->apellido_estudiante}",
                'tipo'            => $row->tipo_estudiante,
                'grado_militar'   => $row->grado_militar,
                'promedio'        => (float) $row->promedio,
                'badge'           => $badge,
            ];

            $cuadroHonor[] = $item;
            $porEstudiante[$estId][] = $item;
        }

        return [
            'cuadro_honor'   => $cuadroHonor,
            'por_estudiante' => $porEstudiante,
        ];
    }

    public function notasParalelo(Request $request, $idParalelo)
    {
        $paralelo = Paralelo::query()
            ->select(['id_paralelo', 'id_nivel', 'codigo_paralelo'])
            ->with('nivel:id_nivel,nombre_nivel')
            ->findOrFail($idParalelo);

        if ($request->filled('id_docente')) {
            $idDoc = (int) $request->id_docente;
            $esDocenteAsignado = AsignacionDocenteParalelo::where('id_paralelo', $idParalelo)
                ->where('id_docente', $idDoc)
                ->whereNull('fecha_fin_asignacion')
                ->exists();

            if (!$esDocenteAsignado) {
                return response()->json([
                    'error' => "Acceso restringido: Usted no tiene asignación activa para el paralelo {$paralelo->codigo_paralelo}."
                ], 403);
            }
        }

        $inscripcionesQuery = \App\Models\Inscripcion::query()
            ->select(['id_inscripcion', 'id_estudiante', 'id_paralelo'])
            ->where('id_paralelo', $idParalelo)
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'estudiante.militar:id_estudiante,grado_militar',
                'librosAvance' => function ($q) {
                    $q->select(['id_inscripcion_libro', 'id_inscripcion', 'id_libro', 'estado_libro'])
                      ->orderBy('id_inscripcion_libro');
                },
                'librosAvance.libro:id_libro,nombre_libro,numero_libro',
                'librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_examen_libro,nota_defensa_oral,nota_participacion_libro,nota_final_libro,id_docente_calificador',
                'librosAvance.evaluacion.docenteCalificador:id_docente,nombre_docente,apellido_docente',
            ]);

        if ($request->filled('id_estudiante')) {
            $inscripcionesQuery->where('id_estudiante', (int) $request->id_estudiante);
        } elseif ($request->filled('email')) {
            $email = trim($request->email);
            $inscripcionesQuery->whereHas('estudiante', function ($q) use ($email) {
                $q->where('email_estudiante', 'ilike', $email);
            });
        }

        $inscripcionesColeccion = $inscripcionesQuery
            ->orderBy('id_inscripcion')
            ->get();

        $mejoresData = self::obtenerMejoresPorIdioma();
        $mejoresPorEstudiante = $mejoresData['por_estudiante'];

        $matriz = $inscripcionesColeccion->filter(fn($ins) => $ins->estudiante !== null)->map(function ($ins) use ($mejoresPorEstudiante) {
            $estId = (int) $ins->estudiante->id_estudiante;
            $honores = $mejoresPorEstudiante[$estId] ?? [];
            $honorPrincipal = $honores[0] ?? null;

            return [
                'id_inscripcion' => $ins->id_inscripcion,
                'estudiante' => [
                    'id_estudiante'         => $estId,
                    'codigo_eie'            => $ins->estudiante->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId),
                    'nombre_completo'       => "{$ins->estudiante->nombre_estudiante} {$ins->estudiante->apellido_estudiante}",
                    'ci'                    => $ins->estudiante->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId),
                    'tipo'                  => $ins->estudiante->tipo_estudiante,
                    'grado_militar'         => $ins->estudiante->militar ? $ins->estudiante->militar->grado_militar : null,
                    'es_mejor_promedio'     => !empty($honores),
                    'mejor_promedio_idioma' => $honorPrincipal['idioma'] ?? null,
                    'mejor_promedio_badge'  => $honorPrincipal['badge'] ?? null,
                    'honores'               => $honores,
                ],
                'libros_evaluados' => $ins->librosAvance->map(function ($libAvance) {
                    $eval = $libAvance->evaluacion;
                    return [
                        'id_inscripcion_libro' => $libAvance->id_inscripcion_libro,
                        'libro' => $libAvance->libro?->nombre_libro ?? 'Sin libro',
                        'numero_libro' => $libAvance->libro?->numero_libro ?? 0,
                        'estado_libro' => $libAvance->estado_libro,
                        'nota_examen' => $eval ? $eval->nota_examen_libro : null,
                        'nota_oral' => $eval ? $eval->nota_defensa_oral : null,
                        'nota_participacion' => $eval ? $eval->nota_participacion_libro : null,
                        'nota_final' => $eval ? $eval->nota_final_libro : null,
                        'aprobado' => $eval ? $eval->esAprobado() : false,
                        'docente_calificador' => $eval && $eval->docenteCalificador ? "{$eval->docenteCalificador->nombre_docente} {$eval->docenteCalificador->apellido_docente}" : null,
                    ];
                }),
            ];
        })->values();

        return response()->json([
            'paralelo' => $paralelo->codigo_paralelo,
            'nivel' => $paralelo->nivel?->nombre_nivel ?? 'Nivel',
            'alumnos' => $matriz,
        ]);
    }

    public function registrarNotaLibro(Request $request)
    {
        $validated = $request->validate([
            'id_inscripcion_libro'     => 'required|exists:inscripcion_libro,id_inscripcion_libro',
            'nota_examen_libro'        => 'nullable|numeric|min:0|max:100',
            'nota_defensa_oral'        => 'nullable|numeric|min:0|max:100',
            'nota_participacion_libro' => 'nullable|numeric|min:0|max:100',
            'nota_final_directa'       => 'nullable|numeric|min:0|max:100',
            'fecha_evaluacion_libro'   => 'nullable|date|before_or_equal:today',
            'id_docente_calificador'   => 'required|exists:docente,id_docente',
        ]);

        $inscripcionLibro = InscripcionLibro::with(['libro', 'inscripcion.paralelo.nivel.programa.idioma', 'inscripcion.estudiante'])
            ->findOrFail($validated['id_inscripcion_libro']);

        $paralelo = $inscripcionLibro->inscripcion->paralelo;
        $docenteId = (int) $validated['id_docente_calificador'];

        $esDocenteAsignado = AsignacionDocenteParalelo::where('id_paralelo', $paralelo->id_paralelo)
            ->where('id_docente', $docenteId)
            ->whereNull('fecha_fin_asignacion')
            ->exists();

        if (!$esDocenteAsignado) {
            AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'RESTRICCION_DOCENTE_NO_ASIGNADO', [
                'id_docente' => $docenteId,
                'id_paralelo' => $paralelo->id_paralelo,
                'codigo_paralelo' => $paralelo->codigo_paralelo,
                'id_estudiante' => $inscripcionLibro->inscripcion->id_estudiante,
            ], null, 'evaluacion_libro');

            return response()->json([
                'error' => "Restricción académica activa: El docente no se encuentra asignado oficialmente al paralelo {$paralelo->codigo_paralelo}."
            ], 403);
        }

        $idIdiomaRequerido = $paralelo->nivel->programa->id_idioma;
        $tieneIdioma = DB::table('docente_idioma')
            ->where('id_docente', $docenteId)
            ->where('id_idioma', $idIdiomaRequerido)
            ->exists();

        if (!$tieneIdioma) {
            AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'RESTRICCION_DOCENTE_IDIOMA_INCOMPATIBLE', [
                'id_docente' => $docenteId,
                'id_idioma' => $idIdiomaRequerido,
                'idioma' => $paralelo->nivel->programa->idioma->nombre_idioma,
            ], null, 'evaluacion_libro');

            return response()->json([
                'error' => "Restricción idiomática: El docente no posee habilitación para calificar en el idioma {$paralelo->nivel->programa->idioma->nombre_idioma}."
            ], 403);
        }

        return DB::transaction(function () use ($validated, $inscripcionLibro) {
            if (isset($validated['nota_final_directa']) && $validated['nota_final_directa'] !== null) {
                $notaFinal = round((float) $validated['nota_final_directa'], 2);
                $notaExamen = $validated['nota_examen_libro'] ?? $notaFinal;
                $notaOral = $validated['nota_defensa_oral'] ?? $notaFinal;
                $notaPart = $validated['nota_participacion_libro'] ?? $notaFinal;
            } else {
                $notaExamen = (float) ($validated['nota_examen_libro'] ?? 0);
                $notaOral   = (float) ($validated['nota_defensa_oral'] ?? 0);
                $notaPart   = (float) ($validated['nota_participacion_libro'] ?? 0);
                $notaFinal  = round(($notaExamen * 0.80) + ($notaOral * 0.10) + ($notaPart * 0.10), 2);
            }

            $esAprobado = $notaFinal >= 71.0;

            $evaluacion = EvaluacionLibro::updateOrCreate(
                ['id_inscripcion_libro' => $validated['id_inscripcion_libro']],
                [
                    'nota_examen_libro'        => $notaExamen,
                    'nota_defensa_oral'        => $notaOral,
                    'nota_participacion_libro' => $notaPart,
                    'nota_final_libro'         => $notaFinal,
                    'id_docente_calificador'   => $validated['id_docente_calificador'],
                    'fecha_evaluacion_libro'   => $validated['fecha_evaluacion_libro'] ?? Carbon::now()->toDateString(),
                ]
            );

            $inscripcionLibro->update([
                'fecha_fin_libro' => Carbon::now()->toDateString(),
                'estado_libro' => $esAprobado ? 'Aprobado' : 'Reprobado',
            ]);

            if ($esAprobado) {
                $libroActual = $inscripcionLibro->libro;
                $siguienteLibro = $inscripcionLibro->inscripcion->paralelo->nivel->libros()
                    ->where('numero_libro', '>', $libroActual->numero_libro)
                    ->orderBy('numero_libro')
                    ->first();

                if ($siguienteLibro) {
                    InscripcionLibro::firstOrCreate(
                        [
                            'id_inscripcion' => $inscripcionLibro->id_inscripcion,
                            'id_libro' => $siguienteLibro->id_libro,
                        ],
                        [
                            'fecha_inicio_libro' => Carbon::now()->toDateString(),
                            'estado_libro' => 'En curso',
                        ]
                    );
                }
            }

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'CALIFICACION_REGISTRADA', [
                'id_inscripcion_libro' => $validated['id_inscripcion_libro'],
                'id_docente' => $validated['id_docente_calificador'],
                'nota_final' => $notaFinal,
                'resultado' => $esAprobado ? 'APROBADO' : 'REPROBADO',
            ], null, 'evaluacion_libro', $evaluacion->id_evaluacion_libro);

            return response()->json([
                'message' => 'Calificación procesada exitosamente bajo normativa institucional.',
                'nota_final' => $notaFinal,
                'resultado' => $esAprobado ? 'APROBADO' : 'REPROBADO',
                'data' => $evaluacion,
            ]);
        });
    }

    public function registrarExamenNivel(Request $request)
    {
        $validated = $request->validate([
            'id_inscripcion' => 'required|exists:inscripcion,id_inscripcion',
            'nota_examen_nivel' => 'required|numeric|min:0|max:100',
            'fecha_examen_nivel' => 'nullable|date|before_or_equal:today',
            'id_docente_calificador' => 'required|exists:docente,id_docente',
        ]);

        $aprobado = $validated['nota_examen_nivel'] >= 71.0;

        $examen = ExamenNivel::updateOrCreate(
            ['id_inscripcion' => $validated['id_inscripcion']],
            [
                'nota_examen_nivel' => $validated['nota_examen_nivel'],
                'id_docente_calificador' => $validated['id_docente_calificador'],
                'fecha_examen_nivel' => $validated['fecha_examen_nivel'] ?? Carbon::now()->toDateString(),
                'estado_examen_nivel' => $aprobado ? 'Aprobado' : 'Reprobado',
            ]
        );

        AuditLogger::academico(AuditLogger::LEVEL_INFO, 'EXAMEN_NIVEL_REGISTRADO', [
            'id_inscripcion' => $validated['id_inscripcion'],
            'id_docente' => $validated['id_docente_calificador'],
            'nota' => $validated['nota_examen_nivel'],
            'resultado' => $aprobado ? 'APROBADO' : 'REPROBADO',
        ], null, 'examen_nivel', $examen->id_examen_nivel);

        return response()->json([
            'message' => 'Examen de suficiencia de nivel registrado con éxito',
            'resultado' => $aprobado ? 'APROBADO' : 'REPROBADO',
            'data' => $examen,
        ]);
    }
}
