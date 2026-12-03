'use client';

import React, { useState, useEffect, useCallback } from 'react';
import Link from 'next/link';
import {
  Users,
  GraduationCap,
  Layers,
  ClipboardEdit,
  Landmark,
  Package,
  FolderTree,
  Award,
  RefreshCw,
  CheckCircle2,
  AlertTriangle,
  Timer,
  Wallet,
  BookOpen,
  Star,
  BookMarked,
  UserCheck,
  ShieldCheck,
  Clock,
  Activity,
  ChevronRight,
  Globe,
  Filter,
} from 'lucide-react';
import { useAuthRole } from '@/context/SesionContext';
import {
  FlagProgressList,
  FlagStripe,
  getIdiomaFlagTheme,
} from '@/components/workspace/GraficosSistema';

interface KpiCard {
  label: string;
  value: string | number;
  sub?: string;
  icon: any;
}

export default function DashboardSacaPage() {
  const { rolActivo, usuario, esAdmin, esJefeAcademico, esDocente, esEstudiante, esCajero, esAlmacenero } = useAuthRole();
  const esEjecutivo = esAdmin || esJefeAcademico;

  const [data, setData] = useState<any | null>(null);
  const [loading, setLoading] = useState(true);
  const [filtroIdiomaId, setFiltroIdiomaId] = useState<string>('');

  const cargarDashboard = useCallback(async (idiomaOverride?: string) => {
    setLoading(true);
    try {
      const params = new URLSearchParams();
      params.set('rol', rolActivo);

      if (rolActivo === 'ESTUDIANTE') {
        if (usuario.id_estudiante) params.set('id_estudiante', usuario.id_estudiante.toString());
        if (usuario.email) params.set('email', usuario.email);
        if (usuario.ci) params.set('ci', usuario.ci);
      } else if (rolActivo === 'DOCENTE') {
        if (usuario.id_docente) params.set('id_docente', usuario.id_docente.toString());
        if (usuario.email) params.set('email', usuario.email);
      } else if (esEjecutivo) {
        const idm = idiomaOverride !== undefined ? idiomaOverride : filtroIdiomaId;
        if (idm) params.set('id_idioma', idm);
      }

      const res = await fetch(`/api/v1/dashboard?${params.toString()}`);
      if (res.ok) {
        const d = await res.json();
        setData(d);
      }
    } catch (e) {
      setData(null);
    } finally {
      setLoading(false);
    }
  }, [rolActivo, usuario.id_estudiante, usuario.id_docente, usuario.email, usuario.ci, esEjecutivo, filtroIdiomaId]);

  useEffect(() => {
    cargarDashboard();
  }, [cargarDashboard]);

  const handleIdiomaFilterChange = (val: string) => {
    setFiltroIdiomaId(val);
    cargarDashboard(val);
  };

  const renderTopBar = (badgeLabel: string, extraControls?: React.ReactNode) => (
    <div className="min-h-[36px] lg:h-9 shrink-0 flex flex-wrap lg:flex-nowrap items-center justify-between gap-2 px-2.5 sm:px-3 py-1.5 lg:py-0 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px]">
      <div className="flex items-center gap-2 min-w-0">
        <div className="flex items-center gap-1.5 px-2 py-0.5 rounded-[2px] bg-[var(--military-green-subtle)] border border-[var(--border-accent)] text-[var(--military-green-primary)] dark:text-[var(--military-gold-primary)] font-mono text-[10.5px] font-bold shrink-0">
          <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
          <span>{badgeLabel}</span>
        </div>

        <div className="hidden sm:block h-3.5 w-[1px] bg-[var(--border-fine)] shrink-0" />

        <div className="flex items-center gap-1.5 text-xs truncate">
          <span className="font-bold text-[var(--text-main)] truncate font-sans">
            {usuario.nombre || 'Usuario SACA'}
          </span>
          <span className="text-[10px] text-[var(--text-muted)] font-mono hidden md:inline">
            [{rolActivo} • GESTIÓN {data?.gestion_activa || new Date().getFullYear()}]
          </span>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-2 shrink-0 w-full sm:w-auto justify-end">
        {extraControls}
        <button
          onClick={() => cargarDashboard()}
          disabled={loading}
          className="btn btn-secondary flex items-center gap-1.5 text-[10.5px] px-2.5 py-1 rounded-[2px]"
          title="Refrescar telemetría"
        >
          <RefreshCw className={`w-3 h-3 ${loading ? 'animate-spin' : ''}`} />
          <span className="hidden sm:inline">Sincronizar</span>
        </button>
      </div>
    </div>
  );

  const renderKpiRibbon = (cards: KpiCard[]) => (
    <div className="lg:h-16 shrink-0 border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)] shadow-xs lg:overflow-hidden">
      <div
        className={`grid lg:h-full divide-y sm:divide-y-0 divide-x divide-[var(--border-fine)] ${
          cards.length <= 4 ? 'grid-cols-2 md:grid-cols-4' : 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-6'
        }`}
      >
        {cards.map((kpi, i) => {
          const Icon = kpi.icon;
          return (
            <div
              key={i}
              className="px-2.5 sm:px-3 py-2 lg:py-1.5 flex flex-col justify-between bg-[var(--bg-card)] hover:bg-[var(--bg-surface)]/60 transition-colors"
            >
              <div className="flex items-center justify-between text-[var(--text-muted)]">
                <span className="text-[9.5px] font-bold uppercase tracking-wider truncate font-sans">
                  {kpi.label}
                </span>
                <Icon className="w-3 h-3 text-[var(--color-accent)] shrink-0" />
              </div>
              <div className="flex items-baseline justify-between gap-1 mt-1 lg:mt-0">
                <p className="text-lg sm:text-xl font-black font-mono text-[var(--text-main)] leading-none tabular-nums">
                  {kpi.value}
                </p>
                {kpi.sub && (
                  <span className="text-[9.5px] text-[var(--text-muted)] font-mono truncate text-right">
                    {kpi.sub}
                  </span>
                )}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );

  if (esEstudiante) {
    const est = data?.estudiante_personal;
    const cursos = est?.cursos || [];
    const promedioVal =
      est?.promedio_general !== null && est?.promedio_general !== undefined ? est.promedio_general : '--';
    const asistenciaVal =
      est?.asistencia_porcentaje !== null && est?.asistencia_porcentaje !== undefined
        ? `${est.asistencia_porcentaje}%`
        : '--';

    const kpisEst: KpiCard[] = [
      { label: 'Mis Cursos', value: est?.mis_cursos_count ?? 0, sub: 'Inscritos activos', icon: BookOpen },
      { label: 'Mi Promedio', value: promedioVal, sub: promedioVal !== '--' ? 'Promedio ponderado' : 'Sin notas aún', icon: Star },
      { label: 'Mi Asistencia', value: asistenciaVal, sub: cursos.length > 0 ? 'Control en aula' : 'Sin cursos', icon: CheckCircle2 },
      { label: 'Matrícula', value: cursos.length > 0 ? 'Vigente' : 'Pendiente', sub: est?.codigo_eie || 'EIE', icon: ShieldCheck },
    ];

    return (
      <div className="min-h-0 lg:h-full w-full flex flex-col gap-2 p-2 sm:p-2.5 lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)] select-none">
        {renderTopBar('SACA // MI FICHA ACADÉMICA')}
        {renderKpiRibbon(kpisEst)}

        {est?.es_mejor_promedio && (
          <div className="shrink-0 px-3 py-2 rounded-[2px] bg-amber-500/15 border border-amber-500/50 flex flex-wrap items-center justify-between gap-2 text-xs">
            <div className="flex items-center gap-2 text-amber-700 dark:text-amber-300 font-bold">
              <Star className="w-4 h-4 fill-amber-500 text-amber-500 shrink-0" />
              <span>¡CUADRO DE HONOR INSTITUCIONAL!</span>
            </div>
            <div className="flex flex-wrap items-center gap-1.5">
              {(est.mejor_promedio_badges || []).map((badge: string, idx: number) => (
                <span
                  key={idx}
                  className="px-2 py-0.5 rounded-[2px] bg-amber-500 text-zinc-950 font-mono text-[10.5px] font-black"
                >
                  ★ {badge}
                </span>
              ))}
            </div>
          </div>
        )}

        <div className="lg:flex-1 min-h-0 grid grid-cols-12 gap-2.5 lg:overflow-hidden">
          <div className="col-span-12 md:col-span-7 lg:col-span-8 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col lg:overflow-hidden shadow-xs">
            <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
              <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5">
                <BookOpen className="w-3.5 h-3.5 text-[var(--color-accent)]" />
                Mis Cursos, Notas y Asistencia
              </span>
              <span className="text-[10px] font-mono text-[var(--text-muted)]">
                {cursos.length} curso(s) activos
              </span>
            </div>

            <div className="flex-1 min-h-0 overflow-y-auto space-y-2 mt-2 pr-1">
              {cursos.length === 0 ? (
                <div className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                  No cuenta con matrículas activas registradas para esta gestión.
                </div>
              ) : (
                cursos.map((c: any) => {
                  const flagTheme = getIdiomaFlagTheme(c.idioma);
                  return (
                    <div
                      key={c.id_inscripcion}
                      className="p-2.5 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-2"
                    >
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 min-w-0">
                          <FlagStripe gradient={flagTheme.gradient} pais={flagTheme.pais} size="sm" />
                          <div>
                            <h4 className="text-xs font-bold text-[var(--text-main)]">
                              {c.idioma} — {c.nivel} ({c.codigo_paralelo})
                            </h4>
                            <p className="text-[10.5px] font-mono text-[var(--text-muted)]">
                              Docente: {c.docente} • {c.aula} • {c.horario}
                            </p>
                          </div>
                        </div>
                        <div className="flex items-center gap-2 font-mono text-xs shrink-0">
                          <span className="px-2 py-0.5 rounded bg-[var(--bg-card)] border border-[var(--border-fine)]">
                            Prom: <strong className="text-[var(--color-accent)]">{c.promedio_curso ?? '—'}</strong>
                          </span>
                          <span className="px-2 py-0.5 rounded bg-[var(--bg-card)] border border-[var(--border-fine)]">
                            Asist: <strong className="text-emerald-600 dark:text-emerald-400">{c.asistencia_curso}%</strong>
                          </span>
                        </div>
                      </div>

                      {c.libros && c.libros.length > 0 && (
                        <div className="flex flex-wrap gap-1.5 pt-1 border-t border-[var(--border-fine)]">
                          {c.libros.map((lib: any, idx: number) => (
                            <span
                              key={idx}
                              className="px-2 py-0.5 rounded-[2px] text-[10px] font-mono bg-[var(--bg-card)] border border-[var(--border-fine)] text-[var(--text-main)]"
                            >
                              {lib.libro}: <strong>{lib.nota_final ?? lib.estado}</strong>
                            </span>
                          ))}
                        </div>
                      )}
                    </div>
                  );
                })
              )}
            </div>
          </div>

          <div className="col-span-12 md:col-span-5 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col justify-between gap-3 lg:overflow-hidden shadow-xs">
            <div className="space-y-3">
              <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)]">
                <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5">
                  <ShieldCheck className="w-3.5 h-3.5 text-[var(--color-accent)]" />
                  Mi Expediente & Pagos
                </span>
              </div>

              <div className="p-2.5 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-1 text-xs font-mono">
                <div className="flex justify-between">
                  <span className="text-[var(--text-muted)]">Código EIE:</span>
                  <strong className="text-[var(--color-accent)]">{est?.codigo_eie || '—'}</strong>
                </div>
                <div className="flex justify-between">
                  <span className="text-[var(--text-muted)]">C.I.:</span>
                  <strong className="text-[var(--text-main)]">{est?.ci || usuario.ci}</strong>
                </div>
                <div className="flex justify-between">
                  <span className="text-[var(--text-muted)]">Pagos registrados:</span>
                  <strong className="text-[var(--text-main)]">{est?.pagos_resumen?.total_pagos ?? 0}</strong>
                </div>
                <div className="flex justify-between">
                  <span className="text-[var(--text-muted)]">Total abonado:</span>
                  <strong className="text-emerald-600 dark:text-emerald-400">
                    Bs {est?.pagos_resumen?.total_abonado_bs ?? 0}
                  </strong>
                </div>
              </div>
            </div>

            <div className="space-y-1.5 pt-2 border-t border-[var(--border-fine)]">
              <Link href="/calificaciones" className="btn btn-primary w-full text-xs py-1.5 justify-center">
                <Award className="w-3.5 h-3.5" /> Mis Calificaciones
              </Link>
              <Link href="/inscripciones" className="btn btn-secondary w-full text-xs py-1.5 justify-center">
                <ClipboardEdit className="w-3.5 h-3.5" /> Mis Inscripciones
              </Link>
              <Link href="/cajas" className="btn btn-secondary w-full text-xs py-1.5 justify-center">
                <Landmark className="w-3.5 h-3.5" /> Turnos en Caja
              </Link>
            </div>
          </div>
        </div>
      </div>
    );
  }

  if (esDocente) {
    const doc = data?.docente_personal;
    const cursos = doc?.cursos || [];
    const honorLocal = data?.cuadro_honor || [];

    const kpisDoc: KpiCard[] = [
      { label: 'Mis Paralelos', value: doc?.mis_paralelos_count ?? 0, sub: 'Asignados vigentes', icon: Layers },
      { label: 'Mis Estudiantes', value: doc?.estudiantes_en_aula ?? 0, sub: 'En mis cursos', icon: Users },
      {
        label: 'Promedio Cursos',
        value: doc?.promedio_cursos !== null && doc?.promedio_cursos !== undefined ? doc.promedio_cursos : '--',
        sub: doc?.asistencia_promedio ? `${doc.asistencia_promedio}% asist.` : 'Evaluación',
        icon: Award,
      },
      {
        label: 'Relevo 15 Días',
        value: `${doc?.rotacion_restante_dias ?? 15} días`,
        sub: `${doc?.calificaciones_pendientes ?? 0} eval. pendientes`,
        icon: Clock,
      },
    ];

    return (
      <div className="min-h-0 lg:h-full w-full flex flex-col gap-2 p-2 sm:p-2.5 lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)] select-none">
        {renderTopBar('SACA // PANEL DOCENTE')}
        {renderKpiRibbon(kpisDoc)}

        <div className="lg:flex-1 min-h-0 grid grid-cols-12 gap-2.5 lg:overflow-hidden">
          <div className="col-span-12 md:col-span-7 lg:col-span-7 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col lg:overflow-hidden shadow-xs">
            <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[var(--border-fine)] shrink-0">
              <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5">
                <Layers className="w-3.5 h-3.5 text-[var(--color-accent)]" />
                Mis Paralelos Asignados ({cursos.length})
              </span>
              <span className="text-[10px] font-mono text-[var(--text-muted)]">
                Idiomas: {(doc?.idiomas || []).join(', ') || 'Asignados'}
              </span>
            </div>

            <div className="flex-1 min-h-0 overflow-x-auto lg:overflow-y-auto mt-2">
              <table className="compact-table min-w-[480px]">
                <thead>
                  <tr>
                    <th>Paralelo & Idioma</th>
                    <th>Aula / Horario</th>
                    <th className="text-center">Alumnos</th>
                    <th className="text-center">Prom.</th>
                    <th className="text-right">Asist.</th>
                  </tr>
                </thead>
                <tbody>
                  {cursos.map((c: any) => {
                    const f = getIdiomaFlagTheme(c.idioma);
                    return (
                      <tr key={c.id_paralelo}>
                        <td>
                          <div className="font-bold text-xs text-[var(--text-main)] flex items-center gap-1.5">
                            <FlagStripe gradient={f.gradient} pais={f.pais} size="xs" />
                            <span className="font-mono">{c.codigo_paralelo}</span>
                          </div>
                          <span className="text-[10px] font-mono text-[var(--text-muted)]">
                            {c.idioma} • {c.nivel}
                          </span>
                        </td>
                        <td className="text-[11px] font-mono text-[var(--text-muted)]">
                          <div>{c.aula}</div>
                          <div className="text-[10px]">{c.horario}</div>
                        </td>
                        <td className="text-center font-mono font-bold">{c.inscritos}</td>
                        <td className="text-center font-mono font-bold text-[var(--color-accent)]">
                          {c.promedio_curso ?? '—'}
                        </td>
                        <td className="text-right font-mono font-bold text-emerald-600 dark:text-emerald-400">
                          {c.asistencia_curso}%
                        </td>
                      </tr>
                    );
                  })}
                  {cursos.length === 0 && (
                    <tr>
                      <td colSpan={5} className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                        No tiene paralelos asignados en este ciclo.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          <div className="col-span-12 md:col-span-5 lg:col-span-5 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col justify-between gap-2 lg:overflow-hidden shadow-xs">
            <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
              <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5">
                <Star className="w-3.5 h-3.5 text-amber-500 fill-amber-500" />
                Mejores Estudiantes en Mis Cursos
              </span>
            </div>

            <div className="flex-1 min-h-0 overflow-y-auto space-y-1.5 my-2 pr-1">
              {honorLocal.length === 0 ? (
                <p className="text-xs font-mono text-[var(--text-muted)] p-4 text-center">
                  Aún no hay evaluaciones aprobadas (&ge;71) en sus paralelos.
                </p>
              ) : (
                honorLocal.map((h: any) => {
                  const f = getIdiomaFlagTheme(h.idioma);
                  return (
                    <div
                      key={`${h.id_idioma}-${h.id_estudiante}`}
                      className="p-2 rounded-[2px] bg-[var(--bg-surface)] border border-amber-500/40 dark:border-amber-500/60 flex items-center justify-between gap-2 text-xs"
                    >
                      <div className="min-w-0">
                        <div className="flex items-center gap-1.5 font-bold text-[var(--text-main)] truncate">
                          <span className="text-amber-500">★</span>
                          <span className="truncate">{h.nombre_completo}</span>
                        </div>
                        <span className="text-[10px] font-mono text-amber-600 dark:text-amber-400 font-bold flex items-center gap-1">
                          <FlagStripe gradient={f.gradient} pais={f.pais} size="xs" /> {h.badge}
                        </span>
                      </div>
                      <span className="font-mono font-black text-sm text-emerald-600 dark:text-emerald-400 shrink-0">
                        {h.promedio}
                      </span>
                    </div>
                  );
                })
              )}
            </div>

            <div className="grid grid-cols-3 gap-1.5 pt-2 border-t border-[var(--border-fine)] shrink-0">
              <Link href="/paralelos" className="btn btn-secondary text-[10.5px] py-1.5 justify-center">
                <Layers className="w-3 h-3" /> Paralelos
              </Link>
              <Link href="/calificaciones" className="btn btn-primary text-[10.5px] py-1.5 justify-center">
                <Award className="w-3 h-3" /> Calificar
              </Link>
              <Link href="/asistencia" className="btn btn-secondary text-[10.5px] py-1.5 justify-center">
                <UserCheck className="w-3 h-3" /> Asistencia
              </Link>
            </div>
          </div>
        </div>
      </div>
    );
  }

  if (esCajero) {
    const cajas = data?.kpis?.cajas || {};
    const fin = data?.kpis?.financiero || {};
    const cajasDetalle = data?.cajas_detalle || [];

    const kpisCajero: KpiCard[] = [
      { label: 'En Sala de Espera', value: cajas.en_espera ?? 0, sub: 'Turnos activos', icon: Timer },
      { label: 'Atendidos Hoy', value: cajas.atendidas_hoy ?? 0, sub: `${cajas.promedio_espera_minutos ?? 4.5} min prom.`, icon: CheckCircle2 },
      { label: 'Ingresos Hoy', value: `Bs ${fin.ingresos_hoy_bs ?? 0}`, sub: `Mes: Bs ${fin.ingresos_mes_bs ?? 0}`, icon: Wallet },
      { label: 'Ventanillas', value: cajas.ventanillas_activas ?? cajasDetalle.length, sub: 'Operativas', icon: Landmark },
    ];

    return (
      <div className="min-h-0 lg:h-full w-full flex flex-col gap-2 p-2 sm:p-2.5 lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)] select-none">
        {renderTopBar('SACA // CAJAS Y RECAUDACIONES')}
        {renderKpiRibbon(kpisCajero)}

        <div className="lg:flex-1 min-h-0 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 sm:p-4 flex flex-col justify-between lg:overflow-hidden shadow-xs">
          <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)]">
            <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5">
              <Landmark className="w-4 h-4 text-[var(--color-accent)]" />
              Estado de Ventanillas de Atención
            </span>
            <Link href="/cajas" className="btn btn-primary text-xs px-3 py-1">
              Ir a Consola de Cajas &rarr;
            </Link>
          </div>

          <div className="flex-1 min-h-0 overflow-y-auto grid grid-cols-1 md:grid-cols-3 gap-3 my-3">
            {cajasDetalle.map((c: any) => (
              <div
                key={c.id_caja}
                className="p-3 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] flex flex-col justify-between"
              >
                <div>
                  <h4 className="font-bold text-sm text-[var(--text-main)]">{c.nombre_caja}</h4>
                  <p className="text-[11px] text-[var(--text-muted)] font-mono">{c.ubicacion_caja}</p>
                </div>
                <div className="grid grid-cols-2 gap-2 pt-3 mt-3 border-t border-[var(--border-fine)] font-mono text-xs">
                  <div>
                    <span className="text-[10px] text-[var(--text-muted)] block">EN ESPERA</span>
                    <strong className="text-lg text-amber-500">{c.en_espera}</strong>
                  </div>
                  <div>
                    <span className="text-[10px] text-[var(--text-muted)] block">ATENDIDOS HOY</span>
                    <strong className="text-lg text-emerald-500">{c.atendidas_hoy}</strong>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    );
  }

  if (esAlmacenero) {
    const alm = data?.kpis?.almacen || {};
    const alertas = data?.almacen_alertas || [];

    const kpisAlmacen: KpiCard[] = [
      { label: 'Stock Total', value: alm.total_unidades ?? 0, sub: 'Unidades en depósito', icon: Package },
      { label: 'Alertas ROP', value: alm.alertas_reorden ?? 0, sub: 'Bajo umbral', icon: AlertTriangle },
      { label: 'Salidas del Mes', value: alm.salidas_mes ?? 0, sub: 'Entregas registradas', icon: BookMarked },
      { label: 'Pedidos Pendientes', value: alm.pedidos_pendientes ?? 0, sub: `${alm.titulos_activos ?? 0} títulos activos`, icon: BookOpen },
    ];

    return (
      <div className="min-h-0 lg:h-full w-full flex flex-col gap-2 p-2 sm:p-2.5 lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)] select-none">
        {renderTopBar('SACA // ALMACÉN E INVENTARIO')}
        {renderKpiRibbon(kpisAlmacen)}

        <div className="lg:flex-1 min-h-0 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col lg:overflow-hidden shadow-xs">
          <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[var(--border-fine)] shrink-0">
            <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5">
              <AlertTriangle className="w-4 h-4 text-amber-500" />
              Textos en Alerta de Reorden (ROP)
            </span>
            <Link href="/almacen" className="btn btn-primary text-xs px-3 py-1">
              Ir a Gestión de Almacén &rarr;
            </Link>
          </div>

          <div className="flex-1 min-h-0 overflow-x-auto lg:overflow-y-auto mt-2">
            <table className="compact-table min-w-[460px]">
              <thead>
                <tr>
                  <th>Texto Guía</th>
                  <th>Idioma</th>
                  <th className="text-center">Stock Actual</th>
                  <th className="text-center">ROP</th>
                  <th className="text-right">Mínimo</th>
                </tr>
              </thead>
              <tbody>
                {alertas.map((a: any) => (
                  <tr key={a.id_almacen_libro}>
                    <td className="font-bold text-[var(--text-main)]">{a.libro}</td>
                    <td className="font-mono text-xs text-[var(--text-muted)]">{a.idioma}</td>
                    <td className="text-center font-mono font-black text-red-500">{a.stock_actual}</td>
                    <td className="text-center font-mono text-amber-500 font-bold">{a.punto_reorden}</td>
                    <td className="text-right font-mono text-[var(--text-muted)]">{a.stock_minimo}</td>
                  </tr>
                ))}
                {alertas.length === 0 && (
                  <tr>
                    <td colSpan={5} className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                      Todo el inventario bibliográfico se encuentra sobre el punto de reorden.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      </div>
    );
  }

  const kpis = data?.kpis || {};
  const idiomasCatalogo: any[] = data?.idiomas_catalogo || [];
  const metricasIdiomas: any[] = data?.metricas_idiomas || [];
  const cuadroHonor: any[] = data?.cuadro_honor || [];
  const planesOficiales: any[] = data?.planes_oficiales || [];
  const actividadReciente: any[] = data?.actividad_reciente || [];

  const selectedIdNum = filtroIdiomaId ? parseInt(filtroIdiomaId, 10) : null;

  const kpiCardsEjecutivo: KpiCard[] = [
    {
      label: 'Estudiantes',
      value: kpis?.estudiantes?.total ?? 0,
      sub: `${kpis?.estudiantes?.militares ?? 0} mil. • ${kpis?.estudiantes?.civiles ?? 0} civ.`,
      icon: Users,
    },
    {
      label: 'Docentes Activos',
      value: kpis?.docentes?.activos ?? 0,
      sub: `${kpis?.docentes?.alertas_rotacion_15d ?? 0} alertas 15d`,
      icon: GraduationCap,
    },
    { label: 'Paralelos', value: kpis?.paralelos?.activos ?? 0, sub: 'Cursos vigentes', icon: Layers },
    { label: 'Inscripciones', value: kpis?.inscripciones?.activas ?? 0, sub: 'Matrículas activas', icon: ClipboardEdit },
    {
      label: 'Recaudación Mes',
      value: `Bs ${kpis?.financiero?.ingresos_mes_bs ?? 0}`,
      sub: `${kpis?.cajas?.en_espera ?? 0} en espera`,
      icon: Landmark,
    },
    {
      label: 'Stock Textos',
      value: kpis?.almacen?.total_unidades ?? 0,
      sub: `${kpis?.almacen?.alertas_reorden ?? 0} bajo ROP`,
      icon: Package,
    },
  ];

  const estudiantesPorIdiomaItems = metricasIdiomas.map((m) => ({
    id: m.id_idioma,
    idioma: m.nombre_idioma,
    value: m.estudiantes,
    percent: m.porcentaje_est,
    sublabel: getIdiomaFlagTheme(m.nombre_idioma).pais,
  }));

  const docentesPorIdiomaItems = metricasIdiomas.map((m) => ({
    id: m.id_idioma,
    idioma: m.nombre_idioma,
    value: m.docentes,
    sublabel: `${m.docentes_asignados} en aula`,
  }));

  const filterControl = (
    <div className="flex items-center gap-1.5 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] px-2 py-0.5">
      <Filter className="w-3 h-3 text-[var(--color-accent)] shrink-0" />
      <select
        aria-label="Filtrar métricas por idioma"
        value={filtroIdiomaId}
        onChange={(e) => handleIdiomaFilterChange(e.target.value)}
        className="bg-transparent text-[11px] font-mono font-bold text-[var(--text-main)] outline-none cursor-pointer"
      >
        <option value="">Todos los idiomas</option>
        {idiomasCatalogo.map((idm) => (
          <option key={idm.id_idioma} value={idm.id_idioma}>
            {getIdiomaFlagTheme(idm.nombre_idioma).flag} {idm.nombre_idioma}
          </option>
        ))}
      </select>
    </div>
  );

  return (
    <div className="min-h-0 lg:h-full w-full flex flex-col gap-2 p-2 sm:p-2.5 lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)] select-none">
      {renderTopBar('SACA // COCKPIT EJECUTIVO', filterControl)}
      {renderKpiRibbon(kpiCardsEjecutivo)}

      {filtroIdiomaId && (() => {
        const idmSelec = idiomasCatalogo.find((i: any) => String(i.id_idioma) === filtroIdiomaId);
        const fTheme = idmSelec ? getIdiomaFlagTheme(idmSelec.nombre_idioma) : null;
        return fTheme ? (
          <div className="shrink-0 flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 rounded-[2px] border text-xs font-mono" style={{ background: fTheme.gradient + '22', borderColor: fTheme.accent + '55' }}>
            <div className="flex items-center gap-2 font-bold" style={{ color: fTheme.accent }}>
              <FlagStripe gradient={fTheme.gradient} pais={fTheme.pais} size="sm" />
              <span>FILTRO ACTIVO: {idmSelec?.nombre_idioma?.toUpperCase()}</span>
              <span className="text-[var(--text-muted)] font-normal">— mostrando métricas del idioma seleccionado</span>
            </div>
            <button
              onClick={() => handleIdiomaFilterChange('')}
              className="flex items-center gap-1 px-2.5 py-0.5 rounded-[2px] bg-[var(--bg-card)] border border-[var(--border-fine)] text-[var(--text-muted)] hover:text-[var(--text-main)] hover:border-[var(--color-accent)] transition-colors font-bold text-[10.5px]"
            >
              × Ver todos los idiomas
            </button>
          </div>
        ) : null;
      })()}

      <div className="lg:flex-1 min-h-0 grid grid-cols-12 gap-2.5 lg:overflow-hidden">

        <div className="col-span-12 md:col-span-6 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-2.5 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-1.5 mb-1.5 border-b border-[var(--border-fine)] shrink-0">
            <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5 font-sans">
              <Globe className="w-3.5 h-3.5 text-[var(--color-accent)]" />
              Estudiantes por Idioma
            </span>
            <span className="text-[10px] font-mono text-[var(--text-muted)]">
              {selectedIdNum ? 'FILTRADO' : `${metricasIdiomas.length} IDIOMAS`}
            </span>
          </div>

          <div className="flex-1 min-h-0 flex flex-col overflow-hidden">
            {metricasIdiomas.length > 0 ? (
              <FlagProgressList
                items={estudiantesPorIdiomaItems}
                unit="est."
                selectedIdiomaId={selectedIdNum}
                onSelectIdioma={(id) => handleIdiomaFilterChange(selectedIdNum === id ? '' : String(id))}
              />
            ) : (
              <div className="flex-1 flex items-center justify-center text-xs font-mono text-[var(--text-muted)]">
                Sin matrículas registradas.
              </div>
            )}
          </div>

          <div className="pt-1.5 border-t border-[var(--border-fine)] flex items-center justify-between text-[10px] font-mono text-[var(--text-muted)] shrink-0">
            <span>Clic en idioma para filtrar</span>
            <span className="text-emerald-600 dark:text-emerald-400 font-bold">● EN LÍNEA</span>
          </div>
        </div>

        <div className="col-span-12 md:col-span-6 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-2.5 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-1.5 mb-1.5 border-b border-[var(--border-fine)] shrink-0">
            <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5 font-sans">
              <GraduationCap className="w-3.5 h-3.5 text-[var(--color-accent)]" />
              Docentes por Idioma
            </span>
            <span className="text-[10px] font-mono text-[var(--text-muted)]">
              HABILITADOS / AULA
            </span>
          </div>

          <div className="flex-1 min-h-0 flex flex-col overflow-hidden">
            {metricasIdiomas.length > 0 ? (
              <FlagProgressList
                items={docentesPorIdiomaItems}
                unit="doc."
                selectedIdiomaId={selectedIdNum}
                onSelectIdioma={(id) => handleIdiomaFilterChange(selectedIdNum === id ? '' : String(id))}
              />
            ) : (
              <div className="flex-1 flex items-center justify-center text-xs font-mono text-[var(--text-muted)]">
                Sin docentes habilitados.
              </div>
            )}
          </div>

          <div className="pt-1.5 border-t border-[var(--border-fine)] flex items-center justify-between text-[10px] font-mono text-[var(--text-muted)] shrink-0">
            <span>Rotación cada 15 días</span>
            <Link href="/docentes" className="text-[var(--color-accent)] hover:underline font-bold">
              Ver Plantel &rarr;
            </Link>
          </div>
        </div>

        <div className="col-span-12 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-2.5 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-1.5 mb-1.5 border-b border-[var(--border-fine)] shrink-0">
            <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5 font-sans">
              <Star className="w-3.5 h-3.5 text-amber-500 fill-amber-500" />
              Cuadro de Honor por Idioma
            </span>
            <span className="text-[9.5px] px-1.5 py-0.2 rounded-[2px] bg-amber-500/15 text-amber-700 dark:text-amber-300 font-mono font-bold border border-amber-500/30">
              NOTA &ge; 71
            </span>
          </div>

          <div className="flex-1 min-h-0 overflow-y-auto space-y-1.5 pr-1">
            {cuadroHonor.length === 0 ? (
              <div className="p-6 text-center text-xs font-mono text-[var(--text-muted)]">
                Aún no se registran promedios vigentes aprobatorios (&ge; 71 pts) en este filtro.
              </div>
            ) : (
              cuadroHonor.map((h: any) => {
                const f = getIdiomaFlagTheme(h.idioma);
                return (
                  <div
                    key={`${h.id_idioma}-${h.id_estudiante}`}
                    className="p-2 rounded-[2px] bg-[var(--bg-surface)] border border-amber-500/40 dark:border-amber-500/60 flex items-center justify-between gap-2 text-xs"
                  >
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-1.5 font-bold text-[var(--text-main)] truncate">
                        <span className="text-amber-500 text-sm leading-none shrink-0" title="Mejor Promedio">★</span>
                        <span className="truncate">{h.nombre_completo}</span>
                      </div>
                      <div className="flex items-center gap-1.5 mt-0.5 flex-wrap">
                        <span className="px-1.5 py-0.2 rounded-[2px] bg-amber-500/20 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/40 dark:border-amber-500/60 font-mono text-[9.5px] font-black flex items-center gap-1.5">
                          <span className="text-sm leading-none shrink-0" aria-hidden="true" title={f.pais}>{f.flag}</span> {h.badge}
                        </span>
                      </div>
                    </div>
                    <div className="text-right shrink-0">
                      <span className="font-mono font-black text-sm text-emerald-600 dark:text-emerald-400 tabular-nums">
                        {h.promedio}
                      </span>
                      <span className="block text-[9px] font-mono text-[var(--text-muted)]">PTS</span>
                    </div>
                  </div>
                );
              })
            )}
          </div>

          <div className="pt-1.5 border-t border-[var(--border-fine)] grid grid-cols-2 gap-1.5 shrink-0">
            <Link href="/calificaciones" className="btn btn-secondary text-[10px] font-bold py-1 justify-center">
              <Award className="w-3 h-3 text-[var(--color-accent)]" /> Calificaciones
            </Link>
            <Link href="/estudiantes" className="btn btn-secondary text-[10px] font-bold py-1 justify-center">
              <Users className="w-3 h-3 text-[var(--color-accent)]" /> Estudiantes
            </Link>
          </div>
        </div>
      </div>

      <div className="lg:h-40 shrink-0 grid grid-cols-12 gap-2.5 lg:overflow-hidden">
        <div className="col-span-12 md:col-span-7 lg:col-span-7 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-2.5 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-1 border-b border-[var(--border-fine)]">
            <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5 font-sans">
              <FolderTree className="w-3.5 h-3.5 text-[var(--color-accent)]" />
              Programas Oficiales (CEDMIL)
            </span>
            <Link href="/estructura" className="text-[10px] font-mono text-[var(--color-accent)] hover:underline font-bold">
              Estructura Curricular &rarr;
            </Link>
          </div>

          <div className="flex-1 min-h-0 overflow-x-auto lg:overflow-y-auto">
            <table className="w-full min-w-[420px] text-left border-collapse text-xs">
              <thead>
                <tr className="border-b border-[var(--border-fine)] text-[10px] font-mono text-[var(--text-muted)] uppercase">
                  <th className="py-1 px-2">Idioma</th>
                  <th className="py-1 px-2">Programa</th>
                  <th className="py-1 px-2">Niveles</th>
                  <th className="py-1 px-2 text-right">Estado</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-fine)] font-mono text-[11px]">
                {planesOficiales.map((plan: any, idx: number) => (
                  <tr key={plan.id_programa || idx} className="hover:bg-[var(--bg-surface)]/60 transition-colors">
                    <td className="py-1 px-2 font-bold text-[var(--color-accent)]">
                      <span className="flex items-center gap-1.5">
                        <FlagStripe gradient={getIdiomaFlagTheme(plan.idioma).gradient} pais={getIdiomaFlagTheme(plan.idioma).pais} size="xs" />
                        {plan.codigo}
                      </span>
                    </td>
                    <td className="py-1 px-2 font-sans font-semibold text-[var(--text-main)] truncate max-w-[200px]">
                      {plan.nombre}
                    </td>
                    <td className="py-1 px-2 text-[var(--text-muted)] text-[10px]">{plan.niveles}</td>
                    <td className="py-1 px-2 text-right">
                      <span className="text-[9.5px] px-1.5 py-0.5 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] text-[var(--text-main)] font-bold">
                        {plan.estado}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        <div className="col-span-12 md:col-span-5 lg:col-span-5 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-2.5 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-1 border-b border-[var(--border-fine)]">
            <span className="text-[11px] font-bold uppercase tracking-wider text-[var(--text-main)] flex items-center gap-1.5 font-sans">
              <Activity className="w-3.5 h-3.5 text-[var(--color-accent)]" />
              Auditoría en Vivo
            </span>
            <Link href="/logs" className="text-[10px] font-mono text-[var(--color-accent)] hover:underline font-bold">
              Ver Logs &rarr;
            </Link>
          </div>

          <div className="flex-1 min-h-0 overflow-y-auto space-y-1 pr-1 py-1">
            {actividadReciente.map((act: any) => (
              <div
                key={act.id}
                className="p-1 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] flex items-center justify-between text-xs font-mono"
              >
                <div className="flex items-center gap-2 min-w-0">
                  <span className="text-[10px] text-[var(--color-accent)] font-bold shrink-0">
                    {act.hora}
                  </span>
                  <div className="min-w-0 truncate">
                    <span className="text-[10.5px] text-[var(--text-main)] font-sans font-medium truncate">
                      {act.accion}
                    </span>
                    <span className="text-[9.5px] text-[var(--text-muted)] ml-1.5">• {act.usuario}</span>
                  </div>
                </div>
                <ChevronRight className="w-3 h-3 text-[var(--text-muted)] shrink-0 ml-1" />
              </div>
            ))}
            {actividadReciente.length === 0 && (
              <div className="p-4 text-center text-xs font-mono text-[var(--text-muted)]">
                Sin eventos recientes de auditoría.
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
