'use client';

import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
  Package,
  Search,
  AlertTriangle,
  CheckCircle2,
  Plus,
  RefreshCw,
  ShieldAlert,
  X,
  ChevronLeft,
  ChevronRight,
  BookOpen,
  ArrowUpDown,
  Truck,
  Trash2,
  Printer
} from 'lucide-react';
import { useAuthRole } from '@/context/SesionContext';
import { swrFetchJson, getCachedData, invalidateCache } from '@/utils/swrCache';
import { TableSkeletonRows } from '@/components/workspace/VistaDividida';
import { ConfirmBajaModal } from '@/components/workspace/ModalConfirmarBaja';
import InstitutionalReportModal from '@/components/workspace/ModalReporte';

const API_BASE = process.env.NEXT_PUBLIC_API_URL || '/api/v1';

export default function AlmacenPage() {
  const { esAlmacenero, esAdmin, esJefeAcademico, hidratado, autenticado, token, rolConfig } = useAuthRole();
  const puedeOperarAlmacen = esAlmacenero || esAdmin || esJefeAcademico;

  const [tab, setTab] = useState<'stock' | 'alertas' | 'pedidos'>('stock');

  const pageSize = 10;
  const containerRef = useRef<HTMLDivElement>(null);

  const [loading, setLoading] = useState(true);
  const [inventario, setInventario] = useState<any[]>([]);
  const [metaStock, setMetaStock] = useState({ total: 0, last_page: 1 });
  const [resumen, setResumen] = useState<any | null>(null);
  const [alertasRop, setAlertasRop] = useState<any[]>([]);
  const [metaAlertas, setMetaAlertas] = useState({ total: 0, last_page: 1 });
  const [pedidos, setPedidos] = useState<any[]>([]);
  const [metaPedidos, setMetaPedidos] = useState({ total: 0, last_page: 1 });
  const [alerta, setAlerta] = useState<{ tipo: 'ok' | 'error'; mensaje: string } | null>(null);
  const activeAbortRef = useRef<AbortController | null>(null);

  const [busqueda, setBusqueda] = useState('');
  const [pageStock, setPageStock] = useState(1);
  const [pagePedidos, setPagePedidos] = useState(1);
  const [pageAlertas, setPageAlertas] = useState(1);

  const [modalMovimiento, setModalMovimiento] = useState(false);
  const [modalPedido, setModalPedido] = useState(false);
  const [modalBajaAlmacen, setModalBajaAlmacen] = useState<{ id: number; nombre: string } | null>(null);
  const [procesandoBaja, setProcesandoBaja] = useState(false);
  const [modalReporte, setModalReporte] = useState(false);

  const [formMov, setFormMov] = useState({
    id_almacen_libro: 1,
    tipo: 'Salida' as 'Entrada' | 'Salida',
    cantidad: 10,
    motivo: 'Entrega para inicio de ciclo académico',
  });

  const [formPed, setFormPed] = useState({
    id_almacen_libro: 1,
    cantidad: 1,
  });

  const esEstadoCerrado = (estado: string | undefined | null) => {
    const e = String(estado || '').toLowerCase();
    return ['recibido', 'recibida', 'completado', 'completada', 'cancelado', 'cancelada'].includes(e);
  };

  const obtenerOrdenActiva = (idAlmacenLibro: number) => {
    const item = inventario.find((i) => i.id_almacen_libro === idAlmacenLibro);
    if (item?.orden_activa && !esEstadoCerrado(item.orden_activa.estado_pedido)) {
      return item.orden_activa;
    }
    const ped = pedidos.find(
      (p) => Number(p.id_almacen_libro) === Number(idAlmacenLibro) && !esEstadoCerrado(p.estado_pedido)
    );
    return ped ? { id_pedido: ped.id_pedido, estado_pedido: ped.estado_pedido, cantidad_pedido: ped.cantidad_pedido } : null;
  };

  const calcularDatosReposicion = (idAlmacenLibro: number) => {
    const item = inventario.find((i) => i.id_almacen_libro === idAlmacenLibro);
    const alertaItem = alertasRop.find((a) => a.id_almacen_libro === idAlmacenLibro);
    const stockActual = Number(item?.stock_actual ?? alertaItem?.stock_actual ?? 0);
    const rop = Number(item?.punto_reorden_rop ?? alertaItem?.punto_reorden ?? 10);
    const stockMax = Number(item?.stock_maximo ?? alertaItem?.stock_maximo ?? Math.max(rop * 2, 1));
    const stockObjetivo = Math.max(stockMax, rop * 2, 1);
    const deficitReal = Number(item?.deficit_real ?? alertaItem?.deficit_real ?? Math.max(1, stockObjetivo - stockActual));
    const loteOptimoEOQ = Number(item?.lote_optimo_eoq ?? alertaItem?.lote_optimo_eoq ?? Math.max(1, Math.round(Math.sqrt(2 * Math.max(1, rop) * 12))));
    const sugerencia = Math.max(loteOptimoEOQ, deficitReal, 1);
    return { stockActual, deficitReal, loteOptimoEOQ, sugerencia };
  };

  const abrirModalReposicion = (idAlmacenLibro: number, cantidadSugerida?: number) => {
    const datos = calcularDatosReposicion(idAlmacenLibro);
    setFormPed({
      id_almacen_libro: idAlmacenLibro,
      cantidad: cantidadSugerida && cantidadSugerida > 0 ? cantidadSugerida : datos.sugerencia,
    });
    setModalPedido(true);
  };

  const mostrarMensaje = (tipo: 'ok' | 'error', mensaje: string) => {
    setAlerta({ tipo, mensaje });
    setTimeout(() => setAlerta(null), 5000);
  };

  const cargarDatosAlmacen = async (bypassCache = false, externalSignal?: AbortSignal) => {
    if (!hidratado || !autenticado || !token || !puedeOperarAlmacen) {
      setLoading(false);
      return;
    }
    let signal = externalSignal;
    if (!signal) {
      if (activeAbortRef.current) activeAbortRef.current.abort();
      const ctrl = new AbortController();
      activeAbortRef.current = ctrl;
      signal = ctrl.signal;
    }

    const paramsStock = new URLSearchParams({ page: String(pageStock) });
    if (busqueda.trim()) paramsStock.set('q', busqueda.trim());
    const urlStock = `${API_BASE}/almacen/stock?${paramsStock.toString()}`;
    const urlRop = `${API_BASE}/almacen/alertas-rop?page=${pageAlertas}`;
    const urlPedidos = `${API_BASE}/almacen/pedidos?page=${pagePedidos}`;

    const applyStock = (dataS: any) => {
      const inv = Array.isArray(dataS?.data) ? dataS.data : (dataS?.inventario || []);
      setInventario(inv);
      setMetaStock({
        total: Number(dataS?.meta?.total ?? inv.length),
        last_page: Math.max(1, Number(dataS?.meta?.last_page ?? 1)),
      });
      setResumen(dataS?.resumen || null);
      if (inv.length > 0 && formMov.id_almacen_libro === 1) {
        setFormMov((f) => ({ ...f, id_almacen_libro: inv[0].id_almacen_libro }));
        setFormPed((f) => ({ ...f, id_almacen_libro: inv[0].id_almacen_libro }));
      }
    };

    const applyRop = (dataR: any) => {
      const listaR = Array.isArray(dataR?.data) ? dataR.data : (dataR?.alertas || []);
      setAlertasRop(listaR);
      setMetaAlertas({
        total: Number(dataR?.meta?.total ?? dataR?.total_alertas ?? listaR.length),
        last_page: Math.max(1, Number(dataR?.meta?.last_page ?? 1)),
      });
    };

    const applyPedidos = (dataP: any) => {
      const listaPedidos = Array.isArray(dataP) ? dataP : (dataP?.data || []);
      setPedidos(listaPedidos);
      setMetaPedidos({
        total: Number(dataP?.meta?.total ?? listaPedidos.length),
        last_page: Math.max(1, Number(dataP?.meta?.last_page ?? 1)),
      });
    };

    const cachedStock = !bypassCache ? getCachedData<any>(urlStock) : null;
    if (cachedStock) {
      applyStock(cachedStock.data);
      const cachedRop = getCachedData<any>(urlRop);
      const cachedPed = getCachedData<any>(urlPedidos);
      if (cachedRop) applyRop(cachedRop.data);
      if (cachedPed) applyPedidos(cachedPed.data);
      setLoading(false);
    } else {
      setLoading(true);
    }

    try {
      const [dataS, dataR, dataP] = await Promise.all([
        swrFetchJson<any>(urlStock, { signal, bypassCache, onCacheHit: applyStock }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; }),
        swrFetchJson<any>(urlRop, { signal, bypassCache, onCacheHit: applyRop }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; }),
        swrFetchJson<any>(urlPedidos, { signal, bypassCache, onCacheHit: applyPedidos }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; }),
      ]);

      if (signal.aborted) return;

      if (dataS) applyStock(dataS);
      if (dataR) applyRop(dataR);
      if (dataP) applyPedidos(dataP);
    } catch (e: any) {
      if (e?.name === 'AbortError') return;
    } finally {
      if (!signal.aborted) {
        setLoading(false);
      }
    }
  };

  useEffect(() => {
    if (!hidratado || !autenticado || !token || !puedeOperarAlmacen) return;
    const ctrl = new AbortController();
    activeAbortRef.current = ctrl;
    cargarDatosAlmacen(false, ctrl.signal);
    return () => ctrl.abort();
  }, [hidratado, autenticado, token, puedeOperarAlmacen, pageStock, pageAlertas, pagePedidos, busqueda]);

  const handleRegistrarMovimiento = async (e: React.FormEvent) => {
    e.preventDefault();
    const motivoTrim = formMov.motivo.trim();
    if (motivoTrim.length < 4 || motivoTrim.length > 250) {
      mostrarMensaje('error', 'El motivo del movimiento debe tener entre 4 y 250 caracteres.');
      return;
    }
    if (formMov.cantidad < 1 || formMov.cantidad > 5000) {
      mostrarMensaje('error', 'La cantidad del movimiento debe estar entre 1 y 5000 unidades.');
      return;
    }
    try {
      const res = await fetch(`${API_BASE}/almacen/movimiento`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          id_almacen_libro: formMov.id_almacen_libro,
          tipo_movimiento: formMov.tipo,
          cantidad_movimiento: formMov.cantidad,
          motivo_movimiento: motivoTrim,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
        throw new Error((firstErr as string) || data.error || 'Error al registrar movimiento.');
      }
      mostrarMensaje('ok', data.message || 'Movimiento registrado exitosamente.');
      setModalMovimiento(false);
      invalidateCache(`${API_BASE}/almacen`);
      cargarDatosAlmacen(true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleCrearPedido = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await fetch(`${API_BASE}/almacen/pedidos`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_almacen_libro: formPed.id_almacen_libro,
          cantidad_pedido: formPed.cantidad,
        }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al emitir orden de reposición.');
      mostrarMensaje('ok', data.message || 'Orden emitida exitosamente.');
      setModalPedido(false);
      invalidateCache(`${API_BASE}/almacen`);
      cargarDatosAlmacen(true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleRecibirPedido = async (id: number) => {
    try {
      const res = await fetch(`${API_BASE}/almacen/pedidos/${id}/recibir`, {
        method: 'PUT',
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al recepcionar pedido.');
      mostrarMensaje('ok', data.message || 'Lote recepcionado.');
      invalidateCache(`${API_BASE}/almacen`);
      cargarDatosAlmacen(true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleConfirmarBajaAlmacen = async () => {
    if (!modalBajaAlmacen) return;
    try {
      setProcesandoBaja(true);
      const res = await fetch(`${API_BASE}/almacen/${modalBajaAlmacen.id}/baja-logica`, {
        method: 'PATCH',
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al dar de baja el ítem de inventario.');
      mostrarMensaje('ok', data.message || 'Ítem de inventario dado de baja.');
      setModalBajaAlmacen(null);
      invalidateCache(`${API_BASE}/almacen`);
      cargarDatosAlmacen(true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    } finally {
      setProcesandoBaja(false);
    }
  };

  useEffect(() => {
    setPageStock(1);
  }, [busqueda]);

  const totalPagesStock = Math.max(1, metaStock.last_page);
  const inventarioPaginado = inventario;

  const pedidosValidos = useMemo(() => (Array.isArray(pedidos) ? pedidos : []), [pedidos]);
  const totalPagesPedidos = Math.max(1, metaPedidos.last_page);
  const pedidosPaginados = pedidosValidos;

  const totalPagesAlertas = Math.max(1, metaAlertas.last_page);
  const alertasPaginadas = alertasRop;

  useEffect(() => {
    if (pageStock > totalPagesStock) setPageStock(totalPagesStock);
  }, [pageStock, totalPagesStock]);

  useEffect(() => {
    if (pageAlertas > totalPagesAlertas) setPageAlertas(totalPagesAlertas);
  }, [pageAlertas, totalPagesAlertas]);

  useEffect(() => {
    if (pagePedidos > totalPagesPedidos) setPagePedidos(totalPagesPedidos);
  }, [pagePedidos, totalPagesPedidos]);

  if (!puedeOperarAlmacen) {
    return (
      <div className="max-w-4xl mx-auto p-8">
        <div className="bg-[var(--bg-card)] border border-red-500/40 rounded-[3px] p-8 text-center space-y-4 shadow-xs">
          <ShieldAlert className="w-12 h-12 text-red-600 dark:text-red-400 mx-auto" />
          <h2 className="text-xl font-bold text-[var(--text-main)] font-sans">Acceso Restringido</h2>
          <p className="text-xs text-[var(--text-muted)] max-w-xl mx-auto">
            La administración de existencias de material bibliográfico corresponde al{' '}
            <strong className="text-[var(--color-accent)] font-mono">Encargado de Almacén</strong>.
            Rol actual: <span className="px-2 py-0.5 rounded bg-[var(--bg-surface)] text-[var(--color-accent)] font-mono font-bold">{rolConfig.titulo}</span>.
          </p>
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-0 lg:h-full flex flex-col lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)]">

      <div className="strip-utility-bar">
        <div className="flex items-center gap-2 min-w-0">
          <div className="flex items-center gap-1.5 px-2 py-0.5 rounded bg-[var(--military-green-subtle)] border border-[var(--border-accent)] text-[var(--military-green-primary)] dark:text-[var(--military-gold-primary)] font-mono text-xs font-bold shrink-0">
            <Package className="w-3.5 h-3.5" />
            <span>SACA / Almacén</span>
          </div>

          <div className="h-4 w-[1px] bg-[var(--border-fine)] shrink-0" />

          <div className="flex items-center gap-1 bg-[var(--bg-surface)] p-0.5 rounded border border-[var(--border-fine)] max-w-full overflow-x-auto">
            <button
              onClick={() => setTab('stock')}
              className={`px-3 py-1 rounded text-xs font-mono font-bold transition-all duration-200 ${tab === 'stock'
                ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
            >
              Inventario ({metaStock.total})
            </button>
            <button
              onClick={() => setTab('alertas')}
              className={`px-3 py-1 rounded text-xs font-mono font-bold transition-all duration-200 flex items-center gap-1.5 ${tab === 'alertas'
                ? 'bg-[#D97706] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
            >
              <span>Alertas</span>
              {metaAlertas.total > 0 && (
                <span className="px-1.5 py-0.2 rounded-full bg-red-600 text-white text-xs font-bold">
                  {metaAlertas.total}
                </span>
              )}
            </button>
            <button
              onClick={() => setTab('pedidos')}
              className={`px-3 py-1 rounded text-xs font-mono font-bold transition-all duration-200 ${tab === 'pedidos'
                ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
            >
              Órdenes ({metaPedidos.total})
            </button>
          </div>

          <div className="hidden xl:flex items-center gap-2 text-xs font-mono text-[var(--text-muted)] border-l border-[var(--border-fine)] pl-2">
            <span>Stock: <strong className="text-[var(--text-main)]">{resumen?.total_unidades || 0}</strong></span>
            <span>•</span>
            <span>Títulos: <strong className="text-[var(--text-main)]">{resumen?.total_titulos || 0}</strong></span>
            <span>•</span>
            <span className="text-amber-600 dark:text-amber-400">Reorden: <strong>{resumen?.bajo_rop || 0}</strong></span>
          </div>
        </div>

        <div className="flex items-center gap-2 shrink-0">
          {tab === 'stock' && (
            <div className="relative w-36 sm:w-52">
              <Search className="w-3.5 h-3.5 text-[var(--text-muted)] absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                type="text"
                placeholder="Buscar libro, nivel..."
                value={busqueda}
                onChange={(e) => setBusqueda(e.target.value)}
                className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded pl-8 pr-2 py-1 text-xs text-[var(--text-main)] outline-none font-sans"
              />
            </div>
          )}

          <button
            type="button"
            onClick={() => setModalReporte(true)}
            disabled={inventario.length === 0}
            className="btn btn-secondary"
            style={{ padding: '0.2rem 0.6rem', fontSize: '0.72rem', height: '28px', color: 'var(--military-gold-primary)' }}
            title="Generar Reporte de Inventario, Stock Crítico y Reposición"
          >
            <Printer className="w-3 h-3" />
            <span className="hidden sm:inline">Inventario PDF</span>
          </button>

          <button
            onClick={() => setModalMovimiento(true)}
            className="btn btn-primary"
            style={{ padding: '0.2rem 0.65rem', fontSize: '0.72rem', height: '28px' }}
          >
            <ArrowUpDown className="w-3 h-3" />
            <span className="hidden sm:inline">Entrada / Salida</span>
          </button>

          <button
            onClick={() => cargarDatosAlmacen(true)}
            disabled={loading}
            className="btn btn-secondary"
            style={{ padding: '0.2rem 0.5rem', fontSize: '0.72rem', height: '28px' }}
            title="Sincronizar Stock"
          >
            <RefreshCw className={`w-3 h-3 ${loading ? 'animate-spin' : ''}`} />
          </button>
        </div>
      </div>

      {alerta && (
        <div
          className={`flex items-center gap-2 px-3 py-1.5 rounded mb-2 text-xs font-semibold shrink-0 border ${alerta.tipo === 'ok'
            ? 'bg-emerald-950/20 border-emerald-500/40 text-emerald-600 dark:text-emerald-400'
            : 'bg-red-950/20 border-red-500/40 text-red-600 dark:text-red-400'
            }`}
        >
          {alerta.tipo === 'ok' ? <CheckCircle2 className="w-3.5 h-3.5 shrink-0" /> : <AlertTriangle className="w-3.5 h-3.5 shrink-0" />}
          <span>{alerta.mensaje}</span>
        </div>
      )}

      <div ref={containerRef} className="workspace-main-panel lg:flex-1 min-h-0 flex flex-col lg:overflow-hidden m-1 sm:m-2 border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)]">
        {tab === 'stock' && (
          <div key="stock" className="flex-1 flex flex-col min-h-0 lg:overflow-hidden">
            <div className="workspace-table-container flex-1 min-h-0 overflow-x-auto lg:overflow-y-hidden flex flex-col justify-between">
              <table className="compact-table min-w-[640px]">
                <thead>
                  <tr>
                    <th>Título / Texto Guía</th>
                    <th>Idioma & Nivel</th>
                    <th className="text-center">Stock Físico</th>
                    <th className="text-center">Umbral</th>
                    <th className="text-center">Mínimo</th>
                    <th className="text-center">Estado</th>
                    <th className="text-right">Acción</th>
                  </tr>
                </thead>
                <tbody className={`overflow-hidden ${!loading ? 'animate-panel-fade' : ''}`}>
                  {loading && inventario.length === 0 ? (
                    <TableSkeletonRows rows={pageSize} columns={7} rowHeight={56} />
                  ) : (
                    inventarioPaginado.map((item) => (
                      <tr key={item.id_almacen_libro} className="row-2line min-h-[56px] h-[56px]">
                        <td>
                          <div className="font-bold text-[var(--text-main)] truncate max-w-[280px] leading-tight">
                            {item.libro}
                          </div>
                          <span className="text-xs text-[var(--text-muted)] font-mono block leading-tight mt-0.5">
                            ID: #{item.id_almacen_libro}
                          </span>
                        </td>
                        <td>
                          <div className="font-semibold text-xs text-[var(--text-main)] truncate max-w-[200px] leading-tight">{item.idioma}</div>
                          <p className="text-xs text-[var(--text-muted)] font-mono truncate max-w-[200px] leading-tight mt-0.5">{item.nivel} • {item.programa}</p>
                        </td>
                        <td className="text-center font-mono text-xs font-black text-[var(--text-main)] tabular-nums whitespace-nowrap">
                          {item.stock_actual} unids.
                        </td>
                        <td className="text-center font-mono text-xs text-amber-600 dark:text-amber-400 font-bold tabular-nums whitespace-nowrap">
                          {item.punto_reorden_rop} unids.
                        </td>
                        <td className="text-center font-mono text-xs text-[var(--text-muted)] tabular-nums whitespace-nowrap">
                          {item.stock_minimo} unids.
                        </td>
                        <td className="text-center whitespace-nowrap">
                          {item.alerta_critica ? (
                            <span className="px-1.5 py-0.5 rounded text-xs font-mono font-bold bg-red-950/30 text-red-500 border border-red-500/30">
                              CRÍTICO
                            </span>
                          ) : item.requiere_reposicion ? (
                            <span className="px-1.5 py-0.5 rounded text-xs font-mono font-bold bg-amber-950/30 text-amber-500 border border-amber-500/30">
                              POR REPONER
                            </span>
                          ) : (
                            <span className="px-1.5 py-0.5 rounded text-xs font-mono font-bold bg-emerald-950/30 text-emerald-500 border border-emerald-500/30">
                              ÓPTIMO
                            </span>
                          )}
                        </td>
                        <td className="text-right whitespace-nowrap">
                          <div className="inline-flex items-center justify-end gap-1.5">
                            {(() => {
                              const ordenActiva = obtenerOrdenActiva(item.id_almacen_libro);
                              if (ordenActiva) {
                                return (
                                  <span
                                    className="px-1.5 py-0.5 rounded-[2px] bg-amber-500/15 border border-amber-500/40 text-amber-700 dark:text-amber-300 font-mono text-xs font-bold"
                                    title={`Orden #${ordenActiva.id_pedido} (${ordenActiva.estado_pedido}) por ${ordenActiva.cantidad_pedido} unids.`}
                                  >
                                    Orden Activa (#{ordenActiva.id_pedido})
                                  </span>
                                );
                              }
                              if (item.requiere_reposicion) {
                                return (
                                  <button
                                    onClick={() => abrirModalReposicion(item.id_almacen_libro, item.sugerencia_pedido)}
                                    className="btn btn-secondary text-xs font-mono font-bold py-1 px-2"
                                  >
                                    + Reposición
                                  </button>
                                );
                              }
                              return <span className="text-xs font-mono text-[var(--text-muted)]">Normal</span>;
                            })()}
                            <button
                              type="button"
                              onClick={() => setModalBajaAlmacen({ id: item.id_almacen_libro, nombre: item.libro })}
                              className="p-1 rounded text-[var(--text-muted)] hover:text-amber-500 hover:bg-amber-500/10 transition"
                              title="Dar de baja del inventario activo"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))
                  )}
                  {inventarioPaginado.length === 0 && !loading && (
                    <tr data-empty-row="true">
                      <td colSpan={7} className="p-8 text-center text-[var(--text-muted)]">
                        No se encontraron libros en inventario.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            <div className="tactical-pagination">
              <div className="flex items-center gap-2">
                <span className="font-bold text-[var(--military-gold-primary)] font-mono">TOTAL:</span>
                <span className="font-mono text-xs">{metaStock.total} TÍTULOS EN DEPÓSITO</span>
              </div>

              <div className="flex items-center gap-1">
                <button
                  onClick={() => setPageStock((p) => Math.max(1, p - 1))}
                  disabled={pageStock <= 1}
                  className="btn btn-secondary text-xs px-2 py-0.5"
                >
                  <ChevronLeft className="w-3 h-3" />
                  <span className="hidden sm:inline">Anterior</span>
                </button>
                <span className="px-2 font-mono text-xs font-bold text-[var(--text-main)]">
                  {pageStock} / {totalPagesStock}
                </span>
                <button
                  onClick={() => setPageStock((p) => Math.min(totalPagesStock, p + 1))}
                  disabled={pageStock >= totalPagesStock}
                  className="btn btn-secondary text-xs px-2 py-0.5"
                >
                  <span className="hidden sm:inline">Siguiente</span>
                  <ChevronRight className="w-3 h-3" />
                </button>
              </div>
            </div>
          </div>
        )}

        {tab === 'alertas' && (
          <div key="alertas" className="flex-1 flex flex-col min-h-0 lg:overflow-hidden">
            <div className="workspace-table-container flex-1 min-h-0 overflow-x-auto lg:overflow-y-hidden flex flex-col justify-between">
              <table className="compact-table min-w-[620px]">
                <thead>
                  <tr>
                    <th>Texto Guía</th>
                    <th>Idioma</th>
                    <th className="text-center">Stock Actual</th>
                    <th className="text-center">Umbral</th>
                    <th className="text-center">Déficit</th>
                    <th className="text-center">Sugerencia Compra</th>
                    <th className="text-right">Acción</th>
                  </tr>
                </thead>
                <tbody className={`overflow-hidden ${!loading ? 'animate-panel-fade' : ''}`}>
                  {loading && alertasRop.length === 0 ? (
                    <TableSkeletonRows rows={pageSize} columns={7} rowHeight={44} />
                  ) : (
                    alertasPaginadas.map((a) => (
                      <tr key={a.id_almacen_libro} className="row-1line min-h-[44px] h-[44px]">
                        <td className="font-bold text-[var(--text-main)] truncate max-w-[260px]">{a.libro}</td>
                        <td className="text-xs text-[var(--text-muted)] font-mono whitespace-nowrap">{a.idioma}</td>
                        <td className="text-center font-mono font-bold text-red-500 whitespace-nowrap">{a.stock_actual}</td>
                        <td className="text-center font-mono text-amber-500 whitespace-nowrap">{a.punto_reorden}</td>
                        <td className="text-center font-mono text-[var(--text-main)] whitespace-nowrap">{a.deficit_unidades} unids.</td>
                        <td className="text-center font-mono font-bold text-[var(--color-accent)] whitespace-nowrap">{a.sugerencia_pedido} unids.</td>
                        <td className="text-right whitespace-nowrap">
                          {(() => {
                            const ordenActiva = obtenerOrdenActiva(a.id_almacen_libro);
                            if (ordenActiva) {
                              return (
                                <span
                                  className="px-2 py-0.5 rounded-[2px] bg-amber-500/15 border border-amber-500/40 text-amber-700 dark:text-amber-300 font-mono text-xs font-bold"
                                  title={`Debe recibirse o cerrarse la orden #${ordenActiva.id_pedido} antes de emitir otra`}
                                >
                                  Orden Activa (#{ordenActiva.id_pedido})
                                </span>
                              );
                            }
                            return (
                              <button
                                onClick={() => abrirModalReposicion(a.id_almacen_libro, a.sugerencia_pedido)}
                                className="btn btn-primary text-xs font-bold py-1 px-2.5"
                              >
                                Emitir Orden
                              </button>
                            );
                          })()}
                        </td>
                      </tr>
                    ))
                  )}
                  {alertasRop.length === 0 && !loading && (
                    <tr data-empty-row="true">
                      <td colSpan={7} className="p-8 text-center text-[var(--text-muted)]">
                        Todos los títulos se encuentran con existencias suficientes.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            <div className="tactical-pagination">
              <span className="font-mono text-xs">{metaAlertas.total} ALERTAS ACTIVAS</span>
              <div className="flex items-center gap-1">
                <button
                  onClick={() => setPageAlertas((p) => Math.max(1, p - 1))}
                  disabled={pageAlertas <= 1}
                  className="btn btn-secondary text-xs px-2 py-0.5"
                >
                  <ChevronLeft className="w-3 h-3" />
                </button>
                <span className="px-2 font-mono text-xs font-bold">{pageAlertas} / {totalPagesAlertas}</span>
                <button
                  onClick={() => setPageAlertas((p) => Math.min(totalPagesAlertas, p + 1))}
                  disabled={pageAlertas >= totalPagesAlertas}
                  className="btn btn-secondary text-xs px-2 py-0.5"
                >
                  <ChevronRight className="w-3 h-3" />
                </button>
              </div>
            </div>
          </div>
        )}

        {tab === 'pedidos' && (
          <div key="pedidos" className="flex-1 flex flex-col min-h-0 lg:overflow-hidden">
            <div className="workspace-table-container flex-1 min-h-0 overflow-x-auto lg:overflow-y-hidden flex flex-col justify-between">
              <table className="compact-table min-w-[580px]">
                <thead>
                  <tr>
                    <th>ID Orden</th>
                    <th>Texto Solicitado</th>
                    <th className="text-center">Cantidad</th>
                    <th>Fecha</th>
                    <th className="text-center">Estado</th>
                    <th className="text-right">Acción</th>
                  </tr>
                </thead>
                <tbody className={`overflow-hidden ${!loading ? 'animate-panel-fade' : ''}`}>
                  {loading && pedidosValidos.length === 0 ? (
                    <TableSkeletonRows rows={pageSize} columns={6} rowHeight={44} />
                  ) : (
                    pedidosPaginados.map((p) => (
                      <tr key={p.id_pedido} className="row-1line min-h-[44px] h-[44px]">
                        <td className="font-mono font-bold text-[var(--color-accent)] whitespace-nowrap">#{p.id_pedido}</td>
                        <td className="font-semibold text-[var(--text-main)] truncate max-w-[280px]">
                          {p.almacen_libro?.libro?.nombre_libro || `Libro N° ${p.id_almacen_libro}`}
                        </td>
                        <td className="text-center font-mono font-bold text-[var(--text-main)] whitespace-nowrap">{p.cantidad_pedido} unids.</td>
                        <td className="font-mono text-xs text-[var(--text-muted)] whitespace-nowrap">{p.fecha_pedido}</td>
                        <td className="text-center whitespace-nowrap">
                          <span className={`px-2 py-0.5 rounded text-xs font-mono font-bold ${p.estado_pedido === 'Recibido'
                            ? 'bg-emerald-950/30 text-emerald-500 border border-emerald-500/30'
                            : 'bg-amber-950/30 text-amber-500 border border-amber-500/30'
                            }`}>
                            {p.estado_pedido}
                          </span>
                        </td>
                        <td className="text-right whitespace-nowrap">
                          {p.estado_pedido === 'Pendiente' && (
                            <button
                              onClick={() => handleRecibirPedido(p.id_pedido)}
                              className="btn btn-primary text-xs font-bold py-1 px-2.5"
                            >
                              Confirmar Ingreso
                            </button>
                          )}
                        </td>
                      </tr>
                    ))
                  )}
                  {pedidosValidos.length === 0 && !loading && (
                    <tr data-empty-row="true">
                      <td colSpan={6} className="p-8 text-center text-[var(--text-muted)]">
                        No se han registrado órdenes de reposición.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            <div className="tactical-pagination">
              <span className="font-mono text-xs">{metaPedidos.total} ÓRDENES REGISTRADAS</span>
              <div className="flex items-center gap-1">
                <button
                  onClick={() => setPagePedidos((p) => Math.max(1, p - 1))}
                  disabled={pagePedidos <= 1}
                  className="btn btn-secondary text-xs px-2 py-0.5"
                >
                  <ChevronLeft className="w-3 h-3" />
                </button>
                <span className="px-2 font-mono text-xs font-bold">{pagePedidos} / {totalPagesPedidos}</span>
                <button
                  onClick={() => setPagePedidos((p) => Math.min(totalPagesPedidos, p + 1))}
                  disabled={pagePedidos >= totalPagesPedidos}
                  className="btn btn-secondary text-xs px-2 py-0.5"
                >
                  <ChevronRight className="w-3 h-3" />
                </button>
              </div>
            </div>
          </div>
        )}
      </div>

      {modalMovimiento && (
        <div className="fixed inset-0 bg-black/70 backdrop-blur-xs z-50 flex items-center justify-center p-4">
          <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[3px] w-full max-w-md p-5 space-y-3 shadow-xl">
            <div className="flex items-center justify-between border-b border-[var(--border-fine)] pb-2.5">
              <h3 className="text-sm font-bold text-[var(--text-main)] font-sans">
                Registrar Movimiento de Depósito
              </h3>
              <button onClick={() => setModalMovimiento(false)} className="text-[var(--text-muted)] hover:text-[var(--text-main)]">
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleRegistrarMovimiento} className="space-y-3 text-xs">
              <div>
                <label className="text-[var(--text-muted)] block mb-1 font-mono text-xs">Texto Guía</label>
                <select
                  value={formMov.id_almacen_libro}
                  onChange={(e) => setFormMov({ ...formMov, id_almacen_libro: parseInt(e.target.value) || 1 })}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)] font-mono"
                >
                  {inventario.map((i) => (
                    <option key={i.id_almacen_libro} value={i.id_almacen_libro}>
                      {i.libro} ({i.idioma}) — Existencias: {i.stock_actual}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="text-[var(--text-muted)] block mb-1 font-mono text-xs">Tipo de Operación</label>
                <div className="grid grid-cols-2 gap-2">
                  <button
                    type="button"
                    onClick={() => setFormMov({ ...formMov, tipo: 'Salida' })}
                    className={`py-1.5 rounded font-bold border text-center transition font-mono text-xs ${formMov.tipo === 'Salida'
                      ? 'bg-red-600 text-white border-red-500'
                      : 'bg-[var(--bg-surface)] text-[var(--text-muted)] border-[var(--border-fine)]'
                      }`}
                  >
                    Salida (Entrega)
                  </button>
                  <button
                    type="button"
                    onClick={() => setFormMov({ ...formMov, tipo: 'Entrada' })}
                    className={`py-1.5 rounded font-bold border text-center transition font-mono text-xs ${formMov.tipo === 'Entrada'
                      ? 'bg-emerald-600 text-white border-emerald-500'
                      : 'bg-[var(--bg-surface)] text-[var(--text-muted)] border-[var(--border-fine)]'
                      }`}
                  >
                    Entrada (Ingreso)
                  </button>
                </div>
              </div>

              <div>
                <label className="text-[var(--text-muted)] block mb-1 font-mono text-xs">Cantidad de Ejemplares</label>
                <input
                  type="number"
                  min="1"
                  max="1000"
                  value={formMov.cantidad}
                  onChange={(e) => setFormMov({ ...formMov, cantidad: parseInt(e.target.value) || 1 })}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)] font-mono font-bold"
                  required
                />
              </div>

              <div>
                <label className="text-[var(--text-muted)] block mb-1 font-mono text-xs">Motivo / Justificación (4-250 car.)</label>
                <input
                  type="text"
                  minLength={4}
                  maxLength={250}
                  placeholder="Ej: Asignación a paralelo académico"
                  value={formMov.motivo}
                  onChange={(e) => setFormMov({ ...formMov, motivo: e.target.value })}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)]"
                  required
                />
              </div>

              <div className="flex items-center justify-end gap-2 pt-2.5 border-t border-[var(--border-fine)]">
                <button
                  type="button"
                  onClick={() => setModalMovimiento(false)}
                  className="btn btn-secondary text-xs px-3 py-1"
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  className="btn btn-primary text-xs font-bold px-4 py-1"
                >
                  Registrar Movimiento
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {modalPedido && (
        <div className="fixed inset-0 bg-black/70 backdrop-blur-xs z-50 flex items-center justify-center p-4">
          <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[3px] w-full max-w-md p-5 space-y-3 shadow-xl">
            <div className="flex items-center justify-between border-b border-[var(--border-fine)] pb-2.5">
              <h3 className="text-sm font-bold text-[var(--text-main)] font-sans">
                Solicitud de Reposición Bibliográfica
              </h3>
              <button onClick={() => setModalPedido(false)} className="text-[var(--text-muted)] hover:text-[var(--text-main)]">
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleCrearPedido} className="space-y-3 text-xs">
              <div>
                <label className="text-[var(--text-muted)] block mb-1 font-mono text-xs">Texto a Solicitar</label>
                <select
                  value={formPed.id_almacen_libro}
                  onChange={(e) => {
                    const idLib = parseInt(e.target.value, 10) || 1;
                    const datos = calcularDatosReposicion(idLib);
                    setFormPed({ id_almacen_libro: idLib, cantidad: datos.sugerencia });
                  }}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)] font-mono"
                >
                  {inventario.map((i) => {
                    const ord = obtenerOrdenActiva(i.id_almacen_libro);
                    return (
                      <option key={i.id_almacen_libro} value={i.id_almacen_libro}>
                        {i.libro} — Stock: {i.stock_actual}{ord ? ` [Orden Activa #${ord.id_pedido}]` : ''}
                      </option>
                    );
                  })}
                </select>
              </div>

              {(() => {
                const ordenModal = obtenerOrdenActiva(formPed.id_almacen_libro);
                const datosModal = calcularDatosReposicion(formPed.id_almacen_libro);
                return (
                  <>
                    {ordenModal && (
                      <div className="p-2.5 rounded-[3px] bg-amber-500/10 border border-amber-500/40 text-amber-700 dark:text-amber-300 text-xs font-mono">
                        Ya existe una <strong>Orden Activa (#{ordenModal.id_pedido} - {ordenModal.estado_pedido})</strong> para este producto. Debe recibirse o cerrarse antes de emitir otra.
                      </div>
                    )}

                    <div>
                      <label className="text-[var(--text-muted)] block mb-1 font-mono text-xs">Cantidad Requerida</label>
                      <input
                        type="number"
                        min={1}
                        max={5000}
                        step={1}
                        value={formPed.cantidad}
                        onChange={(e) => setFormPed({ ...formPed, cantidad: Math.max(1, parseInt(e.target.value, 10) || 1) })}
                        disabled={Boolean(ordenModal)}
                        className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)] font-mono font-bold disabled:opacity-50"
                        required
                      />
                      <p className="mt-1.5 text-xs font-mono text-[var(--text-muted)]">
                        Stock actual: <strong className="text-[var(--text-main)]">{datosModal.stockActual}</strong> | Déficit real estimado: <strong className="text-amber-500">{datosModal.deficitReal}</strong> | Sugerencia EOQ: <strong className="text-emerald-500">{datosModal.loteOptimoEOQ}</strong>
                      </p>
                    </div>

                    <div className="flex items-center justify-end gap-2 pt-2.5 border-t border-[var(--border-fine)]">
                      <button
                        type="button"
                        onClick={() => setModalPedido(false)}
                        className="btn btn-secondary text-xs px-3 py-1"
                      >
                        Cancelar
                      </button>
                      <button
                        type="submit"
                        disabled={Boolean(ordenModal)}
                        className="btn btn-primary text-xs font-bold px-4 py-1 disabled:opacity-40 disabled:cursor-not-allowed"
                      >
                        Emitir Orden
                      </button>
                    </div>
                  </>
                );
              })()}
            </form>
          </div>
        </div>
      )}
      <ConfirmBajaModal
        open={Boolean(modalBajaAlmacen)}
        onClose={() => setModalBajaAlmacen(null)}
        onConfirm={handleConfirmarBajaAlmacen}
        titulo="Baja Lógica de Inventario"
        nombreRegistro={modalBajaAlmacen?.nombre || ''}
        descripcion="El libro dejará de mostrarse en el inventario operativo y alertas ROP. Puede reactivarse en cualquier momento desde /logs."
        loading={procesandoBaja}
        labelBoton="Ejecutar Baja"
      />

      <InstitutionalReportModal
        isOpen={modalReporte}
        onClose={() => setModalReporte(false)}
        title="REPORTE DE INVENTARIO ACTUAL, STOCK CRÍTICO Y REPOSICIÓN"
        subtitle="Control Logístico de Libros y Material Bibliográfico · SACA - EIE"
        codigoDoc={`INV-ALM-${new Date().toISOString().slice(0, 10)}`}
        usuarioEmisor={rolConfig.titulo}
        csvFilename={`inventario_almacen_${new Date().toISOString().slice(0, 10)}.csv`}
        resumen={[
          { label: 'Títulos Activos', valor: resumen?.total_titulos ?? inventario.length },
          { label: 'Unidades en Stock', valor: resumen?.total_unidades ?? inventario.reduce((a, b) => a + (b.stock_actual || 0), 0), highlight: 'emerald' },
          { label: 'Alertas Bajo ROP', valor: resumen?.bajo_rop ?? alertasRop.length, highlight: 'amber' },
          { label: 'Órdenes Pendientes', valor: pedidos.filter((p) => p.estado_pedido === 'Pendiente').length, highlight: 'red' },
        ]}
        columns={[
          { key: 'nro', label: '#', align: 'center', render: (_r, i) => i + 1, csvValue: (_r, i) => i + 1 },
          { key: 'libro', label: 'Texto / Libro' },
          {
            key: 'idioma_nivel',
            label: 'Idioma y Nivel',
            render: (r) => `${r.idioma || '-'} · ${r.nivel || '-'}`,
            csvValue: (r) => `${r.idioma || '-'} - ${r.nivel || '-'}`,
          },
          { key: 'stock_actual', label: 'Stock Actual', align: 'center', render: (r) => <strong>{r.stock_actual}</strong> },
          { key: 'punto_reorden_rop', label: 'ROP', align: 'center' },
          { key: 'stock_minimo', label: 'Mín.', align: 'center' },
          { key: 'stock_maximo', label: 'Máx.', align: 'center' },
          {
            key: 'estado_stock',
            label: 'Estado Logístico',
            align: 'center',
            render: (r) =>
              r.alerta_critica ? (
                <span className="font-bold text-red-700">CRÍTICO</span>
              ) : r.requiere_reposicion ? (
                <span className="font-bold text-amber-700 dark:text-amber-300">BAJO </span>
              ) : (
                <span className="font-bold text-emerald-700">ÓPTIMO</span>
              ),
            csvValue: (r) => (r.alerta_critica ? 'CRÍTICO' : r.requiere_reposicion ? 'BAJO ROP' : 'ÓPTIMO'),
          },
        ]}
        rows={inventario}
      />
    </div>
  );
}
