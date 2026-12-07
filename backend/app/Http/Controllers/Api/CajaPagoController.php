<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Caja;
use App\Models\FichaAtencion;
use App\Models\Gestion;
use App\Models\Pago;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CajaPagoController extends Controller
{
    public function listarCajas()
    {
        $hoyInicio = Carbon::today()->startOfDay();
        $hoyFin = Carbon::today()->endOfDay();

        $cajas = Caja::query()
            ->select(['id_caja', 'nombre_caja', 'ubicacion_caja'])
            ->orderBy('id_caja')
            ->get();

        $atendidasPorCaja = FichaAtencion::query()
            ->select([
                'id_ficha',
                'id_caja',
                'hora_llegada_ficha',
                'hora_inicio_atencion_ficha',
                'hora_fin_atencion_ficha',
                'estado_ficha',
            ])
            ->where('estado_ficha', 'Atendida')
            ->whereBetween('hora_fin_atencion_ficha', [$hoyInicio, $hoyFin])
            ->get()
            ->groupBy('id_caja');

        $enAtencionPorCaja = FichaAtencion::query()
            ->select(['id_ficha', 'id_caja', 'id_estudiante', 'numero_ficha', 'estado_ficha'])
            ->with('estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante')
            ->where('estado_ficha', 'En atencion')
            ->orderByDesc('hora_inicio_atencion_ficha')
            ->get()
            ->keyBy('id_caja');

        $resultado = $cajas->map(function ($caja) use ($atendidasPorCaja, $enAtencionPorCaja) {
            $atendidas = $atendidasPorCaja->get($caja->id_caja, collect());
            $enAtencion = $enAtencionPorCaja->get($caja->id_caja);

            $tiemposServicio = $atendidas->map(fn($f) => $f->tiempo_servicio_minutos)->filter();
            $tiemposEspera = $atendidas->map(fn($f) => $f->tiempo_espera_minutos)->filter();

            return [
                'id_caja'         => $caja->id_caja,
                'nombre_caja'     => $caja->nombre_caja,
                'ubicacion_caja'  => $caja->ubicacion_caja,
                'atendidas_hoy'   => $atendidas->count(),
                'en_atencion'     => $enAtencion ? [
                    'id_ficha'     => $enAtencion->id_ficha,
                    'numero_ficha' => $enAtencion->numero_ficha,
                    'estudiante'   => $enAtencion->estudiante
                        ? "{$enAtencion->estudiante->nombre_estudiante} {$enAtencion->estudiante->apellido_estudiante}"
                        : 'Estudiante',
                ] : null,
                'promedio_servicio_min' => $tiemposServicio->isNotEmpty() ? round($tiemposServicio->avg(), 1) : null,
                'promedio_espera_min'   => $tiemposEspera->isNotEmpty() ? round($tiemposEspera->avg(), 1) : null,
            ];
        });

        return response()->json($resultado);
    }

    public function colaAtencion(Request $request)
    {
        return $this->colaEspera($request);
    }

    public function colaEspera(Request $request = null)
    {
        $idCaja = $request ? $request->get('id_caja') : null;
        $hoyInicio = Carbon::today()->startOfDay();
        $hoyFin = Carbon::today()->endOfDay();

        $query = FichaAtencion::query()
            ->select([
                'id_ficha',
                'id_caja',
                'id_estudiante',
                'numero_ficha',
                'hora_llegada_ficha',
                'hora_inicio_atencion_ficha',
                'estado_ficha',
            ])
            ->with([
                'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                'caja:id_caja,nombre_caja',
            ])
            ->enEspera()
            ->whereBetween('hora_llegada_ficha', [$hoyInicio, $hoyFin]);

        if (!empty($idCaja) && is_numeric($idCaja)) {
            $query->where(function ($q) use ($idCaja) {
                $q->where('id_caja', (int) $idCaja)
                  ->orWhereNull('id_caja');
            });
        }

        $fichasEnEspera = $query->orderBy('hora_llegada_ficha', 'asc')
            ->orderBy('id_ficha', 'asc')
            ->get()
            ->map(function ($ficha, $index) {
                return [
                    'posicion'          => $index + 1,
                    'posicion_cola'     => $index + 1,
                    'id_ficha'          => $ficha->id_ficha,
                    'numero_ficha'      => $ficha->numero_ficha,
                    'id_caja'           => $ficha->id_caja,
                    'nombre_caja'       => $ficha->caja?->nombre_caja ?? 'Ventanilla General',
                    'estudiante'        => $ficha->estudiante
                        ? "{$ficha->estudiante->nombre_estudiante} {$ficha->estudiante->apellido_estudiante}"
                        : 'Estudiante',
                    'tipo_estudiante'   => $ficha->estudiante?->tipo_estudiante ?? 'Civil',
                    'hora_llegada'      => $ficha->hora_llegada_ficha->format('H:i:s'),
                    'minutos_esperando' => $ficha->tiempo_espera_minutos,
                ];
            });

        return response()->json([
            'total_en_espera' => $fichasEnEspera->count(),
            'id_caja_filtro'  => $idCaja,
            'cola_espera'     => $fichasEnEspera,
            'cola_atencion'   => $fichasEnEspera,
        ]);
    }

    public function emitirFicha(Request $request)
    {
        $validated = $request->validate([
            'id_estudiante' => 'required|exists:estudiante,id_estudiante',
            'id_caja'       => 'nullable|exists:caja,id_caja',
            'tipo_tramite'  => 'nullable|string|in:regular,libros,general',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $estudiante = \App\Models\Estudiante::findOrFail($validated['id_estudiante']);

            $idCajaAsignada = null;
            if (!empty($validated['id_caja'])) {
                $idCajaAsignada = (int) $validated['id_caja'];
            } elseif ($request->get('tipo_tramite') === 'libros') {
                $idCajaAsignada = 3;
            } else {

                $esMilitar = strtoupper(trim($estudiante->tipo_estudiante)) === 'MILITAR';
                $idCajaAsignada = $esMilitar ? 1 : 2;
            }

            $fichaActiva = FichaAtencion::where('id_estudiante', $validated['id_estudiante'])
                ->whereIn('estado_ficha', ['En espera', 'En atencion'])
                ->whereDate('hora_llegada_ficha', Carbon::today())
                ->lockForUpdate()
                ->first();

            if ($fichaActiva) {
                $posicionExistente = FichaAtencion::where('estado_ficha', 'En espera')
                    ->whereDate('hora_llegada_ficha', Carbon::today())
                    ->where('hora_llegada_ficha', '<=', $fichaActiva->hora_llegada_ficha)
                    ->count();

                AuditLogger::cajas(AuditLogger::LEVEL_INFO, 'FICHA_CONSULTA_DUPLICADA', [
                    'id_estudiante' => $validated['id_estudiante'],
                    'numero_ficha' => $fichaActiva->numero_ficha,
                ], null, $fichaActiva->id_ficha);

                return response()->json([
                    'message'        => 'Ya cuenta con un turno activo en sala de espera.',
                    'numero_ficha'   => $fichaActiva->numero_ficha,
                    'posicion'       => $posicionExistente,
                    'posicion_cola'  => $posicionExistente,
                    'data'           => $fichaActiva->load([
                        'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                        'estudiante.militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
                        'caja:id_caja,nombre_caja,ubicacion_caja',
                    ]),
                ], 200);
            }

            $ultimaFicha = FichaAtencion::whereDate('hora_llegada_ficha', Carbon::today())
                ->orderByDesc('numero_ficha')
                ->lockForUpdate()
                ->first();

            $nuevoNumero = $ultimaFicha ? ($ultimaFicha->numero_ficha + 1) : 101;

            $ficha = FichaAtencion::create([
                'id_caja'                    => $idCajaAsignada,
                'id_estudiante'              => $validated['id_estudiante'],
                'numero_ficha'               => $nuevoNumero,
                'hora_llegada_ficha'         => Carbon::now(),
                'hora_inicio_atencion_ficha' => null,
                'hora_fin_atencion_ficha'    => null,
                'estado_ficha'               => 'En espera',
            ]);

            $posicion = FichaAtencion::where('estado_ficha', 'En espera')
                ->whereDate('hora_llegada_ficha', Carbon::today())
                ->where('hora_llegada_ficha', '<=', $ficha->hora_llegada_ficha)
                ->count();

            AuditLogger::cajas(AuditLogger::LEVEL_INFO, 'EMISION_FICHA_ATENCION', [
                'id_estudiante' => $validated['id_estudiante'],
                'numero_ficha'  => $nuevoNumero,
                'id_caja'       => $idCajaAsignada,
                'posicion'      => $posicion,
            ], null, $ficha->id_ficha);

            return response()->json([
                'message'        => 'Ficha de atención emitida correctamente.',
                'numero_ficha'   => $nuevoNumero,
                'posicion'       => $posicion,
                'posicion_cola'  => $posicion,
                'data'           => $ficha->load([
                    'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                    'estudiante.militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
                    'caja:id_caja,nombre_caja,ubicacion_caja',
                ]),
            ], 201);
        });
    }

    public function llamarSiguienteTurno(Request $request)
    {
        return $this->llamarSiguiente($request);
    }

    public function llamarSiguiente(Request $request)
    {
        $validated = $request->validate([
            'id_caja' => 'required|exists:caja,id_caja',
        ]);

        return DB::transaction(function () use ($validated) {
            $caja = Caja::lockForUpdate()->findOrFail($validated['id_caja']);

            $enAtencion = FichaAtencion::where('id_caja', $validated['id_caja'])
                ->where('estado_ficha', 'En atencion')
                ->lockForUpdate()
                ->first();

            if ($enAtencion) {
                AuditLogger::cajas(AuditLogger::LEVEL_WARNING, 'LLAMADA_FALLIDA_VENTANILLA_OCUPADA', [
                    'id_caja' => $validated['id_caja'],
                    'ficha_actual' => $enAtencion->numero_ficha,
                ], null, $enAtencion->id_ficha);

                return response()->json([
                    'error' => 'La ventanilla tiene un turno activo. Debe finalizar la atención antes de llamar al siguiente.'
                ], 422);
            }

            $siguienteFicha = FichaAtencion::where('estado_ficha', 'En espera')
                ->whereDate('hora_llegada_ficha', Carbon::today())
                ->where(function ($q) use ($validated) {
                    $q->where('id_caja', $validated['id_caja'])
                      ->orWhereNull('id_caja');
                })
                ->orderBy('hora_llegada_ficha', 'asc')
                ->lockForUpdate()
                ->first();

            if (!$siguienteFicha) {
                return response()->json([
                    'message' => 'No hay turnos pendientes en espera para esta ventanilla hoy.'
                ], 200);
            }

            $siguienteFicha->update([
                'id_caja'                    => $validated['id_caja'],
                'hora_inicio_atencion_ficha' => Carbon::now(),
                'estado_ficha'               => 'En atencion',
            ]);

            AuditLogger::cajas(AuditLogger::LEVEL_INFO, 'TURNO_LLAMADO_VENTANILLA', [
                'id_caja' => $validated['id_caja'],
                'numero_ficha' => $siguienteFicha->numero_ficha,
                'id_estudiante' => $siguienteFicha->id_estudiante,
            ], null, $siguienteFicha->id_ficha);

            return response()->json([
                'message' => 'Turno llamado a ventanilla exitosamente.',
                'data'    => $siguienteFicha->load([
                    'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                    'estudiante.militar:id_estudiante,grado_militar,unidad_militar,id_militar_estudiante',
                    'caja:id_caja,nombre_caja,ubicacion_caja',
                ]),
            ]);
        });
    }

    public function finalizarAtencion(Request $request)
    {
        $validated = $request->validate([
            'id_ficha' => 'required|exists:ficha_atencion,id_ficha',
        ]);

        return DB::transaction(function () use ($validated) {
            $ficha = FichaAtencion::lockForUpdate()->findOrFail($validated['id_ficha']);

            if ($ficha->estado_ficha !== 'En atencion') {
                return response()->json([
                    'error' => 'Solo se puede finalizar una ficha que esté en estado En atención.'
                ], 422);
            }

            $ficha->update([
                'hora_fin_atencion_ficha' => Carbon::now(),
                'estado_ficha'            => 'Atendida',
            ]);

            AuditLogger::cajas(AuditLogger::LEVEL_INFO, 'ATENCION_FINALIZADA', [
                'id_ficha' => $ficha->id_ficha,
                'numero_ficha' => $ficha->numero_ficha,
                'tiempo_servicio_minutos' => $ficha->tiempo_servicio_minutos,
            ], null, $ficha->id_ficha);

            return response()->json([
                'message'                  => 'Atención finalizada exitosamente.',
                'tiempo_servicio_minutos'  => $ficha->tiempo_servicio_minutos,
                'tiempo_espera_minutos'    => $ficha->tiempo_espera_minutos,
                'data'                     => $ficha,
            ]);
        });
    }

    public function registrarPago(Request $request)
    {
        $validated = $request->validate([
            'id_estudiante'        => 'required|exists:estudiante,id_estudiante',
            'id_tipo_pago'         => 'required|exists:tipo_pago,id_tipo_pago',
            'id_inscripcion'       => 'nullable|exists:inscripcion,id_inscripcion',
            'id_inscripcion_libro' => 'nullable|exists:inscripcion_libro,id_inscripcion_libro',
            'id_caja'              => 'required|exists:caja,id_caja',
            'id_ficha'             => 'nullable|exists:ficha_atencion,id_ficha',
            'monto_pago'           => 'required|numeric|min:0|max:50000',
            'metodo_pago'          => 'nullable|string|max:40',
            'estado_pago'          => 'nullable|string|max:30',
            'fecha_pago'           => 'nullable|date|before_or_equal:today',
            'observacion'          => 'nullable|string|max:250',
            'observacion_pago'     => 'nullable|string|max:250',
        ], [
            'monto_pago.min' => 'El monto de pago no puede ser negativo.',
            'monto_pago.max' => 'El monto de pago no debe exceder 50.000 Bs.',
        ]);

        return DB::transaction(function () use ($validated) {
            $gestionActiva = Gestion::select(['id_gestion', 'anio_gestion'])
                ->where('estado_gestion', 'Activa')
                ->first();
            $idGestion = $gestionActiva ? $gestionActiva->id_gestion : 1;
            $anioGestion = $gestionActiva ? $gestionActiva->anio_gestion : date('Y');

            $esBeca = ((float) $validated['monto_pago'] <= 0.0) || ((int) $validated['id_tipo_pago'] === 1);
            $montoFinal = $esBeca ? 0.00 : round((float) $validated['monto_pago'], 2);

            $ultimoId = (int) (Pago::lockForUpdate()->max('id_pago') ?? 0);
            $numeroRecibo = sprintf('REC-%s-%06d', $anioGestion, $ultimoId + 1);

            $metodoPago = trim((string) ($validated['metodo_pago'] ?? ''));
            if ($metodoPago === '') {
                $metodoPago = $esBeca ? 'Beca Institucional' : 'Efectivo';
            }

            $estadoPago = trim((string) ($validated['estado_pago'] ?? ''));
            if ($estadoPago === '') {
                $estadoPago = $esBeca ? 'EXENTO_BECA' : 'PAGADO';
            }

            $obsRaw = trim((string) ($validated['observacion_pago'] ?? $validated['observacion'] ?? ''));
            $observacionPago = $obsRaw !== ''
                ? $obsRaw
                : ($esBeca ? 'Beca Militar 100% Exenta' : 'Sin observación');

            $pago = Pago::create([
                'numero_recibo'        => $numeroRecibo,
                'id_estudiante'        => $validated['id_estudiante'],
                'id_tipo_pago'         => $validated['id_tipo_pago'],
                'id_inscripcion'       => $validated['id_inscripcion'] ?? null,
                'id_inscripcion_libro' => $validated['id_inscripcion_libro'] ?? null,
                'id_gestion'           => $idGestion,
                'id_caja'              => $validated['id_caja'],
                'id_ficha'             => $validated['id_ficha'] ?? null,
                'monto_pago'           => $montoFinal,
                'metodo_pago'          => $metodoPago,
                'estado_pago'          => $estadoPago,
                'observacion_pago'     => $observacionPago,
                'fecha_pago'           => $validated['fecha_pago'] ?? Carbon::now(),
            ]);

            AuditLogger::cajas(AuditLogger::LEVEL_INFO, 'PAGO_REGISTRADO', [
                'id_pago'       => $pago->id_pago,
                'numero_recibo' => $numeroRecibo,
                'id_estudiante' => $validated['id_estudiante'],
                'monto'         => $montoFinal,
                'estado_pago'   => $estadoPago,
                'id_caja'       => $validated['id_caja'],
            ], null, $pago->id_pago);

            return response()->json([
                'message' => 'Comprobante de recaudación emitido exitosamente.',
                'data'    => $pago->load([
                    'estudiante:id_estudiante,codigo_eie,nombre_estudiante,apellido_estudiante,tipo_estudiante',
                    'tipoPago:id_tipo_pago,nombre_tipo_pago',
                    'caja:id_caja,nombre_caja',
                    'ficha:id_ficha,numero_ficha',
                ]),
            ], 201);
        });
    }

    public function metricasCola()
    {
        $hoy = Carbon::today();
        $hoyInicio = $hoy->copy()->startOfDay();
        $hoyFin = $hoy->copy()->endOfDay();

        $fichasEnCola = FichaAtencion::query()
            ->select(['id_ficha', 'estado_ficha', 'hora_llegada_ficha', 'hora_inicio_atencion_ficha'])
            ->whereBetween('hora_llegada_ficha', [$hoyInicio, $hoyFin])
            ->get();
        $enEspera   = $fichasEnCola->where('estado_ficha', 'En espera');
        $enAtencion = $fichasEnCola->where('estado_ficha', 'En atencion');

        $atendidas = FichaAtencion::query()
            ->select(['id_ficha', 'estado_ficha', 'hora_llegada_ficha', 'hora_inicio_atencion_ficha', 'hora_fin_atencion_ficha'])
            ->where('estado_ficha', 'Atendida')
            ->whereBetween('hora_fin_atencion_ficha', [$hoyInicio, $hoyFin])
            ->get();

        $fichasHoy = $fichasEnCola->merge($atendidas)->unique('id_ficha');

        $tiemposServicio = $atendidas->map(fn($f) => $f->tiempo_servicio_minutos)
            ->filter(fn($t) => !is_null($t) && $t >= 0 && $t <= 180);
        $tiemposEspera = $atendidas->map(fn($f) => $f->tiempo_espera_minutos)
            ->filter(fn($t) => !is_null($t) && $t >= 0 && $t <= 180);

        $totalHorasDia = max(0.5, Carbon::now()->diffInMinutes($hoy) / 60);
        $tasaLlegada = $totalHorasDia > 0 ? $fichasHoy->count() / $totalHorasDia : 0;
        $tasaServicio = ($tiemposServicio->isNotEmpty() && $tiemposServicio->avg() > 0) ? 60 / $tiemposServicio->avg() : 0;
        $servidoresActivos = max(1, Caja::count());
        $utilizacion = ($servidoresActivos > 0 && $tasaServicio > 0)
            ? min(1.0, $tasaLlegada / ($servidoresActivos * $tasaServicio))
            : 0;

        return response()->json([
            'fecha'                        => $hoy->format('Y-m-d'),
            'total_fichas_dia'             => $fichasHoy->count(),
            'atendidas'                    => $atendidas->count(),
            'en_espera'                    => $enEspera->count(),
            'en_atencion'                  => $enAtencion->count(),
            'servidores_activos_c'         => $servidoresActivos,
            'tasa_llegada_lambda'          => round($tasaLlegada, 4),
            'tasa_servicio_mu'             => round($tasaServicio, 4),
            'utilizacion_rho'              => round($utilizacion, 4),
            'promedio_espera_minutos_Wq'   => $tiemposEspera->isNotEmpty() ? round($tiemposEspera->avg(), 1) : 0.0,
            'promedio_servicio_minutos_Ws' => $tiemposServicio->isNotEmpty() ? round($tiemposServicio->avg(), 1) : 0.0,
            'max_espera_minutos'           => $tiemposEspera->isNotEmpty() ? round($tiemposEspera->max(), 1) : 0.0,
            'longitud_cola_Lq'             => $enEspera->count(),
        ]);
    }

    public function historialPagos(Request $request)
    {
        // Consulta desacoplada de PII usando vista segura vw_pago_resumen
        $query = DB::table('vw_pago_resumen')
            ->select([
                'id_pago',
                'numero_recibo',
                'id_estudiante',
                'codigo_eie',
                'nombre_completo',
                'tipo_estudiante',
                'id_tipo_pago',
                'concepto_pago',
                'id_caja',
                'nombre_caja',
                'id_gestion',
                'anio_gestion',
                'id_ficha',
                'numero_ficha',
                'monto_pago',
                'metodo_pago',
                'estado_pago',
                'observacion_pago',
                'fecha_pago',
            ]);

        if ($request->filled('id_gestion')) {
            $query->where('id_gestion', (int) $request->id_gestion);
        }

        if ($request->filled('id_caja')) {
            $query->where('id_caja', (int) $request->id_caja);
        }

        if ($request->filled('fecha_desde')) {
            $query->where('fecha_pago', '>=', Carbon::parse($request->fecha_desde)->startOfDay());
        }

        if ($request->filled('fecha_hasta')) {
            $query->where('fecha_pago', '<=', Carbon::parse($request->fecha_hasta)->endOfDay());
        }

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('nombre_completo', 'ilike', "%{$search}%")
                    ->orWhere('codigo_eie', 'ilike', "%{$search}%")
                    ->orWhere('numero_recibo', 'ilike', "%{$search}%")
                    ->orWhere('concepto_pago', 'ilike', "%{$search}%")
                    ->orWhere('metodo_pago', 'ilike', "%{$search}%");
            });
        }

        $totalRecaudado = round((float) (clone $query)->sum('monto_pago'), 2);
        $totalBecas = (int) (clone $query)->where('monto_pago', '<=', 0)->count();

        $desgloseConcepto = (clone $query)
            ->select([
                'concepto_pago',
                DB::raw('COUNT(*) as cantidad'),
                DB::raw('COALESCE(SUM(monto_pago), 0) as total'),
            ])
            ->groupBy('concepto_pago')
            ->orderByDesc('total')
            ->get();

        $desgloseCaja = (clone $query)
            ->select([
                'nombre_caja',
                DB::raw('COUNT(*) as cantidad'),
                DB::raw('COALESCE(SUM(monto_pago), 0) as total'),
            ])
            ->groupBy('nombre_caja')
            ->orderBy('nombre_caja')
            ->get();

        $query->orderByDesc('fecha_pago')->orderByDesc('id_pago');

        $paginated = BatchPaginator::paginate($query, $request, function ($row) {
            $monto = (float) ($row->monto_pago ?? 0);
            $esBeca = $monto <= 0.0 || strtoupper((string) ($row->estado_pago ?? '')) === 'EXENTO_BECA';
            return [
                'id_pago'           => (int) $row->id_pago,
                'numero_recibo'     => $row->numero_recibo ?: sprintf('REC-%s-%06d', date('Y'), (int) $row->id_pago),
                'id_estudiante'     => (int) $row->id_estudiante,
                'codigo_eie'        => $row->codigo_eie ?? 'N/A',
                'nombre_completo'   => $row->nombre_completo ?? 'N/A',
                'tipo_estudiante'   => $row->tipo_estudiante ?? 'Civil',
                'id_tipo_pago'      => (int) $row->id_tipo_pago,
                'concepto_pago'     => $row->concepto_pago ?? 'Arancel',
                'id_caja'           => (int) $row->id_caja,
                'nombre_caja'       => $row->nombre_caja ?? 'N/A',
                'id_gestion'        => (int) $row->id_gestion,
                'anio_gestion'      => (int) $row->anio_gestion,
                'numero_ficha'      => $row->numero_ficha ?? 'N/A',
                'monto_pago'        => $monto,
                'monto_formateado'  => $esBeca ? 'Bs. 0.00 (Beca 100% Exenta)' : 'Bs. ' . number_format($monto, 2, '.', ''),
                'es_beca_exenta'    => $esBeca,
                'metodo_pago'       => $row->metodo_pago ?: ($esBeca ? 'Beca Institucional' : 'Efectivo'),
                'estado_pago'       => $row->estado_pago ?: ($esBeca ? 'EXENTO_BECA' : 'PAGADO'),
                'observacion_pago'  => trim((string) ($row->observacion_pago ?? '')) !== '' ? $row->observacion_pago : 'Sin observación',
                'fecha_pago'        => $row->fecha_pago,
                // Compatibilidad de estructura relacional para modales/reportes sin PII
                'estudiante' => [
                    'id_estudiante'   => (int) $row->id_estudiante,
                    'codigo_eie'      => $row->codigo_eie ?? 'N/A',
                    'nombre_completo' => $row->nombre_completo ?? 'N/A',
                    'tipo_estudiante' => $row->tipo_estudiante ?? 'Civil',
                ],
                'tipoPago' => ['id_tipo_pago' => (int) $row->id_tipo_pago, 'nombre_tipo_pago' => $row->concepto_pago ?? 'Arancel'],
                'caja'     => ['id_caja' => (int) $row->id_caja, 'nombre_caja' => $row->nombre_caja ?? 'N/A'],
                'ficha'    => $row->numero_ficha ? ['numero_ficha' => $row->numero_ficha] : null,
            ];
        });

        $paginated['resumen_financiero'] = [
            'total_recaudado_bs'  => $totalRecaudado,
            'total_transacciones' => $paginated['meta']['total'],
            'total_becas_exentas' => $totalBecas,
            'por_concepto'        => $desgloseConcepto,
            'por_caja'            => $desgloseCaja,
        ];

        return response()->json($paginated);
    }
}
