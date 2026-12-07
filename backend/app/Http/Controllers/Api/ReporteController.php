<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlmacenLibro;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Inscripcion;
use App\Models\LogAuditoria;
use App\Models\Pago;
use App\Models\Paralelo;
use App\Models\PedidoReposicion;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    private function metaInstitucional(string $titulo, string $subtitulo, string $codigoDoc): array
    {
        $ahora = Carbon::now(config('app.timezone', 'America/La_Paz'));

        return [
            'institucion'    => 'ESCUELA DE IDIOMAS DEL EJÉRCITO DE BOLIVIA',
            'comando'        => 'COMANDO DE INSTITUTOS MILITARES · CEDMIL · SACA',
            'titulo'         => $titulo,
            'subtitulo'      => $subtitulo,
            'codigo_doc'     => $codigoDoc,
            'fecha_emision'  => $ahora->format('d/m/Y H:i:s'),
            'fecha_iso'      => $ahora->toIso8601String(),
        ];
    }

    public function calificaciones(Request $request): JsonResponse
    {
        $mejores = CalificacionController::obtenerMejoresPorIdioma();
        $mejoresPorEstudiante = $mejores['por_estudiante'];

        if ($request->filled('id_estudiante')) {
            $est = Estudiante::query()
                ->select(['id_estudiante', 'codigo_eie', 'nombre_estudiante', 'apellido_estudiante', 'tipo_estudiante'])
                ->with([
                    'militar:id_estudiante,grado_militar,unidad_militar',
                    'inscripciones:id_inscripcion,id_estudiante,id_paralelo',
                    'inscripciones.paralelo:id_paralelo,id_nivel,codigo_paralelo',
                    'inscripciones.paralelo.nivel:id_nivel,id_programa,nombre_nivel',
                    'inscripciones.paralelo.nivel.programa:id_programa,id_idioma',
                    'inscripciones.paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                    'inscripciones.librosAvance:id_inscripcion_libro,id_inscripcion,id_libro',
                    'inscripciones.librosAvance.libro:id_libro,nombre_libro,numero_libro',
                    'inscripciones.librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_examen_libro,nota_defensa_oral,nota_participacion_libro,nota_final_libro,id_docente_calificador',
                    'inscripciones.librosAvance.evaluacion.docenteCalificador:id_docente,nombre_docente,apellido_docente',
                ])
                ->findOrFail((int) $request->id_estudiante);

            $estId = (int) $est->id_estudiante;
            $honores = $mejoresPorEstudiante[$estId] ?? [];
            $filas = [];
            $notasSum = 0.0;
            $notasCount = 0;

            foreach ($est->inscripciones as $ins) {
                $par = $ins->paralelo;
                $idioma = $par?->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma';
                $nivel = $par?->nivel?->nombre_nivel ?? 'Nivel';
                foreach ($ins->librosAvance as $libAv) {
                    $ev = $libAv->evaluacion;
                    $final = $ev?->nota_final_libro !== null ? (float) $ev->nota_final_libro : null;
                    if ($final !== null) {
                        $notasSum += $final;
                        $notasCount++;
                    }
                    $filas[] = [
                        'paralelo'       => $par?->codigo_paralelo ?? '-',
                        'idioma'         => $idioma,
                        'nivel'          => $nivel,
                        'libro'          => $libAv->libro?->nombre_libro ?? 'Libro',
                        'nota_examen'    => $ev?->nota_examen_libro,
                        'nota_oral'      => $ev?->nota_defensa_oral,
                        'nota_part'      => $ev?->nota_participacion_libro,
                        'nota_final'     => $final,
                        'estado'         => $final === null ? 'Sin nota' : ($final >= 71 ? 'APROBADO' : 'REPROBADO'),
                        'docente'        => $ev?->docenteCalificador ? "{$ev->docenteCalificador->nombre_docente} {$ev->docenteCalificador->apellido_docente}" : '—',
                    ];
                }
            }

            return response()->json([
                'meta' => $this->metaInstitucional(
                    'BOLETÍN INDIVIDUAL DE CALIFICACIONES',
                    trim(($est->militar?->grado_militar ? $est->militar->grado_militar . ' ' : '') . "{$est->nombre_estudiante} {$est->apellido_estudiante}") . ' · ' . ($est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId)),
                    'BOL-CAL-' . str_pad((string) $estId, 5, '0', STR_PAD_LEFT)
                ),
                'estudiante' => [
                    'id_estudiante'    => $estId,
                    'codigo_eie'       => $est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId),
                    'nombre_completo'  => "{$est->nombre_estudiante} {$est->apellido_estudiante}",
                    'tipo'             => $est->tipo_estudiante,
                    'grado_militar'    => $est->militar?->grado_militar ?? 'N/A',
                    'es_mejor_promedio'=> !empty($honores),
                    'honores'          => $honores,
                ],
                'resumen' => [
                    ['label' => 'Evaluaciones', 'valor' => count($filas)],
                    ['label' => 'Con Nota Final', 'valor' => $notasCount],
                    ['label' => 'Promedio General', 'valor' => $notasCount > 0 ? round($notasSum / $notasCount, 2) : 0],
                    ['label' => 'Distinción', 'valor' => !empty($honores) ? '★ MEJOR PROMEDIO' : 'Regular'],
                ],
                'filas' => $filas,
            ]);
        }

        $idParalelo = (int) $request->get('id_paralelo', 0);
        if ($idParalelo <= 0) {
            return response()->json(['message' => 'Debe especificar id_paralelo o id_estudiante para emitir el acta.'], 422);
        }

        $paralelo = Paralelo::with(['nivel.programa.idioma', 'docenteActual.docente', 'aula', 'horario'])
            ->findOrFail($idParalelo);

        $inscripciones = Inscripcion::query()
            ->select(['id_inscripcion', 'id_estudiante', 'id_paralelo'])
            ->where('id_paralelo', $idParalelo)
            ->whereHas('estudiante')
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'estudiante.militar:id_estudiante,grado_militar',
                'librosAvance:id_inscripcion_libro,id_inscripcion,id_libro',
                'librosAvance.libro:id_libro,nombre_libro,numero_libro',
                'librosAvance.evaluacion:id_evaluacion_libro,id_inscripcion_libro,nota_examen_libro,nota_defensa_oral,nota_participacion_libro,nota_final_libro',
            ])
            ->orderBy('id_inscripcion')
            ->get();

        $filas = [];
        $aprobados = 0;
        $reprobados = 0;
        $sumProm = 0.0;
        $conNota = 0;

        foreach ($inscripciones as $idx => $ins) {
            $est = $ins->estudiante;
            if (!$est) {
                continue;
            }
            $estId = (int) $est->id_estudiante;
            $honores = $mejoresPorEstudiante[$estId] ?? [];
            $lib = $ins->librosAvance->sortByDesc('id_inscripcion_libro')->first();
            $ev = $lib?->evaluacion;
            $final = $ev?->nota_final_libro !== null ? (float) $ev->nota_final_libro : null;
            if ($final !== null) {
                $sumProm += $final;
                $conNota++;
                if ($final >= 71) {
                    $aprobados++;
                } else {
                    $reprobados++;
                }
            }

            $filas[] = [
                'nro'              => $idx + 1,
                'codigo_eie'       => $est->codigo_eie ?: sprintf('EIE-%s-%05d', date('Y'), $estId),
                'estudiante'       => trim(($est->militar?->grado_militar ? $est->militar->grado_militar . ' ' : '') . "{$est->nombre_estudiante} {$est->apellido_estudiante}"),
                'tipo'             => $est->tipo_estudiante,
                'libro'            => $lib?->libro?->nombre_libro ?? 'Sin libro',
                'nota_examen'      => $ev?->nota_examen_libro,
                'nota_oral'        => $ev?->nota_defensa_oral,
                'nota_part'        => $ev?->nota_participacion_libro,
                'nota_final'       => $final,
                'estado'           => $final === null ? 'Pendiente' : ($final >= 71 ? 'APROBADO' : 'REPROBADO'),
                'es_mejor_promedio'=> !empty($honores),
            ];
        }

        $docente = $paralelo->docenteActual?->docente;
        return response()->json([
            'meta' => $this->metaInstitucional(
                'ACTA OFICIAL DE CALIFICACIONES POR PARALELO',
                "{$paralelo->codigo_paralelo} · " . ($paralelo->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma') . ' · ' . ($paralelo->nivel?->nombre_nivel ?? 'Nivel'),
                'ACTA-CAL-' . strtoupper($paralelo->codigo_paralelo)
            ),
            'paralelo' => [
                'codigo'  => $paralelo->codigo_paralelo,
                'idioma'  => $paralelo->nivel?->programa?->idioma?->nombre_idioma ?? '-',
                'nivel'   => $paralelo->nivel?->nombre_nivel ?? '-',
                'docente' => $docente ? "{$docente->nombre_docente} {$docente->apellido_docente}" : 'Sin asignar',
                'aula'    => $paralelo->aula?->nombre_aula ?? 'Por asignar',
            ],
            'resumen' => [
                ['label' => 'Inscritos', 'valor' => count($filas)],
                ['label' => 'Aprobados (>=71)', 'valor' => $aprobados],
                ['label' => 'Reprobados', 'valor' => $reprobados],
                ['label' => 'Promedio Paralelo', 'valor' => $conNota > 0 ? round($sumProm / $conNota, 2) : 0],
            ],
            'filas' => $filas,
        ]);
    }

    public function estudiantes(Request $request): JsonResponse
    {
        if ($request->filled('id_estudiante')) {
            $est = Estudiante::with([
                'militar',
                'inscripciones.paralelo.nivel.programa.idioma',
                'inscripciones.paralelo.horario',
                'inscripciones.librosAvance.evaluacion',
            ])->findOrFail((int) $request->id_estudiante);

            return response()->json([
                'meta' => $this->metaInstitucional(
                    'FICHA ACADÉMICA INDIVIDUAL DE ESTUDIANTE',
                    "{$est->codigo_eie} · {$est->nombre_estudiante} {$est->apellido_estudiante}",
                    'FICHA-EST-' . $est->id_estudiante
                ),
                'estudiante' => $est,
            ]);
        }

        $query = Estudiante::query()
            ->select(['id_estudiante', 'codigo_eie', 'nombre_estudiante', 'apellido_estudiante', 'tipo_estudiante'])
            ->with([
                'militar:id_estudiante,grado_militar,unidad_militar',
                'inscripciones:id_inscripcion,id_estudiante,id_paralelo,estado_inscripcion',
                'inscripciones.paralelo:id_paralelo,id_nivel,codigo_paralelo',
                'inscripciones.paralelo.nivel:id_nivel,id_programa,nombre_nivel',
                'inscripciones.paralelo.nivel.programa:id_programa,id_idioma',
                'inscripciones.paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
            ]);

        if ($request->filled('tipo') && in_array(ucfirst(strtolower($request->tipo)), ['Militar', 'Civil'], true)) {
            $query->where('tipo_estudiante', ucfirst(strtolower($request->tipo)));
        }

        if ($request->filled('id_idioma')) {
            $idIdioma = (int) $request->id_idioma;
            $query->whereHas('inscripciones.paralelo.nivel.programa', fn ($q) => $q->where('id_idioma', $idIdioma));
        } elseif ($request->filled('idioma')) {
            $nomIdioma = trim($request->idioma);
            $query->whereHas('inscripciones.paralelo.nivel.programa.idioma', fn ($q) => $q->where('nombre_idioma', 'ilike', "%{$nomIdioma}%"));
        }

        if ($request->filled('id_paralelo')) {
            $idPar = (int) $request->id_paralelo;
            $query->whereHas('inscripciones', fn ($q) => $q->where('id_paralelo', $idPar));
        } elseif ($request->filled('paralelo')) {
            $codPar = trim($request->paralelo);
            $query->whereHas('inscripciones.paralelo', fn ($q) => $q->where('codigo_paralelo', 'ilike', "%{$codPar}%"));
        }

        if ($request->filled('search')) {
            $term = trim($request->search);
            $query->where(function ($q) use ($term) {
                $q->where('nombre_estudiante', 'ilike', "%{$term}%")
                  ->orWhere('apellido_estudiante', 'ilike', "%{$term}%")
                  ->orWhere('ci_estudiante', 'ilike', "%{$term}%")
                  ->orWhere('codigo_eie', 'ilike', "%{$term}%");
            });
        }

        $lista = $query->orderBy('apellido_estudiante')->orderBy('nombre_estudiante')->limit(500)->get();

        $filas = $lista->map(function ($e, $idx) {
            $ins = $e->inscripciones->first();
            return [
                'nro'         => $idx + 1,
                'codigo_eie'  => $e->codigo_eie ?? 'N/A',
                'nombre'      => "{$e->nombre_estudiante} {$e->apellido_estudiante}",
                'tipo'        => $e->tipo_estudiante,
                'grado'       => $e->militar?->grado_militar ?? 'N/A',
                'idioma'      => $ins?->paralelo?->nivel?->programa?->idioma?->nombre_idioma ?? 'Sin asignar',
                'paralelo'    => $ins?->paralelo?->codigo_paralelo ?? 'Sin paralelo',
            ];
        })->values();

        return response()->json([
            'meta' => $this->metaInstitucional(
                'NÓMINA OFICIAL DE ESTUDIANTES',
                'Personal Militar y Civil Matriculado · Filtros aplicados',
                'NOM-EST-' . Carbon::now()->format('Ymd')
            ),
            'resumen' => [
                ['label' => 'Total Listado', 'valor' => $filas->count()],
                ['label' => 'Militares', 'valor' => $filas->where('tipo', 'Militar')->count()],
                ['label' => 'Civiles', 'valor' => $filas->where('tipo', 'Civil')->count()],
            ],
            'filas' => $filas,
        ]);
    }

    public function docentes(): JsonResponse
    {
        $docentes = Docente::query()
            ->select(['id_docente', 'nombre_docente', 'apellido_docente', 'estado_docente'])
            ->where('estado_docente', '!=', 'Inactivo')
            ->with([
                'idiomas:idioma.id_idioma,idioma.nombre_idioma',
                'asignacionActiva:id_asignacion,id_paralelo,id_docente,fecha_inicio_asignacion',
                'asignacionActiva.paralelo:id_paralelo,id_nivel,id_horario,id_aula,codigo_paralelo',
                'asignacionActiva.paralelo.nivel:id_nivel,id_programa',
                'asignacionActiva.paralelo.nivel.programa:id_programa,id_idioma',
                'asignacionActiva.paralelo.nivel.programa.idioma:id_idioma,nombre_idioma',
                'asignacionActiva.paralelo.horario:id_horario,hora_inicio_horario,hora_fin_horario',
                'asignacionActiva.paralelo.aula:id_aula,nombre_aula',
            ])
            ->orderBy('apellido_docente')
            ->get();

        $filas = $docentes->map(function ($d, $idx) {
            $asig = $d->asignacionActiva;
            $par = $asig?->paralelo;
            $hor = $par?->horario;
            return [
                'nro'           => $idx + 1,
                'id_docente'    => $d->id_docente,
                'docente'       => "{$d->nombre_docente} {$d->apellido_docente}",
                'idiomas'       => $d->idiomas->pluck('nombre_idioma')->implode(', ') ?: 'General',
                'paralelo'      => $par?->codigo_paralelo ?? 'Disponible',
                'horario'       => $hor ? "{$hor->hora_inicio_horario} - {$hor->hora_fin_horario}" : 'N/A',
                'aula'          => $par?->aula?->nombre_aula ?? 'N/A',
                'dias_en_aula'  => $asig ? $asig->dias_en_aula : 0,
                'estado'        => $d->estado_docente,
            ];
        })->values();

        return response()->json([
            'meta' => $this->metaInstitucional(
                'REPORTE DE PLANTA DOCENTE Y CARGA HORARIA',
                'Asignación Vigente por Paralelo y Control Quincenal',
                'REP-DOC-' . Carbon::now()->format('Ymd')
            ),
            'resumen' => [
                ['label' => 'Docentes Activos', 'valor' => $filas->count()],
                ['label' => 'Con Paralelo Asignado', 'valor' => $filas->where('paralelo', '!=', 'Disponible')->count()],
                ['label' => 'Alerta Relevo >=14d', 'valor' => $filas->where('dias_en_aula', '>=', 14)->count()],
            ],
            'filas' => $filas,
        ]);
    }

    public function cajas(Request $request)
    {
        if ($request->filled('id_pago')) {
            $row = \Illuminate\Support\Facades\DB::table('vw_pago_resumen')
                ->where('id_pago', (int) $request->id_pago)
                ->first();

            if (!$row) {
                abort(404, 'Comprobante de pago no encontrado.');
            }

            $monto = (float) ($row->monto_pago ?? 0);
            $esBeca = $monto <= 0.0 || strtoupper((string) ($row->estado_pago ?? '')) === 'EXENTO_BECA';
            $recibo = $row->numero_recibo ?: sprintf('REC-%s-%06d', date('Y'), (int) $row->id_pago);

            $pagoFormateado = [
                'id_pago'          => (int) $row->id_pago,
                'numero_recibo'    => $recibo,
                'codigo_eie'       => $row->codigo_eie ?? 'N/A',
                'estudiante'       => $row->nombre_completo ?? 'N/A',
                'tipo_estudiante'  => $row->tipo_estudiante ?? 'N/A',
                'concepto'         => $row->concepto_pago ?? 'N/A',
                'caja'             => $row->nombre_caja ?? 'N/A',
                'numero_ficha'     => $row->numero_ficha ?? 'N/A',
                'anio_gestion'     => $row->anio_gestion ?? date('Y'),
                'monto_pago'       => $monto,
                'monto_formateado' => $esBeca ? 'Bs. 0.00 (Beca 100% Exenta)' : 'Bs. ' . number_format($monto, 2, '.', ''),
                'es_beca_exenta'   => $esBeca,
                'metodo_pago'      => $row->metodo_pago ?: ($esBeca ? 'Beca Institucional' : 'Efectivo'),
                'estado_pago'      => $row->estado_pago ?: ($esBeca ? 'EXENTO_BECA' : 'PAGADO'),
                'observacion_pago' => trim((string) ($row->observacion_pago ?? '')) !== '' ? $row->observacion_pago : 'Sin observación',
                'fecha'            => $row->fecha_pago ? Carbon::parse($row->fecha_pago)->format('d/m/Y H:i') : 'N/A',
            ];

            $meta = $this->metaInstitucional(
                'COMPROBANTE OFICIAL DE PAGO',
                'Recibo de Caja N° ' . $recibo,
                $recibo
            );

            if ($request->query('format') === 'html') {
                return response()->view('reportes.recibo_pago', ['meta' => $meta, 'pago' => $pagoFormateado]);
            }

            return response()->json([
                'meta' => $meta,
                'pago' => $pagoFormateado,
            ]);
        }

        $query = \Illuminate\Support\Facades\DB::table('vw_pago_resumen')
            ->select([
                'id_pago',
                'numero_recibo',
                'codigo_eie',
                'nombre_completo',
                'tipo_estudiante',
                'concepto_pago',
                'nombre_caja',
                'numero_ficha',
                'monto_pago',
                'metodo_pago',
                'estado_pago',
                'observacion_pago',
                'fecha_pago',
            ]);
        if ($request->filled('id_caja')) {
            $query->where('id_caja', (int) $request->id_caja);
        }
        if ($request->filled('id_tipo_pago')) {
            $query->where('id_tipo_pago', (int) $request->id_tipo_pago);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('fecha_pago', '>=', Carbon::parse($request->fecha_desde)->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_pago', '<=', Carbon::parse($request->fecha_hasta)->endOfDay());
        }

        $pagos = $query->orderByDesc('fecha_pago')->orderByDesc('id_pago')->limit(300)->get();
        $totalRecaudado = round((float) $pagos->sum('monto_pago'), 2);
        $totalBecas = $pagos->filter(fn ($p) => (float) ($p->monto_pago ?? 0) <= 0.0)->count();

        $filas = $pagos->map(function ($p, $idx) {
            $monto = (float) ($p->monto_pago ?? 0);
            $esBeca = $monto <= 0.0 || strtoupper((string) ($p->estado_pago ?? '')) === 'EXENTO_BECA';
            return [
                'nro'              => $idx + 1,
                'id_pago'          => (int) $p->id_pago,
                'numero_recibo'    => $p->numero_recibo ?: sprintf('REC-%s-%06d', date('Y'), (int) $p->id_pago),
                'fecha'            => $p->fecha_pago ? Carbon::parse($p->fecha_pago)->format('d/m/Y H:i') : 'N/A',
                'codigo_eie'       => $p->codigo_eie ?? 'N/A',
                'estudiante'       => $p->nombre_completo ?? 'N/A',
                'concepto'         => $p->concepto_pago ?? 'N/A',
                'caja'             => $p->nombre_caja ?? 'N/A',
                'numero_ficha'     => $p->numero_ficha ?? 'N/A',
                'metodo_pago'      => $p->metodo_pago ?: ($esBeca ? 'Beca Institucional' : 'Efectivo'),
                'estado_pago'      => $p->estado_pago ?: ($esBeca ? 'EXENTO_BECA' : 'PAGADO'),
                'observacion_pago' => trim((string) ($p->observacion_pago ?? '')) !== '' ? $p->observacion_pago : 'Sin observación',
                'es_beca_exenta'   => $esBeca,
                'monto_bs'         => number_format($monto, 2, '.', ''),
                'monto_formateado' => $esBeca ? 'Bs. 0.00 (Beca 100% Exenta)' : 'Bs. ' . number_format($monto, 2, '.', ''),
            ];
        })->values();

        $meta = $this->metaInstitucional(
            'REPORTE DE ARQUEO Y RECAUDACIONES',
            'Control Financiero de Ventanillas SACA - CEDMIL',
            'ARQ-CAJ-' . Carbon::now()->format('Ymd')
        );
        $resumen = [
            ['label' => 'Transacciones', 'valor' => $filas->count()],
            ['label' => 'Becas Exentas', 'valor' => $totalBecas],
            ['label' => 'Total Recaudado', 'valor' => 'Bs. ' . number_format($totalRecaudado, 2)],
        ];

        if ($request->query('format') === 'html') {
            return response()->view('reportes.arqueo_cajas', [
                'meta'    => $meta,
                'resumen' => $resumen,
                'filas'   => $filas,
            ]);
        }

        return response()->json([
            'meta'    => $meta,
            'resumen' => $resumen,
            'filas'   => $filas,
        ]);
    }

    public function almacen(): JsonResponse
    {
        $items = AlmacenLibro::where('estado_almacen', '!=', 'Inactivo')
            ->whereHas('libro', fn($q) => $q->where('estado_libro', 'Activo'))
            ->with(['libro.nivel.programa.idioma'])
            ->orderBy('id_almacen_libro')
            ->get();

        $ordenesPendientes = PedidoReposicion::where('estado_pedido', 'Pendiente')->count();

        $filas = $items->map(function ($it, $idx) {
            $critico = $it->stock_actual_almacen <= $it->stock_minimo_almacen;
            $bajoRop = $it->stock_actual_almacen <= $it->punto_reorden_almacen;
            return [
                'nro'          => $idx + 1,
                'libro'        => $it->libro?->nombre_libro ?? 'Libro',
                'idioma'       => $it->libro?->nivel?->programa?->idioma?->nombre_idioma ?? '-',
                'nivel'        => $it->libro?->nivel?->nombre_nivel ?? '-',
                'stock_actual' => $it->stock_actual_almacen,
                'rop'          => $it->punto_reorden_almacen,
                'minimo'       => $it->stock_minimo_almacen,
                'maximo'       => $it->stock_maximo_almacen,
                'estado_stock' => $critico ? 'CRÍTICO' : ($bajoRop ? 'BAJO ROP' : 'ÓPTIMO'),
            ];
        })->values();

        return response()->json([
            'meta' => $this->metaInstitucional(
                'REPORTE DE INVENTARIO, STOCK CRÍTICO Y REPOSICIÓN',
                'Control de Textos y Material Bibliográfico EIE',
                'INV-ALM-' . Carbon::now()->format('Ymd')
            ),
            'resumen' => [
                ['label' => 'Títulos Activos', 'valor' => $filas->count()],
                ['label' => 'Unidades Totales', 'valor' => $items->sum('stock_actual_almacen')],
                ['label' => 'Alertas ROP/Crítico', 'valor' => $filas->whereIn('estado_stock', ['CRÍTICO', 'BAJO ROP'])->count()],
                ['label' => 'Órdenes Pendientes', 'valor' => $ordenesPendientes],
            ],
            'filas' => $filas,
        ]);
    }

    public function paralelos(): JsonResponse
    {
        $lista = Paralelo::with(['nivel.programa.idioma', 'aula', 'horario', 'modalidad', 'docenteActual.docente'])
            ->withCount(['inscripciones as inscritos' => fn ($q) => $q->where('estado_inscripcion', 'Activa')->whereHas('estudiante')])
            ->orderBy('id_paralelo')
            ->get();

        $filas = $lista->map(function ($p, $idx) {
            $doc = $p->docenteActual?->docente;
            return [
                'nro'        => $idx + 1,
                'codigo'     => $p->codigo_paralelo,
                'idioma'     => $p->nivel?->programa?->idioma?->nombre_idioma ?? '-',
                'nivel'      => $p->nivel?->nombre_nivel ?? '-',
                'horario'    => $p->horario ? "{$p->horario->hora_inicio_horario} - {$p->horario->hora_fin_horario}" : '—',
                'aula'       => $p->aula?->nombre_aula ?? 'Por asignar',
                'docente'    => $doc ? "{$doc->nombre_docente} {$doc->apellido_docente}" : 'Sin asignar',
                'cupos'      => ($p->inscritos ?? 0) . ' / ' . ($p->capacidad_maxima_paralelo ?? 30),
                'estado'     => $p->estado_paralelo,
            ];
        })->values();

        return response()->json([
            'meta' => $this->metaInstitucional(
                'REPORTE DE PARALELOS, CUPOS Y ASIGNACIÓN',
                'Organización Académica de Cursos Vigentes',
                'REP-PAR-' . Carbon::now()->format('Ymd')
            ),
            'resumen' => [
                ['label' => 'Total Paralelos', 'valor' => $filas->count()],
                ['label' => 'Estudiantes Inscritos', 'valor' => $lista->sum('inscritos')],
            ],
            'filas' => $filas,
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $logs = LogAuditoria::query()
            ->select(['id_log', 'id_usuario', 'modulo_log', 'nivel_log', 'accion_log', 'tabla_afectada_log', 'registro_id_log', 'created_at'])
            ->with('usuario:id_usuario,nombre_usuario,rol_usuario')
            ->orderByDesc('id_log')
            ->limit(150)
            ->get();

        $filas = $logs->map(function ($l, $idx) {
            return [
                'nro'     => $idx + 1,
                'fecha'   => $l->created_at ? Carbon::parse($l->created_at)->format('d/m/Y H:i:s') : 'N/A',
                'modulo'  => strtoupper((string) ($l->modulo_log ?? 'SISTEMA')),
                'nivel'   => strtoupper((string) ($l->nivel_log ?? 'INFO')),
                'accion'  => $l->accion_log ?? 'N/A',
                'usuario' => $l->usuario?->nombre_usuario ?? 'Sistema',
                'tabla'   => $l->tabla_afectada_log ?? 'N/A',
            ];
        })->values();

        return response()->json([
            'meta' => $this->metaInstitucional(
                'REPORTE DE BITÁCORA DE AUDITORÍA Y SEGURIDAD',
                'Últimos 150 eventos auditados en el Sistema SACA - CEDMIL',
                'AUD-LOG-' . Carbon::now()->format('Ymd')
            ),
            'resumen' => [
                ['label' => 'Eventos Listados', 'valor' => $filas->count()],
                ['label' => 'Críticos / Errores', 'valor' => $filas->whereIn('nivel', ['ERROR', 'CRITICAL', 'EMERGENCY'])->count()],
            ],
            'filas' => $filas,
        ]);
    }
}
