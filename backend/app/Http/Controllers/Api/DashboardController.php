<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RoleMiddleware;
use App\Models\AlmacenLibro;
use App\Models\AsignacionDocenteParalelo;
use App\Models\Asistencia;
use App\Models\Caja;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\FichaAtencion;
use App\Models\Gestion;
use App\Models\Idioma;
use App\Models\Inscripcion;
use App\Models\Libro;
use App\Models\LogAuditoria;
use App\Models\MovimientoAlmacen;
use App\Models\Pago;
use App\Models\Paralelo;
use App\Models\PedidoReposicion;
use App\Models\Programa;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    private function resolveRol(Request $request): string
    {
        $authUser = $request->user();
        $rolRaw = $authUser?->rol_usuario ?? $authUser?->rol ?? 'ESTUDIANTE';
        return RoleMiddleware::normalizarRol($rolRaw);
    }

    public function index(Request $request)
    {
        $rol = $this->resolveRol($request);
        $gestionActiva = Gestion::select(['id_gestion', 'anio_gestion', 'estado_gestion'])
            ->where('estado_gestion', 'Activa')
            ->orderByDesc('anio_gestion')
            ->first();
        $hoy = Carbon::today();
        $authUser = $request->user();

        if ($rol === 'ESTUDIANTE') {
            return $this->dashboardEstudiante($request, $authUser, $gestionActiva);
        }

        if ($rol === 'DOCENTE') {
            return $this->dashboardDocente($request, $authUser, $gestionActiva);
        }

        if ($rol === 'CAJERO') {
            return $this->dashboardCajero($gestionActiva, $hoy);
        }

        if ($rol === 'ALMACENERO') {
            return $this->dashboardAlmacenero($gestionActiva);
        }

        return $this->dashboardEjecutivo($request, $rol, $gestionActiva, $hoy);
    }

    private function dashboardEstudiante(Request $request, $authUser, ?Gestion $gestionActiva)
    {
        $estId = $authUser?->id_estudiante ?? ($request->filled('id_estudiante') ? (int) $request->id_estudiante : null);
        $est = null;

        $estSelect = ['id_estudiante', 'codigo_eie', 'nombre_estudiante', 'apellido_estudiante', 'tipo_estudiante', 'email_estudiante'];
        if ($estId) {
            $est = Estudiante::select($estSelect)->find($estId);
        }
        if (!$est && $request->filled('email')) {
            $est = Estudiante::select($estSelect)->whereRaw('LOWER(email_estudiante) = ?', [strtolower(trim($request->email))])->first();
        }
        if (!$est && $request->filled('ci')) {
            $ciRaw = explode(' ', trim($request->ci))[0];
            $est = Estudiante::select($estSelect)->where('ci_estudiante', 'like', $ciRaw . '%')->first();
        }

        if (!$est) {
            return response()->json([
                'rol' => 'ESTUDIANTE',
                'gestion_activa' => $gestionActiva?->anio_gestion,
                'estudiante_personal' => [
                    'id_estudiante' => null,
                    'codigo_eie' => null,
                    'nombre_completo' => $request->email ?? 'Estudiante',
                    'ci' => $request->ci ?? '',
                    'mis_cursos_count' => 0,
                    'promedio_general' => null,
                    'asistencia_porcentaje' => null,
                    'es_mejor_promedio' => false,
                    'mejor_promedio_badges' => [],
                    'cursos' => [],
                    'pagos_resumen' => ['total_pagos' => 0, 'total_abonado_bs' => 0, 'ultimo_pago' => null],
                ],
                'docente_personal' => null,
                'cuadro_honor' => [],
                'metricas_idiomas' => [],
                'kpis' => null,
            ]);
        }

        $misInscripciones = Inscripcion::where('id_estudiante', $est->id_estudiante)
            ->whereIn('estado_inscripcion', ['Activa', 'En curso'])
            ->with([
                'paralelo.nivel.programa.idioma',
                'paralelo.aula',
                'paralelo.horario',
                'paralelo.asignacionActiva.docente',
                'librosAvance.libro',
                'librosAvance.evaluacion',
            ])
            ->get();

        $asistenciasEst = Asistencia::whereIn('id_inscripcion', $misInscripciones->pluck('id_inscripcion'))
            ->get()
            ->groupBy('id_inscripcion');

        $todasNotas = collect();
        $totalSesiones = 0;
        $totalPresentes = 0;

        $cursosDetalle = $misInscripciones->map(function ($ins) use ($asistenciasEst, &$todasNotas, &$totalSesiones, &$totalPresentes) {
            $p = $ins->paralelo;
            $doc = $p?->asignacionActiva?->docente;

            $notasCurso = $ins->librosAvance
                ->map(fn($la) => $la->evaluacion?->nota_final_libro)
                ->filter(fn($n) => $n !== null);
            $todasNotas = $todasNotas->merge($notasCurso);

            $asistRows = $asistenciasEst->get($ins->id_inscripcion, collect());
            $sesCurso = $asistRows->count();
            $presCurso = $asistRows->whereIn('estado_asistencia', ['Presente', 'Atraso'])->count();
            $totalSesiones += $sesCurso;
            $totalPresentes += $presCurso;

            return [
                'id_inscripcion'  => $ins->id_inscripcion,
                'codigo_paralelo' => $p?->codigo_paralelo ?? 'N/A',
                'idioma'          => $p?->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma',
                'programa'        => $p?->nivel?->programa?->nombre_programa ?? 'Plan Institucional',
                'nivel'           => $p?->nivel?->nombre_nivel ?? 'Nivel Regular',
                'aula'            => $p?->aula?->nombre_aula ?? 'Aula General',
                'horario'         => $p?->horario ? "{$p->horario->hora_inicio_horario} - {$p->horario->hora_fin_horario}" : 'Horario Regular',
                'docente'         => $doc ? "{$doc->nombre_docente} {$doc->apellido_docente}" : 'Docente Asignado',
                'estado'          => $ins->estado_inscripcion,
                'promedio_curso'  => $notasCurso->isNotEmpty() ? round($notasCurso->avg(), 1) : null,
                'asistencia_curso' => $sesCurso > 0 ? round(($presCurso / $sesCurso) * 100, 1) : 100.0,
                'libros'          => $ins->librosAvance->map(fn($la) => [
                    'libro'      => $la->libro?->nombre_libro ?? 'Libro',
                    'estado'     => $la->estado_libro,
                    'nota_final' => $la->evaluacion?->nota_final_libro,
                ])->values(),
            ];
        })->values();

        $pagosPropios = Pago::query()
            ->select(['id_pago', 'numero_recibo', 'id_estudiante', 'id_tipo_pago', 'monto_pago', 'metodo_pago', 'estado_pago', 'observacion_pago', 'fecha_pago'])
            ->where('id_estudiante', $est->id_estudiante)
            ->with('tipoPago:id_tipo_pago,nombre_tipo_pago')
            ->orderByDesc('fecha_pago')
            ->limit(20)
            ->get();

        $honoresData = CalificacionController::obtenerMejoresPorIdioma();
        $misHonores = $honoresData['por_estudiante'][(int) $est->id_estudiante] ?? [];

        return response()->json([
            'rol' => 'ESTUDIANTE',
            'gestion_activa' => $gestionActiva?->anio_gestion,
            'estudiante_personal' => [
                'id_estudiante'         => $est->id_estudiante,
                'codigo_eie'            => $est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $est->id_estudiante),
                'nombre_completo'       => "{$est->nombre_estudiante} {$est->apellido_estudiante}",
                'ci'                    => $est->ci_estudiante,
                'tipo_estudiante'       => $est->tipo_estudiante,
                'mis_cursos_count'      => $misInscripciones->count(),
                'promedio_general'      => $todasNotas->isNotEmpty() ? round($todasNotas->avg(), 1) : null,
                'asistencia_porcentaje' => $misInscripciones->isNotEmpty()
                    ? ($totalSesiones > 0 ? round(($totalPresentes / $totalSesiones) * 100, 1) : 100.0)
                    : null,
                'es_mejor_promedio'     => !empty($misHonores),
                'mejor_promedio_badges' => collect($misHonores)->pluck('badge')->values(),
                'cursos'                => $cursosDetalle,
                'pagos_resumen'         => [
                    'total_pagos'      => $pagosPropios->count(),
                    'total_abonado_bs' => round((float) $pagosPropios->sum('monto_pago'), 2),
                    'ultimo_pago'      => $pagosPropios->first() ? [
                        'concepto' => $pagosPropios->first()->tipoPago?->nombre_tipo_pago ?? 'Pago',
                        'monto'    => (float) $pagosPropios->first()->monto_pago,
                        'fecha'    => $pagosPropios->first()->fecha_pago,
                    ] : null,
                ],
            ],
            'docente_personal' => null,
            'cuadro_honor' => $misHonores,
            'metricas_idiomas' => [],
            'kpis' => null,
        ]);
    }

    private function dashboardDocente(Request $request, $authUser, ?Gestion $gestionActiva)
    {
        $idDoc = $authUser?->id_docente ?? ($request->filled('id_docente') ? (int) $request->id_docente : null);
        $docSelect = ['id_docente', 'nombre_docente', 'apellido_docente', 'estado_docente'];
        $docente = $idDoc ? Docente::select($docSelect)->with('idiomas:idioma.id_idioma,idioma.nombre_idioma')->find($idDoc) : null;
        if (!$docente && $request->filled('email')) {
            $docente = Docente::select($docSelect)->with('idiomas:idioma.id_idioma,idioma.nombre_idioma')->whereRaw('LOWER(email_docente) = ?', [strtolower(trim($request->email))])->first();
        }
        if (!$docente) {
            $docente = Docente::select($docSelect)->with('idiomas:idioma.id_idioma,idioma.nombre_idioma')->where('estado_docente', 'Activo')->orderBy('id_docente')->first();
        }

        if (!$docente) {
            return response()->json([
                'rol' => 'DOCENTE',
                'gestion_activa' => $gestionActiva?->anio_gestion,
                'docente_personal' => null,
                'estudiante_personal' => null,
                'cuadro_honor' => [],
                'metricas_idiomas' => [],
                'kpis' => null,
            ]);
        }

        $asignaciones = AsignacionDocenteParalelo::where('id_docente', $docente->id_docente)
            ->whereNull('fecha_fin_asignacion')
            ->with([
                'paralelo' => fn($q) => $q->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso']),
                'paralelo.nivel.programa.idioma',
                'paralelo.aula',
                'paralelo.horario',
                'paralelo.inscripciones' => fn($q) => $q->whereIn('estado_inscripcion', ['Activa', 'En curso']),
                'paralelo.inscripciones.librosAvance.evaluacion',
            ])
            ->get()
            ->filter(fn($a) => $a->paralelo !== null);

        $misParaleloIds = $asignaciones->pluck('paralelo.id_paralelo')->unique()->values()->toArray();
        $asistenciasPorPar = !empty($misParaleloIds)
            ? Asistencia::whereIn('id_paralelo', $misParaleloIds)->get()->groupBy('id_paralelo')
            : collect();

        $totalAlumnos = 0;
        $notasGlobales = collect();
        $pendientes = 0;
        $sesionesTotales = 0;
        $presentesTotales = 0;
        $maxDias = 0;

        $cursos = $asignaciones->map(function ($asig) use ($asistenciasPorPar, &$totalAlumnos, &$notasGlobales, &$pendientes, &$sesionesTotales, &$presentesTotales, &$maxDias) {
            $p = $asig->paralelo;
            $inscritos = $p->inscripciones->count();
            $totalAlumnos += $inscritos;
            $dias = $asig->dias_en_aula ?? 0;
            if ($dias > $maxDias) $maxDias = $dias;

            $notasCurso = collect();
            foreach ($p->inscripciones as $ins) {
                $cursoLibros = $ins->librosAvance;
                if ($cursoLibros->isEmpty()) {
                    $pendientes++;
                }
                foreach ($cursoLibros as $la) {
                    if ($la->evaluacion && $la->evaluacion->nota_final_libro !== null) {
                        $notasCurso->push((float) $la->evaluacion->nota_final_libro);
                        $notasGlobales->push((float) $la->evaluacion->nota_final_libro);
                    } else {
                        $pendientes++;
                    }
                }
            }

            $asistRows = $asistenciasPorPar->get($p->id_paralelo, collect());
            $ses = $asistRows->count();
            $pres = $asistRows->whereIn('estado_asistencia', ['Presente', 'Atraso'])->count();
            $sesionesTotales += $ses;
            $presentesTotales += $pres;

            return [
                'id_paralelo'     => $p->id_paralelo,
                'codigo_paralelo' => $p->codigo_paralelo,
                'idioma'          => $p->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma',
                'nivel'           => $p->nivel?->nombre_nivel ?? 'Nivel',
                'aula'            => $p->aula?->nombre_aula ?? 'Aula',
                'horario'         => $p->horario ? "{$p->horario->hora_inicio_horario} - {$p->horario->hora_fin_horario}" : 'Horario',
                'inscritos'       => $inscritos,
                'dias_en_aula'    => $dias,
                'promedio_curso'  => $notasCurso->isNotEmpty() ? round($notasCurso->avg(), 1) : null,
                'asistencia_curso' => $ses > 0 ? round(($pres / $ses) * 100, 1) : 100.0,
            ];
        })->values();

        $honoresCurso = CalificacionController::obtenerMejoresPorIdioma(null, $misParaleloIds);

        return response()->json([
            'rol' => 'DOCENTE',
            'gestion_activa' => $gestionActiva?->anio_gestion,
            'docente_personal' => [
                'id_docente'                => $docente->id_docente,
                'nombre_completo'           => "{$docente->nombre_docente} {$docente->apellido_docente}",
                'idiomas'                   => $docente->idiomas->pluck('nombre_idioma')->values(),
                'mis_paralelos_count'       => $cursos->count(),
                'estudiantes_en_aula'       => $totalAlumnos,
                'promedio_cursos'           => $notasGlobales->isNotEmpty() ? round($notasGlobales->avg(), 1) : null,
                'asistencia_promedio'       => $cursos->isNotEmpty()
                    ? ($sesionesTotales > 0 ? round(($presentesTotales / $sesionesTotales) * 100, 1) : 100.0)
                    : null,
                'calificaciones_pendientes' => $pendientes,
                'dias_max_en_aula'          => $maxDias,
                'rotacion_restante_dias'    => max(0, 15 - $maxDias),
                'cursos'                    => $cursos,
            ],
            'cuadro_honor' => $honoresCurso['cuadro_honor'],
            'estudiante_personal' => null,
            'metricas_idiomas' => [],
            'kpis' => null,
        ]);
    }

    private function dashboardCajero(?Gestion $gestionActiva, Carbon $hoy)
    {
        $fichasHoy = FichaAtencion::whereDate('hora_llegada_ficha', $hoy)->get();
        $enEspera = $fichasHoy->whereIn('estado_ficha', ['En espera', 'En atencion'])->count();
        $fichasAtendidasHoy = FichaAtencion::where('estado_ficha', 'Atendida')
            ->whereDate('hora_fin_atencion_ficha', $hoy)->get();
        $tiemposEspera = $fichasAtendidasHoy
            ->map(fn($f) => $f->tiempo_espera_minutos)
            ->filter(fn($t) => !is_null($t) && $t >= 0 && $t <= 180);

        $ingresosMes = $gestionActiva
            ? Pago::where('id_gestion', $gestionActiva->id_gestion)
                ->whereMonth('fecha_pago', Carbon::now()->month)
                ->sum('monto_pago')
            : 0;
        $ingresosHoy = Pago::whereDate('fecha_pago', $hoy)->sum('monto_pago');

        $cajasDetalle = Caja::orderBy('id_caja')->get()->map(fn($c) => [
            'id_caja' => $c->id_caja,
            'nombre_caja' => $c->nombre_caja,
            'ubicacion_caja' => $c->ubicacion_caja,
            'en_espera' => $fichasHoy->where('id_caja', $c->id_caja)->where('estado_ficha', 'En espera')->count(),
            'atendidas_hoy' => $fichasAtendidasHoy->where('id_caja', $c->id_caja)->count(),
        ])->values();

        return response()->json([
            'rol' => 'CAJERO',
            'gestion_activa' => $gestionActiva?->anio_gestion,
            'kpis' => [
                'cajas' => [
                    'en_espera'               => $enEspera,
                    'atendidas_hoy'           => $fichasAtendidasHoy->count(),
                    'promedio_espera_minutos' => $tiemposEspera->isNotEmpty() ? round($tiemposEspera->avg(), 1) : 0.0,
                    'ventanillas_activas'     => $cajasDetalle->count(),
                ],
                'financiero' => [
                    'ingresos_mes_bs' => round((float) $ingresosMes, 2),
                    'ingresos_hoy_bs' => round((float) $ingresosHoy, 2),
                ],
            ],
            'cajas_detalle' => $cajasDetalle,
            'estudiante_personal' => null,
            'docente_personal' => null,
            'cuadro_honor' => [],
            'metricas_idiomas' => [],
        ]);
    }

    private function dashboardAlmacenero(?Gestion $gestionActiva)
    {
        $baseQuery = AlmacenLibro::where('estado_almacen', '!=', 'Inactivo')->whereHas('libro');
        $totalUnidades = (clone $baseQuery)->sum('stock_actual_almacen');
        $titulosActivos = (clone $baseQuery)->count();
        $alertasRop = (clone $baseQuery)->bajoPuntoReorden()
            ->with('libro.nivel.programa.idioma')
            ->orderBy('stock_actual_almacen')
            ->get();

        $salidasMes = MovimientoAlmacen::where('tipo_movimiento', 'Salida')
            ->whereMonth('fecha_movimiento', Carbon::now()->month)
            ->sum('cantidad_movimiento');
        $pedidosPendientes = PedidoReposicion::where('estado_pedido', 'Pendiente')->count();

        return response()->json([
            'rol' => 'ALMACENERO',
            'gestion_activa' => $gestionActiva?->anio_gestion,
            'kpis' => [
                'almacen' => [
                    'total_unidades'     => (int) $totalUnidades,
                    'alertas_reorden'    => $alertasRop->count(),
                    'salidas_mes'        => (int) $salidasMes,
                    'titulos_activos'    => (int) $titulosActivos,
                    'pedidos_pendientes' => (int) $pedidosPendientes,
                ],
            ],
            'almacen_alertas' => $alertasRop->take(8)->map(fn($a) => [
                'id_almacen_libro' => $a->id_almacen_libro,
                'libro'            => $a->libro?->nombre_libro ?? 'Libro',
                'idioma'           => $a->libro?->nivel?->programa?->idioma?->nombre_idioma ?? 'General',
                'stock_actual'     => (int) $a->stock_actual_almacen,
                'punto_reorden'    => (int) $a->punto_reorden_almacen,
                'stock_minimo'     => (int) $a->stock_minimo_almacen,
            ])->values(),
            'estudiante_personal' => null,
            'docente_personal' => null,
            'cuadro_honor' => [],
            'metricas_idiomas' => [],
        ]);
    }

    private function dashboardEjecutivo(Request $request, string $rol, ?Gestion $gestionActiva, Carbon $hoy)
    {
        $idIdiomaFiltro = null;
        if ($request->filled('id_idioma') && is_numeric($request->id_idioma)) {
            $idIdiomaFiltro = (int) $request->id_idioma;
        } elseif ($request->filled('idioma')) {
            $idm = Idioma::where('nombre_idioma', 'ilike', trim($request->idioma))->first();
            $idIdiomaFiltro = $idm?->id_idioma;
        }

        $idiomasActivos = Idioma::where('estado_idioma', 'Activo')
            ->orderBy('nombre_idioma')
            ->get(['id_idioma', 'nombre_idioma', 'codigo_idioma']);

        $estudiantesPorIdiomaRaw = DB::table('inscripcion')
            ->join('estudiante', 'inscripcion.id_estudiante', '=', 'estudiante.id_estudiante')
            ->join('paralelo', 'inscripcion.id_paralelo', '=', 'paralelo.id_paralelo')
            ->join('nivel', 'paralelo.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->whereNull('estudiante.deleted_at')
            ->whereNull('paralelo.deleted_at')
            ->whereIn('paralelo.estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
            ->whereIn('inscripcion.estado_inscripcion', ['Activa', 'En curso'])
            ->groupBy('programa.id_idioma')
            ->selectRaw('programa.id_idioma, COUNT(DISTINCT inscripcion.id_estudiante) as total_estudiantes')
            ->pluck('total_estudiantes', 'id_idioma');

        $docentesHabilitadosPorIdiomaRaw = DB::table('docente_idioma')
            ->join('docente', 'docente_idioma.id_docente', '=', 'docente.id_docente')
            ->whereNull('docente.deleted_at')
            ->where('docente.estado_docente', 'Activo')
            ->groupBy('docente_idioma.id_idioma')
            ->selectRaw('docente_idioma.id_idioma, COUNT(DISTINCT docente.id_docente) as total_docentes')
            ->pluck('total_docentes', 'id_idioma');

        $docentesAsignadosPorIdiomaRaw = DB::table('asignacion_docente_paralelo')
            ->join('docente', 'asignacion_docente_paralelo.id_docente', '=', 'docente.id_docente')
            ->join('paralelo', 'asignacion_docente_paralelo.id_paralelo', '=', 'paralelo.id_paralelo')
            ->join('nivel', 'paralelo.id_nivel', '=', 'nivel.id_nivel')
            ->join('programa', 'nivel.id_programa', '=', 'programa.id_programa')
            ->whereNull('asignacion_docente_paralelo.fecha_fin_asignacion')
            ->whereNull('docente.deleted_at')
            ->whereNull('paralelo.deleted_at')
            ->where('docente.estado_docente', 'Activo')
            ->whereIn('paralelo.estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
            ->groupBy('programa.id_idioma')
            ->selectRaw('programa.id_idioma, COUNT(DISTINCT docente.id_docente) as total_asignados')
            ->pluck('total_asignados', 'id_idioma');

        $totalEstudiantesIdiomas = max(1, (int) $estudiantesPorIdiomaRaw->sum());

        $metricasIdiomas = $idiomasActivos->map(function ($idm) use (
            $estudiantesPorIdiomaRaw,
            $docentesHabilitadosPorIdiomaRaw,
            $docentesAsignadosPorIdiomaRaw,
            $totalEstudiantesIdiomas
        ) {
            $estCount = (int) ($estudiantesPorIdiomaRaw[$idm->id_idioma] ?? 0);
            $docHab = (int) ($docentesHabilitadosPorIdiomaRaw[$idm->id_idioma] ?? 0);
            $docAsig = (int) ($docentesAsignadosPorIdiomaRaw[$idm->id_idioma] ?? 0);
            $porcentajeEst = round(($estCount / $totalEstudiantesIdiomas) * 100, 1);

            return [
                'id_idioma'           => $idm->id_idioma,
                'nombre_idioma'       => $idm->nombre_idioma,
                'codigo_idioma'       => $idm->codigo_idioma ?: strtoupper(substr($idm->nombre_idioma, 0, 3)),
                'estudiantes'         => $estCount,
                'porcentaje_est'      => $porcentajeEst,
                'docentes'            => $docHab,
                'docentes_asignados'  => $docAsig,
            ];
        })->values();

        if ($idIdiomaFiltro) {
            $estudiantesQuery = Estudiante::whereHas('inscripciones', function ($q) use ($idIdiomaFiltro) {
                $q->whereIn('estado_inscripcion', ['Activa', 'En curso'])
                  ->whereHas('paralelo.nivel.programa', fn($pq) => $pq->where('id_idioma', $idIdiomaFiltro));
            });
            $totalEstudiantes = (clone $estudiantesQuery)->count();
            $militares = (clone $estudiantesQuery)->where('tipo_estudiante', 'Militar')->count();
            $civiles = (clone $estudiantesQuery)->where('tipo_estudiante', 'Civil')->count();

            $totalDocentes = Docente::where('estado_docente', 'Activo')
                ->whereHas('idiomas', fn($q) => $q->where('idioma.id_idioma', $idIdiomaFiltro))
                ->count();

            $paralelosActivos = Paralelo::when($gestionActiva, fn($q) => $q->where('id_gestion', $gestionActiva->id_gestion))
                ->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
                ->whereHas('nivel.programa', fn($q) => $q->where('id_idioma', $idIdiomaFiltro))
                ->count();

            $inscripcionesActivas = Inscripcion::where('estado_inscripcion', 'Activa')
                ->whereHas('estudiante')
                ->whereHas('paralelo.nivel.programa', fn($q) => $q->where('id_idioma', $idIdiomaFiltro))
                ->count();
        } else {
            $totalEstudiantes = Estudiante::count();
            $militares = Estudiante::where('tipo_estudiante', 'Militar')->count();
            $civiles = Estudiante::where('tipo_estudiante', 'Civil')->count();
            $totalDocentes = Docente::where('estado_docente', 'Activo')->count();
            $paralelosActivos = $gestionActiva
                ? Paralelo::where('id_gestion', $gestionActiva->id_gestion)
                    ->whereIn('estado_paralelo', ['Planificado', 'Abierto', 'En curso'])
                    ->count()
                : 0;
            $inscripcionesActivas = Inscripcion::where('estado_inscripcion', 'Activa')
                ->whereHas('estudiante')
                ->whereHas('paralelo')
                ->count();
        }

        $docentesConAlerta = AsignacionDocenteParalelo::whereNull('fecha_fin_asignacion')
            ->where('fecha_inicio_asignacion', '<=', Carbon::now()->subDays(14)->toDateString())
            ->whereHas('docente', fn($q) => $q->where('estado_docente', 'Activo'))
            ->whereHas('paralelo')
            ->count();

        $fichasEnEsperaHoy = FichaAtencion::whereDate('hora_llegada_ficha', $hoy)->get();
        $enEspera = $fichasEnEsperaHoy->whereIn('estado_ficha', ['En espera', 'En atencion'])->count();
        $fichasAtendidasHoy = FichaAtencion::where('estado_ficha', 'Atendida')
            ->whereDate('hora_fin_atencion_ficha', $hoy)->get();
        $tiemposEspera = $fichasAtendidasHoy
            ->map(fn($f) => $f->tiempo_espera_minutos)
            ->filter(fn($t) => !is_null($t) && $t >= 0 && $t <= 180);

        $librosEnAlertaRop = AlmacenLibro::where('estado_almacen', '!=', 'Inactivo')
            ->whereHas('libro')
            ->bajoPuntoReorden()
            ->count();
        $totalUnidadesStock = AlmacenLibro::where('estado_almacen', '!=', 'Inactivo')
            ->whereHas('libro')
            ->sum('stock_actual_almacen');

        $ingresosMes = $gestionActiva
            ? Pago::where('id_gestion', $gestionActiva->id_gestion)
                ->whereMonth('fecha_pago', Carbon::now()->month)
                ->sum('monto_pago')
            : 0;

        $honores = CalificacionController::obtenerMejoresPorIdioma($idIdiomaFiltro);

        $actividadReciente = LogAuditoria::query()
            ->select(['id_log', 'id_usuario', 'modulo_log', 'nivel_log', 'accion_log', 'created_at'])
            ->with('usuario:id_usuario,nombre_usuario')
            ->orderByDesc('created_at')
            ->limit(6)
            ->get()
            ->map(fn($log) => [
                'id'      => $log->id_log,
                'hora'    => $log->created_at ? Carbon::parse($log->created_at)->format('H:i') : '--:--',
                'usuario' => $log->usuario?->nombre_usuario ?? strtoupper($log->modulo_log ?? 'SACA'),
                'accion'  => str_replace('_', ' ', $log->accion_log),
                'nivel'   => $log->nivel_log,
            ])
            ->values();

        $planesOficiales = Programa::where('estado_programa', 'Activo')
            ->whereHas('idioma', fn($q) => $q->where('estado_idioma', 'Activo'))
            ->with(['idioma:id_idioma,nombre_idioma,codigo_idioma'])
            ->withCount('niveles')
            ->when($idIdiomaFiltro, fn($q) => $q->where('id_idioma', $idIdiomaFiltro))
            ->orderBy('id_programa')
            ->get()
            ->map(fn($p) => [
                'id_programa' => $p->id_programa,
                'codigo'      => $p->idioma?->codigo_idioma ?: strtoupper(substr($p->idioma?->nombre_idioma ?? 'EIE', 0, 3)),
                'nombre'      => $p->nombre_programa,
                'idioma'      => $p->idioma?->nombre_idioma ?? 'Idioma',
                'niveles'     => "{$p->niveles_count} Niveles",
                'estado'      => 'Vigente',
            ])
            ->values();

        return response()->json([
            'rol' => $rol,
            'gestion_activa' => $gestionActiva ? $gestionActiva->anio_gestion : null,
            'filtro_id_idioma' => $idIdiomaFiltro,
            'idiomas_catalogo' => $idiomasActivos,
            'metricas_idiomas' => $metricasIdiomas,
            'cuadro_honor' => $honores['cuadro_honor'],
            'planes_oficiales' => $planesOficiales,
            'actividad_reciente' => $actividadReciente,
            'estudiante_personal' => null,
            'docente_personal' => null,
            'kpis' => [
                'estudiantes' => [
                    'total'     => $totalEstudiantes,
                    'militares' => $militares,
                    'civiles'   => $civiles,
                ],
                'docentes' => [
                    'activos'              => $totalDocentes,
                    'alertas_rotacion_15d' => $docentesConAlerta,
                ],
                'paralelos' => [
                    'activos' => $paralelosActivos,
                ],
                'inscripciones' => [
                    'activas' => $inscripcionesActivas,
                ],
                'cajas' => [
                    'en_espera'               => $enEspera,
                    'atendidas_hoy'           => $fichasAtendidasHoy->count(),
                    'promedio_espera_minutos' => $tiemposEspera->isNotEmpty() ? round($tiemposEspera->avg(), 1) : 0.0,
                ],
                'almacen' => [
                    'alertas_reorden' => $librosEnAlertaRop,
                    'total_unidades'  => (int) $totalUnidadesStock,
                ],
                'financiero' => [
                    'ingresos_mes_bs' => round((float) $ingresosMes, 2),
                ],
            ],
        ]);
    }
}
