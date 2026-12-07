<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Inscripcion;
use App\Models\InscripcionLibro;
use App\Models\Paralelo;
use App\Models\Libro;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class InscripcionController extends Controller
{
    public function index(Request $request)
    {
        $query = Inscripcion::query()
            ->whereHas('estudiante')
            ->whereHas('paralelo')
            ->select([
                'id_inscripcion',
                'id_estudiante',
                'id_paralelo',
                'fecha_inscripcion',
                'estado_inscripcion',
            ])
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'estudiante.militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
                'paralelo:id_paralelo,id_nivel,id_aula,codigo_paralelo',
                'paralelo.nivel:id_nivel,id_programa,nombre_nivel',
                'paralelo.nivel.programa:id_programa,id_idioma,nombre_programa',
                'paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                'paralelo.aula:id_aula,nombre_aula',
                'librosAvance:id_inscripcion_libro,id_inscripcion,id_libro,estado_libro',
                'librosAvance.libro:id_libro,numero_libro,nombre_libro',
            ]);

        if ($request->filled('id_estudiante')) {
            $query->where('id_estudiante', (int) $request->id_estudiante);
        }

        if ($request->filled('email')) {
            $email = trim($request->email);
            $query->whereHas('estudiante', function ($q) use ($email) {
                $q->where('email_estudiante', 'ilike', "%{$email}%");
            });
        }

        if ($request->filled('ci')) {
            $ci = trim($request->ci);
            $query->whereHas('estudiante', function ($q) use ($ci) {
                $q->where('ci_estudiante', 'ilike', "%{$ci}%");
            });
        }

        if ($request->filled('id_paralelo')) {
            $query->where('id_paralelo', (int) $request->id_paralelo);
        }

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->whereHas('estudiante', function ($e) use ($search) {
                    $e->where('nombre_estudiante', 'ilike', "%{$search}%")
                      ->orWhere('apellido_estudiante', 'ilike', "%{$search}%")
                      ->orWhere('codigo_eie', 'ilike', "%{$search}%");
                })
                ->orWhereHas('paralelo', function ($p) use ($search) {
                    $p->where('codigo_paralelo', 'ilike', "%{$search}%")
                      ->orWhereHas('nivel.programa.idioma', function ($i) use ($search) {
                          $i->where('nombre_idioma', 'ilike', "%{$search}%");
                      });
                });
            });
        }

        $query->orderByDesc('fecha_inscripcion')
            ->orderByDesc('id_inscripcion');

        return response()->json(BatchPaginator::paginate($query, $request));
    }

    public function inscribir(Request $request)
    {
        $validated = $request->validate([
            'id_estudiante' => 'required|exists:estudiante,id_estudiante',
            'id_paralelo'   => 'required|exists:paralelo,id_paralelo',
            'observaciones' => 'nullable|string|min:3|max:250',
        ], [
            'id_estudiante.required' => 'Debe seleccionar un estudiante activo.',
            'id_paralelo.required'   => 'Debe seleccionar un paralelo disponible.',
            'observaciones.max'      => 'Las observaciones no deben exceder 250 caracteres.',
        ]);

        return DB::transaction(function () use ($validated) {
            $paralelo = Paralelo::with(['nivel.programa', 'nivel.libros'])->findOrFail($validated['id_paralelo']);

            if (!$paralelo->tiene_cupo_disponible) {
                AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'INSCRIPCION_RECHAZADA_AFORO_COMPLETO', [
                    'id_estudiante' => $validated['id_estudiante'],
                    'id_paralelo' => $validated['id_paralelo'],
                ]);

                return response()->json([
                    'error' => 'Aforo completo: No existen cupos disponibles en el paralelo seleccionado.'
                ], 422);
            }

            $yaInscrito = Inscripcion::where('id_estudiante', $validated['id_estudiante'])
                ->where('id_paralelo', $validated['id_paralelo'])
                ->where('estado_inscripcion', 'Activa')
                ->exists();

            if ($yaInscrito) {
                return response()->json([
                    'error' => 'El estudiante ya se encuentra formalmente matriculado en este paralelo.'
                ], 422);
            }

            $idIdioma = $paralelo->nivel?->programa?->id_idioma;
            if ($idIdioma) {
                $yaEnIdioma = Inscripcion::where('id_estudiante', $validated['id_estudiante'])
                    ->where('estado_inscripcion', 'Activa')
                    ->whereHas('paralelo.nivel.programa', function ($q) use ($idIdioma) {
                        $q->where('id_idioma', $idIdioma);
                    })
                    ->exists();

                if ($yaEnIdioma) {
                    return response()->json([
                        'error' => 'El estudiante ya cuenta con una matrícula activa en un paralelo de este idioma.'
                    ], 422);
                }
            }

            $inscripcion = Inscripcion::create([
                'id_estudiante' => $validated['id_estudiante'],
                'id_paralelo' => $validated['id_paralelo'],
                'fecha_inscripcion' => Carbon::now()->toDateString(),
                'estado_inscripcion' => 'Activa',
            ]);

            $librosNivel = $paralelo->nivel->libros()->orderBy('numero_libro')->get();
            $esPrimero = true;
            foreach ($librosNivel as $lib) {
                InscripcionLibro::create([
                    'id_inscripcion'     => $inscripcion->id_inscripcion,
                    'id_libro'           => $lib->id_libro,
                    'fecha_inicio_libro' => $esPrimero ? Carbon::now()->toDateString() : null,
                    'fecha_fin_libro'    => null,
                    'estado_libro'       => $esPrimero ? 'En curso' : 'Pendiente',
                ]);
                $esPrimero = false;
            }

            AuditLogger::academico(AuditLogger::LEVEL_INFO, 'INSCRIPCION_FORMALIZADA', [
                'id_inscripcion' => $inscripcion->id_inscripcion,
                'id_estudiante' => $validated['id_estudiante'],
                'id_paralelo' => $validated['id_paralelo'],
            ], null, 'inscripcion', $inscripcion->id_inscripcion);

            return response()->json([
                'message' => 'Estudiante matriculado exitosamente con avance curricular inicializado.',
                'data' => $inscripcion->load(['estudiante.militar', 'paralelo.nivel.programa.idioma', 'librosAvance.libro']),
            ], 201);
        });
    }

    public function show($id)
    {
        $inscripcion = Inscripcion::query()
            ->select(['id_inscripcion', 'id_estudiante', 'id_paralelo', 'fecha_inscripcion', 'estado_inscripcion'])
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'estudiante.militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
                'paralelo:id_paralelo,id_nivel,codigo_paralelo',
                'paralelo.nivel:id_nivel,id_programa,nombre_nivel',
                'paralelo.nivel.programa:id_programa,id_idioma,nombre_programa',
                'paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                'paralelo.docenteActual:id_asignacion,id_paralelo,id_docente',
                'paralelo.docenteActual.docente:id_docente,nombre_docente,apellido_docente',
                'librosAvance:id_inscripcion_libro,id_inscripcion,id_libro,estado_libro',
                'librosAvance.libro:id_libro,numero_libro,nombre_libro',
                'librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_final_libro,id_docente_calificador',
                'librosAvance.evaluacion.docenteCalificador:id_docente,nombre_docente,apellido_docente',
                'examenNivel:id_examen_nivel,id_inscripcion,nota_examen_nivel,estado_aprobacion',
            ])
            ->findOrFail($id);

        return response()->json($inscripcion);
    }

    public function bajaLogica($id)
    {
        $inscripcion = Inscripcion::findOrFail($id);
        $nuevo = $inscripcion->estado_inscripcion === 'Activa' ? 'Inactiva' : 'Activa';
        $inscripcion->update(['estado_inscripcion' => $nuevo]);

        AuditLogger::academico(AuditLogger::LEVEL_WARNING, 'INSCRIPCION_BAJA_LOGICA', [
            'id_inscripcion' => $id,
            'nuevo_estado'  => $nuevo,
        ], null, 'inscripcion', $id);

        return response()->json([
            'message' => "Inscripción marcada como {$nuevo}.",
            'estado'  => $nuevo,
            'data'    => $inscripcion,
        ]);
    }

    public function destroy($id)
    {
        $inscripcion = Inscripcion::findOrFail($id);

        if ($inscripcion->estado_inscripcion === 'Activa') {
            return response()->json([
                'error' => 'No se puede ejecutar una baja física sin antes dar de baja lógica la inscripción.'
            ], 422);
        }

        DB::transaction(function () use ($inscripcion) {
            $inscripcion->librosAvance()->delete();
            $inscripcion->delete();
        });

        AuditLogger::academico(AuditLogger::LEVEL_CRITICAL, 'INSCRIPCION_ELIMINADA_DEFINITIVO', [
            'id_inscripcion' => $id,
        ], null, 'inscripcion');

        return response()->json([
            'message' => 'Inscripción eliminada definitivamente.'
        ]);
    }
}
