<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Paralelo;
use App\Models\AsignacionDocenteParalelo;
use App\Models\Gestion;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ParaleloController extends Controller
{
    public function index(Request $request)
    {
        $gestionActiva = Gestion::select(['id_gestion'])->where('estado_gestion', 'Activa')->first();
        $idGestion = $request->get('id_gestion', $gestionActiva ? $gestionActiva->id_gestion : null);

        $query = Paralelo::query()
            ->select([
                'id_paralelo',
                'id_nivel',
                'id_aula',
                'id_horario',
                'id_modalidad',
                'id_gestion',
                'codigo_paralelo',
                'capacidad_maxima_paralelo',
                'capacidad_minima_apertura',
                'estado_paralelo',
            ])
            ->with([
                'nivel:id_nivel,id_programa,nombre_nivel',
                'nivel.programa:id_programa,id_idioma,nombre_programa',
                'nivel.programa.idioma:id_idioma,nombre_idioma',
                'aula:id_aula,nombre_aula',
                'horario:id_horario,hora_inicio_horario,hora_fin_horario',
                'modalidad:id_modalidad,nombre_modalidad',
                'docenteActual.docente:id_docente,nombre_docente,apellido_docente',
            ])
            ->withCount([
                'inscripciones as inscritos_activos_count' => function ($q) {
                    $q->where('estado_inscripcion', 'Activa')->whereHas('estudiante');
                },
            ])
            ->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso']);

        if ($idGestion) {
            $query->where('id_gestion', $idGestion);
        }

        if ($request->filled('id_docente')) {
            $idDoc = (int) $request->id_docente;
            $query->whereHas('asignacionesDocente', function ($q) use ($idDoc) {
                $q->where('id_docente', $idDoc)->whereNull('fecha_fin_asignacion');
            });
        } elseif ($request->filled('email_docente')) {
            $email = trim($request->email_docente);
            $query->whereHas('asignacionesDocente.docente', function ($q) use ($email) {
                $q->where('email_docente', 'ilike', "%{$email}%")->whereNull('asignacion_docente_paralelo.fecha_fin_asignacion');
            });
        }

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('codigo_paralelo', 'ilike', "%{$search}%")
                    ->orWhereHas('nivel', fn ($n) => $n->where('nombre_nivel', 'ilike', "%{$search}%"))
                    ->orWhereHas('nivel.programa.idioma', fn ($i) => $i->where('nombre_idioma', 'ilike', "%{$search}%"))
                    ->orWhereHas('aula', fn ($a) => $a->where('nombre_aula', 'ilike', "%{$search}%"))
                    ->orWhereHas('docenteActual.docente', function ($d) use ($search) {
                        $d->where('nombre_docente', 'ilike', "%{$search}%")
                          ->orWhere('apellido_docente', 'ilike', "%{$search}%");
                    });
            });
        }

        $query->orderBy('id_paralelo');

        $paginated = BatchPaginator::paginate($query, $request, function ($p) {
            $docenteAsignado = $p->docenteActual;
            $inscritos = (int) ($p->inscritos_activos_count ?? 0);
            $capMax = $p->capacidad_maxima_paralelo;
            $capEfectiva = ((int) ($capMax ?? 30)) > 0 ? (int) $capMax : 30;

            return [
                'id_paralelo'               => $p->id_paralelo,
                'codigo_paralelo'           => $p->codigo_paralelo,
                'idioma'                    => $p->nivel && $p->nivel->programa && $p->nivel->programa->idioma ? $p->nivel->programa->idioma->nombre_idioma : 'Inglés',
                'id_idioma'                 => $p->nivel && $p->nivel->programa ? $p->nivel->programa->id_idioma : 1,
                'programa'                  => $p->nivel && $p->nivel->programa ? $p->nivel->programa->nombre_programa : 'Plan de Idioma Inglés',
                'nivel'                     => $p->nivel ? $p->nivel->nombre_nivel : 'Básico',
                'aula'                      => $p->aula ? $p->aula->nombre_aula : 'Aula General',
                'horario'                   => $p->horario ? "{$p->horario->hora_inicio_horario} - {$p->horario->hora_fin_horario}" : 'Horario Regular',
                'modalidad'                 => $p->modalidad ? $p->modalidad->nombre_modalidad : 'Presencial',
                'docente_actual'            => $docenteAsignado && $docenteAsignado->docente ? "{$docenteAsignado->docente->nombre_docente} {$docenteAsignado->docente->apellido_docente}" : 'Sin docente asignado',
                'id_docente_actual'         => ($docenteAsignado && $docenteAsignado->docente) ? $docenteAsignado->docente->id_docente : null,
                'dias_en_aula'              => $docenteAsignado ? $docenteAsignado->dias_en_aula : 0,
                'inscritos'                 => $inscritos,
                'inscripciones_count'       => $inscritos,
                'capacidad_maxima'          => $capMax,
                'capacidad_maxima_paralelo' => $capMax,
                'capacidad_minima_apertura' => $p->capacidad_minima_apertura,
                'cupo_disponible'           => $inscritos < $capEfectiva,
                'cupos_disponibles'         => max(0, $capEfectiva - $inscritos),
                'estado'                    => $p->estado_paralelo,
                'estado_paralelo'           => $p->estado_paralelo,
            ];
        });

        return response()->json($paginated);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_nivel' => 'required|exists:nivel,id_nivel',
            'id_aula' => 'required|exists:aula,id_aula',
            'id_horario' => 'required|exists:horario,id_horario',
            'id_modalidad' => 'required|exists:modalidad,id_modalidad',
            'id_gestion' => 'required|exists:gestion,id_gestion',
            'codigo_paralelo' => ['required', 'string', 'min:5', 'max:20', 'regex:/^[A-Za-z0-9\-\_]{5,20}$/'],
            'capacidad_maxima_paralelo' => 'nullable|integer|min:5|max:60',
            'capacidad_minima_apertura' => 'nullable|integer|min:1|max:30',
            'id_docente_inicial' => 'nullable|exists:docente,id_docente',
        ], [
            'codigo_paralelo.min'   => 'El código del paralelo debe tener entre 5 y 20 caracteres.',
            'codigo_paralelo.max'   => 'El código del paralelo no debe exceder 20 caracteres.',
            'codigo_paralelo.regex' => 'El código solo admite letras, números, guiones y guiones bajos.',
        ]);

        $solapamiento = Paralelo::where('id_gestion', $validated['id_gestion'])
            ->where('id_aula', $validated['id_aula'])
            ->where('id_horario', $validated['id_horario'])
            ->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
            ->exists();

        if ($solapamiento) {
            AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'SOLAPAMIENTO_AULA_HORARIO', [
                'id_aula' => $validated['id_aula'],
                'id_horario' => $validated['id_horario'],
            ]);

            return response()->json([
                'error' => 'Conflicto de infraestructura: El aula seleccionada ya se encuentra ocupada en ese horario y gestión.'
            ], 422);
        }

        $paralelo = DB::transaction(function () use ($validated) {
            $p = Paralelo::create([
                'id_nivel' => $validated['id_nivel'],
                'id_aula' => $validated['id_aula'],
                'id_horario' => $validated['id_horario'],
                'id_modalidad' => $validated['id_modalidad'],
                'id_gestion' => $validated['id_gestion'],
                'codigo_paralelo' => strtoupper($validated['codigo_paralelo']),
                'capacidad_maxima_paralelo' => $validated['capacidad_maxima_paralelo'] ?? 30,
                'capacidad_minima_apertura' => 10,
                'estado_paralelo' => 'Abierto',
            ]);

            if (!empty($validated['id_docente_inicial'])) {
                AsignacionDocenteParalelo::create([
                    'id_paralelo' => $p->id_paralelo,
                    'id_docente' => $validated['id_docente_inicial'],
                    'fecha_inicio_asignacion' => Carbon::now()->toDateString(),
                    'fecha_fin_asignacion' => null,
                ]);
            }

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'PARALELO_APERTURADO', [
                'id_paralelo' => $p->id_paralelo,
                'codigo' => $p->codigo_paralelo,
            ], null, 'paralelo', $p->id_paralelo);

            return $p;
        });

        return response()->json([
            'message' => 'Paralelo aperturado exitosamente.',
            'data' => $paralelo->load(['aula', 'horario', 'nivel.programa.idioma']),
        ], 201);
    }

    public function asignarDocente(Request $request, $id)
    {
        $validated = $request->validate([
            'id_docente' => 'required|exists:docente,id_docente',
        ]);

        $paralelo = Paralelo::findOrFail($id);

        DB::transaction(function () use ($paralelo, $validated) {
            AsignacionDocenteParalelo::where('id_paralelo', $paralelo->id_paralelo)
                ->whereNull('fecha_fin_asignacion')
                ->update(['fecha_fin_asignacion' => Carbon::now()->toDateString()]);

            AsignacionDocenteParalelo::create([
                'id_paralelo' => $paralelo->id_paralelo,
                'id_docente' => $validated['id_docente'],
                'fecha_inicio_asignacion' => Carbon::now()->toDateString(),
                'fecha_fin_asignacion' => null,
            ]);

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'DOCENTE_ASIGNADO_MANUALMENTE', [
                'id_paralelo' => $paralelo->id_paralelo,
                'id_docente' => $validated['id_docente'],
            ], null, 'paralelo', $paralelo->id_paralelo);
        });

        return response()->json(['message' => 'Docente asignado correctamente.']);
    }

    public function asignarAula(Request $request, $id)
    {
        $validated = $request->validate([
            'id_aula' => 'required|exists:aula,id_aula',
        ]);

        $paralelo = Paralelo::findOrFail($id);
        $paralelo->id_aula = $validated['id_aula'];
        $paralelo->save();

        AuditLogger::academico(AuditLogger::LEVEL_INFO, 'AULA_ASIGNADA_MANUALMENTE', [
            'id_paralelo' => $paralelo->id_paralelo,
            'id_aula' => $validated['id_aula'],
        ], null, 'paralelo', $paralelo->id_paralelo);

        return response()->json(['message' => 'Aula reasignada correctamente.', 'data' => $paralelo->load('aula')]);
    }

    public function show($id)
    {
        $paralelo = Paralelo::query()
            ->select([
                'id_paralelo',
                'id_nivel',
                'id_aula',
                'id_horario',
                'id_modalidad',
                'id_gestion',
                'codigo_paralelo',
                'capacidad_maxima_paralelo',
                'capacidad_minima_apertura',
                'estado_paralelo',
            ])
            ->with([
                'nivel:id_nivel,id_programa,nombre_nivel',
                'nivel.programa:id_programa,id_idioma,nombre_programa',
                'nivel.programa.idioma:id_idioma,nombre_idioma',
                'aula:id_aula,nombre_aula',
                'horario:id_horario,hora_inicio_horario,hora_fin_horario',
                'docenteActual:id_asignacion,id_paralelo,id_docente,fecha_inicio_asignacion',
                'docenteActual.docente:id_docente,nombre_docente,apellido_docente',
                'inscripciones:id_inscripcion,id_estudiante,id_paralelo,estado_inscripcion',
                'inscripciones.estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'inscripciones.estudiante.militar:id_estudiante,grado_militar,unidad_militar',
            ])
            ->findOrFail($id);

        return response()->json($paralelo);
    }

    public function update(Request $request, $id)
    {
        $paralelo = Paralelo::findOrFail($id);
        $validated = $request->validate([
            'codigo_paralelo'           => ['sometimes', 'string', 'min:5', 'max:20', 'regex:/^[A-Za-z0-9\-\_]{5,}$/'],
            'id_aula'                   => 'sometimes|exists:aula,id_aula',
            'id_horario'                => 'sometimes|exists:horario,id_horario',
            'id_modalidad'              => 'sometimes|exists:modalidad,id_modalidad',
            'capacidad_maxima_paralelo' => 'sometimes|integer|min:5|max:60',
            'estado_paralelo'           => 'sometimes|in:Abierto,En curso,Inactivo,Cancelado',
        ]);

        $paralelo->update($validated);

        AuditLogger::academico(AuditLogger::LEVEL_INFO, 'PARALELO_ACTUALIZADO', [
            'id_paralelo' => $paralelo->id_paralelo,
            'codigo'      => $paralelo->codigo_paralelo,
        ], null, 'paralelo', $paralelo->id_paralelo);

        return response()->json([
            'message' => 'Paralelo actualizado correctamente.',
            'data'    => $paralelo->load(['aula', 'horario', 'nivel.programa.idioma']),
        ]);
    }

    public function bajaLogica($id)
    {
        $paralelo = Paralelo::withTrashed()->findOrFail($id);
        if ($paralelo->trashed() || $paralelo->estado_paralelo === 'Inactivo' || $paralelo->estado_paralelo === 'Cancelado') {
            $paralelo->restore();
            $paralelo->update(['estado_paralelo' => 'Abierto']);
            $nuevo = 'Abierto';
        } else {
            $paralelo->update(['estado_paralelo' => 'Inactivo']);
            $paralelo->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'PARALELO_BAJA_LOGICA', [
            'id_paralelo' => $paralelo->id_paralelo,
            'codigo' => $paralelo->codigo_paralelo,
            'nuevo_estado' => $nuevo,
        ], null, 'paralelo', $paralelo->id_paralelo);

        return response()->json([
            'message' => "Paralelo marcado como {$nuevo}.",
            'estado'  => $nuevo,
            'data'    => $paralelo,
        ]);
    }

    public function destroy($id)
    {
        $paralelo = Paralelo::withTrashed()->findOrFail($id);

        if ($paralelo->estado_paralelo !== 'Inactivo' && $paralelo->estado_paralelo !== 'Cancelado' && !$paralelo->trashed()) {
            return response()->json([
                'error' => 'No se puede ejecutar una baja física sin antes dar de baja lógica al paralelo.'
            ], 422);
        }

        if ($paralelo->inscritos_count > 0) {
            return response()->json([
                'error' => 'No se puede eliminar físicamente un paralelo que cuenta con estudiantes matriculados.'
            ], 422);
        }

        $codigo = $paralelo->codigo_paralelo;

        DB::transaction(function () use ($paralelo) {
            $paralelo->asignacionesDocente()->delete();
            $paralelo->forceDelete();
        });

        AuditLogger::academico(AuditLogger::LEVEL_CRITICAL, 'PARALELO_ELIMINADO_DEFINITIVO', [
            'codigo_paralelo' => $codigo,
        ], null, 'paralelo');

        return response()->json([
            'message' => "Baja física definitiva ejecutada para el paralelo {$codigo}."
        ]);
    }
}
