<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\AlmacenLibro;
use App\Models\MovimientoAlmacen;
use App\Models\PedidoReposicion;
use App\Services\AuditLogger;
use App\Services\BatchPaginator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AlmacenController extends Controller
{
    public function stock(Request $request)
    {
        $baseQuery = AlmacenLibro::query()
            ->where('estado_almacen', '!=', 'Inactivo')
            ->whereHas('libro', fn ($q) => $q->where('estado_libro', 'Activo'));

        $agg = (clone $baseQuery)
            ->selectRaw('
                COUNT(*) as total_titulos,
                COALESCE(SUM(stock_actual_almacen), 0) as total_unidades,
                COUNT(*) FILTER (WHERE stock_actual_almacen <= punto_reorden_almacen) as bajo_rop,
                COUNT(*) FILTER (WHERE stock_actual_almacen <= stock_minimo_almacen) as alerta_critica
            ')
            ->first();

        $resumen = [
            'total_titulos'  => (int) ($agg->total_titulos ?? 0),
            'total_unidades' => (int) ($agg->total_unidades ?? 0),
            'bajo_rop'       => (int) ($agg->bajo_rop ?? 0),
            'alerta_critica' => (int) ($agg->alerta_critica ?? 0),
        ];

        $query = AlmacenLibro::query()
            ->select([
                'id_almacen_libro',
                'id_libro',
                'stock_actual_almacen',
                'punto_reorden_almacen',
                'stock_minimo_almacen',
                'stock_maximo_almacen',
            ])
            ->where('estado_almacen', '!=', 'Inactivo')
            ->whereHas('libro', fn ($q) => $q->where('estado_libro', 'Activo'))
            ->with([
                'libro:id_libro,id_nivel,numero_libro,nombre_libro',
                'libro.nivel:id_nivel,id_programa,nombre_nivel',
                'libro.nivel.programa:id_programa,id_idioma,nombre_programa',
                'libro.nivel.programa.idioma:id_idioma,nombre_idioma',
                'pedidosReposicion' => function ($q) {
                    $q->select(['id_pedido', 'id_almacen_libro', 'cantidad_pedido', 'estado_pedido'])
                      ->whereRaw("LOWER(estado_pedido) NOT IN ('recibido', 'recibida', 'completado', 'completada', 'cancelado', 'cancelada')")
                      ->orderByDesc('id_pedido');
                },
            ])
            ->withCount([
                'pedidosReposicion as pedidos_pendientes_count' => function ($q) {
                    $q->whereRaw("LOWER(estado_pedido) NOT IN ('recibido', 'recibida', 'completado', 'completada', 'cancelado', 'cancelada')");
                },
            ]);

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->whereHas('libro', function ($l) use ($search) {
                    $l->where('nombre_libro', 'ilike', "%{$search}%")
                      ->orWhereHas('nivel', fn ($n) => $n->where('nombre_nivel', 'ilike', "%{$search}%"))
                      ->orWhereHas('nivel.programa.idioma', fn ($i) => $i->where('nombre_idioma', 'ilike', "%{$search}%"));
                });
            });
        }

        $query->orderBy('id_almacen_libro');

        $paginated = BatchPaginator::paginate($query, $request, function ($item) {
            $porcentajeStock = $item->stock_maximo_almacen > 0
                ? round(($item->stock_actual_almacen / $item->stock_maximo_almacen) * 100, 1)
                : 0;
            $ordenActiva = $item->pedidosReposicion->first();
            $stockObjetivo = max($item->stock_maximo_almacen, $item->punto_reorden_almacen * 2, 1);
            $deficitReal = max(1, $stockObjetivo - $item->stock_actual_almacen);
            $loteOptimoEoq = max(1, (int) round(sqrt(2 * max(1, $item->punto_reorden_almacen) * 12)));

            return [
                'id_almacen_libro'    => $item->id_almacen_libro,
                'id_libro'            => $item->id_libro,
                'libro'               => $item->libro?->nombre_libro ?? 'Libro',
                'numero_libro'        => $item->libro?->numero_libro ?? 0,
                'nivel'               => $item->libro?->nivel?->nombre_nivel ?? 'Nivel',
                'programa'            => $item->libro?->nivel?->programa?->nombre_programa ?? 'Programa',
                'idioma'              => $item->libro?->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma',
                'stock_actual'        => $item->stock_actual_almacen,
                'punto_reorden_rop'   => $item->punto_reorden_almacen,
                'stock_minimo'        => $item->stock_minimo_almacen,
                'stock_maximo'        => $item->stock_maximo_almacen,
                'porcentaje_stock'    => $porcentajeStock,
                'requiere_reposicion' => $item->requiere_reposicion,
                'alerta_critica'      => $item->stock_actual_almacen <= $item->stock_minimo_almacen,
                'pedidos_pendientes'  => (int) ($item->pedidos_pendientes_count ?? 0),
                'orden_activa'        => $ordenActiva ? [
                    'id_pedido'       => $ordenActiva->id_pedido,
                    'estado_pedido'   => $ordenActiva->estado_pedido,
                    'cantidad_pedido' => $ordenActiva->cantidad_pedido,
                ] : null,
                'deficit_real'        => $deficitReal,
                'lote_optimo_eoq'     => $loteOptimoEoq,
                'sugerencia_pedido'   => max($loteOptimoEoq, $deficitReal),
            ];
        });

        return response()->json([
            'resumen' => $resumen,
            'data'    => $paginated['data'],
            'meta'    => $paginated['meta'],
        ]);
    }

    public function alertasRop(Request $request)
    {
        $query = AlmacenLibro::bajoPuntoReorden()
            ->select([
                'id_almacen_libro',
                'id_libro',
                'stock_actual_almacen',
                'punto_reorden_almacen',
                'stock_minimo_almacen',
                'stock_maximo_almacen',
            ])
            ->where('estado_almacen', '!=', 'Inactivo')
            ->whereHas('libro', fn ($q) => $q->where('estado_libro', 'Activo'))
            ->with([
                'libro:id_libro,id_nivel,nombre_libro',
                'libro.nivel:id_nivel,id_programa',
                'libro.nivel.programa:id_programa,id_idioma',
                'libro.nivel.programa.idioma:id_idioma,nombre_idioma',
                'pedidosReposicion' => function ($q) {
                    $q->select(['id_pedido', 'id_almacen_libro', 'cantidad_pedido', 'estado_pedido'])
                      ->whereRaw("LOWER(estado_pedido) NOT IN ('recibido', 'recibida', 'completado', 'completada', 'cancelado', 'cancelada')")
                      ->orderByDesc('id_pedido');
                },
            ])
            ->orderBy('id_almacen_libro');

        $paginated = BatchPaginator::paginate($query, $request, function ($item) {
            $deficit = max(1, $item->punto_reorden_almacen - $item->stock_actual_almacen);
            $esCritico = $item->stock_actual_almacen <= $item->stock_minimo_almacen;
            $ordenActiva = $item->pedidosReposicion->first();
            $stockObjetivo = max($item->stock_maximo_almacen, $item->punto_reorden_almacen * 2, 1);
            $deficitReal = max(1, $stockObjetivo - $item->stock_actual_almacen);
            $loteOptimoEoq = max(1, (int) round(sqrt(2 * max(1, $item->punto_reorden_almacen) * 12)));

            return [
                'id_almacen_libro'  => $item->id_almacen_libro,
                'id_libro'          => $item->id_libro,
                'libro'             => $item->libro?->nombre_libro ?? 'Libro',
                'idioma'            => $item->libro?->nivel?->programa?->idioma?->nombre_idioma ?? 'Idioma',
                'stock_actual'      => $item->stock_actual_almacen,
                'punto_reorden'     => $item->punto_reorden_almacen,
                'stock_minimo'      => $item->stock_minimo_almacen,
                'stock_maximo'      => $item->stock_maximo_almacen,
                'deficit_unidades'  => $deficit,
                'deficit_real'      => $deficitReal,
                'lote_optimo_eoq'   => $loteOptimoEoq,
                'nivel_alerta'      => $esCritico ? 'CRÍTICO' : 'ADVERTENCIA',
                'sugerencia_pedido' => max($loteOptimoEoq, $deficitReal),
                'orden_activa'      => $ordenActiva ? [
                    'id_pedido'       => $ordenActiva->id_pedido,
                    'estado_pedido'   => $ordenActiva->estado_pedido,
                    'cantidad_pedido' => $ordenActiva->cantidad_pedido,
                ] : null,
            ];
        });

        return response()->json([
            'total_alertas' => $paginated['meta']['total'],
            'data'          => $paginated['data'],
            'meta'          => $paginated['meta'],
        ]);
    }

    public function registrarMovimiento(Request $request)
    {
        $validated = $request->validate([
            'id_almacen_libro'    => 'required|exists:almacen_libro,id_almacen_libro',
            'id_paralelo'         => 'nullable|exists:paralelo,id_paralelo',
            'tipo_movimiento'     => 'required|in:Entrada,Salida',
            'cantidad_movimiento' => 'required|integer|min:1|max:5000',
            'fecha_movimiento'    => 'nullable|date|before_or_equal:today',
            'motivo_movimiento'   => 'required|string|min:4|max:250',
        ], [
            'motivo_movimiento.min' => 'El motivo del movimiento debe tener al menos 4 caracteres.',
            'motivo_movimiento.max' => 'El motivo del movimiento no debe exceder 250 caracteres.',
        ]);

        try {
            return DB::transaction(function () use ($validated) {
                $almacen = AlmacenLibro::lockForUpdate()->findOrFail($validated['id_almacen_libro']);

                if ($validated['tipo_movimiento'] === 'Salida') {
                    if ($almacen->stock_actual_almacen < $validated['cantidad_movimiento']) {
                        AuditLogger::almacen(AuditLogger::LEVEL_WARNING, 'SALIDA_STOCK_INSUFICIENTE', [
                            'id_almacen_libro' => $validated['id_almacen_libro'],
                            'stock_disponible' => $almacen->stock_actual_almacen,
                            'cantidad_solicitada' => $validated['cantidad_movimiento'],
                        ], null, $almacen->id_almacen_libro);

                        return response()->json([
                            'error' => "Existencias insuficientes. Stock disponible: {$almacen->stock_actual_almacen} unidades."
                        ], 422);
                    }
                    $almacen->stock_actual_almacen -= $validated['cantidad_movimiento'];
                } else {
                    $nuevoStock = $almacen->stock_actual_almacen + $validated['cantidad_movimiento'];
                    if ($nuevoStock > $almacen->stock_maximo_almacen) {
                        return response()->json([
                            'error' => "El ingreso excede la capacidad autorizada del depósito ({$almacen->stock_maximo_almacen} unidades)."
                        ], 422);
                    }
                    $almacen->stock_actual_almacen = $nuevoStock;
                }

                $almacen->save();

                $movimiento = MovimientoAlmacen::create([
                    'id_almacen_libro'    => $validated['id_almacen_libro'],
                    'id_paralelo'         => $validated['id_paralelo'] ?? null,
                    'tipo_movimiento'     => $validated['tipo_movimiento'],
                    'cantidad_movimiento' => $validated['cantidad_movimiento'],
                    'fecha_movimiento'    => Carbon::now(),
                    'motivo_movimiento'   => $validated['motivo_movimiento'],
                ]);

                AuditLogger::almacen(AuditLogger::LEVEL_INFO, 'MOVIMIENTO_KARDEX_REGISTRADO', [
                    'id_almacen_libro' => $validated['id_almacen_libro'],
                    'tipo' => $validated['tipo_movimiento'],
                    'cantidad' => $validated['cantidad_movimiento'],
                    'stock_resultante' => $almacen->stock_actual_almacen,
                ], null, $almacen->id_almacen_libro);

                return response()->json([
                    'message'           => 'Movimiento de inventario registrado satisfactoriamente.',
                    'stock_actualizado' => $almacen->stock_actual_almacen,
                    'requiere_reposicion' => $almacen->requiere_reposicion,
                    'data'              => $movimiento,
                ], 201);
            });
        } catch (\Throwable $e) {
            AuditLogger::almacen(AuditLogger::LEVEL_ERROR, 'FALLO_TRANSACCION_MOVIMIENTO', [
                'error' => $e->getMessage(),
                'trace' => $e->getFile() . ':' . $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Se produjo un error durante el registro del movimiento de inventario.'
            ], 500);
        }
    }

    public function kardex(Request $request, $idAlmacenLibro)
    {
        $almacen = AlmacenLibro::query()
            ->select(['id_almacen_libro', 'id_libro', 'stock_actual_almacen'])
            ->with(['libro:id_libro,nombre_libro'])
            ->findOrFail($idAlmacenLibro);

        $query = MovimientoAlmacen::query()
            ->select([
                'id_movimiento',
                'id_almacen_libro',
                'id_paralelo',
                'tipo_movimiento',
                'cantidad_movimiento',
                'fecha_movimiento',
                'motivo_movimiento',
            ])
            ->where('id_almacen_libro', $idAlmacenLibro)
            ->with('paralelo:id_paralelo,codigo_paralelo')
            ->orderByDesc('fecha_movimiento')
            ->orderByDesc('id_movimiento');

        return response()->json([
            'libro'        => $almacen->libro?->nombre_libro ?? 'Libro',
            'stock_actual' => $almacen->stock_actual_almacen,
            'movimientos'  => BatchPaginator::paginate($query, $request),
        ]);
    }

    public function crearPedidoReposicion(Request $request)
    {
        $validated = $request->validate([
            'id_almacen_libro' => 'required|exists:almacen_libro,id_almacen_libro',
            'cantidad_pedido'  => 'required|integer|min:1|max:5000',
            'fecha_pedido'     => 'nullable|date|before_or_equal:today',
        ]);

        $ordenActiva = PedidoReposicion::where('id_almacen_libro', $validated['id_almacen_libro'])
            ->whereRaw("LOWER(estado_pedido) NOT IN ('recibido', 'recibida', 'completado', 'completada', 'cancelado', 'cancelada')")
            ->orderByDesc('id_pedido')
            ->first();

        if ($ordenActiva) {
            return response()->json([
                'error' => "Ya existe una orden de reposición activa (#{$ordenActiva->id_pedido} - {$ordenActiva->estado_pedido}) para este producto. Debe recibirse o cerrarse antes de emitir otra.",
            ], 422);
        }

        $pedido = PedidoReposicion::create([
            'id_almacen_libro' => $validated['id_almacen_libro'],
            'cantidad_pedido'  => $validated['cantidad_pedido'],
            'fecha_pedido'     => $validated['fecha_pedido'] ?? Carbon::now()->toDateString(),
            'estado_pedido'    => 'Pendiente',
        ]);

        AuditLogger::almacen(AuditLogger::LEVEL_INFO, 'ORDEN_REPOSICION_CREADA', [
            'id_pedido' => $pedido->id_pedido,
            'id_almacen_libro' => $validated['id_almacen_libro'],
            'cantidad' => $validated['cantidad_pedido'],
        ], null, $pedido->id_pedido);

        return response()->json([
            'message' => 'Solicitud de reposición registrada exitosamente.',
            'data'    => $pedido->load('almacenLibro.libro'),
        ], 201);
    }

    public function recibirPedido(Request $request, $idPedido)
    {
        try {
            return DB::transaction(function () use ($idPedido) {
                $pedido = PedidoReposicion::with('almacenLibro')->lockForUpdate()->findOrFail($idPedido);

                if ($pedido->estado_pedido !== 'Pendiente') {
                    return response()->json([
                        'error' => 'La orden seleccionada ya fue procesada anteriormente.'
                    ], 422);
                }

                $pedido->update([
                    'fecha_recepcion_pedido' => Carbon::now()->toDateString(),
                    'estado_pedido'          => 'Recibido',
                ]);

                $almacen = AlmacenLibro::lockForUpdate()->findOrFail($pedido->id_almacen_libro);
                $nuevoStock = min(
                    $almacen->stock_actual_almacen + $pedido->cantidad_pedido,
                    $almacen->stock_maximo_almacen
                );

                $almacen->update(['stock_actual_almacen' => $nuevoStock]);

                MovimientoAlmacen::create([
                    'id_almacen_libro'    => $pedido->id_almacen_libro,
                    'tipo_movimiento'     => 'Entrada',
                    'cantidad_movimiento' => $pedido->cantidad_pedido,
                    'fecha_movimiento'    => Carbon::now(),
                    'motivo_movimiento'   => "Recepción de lote bajo orden #{$pedido->id_pedido}",
                ]);

                AuditLogger::almacen(AuditLogger::LEVEL_INFO, 'LOTE_REPOSICION_RECIBIDO', [
                    'id_pedido' => $pedido->id_pedido,
                    'stock_final' => $nuevoStock,
                ], null, $pedido->id_pedido);

                return response()->json([
                    'message'           => 'Lote recepcionado y existencias actualizadas.',
                    'stock_actualizado' => $nuevoStock,
                    'data'              => $pedido,
                ]);
            });
        } catch (\Throwable $e) {
            AuditLogger::almacen(AuditLogger::LEVEL_ERROR, 'FALLO_RECEPCION_PEDIDO', [
                'id_pedido' => $idPedido,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'No fue posible completar la recepción del pedido de reposición.'
            ], 500);
        }
    }

    public function listaPedidos(Request $request)
    {
        $query = PedidoReposicion::query()
            ->select([
                'id_pedido',
                'id_almacen_libro',
                'cantidad_pedido',
                'fecha_pedido',
                'fecha_recepcion_pedido',
                'estado_pedido',
            ])
            ->with([
                'almacenLibro:id_almacen_libro,id_libro',
                'almacenLibro.libro:id_libro,nombre_libro',
            ]);

        if ($request->filled('estado')) {
            $query->where('estado_pedido', $request->estado);
        }

        $search = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        if ($search !== '') {
            $query->where(function ($sub) use ($search) {
                $sub->where('estado_pedido', 'ilike', "%{$search}%")
                    ->orWhereHas('almacenLibro.libro', fn ($l) => $l->where('nombre_libro', 'ilike', "%{$search}%"));
            });
        }

        $query->orderByDesc('fecha_pedido')
            ->orderByDesc('id_pedido');

        return response()->json(BatchPaginator::paginate($query, $request));
    }

    public function bajaLogica($id)
    {
        $almacen = AlmacenLibro::withTrashed()->with(['libro' => fn($q) => $q->withTrashed()])->findOrFail($id);
        if ($almacen->trashed() || ($almacen->estado_almacen ?? 'Activo') === 'Inactivo') {
            $almacen->restore();
            $almacen->update(['estado_almacen' => 'Activo']);
            $nuevo = 'Activo';
        } else {
            $almacen->update(['estado_almacen' => 'Inactivo']);
            $almacen->delete();
            $nuevo = 'Inactivo';
        }

        AuditLogger::almacen(AuditLogger::LEVEL_WARNING, 'ALMACEN_BAJA_LOGICA', [
            'id_almacen_libro' => $almacen->id_almacen_libro,
            'libro' => $almacen->libro?->nombre_libro ?? 'Libro #' . $almacen->id_libro,
            'nuevo_estado' => $nuevo,
        ], null, $almacen->id_almacen_libro);

        return response()->json([
            'message' => "Registro de inventario marcado como {$nuevo}.",
            'estado'  => $nuevo,
            'data'    => $almacen,
        ]);
    }
}
