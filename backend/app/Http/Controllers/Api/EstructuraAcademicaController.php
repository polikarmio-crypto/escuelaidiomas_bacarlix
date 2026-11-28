<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Programa;
use App\Models\Nivel;
use App\Models\Libro;
use App\Models\Gestion;
use App\Models\Paralelo;
use App\Models\Inscripcion;
use App\Models\Asistencia;
use App\Services\AuditLogger;

class EstructuraAcademicaController extends Controller
{

    public function index()
    {
        $programas = Programa::with([
            'idioma',
            'tipoPrograma',
            'niveles' => fn($q) => $q->where('estado_nivel', 'Activo')->orderBy('numero_nivel'),
            'niveles.libros' => fn($q) => $q->where('estado_libro', 'Activo')->orderBy('numero_libro'),
        ])
            ->where('estado_programa', 'Activo')
            ->whereHas('idioma', fn($q) => $q->where('estado_idioma', 'Activo'))
            ->orderBy('id_programa')
            ->get();

        return response()->json($programas);
    }

    public function showPrograma($id)
    {
        $programa = Programa::with(['idioma', 'tipoPrograma', 'niveles.libros'])->findOrFail($id);
        return response()->json($programa);
    }

    public function storePrograma(Request $request)
    {
        $validated = $request->validate([
            'id_idioma'               => 'required|exists:idioma,id_idioma',
            'id_tipo_programa'        => 'required|exists:tipo_programa,id_tipo_programa',
            'nombre_programa'         => ['required','string','min:4','max:80','regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\-\.]+$/','not_regex:/^\s+$/'],
            'duracion_anios_programa' => 'nullable|integer|min:1|max:5',
        ], [
            'nombre_programa.min' => 'El nombre del programa debe tener entre 4 y 80 caracteres.',
            'nombre_programa.max' => 'El nombre del programa no debe exceder 80 caracteres.',
        ]);

        $validated['nombre_programa'] = preg_replace('/\s+/', ' ', trim($validated['nombre_programa']));
        if (mb_strlen($validated['nombre_programa']) < 4) {
            return response()->json(['error' => 'El nombre del programa debe tener al menos 4 caracteres significativos.'], 422);
        }

        $existe = Programa::where('id_idioma', $validated['id_idioma'])
            ->where('id_tipo_programa', $validated['id_tipo_programa'])
            ->where('nombre_programa', 'ilike', trim($validated['nombre_programa']))
            ->exists();

        if ($existe) {
            return response()->json([
                'error' => "El programa académico '{$validated['nombre_programa']}' ya se encuentra registrado."
            ], 422);
        }

        $programa = Programa::create([
            'id_idioma'               => $validated['id_idioma'],
            'id_tipo_programa'        => $validated['id_tipo_programa'],
            'nombre_programa'         => trim($validated['nombre_programa']),
            'duracion_anios_programa' => $validated['duracion_anios_programa'] ?? 1,
        ]);

        return response()->json([
            'message' => 'Programa académico registrado exitosamente.',
            'data'    => $programa->load(['idioma', 'tipoPrograma'])
        ], 201);
    }

    public function updatePrograma(Request $request, $id)
    {
        $programa = Programa::findOrFail($id);
        $validated = $request->validate([
            'id_idioma'               => 'required|exists:idioma,id_idioma',
            'id_tipo_programa'        => 'required|exists:tipo_programa,id_tipo_programa',
            'nombre_programa'         => ['required','string','min:4','max:80','regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\-\.]+$/','not_regex:/^\s+$/'],
            'duracion_anios_programa' => 'nullable|integer|min:1|max:5',
        ], [
            'nombre_programa.min' => 'El nombre del programa debe tener entre 4 y 80 caracteres.',
        ]);

        $validated['nombre_programa'] = preg_replace('/\s+/', ' ', trim($validated['nombre_programa']));
        if (mb_strlen($validated['nombre_programa']) < 4) {
            return response()->json(['error' => 'El nombre del programa debe tener al menos 4 caracteres significativos.'], 422);
        }

        $programa->update($validated);
        return response()->json(['message' => 'Programa académico actualizado.', 'data' => $programa]);
    }

    public function destroyPrograma($id)
    {
        $programa = Programa::findOrFail($id);
        $programa->update(['estado_programa' => 'Inactivo']);
        $programa->delete();

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'ESTRUCTURA_BAJA_LOGICA', [
            'submodulo' => 'programas',
            'nombre' => $programa->nombre_programa,
        ], null, 'programa', $programa->id_programa);

        return response()->json(['message' => 'Programa académico dado de baja correctamente.']);
    }

    public function storeNivel(Request $request)
    {
        $validated = $request->validate([
            'id_programa'           => 'required|exists:programa,id_programa',
            'numero_nivel'          => 'required|integer|min:1',
            'nombre_nivel'          => ['required','string','min:4','max:80','regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\/\-\.]+$/','not_regex:/^\s+$/'],
            'cantidad_libros_nivel' => 'nullable|integer|min:1|max:24',
        ], [
            'nombre_nivel.min' => 'El nombre del nivel debe tener entre 4 y 80 caracteres.',
            'nombre_nivel.max' => 'El nombre del nivel no debe exceder 80 caracteres.',
        ]);

        $validated['nombre_nivel'] = preg_replace('/\s+/', ' ', trim($validated['nombre_nivel']));
        if (mb_strlen($validated['nombre_nivel']) < 4) {
            return response()->json(['error' => 'El nombre del nivel debe tener al menos 4 caracteres significativos.'], 422);
        }

        $existe = Nivel::where('id_programa', $validated['id_programa'])
            ->where('numero_nivel', $validated['numero_nivel'])
            ->exists();

        if ($existe) {
            return response()->json([
                'error' => "El nivel {$validated['numero_nivel']} ya existe en este programa académico."
            ], 422);
        }

        $nivel = Nivel::create($validated);
        return response()->json(['message' => 'Nivel curricular registrado con éxito.', 'data' => $nivel], 201);
    }

    public function updateNivel(Request $request, $id)
    {
        $nivel = Nivel::findOrFail($id);
        $validated = $request->validate([
            'numero_nivel'          => 'required|integer|min:1',
            'nombre_nivel'          => ['required','string','min:4','max:80','regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\/\-\.]+$/','not_regex:/^\s+$/'],
            'cantidad_libros_nivel' => 'nullable|integer|min:1|max:24',
        ]);

        $validated['nombre_nivel'] = preg_replace('/\s+/', ' ', trim($validated['nombre_nivel']));
        if (mb_strlen($validated['nombre_nivel']) < 4) {
            return response()->json(['error' => 'El nombre del nivel debe tener al menos 4 caracteres significativos.'], 422);
        }

        $nivel->update($validated);
        return response()->json(['message' => 'Nivel curricular actualizado.', 'data' => $nivel]);
    }

    public function destroyNivel($id)
    {
        $nivel = Nivel::findOrFail($id);
        $nivel->update(['estado_nivel' => 'Inactivo']);
        $nivel->delete();

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'ESTRUCTURA_BAJA_LOGICA', [
            'submodulo' => 'niveles',
            'nombre' => $nivel->nombre_nivel,
        ], null, 'nivel', $nivel->id_nivel);

        return response()->json(['message' => 'Nivel curricular dado de baja correctamente.']);
    }

    public function storeLibro(Request $request)
    {
        $validated = $request->validate([
            'id_nivel'     => 'required|exists:nivel,id_nivel',
            'numero_libro' => 'required|integer|min:1',
            'nombre_libro' => ['required','string','min:4','max:80','regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\/\-\.\(\)]+$/','not_regex:/^\s+$/'],
        ], [
            'nombre_libro.min' => 'El título del libro debe tener entre 4 y 80 caracteres.',
            'nombre_libro.max' => 'El título del libro no debe exceder 80 caracteres.',
        ]);

        $validated['nombre_libro'] = preg_replace('/\s+/', ' ', trim($validated['nombre_libro']));
        if (mb_strlen($validated['nombre_libro']) < 4) {
            return response()->json(['error' => 'El nombre del libro debe tener al menos 4 caracteres significativos.'], 422);
        }

        $existe = Libro::where('id_nivel', $validated['id_nivel'])
            ->where('numero_libro', $validated['numero_libro'])
            ->exists();

        if ($existe) {
            return response()->json([
                'error' => "El libro N° {$validated['numero_libro']} ya está asignado a este nivel."
            ], 422);
        }

        $libro = Libro::create($validated);
        return response()->json(['message' => 'Libro/Texto curricular asignado al nivel con éxito.', 'data' => $libro], 201);
    }

    public function updateLibro(Request $request, $id)
    {
        $libro = Libro::findOrFail($id);
        $validated = $request->validate([
            'numero_libro' => 'required|integer|min:1',
            'nombre_libro' => ['required','string','min:4','max:80','regex:/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\/\-\.\(\)]+$/','not_regex:/^\s+$/'],
        ]);

        $validated['nombre_libro'] = preg_replace('/\s+/', ' ', trim($validated['nombre_libro']));
        if (mb_strlen($validated['nombre_libro']) < 4) {
            return response()->json(['error' => 'El nombre del libro debe tener al menos 4 caracteres significativos.'], 422);
        }

        $libro->update($validated);
        return response()->json(['message' => 'Libro curricular actualizado.', 'data' => $libro]);
    }

    public function destroyLibro($id)
    {
        $libro = Libro::findOrFail($id);
        $libro->update(['estado_libro' => 'Inactivo']);
        $libro->delete();

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'ESTRUCTURA_BAJA_LOGICA', [
            'submodulo' => 'libros',
            'nombre' => $libro->nombre_libro,
        ], null, 'libro', $libro->id_libro);

        return response()->json(['message' => 'Libro dado de baja de la malla curricular.']);
    }

    public function gestiones()
    {
        $anioActual = (int) date('Y');
        $anioMaximo = $anioActual + 1;

        $gestiones = Gestion::withCount('paralelos')
            ->orderByDesc('anio_gestion')
            ->get()
            ->map(function ($g) use ($anioActual) {
                return [
                    'id_gestion'      => $g->id_gestion,
                    'anio_gestion'    => (int) $g->anio_gestion,
                    'estado_gestion'  => $g->estado_gestion,
                    'paralelos_count' => (int) ($g->paralelos_count ?? 0),
                    'es_pasada'       => (int) $g->anio_gestion < $anioActual,
                    'es_solo_lectura' => ((int) $g->anio_gestion < $anioActual) || $g->estado_gestion !== 'Activa',
                ];
            })
            ->values();

        $maxExistente = $gestiones->max('anio_gestion');
        $siguienteSugerido = $maxExistente ? max($anioActual, $maxExistente + 1) : $anioActual;

        return response()->json([
            'anio_actual'              => $anioActual,
            'anio_maximo'              => $anioMaximo,
            'siguiente_anio_sugerido'  => $siguienteSugerido,
            'puede_aperturar_automatico' => $siguienteSugerido <= $anioMaximo,
            'gestiones'                => $gestiones,
        ]);
    }

    public function aperturarGestion(Request $request)
    {
        $anioActual = (int) date('Y');
        $anioMaximo = $anioActual + 1;

        $validated = $request->validate([
            'modo'           => 'required|in:automatico,manual',
            'anio_gestion'   => 'required_if:modo,manual|nullable|integer',
            'estado_gestion' => 'nullable|in:Activa,Cerrada',
        ]);

        if ($validated['modo'] === 'automatico') {
            $maxAnio = Gestion::max('anio_gestion');
            $anio = $maxAnio ? max($anioActual, (int) $maxAnio + 1) : $anioActual;
        } else {
            $anio = (int) $validated['anio_gestion'];
        }

        if ($anio < $anioActual) {
            return response()->json([
                'error' => "No se pueden aperturar gestiones de años pasados ({$anio}). Solo desde {$anioActual} hasta {$anioMaximo}."
            ], 422);
        }

        if ($anio > $anioMaximo) {
            return response()->json([
                'error' => "Restricción de planificación: solo se permite aperturar hasta 1 año adicional al actual (máximo {$anioMaximo})."
            ], 422);
        }

        if (Gestion::where('anio_gestion', $anio)->exists()) {
            return response()->json([
                'error' => "La gestión académica {$anio} ya se encuentra registrada en el sistema."
            ], 422);
        }

        $estado = $validated['estado_gestion'] ?? 'Activa';
        $gestion = Gestion::create([
            'anio_gestion'   => $anio,
            'estado_gestion' => $estado,
        ]);

        AuditLogger::academico(AuditLogger::LEVEL_INFO, 'GESTION_APERTURADA', [
            'id_gestion'   => $gestion->id_gestion,
            'anio_gestion' => $anio,
            'modo'         => $validated['modo'],
            'estado'       => $estado,
        ], null, 'gestion', $gestion->id_gestion);

        return response()->json([
            'message' => "Gestión académica {$anio} aperturada exitosamente (modo {$validated['modo']}).",
            'data'    => $gestion,
        ], 201);
    }

    public function historicoGestion(Request $request, $id)
    {
        $gestion = Gestion::findOrFail($id);
        $anioActual = (int) date('Y');
        $esSoloLectura = ((int) $gestion->anio_gestion < $anioActual) || $gestion->estado_gestion !== 'Activa';

        $paralelos = Paralelo::withTrashed()
            ->where('id_gestion', $gestion->id_gestion)
            ->with([
                'nivel:id_nivel,id_programa,nombre_nivel,numero_nivel',
                'nivel.programa:id_programa,id_idioma,nombre_programa',
                'nivel.programa.idioma:id_idioma,nombre_idioma',
                'aula:id_aula,nombre_aula',
                'horario:id_horario,hora_inicio_horario,hora_fin_horario',
                'modalidad:id_modalidad,nombre_modalidad',
                'docenteActual.docente:id_docente,nombre_docente,apellido_docente',
            ])
            ->withCount('inscripciones')
            ->orderBy('codigo_paralelo')
            ->get()
            ->map(function ($p) {
                $doc = $p->docenteActual?->docente;
                return [
                    'id_paralelo'     => $p->id_paralelo,
                    'codigo_paralelo' => $p->codigo_paralelo,
                    'idioma'          => $p->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma',
                    'programa'        => $p->nivel?->programa?->nombre_programa ?? 'Programa',
                    'nivel'           => $p->nivel?->nombre_nivel ?? 'Nivel',
                    'aula'            => $p->aula?->nombre_aula ?? 'Aula',
                    'horario'         => $p->horario ? "{$p->horario->hora_inicio_horario} - {$p->horario->hora_fin_horario}" : 'Horario',
                    'modalidad'       => $p->modalidad?->nombre_modalidad ?? 'Presencial',
                    'docente'         => $doc ? "{$doc->nombre_docente} {$doc->apellido_docente}" : 'Sin docente',
                    'inscritos'       => (int) ($p->inscripciones_count ?? 0),
                    'estado_paralelo' => $p->estado_paralelo,
                ];
            })
            ->values();

        $idParalelo = $request->filled('id_paralelo')
            ? (int) $request->query('id_paralelo')
            : ($paralelos->first()['id_paralelo'] ?? null);

        $notas = collect();
        $asistencias = collect();

        if ($idParalelo) {
            $inscripciones = Inscripcion::query()
                ->where('id_paralelo', $idParalelo)
                ->with([
                    'estudiante' => fn($q) => $q->withTrashed()->select(['id_estudiante', 'codigo_eie', 'ci_estudiante', 'nombre_estudiante', 'apellido_estudiante', 'tipo_estudiante']),
                    'librosAvance.libro' => fn($q) => $q->withTrashed(),
                    'librosAvance.evaluacion',
                    'examenNivel',
                ])
                ->orderBy('id_inscripcion')
                ->get();

            $asistenciasPorIns = Asistencia::query()
                ->where('id_paralelo', $idParalelo)
                ->orderByDesc('fecha_asistencia')
                ->get()
                ->groupBy('id_inscripcion');

            $notas = $inscripciones->map(function ($ins) {
                $est = $ins->estudiante;
                $notasLibros = $ins->librosAvance
                    ->map(fn($la) => $la->evaluacion?->nota_final_libro)
                    ->filter(fn($n) => $n !== null);
                $promedio = $notasLibros->isNotEmpty() ? round($notasLibros->avg(), 2) : null;

                return [
                    'id_inscripcion' => $ins->id_inscripcion,
                    'codigo_eie'     => $est?->codigo_eie ?? ($est ? sprintf('EIE-%s-%05d', date('Y'), $est->id_estudiante) : 'N/A'),
                    'estudiante'     => $est ? "{$est->nombre_estudiante} {$est->apellido_estudiante}" : 'Estudiante',
                    'ci'             => $est?->ci_estudiante ?? '—',
                    'estado_matricula' => $ins->estado_inscripcion,
                    'libros_evaluados' => $notasLibros->count(),
                    'promedio_final' => $promedio,
                    'nota_examen_nivel' => $ins->examenNivel?->nota_examen_nivel ?? null,
                    'aprobado_nivel' => $ins->examenNivel?->aprobado_nivel ?? ($promedio !== null ? $promedio >= 70 : null),
                ];
            })->values();

            $asistencias = $inscripciones->map(function ($ins) use ($asistenciasPorIns) {
                $est = $ins->estudiante;
                $regs = $asistenciasPorIns->get($ins->id_inscripcion, collect());
                $total = $regs->count();
                $presentes = $regs->where('estado_asistencia', 'Presente')->count();
                $atrasos = $regs->where('estado_asistencia', 'Atraso')->count();
                $faltas = $regs->where('estado_asistencia', 'Falta')->count();
                $licencias = $regs->where('estado_asistencia', 'Licencia')->count();

                return [
                    'id_inscripcion' => $ins->id_inscripcion,
                    'codigo_eie'     => $est?->codigo_eie ?? ($est ? sprintf('EIE-%s-%05d', date('Y'), $est->id_estudiante) : 'N/A'),
                    'estudiante'     => $est ? "{$est->nombre_estudiante} {$est->apellido_estudiante}" : 'Estudiante',
                    'ci'             => $est?->ci_estudiante ?? '—',
                    'total_sesiones' => $total,
                    'presentes'      => $presentes,
                    'atrasos'        => $atrasos,
                    'faltas'         => $faltas,
                    'licencias'      => $licencias,
                    'porcentaje_asistencia' => $total > 0 ? round((($presentes + $atrasos) / $total) * 100, 1) : 100.0,
                ];
            })->values();
        }

        if ($request->query('export') === 'csv') {
            $paraleloInfo = $paralelos->firstWhere('id_paralelo', $idParalelo);
            $codigoPar = $paraleloInfo['codigo_paralelo'] ?? 'GENERAL';
            $filename = "reporte_gestion_{$gestion->anio_gestion}_{$codigoPar}.csv";
            $asistMap = $asistencias->keyBy('id_inscripcion');

            $lines = ["\xEF\xBB\xBFGestion,Paralelo,Codigo EIE,Estudiante,CI,Estado Matricula,Promedio Notas,Asistencia %,Presentes,Faltas"];
            foreach ($notas as $n) {
                $a = $asistMap->get($n['id_inscripcion']);
                $row = [
                    $gestion->anio_gestion,
                    $codigoPar,
                    $n['codigo_eie'],
                    '"' . str_replace('"', '""', $n['estudiante']) . '"',
                    $n['ci'],
                    $n['estado_matricula'],
                    $n['promedio_final'] ?? 'N/D',
                    ($a['porcentaje_asistencia'] ?? 100) . '%',
                    $a['presentes'] ?? 0,
                    $a['faltas'] ?? 0,
                ];
                $lines[] = implode(',', $row);
            }

            return response(implode("\n", $lines), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        return response()->json([
            'gestion' => [
                'id_gestion'      => $gestion->id_gestion,
                'anio_gestion'    => (int) $gestion->anio_gestion,
                'estado_gestion'  => $gestion->estado_gestion,
                'es_solo_lectura' => $esSoloLectura,
            ],
            'paralelos'           => $paralelos,
            'id_paralelo_activo'  => $idParalelo,
            'notas'               => $notas,
            'asistencias'         => $asistencias,
        ]);
    }
}
