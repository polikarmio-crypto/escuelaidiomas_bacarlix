'use client';

import React, { useState, useEffect, useMemo, useRef } from 'react';
import {
  Landmark,
  Ticket,
  CheckCircle2,
  AlertTriangle,
  CreditCard,
  Users,
  RefreshCw,
  X,
  ShieldAlert,
  UserCheck,
  Search,
  FileText,
  DollarSign,
  Printer,
  ChevronLeft,
  ChevronRight,
  Clock,
  ArrowRight,
  ShieldCheck,
  Building,
  Check
} from 'lucide-react';
import { useAuthRole } from '@/context/SesionContext';
import { swrFetchJson, getCachedData, invalidateCache } from '@/utils/swrCache';
import { TableSkeletonRows } from '@/components/workspace/VistaDividida';
import InstitutionalReportModal from '@/components/workspace/ModalReporte';

const API_BASE = process.env.NEXT_PUBLIC_API_URL || '/api/v1';

const esBecaExentaPago = (p: any): boolean =>
  Boolean(p?.es_beca_exenta) ||
  Number(p?.monto_pago ?? 0) <= 0 ||
  String(p?.estado_pago || '').toUpperCase().includes('EXENTO') ||
  String(p?.metodo_pago || '').toUpperCase().includes('BECA');

const formatearMontoPago = (p: any): string =>
  p?.monto_formateado ||
  (esBecaExentaPago(p)
    ? 'Bs. 0.00 (Beca 100% Exenta)'
    : `Bs. ${Number(p?.monto_pago ?? 0).toFixed(2)}`);

export default function CajasPage() {
  const { esCajero, esEstudiante, esAdmin, esJefeAcademico, hidratado, autenticado, token, usuario, rolConfig } = useAuthRole();
  const puedeOperarCaja = esCajero || esAdmin || esJefeAcademico;

  const [activeTab, setActiveTab] = useState<'ventanilla' | 'cobro' | 'historial' | 'arqueo'>('ventanilla');

  const [loading, setLoading] = useState(true);
  const [cajas, setCajas] = useState<any[]>([]);
  const [colaEspera, setColaEspera] = useState<any[]>([]);
  const [metricas, setMetricas] = useState<any | null>(null);
  const [pagos, setPagos] = useState<any[]>([]);
  const [alerta, setAlerta] = useState<{ tipo: 'ok' | 'error'; mensaje: string } | null>(null);
  const activeAbortRef = useRef<AbortController | null>(null);

  const [cajaActivaId, setCajaActivaId] = useState<number>(1);
  const [filtrarPorVentanilla, setFiltrarPorVentanilla] = useState<boolean>(true);
  const [turnoEnAtencion, setTurnoEnAtencion] = useState<any | null>(null);
  const [miFicha, setMiFicha] = useState<any | null>(null);
  const [tipoTramiteFicha, setTipoTramiteFicha] = useState<'regular' | 'libros'>('regular');
  const [reporteModo, setReporteModo] = useState<null | 'arqueo' | 'recibo'>(null);
  const [reciboSeleccionado, setReciboSeleccionado] = useState<any | null>(null);

  const [modalPago, setModalPago] = useState(false);
  const [formPago, setFormPago] = useState({
    id_tipo_pago: 2,
    monto: 150,
    concepto: 'Matrícula Regular Civil',
    metodo: 'Efectivo',
  });

  const [cobroDirectoEstudiante, setCobroDirectoEstudiante] = useState('');
  const [idEstudianteCobroDirecto, setIdEstudianteCobroDirecto] = useState<number | null>(null);
  const [estudiantesSugerencias, setEstudiantesSugerencias] = useState<any[]>([]);
  const [buscandoEstudiantes, setBuscandoEstudiantes] = useState(false);
  const [formDirecto, setFormDirecto] = useState({
    id_tipo_pago: 2,
    monto: 150,
    concepto: 'Matrícula Regular Civil',
    metodo: 'Efectivo',
    observacion: '',
  });

  const [busquedaHistorial, setBusquedaHistorial] = useState('');
  const [pageHistorial, setPageHistorial] = useState(1);
  const pageSizeHistorial = 10;
  const [metaHistorial, setMetaHistorial] = useState({ total: 0, last_page: 1, from: 0, to: 0 });
  const [resumenFinanciero, setResumenFinanciero] = useState<{
    total_recaudado_bs: number;
    total_transacciones: number;
    total_becas_exentas: number;
    por_concepto: Array<{ concepto_pago: string; cantidad: number; total: number }>;
    por_caja: Array<{ nombre_caja: string; cantidad: number; total: number }>;
  }>({
    total_recaudado_bs: 0,
    total_transacciones: 0,
    total_becas_exentas: 0,
    por_concepto: [],
    por_caja: [],
  });

  const [comprobanteEmitido, setComprobanteEmitido] = useState<any | null>(null);

  const [arqueoConfirmado, setArqueoConfirmado] = useState<any | null>(null);

  const mostrarMensaje = (tipo: 'ok' | 'error', mensaje: string) => {
    setAlerta({ tipo, mensaje });
    setTimeout(() => setAlerta(null), 5000);
  };

  const cargarDatosCaja = async (
    cajaIdOverride?: number,
    forzarTodas?: boolean,
    bypassCache = false,
    externalSignal?: AbortSignal
  ) => {
    if (!hidratado || !autenticado || !token) return;
    let signal = externalSignal;
    if (!signal) {
      if (activeAbortRef.current) activeAbortRef.current.abort();
      const ctrl = new AbortController();
      activeAbortRef.current = ctrl;
      signal = ctrl.signal;
    }

    const activeCaja = cajaIdOverride !== undefined ? cajaIdOverride : cajaActivaId;
    const usarFiltro = forzarTodas !== undefined ? !forzarTodas : filtrarPorVentanilla;
    const urlCajas = `${API_BASE}/cajas`;
    const urlCola = (puedeOperarCaja && usarFiltro && activeCaja)
      ? `${API_BASE}/cajas/cola-espera?id_caja=${activeCaja}`
      : `${API_BASE}/cajas/cola-espera`;
    const urlMetricas = `${API_BASE}/cajas/metricas`;
    const paramsPagos = new URLSearchParams({ page: String(pageHistorial) });
    if (busquedaHistorial.trim()) {
      paramsPagos.set('q', busquedaHistorial.trim());
    }
    const urlPagos = `${API_BASE}/cajas/pagos?${paramsPagos.toString()}`;

    const applyCajas = (dataC: any) => {
      const lista = Array.isArray(dataC) ? dataC : (dataC?.data || []);
      setCajas(lista);
      if (lista.length > 0 && !cajaActivaId) {
        setCajaActivaId(lista[0].id_caja);
      }
    };
    const applyPagos = (dataP: any) => {
      const listaP = Array.isArray(dataP) ? dataP : (dataP?.data || []);
      setPagos(listaP);
      if (dataP?.meta) {
        setMetaHistorial({
          total: Number(dataP.meta.total ?? listaP.length),
          last_page: Math.max(1, Number(dataP.meta.last_page ?? 1)),
          from: Number(dataP.meta.from ?? 0),
          to: Number(dataP.meta.to ?? 0),
        });
      }
      if (dataP?.resumen_financiero) {
        setResumenFinanciero({
          total_recaudado_bs: Number(dataP.resumen_financiero.total_recaudado_bs ?? 0),
          total_transacciones: Number(dataP.resumen_financiero.total_transacciones ?? 0),
          total_becas_exentas: Number(dataP.resumen_financiero.total_becas_exentas ?? 0),
          por_concepto: Array.isArray(dataP.resumen_financiero.por_concepto) ? dataP.resumen_financiero.por_concepto : [],
          por_caja: Array.isArray(dataP.resumen_financiero.por_caja) ? dataP.resumen_financiero.por_caja : [],
        });
      }
    };

    const cachedCajas = (!bypassCache && puedeOperarCaja) ? getCachedData<any>(urlCajas) : null;
    const cachedPagos = (!bypassCache && puedeOperarCaja) ? getCachedData<any>(urlPagos) : null;
    const cachedCola = !bypassCache ? getCachedData<any>(urlCola) : null;
    const cachedMetricas = !bypassCache ? getCachedData<any>(urlMetricas) : null;
    if (cachedCajas || cachedPagos || cachedCola || cachedMetricas) {
      if (cachedCajas) applyCajas(cachedCajas.data);
      if (cachedPagos) applyPagos(cachedPagos.data);
      if (cachedCola) setColaEspera(cachedCola.data?.cola_espera || cachedCola.data?.cola_atencion || []);
      if (cachedMetricas) setMetricas(cachedMetricas.data);
      setLoading(false);
    } else {
      setLoading(true);
    }

    try {
      const [dataC, dataQ, dataM, dataP] = await Promise.all([
        puedeOperarCaja
          ? swrFetchJson<any>(urlCajas, { signal, bypassCache, onCacheHit: applyCajas }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; })
          : Promise.resolve(null),
        (puedeOperarCaja || esEstudiante)
          ? swrFetchJson<any>(urlCola, { signal, bypassCache, onCacheHit: (d) => setColaEspera(d?.cola_espera || d?.cola_atencion || []) }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; })
          : Promise.resolve(null),
        (puedeOperarCaja || esEstudiante)
          ? swrFetchJson<any>(urlMetricas, { signal, bypassCache, onCacheHit: (d) => setMetricas(d) }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; })
          : Promise.resolve(null),
        puedeOperarCaja
          ? swrFetchJson<any>(urlPagos, { signal, bypassCache, onCacheHit: applyPagos }).catch((e) => { if (e?.name === 'AbortError') throw e; return null; })
          : Promise.resolve(null),
      ]);

      if (signal.aborted) return;
      if (dataC) applyCajas(dataC);
      if (dataQ) setColaEspera(dataQ.cola_espera || dataQ.cola_atencion || []);
      if (dataM) setMetricas(dataM);
      if (dataP) applyPagos(dataP);
    } catch (e: any) {
      if (e?.name === 'AbortError') return;
    } finally {
      if (!signal.aborted) {
        setLoading(false);
      }
    }
  };

  useEffect(() => {
    if (!hidratado || !autenticado || !token || (!puedeOperarCaja && !esEstudiante)) return;
    const ctrl = new AbortController();
    activeAbortRef.current = ctrl;
    cargarDatosCaja(undefined, undefined, false, ctrl.signal);
    const interval = setInterval(() => {
      const pollCtrl = new AbortController();
      cargarDatosCaja(undefined, undefined, true, pollCtrl.signal);
    }, 15000);
    return () => {
      ctrl.abort();
      clearInterval(interval);
    };
  }, [hidratado, autenticado, token, puedeOperarCaja, esEstudiante, cajaActivaId, filtrarPorVentanilla, pageHistorial, busquedaHistorial]);

  useEffect(() => {
    if (!hidratado || !autenticado || !token || !puedeOperarCaja) {
      setEstudiantesSugerencias([]);
      return;
    }
    const q = cobroDirectoEstudiante.trim();
    if (q.length < 2) {
      setEstudiantesSugerencias([]);
      return;
    }
    const ctrl = new AbortController();
    const timer = setTimeout(async () => {
      setBuscandoEstudiantes(true);
      try {
        const res = await fetch(`${API_BASE}/estudiantes?q=${encodeURIComponent(q)}&page=1`, { signal: ctrl.signal });
        if (res.ok) {
          const json = await res.json();
          if (!ctrl.signal.aborted) {
            setEstudiantesSugerencias(json.data || (Array.isArray(json) ? json : []));
          }
        }
      } catch (e: any) {
        if (e?.name === 'AbortError') return;
      } finally {
        if (!ctrl.signal.aborted) {
          setBuscandoEstudiantes(false);
        }
      }
    }, 250);
    return () => {
      ctrl.abort();
      clearTimeout(timer);
    };
  }, [cobroDirectoEstudiante]);

  const handleSolicitarFicha = async () => {
    try {
      const idEst = usuario?.id_estudiante;
      if (!idEst) {
        throw new Error('Su usuario no tiene un expediente de estudiante vinculado para emitir ficha.');
      }
      const res = await fetch(`${API_BASE}/cajas/ficha`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_estudiante: idEst,
          tipo_tramite: tipoTramiteFicha,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.error || data.message || 'No fue posible emitir el turno en este momento.');
      }

      const fichaObj = data.data || {
        numero_ficha: data.numero_ficha,
        estado_ficha: 'En espera',
        hora_llegada_ficha: new Date().toISOString(),
        id_caja: tipoTramiteFicha === 'libros' ? 3 : 1,
      };

      setMiFicha(fichaObj);
      const ventanillaNombre = fichaObj.caja?.nombre_caja || (fichaObj.id_caja === 3 ? 'Ventanilla 3 - Material & Libros' : (fichaObj.id_caja === 1 ? 'Ventanilla 1 - Militar' : 'Ventanilla 2 - Civiles'));
      mostrarMensaje('ok', `Turno N° ${data.numero_ficha || fichaObj.numero_ficha} emitido para ${ventanillaNombre}.`);
      invalidateCache(`${API_BASE}/cajas`);
      cargarDatosCaja(undefined, undefined, true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleLlamarSiguiente = async () => {
    try {
      const res = await fetch(`${API_BASE}/cajas/ficha/llamar-siguiente`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id_caja: cajaActivaId }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.error || 'No fue posible avanzar el turno.');
      }

      const siguiente = data.data || null;
      if (!siguiente) {
        mostrarMensaje('ok', data.message || 'No existen turnos en espera.');
        setTurnoEnAtencion(null);
        return;
      }

      setTurnoEnAtencion(siguiente);
      const nombreEstudiante = siguiente.estudiante?.nombre_estudiante
        ? `${siguiente.estudiante.nombre_estudiante} ${siguiente.estudiante.apellido_estudiante}`
        : (typeof siguiente.estudiante === 'string' ? siguiente.estudiante : 'Estudiante');

      mostrarMensaje('ok', `Turno N° ${siguiente.numero_ficha} convocado a ventanilla (${nombreEstudiante}).`);
      invalidateCache(`${API_BASE}/cajas`);
      cargarDatosCaja(undefined, undefined, true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleProcesarPago = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!turnoEnAtencion) return;

    try {
      const res = await fetch(`${API_BASE}/cajas/pago`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_estudiante: turnoEnAtencion.id_estudiante,
          id_caja: cajaActivaId,
          id_ficha: turnoEnAtencion.id_ficha,
          id_tipo_pago: formPago.id_tipo_pago,
          monto_pago: formPago.monto,
          metodo_pago: formPago.metodo,
          observacion_pago: formPago.monto <= 0 ? 'Beca Militar 100% Exenta' : 'Pago procesado en ventanilla',
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data.error || 'Error al procesar el pago.');
      }

      setComprobanteEmitido(data.data);
      mostrarMensaje('ok', 'Pago procesado exitosamente. Comprobante emitido.');
      setModalPago(false);

      await fetch(`${API_BASE}/cajas/ficha/finalizar`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id_ficha: turnoEnAtencion.id_ficha }),
      });

      setTurnoEnAtencion(null);
      invalidateCache(`${API_BASE}/cajas`);
      cargarDatosCaja(undefined, undefined, true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleProcesarCobroDirecto = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!idEstudianteCobroDirecto) {
      mostrarMensaje('error', 'Seleccione un postulante o estudiante válido de la búsqueda.');
      return;
    }
    if (formDirecto.monto < 0 || formDirecto.monto > 50000) {
      mostrarMensaje('error', 'El monto debe estar entre 0 y 50.000 Bs.');
      return;
    }
    const obsTrim = formDirecto.observacion.trim();
    if (obsTrim && (obsTrim.length < 3 || obsTrim.length > 250)) {
      mostrarMensaje('error', 'La observación debe tener entre 3 y 250 caracteres.');
      return;
    }

    try {
      const res = await fetch(`${API_BASE}/cajas/pago`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          id_estudiante: idEstudianteCobroDirecto,
          id_caja: cajaActivaId,
          id_tipo_pago: formDirecto.id_tipo_pago,
          monto_pago: formDirecto.monto,
          metodo_pago: formDirecto.metodo,
          ...(obsTrim ? { observacion_pago: obsTrim } : {}),
        }),
      });
      const data = await res.json();
      if (!res.ok || !data.data) {
        throw new Error(data.error || 'Error al registrar cobro directo.');
      }

      const pagoCreado = data.data;

      setComprobanteEmitido(pagoCreado);
      mostrarMensaje('ok', 'Cobro registrado exitosamente en caja.');
      setCobroDirectoEstudiante('');
      setIdEstudianteCobroDirecto(null);
      setEstudiantesSugerencias([]);
      invalidateCache(`${API_BASE}/cajas`);
      cargarDatosCaja(undefined, undefined, true);
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const totalPagesHistorial = Math.max(1, metaHistorial.last_page);
  const historialPaginado = pagos;

  useEffect(() => {
    if (pageHistorial > totalPagesHistorial) {
      setPageHistorial(totalPagesHistorial);
    }
  }, [pageHistorial, totalPagesHistorial]);

  const arqueoStats = useMemo(() => {
    const desglosePorConcepto: Record<string, { cantidad: number; total: number }> = {};
    const desglosePorCaja: Record<string, { cantidad: number; total: number }> = {};

    resumenFinanciero.por_concepto.forEach((item) => {
      desglosePorConcepto[item.concepto_pago || 'Arancel General'] = {
        cantidad: Number(item.cantidad || 0),
        total: Number(item.total || 0),
      };
    });

    resumenFinanciero.por_caja.forEach((item) => {
      desglosePorCaja[item.nombre_caja || 'N/A'] = {
        cantidad: Number(item.cantidad || 0),
        total: Number(item.total || 0),
      };
    });

    return {
      totalBs: Number(resumenFinanciero.total_recaudado_bs || 0),
      totalTransacciones: Number(resumenFinanciero.total_transacciones || 0),
      totalBecasExentas: Number(resumenFinanciero.total_becas_exentas || 0),
      desglosePorConcepto,
      desglosePorCaja,
      fechaCorte: new Date().toLocaleDateString('es-BO', { day: '2-digit', month: 'long', year: 'numeric' }),
      horaCorte: new Date().toLocaleTimeString('es-BO'),
    };
  }, [resumenFinanciero]);

  const handleEjecutarArqueo = () => {
    setArqueoConfirmado({
      ...arqueoStats,
      cajero: usuario?.nombre || rolConfig.nombrePorDefecto,
      caja: cajas.find((c) => c.id_caja === cajaActivaId)?.nombre_caja || 'Ventanilla 1',
      codigoArqueo: `ARQ-CEDMIL-${Date.now().toString().slice(-6)}`,
    });
    mostrarMensaje('ok', 'Arqueo de caja consolidado e impreso en memoria institucional.');
  };

  if (!puedeOperarCaja && !esEstudiante) {
    return (
      <div className="max-w-4xl mx-auto p-8">
        <div className="bg-[var(--bg-card)] border border-red-500/40 rounded-[3px] p-8 text-center space-y-4 shadow-xs">
          <ShieldAlert className="w-12 h-12 text-red-600 dark:text-red-400 mx-auto" />
          <h2 className="text-xl font-bold text-[var(--text-main)] font-sans">Acceso Restringido</h2>
          <p className="text-xs text-[var(--text-muted)] max-w-xl mx-auto">
            La atención en ventanilla y el cobro de aranceles corresponde exclusivamente a los{' '}
            <strong className="text-[var(--color-accent)] font-mono">Cajeros</strong> autorizados del sistema SACA CEDMIL.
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
            <Landmark className="w-3.5 h-3.5" />
            <span>SACA / Cajas</span>
          </div>

          <div className="h-4 w-[1px] bg-[var(--border-fine)] shrink-0" />

          {puedeOperarCaja && !esEstudiante ? (
            <div className="flex items-center gap-1 bg-[var(--bg-surface)] p-0.5 rounded border border-[var(--border-fine)] shrink-0">
              <button
                type="button"
                onClick={() => setActiveTab('ventanilla')}
                className={`px-2.5 py-0.5 rounded text-xs font-mono font-bold transition-all duration-200 ${
                  activeTab === 'ventanilla'
                    ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                    : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
              >
                Ventanilla & Fichas ({colaEspera.length})
              </button>

              <button
                type="button"
                onClick={() => setActiveTab('cobro')}
                className={`px-2.5 py-0.5 rounded text-xs font-mono font-bold transition-all duration-200 ${
                  activeTab === 'cobro'
                    ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                    : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
              >
                Cobro Directo
              </button>

              <button
                type="button"
                onClick={() => setActiveTab('historial')}
                className={`px-2.5 py-0.5 rounded text-xs font-mono font-bold transition-all duration-200 ${
                  activeTab === 'historial'
                    ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                    : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
              >
                Historial ({pagos.length})
              </button>

              <button
                type="button"
                onClick={() => setActiveTab('arqueo')}
                className={`px-2.5 py-0.5 rounded text-xs font-mono font-bold transition-all duration-200 ${
                  activeTab === 'arqueo'
                    ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs'
                    : 'text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white hover:bg-zinc-200/50 dark:hover:bg-zinc-800/50'
                }`}
              >
                Arqueo Diario
              </button>
            </div>
          ) : (
            <span className="text-xs font-bold text-[var(--text-main)] truncate hidden sm:inline">
              Atención en Caja — Turno Digital
            </span>
          )}
        </div>

        <div className="flex items-center gap-2 shrink-0">
          {puedeOperarCaja && (
            <button
              type="button"
              onClick={() => setReporteModo('arqueo')}
              className="btn btn-secondary"
              style={{ padding: '0.2rem 0.55rem', fontSize: '0.70rem', height: '28px', color: 'var(--military-gold-primary)' }}
              title="Generar Reporte Oficial de Arqueo y Recaudaciones"
            >
              <Printer className="w-3 h-3" />
              <span className="hidden sm:inline">Arqueo PDF</span>
            </button>
          )}
          <button
            onClick={() => cargarDatosCaja(undefined, undefined, true)}
            disabled={loading}
            className="btn btn-secondary"
            style={{ padding: '0.2rem 0.55rem', fontSize: '0.70rem', height: '28px' }}
            title="Actualizar datos y cola de turnos"
          >
            <RefreshCw className={`w-3 h-3 ${loading ? 'animate-spin' : ''}`} />
            <span className="hidden sm:inline">Sincronizar</span>
          </button>
        </div>
      </div>

      {alerta && (
        <div
          className={`flex items-center gap-2 px-3 py-1.5 rounded mx-2 mb-2 text-xs font-semibold shrink-0 border ${
            alerta.tipo === 'ok'
              ? 'bg-emerald-950/20 border-emerald-500/40 text-emerald-600 dark:text-emerald-400'
              : 'bg-red-950/20 border-red-500/40 text-red-600 dark:text-red-400'
          }`}
        >
          {alerta.tipo === 'ok' ? <CheckCircle2 className="w-3.5 h-3.5 shrink-0" /> : <AlertTriangle className="w-3.5 h-3.5 shrink-0" />}
          <span>{alerta.mensaje}</span>
        </div>
      )}

      {esEstudiante ? (

        <div className="flex-1 min-h-0 flex flex-col items-center justify-center p-3 overflow-y-auto">
          <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[3px] p-6 text-center space-y-4 shadow-sm max-w-lg w-full">
            <div className="w-12 h-12 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] flex items-center justify-center text-[var(--color-accent)] mx-auto">
              <Ticket className="w-6 h-6" />
            </div>
            <h2 className="text-base font-bold text-[var(--text-main)] font-sans">Emisión de Ticket de Atención</h2>
            <p className="text-xs text-[var(--text-muted)] max-w-sm mx-auto">
              Seleccione el trámite a realizar en ventanilla y solicite su ficha de atención digital en tiempo real:
            </p>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-left pt-1">
              <button
                type="button"
                onClick={() => setTipoTramiteFicha('regular')}
                className={`p-3 rounded-[2px] border text-xs transition ${
                  tipoTramiteFicha === 'regular'
                    ? 'border-[#D97706] dark:border-[#F59E0B] bg-[var(--bg-surface)] text-[var(--text-main)] ring-1 ring-[#F59E0B]/50'
                    : 'border-[var(--border-fine)] bg-[var(--bg-card)] text-[var(--text-muted)] hover:border-[var(--color-accent)]'
                }`}
              >
                <div className="font-bold text-[var(--text-main)] mb-1 flex items-center justify-between text-xs">
                  <span>Trámite Regular / Matrícula</span>
                  {tipoTramiteFicha === 'regular' && <span className="w-2 h-2 rounded-[1px] bg-[#F59E0B]" />}
                </div>
                <p className="text-xs text-[var(--text-muted)] leading-tight">
                  Inscripciones, mensualidades y títulos.
                </p>
                <span className="inline-block mt-2 text-xs font-mono text-[#1B3B2B] dark:text-[#F59E0B] font-bold bg-[var(--bg-surface-elevated)] border border-[var(--border-fine)] px-1.5 py-0.5 rounded-[2px]">
                  {usuario?.subtitulo?.toLowerCase().includes('militar') || usuario?.nombre?.includes('Cad.') ? 'Ventanilla 1 - Militar' : 'Ventanilla 2 - Civiles'}
                </span>
              </button>

              <button
                type="button"
                onClick={() => setTipoTramiteFicha('libros')}
                className={`p-3 rounded-[2px] border text-xs transition ${
                  tipoTramiteFicha === 'libros'
                    ? 'border-[#D97706] dark:border-[#F59E0B] bg-[var(--bg-surface)] text-[var(--text-main)] ring-1 ring-[#F59E0B]/50'
                    : 'border-[var(--border-fine)] bg-[var(--bg-card)] text-[var(--text-muted)] hover:border-[var(--color-accent)]'
                }`}
              >
                <div className="font-bold text-[var(--text-main)] mb-1 flex items-center justify-between text-xs">
                  <span>Adquisición Libros</span>
                  {tipoTramiteFicha === 'libros' && <span className="w-2 h-2 rounded-[1px] bg-[#F59E0B]" />}
                </div>
                <p className="text-xs text-[var(--text-muted)] leading-tight">
                  Texto guía oficial y bibliografía.
                </p>
                <span className="inline-block mt-2 text-xs font-mono text-[#D97706] dark:text-[#F59E0B] font-bold bg-[var(--bg-surface-elevated)] border border-[var(--border-fine)] px-1.5 py-0.5 rounded-[2px]">
                  Ventanilla 3 - Material & Libros
                </span>
              </button>
            </div>

            {miFicha ? (
              <div className="bg-[var(--bg-surface)] border border-[var(--border-fine)] border-t-4 border-t-[#D97706] dark:border-t-[#F59E0B] rounded-[2px] p-4 space-y-1.5 max-w-xs mx-auto shadow-xs">
                <span className="text-xs font-bold text-[#D97706] dark:text-[#F59E0B] uppercase tracking-widest font-mono">
                  Su Turno Asignado
                </span>
                <div className="text-4xl font-black font-mono text-[var(--text-main)] py-0.5">
                  #{miFicha.numero_ficha}
                </div>
                <p className="text-xs text-[var(--text-muted)]">
                  Estado: <strong className="text-[#D97706] dark:text-[#F59E0B] font-mono">{miFicha.estado_ficha || 'En espera'}</strong>
                </p>
                <p className="text-xs text-[var(--text-muted)]">
                  Ventanilla: <strong className="text-[var(--text-main)] font-mono">{miFicha.caja?.nombre_caja || (miFicha.id_caja === 3 ? 'Ventanilla 3 - Material & Libros' : (miFicha.id_caja === 1 ? 'Ventanilla 1 - Militar' : 'Ventanilla 2 - Civiles'))}</strong>
                </p>
                {miFicha.hora_llegada_ficha && (
                  <p className="text-xs text-[var(--text-muted)] font-mono">
                    Hora: {new Date(miFicha.hora_llegada_ficha).toLocaleTimeString()}
                  </p>
                )}
              </div>
            ) : (
              <button
                onClick={handleSolicitarFicha}
                className="px-6 py-2.5 bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-mono font-black text-xs uppercase tracking-wider transition shadow-sm"
              >
                Solicitar Ficha de Turno
              </button>
            )}

            <div className="border-t border-[var(--border-fine)] pt-2 text-xs text-[var(--text-muted)] font-mono flex justify-between">
              <span>Esperando atención: <strong className="text-[var(--text-main)]">{colaEspera.length}</strong></span>
              <span>Tiempo medio: ~{Math.max(1, Math.min(120, Math.round(Number(metricas?.promedio_espera_minutos_Wq) || 5)))} min</span>
            </div>
          </div>
        </div>
      ) : (

        <div className="lg:flex-1 min-h-0 flex flex-col lg:overflow-hidden px-2 pb-2">

          <div className="border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)] shadow-xs overflow-hidden shrink-0 mb-2">
            <div className="grid grid-cols-2 md:grid-cols-4 divide-y md:divide-y-0 md:divide-x divide-[var(--border-fine)]">
              <div className="p-2 bg-[var(--bg-card)]">
                <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] block truncate font-sans">En Sala de Espera</span>
                <p className="text-base sm:text-lg font-black font-mono text-[var(--text-main)] leading-none mt-0.5">{colaEspera.length}</p>
              </div>
              <div className="p-2 bg-[var(--bg-card)]">
                <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] block truncate font-sans">Tiempo Medio Espera</span>
                <p className="text-base sm:text-lg font-black font-mono text-[#D97706] dark:text-[#F59E0B] leading-none mt-0.5">
                  {Math.max(0, Math.min(120, Math.round(Number(metricas?.promedio_espera_minutos_Wq) || 0)))} min
                </p>
              </div>
              <div className="p-2 bg-[var(--bg-card)]">
                <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] block truncate font-sans">Recaudación Total Hoy</span>
                <p className="text-base sm:text-lg font-black font-mono text-emerald-600 dark:text-emerald-400 leading-none mt-0.5">{arqueoStats.totalBs} Bs.</p>
              </div>
              <div className="p-2 bg-[var(--bg-card)]">
                <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] block truncate font-sans">Cobros Registrados</span>
                <p className="text-base sm:text-lg font-black font-mono text-[var(--text-main)] leading-none mt-0.5">{arqueoStats.totalTransacciones}</p>
              </div>
            </div>
          </div>

          {activeTab === 'ventanilla' && (
            <div key="ventanilla" className="lg:flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:overflow-hidden animate-panel-fade">

              <div className="lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col justify-between overflow-y-auto">
                <div className="space-y-3">
                  <div className="flex items-center justify-between border-b border-[var(--border-fine)] pb-2">
                    <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider flex items-center gap-1.5 font-sans">
                      <Landmark className="w-3.5 h-3.5 text-[#D97706] dark:text-[#F59E0B]" />
                      Mi Puesto de Ventanilla
                    </h3>
                    <select
                      value={cajaActivaId}
                      onChange={(e) => {
                        const newId = parseInt(e.target.value) || 1;
                        setCajaActivaId(newId);
                        cargarDatosCaja(newId);
                      }}
                      className="bg-[var(--bg-surface)] border border-[var(--border-fine)] text-xs text-[var(--text-main)] rounded-[2px] px-2 py-0.5 font-mono"
                    >
                      {cajas.map((c) => (
                        <option key={c.id_caja} value={c.id_caja}>{c.nombre_caja}</option>
                      ))}
                    </select>
                  </div>

                  {turnoEnAtencion ? (
                    <div className="bg-[var(--bg-surface)] border border-[#D97706]/60 dark:border-[#F59E0B]/60 rounded-[2px] p-3 space-y-2.5">
                      <div className="flex items-center justify-between">
                        <span className="text-xs font-bold uppercase text-[#D97706] dark:text-[#F59E0B] tracking-wider font-mono">
                          ● Atendiendo Actualmente
                        </span>
                        <span className="font-mono text-xs text-[var(--text-main)] bg-[var(--bg-card)] border border-[var(--border-fine)] px-2 py-0.5 rounded-[2px] font-bold">
                          Turno #{turnoEnAtencion.numero_ficha}
                        </span>
                      </div>

                      <h4 className="text-sm font-bold text-[var(--text-main)]">
                        {turnoEnAtencion.estudiante?.nombre_estudiante
                          ? `${turnoEnAtencion.estudiante.nombre_estudiante} ${turnoEnAtencion.estudiante.apellido_estudiante}`
                          : (typeof turnoEnAtencion.estudiante === 'string' ? turnoEnAtencion.estudiante : 'Estudiante')}
                      </h4>

                      {turnoEnAtencion.hora_inicio_atencion_ficha && (
                        <p className="text-xs text-[var(--text-muted)] font-mono">
                          Inicio de Convocatoria: {new Date(turnoEnAtencion.hora_inicio_atencion_ficha).toLocaleTimeString()}
                        </p>
                      )}

                      <div className="pt-2 space-y-1.5">
                        <button
                          onClick={() => setModalPago(true)}
                          className="w-full py-2 bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-mono font-black rounded-[2px] text-xs uppercase tracking-wider transition flex items-center justify-center gap-1.5 shadow-xs"
                        >
                          <CreditCard className="w-3.5 h-3.5 text-zinc-950" />
                          <span>Cobrar Arancel / Emitir Recibo</span>
                        </button>

                        <button
                          onClick={async () => {
                            await fetch(`${API_BASE}/cajas/ficha/finalizar`, {
                              method: 'POST',
                              headers: { 'Content-Type': 'application/json' },
                              body: JSON.stringify({ id_ficha: turnoEnAtencion.id_ficha }),
                            });
                            setTurnoEnAtencion(null);
                            mostrarMensaje('ok', 'Atención de turno finalizada.');
                            invalidateCache(`${API_BASE}/cajas`);
                            cargarDatosCaja(undefined, undefined, true);
                          }}
                          className="w-full py-1.5 btn btn-secondary text-xs font-semibold flex items-center justify-center gap-1.5"
                        >
                          <X className="w-3 h-3" />
                          <span>Finalizar sin cobro</span>
                        </button>
                      </div>
                    </div>
                  ) : (
                    <div className="text-center py-6 space-y-3 bg-[var(--bg-surface)] rounded-[2px] border border-dashed border-[var(--border-fine)]">
                      <UserCheck className="w-8 h-8 text-[var(--text-muted)] mx-auto opacity-40" />
                      <div>
                        <p className="text-xs font-bold text-[var(--text-main)]">Ventanilla Despejada</p>
                        <p className="text-xs text-[var(--text-muted)]">Presione para convocar al siguiente estudiante en cola</p>
                      </div>
                      <button
                        onClick={handleLlamarSiguiente}
                        disabled={colaEspera.length === 0}
                        className="px-5 py-2 bg-[#1B3B2B] hover:bg-[#12281D] text-white dark:bg-[#F59E0B] dark:hover:bg-[#D97706] dark:text-zinc-950 font-mono font-black text-xs uppercase tracking-wider transition disabled:opacity-40 shadow-xs"
                      >
                        Llamar Siguiente Turno
                      </button>
                    </div>
                  )}
                </div>

                <div className="pt-3 border-t border-[var(--border-fine)] text-xs font-mono text-[var(--text-muted)] flex justify-between">
                  <span>Operador: <strong className="text-[var(--text-main)]">{usuario?.nombre || 'Cajero'}</strong></span>
                  <span className="text-emerald-600 dark:text-emerald-400 font-bold">Ventanilla Online</span>
                </div>
              </div>

              <div className="lg:col-span-8 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col lg:overflow-hidden">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-[var(--border-fine)] pb-2 mb-2">
                  <div>
                    <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider flex items-center gap-1.5 font-sans">
                      <Users className="w-3.5 h-3.5 text-[#D97706] dark:text-[#F59E0B]" />
                      Cola de Turnos en Espera ({colaEspera.length})
                    </h3>
                    <span className="text-xs text-[var(--text-muted)] font-mono">
                      {filtrarPorVentanilla ? `Filtrando por ${cajas.find((c) => c.id_caja === cajaActivaId)?.nombre_caja || 'Mi Ventanilla'}` : 'Todas las ventanillas institucionales'}
                    </span>
                  </div>

                  <button
                    type="button"
                    onClick={() => {
                      const nuevo = !filtrarPorVentanilla;
                      setFiltrarPorVentanilla(nuevo);
                      cargarDatosCaja(cajaActivaId, !nuevo, true);
                    }}
                    className="btn btn-secondary text-xs px-2.5 py-1"
                  >
                    {filtrarPorVentanilla ? 'Ver Todas las Ventanillas' : 'Filtrar Solo Mi Ventanilla'}
                  </button>
                </div>

                <div className="flex-1 min-h-0 overflow-x-auto lg:overflow-y-auto">
                  <table className="compact-table min-w-[580px]">
                    <thead>
                      <tr>
                        <th style={{ width: '35px' }}>Pos.</th>
                        <th>N° Turno</th>
                        <th>Postulante / Estudiante</th>
                        <th>Condición</th>
                        <th>Ventanilla</th>
                        <th>Hora Convocatoria</th>
                        <th className="text-right">Espera</th>
                      </tr>
                    </thead>
                    <tbody className={`overflow-hidden ${!loading ? 'animate-panel-fade' : ''}`}>
                      {loading && colaEspera.length === 0 ? (
                        <TableSkeletonRows rows={6} columns={7} rowHeight={44} />
                      ) : (
                        colaEspera.map((f) => {
                          const tipoCliente = f.tipo_cliente || f.tipo_estudiante || 'Civil';
                          const ventanillaTxt = f.caja?.nombre_caja || f.nombre_caja || (f.id_caja === 3 ? 'Ventanilla 3 - Libros' : (f.id_caja === 1 ? 'Ventanilla 1 - Militar' : 'Ventanilla 2 - Civiles'));
                          const horaTxt = f.hora_llegada_ficha ? new Date(f.hora_llegada_ficha).toLocaleTimeString() : (f.hora_llegada || '—');
                          const esperaMin = f.tiempo_espera_minutos ?? f.minutos_esperando;
                          return (
                            <tr key={f.id_ficha} className="row-1line min-h-[44px] h-[44px]">
                              <td className="font-bold font-mono text-[#D97706] dark:text-[#F59E0B] whitespace-nowrap">#{f.posicion || f.posicion_cola}</td>
                              <td className="font-bold font-mono text-[var(--text-main)] whitespace-nowrap">#{f.numero_ficha}</td>
                              <td>
                                <div className="font-semibold text-[var(--text-main)] truncate max-w-[200px]">
                                  {f.estudiante?.nombre_estudiante
                                    ? `${f.estudiante.nombre_estudiante} ${f.estudiante.apellido_estudiante}`
                                    : (typeof f.estudiante === 'string' ? f.estudiante : 'Estudiante')}
                                </div>
                              </td>
                              <td className="whitespace-nowrap">
                                <span className={`px-1.5 py-0.5 rounded text-xs font-mono font-bold ${
                                  tipoCliente === 'Militar'
                                    ? 'bg-amber-100 text-amber-900 border border-amber-300 dark:bg-amber-950/40 dark:text-amber-400 dark:border-amber-700/50'
                                    : 'bg-emerald-100 text-emerald-900 border border-emerald-300 dark:bg-emerald-950/40 dark:text-emerald-400 dark:border-emerald-700/50'
                                }`}>
                                  {tipoCliente}
                                </span>
                              </td>
                              <td className="text-xs text-[var(--text-muted)] font-mono truncate max-w-[150px]">
                                {ventanillaTxt}
                              </td>
                              <td className="font-mono text-xs text-[var(--text-dim)] whitespace-nowrap">
                                {horaTxt}
                              </td>
                              <td className="text-right font-mono text-xs font-bold text-[#D97706] dark:text-[#F59E0B] whitespace-nowrap">
                                {esperaMin !== undefined && esperaMin !== null ? `${esperaMin} min` : '—'}
                              </td>
                            </tr>
                          );
                        })
                      )}
                      {colaEspera.length === 0 && !loading && (
                        <tr data-empty-row="true">
                          <td colSpan={7} className="p-8 text-center text-[var(--text-muted)] font-mono text-xs">
                            No existen fichas pendientes en sala de espera.
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}

          {activeTab === 'cobro' && (
            <div key="cobro" className="flex-1 min-h-0 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-4 overflow-y-auto animate-panel-fade max-w-3xl mx-auto w-full">
              <div className="border-b border-[var(--border-fine)] pb-3 mb-4 flex items-center justify-between">
                <div>
                  <h3 className="text-sm font-bold text-[var(--text-main)] font-display uppercase tracking-tight flex items-center gap-2">
                    <DollarSign className="w-4 h-4 text-[#D97706] dark:text-[#F59E0B]" />
                    Registro de Cobro Directo en Ventanilla
                  </h3>
                  <p className="text-xs text-[var(--text-muted)]">
                    Emisión instantánea de boletas arancelarias sin requerir ficha de espera previa.
                  </p>
                </div>
                <span className="px-2 py-0.5 bg-[var(--bg-surface)] border border-[var(--border-fine)] text-xs font-mono font-bold text-[#D97706] dark:text-[#F59E0B]">
                  OPERACIÓN CAJA RÁPIDA
                </span>
              </div>

              <form onSubmit={handleProcesarCobroDirecto} className="space-y-4 text-xs font-mono">

                <div className="relative">
                  <label className="text-xs font-bold text-[var(--text-main)] uppercase block mb-1">
                    Buscar Postulante o Estudiante (Nombre o C.I.) *
                  </label>
                  <div className="relative">
                    <Search className="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-zinc-400" />
                    <input
                      type="text"
                      placeholder="Ej: Pérez Mamani, 6849201 LP..."
                      value={cobroDirectoEstudiante}
                      onChange={(e) => {
                        setCobroDirectoEstudiante(e.target.value);
                        setIdEstudianteCobroDirecto(null);
                      }}
                      className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] focus:border-[#F59E0B] rounded-[2px] pl-9 pr-3 py-2 text-xs text-[var(--text-main)] outline-none"
                      required
                    />
                  </div>

                  {estudiantesSugerencias.length > 0 && !idEstudianteCobroDirecto && (
                    <div className="absolute top-full left-0 right-0 z-30 mt-1 bg-white dark:bg-[#121614] border border-[var(--border-fine)] shadow-lg max-h-48 overflow-y-auto">
                      {estudiantesSugerencias.map((est) => (
                        <button
                          key={est.id_estudiante || est.id}
                          type="button"
                          onClick={() => {
                            setIdEstudianteCobroDirecto(est.id_estudiante || est.id);
                            setCobroDirectoEstudiante(`${est.nombre_estudiante || est.nombres} ${est.apellido_estudiante || est.apellidos} — C.I. ${est.ci_estudiante || est.ci}`);
                            setEstudiantesSugerencias([]);
                          }}
                          className="w-full text-left px-3 py-2 hover:bg-[#F4F3EF] dark:hover:bg-[#181E1B] border-b border-[var(--border-fine)] flex items-center justify-between text-xs"
                        >
                          <div>
                            <strong className="text-[var(--text-main)] block">{est.nombre_estudiante || est.nombres} {est.apellido_estudiante || est.apellidos}</strong>
                            <span className="text-xs text-zinc-500">C.I. {est.ci_estudiante || est.ci} • {est.tipo_estudiante || 'Civil'}</span>
                          </div>
                          <span className="text-xs text-[#D97706] dark:text-[#F59E0B] font-bold">Seleccionar &gt;</span>
                        </button>
                      ))}
                    </div>
                  )}
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="text-xs font-bold text-[var(--text-main)] uppercase block mb-1">
                      Concepto Arancelario *
                    </label>
                    <select
                      value={formDirecto.id_tipo_pago}
                      onChange={(e) => {
                        const id = parseInt(e.target.value);
                        const concepto =
                          id === 1 ? 'Beca Militar (100% Exenta)'
                          : id === 2 ? 'Matrícula Regular Civil'
                          : id === 3 ? 'Mensualidad Civil'
                          : id === 4 ? 'Adquisición de Texto Oficial'
                          : 'Certificado de Suficiencia';
                        const monto = id === 1 ? 0 : id === 2 ? 150 : id === 3 ? 220 : id === 4 ? 180 : 80;
                        setFormDirecto({ ...formDirecto, id_tipo_pago: id, concepto, monto });
                      }}
                      className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] text-xs"
                    >
                      <option value={2}>Matrícula Regular Civil — 150 Bs.</option>
                      <option value={3}>Mensualidad Civil — 220 Bs.</option>
                      <option value={4}>Adquisición de Texto Oficial — 180 Bs.</option>
                      <option value={5}>Certificado de Suficiencia — 80 Bs.</option>
                      <option value={1}>Beca Militar — 0 Bs. (Exento)</option>
                    </select>
                  </div>

                  <div>
                    <label className="text-xs font-bold text-[var(--text-main)] uppercase block mb-1">
                      Monto a Cobrar (Bs.) *
                    </label>
                    <input
                      type="number"
                      min="0"
                      step="5"
                      value={formDirecto.monto}
                      onChange={(e) => setFormDirecto({ ...formDirecto, monto: parseFloat(e.target.value) || 0 })}
                      className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] font-mono text-base font-black"
                      required
                    />
                  </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="text-xs font-bold text-[var(--text-main)] uppercase block mb-1">
                      Método de Pago
                    </label>
                    <select
                      value={formDirecto.metodo}
                      onChange={(e) => setFormDirecto({ ...formDirecto, metodo: e.target.value })}
                      className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] text-xs"
                    >
                      <option value="Efectivo">Efectivo en Ventanilla</option>
                      <option value="QR / Transferencia">Transferencia Bancaria / QR</option>
                      <option value="Débito">Tarjeta de Débito</option>
                    </select>
                  </div>

                  <div>
                    <label className="text-xs font-bold text-[var(--text-main)] uppercase block mb-1">
                      Ventanilla Responsable
                    </label>
                    <select
                      value={cajaActivaId}
                      onChange={(e) => setCajaActivaId(parseInt(e.target.value))}
                      className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] text-xs"
                    >
                      {cajas.map((c) => (
                        <option key={c.id_caja} value={c.id_caja}>{c.nombre_caja}</option>
                      ))}
                    </select>
                  </div>
                </div>

                <div>
                  <label className="text-xs font-bold text-[var(--text-main)] uppercase block mb-1">
                    Observación / Glosa (Opcional, 3-250 car.)
                  </label>
                  <input
                    type="text"
                    minLength={3}
                    maxLength={250}
                    placeholder="Ej: Pago correspondiente a inscripción II-2026"
                    value={formDirecto.observacion}
                    onChange={(e) => setFormDirecto({ ...formDirecto, observacion: e.target.value })}
                    className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] text-xs font-sans"
                  />
                </div>

                <div className="pt-3 border-t border-[var(--border-fine)] flex items-center justify-end">
                  <button
                    type="submit"
                    className="px-6 py-2.5 bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-mono font-black text-xs uppercase tracking-wider transition shadow-sm flex items-center gap-2"
                  >
                    <Printer className="w-4 h-4 text-zinc-950" />
                    <span>[ Emitir Comprobante de Cobro ]</span>
                  </button>
                </div>
              </form>
            </div>
          )}

          {activeTab === 'historial' && (
            <div key="historial" className="lg:flex-1 min-h-0 flex flex-col bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 lg:overflow-hidden animate-panel-fade">

              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-[var(--border-fine)] pb-2 mb-2 shrink-0">
                <div className="flex items-center gap-2">
                  <FileText className="w-4 h-4 text-[#D97706] dark:text-[#F59E0B]" />
                  <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider font-sans">
                    Historial de Recaudaciones del Sistema
                  </h3>
                  <span className="text-xs font-mono text-zinc-500">
                    ({metaHistorial.total} registros)
                  </span>
                </div>

                <div className="relative w-full sm:w-64">
                  <Search className="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-zinc-400 pointer-events-none" />
                  <input
                    type="text"
                    placeholder="Buscar por estudiante, código EIE, recibo o concepto..."
                    value={busquedaHistorial}
                    onChange={(e) => {
                      setBusquedaHistorial(e.target.value);
                      setPageHistorial(1);
                    }}
                    className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] focus:border-[#F59E0B] pl-8 pr-2.5 py-1 text-xs font-mono text-[var(--text-main)] outline-none rounded-[2px]"
                  />
                </div>
              </div>

              <div className="flex-1 min-h-0 overflow-x-auto lg:overflow-y-hidden flex flex-col justify-between">
                <table className="compact-table min-w-[660px]">
                  <thead>
                    <tr>
                      <th style={{ width: '90px' }}>N° Recibo</th>
                      <th>Postulante / Estudiante</th>
                      <th>Concepto & Método</th>
                      <th>Ventanilla</th>
                      <th>Fecha & Hora</th>
                      <th className="text-center">Estado</th>
                      <th className="text-right">Monto (Bs.)</th>
                    </tr>
                  </thead>
                  <tbody className={`overflow-hidden ${!loading ? 'animate-panel-fade' : ''}`}>
                    {loading && pagos.length === 0 ? (
                      <TableSkeletonRows rows={pageSizeHistorial} columns={7} rowHeight={56} />
                    ) : (
                      historialPaginado.map((p) => {
                        const esBeca = esBecaExentaPago(p);
                        const numRecibo = p.numero_recibo || `REC-${String(p.id_pago).padStart(6, '0')}`;
                        const codEie = p.codigo_eie || p.estudiante?.codigo_eie || 'N/A';
                        const nomEst = p.nombre_completo || p.estudiante?.nombre_completo || `${p.estudiante?.nombre_estudiante || 'Estudiante'} ${p.estudiante?.apellido_estudiante || ''}`.trim();
                        return (
                        <tr
                          key={p.id_pago}
                          onClick={() => {
                            setReciboSeleccionado(p);
                            setReporteModo('recibo');
                          }}
                          title="Clic para imprimir Comprobante Individual de Pago"
                          className="row-2line min-h-[56px] h-[56px] cursor-pointer hover:bg-[var(--bg-surface-hover)]"
                        >
                          <td className="font-mono font-bold text-[#D97706] dark:text-[#F59E0B] whitespace-nowrap text-xs">
                            {numRecibo} <Printer className="w-3 h-3 inline ml-0.5 opacity-60" />
                          </td>
                          <td>
                            <div className="font-semibold text-[var(--text-main)] truncate max-w-[220px] leading-tight">
                              {nomEst || 'N/A'}
                            </div>
                            <span className="text-xs text-zinc-500 font-mono block leading-tight mt-0.5 truncate max-w-[220px]">
                              Cód. EIE: {codEie}
                            </span>
                          </td>
                          <td className="text-xs font-mono text-[var(--text-main)] truncate max-w-[220px]">
                            <div className="truncate">{p.concepto_pago || p.tipoPago?.nombre_tipo_pago || 'Arancel'}</div>
                            <span className="text-xs text-zinc-500 block truncate">
                              {p.metodo_pago || 'N/A'} · {p.observacion_pago || 'Sin observación'}
                            </span>
                          </td>
                          <td className="text-xs font-mono text-[var(--text-muted)] whitespace-nowrap">
                            {p.nombre_caja || p.caja?.nombre_caja || `Ventanilla ${p.id_caja || 1}`}
                          </td>
                          <td className="text-xs font-mono text-[var(--text-dim)] whitespace-nowrap">
                            {p.fecha_pago ? new Date(p.fecha_pago).toLocaleString('es-BO') : 'N/A'}
                          </td>
                          <td className="text-center whitespace-nowrap">
                            <span className={`px-1.5 py-0.5 rounded text-xs font-mono font-bold border ${
                              esBeca
                                ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/40 dark:text-amber-300 border-amber-300 dark:border-amber-700/50'
                                : 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-400 border-emerald-300 dark:border-emerald-700/50'
                            }`}>
                              {esBeca ? 'BECA EXENTA' : (p.estado_pago || 'PAGADO')}
                            </span>
                          </td>
                          <td className={`text-right font-mono text-xs font-black whitespace-nowrap ${
                            esBeca ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'
                          }`}>
                            {formatearMontoPago(p)}
                          </td>
                        </tr>
                        );
                      })
                    )}
                    {historialPaginado.length === 0 && !loading && (
                      <tr data-empty-row="true">
                        <td colSpan={7} className="p-8 text-center text-zinc-500 font-mono text-xs">
                          No se encontraron recaudaciones con los criterios de búsqueda.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>

              <div className="h-10 min-h-[40px] border-t border-[var(--border-fine)] pt-2 flex items-center justify-between text-xs font-mono shrink-0">
                <span className="text-xs text-zinc-500">
                  Total recaudado consolidado: <strong className="text-emerald-600 dark:text-emerald-400">Bs. {arqueoStats.totalBs.toFixed(2)}</strong> · Mostrando {metaHistorial.from}–{metaHistorial.to} de {metaHistorial.total}
                </span>

                <div className="flex items-center gap-1">
                  <button
                    onClick={() => setPageHistorial((p) => Math.max(1, p - 1))}
                    disabled={pageHistorial <= 1}
                    className="p-1 btn btn-secondary text-xs disabled:opacity-30"
                  >
                    <ChevronLeft className="w-3.5 h-3.5" />
                  </button>
                  <span className="px-2 text-xs font-bold text-[var(--text-main)]">
                    {pageHistorial} / {totalPagesHistorial}
                  </span>
                  <button
                    onClick={() => setPageHistorial((p) => Math.min(totalPagesHistorial, p + 1))}
                    disabled={pageHistorial >= totalPagesHistorial}
                    className="p-1 btn btn-secondary text-xs disabled:opacity-30"
                  >
                    <ChevronRight className="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
            </div>
          )}

          {activeTab === 'arqueo' && (
            <div key="arqueo" className="flex-1 min-h-0 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-4 overflow-y-auto animate-panel-fade max-w-4xl mx-auto w-full space-y-4">
              <div className="border-b border-[var(--border-fine)] pb-3 flex items-center justify-between">
                <div>
                  <h3 className="text-sm font-bold text-[var(--text-main)] font-display uppercase tracking-tight flex items-center gap-2">
                    <ShieldCheck className="w-4 h-4 text-[#D97706] dark:text-[#F59E0B]" />
                    Arqueo de Caja y Balance Diario de Recaudaciones
                  </h3>
                  <p className="text-xs text-[var(--text-muted)]">
                    Consolidación oficial de ingresos, auditoría por ventanilla y balance fiscal SACA CEDMIL.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={handleEjecutarArqueo}
                  className="px-4 py-2 bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-mono font-black text-xs uppercase tracking-wider transition shadow-sm flex items-center gap-1.5"
                >
                  <Printer className="w-3.5 h-3.5 text-zinc-950" />
                  <span>Realizar Arqueo Oficial</span>
                </button>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div className="p-3 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px]">
                  <span className="text-xs uppercase font-mono text-zinc-500 block">Total en Caja (Efectivo/Digital)</span>
                  <p className="text-2xl font-black font-mono text-emerald-600 dark:text-emerald-400 mt-1">
                    {arqueoStats.totalBs.toFixed(2)} Bs.
                  </p>
                  <span className="text-xs text-zinc-400 font-mono">Consolidado a las {arqueoStats.horaCorte}</span>
                </div>

                <div className="p-3 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px]">
                  <span className="text-xs uppercase font-mono text-zinc-500 block">Comprobantes Procesados</span>
                  <p className="text-2xl font-black font-mono text-[#D97706] dark:text-[#F59E0B] mt-1">
                    {arqueoStats.totalTransacciones} Boletas
                  </p>
                  <span className="text-xs text-zinc-400 font-mono">100% auditadas sin descuadre</span>
                </div>

                <div className="p-3 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px]">
                  <span className="text-xs uppercase font-mono text-zinc-500 block">Responsable de Caja</span>
                  <p className="text-sm font-bold text-[var(--text-main)] mt-1 truncate">
                    {usuario?.nombre || rolConfig.nombrePorDefecto}
                  </p>
                  <span className="text-xs text-[#D97706] dark:text-[#F59E0B] font-mono">Rol // {rolConfig.titulo}</span>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                <div className="border border-[var(--border-fine)] rounded-[2px] p-3 bg-[var(--bg-surface)]">
                  <h4 className="text-xs font-bold text-[var(--text-main)] uppercase font-mono mb-2 border-b border-[var(--border-fine)] pb-1.5 flex items-center justify-between">
                    <span>Desglose por Concepto</span>
                    <span>Subtotal</span>
                  </h4>
                  <div className="space-y-2 text-xs font-mono">
                    {Object.entries(arqueoStats.desglosePorConcepto).map(([concepto, info]) => (
                      <div key={concepto} className="flex items-center justify-between border-b border-dashed border-[var(--border-fine)] pb-1">
                        <div>
                          <strong className="text-[var(--text-main)] block">{concepto}</strong>
                          <span className="text-xs text-zinc-500">{info.cantidad} recibo(s)</span>
                        </div>
                        <span className="font-black text-emerald-600 dark:text-emerald-400">
                          {info.total.toFixed(2)} Bs.
                        </span>
                      </div>
                    ))}
                    {Object.keys(arqueoStats.desglosePorConcepto).length === 0 && (
                      <p className="text-xs text-zinc-500 py-3 text-center">Sin transacciones registradas.</p>
                    )}
                  </div>
                </div>

                <div className="border border-[var(--border-fine)] rounded-[2px] p-3 bg-[var(--bg-surface)]">
                  <h4 className="text-xs font-bold text-[var(--text-main)] uppercase font-mono mb-2 border-b border-[var(--border-fine)] pb-1.5 flex items-center justify-between">
                    <span>Recaudación por Ventanilla</span>
                    <span>Total Ventanilla</span>
                  </h4>
                  <div className="space-y-2 text-xs font-mono">
                    {Object.entries(arqueoStats.desglosePorCaja).map(([cajaNombre, info]) => (
                      <div key={cajaNombre} className="flex items-center justify-between border-b border-dashed border-[var(--border-fine)] pb-1">
                        <div>
                          <strong className="text-[var(--text-main)] block">{cajaNombre}</strong>
                          <span className="text-xs text-zinc-500">{info.cantidad} operación(es)</span>
                        </div>
                        <span className="font-black text-[#D97706] dark:text-[#F59E0B]">
                          {info.total.toFixed(2)} Bs.
                        </span>
                      </div>
                    ))}
                    {Object.keys(arqueoStats.desglosePorCaja).length === 0 && (
                      <p className="text-xs text-zinc-500 py-3 text-center">Sin movimientos por ventanilla.</p>
                    )}
                  </div>
                </div>
              </div>

              {arqueoConfirmado && (
                <div className="p-4 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D97706] dark:border-[#F59E0B] rounded-[2px] space-y-3 font-mono text-xs">
                  <div className="flex items-center justify-between border-b border-[var(--border-fine)] pb-2">
                    <div className="flex items-center gap-2">
                      <Check className="w-4 h-4 text-emerald-500" />
                      <strong className="text-sm uppercase text-[var(--text-main)] font-display">
                        Boleta Oficial de Cierre de Caja
                      </strong>
                    </div>
                    <span className="text-[#D97706] dark:text-[#F59E0B] font-black">
                      {arqueoConfirmado.codigoArqueo}
                    </span>
                  </div>

                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                    <div>
                      <span className="text-zinc-500 uppercase block text-xs">Fecha de Emisión:</span>
                      <strong className="text-[var(--text-main)]">{arqueoConfirmado.fechaCorte}</strong>
                    </div>
                    <div>
                      <span className="text-zinc-500 uppercase block text-xs">Hora de Cierre:</span>
                      <strong className="text-[var(--text-main)]">{arqueoConfirmado.horaCorte}</strong>
                    </div>
                    <div>
                      <span className="text-zinc-500 uppercase block text-xs">Cajero Responsable:</span>
                      <strong className="text-[var(--text-main)] truncate block">{arqueoConfirmado.cajero}</strong>
                    </div>
                    <div>
                      <span className="text-zinc-500 uppercase block text-xs">Total Balance:</span>
                      <strong className="text-emerald-600 dark:text-emerald-400 font-bold">{arqueoConfirmado.totalBs.toFixed(2)} Bs.</strong>
                    </div>
                  </div>
                </div>
              )}
            </div>
          )}
        </div>
      )}

      {modalPago && turnoEnAtencion && (
        <div className="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
          <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[3px] w-full max-w-md p-6 space-y-4 shadow-xl font-mono">
            <div className="flex items-center justify-between border-b border-[var(--border-fine)] pb-3">
              <h3 className="text-sm font-bold text-[var(--text-main)] font-sans uppercase tracking-wider">
                Procesar Recaudación en Ventanilla
              </h3>
              <button onClick={() => setModalPago(false)} className="text-[var(--text-muted)] hover:text-[var(--text-main)]">
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleProcesarPago} className="space-y-3 text-xs">
              <div>
                <label className="text-[var(--text-muted)] block mb-1 text-xs uppercase">Postulante / Estudiante</label>
                <input
                  type="text"
                  disabled
                  value={turnoEnAtencion.estudiante?.nombre_estudiante
                    ? `${turnoEnAtencion.estudiante.nombre_estudiante} ${turnoEnAtencion.estudiante.apellido_estudiante}`
                    : (typeof turnoEnAtencion.estudiante === 'string' ? turnoEnAtencion.estudiante : 'Estudiante')}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] font-bold text-xs"
                />
              </div>

              <div>
                <label className="text-[var(--text-muted)] block mb-1 text-xs uppercase">Concepto Arancelario</label>
                <select
                  value={formPago.id_tipo_pago}
                  onChange={(e) => {
                    const id = parseInt(e.target.value);
                    const concepto =
                      id === 1 ? 'Beca Militar (100% Exenta)'
                      : id === 2 ? 'Matrícula Regular Civil'
                      : id === 3 ? 'Mensualidad Civil'
                      : id === 4 ? 'Adquisición de Texto Oficial'
                      : 'Certificado de Suficiencia';
                    const monto = id === 1 ? 0 : id === 2 ? 150 : id === 3 ? 220 : id === 4 ? 180 : 80;
                    setFormPago({ ...formPago, id_tipo_pago: id, concepto, monto });
                  }}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] text-xs"
                >
                  <option value={1}>Beca Militar (100% Exenta)</option>
                  <option value={2}>Matrícula Regular Civil (150 Bs.)</option>
                  <option value={3}>Mensualidad Civil (220 Bs.)</option>
                  <option value={4}>Adquisición de Texto Oficial (180 Bs.)</option>
                  <option value={5}>Certificado de Suficiencia (80 Bs.)</option>
                </select>
              </div>

              <div>
                <label className="text-[var(--text-muted)] block mb-1 text-xs uppercase">Monto a Cobrar (Bs.)</label>
                <input
                  type="number"
                  min="0"
                  step="5"
                  value={formPago.monto}
                  onChange={(e) => setFormPago({ ...formPago, monto: parseFloat(e.target.value) || 0 })}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2 text-[var(--text-main)] font-mono text-base font-bold"
                  required
                />
              </div>

              <div className="flex items-center justify-end gap-2 pt-3 border-t border-[var(--border-fine)]">
                <button
                  type="button"
                  onClick={() => setModalPago(false)}
                  className="px-3 py-1.5 rounded-[2px] border border-[var(--border-fine)] bg-[var(--bg-surface)] text-[var(--text-muted)] font-semibold text-xs"
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  className="px-5 py-2 rounded-[2px] bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-bold text-xs uppercase tracking-wider transition shadow-sm"
                >
                  Confirmar Cobro & Comprobante
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {comprobanteEmitido && (
        <div className="fixed inset-0 bg-black/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
          <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[3px] w-full max-w-sm p-6 space-y-4 text-center shadow-xl font-mono">
            <CheckCircle2 className="w-10 h-10 text-emerald-500 mx-auto" />
            <h3 className="text-sm font-bold text-[var(--text-main)] font-sans uppercase tracking-wider">
              Comprobante Oficial de Recaudación
            </h3>
            <div className="bg-[var(--bg-surface)] p-4 rounded-[2px] border border-[var(--border-fine)] text-left text-xs space-y-1.5 font-mono">
              <p className="text-[var(--text-muted)]">N° Recibo: <strong className="text-[var(--text-main)] font-bold">{comprobanteEmitido.numero_recibo || `#${comprobanteEmitido.id_pago}`}</strong></p>
              <p className="text-[var(--text-muted)]">Concepto: <strong className="text-[var(--text-main)]">{comprobanteEmitido.concepto_pago || comprobanteEmitido.tipoPago?.nombre_tipo_pago || 'Arancel'}</strong></p>
              <p className="text-[var(--text-muted)]">Método de Pago: <strong className="text-[var(--text-main)]">{comprobanteEmitido.metodo_pago || 'N/A'}</strong></p>
              <p className="text-[var(--text-muted)]">Monto Cobrado: <strong className="text-emerald-600 dark:text-emerald-400 font-bold text-sm">{formatearMontoPago(comprobanteEmitido)}</strong></p>
              <p className="text-[var(--text-muted)]">Observación: <strong className="text-[var(--text-main)]">{comprobanteEmitido.observacion_pago || 'Sin observación'}</strong></p>
              <p className="text-[var(--text-muted)]">Fecha de Operación: <strong className="text-[var(--text-main)]">{comprobanteEmitido.fecha_pago ? new Date(comprobanteEmitido.fecha_pago).toLocaleString('es-BO') : 'N/A'}</strong></p>
            </div>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => {
                  setReciboSeleccionado(comprobanteEmitido);
                  setComprobanteEmitido(null);
                  setReporteModo('recibo');
                }}
                className="flex-1 py-2 bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-black rounded-[2px] text-xs uppercase tracking-wider shadow-sm flex items-center justify-center gap-1.5"
              >
                <Printer className="w-3.5 h-3.5" />
                Imprimir Recibo PDF
              </button>
              <button
                type="button"
                onClick={() => setComprobanteEmitido(null)}
                className="px-3 py-2 border border-[var(--border-fine)] bg-[var(--bg-surface)] text-[var(--text-main)] font-bold rounded-[2px] text-xs"
              >
                Cerrar
              </button>
            </div>
          </div>
        </div>
      )}

      <InstitutionalReportModal
        isOpen={reporteModo !== null}
        onClose={() => setReporteModo(null)}
        title={
          reporteModo === 'recibo'
            ? 'COMPROBANTE OFICIAL DE PAGO Y RECAUDACIÓN'
            : 'REPORTE DE ARQUEO Y RECAUDACIONES DE CAJA'
        }
        subtitle={
          reporteModo === 'recibo' && reciboSeleccionado
            ? `Recibo Oficial N° ${String(reciboSeleccionado.id_pago).padStart(6, '0')} · ${reciboSeleccionado.caja?.nombre_caja || 'Ventanilla'}`
            : `Ventanillas Activas · Filtro actual: ${busquedaHistorial || 'Todas las recaudaciones'}`
        }
        codigoDoc={
          reporteModo === 'recibo' && reciboSeleccionado
            ? `REC-${String(reciboSeleccionado.id_pago).padStart(6, '0')}`
            : `ARQ-${new Date().toISOString().slice(0, 10)}`
        }
        usuarioEmisor={usuario?.nombre || rolConfig.titulo}
        csvFilename={
          reporteModo === 'recibo' && reciboSeleccionado
            ? `recibo_pago_${reciboSeleccionado.id_pago}.csv`
            : `arqueo_cajas_${new Date().toISOString().slice(0, 10)}.csv`
        }
        resumen={
          reporteModo === 'recibo' && reciboSeleccionado
            ? [
                { label: 'N° Recibo', valor: reciboSeleccionado.numero_recibo || `#${reciboSeleccionado.id_pago}` },
                {
                  label: 'Estudiante / Titular',
                  valor: reciboSeleccionado.nombre_completo || `${reciboSeleccionado.estudiante?.nombre_estudiante || reciboSeleccionado.estudiante?.nombre_completo || 'Estudiante'} ${reciboSeleccionado.estudiante?.apellido_estudiante || ''}`.trim(),
                },
                { label: 'Concepto', valor: reciboSeleccionado.concepto_pago || reciboSeleccionado.tipoPago?.nombre_tipo_pago || 'Arancel' },
                { label: 'Total Pagado', valor: formatearMontoPago(reciboSeleccionado), highlight: 'emerald' },
              ]
            : [
                { label: 'Transacciones', valor: arqueoStats.totalTransacciones },
                {
                  label: 'Total Recaudado',
                  valor: `Bs. ${arqueoStats.totalBs.toFixed(2)}`,
                  highlight: 'emerald',
                },
                { label: 'Becas Exentas', valor: arqueoStats.totalBecasExentas, highlight: 'amber' },
              ]
        }
        columns={
          reporteModo === 'recibo'
            ? [
                { key: 'detalle', label: 'Concepto / Rubro' },
                { key: 'valor', label: 'Detalle Oficial', align: 'right' },
              ]
            : [
                { key: 'id_pago', label: 'Recibo #', align: 'center', render: (r) => r.numero_recibo || `#${r.id_pago}`, csvValue: (r) => r.numero_recibo || r.id_pago },
                {
                  key: 'fecha',
                  label: 'Fecha / Hora',
                  render: (r) => (r.fecha_pago ? new Date(r.fecha_pago).toLocaleString('es-BO') : 'N/A'),
                  csvValue: (r) => r.fecha_pago || 'N/A',
                },
                {
                  key: 'estudiante',
                  label: 'Estudiante / Código EIE',
                  render: (r) => `${r.nombre_completo || r.estudiante?.nombre_completo || `${r.estudiante?.nombre_estudiante || 'N/A'} ${r.estudiante?.apellido_estudiante || ''}`.trim()} (${r.codigo_eie || r.estudiante?.codigo_eie || 'N/A'})`,
                  csvValue: (r) => `${r.nombre_completo || r.estudiante?.nombre_completo || 'N/A'} (${r.codigo_eie || r.estudiante?.codigo_eie || 'N/A'})`,
                },
                {
                  key: 'concepto',
                  label: 'Concepto Arancelario',
                  render: (r) => r.concepto_pago || r.tipoPago?.nombre_tipo_pago || 'Arancel',
                  csvValue: (r) => r.concepto_pago || r.tipoPago?.nombre_tipo_pago || 'Arancel',
                },
                {
                  key: 'metodo',
                  label: 'Método / Estado',
                  render: (r) => `${r.metodo_pago || 'N/A'} · ${esBecaExentaPago(r) ? 'EXENTO_BECA' : (r.estado_pago || 'PAGADO')}`,
                  csvValue: (r) => `${r.metodo_pago || 'N/A'} - ${r.estado_pago || 'PAGADO'}`,
                },
                {
                  key: 'caja',
                  label: 'Ventanilla',
                  render: (r) => r.nombre_caja || r.caja?.nombre_caja || `Ventanilla ${r.id_caja || 1}`,
                  csvValue: (r) => r.nombre_caja || r.caja?.nombre_caja || `Ventanilla ${r.id_caja || 1}`,
                },
                {
                  key: 'monto_pago',
                  label: 'Monto (Bs.)',
                  align: 'right',
                  render: (r) => <strong>{formatearMontoPago(r)}</strong>,
                  csvValue: (r) => formatearMontoPago(r),
                },
              ]
        }
        rows={
          reporteModo === 'recibo' && reciboSeleccionado
            ? [
                { detalle: 'Número de Comprobante Oficial', valor: reciboSeleccionado.numero_recibo || `#${reciboSeleccionado.id_pago}` },
                {
                  detalle: 'Beneficiario / Estudiante',
                  valor: reciboSeleccionado.nombre_completo || `${reciboSeleccionado.estudiante?.nombre_estudiante || reciboSeleccionado.estudiante?.nombre_completo || 'Estudiante'} ${reciboSeleccionado.estudiante?.apellido_estudiante || ''}`.trim(),
                },
                { detalle: 'Código Institucional EIE', valor: reciboSeleccionado.codigo_eie || reciboSeleccionado.estudiante?.codigo_eie || 'N/A' },
                { detalle: 'Concepto de Pago', valor: reciboSeleccionado.concepto_pago || reciboSeleccionado.tipoPago?.nombre_tipo_pago || 'Arancel Académico' },
                { detalle: 'Método de Pago / Estado', valor: `${reciboSeleccionado.metodo_pago || 'N/A'} (${esBecaExentaPago(reciboSeleccionado) ? 'EXENTO_BECA' : (reciboSeleccionado.estado_pago || 'PAGADO')})` },
                { detalle: 'Observación', valor: reciboSeleccionado.observacion_pago || 'Sin observación' },
                { detalle: 'Ventanilla / Caja Operadora', valor: reciboSeleccionado.nombre_caja || reciboSeleccionado.caja?.nombre_caja || `Ventanilla ${reciboSeleccionado.id_caja || 1}` },
                { detalle: 'Fecha y Hora de Transacción', valor: reciboSeleccionado.fecha_pago ? new Date(reciboSeleccionado.fecha_pago).toLocaleString('es-BO') : 'N/A' },
                { detalle: 'IMPORTE TOTAL CANCELADO (BOLIVIANOS)', valor: formatearMontoPago(reciboSeleccionado) },
              ]
            : historialPaginado
        }
        firmas={
          reporteModo === 'recibo'
            ? [
                { nombre: usuario?.nombre || 'Cajero de Turno', cargo: 'Recibí Conforme · Tesorería EIE' },
                { nombre: 'Interesado / Estudiante', cargo: 'Entregué Conforme' },
              ]
            : undefined
        }
      />
    </div>
  );
}
