'use client';

import React, { useState, useMemo, useEffect, useCallback } from 'react';
import {
  TrendingUp,
  Activity,
  FileText,
  Users,
  AlertTriangle,
  RefreshCw,
} from 'lucide-react';
import InstitutionalReportModal, {
  ReportColumn,
  ReportSummaryItem,
} from '@/components/workspace/ModalReporte';
import { useAuthRole } from '@/context/SesionContext';

interface PuntoDato {
  id: number;
  x: number;
  y: number;
  etiqueta?: string;
}

interface CalificacionRegistro {
  libro: number;
  nombre_libro?: string;
  nota: number;
}

interface IdiomaOpt {
  id_idioma: number;
  nombre_idioma: string;
}

interface LibroCatalogoMon {
  id_libro: number;
  numero_libro: number;
  nombre_libro: string;
  id_nivel: number;
  numero_nivel?: number;
  nombre_nivel: string;
  id_idioma: number;
  nombre_idioma: string;
  promedio_nota: number | null;
  evaluaciones_count: number;
}

interface ParaleloOpt {
  id_paralelo: number;
  codigo?: string;
  codigo_paralelo?: string;
  id_idioma?: number;
  nombre_idioma?: string;
  id_nivel?: number;
  nombre_nivel?: string;
  idioma?: string;
  nivel?: string;
}

interface EstudianteOpt {
  id?: number;
  id_estudiante: number;
  codigo_eie?: string;
  ci?: string;
  nombre_completo: string;
  grado_categoria?: string;
  id_paralelo?: number;
  codigo_paralelo?: string;
  id_nivel?: number;
  nombre_nivel?: string;
  id_idioma?: number;
  nombre_idioma?: string;
  notas_por_libro?: {
    id_libro?: number;
    libro: string;
    numero_libro?: number;
    id_nivel?: number;
    nombre_nivel?: string;
    id_idioma?: number;
    nombre_idioma?: string;
    nota: number;
  }[];
  promedio_actual?: number | null;
  calificaciones?: CalificacionRegistro[];
}

function SparkLine({
  series,
  color = '#10B981',
  extraPoint,
  extraColor = '#F59E0B',
  referenceY,
  height = 100,
}: {
  series: { x: number; y: number }[];
  color?: string;
  extraPoint?: { x: number; y: number };
  extraColor?: string;
  referenceY?: number;
  height?: number;
}) {
  const all = extraPoint ? [...series, extraPoint] : series;
  if (all.length < 2) return null;

  const minX = Math.min(...all.map((p) => p.x));
  const maxX = Math.max(...all.map((p) => p.x));
  const yValues = all.map((p) => p.y);
  if (referenceY !== undefined) yValues.push(referenceY);
  const minY = Math.min(...yValues, 0);
  const maxY = Math.max(...yValues, 100);

  const W = 400;
  const H = height;
  const pad = 16;

  const toSvg = (p: { x: number; y: number }) => ({
    sx: maxX === minX ? W / 2 : pad + ((p.x - minX) / (maxX - minX)) * (W - pad * 2),
    sy: maxY === minY ? H / 2 : H - pad - ((p.y - minY) / (maxY - minY)) * (H - pad * 2),
  });

  const pts = series.map(toSvg);
  const polyline = pts.map((p) => `${p.sx},${p.sy}`).join(' ');

  const areaPoints = [
    `${pts[0].sx},${H}`,
    ...pts.map((p) => `${p.sx},${p.sy}`),
    `${pts[pts.length - 1].sx},${H}`,
  ].join(' ');

  const extraSvg = extraPoint ? toSvg(extraPoint) : null;
  const refSvgY = referenceY !== undefined ? toSvg({ x: minX, y: referenceY }).sy : null;

  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="w-full h-full" preserveAspectRatio="none">

      {[0.25, 0.5, 0.75].map((f) => (
        <line key={f} x1={pad} y1={H * f} x2={W - pad} y2={H * f}
          stroke="currentColor" strokeOpacity={0.1} strokeWidth={1} strokeDasharray="4 4" className="text-zinc-500" />
      ))}

      {refSvgY !== null && (
        <line
          x1={pad}
          y1={refSvgY}
          x2={W - pad}
          y2={refSvgY}
          stroke="#F59E0B"
          strokeOpacity={0.55}
          strokeWidth={1.2}
          strokeDasharray="5 3"
        />
      )}

      <polygon points={areaPoints} fill={color} fillOpacity={0.08} />

      <polyline points={polyline} fill="none" stroke={color} strokeWidth={2.5} strokeLinejoin="round" strokeLinecap="round" />

      {pts.map((p, i) => (
        <circle key={i} cx={p.sx} cy={p.sy} r={3} fill={color} stroke="white" strokeWidth={1.5} />
      ))}

      {extraSvg && (
        <>
          <line x1={pts[pts.length - 1].sx} y1={pts[pts.length - 1].sy} x2={extraSvg.sx} y2={extraSvg.sy}
            stroke={extraColor} strokeWidth={1.5} strokeDasharray="6 4" />
          <circle cx={extraSvg.sx} cy={extraSvg.sy} r={5} fill={extraColor} stroke="white" strokeWidth={2} />
        </>
      )}
    </svg>
  );
}

export default function MetodosNumericosPage() {
  const { hidratado, autenticado, token, esAdmin, esJefeAcademico, esDocente } = useAuthRole();
  const puedeVerMetodos = esAdmin || esJefeAcademico || esDocente;
  const [tabActiva, setTabActiva] = useState<'PROYECCION' | 'CAPACIDAD' | 'VENTANILLAS' | 'MONITOREO'>('PROYECCION');
  const [reporteAbierto, setReporteAbierto] = useState(false);

  const [puntos, setPuntos] = useState<PuntoDato[]>([]);
  const [capacidadReal, setCapacidadReal] = useState({
    total_paralelos: 0,
    capacidad_total: 0,
    total_inscritos: 0,
    aforo_normativo: 30,
    umbral_minimo: 10,
    ocupacion_pct: 0,
    ocupadas_prom: 0,
    libres_prom: 0,
  });
  const [loadingOperativo, setLoadingOperativo] = useState(false);
  const [horizonteEstimacion, setHorizonteEstimacion] = useState<number>(7);

  const resultadoTendencia = useMemo(() => {
    const n = puntos.length;
    if (n < 2) return null;
    let sumX = 0, sumY = 0, sumX2 = 0, sumXY = 0;
    for (const p of puntos) { sumX += p.x; sumY += p.y; sumX2 += p.x * p.x; sumXY += p.x * p.y; }
    const mediaX = sumX / n; const mediaY = sumY / n;
    const denM = n * sumX2 - sumX * sumX;
    if (Math.abs(denM) < 1e-9) return null;
    const m = (n * sumXY - sumX * sumY) / denM;
    const b = mediaY - m * mediaX;
    let varianzaError = 0, varianzaTotal = 0;
    const filas = puntos.map((p) => {
      const estimado = m * p.x + b;
      const diferencia = p.y - estimado;
      varianzaError += diferencia * diferencia;
      varianzaTotal += Math.pow(p.y - mediaY, 2);
      return { id: p.id, etiqueta: p.etiqueta || `P${p.x}`, entrada: p.x, observado: p.y, estimado: Math.round(estimado * 10) / 10, diferencia: Math.round(diferencia * 10) / 10 };
    });
    const confiabilidad = varianzaTotal > 0 ? Math.max(0, Math.min(1, 1 - varianzaError / varianzaTotal)) : 1;
    const pronostico = Math.max(0, Math.round((m * horizonteEstimacion + b) * 10) / 10);
    return { confiabilidad: Math.round(confiabilidad * 100), pronostico, promedio: Math.round(mediaY * 10) / 10, variabilidad: Math.round(Math.sqrt(varianzaError / Math.max(1, n - 2)) * 10) / 10, filas, m, b };
  }, [puntos, horizonteEstimacion]);

  const [tasaEntrada, setTasaEntrada] = useState<number>(0);
  const [capacidadAtencion, setCapacidadAtencion] = useState<number>(0);
  const [numVentanillas, setNumVentanillas] = useState<number>(1);
  const [ventanillasReales, setVentanillasReales] = useState<{
    total_fichas: number;
    atendidas: number;
    en_cola: number;
    avg_espera_min: number;
  }>({ total_fichas: 0, atendidas: 0, en_cola: 0, avg_espera_min: 0 });

  const flujoAtencion = useMemo(() => {
    const servidores = Math.max(1, numVentanillas);
    const lambda = Math.max(1, tasaEntrada);
    const mu = Math.max(1, capacidadAtencion);
    const capacidadTotal = servidores * mu;
    const ocupacion = Math.min(100, Math.round((lambda / capacidadTotal) * 100));
    const tiempoEsperaMin = ocupacion > 90 ? 12 : ocupacion > 70 ? 6 : 3;
    const personasEnEspera = Math.round((lambda * (tiempoEsperaMin / 60)) * 10) / 10;
    return { ocupacion, tiempoEsperaMin, personasEnEspera, capacidadTotal, balance: ocupacion < 80 ? 'FLUIDO' : ocupacion < 95 ? 'ALTO FLUJO' : 'SATURADO' };
  }, [tasaEntrada, capacidadAtencion, numVentanillas]);

  const [idiomasMon, setIdiomasMon] = useState<IdiomaOpt[]>([]);
  const [librosCatalogoMon, setLibrosCatalogoMon] = useState<LibroCatalogoMon[]>([]);
  const [paralelos, setParalelos] = useState<ParaleloOpt[]>([]);
  const [estudiantesGlobales, setEstudiantesGlobales] = useState<EstudianteOpt[]>([]);

  const [idIdiomaMon, setIdIdiomaMon] = useState<string>('');
  const [idLibroMon, setIdLibroMon] = useState<string>('');
  const [idParaleloMon, setIdParaleloMon] = useState<string>('');
  const [idEstudianteMon, setIdEstudianteMon] = useState<string>('');
  const [calificacionesEstudiante, setCalificacionesEstudiante] = useState<CalificacionRegistro[]>([]);
  const [loadingMon, setLoadingMon] = useState(false);
  const [errorMon, setErrorMon] = useState<string | null>(null);

  const cargarResumenOperativo = useCallback(async () => {
    if (!hidratado || !autenticado || !token || !puedeVerMetodos) return;
    setLoadingOperativo(true);
    try {
      const r = await fetch('/api/v1/metodos-numericos/resumen-operativo', {
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
      });
      if (!r.ok) return;
      const d = await r.json();
      if (Array.isArray(d?.serie_demanda)) {
        setPuntos(d.serie_demanda);
        setHorizonteEstimacion(d.serie_demanda.length + 1);
      }
      if (d?.capacidad_aulas) {
        setCapacidadReal({
          total_paralelos: Number(d.capacidad_aulas.total_paralelos ?? 0),
          capacidad_total: Number(d.capacidad_aulas.capacidad_total ?? 0),
          total_inscritos: Number(d.capacidad_aulas.total_inscritos ?? 0),
          aforo_normativo: Number(d.capacidad_aulas.aforo_normativo ?? 30),
          umbral_minimo: Number(d.capacidad_aulas.umbral_minimo ?? 10),
          ocupacion_pct: Number(d.capacidad_aulas.ocupacion_pct ?? 0),
          ocupadas_prom: Number(d.capacidad_aulas.ocupadas_prom ?? 0),
          libres_prom: Number(d.capacidad_aulas.libres_prom ?? 0),
        });
      }
      if (d?.ventanillas) {
        setNumVentanillas(Math.max(1, Number(d.ventanillas.num_ventanillas ?? 1)));
        setTasaEntrada(Number(d.ventanillas.tasa_llegada_lambda ?? 0));
        setCapacidadAtencion(Number(d.ventanillas.tasa_servicio_mu ?? 0));
        setVentanillasReales({
          total_fichas: Number(d.ventanillas.total_fichas ?? 0),
          atendidas: Number(d.ventanillas.atendidas ?? 0),
          en_cola: Number(d.ventanillas.en_cola ?? 0),
          avg_espera_min: Number(d.ventanillas.avg_espera_min ?? 0),
        });
      }
    } catch {
    } finally {
      setLoadingOperativo(false);
    }
  }, [hidratado, autenticado, token, puedeVerMetodos]);

  useEffect(() => {
    if (!hidratado || !autenticado || !token || !puedeVerMetodos) return;
    cargarResumenOperativo();
  }, [hidratado, autenticado, token, puedeVerMetodos, cargarResumenOperativo]);

  const cargarMonitoreoPreventivo = useCallback(async () => {
    if (!hidratado || !autenticado || !token || !puedeVerMetodos) return;
    setLoadingMon(true);
    setErrorMon(null);
    try {
      const r = await fetch('/api/v1/metodos-numericos/monitoreo-preventivo', {
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
      });
      if (!r.ok) throw new Error('Error al cargar monitoreo');
      const d = await r.json();
      setIdiomasMon(Array.isArray(d?.idiomas) ? d.idiomas : []);
      setLibrosCatalogoMon(Array.isArray(d?.libros) ? d.libros : []);
      setParalelos(Array.isArray(d?.paralelos) ? d.paralelos : []);
      setEstudiantesGlobales(Array.isArray(d?.estudiantes) ? d.estudiantes : []);
    } catch {
      setErrorMon('No se pudo cargar los datos de monitoreo preventivo.');
    } finally {
      setLoadingMon(false);
    }
  }, [hidratado, autenticado, token, puedeVerMetodos]);

  useEffect(() => {
    if (!hidratado || !autenticado || !token || !puedeVerMetodos) return;
    if (tabActiva === 'MONITOREO' && idiomasMon.length === 0) {
      cargarMonitoreoPreventivo();
    }
  }, [hidratado, autenticado, token, puedeVerMetodos, tabActiva, idiomasMon.length, cargarMonitoreoPreventivo]);

  const librosFiltradosMon = useMemo(() => {
    return librosCatalogoMon.filter((l) => !idIdiomaMon || String(l.id_idioma) === idIdiomaMon);
  }, [librosCatalogoMon, idIdiomaMon]);

  const paralelosFiltradosMon = useMemo(() => {
    const libroSel = librosCatalogoMon.find((l) => String(l.id_libro) === idLibroMon);
    return paralelos.filter((p) => {
      if (idIdiomaMon && String(p.id_idioma ?? '') !== idIdiomaMon) return false;
      if (libroSel && p.id_nivel && Number(p.id_nivel) !== Number(libroSel.id_nivel)) return false;
      return true;
    });
  }, [paralelos, librosCatalogoMon, idIdiomaMon, idLibroMon]);

  const estudiantesFiltradosMon = useMemo(() => {
    const libroSel = librosCatalogoMon.find((l) => String(l.id_libro) === idLibroMon);
    return estudiantesGlobales.filter((e) => {
      if (idIdiomaMon && String(e.id_idioma ?? '') !== idIdiomaMon) return false;
      if (libroSel && e.id_nivel && Number(e.id_nivel) !== Number(libroSel.id_nivel)) return false;
      if (idParaleloMon && String(e.id_paralelo ?? '') !== idParaleloMon) return false;
      return true;
    });
  }, [estudiantesGlobales, librosCatalogoMon, idIdiomaMon, idLibroMon, idParaleloMon]);

  const limpiarFiltrosMon = () => {
    setIdIdiomaMon('');
    setIdLibroMon('');
    setIdParaleloMon('');
    setIdEstudianteMon('');
    setCalificacionesEstudiante([]);
  };

  useEffect(() => {
    if (!idEstudianteMon) {
      setCalificacionesEstudiante([]);
      return;
    }
    const est = estudiantesFiltradosMon.find((e) => String(e.id_estudiante) === idEstudianteMon);
    if (est?.notas_por_libro && est.notas_por_libro.length > 0) {
      const mapped = est.notas_por_libro
        .filter((n) => !idLibroMon || String(n.id_libro ?? '') === idLibroMon)
        .map((n, idx) => ({
          libro: n.numero_libro ?? idx + 1,
          nombre_libro: n.libro,
          nota: Number(n.nota),
        }))
        .sort((a, b) => a.libro - b.libro);
      setCalificacionesEstudiante(mapped);
    } else if (est?.calificaciones && est.calificaciones.length > 0) {
      setCalificacionesEstudiante([...est.calificaciones].sort((a, b) => a.libro - b.libro));
    } else {
      setCalificacionesEstudiante([]);
    }
  }, [idEstudianteMon, idLibroMon, estudiantesFiltradosMon]);

  const monitoreoEstudiante = useMemo(() => {
    const n = calificacionesEstudiante.length;
    if (n === 0) return null;
    if (n === 1) {
      const notaUnica = calificacionesEstudiante[0].nota;
      const proyeccionExamenNivel = Math.max(0, Math.min(100, Math.round(notaUnica * 10) / 10));
      const estado = proyeccionExamenNivel < 51 ? 'ATENCIÓN CRÍTICA' : proyeccionExamenNivel < 71 ? 'SEGUIMIENTO PREVENTIVO' : 'ÓPTIMO / REGULAR';
      return {
        promedioActual: Math.round(notaUnica * 10) / 10,
        proyeccionExamenNivel,
        tendencia: notaUnica >= 71 ? 'Favorable (Base 1 libro)' : 'En Observación (Base 1 libro)',
        estado,
        pend: 0,
        inter: Math.round(notaUnica * 10) / 10,
      };
    }
    let sX = 0, sY = 0, sXX = 0, sXY = 0;
    for (const c of calificacionesEstudiante) { sX += c.libro; sY += c.nota; sXX += c.libro * c.libro; sXY += c.libro * c.nota; }
    const den = n * sXX - sX * sX;
    const pend = Math.abs(den) < 1e-9 ? 0 : (n * sXY - sX * sY) / den;
    const inter = (sY - pend * sX) / n;
    const proyeccionExamenNivel = Math.max(0, Math.min(100, Math.round((pend * 12 + inter) * 10) / 10));
    const estado = proyeccionExamenNivel < 51 ? 'ATENCIÓN CRÍTICA' : proyeccionExamenNivel < 71 ? 'SEGUIMIENTO PREVENTIVO' : 'ÓPTIMO / REGULAR';
    return { promedioActual: Math.round((sY / n) * 10) / 10, proyeccionExamenNivel, tendencia: pend < 0 ? 'Descendente' : 'Favorable', estado, pend: Math.round(pend * 100) / 100, inter: Math.round(inter * 100) / 100 };
  }, [calificacionesEstudiante]);

  const monitoreoGeneral = useMemo(() => {
    const fuente = estudiantesFiltradosMon;
    const librosScope = librosFiltradosMon.filter((l) => !idLibroMon || String(l.id_libro) === idLibroMon);

    const librosConNotas = librosScope.map((lib) => {
      const notasLib: number[] = [];
      for (const est of fuente) {
        for (const n of est.notas_por_libro ?? []) {
          if (Number(n.id_libro) === Number(lib.id_libro)) {
            notasLib.push(Number(n.nota));
          }
        }
      }
      const promedio =
        notasLib.length > 0
          ? Math.round((notasLib.reduce((a, b) => a + b, 0) / notasLib.length) * 10) / 10
          : idParaleloMon
          ? null
          : lib.promedio_nota;
      return {
        ...lib,
        promedio_calculado: promedio,
        evaluaciones: notasLib.length > 0 ? notasLib.length : idParaleloMon ? 0 : lib.evaluaciones_count,
      };
    });

    const conNotasEst = fuente.filter((e) => (e.notas_por_libro && e.notas_por_libro.length > 0) || e.promedio_actual !== null);
    const promediosEst = conNotasEst.map((e) => {
      const notasFiltradas = (e.notas_por_libro ?? []).filter((n) => !idLibroMon || String(n.id_libro ?? '') === idLibroMon);
      if (notasFiltradas.length > 0) {
        return notasFiltradas.reduce((acc, item) => acc + Number(item.nota), 0) / notasFiltradas.length;
      }
      return Number(e.promedio_actual ?? 0);
    });

    const librosEvaluados = librosConNotas.filter((l) => l.promedio_calculado !== null);
    if (promediosEst.length === 0 && librosEvaluados.length === 0) return null;

    const promedioGeneral =
      promediosEst.length > 0
        ? Math.round((promediosEst.reduce((a, b) => a + b, 0) / promediosEst.length) * 10) / 10
        : Math.round((librosEvaluados.reduce((a, b) => a + Number(b.promedio_calculado), 0) / librosEvaluados.length) * 10) / 10;

    const optimos = promediosEst.filter((p) => p >= 71).length;
    const pctOptimo = promediosEst.length > 0 ? Math.round((optimos / promediosEst.length) * 100) : 0;
    const pctRiesgo = 100 - pctOptimo;

    const librosSerie = librosEvaluados.map((l, idx) => ({
      libro: idx + 1,
      nombre_libro: `${l.nombre_idioma} · ${l.nombre_libro}`,
      nota: Number(l.promedio_calculado),
    }));

    const proyeccionExamen =
      librosSerie.length >= 2
        ? Math.max(0, Math.min(100, Math.round(((librosSerie[librosSerie.length - 1].nota + promedioGeneral) / 2) * 10) / 10))
        : promedioGeneral;

    return {
      totalEstudiantes: fuente.length,
      evaluados: conNotasEst.length,
      promedioGeneral,
      proyeccionExamen,
      pctOptimo,
      pctRiesgo,
      librosCatalogo: librosConNotas,
      librosSerie,
    };
  }, [estudiantesFiltradosMon, librosFiltradosMon, idLibroMon, idParaleloMon]);

  const columnasPdf: ReportColumn<any>[] = useMemo(() => {
    if (tabActiva === 'PROYECCION') return [
      { key: 'etiqueta', label: 'Periodo' },
      { key: 'observado', label: 'Observado', align: 'center' },
      { key: 'estimado', label: 'Ajuste Lineal', align: 'center' },
      { key: 'diferencia', label: 'Residuo', align: 'right' },
    ];
    if (tabActiva === 'MONITOREO') return [
      { key: 'libro', label: 'Libro / Texto', align: 'center' },
      { key: 'nota', label: 'Nota Obtenida', align: 'center' },
    ];
    return [{ key: 'indicador', label: 'Indicador' }, { key: 'valor', label: 'Valor', align: 'right' }];
  }, [tabActiva]);

  const filasPdf: any[] = useMemo(() => {
    if (tabActiva === 'PROYECCION') return resultadoTendencia?.filas ?? [];
    if (tabActiva === 'MONITOREO') return calificacionesEstudiante;
    if (tabActiva === 'CAPACIDAD') return [
      { indicador: 'Aforo Normativo', valor: `${capacidadReal.aforo_normativo} Plazas` },
      { indicador: 'Umbral Mínimo Viable', valor: `${capacidadReal.umbral_minimo} Plazas` },
      { indicador: 'Aprovechamiento Global', valor: `${capacidadReal.ocupacion_pct}%` },
      { indicador: 'Paralelos / Inscritos', valor: `${capacidadReal.total_paralelos} / ${capacidadReal.total_inscritos}` },
    ];
    if (tabActiva === 'VENTANILLAS') return [
      { indicador: 'Nivel Ocupación', valor: `${flujoAtencion.ocupacion}%` },
      { indicador: 'Tiempo en Sala', valor: `${flujoAtencion.tiempoEsperaMin} min` },
      { indicador: 'Cola Promedio', valor: `${flujoAtencion.personasEnEspera} pers.` },
      { indicador: 'Capacidad Total', valor: `${flujoAtencion.capacidadTotal}/h` },
      { indicador: 'Fichas Atendidas / Cola', valor: `${ventanillasReales.atendidas} / ${ventanillasReales.en_cola}` },
      { indicador: 'Balance del Sistema', valor: flujoAtencion.balance },
    ];
    return [];
  }, [tabActiva, resultadoTendencia, calificacionesEstudiante, flujoAtencion, capacidadReal, ventanillasReales]);

  const resumenPdf: ReportSummaryItem[] = useMemo(() => {
    if (tabActiva === 'PROYECCION' && resultadoTendencia) return [
      { label: 'Pronóstico Periodo', valor: resultadoTendencia.pronostico, highlight: 'emerald' },
      { label: 'Confiabilidad (R²)', valor: `${resultadoTendencia.confiabilidad}%`, highlight: 'emerald' },
      { label: 'Variabilidad (σ)', valor: `±${resultadoTendencia.variabilidad}` },
      { label: 'Promedio Base', valor: resultadoTendencia.promedio },
    ];
    if (tabActiva === 'MONITOREO' && monitoreoEstudiante) return [
      { label: 'Promedio Actual', valor: monitoreoEstudiante.promedioActual },
      { label: 'Proyección Examen', valor: monitoreoEstudiante.proyeccionExamenNivel, highlight: monitoreoEstudiante.proyeccionExamenNivel >= 65 ? 'emerald' : 'red' },
      { label: 'Diagnóstico', valor: monitoreoEstudiante.estado },
      { label: 'Tendencia', valor: monitoreoEstudiante.tendencia },
    ];
    return [];
  }, [tabActiva, resultadoTendencia, monitoreoEstudiante]);

  const titulosPdf: Record<string, string> = {
    PROYECCION: 'Proyección de Demanda — Regresión Lineal',
    CAPACIDAD: 'Análisis de Capacidad de Aulas',
    VENTANILLAS: 'Simulación M/M/s — Colas y Ventanillas',
    MONITOREO: 'Monitoreo Preventivo de Rendimiento Estudiantil',
  };

  const listaEstudiantesActiva = estudiantesFiltradosMon;
  const estudianteSelec = listaEstudiantesActiva.find((e) => String(e.id_estudiante) === idEstudianteMon);

  return (
    <div className="h-full w-full flex flex-col min-h-0 overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)]">

      <div className="flex items-center justify-between gap-2 border-b border-[var(--border-fine)] bg-[var(--bg-card)] px-3 py-1.5 shrink-0">
        <div className="flex items-center gap-2 min-w-0">
          <div className="hidden md:flex items-center gap-1.5 px-2 py-0.5 rounded bg-[var(--military-green-subtle)] border border-[var(--border-accent)] text-[var(--military-green-primary)] dark:text-[var(--military-gold-primary)] font-mono text-xs font-bold shrink-0">
            <TrendingUp className="w-3.5 h-3.5" />
            <span>SACA / Modelos y Proyecciones</span>
          </div>

          <div className="flex items-center gap-1 bg-[var(--bg-surface)] p-0.5 rounded border border-[var(--border-fine)] overflow-x-auto">
            {(['PROYECCION', 'CAPACIDAD', 'VENTANILLAS', 'MONITOREO'] as const).map((id) => {
              const labels: Record<string, string> = { PROYECCION: 'Demanda (Regresión)', CAPACIDAD: 'Capacidad Aulas', VENTANILLAS: 'Colas & Ventanillas', MONITOREO: 'Monitoreo Preventivo' };
              return (
                <button
                  key={id}
                  onClick={() => setTabActiva(id)}
                  className={`px-2.5 py-1 rounded text-xs font-bold font-mono whitespace-nowrap transition ${tabActiva === id ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950 shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'}`}
                >
                  {labels[id]}
                </button>
              );
            })}
          </div>
        </div>

        <div className="flex items-center gap-2 shrink-0">
          <button
            onClick={() => setReporteAbierto(true)}
            className="flex items-center gap-1.5 px-2.5 py-1 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] hover:border-[var(--color-accent)] text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors text-xs font-mono font-bold"
            title="Generar Reporte PDF del módulo activo"
          >
            <FileText className="w-3.5 h-3.5" />
            <span className="hidden sm:inline">Reporte PDF</span>
          </button>
          <span className="text-xs font-mono text-[var(--text-muted)] hidden xl:inline">
            CEDMIL • MODELOS MATEMÁTICOS
          </span>
        </div>
      </div>

      <div className="flex-1 min-h-0 p-2 sm:p-2.5 overflow-y-auto flex flex-col gap-2.5">

        {tabActiva === 'PROYECCION' && resultadoTendencia && (
          <div className="flex-1 min-h-0 flex flex-col gap-2.5 overflow-y-auto">

            <div className="lg:h-14 shrink-0 border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)] shadow-xs lg:overflow-hidden">
              <div className="grid grid-cols-2 md:grid-cols-4 lg:h-full divide-y sm:divide-y-0 divide-x divide-[var(--border-fine)]">
                <div className="px-3 py-1 flex flex-col justify-between">
                  <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Pronóstico P{horizonteEstimacion}</span>
                  <p className="text-xl font-black font-mono text-[var(--text-main)] tabular-nums">{resultadoTendencia.pronostico} u.</p>
                </div>
                <div className="px-3 py-1 flex flex-col justify-between">
                  <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Confiabilidad (R²)</span>
                  <p className="text-xl font-black font-mono text-emerald-600 dark:text-emerald-400 tabular-nums">{resultadoTendencia.confiabilidad}%</p>
                </div>
                <div className="px-3 py-1 flex flex-col justify-between">
                  <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Variabilidad (σ)</span>
                  <p className="text-xl font-black font-mono text-purple-600 dark:text-purple-400 tabular-nums">±{resultadoTendencia.variabilidad}</p>
                </div>
                <div className="px-3 py-1 flex flex-col justify-between">
                  <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Promedio Base</span>
                  <p className="text-xl font-black font-mono text-sky-600 dark:text-sky-400 tabular-nums">{resultadoTendencia.promedio}</p>
                </div>
              </div>
            </div>

            <div className="lg:flex-1 min-h-0 grid grid-cols-12 gap-2.5 lg:overflow-hidden">
              <div className="col-span-12 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col gap-3 shadow-xs">
                <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider pb-2 border-b border-[var(--border-fine)] font-sans">Parámetros</h3>
                <div>
                  <label className="text-xs font-mono text-[var(--text-muted)] block mb-1">Horizonte a Estimar (Periodo X)</label>
                  <input
                    type="number" min="1" max="24" value={horizonteEstimacion}
                    onChange={(e) => setHorizonteEstimacion(parseInt(e.target.value) || 1)}
                    className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)] font-mono font-bold"
                  />
                </div>
                <div className="p-2.5 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-1 font-mono text-xs text-[var(--text-muted)]">
                  <p className="font-bold text-[var(--text-main)]">Mínimos Cuadrados</p>
                  <p className="text-xs">Ajuste lineal continuo sobre serie histórica semestral.</p>
                </div>
                <div className="mt-auto pt-2 border-t border-[var(--border-fine)] text-xs font-mono text-[var(--text-muted)]">Simulación de demanda CEDMIL</div>
              </div>

              <div className="col-span-12 lg:col-span-8 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col shadow-xs lg:overflow-hidden">
                <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
                  <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider font-sans">Serie Temporal y Ajuste</h3>
                  <span className="text-xs font-mono text-[var(--text-muted)]">N={resultadoTendencia.filas.length} Muestras</span>
                </div>

                <div className="flex-1 min-h-0 py-2" style={{ minHeight: 80 }}>
                  <SparkLine
                    series={puntos.map((p) => ({ x: p.x, y: p.y }))}
                    color="#10B981"
                    extraPoint={{ x: horizonteEstimacion, y: resultadoTendencia.pronostico }}
                    extraColor="#F59E0B"
                    height={100}
                  />
                </div>

                <div className="shrink-0 overflow-x-auto mt-1">
                  <table className="compact-table min-w-[400px]">
                    <thead>
                      <tr>
                        <th>Periodo</th>
                        <th className="text-center">Observado</th>
                        <th className="text-center">Ajuste</th>
                        <th className="text-right">Residuo</th>
                      </tr>
                    </thead>
                    <tbody>
                      {resultadoTendencia.filas.map((f) => (
                        <tr key={f.id}>
                          <td className="font-bold text-[var(--text-main)]">{f.etiqueta}</td>
                          <td className="text-center font-mono font-bold text-sky-600 dark:text-sky-400">{f.observado}</td>
                          <td className="text-center font-mono text-[var(--text-main)]">{f.estimado}</td>
                          <td className="text-right font-mono text-[var(--text-muted)]">{f.diferencia}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                <div className="tactical-pagination shrink-0 mt-1">
                  <span className="font-mono text-xs">MODELO ACTIVO</span>
                  <span className="font-mono text-xs text-emerald-600 dark:text-emerald-400 font-bold">R² = {resultadoTendencia.confiabilidad}%</span>
                </div>
              </div>
            </div>
          </div>
        )}

        {tabActiva === 'CAPACIDAD' && (
          <div className="flex-1 min-h-0 grid grid-cols-12 gap-2.5 overflow-y-auto">

            <div className="col-span-12 lg:col-span-5 flex flex-col gap-2.5">
              {[
                { label: 'Aforo Normativo', value: `${capacidadReal.aforo_normativo} Plazas`, desc: `Capacidad promedio (${capacidadReal.total_paralelos} paralelos activos / ${capacidadReal.capacidad_total} cupos).`, badge: 'POSTGRESQL // REAL', color: 'text-[var(--text-main)]' },
                { label: 'Umbral Mínimo Viable', value: `${capacidadReal.umbral_minimo} Plazas`, desc: 'Punto de equilibrio para apertura de paralelo.', badge: 'PUNTO EQUILIBRIO', color: 'text-amber-500' },
                { label: 'Aprovechamiento Global', value: `${capacidadReal.ocupacion_pct}%`, desc: `${capacidadReal.total_inscritos} inscritos activos en PostgreSQL.`, badge: capacidadReal.ocupacion_pct >= 70 ? '● EFICIENTE' : '● DISPONIBLE', color: 'text-emerald-500' },
              ].map((item, i) => (
                <div key={i} className="flex-1 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-4 flex flex-col justify-between shadow-xs">
                  <div>
                    <span className="text-xs font-mono text-[var(--text-muted)] block uppercase">{item.label}</span>
                    <p className={`text-3xl font-black font-mono mt-1 ${item.color}`}>{item.value}</p>
                    <p className="text-xs text-[var(--text-muted)] mt-1">{item.desc}</p>
                  </div>
                  <span className="text-xs font-mono text-[var(--text-muted)] font-bold mt-2">{item.badge}</span>
                </div>
              ))}
            </div>

            <div className="col-span-12 lg:col-span-7 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col shadow-xs lg:overflow-hidden">
              <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
                <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider font-sans">Distribución de Plazas por Umbral</h3>
                <span className="text-xs font-mono text-[var(--text-muted)]">{loadingOperativo ? 'CARGANDO...' : 'DATOS REALES POSTGRESQL'}</span>
              </div>
              <div className="flex-1 min-h-0 flex flex-col justify-center gap-4 py-4">
                {[
                  { label: `Plazas Ocupadas (${capacidadReal.ocupacion_pct}%)`, value: capacidadReal.ocupadas_prom, max: Math.max(1, capacidadReal.aforo_normativo), color: '#10B981' },
                  { label: `Umbral Mínimo (${capacidadReal.umbral_minimo})`, value: capacidadReal.umbral_minimo, max: Math.max(1, capacidadReal.aforo_normativo), color: '#F59E0B' },
                  { label: `Plazas Libres (${Math.max(0, Math.round((100 - capacidadReal.ocupacion_pct) * 10) / 10)}%)`, value: capacidadReal.libres_prom, max: Math.max(1, capacidadReal.aforo_normativo), color: '#6B7280' },
                ].map((bar, i) => (
                  <div key={i} className="space-y-1">
                    <div className="flex justify-between text-xs font-mono">
                      <span className="text-[var(--text-main)]">{bar.label}</span>
                      <span className="font-bold" style={{ color: bar.color }}>{bar.value}</span>
                    </div>
                    <div className="h-5 w-full rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] overflow-hidden">
                      <div className="h-full rounded-[2px] transition-all duration-500" style={{ width: `${Math.min(100, (bar.value / bar.max) * 100)}%`, background: bar.color }} />
                    </div>
                  </div>
                ))}
                <p className="text-xs font-mono text-[var(--text-muted)] pt-2 border-t border-[var(--border-fine)]">
                  Promedio por paralelo sobre {capacidadReal.total_paralelos} paralelos • Total inscritos: {capacidadReal.total_inscritos}
                </p>
              </div>
            </div>
          </div>
        )}

        {tabActiva === 'VENTANILLAS' && (
          <div className="flex-1 min-h-0 flex flex-col gap-2.5 overflow-y-auto">

            <div className="lg:h-14 shrink-0 border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)] shadow-xs lg:overflow-hidden">
              <div className="grid grid-cols-2 md:grid-cols-4 lg:h-full divide-y sm:divide-y-0 divide-x divide-[var(--border-fine)]">
                <div className="px-3 py-1 flex flex-col justify-between"><span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Ocupación</span><p className="text-xl font-black font-mono text-amber-500 tabular-nums">{flujoAtencion.ocupacion}%</p></div>
                <div className="px-3 py-1 flex flex-col justify-between"><span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Tiempo en Sala</span><p className="text-xl font-black font-mono text-sky-500 tabular-nums">{flujoAtencion.tiempoEsperaMin} min</p></div>
                <div className="px-3 py-1 flex flex-col justify-between"><span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Cola Promedio</span><p className="text-xl font-black font-mono text-purple-500 tabular-nums">{flujoAtencion.personasEnEspera} p.</p></div>
                <div className="px-3 py-1 flex flex-col justify-between"><span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Capacidad</span><p className="text-xl font-black font-mono text-emerald-500 tabular-nums">{flujoAtencion.capacidadTotal}/h</p></div>
              </div>
            </div>

            <div className="lg:flex-1 min-h-0 grid grid-cols-12 gap-2.5 lg:overflow-hidden">
              <div className="col-span-12 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col gap-3 shadow-xs">
                <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider pb-2 border-b border-[var(--border-fine)] font-sans">Simulación M/M/s</h3>
                {[
                  { label: 'Afluencia (sol./hora)', min: 5, max: 200, val: tasaEntrada, set: setTasaEntrada },
                  { label: 'Velocidad/Ventanilla (at./h)', min: 5, max: 100, val: capacidadAtencion, set: setCapacidadAtencion },
                  { label: 'Ventanillas Habilitadas', min: 1, max: 10, val: numVentanillas, set: setNumVentanillas },
                ].map((inp) => (
                  <div key={inp.label}>
                    <label className="text-xs font-mono text-[var(--text-muted)] block mb-1">{inp.label}</label>
                    <input type="number" min={inp.min} max={inp.max} value={inp.val}
                      onChange={(e) => inp.set(parseInt(e.target.value) || inp.min)}
                      className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs text-[var(--text-main)] font-mono font-bold" />
                  </div>
                ))}
                <div className="p-2.5 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] text-xs font-mono mt-auto">
                  Estado: <strong className="text-[var(--color-accent)]">{flujoAtencion.balance}</strong>
                </div>
              </div>

              <div className="col-span-12 lg:col-span-8 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col shadow-xs lg:overflow-hidden">
                <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider pb-2 border-b border-[var(--border-fine)] font-sans shrink-0">Telemetría de Ocupación del Sistema</h3>
                <div className="flex-1 min-h-0 flex flex-col justify-center gap-5 py-4">

                  {[
                    { label: 'Nivel de Ocupación', pct: flujoAtencion.ocupacion, color: flujoAtencion.ocupacion > 90 ? '#EF4444' : flujoAtencion.ocupacion > 70 ? '#F59E0B' : '#10B981' },
                    { label: 'Eficiencia (100 − cola/λ)', pct: Math.max(0, 100 - Math.round((flujoAtencion.personasEnEspera / Math.max(1, tasaEntrada)) * 100)), color: '#6366F1' },
                  ].map((g) => (
                    <div key={g.label} className="space-y-1.5">
                      <div className="flex justify-between text-xs font-mono">
                        <span className="text-[var(--text-main)]">{g.label}</span>
                        <span className="font-black tabular-nums" style={{ color: g.color }}>{g.pct}%</span>
                      </div>
                      <div className="h-6 w-full rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] overflow-hidden relative">
                        <div className="h-full rounded-[2px] transition-all duration-500" style={{ width: `${g.pct}%`, background: g.color }} />
                        <span className="absolute inset-0 flex items-center justify-center text-xs font-mono font-bold text-white mix-blend-difference">{g.pct}%</span>
                      </div>
                    </div>
                  ))}
                  <p className="text-xs font-mono text-[var(--text-muted)] pt-2 border-t border-[var(--border-fine)]">
                    Modelo de Erlang C (M/M/s) • Régimen estacionario de colas
                  </p>
                </div>
              </div>
            </div>
          </div>
        )}

        {tabActiva === 'MONITOREO' && (
          <div className="flex-1 min-h-0 flex flex-col gap-2.5 overflow-y-auto">
            <div className="flex flex-wrap items-center gap-2 shrink-0 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] px-3 py-2">
              <select
                value={idIdiomaMon}
                onChange={(e) => {
                  setIdIdiomaMon(e.target.value);
                  setIdLibroMon('');
                  setIdParaleloMon('');
                  setIdEstudianteMon('');
                }}
                className="w-full sm:w-auto max-w-[220px] h-8 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 text-xs font-mono text-[var(--text-main)] outline-none focus:border-amber-500"
                aria-label="Seleccionar idioma"
              >
                <option value="">Todos los idiomas (Vista General)</option>
                {idiomasMon.map((idm) => (
                  <option key={idm.id_idioma} value={idm.id_idioma}>
                    {idm.nombre_idioma}
                  </option>
                ))}
              </select>

              {idIdiomaMon && (
                <>
                  <select
                    value={idLibroMon}
                    onChange={(e) => {
                      setIdLibroMon(e.target.value);
                      setIdParaleloMon('');
                      setIdEstudianteMon('');
                    }}
                    className="w-full sm:w-auto max-w-[260px] h-8 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 text-xs font-mono text-[var(--text-main)] outline-none focus:border-amber-500"
                    aria-label="Seleccionar nivel o libro"
                  >
                    <option value="">Todos los niveles / libros</option>
                    {librosFiltradosMon.map((lib) => (
                      <option key={lib.id_libro} value={lib.id_libro}>
                        {lib.nombre_nivel} · {lib.nombre_libro}
                      </option>
                    ))}
                  </select>

                  <select
                    value={idParaleloMon}
                    onChange={(e) => {
                      setIdParaleloMon(e.target.value);
                      setIdEstudianteMon('');
                    }}
                    className="w-full sm:w-auto max-w-[220px] h-8 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 text-xs font-mono text-[var(--text-main)] outline-none focus:border-amber-500"
                    aria-label="Seleccionar paralelo"
                  >
                    <option value="">Todos los paralelos</option>
                    {paralelosFiltradosMon.map((p) => (
                      <option key={p.id_paralelo} value={p.id_paralelo}>
                        {p.codigo_paralelo || p.codigo}{p.nombre_nivel ? ` · ${p.nombre_nivel}` : ''}
                      </option>
                    ))}
                  </select>

                  <select
                    value={idEstudianteMon}
                    onChange={(e) => setIdEstudianteMon(e.target.value)}
                    disabled={listaEstudiantesActiva.length === 0}
                    className="w-full sm:w-auto max-w-[260px] h-8 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 text-xs font-mono text-[var(--text-main)] outline-none focus:border-amber-500 disabled:opacity-50"
                    aria-label="Seleccionar estudiante"
                  >
                    <option value="">
                      {loadingMon ? 'Cargando estudiantes…' : `Todos los estudiantes (${listaEstudiantesActiva.length})`}
                    </option>
                    {listaEstudiantesActiva.map((e) => (
                      <option key={e.id_estudiante} value={e.id_estudiante}>
                        {e.codigo_eie ? `${e.codigo_eie} - ` : ''}{e.nombre_completo}
                      </option>
                    ))}
                  </select>

                  <button
                    type="button"
                    onClick={limpiarFiltrosMon}
                    className="h-8 px-2.5 rounded-[2px] border border-[var(--border-fine)] bg-[var(--bg-surface)] hover:border-amber-500 text-xs font-mono text-[var(--text-muted)] hover:text-[var(--text-main)] transition-colors"
                  >
                    Limpiar filtros
                  </button>
                </>
              )}

              {loadingMon && <RefreshCw className="w-3.5 h-3.5 animate-spin text-[var(--color-accent)]" />}
              {errorMon && <span className="text-xs font-mono text-red-500">{errorMon}</span>}
            </div>

            {idEstudianteMon && monitoreoEstudiante ? (
              <div className="shrink-0 border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)] shadow-xs overflow-hidden">
                <div className="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-[var(--border-fine)]">
                  <div className="px-3 py-1.5 flex flex-col justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Promedio Parcial Actual</span>
                    <p className="text-2xl font-black font-mono text-[var(--text-main)] tabular-nums">{monitoreoEstudiante.promedioActual} pts</p>
                  </div>
                  <div className="px-3 py-1.5 flex flex-col justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Proyección Examen Final</span>
                    <p className={`text-2xl font-black font-mono tabular-nums ${monitoreoEstudiante.proyeccionExamenNivel >= 71 ? 'text-emerald-500' : monitoreoEstudiante.proyeccionExamenNivel >= 51 ? 'text-amber-500' : 'text-red-500'}`}>
                      {monitoreoEstudiante.proyeccionExamenNivel} pts
                    </p>
                  </div>
                  <div className="px-3 py-1.5 flex flex-col justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Diagnóstico Preventivo</span>
                    <p className="text-xs font-bold text-[var(--color-accent)] font-mono">{monitoreoEstudiante.estado}</p>
                  </div>
                </div>
              </div>
            ) : !idEstudianteMon && monitoreoGeneral ? (
              <div className="shrink-0 border border-[var(--border-fine)] rounded-[2px] bg-[var(--bg-card)] shadow-xs overflow-hidden">
                <div className="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-[var(--border-fine)]">
                  <div className="px-3 py-1.5 flex flex-col justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Promedio General ({monitoreoGeneral.evaluados} eval.)</span>
                    <p className="text-2xl font-black font-mono text-[var(--text-main)] tabular-nums">{monitoreoGeneral.promedioGeneral} pts</p>
                  </div>
                  <div className="px-3 py-1.5 flex flex-col justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Proyección Examen de Nivel</span>
                    <p className={`text-2xl font-black font-mono tabular-nums ${monitoreoGeneral.proyeccionExamen >= 71 ? 'text-emerald-500' : 'text-amber-500'}`}>
                      {monitoreoGeneral.proyeccionExamen} pts
                    </p>
                  </div>
                  <div className="px-3 py-1.5 flex flex-col justify-between">
                    <span className="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] font-mono">Estado Óptimo vs. Riesgo (≥71 pts)</span>
                    <p className="text-xs font-bold font-mono">
                      <span className="text-emerald-500">{monitoreoGeneral.pctOptimo}% Óptimo</span>
                      <span className="mx-1.5 text-[var(--text-muted)]">/</span>
                      <span className={monitoreoGeneral.pctRiesgo > 0 ? 'text-amber-500' : 'text-[var(--text-muted)]'}>{monitoreoGeneral.pctRiesgo}% Riesgo</span>
                    </p>
                  </div>
                </div>
              </div>
            ) : null}

            <div className="flex-1 min-h-0 grid grid-cols-12 gap-2.5">
              <div className="col-span-12 lg:col-span-5 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col shadow-xs min-h-0 overflow-hidden">
                <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider pb-2 border-b border-[var(--border-fine)] font-sans shrink-0">
                  {idEstudianteMon ? 'Notas por Texto Curricular' : 'Consolidado por Libro / Nivel'}
                  {estudianteSelec && <span className="ml-2 font-normal text-[var(--text-muted)]">— {estudianteSelec.nombre_completo}</span>}
                </h3>

                {idEstudianteMon ? (
                  calificacionesEstudiante.length === 0 && !loadingMon ? (
                    <div className="flex-1 flex flex-col items-center justify-center gap-2 text-xs font-mono text-[var(--text-muted)]">
                      <AlertTriangle className="w-6 h-6 opacity-40" />
                      <span>Sin calificaciones registradas para este estudiante</span>
                    </div>
                  ) : (
                    <div className="flex-1 min-h-0 overflow-y-auto mt-2">
                      <div className="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        {calificacionesEstudiante.map((c) => {
                          const color = c.nota >= 71 ? 'text-emerald-600 dark:text-emerald-400' : c.nota >= 51 ? 'text-amber-500' : 'text-red-500';
                          return (
                            <div key={c.libro} className="bg-[var(--bg-surface)] p-2.5 rounded-[2px] border border-[var(--border-fine)] text-center">
                              <span className="text-xs text-[var(--text-muted)] font-mono block truncate" title={c.nombre_libro || `Libro ${c.libro}`}>
                                {c.nombre_libro || `Libro ${c.libro}`}
                              </span>
                              <span className={`text-lg font-black font-mono tabular-nums block mt-1 ${color}`}>{c.nota}</span>
                            </div>
                          );
                        })}
                      </div>
                      {monitoreoEstudiante && (
                        <div className="mt-2 p-2 bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] text-xs font-mono text-[var(--text-muted)]">
                          Tendencia: <span className="text-[var(--text-main)] font-bold">{monitoreoEstudiante.tendencia}</span> · Mínimo aprobación: <span className="text-amber-500 font-bold">71 pts</span>
                        </div>
                      )}
                    </div>
                  )
                ) : monitoreoGeneral && monitoreoGeneral.librosCatalogo.length > 0 ? (
                  <div className="flex-1 min-h-0 overflow-y-auto mt-2">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      {monitoreoGeneral.librosCatalogo.map((lib) => {
                        const nota = lib.promedio_calculado;
                        const color =
                          nota === null
                            ? 'text-[var(--text-muted)]'
                            : nota >= 71
                            ? 'text-emerald-600 dark:text-emerald-400'
                            : nota >= 51
                            ? 'text-amber-500'
                            : 'text-red-500';
                        return (
                          <div key={lib.id_libro} className="bg-[var(--bg-surface)] p-2.5 rounded-[2px] border border-[var(--border-fine)]">
                            <div className="flex items-center justify-between gap-1 text-xs font-mono uppercase tracking-wider text-amber-600 dark:text-amber-400">
                              <span className="truncate">{lib.nombre_idioma} · {lib.nombre_nivel}</span>
                              {lib.evaluaciones > 0 && (
                                <span className="text-[var(--text-muted)] shrink-0">{lib.evaluaciones} eval.</span>
                              )}
                            </div>
                            <div className="flex items-baseline justify-between gap-2 mt-1">
                              <span className="text-xs font-medium text-[var(--text-main)] truncate" title={lib.nombre_libro}>
                                {lib.nombre_libro}
                              </span>
                              <span className={`text-base font-black font-mono tabular-nums shrink-0 ${color}`}>
                                {nota !== null ? nota : 'S/N'}
                              </span>
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  </div>
                ) : (
                  <div className="flex-1 flex flex-col items-center justify-center gap-2 text-xs font-mono text-[var(--text-muted)]">
                    <Users className="w-8 h-8 opacity-30" />
                    <span>{loadingMon ? 'Cargando datos consolidados…' : 'Sin evaluaciones registradas en la selección'}</span>
                  </div>
                )}

                <div className="pt-2 border-t border-[var(--border-fine)] text-xs font-mono text-[var(--text-muted)] shrink-0 mt-2">
                  Seguimiento pedagógico preventivo SACA CEDMIL
                </div>
              </div>

              <div className="col-span-12 lg:col-span-7 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col shadow-xs min-h-0 overflow-hidden">
                <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider pb-2 border-b border-[var(--border-fine)] font-sans shrink-0">
                  {idEstudianteMon ? 'Curva de Tendencia Académica Individual' : 'Gráfica General de Rendimiento por Libro / Nivel'}
                </h3>
                <div className="flex-1 min-h-0 flex items-center justify-center py-2" style={{ minHeight: 140 }}>
                  {idEstudianteMon && calificacionesEstudiante.length >= 1 && monitoreoEstudiante ? (
                    <SparkLine
                      series={calificacionesEstudiante.map((c) => ({ x: c.libro, y: c.nota }))}
                      color={monitoreoEstudiante.proyeccionExamenNivel >= 71 ? '#10B981' : monitoreoEstudiante.proyeccionExamenNivel >= 51 ? '#F59E0B' : '#EF4444'}
                      extraPoint={{
                        x: Math.max(calificacionesEstudiante[calificacionesEstudiante.length - 1].libro + 1, 12),
                        y: calificacionesEstudiante.length === 1 ? 71 : monitoreoEstudiante.proyeccionExamenNivel,
                      }}
                      extraColor="#F59E0B"
                      referenceY={71}
                      height={140}
                    />
                  ) : !idEstudianteMon && monitoreoGeneral && monitoreoGeneral.librosSerie.length >= 1 ? (
                    <SparkLine
                      series={monitoreoGeneral.librosSerie.map((c) => ({ x: c.libro, y: c.nota }))}
                      color={monitoreoGeneral.promedioGeneral >= 71 ? '#10B981' : '#F59E0B'}
                      extraPoint={{
                        x: Math.max(monitoreoGeneral.librosSerie[monitoreoGeneral.librosSerie.length - 1].libro + 1, 12),
                        y: monitoreoGeneral.proyeccionExamen,
                      }}
                      extraColor="#F59E0B"
                      referenceY={71}
                      height={140}
                    />
                  ) : (
                    <div className="flex flex-col items-center gap-2 text-xs font-mono text-[var(--text-muted)] opacity-40">
                      <Activity className="w-8 h-8" />
                      <span>{loadingMon ? 'Generando gráfica…' : 'Sin calificaciones registradas para graficar'}</span>
                    </div>
                  )}
                </div>
                {idEstudianteMon && monitoreoEstudiante ? (
                  <div className="tactical-pagination shrink-0">
                    <span className="font-mono text-xs">PROYECCIÓN EXAMEN NIVEL (META ≥ 71 PTS)</span>
                    <span className={`font-mono text-xs font-bold ${monitoreoEstudiante.proyeccionExamenNivel >= 71 ? 'text-emerald-500' : monitoreoEstudiante.proyeccionExamenNivel >= 51 ? 'text-amber-500' : 'text-red-500'}`}>
                      {monitoreoEstudiante.proyeccionExamenNivel} pts — {monitoreoEstudiante.estado}
                    </span>
                  </div>
                ) : !idEstudianteMon && monitoreoGeneral ? (
                  <div className="tactical-pagination shrink-0">
                    <span className="font-mono text-xs">CONSOLIDADO GENERAL (META ≥ 71 PTS)</span>
                    <span className="font-mono text-xs font-bold text-emerald-500">
                      Promedio {monitoreoGeneral.promedioGeneral} pts · {monitoreoGeneral.pctOptimo}% Óptimo
                    </span>
                  </div>
                ) : null}
              </div>
            </div>
          </div>
        )}
      </div>

      <InstitutionalReportModal
        isOpen={reporteAbierto}
        onClose={() => setReporteAbierto(false)}
        title={titulosPdf[tabActiva]}
        subtitle="SACA — CEDMIL · Escuela de Idiomas del Ejército de Bolivia"
        codigoDoc={`MN-${tabActiva}-${new Date().getFullYear()}`}
        columns={columnasPdf}
        rows={filasPdf}
        resumen={resumenPdf}
        csvFilename={`modelos_${tabActiva.toLowerCase()}_${new Date().toISOString().slice(0, 10)}`}
        emptyText="No hay datos disponibles para generar el reporte en este módulo."
      />
    </div>
  );
}
