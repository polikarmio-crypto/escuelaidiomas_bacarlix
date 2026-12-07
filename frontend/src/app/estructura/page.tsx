'use client';

import React, { useState, useEffect } from 'react';
import {
  GraduationCap,
  Layers,
  BookOpen,
  Plus,
  AlertCircle,
  CheckCircle2,
  ShieldAlert,
  ChevronRight,
  FolderTree,
  RefreshCw,
  Trash2,
  Calendar,
  Lock,
  Download,
  Sparkles,
  FileSpreadsheet,
  X
} from 'lucide-react';
import { useAuthRole } from '@/context/SesionContext';
import { ConfirmBajaModal } from '@/components/workspace/ModalConfirmarBaja';

interface GestionInfo {
  id_gestion: number;
  anio_gestion: number;
  estado_gestion: string;
  paralelos_count?: number;
  es_pasada?: boolean;
  es_solo_lectura?: boolean;
}

export default function EstructuraAcademicaPage() {
  const { esJefeAcademico, esAdmin, hidratado, autenticado, token, rolConfig } = useAuthRole();
  const puedeGestionar = esJefeAcademico || esAdmin;

  const [loading, setLoading] = useState(false);
  const [programas, setProgramas] = useState<any[]>([]);
  const [idiomas, setIdiomas] = useState<any[]>([]);
  const [tiposPrograma, setTiposPrograma] = useState<any[]>([]);
  const [alerta, setAlerta] = useState<{ tipo: 'ok' | 'error'; mensaje: string } | null>(null);

  const [programaSeleccionado, setProgramaSeleccionado] = useState<any | null>(null);
  const [nivelSeleccionado, setNivelSeleccionado] = useState<any | null>(null);

  const [formProg, setFormProg] = useState({
    nombre: '',
    id_idioma: '',
    id_tipo_programa: '',
    duracion: 1,
  });
  const [formNivel, setFormNivel] = useState({
    numero: 1,
    nombre: '',
    cantidad_libros: 6,
  });
  const [formLibro, setFormLibro] = useState({
    numero: 1,
    nombre: '',
  });
  const [modalBajaEst, setModalBajaEst] = useState<{
    tipo: 'programas' | 'niveles' | 'libros';
    id: number;
    nombre: string;
  } | null>(null);
  const [procesandoBaja, setProcesandoBaja] = useState(false);

  const [gestiones, setGestiones] = useState<GestionInfo[]>([]);
  const [anioActualServer, setAnioActualServer] = useState<number>(new Date().getFullYear());
  const [anioMaximoServer, setAnioMaximoServer] = useState<number>(new Date().getFullYear() + 1);
  const [siguienteSugerido, setSiguienteSugerido] = useState<number>(new Date().getFullYear());
  const [puedeAperturarAuto, setPuedeAperturarAuto] = useState<boolean>(true);
  const [gestionSeleccionadaId, setGestionSeleccionadaId] = useState<number | null>(null);

  const [modalAperturaGestion, setModalAperturaGestion] = useState(false);
  const [modoApertura, setModoApertura] = useState<'automatico' | 'manual'>('automatico');
  const [anioManual, setAnioManual] = useState<number>(new Date().getFullYear());
  const [estadoApertura, setEstadoApertura] = useState<'Activa' | 'Cerrada'>('Activa');
  const [abriendoGestion, setAbriendoGestion] = useState(false);

  const [vistaHistorica, setVistaHistorica] = useState<boolean>(false);
  const [historicoData, setHistoricoData] = useState<any | null>(null);
  const [loadingHistorico, setLoadingHistorico] = useState(false);
  const [idParaleloHistorico, setIdParaleloHistorico] = useState<number | null>(null);
  const [tabHistorico, setTabHistorico] = useState<'notas' | 'asistencias'>('notas');

  const gestionActivaObj = gestiones.find((g) => g.id_gestion === gestionSeleccionadaId) || null;
  const esSoloLectura = Boolean(
    gestionActivaObj &&
    (gestionActivaObj.es_solo_lectura ||
      gestionActivaObj.anio_gestion < anioActualServer ||
      gestionActivaObj.estado_gestion !== 'Activa')
  );

  const cargarGestiones = async () => {
    try {
      const res = await fetch('/api/v1/estructura/gestiones');
      if (!res.ok) return;
      const data = await res.json();
      const lista: GestionInfo[] = data.gestiones || [];
      setGestiones(lista);
      setAnioActualServer(data.anio_actual || new Date().getFullYear());
      setAnioMaximoServer(data.anio_maximo || new Date().getFullYear() + 1);
      setSiguienteSugerido(data.siguiente_anio_sugerido || new Date().getFullYear());
      setPuedeAperturarAuto(Boolean(data.puede_aperturar_automatico));
      setAnioManual(data.siguiente_anio_sugerido || data.anio_actual || new Date().getFullYear());

      if (lista.length > 0 && !gestionSeleccionadaId) {
        const activa = lista.find((g) => g.estado_gestion === 'Activa' && g.anio_gestion >= (data.anio_actual || new Date().getFullYear())) || lista[0];
        setGestionSeleccionadaId(activa.id_gestion);
      }
    } catch (e) {
      console.error(e);
    }
  };

  const cargarHistorico = async (idGestion: number, idParalelo?: number | null) => {
    try {
      setLoadingHistorico(true);
      const params = new URLSearchParams();
      if (idParalelo) params.set('id_paralelo', String(idParalelo));
      const res = await fetch(`/api/v1/estructura/gestiones/${idGestion}/historico?${params.toString()}`);
      if (!res.ok) throw new Error('Error al consultar archivo histórico.');
      const data = await res.json();
      setHistoricoData(data);
      setIdParaleloHistorico(data.id_paralelo_activo || null);
    } catch (err: any) {
      mostrarMensaje('error', err.message || 'No se pudo cargar el histórico.');
    } finally {
      setLoadingHistorico(false);
    }
  };

  const cargarDatos = async () => {
    setLoading(true);
    try {
      const [resProg, resCat] = await Promise.all([
        fetch('/api/v1/estructura/programas'),
        fetch('/api/v1/catalogos'),
      ]);
      await cargarGestiones();
      if (resProg.ok) {
        const dataProg = await resProg.json();
        setProgramas(dataProg || []);
        if (dataProg.length > 0) {
          const prevProg = programaSeleccionado
            ? dataProg.find((p: any) => p.id_programa === programaSeleccionado.id_programa)
            : null;
          const nextProg = prevProg || dataProg[0];
          setProgramaSeleccionado(nextProg);
          const prevNivel = nivelSeleccionado
            ? nextProg.niveles?.find((n: any) => n.id_nivel === nivelSeleccionado.id_nivel)
            : null;
          setNivelSeleccionado(prevNivel || nextProg.niveles?.[0] || null);
        } else {
          setProgramaSeleccionado(null);
          setNivelSeleccionado(null);
        }
      }
      if (resCat.ok) {
        const dataCat = await resCat.json();
        setIdiomas(dataCat.idiomas || []);
        setTiposPrograma(dataCat.tipos_programa || []);
        if (dataCat.idiomas?.length > 0) setFormProg((f) => ({ ...f, id_idioma: dataCat.idiomas[0].id_idioma }));
        if (dataCat.tipos_programa?.length > 0) setFormProg((f) => ({ ...f, id_tipo_programa: dataCat.tipos_programa[0].id_tipo_programa }));
      }
    } catch (e) {
      console.error(e);
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    if (!hidratado || !autenticado || !token || !puedeGestionar) return;
    cargarDatos();
  }, [hidratado, autenticado, token, puedeGestionar]);

  useEffect(() => {
    if (!hidratado || !autenticado || !token || !puedeGestionar || !gestionSeleccionadaId) return;
    if (esSoloLectura) {
      setVistaHistorica(true);
      cargarHistorico(gestionSeleccionadaId);
    } else if (vistaHistorica) {
      cargarHistorico(gestionSeleccionadaId);
    }
  }, [hidratado, autenticado, token, puedeGestionar, gestionSeleccionadaId, esSoloLectura]);

  const mostrarMensaje = (tipo: 'ok' | 'error', mensaje: string) => {
    setAlerta({ tipo, mensaje });
    setTimeout(() => setAlerta(null), 6000);
  };

  const handleAperturarGestion = async (e: React.FormEvent) => {
    e.preventDefault();
    if (modoApertura === 'manual') {
      if (anioManual < anioActualServer) {
        mostrarMensaje('error', `No se pueden aperturar gestiones de años pasados (${anioManual}). Mínimo permitido: ${anioActualServer}.`);
        return;
      }
      if (anioManual > anioMaximoServer) {
        mostrarMensaje('error', `Restricción: solo se permite aperturar hasta 1 año adicional al actual (máximo ${anioMaximoServer}).`);
        return;
      }
    } else if (!puedeAperturarAuto) {
      mostrarMensaje('error', `El siguiente año correlativo (${siguienteSugerido}) excede el máximo permitido (${anioMaximoServer}).`);
      return;
    }

    try {
      setAbriendoGestion(true);
      const res = await fetch('/api/v1/estructura/gestiones/aperturar', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          modo: modoApertura,
          anio_gestion: modoApertura === 'manual' ? anioManual : undefined,
          estado_gestion: estadoApertura,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
        throw new Error((firstErr as string) || data.error || 'Error al aperturar gestión.');
      }
      mostrarMensaje('ok', data.message || 'Gestión aperturada exitosamente.');
      setModalAperturaGestion(false);
      await cargarGestiones();
      if (data.data?.id_gestion) {
        setGestionSeleccionadaId(data.data.id_gestion);
        setVistaHistorica(false);
      }
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    } finally {
      setAbriendoGestion(false);
    }
  };

  const handleDescargarActaJson = () => {
    if (!historicoData) return;
    const blob = new Blob([JSON.stringify(historicoData, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `acta_historica_gestion_${historicoData.gestion?.anio_gestion || 'archivo'}.json`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const handleDescargarCsv = () => {
    if (!gestionSeleccionadaId) return;
    const params = new URLSearchParams({ export: 'csv' });
    if (idParaleloHistorico) params.set('id_paralelo', String(idParaleloHistorico));
    window.open(`/api/v1/estructura/gestiones/${gestionSeleccionadaId}/historico?${params.toString()}`, '_blank');
  };

  const handleConfirmarBajaEstructura = async () => {
    if (!modalBajaEst) return;
    try {
      setProcesandoBaja(true);
      const res = await fetch(`/api/v1/estructura/${modalBajaEst.tipo}/${modalBajaEst.id}`, {
        method: 'DELETE',
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al dar de baja el registro.');
      mostrarMensaje('ok', data.message || 'Registro dado de baja correctamente.');
      setModalBajaEst(null);
      await cargarDatos();
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    } finally {
      setProcesandoBaja(false);
    }
  };

  const handleCrearPrograma = async (e: React.FormEvent) => {
    e.preventDefault();
    if (esSoloLectura) {
      mostrarMensaje('error', 'La gestión seleccionada está en modo histórico solo-lectura.');
      return;
    }
    const nombreTrimmed = formProg.nombre.trim();
    if (nombreTrimmed.length < 4 || nombreTrimmed.length > 80) {
      mostrarMensaje('error', 'El nombre del programa debe tener entre 4 y 80 caracteres significativos.');
      return;
    }
    if (!/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\-\.]+$/.test(nombreTrimmed)) {
      mostrarMensaje('error', 'El nombre del programa solo puede contener letras, números, espacios y guiones.');
      return;
    }
    try {
      const res = await fetch('/api/v1/estructura/programas', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          nombre_programa: nombreTrimmed,
          id_idioma: formProg.id_idioma,
          id_tipo_programa: formProg.id_tipo_programa,
          duracion_anios_programa: formProg.duracion,
        }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al crear programa');
      mostrarMensaje('ok', data.message);
      setFormProg({ ...formProg, nombre: '' });
      cargarDatos();
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleCrearNivel = async (e: React.FormEvent) => {
    e.preventDefault();
    if (esSoloLectura || !programaSeleccionado) return;
    const nombreNivelTrimmed = formNivel.nombre.trim();
    if (nombreNivelTrimmed.length < 4 || nombreNivelTrimmed.length > 80) {
      mostrarMensaje('error', 'El nombre del nivel debe tener entre 4 y 80 caracteres.');
      return;
    }
    if (!/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\/\-\.]+$/.test(nombreNivelTrimmed)) {
      mostrarMensaje('error', 'El nombre del nivel solo puede contener letras, números, barras y guiones.');
      return;
    }
    try {
      const res = await fetch('/api/v1/estructura/niveles', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_programa: programaSeleccionado.id_programa,
          numero_nivel: formNivel.numero,
          nombre_nivel: nombreNivelTrimmed,
          cantidad_libros_nivel: formNivel.cantidad_libros,
        }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al crear nivel');
      mostrarMensaje('ok', data.message);
      setFormNivel({ numero: formNivel.numero + 1, nombre: '', cantidad_libros: 6 });
      cargarDatos();
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  const handleCrearLibro = async (e: React.FormEvent) => {
    e.preventDefault();
    if (esSoloLectura || !nivelSeleccionado) return;
    const nombreLibroTrimmed = formLibro.nombre.trim();
    if (nombreLibroTrimmed.length < 4 || nombreLibroTrimmed.length > 80) {
      mostrarMensaje('error', 'El título del libro debe tener entre 4 y 80 caracteres.');
      return;
    }
    if (!/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ0-9\s\/\-\.\(\)]+$/.test(nombreLibroTrimmed)) {
      mostrarMensaje('error', 'El título del libro contiene caracteres inválidos.');
      return;
    }
    try {
      const res = await fetch('/api/v1/estructura/libros', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          id_nivel: nivelSeleccionado.id_nivel,
          numero_libro: formLibro.numero,
          nombre_libro: nombreLibroTrimmed,
        }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Error al asignar libro');
      mostrarMensaje('ok', data.message);
      setFormLibro({ numero: formLibro.numero + 1, nombre: '' });
      cargarDatos();
    } catch (err: any) {
      mostrarMensaje('error', err.message);
    }
  };

  if (!puedeGestionar) {
    return (
      <div className="max-w-4xl mx-auto p-8">
        <div className="bg-[var(--bg-card)] border border-red-500/40 rounded-[3px] p-8 text-center space-y-4 shadow-xs">
          <ShieldAlert className="w-12 h-12 text-red-600 dark:text-red-400 mx-auto" />
          <h2 className="text-xl font-bold text-[var(--text-main)] font-sans">Acceso Restringido</h2>
          <p className="text-xs text-[var(--text-muted)] max-w-xl mx-auto">
            La creación de la malla curricular, niveles y asignación de libros corresponde exclusivamente al{' '}
            <strong className="text-[var(--color-accent)] font-mono">Jefe Académico</strong>.
            Rol activo: <span className="px-2 py-0.5 rounded bg-[var(--bg-surface)] text-[var(--color-accent)] font-mono font-bold">{rolConfig.titulo}</span>.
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
            <FolderTree className="w-3.5 h-3.5" />
            <span>SACA / Estructura Curricular</span>
          </div>

          <div className="h-4 w-[1px] bg-[var(--border-fine)] shrink-0" />

          <div className="flex items-center gap-1.5 shrink-0">
            <Calendar className="w-3.5 h-3.5 text-[var(--color-accent)]" />
            <select
              value={gestionSeleccionadaId ?? ''}
              onChange={(e) => {
                const nextId = parseInt(e.target.value, 10);
                setGestionSeleccionadaId(nextId);
              }}
              className="bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs font-mono font-bold text-[var(--text-main)] outline-none"
              title="Seleccionar Gestión Académica"
            >
              {gestiones.map((g) => (
                <option key={g.id_gestion} value={g.id_gestion}>
                  Gestión {g.anio_gestion} ({g.estado_gestion}) {g.es_solo_lectura ? '• SOLO LECTURA' : ''}
                </option>
              ))}
            </select>
          </div>
        </div>

        <div className="flex items-center gap-1.5 shrink-0">
          {!esSoloLectura && gestionSeleccionadaId && (
            <button
              type="button"
              onClick={() => {
                const next = !vistaHistorica;
                setVistaHistorica(next);
                if (next) cargarHistorico(gestionSeleccionadaId);
              }}
              className={`btn text-xs ${vistaHistorica ? 'btn-primary' : 'btn-secondary'}`}
              style={{ padding: '0.2rem 0.55rem', fontSize: '0.70rem', height: '28px' }}
            >
              <FileSpreadsheet className="w-3 h-3" />
              <span className="hidden md:inline">{vistaHistorica ? 'Ver Malla Curricular' : 'Consultar Actas'}</span>
            </button>
          )}

          <button
            type="button"
            onClick={() => setModalAperturaGestion(true)}
            className="btn btn-primary"
            style={{ padding: '0.2rem 0.6rem', fontSize: '0.70rem', height: '28px' }}
          >
            <Plus className="w-3 h-3" />
            <span>Aperturar Gestión</span>
          </button>

          <button
            onClick={cargarDatos}
            disabled={loading}
            className="btn btn-secondary"
            style={{ padding: '0.2rem 0.55rem', fontSize: '0.70rem', height: '28px' }}
            title="Sincronizar Malla"
          >
            <RefreshCw className={`w-3 h-3 ${loading ? 'animate-spin' : ''}`} />
            <span className="hidden sm:inline">Sincronizar</span>
          </button>
        </div>
      </div>

      {esSoloLectura && gestionActivaObj && (
        <div className="mx-2 mt-2 px-3 py-1.5 rounded-[2px] bg-amber-500/15 border border-amber-500/40 dark:border-amber-500/60 text-amber-800 dark:text-amber-300 flex items-center justify-between gap-2 text-xs font-mono shrink-0">
          <div className="flex items-center gap-2">
            <Lock className="w-3.5 h-3.5 shrink-0" />
            <span>
              <strong>MODO HISTÓRICO ESTRICTO (SOLO LECTURA)</strong> — Gestión {gestionActivaObj.anio_gestion} ({gestionActivaObj.estado_gestion}). Creación, edición y bajas deshabilitadas.
            </span>
          </div>
          <div className="flex items-center gap-1.5 shrink-0">
            <button
              type="button"
              onClick={handleDescargarCsv}
              className="px-2 py-0.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center gap-1"
            >
              <Download className="w-3 h-3" />
              <span>CSV</span>
            </button>
            <button
              type="button"
              onClick={handleDescargarActaJson}
              className="px-2 py-0.5 rounded bg-[var(--bg-card)] border border-[var(--border-fine)] text-[var(--text-main)] text-xs font-bold flex items-center gap-1"
            >
              <Download className="w-3 h-3" />
              <span>JSON</span>
            </button>
          </div>
        </div>
      )}

      {alerta && (
        <div
          className={`flex items-center gap-2 px-3 py-1.5 rounded mb-2 text-xs font-semibold shrink-0 border ${
            alerta.tipo === 'ok'
              ? 'bg-emerald-950/20 border-emerald-500/40 text-emerald-600 dark:text-emerald-400'
              : 'bg-red-950/20 border-red-500/40 text-red-600 dark:text-red-400'
          }`}
        >
          {alerta.tipo === 'ok' ? <CheckCircle2 className="w-3.5 h-3.5 shrink-0" /> : <AlertCircle className="w-3.5 h-3.5 shrink-0" />}
          <span>{alerta.mensaje}</span>
        </div>
      )}

      {(esSoloLectura || vistaHistorica) ? (
        <div className="lg:flex-1 min-h-0 grid grid-cols-12 gap-2.5 p-2 lg:overflow-hidden">

          <div className="col-span-12 lg:col-span-4 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col lg:overflow-hidden">
            <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
              <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider flex items-center gap-1.5 font-sans">
                <Layers className="w-3.5 h-3.5 text-[var(--color-accent)]" />
                Paralelos ({historicoData?.paralelos?.length || 0})
              </h3>
              <span className="text-xs font-mono text-[var(--text-muted)]">
                Gestión {historicoData?.gestion?.anio_gestion || gestionActivaObj?.anio_gestion}
              </span>
            </div>

            <div className="flex-1 min-h-0 overflow-y-auto space-y-1.5 mt-2 pr-1">
              {loadingHistorico && !historicoData ? (
                <p className="text-xs font-mono text-[var(--text-muted)] p-4 text-center">Cargando histórico...</p>
              ) : (historicoData?.paralelos || []).length === 0 ? (
                <p className="text-xs font-mono text-[var(--text-muted)] p-4 text-center">No existen paralelos registrados en esta gestión.</p>
              ) : (
                (historicoData?.paralelos || []).map((p: any) => {
                  const selected = idParaleloHistorico === p.id_paralelo;
                  return (
                    <div
                      key={p.id_paralelo}
                      onClick={() => {
                        setIdParaleloHistorico(p.id_paralelo);
                        if (gestionSeleccionadaId) cargarHistorico(gestionSeleccionadaId, p.id_paralelo);
                      }}
                      className={`p-2 rounded-[2px] border cursor-pointer transition text-xs ${
                        selected
                          ? 'bg-[var(--bg-surface)] border-[var(--color-accent)] ring-1 ring-[var(--color-accent)]/50'
                          : 'bg-[var(--bg-card)] border-[var(--border-fine)] hover:border-[var(--color-accent)]'
                      }`}
                    >
                      <div className="flex items-center justify-between gap-2">
                        <span className="font-mono font-bold text-[var(--text-main)]">{p.codigo_paralelo}</span>
                        <span className="text-xs font-mono text-[var(--color-accent)]">{p.inscritos} est.</span>
                      </div>
                      <p className="text-xs text-[var(--text-muted)] truncate mt-0.5">
                        {p.idioma} • {p.nivel} • {p.docente}
                      </p>
                      <p className="text-xs font-mono text-[var(--text-dim)] truncate">
                        {p.aula} • {p.horario} • {p.estado_paralelo}
                      </p>
                    </div>
                  );
                })
              )}
            </div>
          </div>

          <div className="col-span-12 lg:col-span-8 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col lg:overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[var(--border-fine)] shrink-0">
              <div className="flex items-center gap-1 bg-[var(--bg-surface)] p-0.5 rounded border border-[var(--border-fine)]">
                <button
                  type="button"
                  onClick={() => setTabHistorico('notas')}
                  className={`px-2.5 py-0.5 rounded-[2px] text-xs font-mono font-bold transition ${
                    tabHistorico === 'notas'
                      ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950'
                      : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                  }`}
                >
                  Calificaciones ({historicoData?.notas?.length || 0})
                </button>
                <button
                  type="button"
                  onClick={() => setTabHistorico('asistencias')}
                  className={`px-2.5 py-0.5 rounded-[2px] text-xs font-mono font-bold transition ${
                    tabHistorico === 'asistencias'
                      ? 'bg-[#1B3B2B] text-white dark:bg-[#F59E0B] dark:text-zinc-950'
                      : 'text-[var(--text-muted)] hover:text-[var(--text-main)]'
                  }`}
                >
                  Asistencias ({historicoData?.asistencias?.length || 0})
                </button>
              </div>

              <div className="flex items-center gap-1.5">
                <button
                  type="button"
                  onClick={handleDescargarCsv}
                  className="btn btn-secondary text-xs px-2.5 py-1"
                >
                  <Download className="w-3 h-3 text-emerald-500" />
                  <span>Descargar CSV</span>
                </button>
                <button
                  type="button"
                  onClick={handleDescargarActaJson}
                  className="btn btn-secondary text-xs px-2.5 py-1"
                >
                  <Download className="w-3 h-3 text-[var(--color-accent)]" />
                  <span>Descargar JSON</span>
                </button>
              </div>
            </div>

            <div className="flex-1 min-h-0 overflow-y-auto mt-2">
              {tabHistorico === 'notas' ? (
                <table className="compact-table">
                  <thead>
                    <tr>
                      <th>Código EIE</th>
                      <th>Estudiante</th>
                      <th>CI</th>
                      <th className="text-center">Libros Eval.</th>
                      <th className="text-center">Prom. Libros</th>
                      <th className="text-center">Exam. Nivel</th>
                      <th className="text-right">Estado</th>
                    </tr>
                  </thead>
                  <tbody>
                    {(historicoData?.notas || []).map((n: any) => (
                      <tr key={n.id_inscripcion}>
                        <td className="font-mono text-xs text-[var(--color-accent)] font-bold">{n.codigo_eie}</td>
                        <td className="font-semibold text-[var(--text-main)]">{n.estudiante}</td>
                        <td className="font-mono text-xs text-[var(--text-muted)]">{n.ci}</td>
                        <td className="text-center font-mono">{n.libros_evaluados}</td>
                        <td className="text-center font-mono font-bold">{n.promedio_final ?? '—'}</td>
                        <td className="text-center font-mono">{n.nota_examen_nivel ?? '—'}</td>
                        <td className="text-right font-mono text-xs">
                          {n.aprobado_nivel === true ? (
                            <span className="text-emerald-600 dark:text-emerald-400 font-bold">APROBADO</span>
                          ) : n.aprobado_nivel === false ? (
                            <span className="text-red-500 font-bold">REPROBADO</span>
                          ) : (
                            <span className="text-[var(--text-muted)]">{n.estado_matricula}</span>
                          )}
                        </td>
                      </tr>
                    ))}
                    {(historicoData?.notas || []).length === 0 && (
                      <tr>
                        <td colSpan={7} className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                          Seleccione un paralelo para visualizar su acta histórica de calificaciones.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              ) : (
                <table className="compact-table">
                  <thead>
                    <tr>
                      <th>Código EIE</th>
                      <th>Estudiante</th>
                      <th className="text-center">Sesiones</th>
                      <th className="text-center">Presentes</th>
                      <th className="text-center">Atrasos</th>
                      <th className="text-center">Faltas</th>
                      <th className="text-right">% Asist.</th>
                    </tr>
                  </thead>
                  <tbody>
                    {(historicoData?.asistencias || []).map((a: any) => (
                      <tr key={a.id_inscripcion}>
                        <td className="font-mono text-xs text-[var(--color-accent)] font-bold">{a.codigo_eie}</td>
                        <td className="font-semibold text-[var(--text-main)]">{a.estudiante}</td>
                        <td className="text-center font-mono">{a.total_sesiones}</td>
                        <td className="text-center font-mono text-emerald-500 font-bold">{a.presentes}</td>
                        <td className="text-center font-mono text-amber-500">{a.atrasos}</td>
                        <td className="text-center font-mono text-red-500">{a.faltas}</td>
                        <td className="text-right font-mono font-bold text-[var(--text-main)]">{a.porcentaje_asistencia}%</td>
                      </tr>
                    ))}
                    {(historicoData?.asistencias || []).length === 0 && (
                      <tr>
                        <td colSpan={7} className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                          Seleccione un paralelo para visualizar el registro histórico de asistencias.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              )}
            </div>
          </div>
        </div>
      ) : (
      <div className="lg:flex-1 min-h-0 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5 p-2 lg:overflow-hidden">

        <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
            <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider flex items-center gap-1.5 font-sans">
              <GraduationCap className="w-3.5 h-3.5 text-[var(--color-accent)]" />
              1. Programas ({programas.length})
            </h3>
            <span className="text-xs font-mono text-[var(--text-muted)]">Paso 1</span>
          </div>

          <form onSubmit={handleCrearPrograma} className="my-2 p-2 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-1.5 text-xs shrink-0">
            <input
              type="text"
              placeholder="Nombre programa (4-80 car., ej: Inglés Militar)"
              value={formProg.nombre}
              onChange={(e) => setFormProg({ ...formProg, nombre: e.target.value })}
              className="w-full bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs text-[var(--text-main)] outline-none"
              required
              minLength={4}
              maxLength={80}
            />
            <div className="grid grid-cols-2 gap-1.5">
              <select
                value={formProg.id_idioma}
                onChange={(e) => setFormProg({ ...formProg, id_idioma: e.target.value })}
                className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-1.5 py-1 text-xs text-[var(--text-main)] outline-none"
              >
                {idiomas.map((i) => (
                  <option key={i.id_idioma} value={i.id_idioma}>{i.nombre_idioma}</option>
                ))}
              </select>
              <select
                value={formProg.id_tipo_programa}
                onChange={(e) => setFormProg({ ...formProg, id_tipo_programa: e.target.value })}
                className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-1.5 py-1 text-xs text-[var(--text-main)] outline-none"
              >
                {tiposPrograma.map((tp) => (
                  <option key={tp.id_tipo_programa} value={tp.id_tipo_programa}>{tp.nombre_tipo_programa}</option>
                ))}
              </select>
            </div>
            <button
              type="submit"
              className="w-full py-1 btn btn-primary rounded text-xs font-bold"
            >
              + Crear Programa
            </button>
          </form>

          <div className="flex-1 min-h-0 overflow-y-auto space-y-1.5 pr-1">
            {programas.map((p) => {
              const selected = programaSeleccionado?.id_programa === p.id_programa;
              return (
                <div
                  key={p.id_programa}
                  onClick={() => {
                    setProgramaSeleccionado(p);
                    setNivelSeleccionado(p.niveles?.[0] || null);
                  }}
                  className={`p-2 rounded-[2px] border cursor-pointer transition flex items-center justify-between text-xs ${
                    selected
                      ? 'bg-[var(--bg-surface)] border-[var(--color-accent)] ring-1 ring-[var(--color-accent)]/50'
                      : 'bg-[var(--bg-card)] border-[var(--border-fine)] hover:border-[var(--color-accent)]'
                  }`}
                >
                  <div className="min-w-0 pr-1">
                    <h4 className="font-bold text-[var(--text-main)] truncate">{p.nombre_programa}</h4>
                    <p className="text-xs text-[var(--text-muted)] truncate">
                      {p.idioma?.nombre_idioma} • {p.tipo_programa?.nombre_tipo_programa || p.tipoPrograma?.nombre_tipo_programa}
                    </p>
                    <span className="text-xs text-[var(--color-accent)] font-mono font-bold">
                      {p.niveles?.length || 0} niveles configurados
                    </span>
                  </div>
                  <div className="flex items-center gap-1 shrink-0">
                    <button
                      type="button"
                      onClick={(e) => {
                        e.stopPropagation();
                        setModalBajaEst({ tipo: 'programas', id: p.id_programa, nombre: p.nombre_programa });
                      }}
                      className="p-1 rounded text-[var(--text-muted)] hover:text-amber-500 hover:bg-amber-500/10 transition"
                      title="Dar de baja programa"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                    </button>
                    <ChevronRight className={`w-3.5 h-3.5 shrink-0 ${selected ? 'text-[var(--color-accent)]' : 'text-[var(--text-muted)]'}`} />
                  </div>
                </div>
              );
            })}
          </div>
        </div>

        <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
            <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider flex items-center gap-1.5 font-sans truncate">
              <Layers className="w-3.5 h-3.5 text-emerald-500" />
              2. Niveles: <span className="text-[var(--color-accent)] truncate max-w-[120px]">{programaSeleccionado?.nombre_programa || '—'}</span>
            </h3>
            <span className="text-xs font-mono text-[var(--text-muted)]">Paso 2</span>
          </div>

          {programaSeleccionado ? (
            <>
              <form onSubmit={handleCrearNivel} className="my-2 p-2 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-1.5 text-xs shrink-0">
                <div className="grid grid-cols-2 gap-1.5">
                  <input
                    type="number"
                    min="1"
                    placeholder="N° Nivel"
                    value={formNivel.numero}
                    onChange={(e) => setFormNivel({ ...formNivel, numero: parseInt(e.target.value) || 1 })}
                    className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs text-[var(--text-main)] font-mono"
                    required
                  />
                  <input
                    type="number"
                    min="1"
                    placeholder="Cant. Libros"
                    value={formNivel.cantidad_libros}
                    onChange={(e) => setFormNivel({ ...formNivel, cantidad_libros: parseInt(e.target.value) || 6 })}
                    className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs text-[var(--text-main)] font-mono"
                    required
                  />
                </div>
                <input
                  type="text"
                  placeholder="Nombre nivel (4-80 car., ej: Básico 1 / Nivel 1)"
                  value={formNivel.nombre}
                  onChange={(e) => setFormNivel({ ...formNivel, nombre: e.target.value })}
                  className="w-full bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs text-[var(--text-main)] outline-none"
                  required
                  minLength={4}
                  maxLength={80}
                />
                <button
                  type="submit"
                  className="w-full py-1 btn btn-primary rounded text-xs font-bold"
                >
                  + Añadir Nivel Secuencial
                </button>
              </form>

              <div className="flex-1 min-h-0 overflow-y-auto space-y-1.5 pr-1">
                {(programaSeleccionado.niveles || []).map((n: any) => {
                  const selected = nivelSeleccionado?.id_nivel === n.id_nivel;
                  return (
                    <div
                      key={n.id_nivel}
                      onClick={() => setNivelSeleccionado(n)}
                      className={`p-2 rounded-[2px] border cursor-pointer transition flex items-center justify-between text-xs ${
                        selected
                          ? 'bg-[var(--bg-surface)] border-emerald-500 ring-1 ring-emerald-500/50'
                          : 'bg-[var(--bg-card)] border-[var(--border-fine)] hover:border-emerald-500/50'
                      }`}
                    >
                      <div className="min-w-0 pr-1">
                        <h4 className="font-bold text-[var(--text-main)] truncate">
                          Nivel {n.numero_nivel}: {n.nombre_nivel}
                        </h4>
                        <p className="text-xs text-[var(--text-muted)] font-mono truncate">
                          {n.libros?.length || 0} de {n.cantidad_libros_nivel} libros asignados
                        </p>
                      </div>
                      <div className="flex items-center gap-1 shrink-0">
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            setModalBajaEst({ tipo: 'niveles', id: n.id_nivel, nombre: `Nivel ${n.numero_nivel}: ${n.nombre_nivel}` });
                          }}
                          className="p-1 rounded text-[var(--text-muted)] hover:text-amber-500 hover:bg-amber-500/10 transition"
                          title="Dar de baja nivel"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                        <ChevronRight className={`w-3.5 h-3.5 shrink-0 ${selected ? 'text-emerald-500' : 'text-[var(--text-muted)]'}`} />
                      </div>
                    </div>
                  );
                })}
              </div>
            </>
          ) : (
            <div className="flex-1 flex items-center justify-center text-xs text-[var(--text-muted)] font-mono">
              Seleccione un programa a la izquierda.
            </div>
          )}
        </div>

        <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 flex flex-col justify-between shadow-xs lg:overflow-hidden">
          <div className="flex items-center justify-between pb-2 border-b border-[var(--border-fine)] shrink-0">
            <h3 className="text-xs font-bold text-[var(--text-main)] uppercase tracking-wider flex items-center gap-1.5 font-sans truncate">
              <BookOpen className="w-3.5 h-3.5 text-purple-500" />
              3. Libros: <span className="text-emerald-600 dark:text-emerald-400 truncate max-w-[120px]">{nivelSeleccionado?.nombre_nivel || '—'}</span>
            </h3>
            <span className="text-xs font-mono text-[var(--text-muted)]">Paso 3</span>
          </div>

          {nivelSeleccionado ? (
            <>
              <form onSubmit={handleCrearLibro} className="my-2 p-2 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-1.5 text-xs shrink-0">
                <div className="grid grid-cols-3 gap-1.5">
                  <input
                    type="number"
                    min="1"
                    placeholder="N°"
                    value={formLibro.numero}
                    onChange={(e) => setFormLibro({ ...formLibro, numero: parseInt(e.target.value) || 1 })}
                    className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs text-[var(--text-main)] font-mono"
                    required
                  />
                  <input
                    type="text"
                    placeholder="Título (4-80 car., ej: Book 1 - ALC)"
                    value={formLibro.nombre}
                    onChange={(e) => setFormLibro({ ...formLibro, nombre: e.target.value })}
                    className="col-span-2 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded px-2 py-1 text-xs text-[var(--text-main)] outline-none"
                    required
                    minLength={4}
                    maxLength={80}
                  />
                </div>
                <button
                  type="submit"
                  className="w-full py-1 btn btn-primary rounded text-xs font-bold"
                >
                  + Asignar Libro al Nivel
                </button>
              </form>

              <div className="flex-1 min-h-0 overflow-y-auto space-y-1.5 pr-1">
                {(nivelSeleccionado.libros || []).map((lib: any) => (
                  <div
                    key={lib.id_libro}
                    className="p-2 rounded-[2px] border border-[var(--border-fine)] bg-[var(--bg-surface)] flex items-center justify-between text-xs font-mono"
                  >
                    <div className="flex items-center gap-2 truncate">
                      <span className="w-4 h-4 rounded-[1px] bg-purple-950/40 text-purple-400 border border-purple-500/30 flex items-center justify-center font-mono text-xs font-bold shrink-0">
                        {lib.numero_libro}
                      </span>
                      <span className="font-semibold text-[var(--text-main)] font-sans truncate">{lib.nombre_libro}</span>
                    </div>
                    <button
                      type="button"
                      onClick={() => setModalBajaEst({ tipo: 'libros', id: lib.id_libro, nombre: `Libro ${lib.numero_libro}: ${lib.nombre_libro}` })}
                      className="p-1 rounded text-[var(--text-muted)] hover:text-amber-500 hover:bg-amber-500/10 transition shrink-0"
                      title="Dar de baja libro"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                    </button>
                  </div>
                ))}
                {(nivelSeleccionado.libros || []).length === 0 && (
                  <p className="text-xs text-[var(--text-muted)] p-4 text-center font-mono">
                    No hay libros asignados aún a este nivel.
                  </p>
                )}
              </div>
            </>
          ) : (
            <div className="flex-1 flex items-center justify-center text-xs text-[var(--text-muted)] font-mono">
              Seleccione un nivel al medio.
            </div>
          )}
        </div>
      </div>
      )}

      {modalAperturaGestion && (
        <div className="fixed inset-0 z-50 bg-black/75 backdrop-blur-[2px] flex items-center justify-center p-4">
          <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[3px] max-w-md w-full p-5 shadow-2xl space-y-4">
            <div className="flex items-center justify-between border-b border-[var(--border-fine)] pb-2.5">
              <div className="flex items-center gap-2">
                <Calendar className="w-4 h-4 text-[var(--color-accent)]" />
                <h3 className="text-sm font-bold text-[var(--text-main)]">Apertura de Gestión Académica</h3>
              </div>
              <button type="button" onClick={() => setModalAperturaGestion(false)} className="text-[var(--text-muted)] hover:text-[var(--text-main)]">
                <X className="w-4 h-4" />
              </button>
            </div>

            <form onSubmit={handleAperturarGestion} className="space-y-3 text-xs">
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => setModoApertura('automatico')}
                  className={`p-2 rounded-[2px] border font-mono font-bold text-center transition flex items-center justify-center gap-1.5 ${
                    modoApertura === 'automatico'
                      ? 'bg-[#1B3B2B] text-white border-[#1B3B2B] dark:bg-amber-500/20 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500'
                      : 'bg-[var(--bg-surface)] text-[var(--text-muted)] border-[var(--border-fine)]'
                  }`}
                >
                  <Sparkles className="w-3.5 h-3.5" />
                  <span>Automática</span>
                </button>
                <button
                  type="button"
                  onClick={() => setModoApertura('manual')}
                  className={`p-2 rounded-[2px] border font-mono font-bold text-center transition ${
                    modoApertura === 'manual'
                      ? 'bg-[#1B3B2B] text-white border-[#1B3B2B] dark:bg-amber-500/20 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500'
                      : 'bg-[var(--bg-surface)] text-[var(--text-muted)] border-[var(--border-fine)]'
                  }`}
                >
                  Manual
                </button>
              </div>

              {modoApertura === 'automatico' ? (
                <div className="p-3 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)] space-y-1">
                  <span className="text-xs font-mono uppercase text-[var(--text-muted)] block">
                    Siguiente Periodo Correlativo Sugerido
                  </span>
                  <p className="text-lg font-black font-mono text-[var(--color-accent)]">{siguienteSugerido}</p>
                  {!puedeAperturarAuto && (
                    <p className="text-xs text-red-500 font-semibold">
                      El periodo correlativo ({siguienteSugerido}) excede el máximo permitido ({anioMaximoServer}).
                    </p>
                  )}
                </div>
              ) : (
                <div>
                  <label className="text-xs font-mono text-[var(--text-muted)] block mb-1">
                    Año de Gestión ({anioActualServer} a {anioMaximoServer}) *
                  </label>
                  <input
                    type="number"
                    min={anioActualServer}
                    max={anioMaximoServer}
                    value={anioManual}
                    onChange={(e) => setAnioManual(parseInt(e.target.value, 10) || anioActualServer)}
                    className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs font-mono font-bold text-[var(--text-main)]"
                    required
                  />
                  <span className="text-xs font-mono text-[var(--text-muted)] block mt-1">
                    Bloqueado para años pasados (&lt; {anioActualServer}) y futuros &gt; {anioMaximoServer}.
                  </span>
                </div>
              )}

              <div>
                <label className="text-xs font-mono text-[var(--text-muted)] block mb-1">Estado Inicial</label>
                <select
                  value={estadoApertura}
                  onChange={(e) => setEstadoApertura(e.target.value as 'Activa' | 'Cerrada')}
                  className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded px-2.5 py-1.5 text-xs font-mono text-[var(--text-main)]"
                >
                  <option value="Activa">Activa</option>
                  <option value="Cerrada">Cerrada (Solo Lectura)</option>
                </select>
              </div>

              <div className="flex items-center justify-end gap-2 pt-2 border-t border-[var(--border-fine)]">
                <button
                  type="button"
                  onClick={() => setModalAperturaGestion(false)}
                  className="btn btn-secondary text-xs px-3 py-1.5"
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  disabled={abriendoGestion || (modoApertura === 'automatico' && !puedeAperturarAuto)}
                  className="btn btn-primary text-xs px-4 py-1.5 disabled:opacity-50"
                >
                  {abriendoGestion ? 'Aperturando...' : 'Confirmar Apertura'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      <ConfirmBajaModal
        open={Boolean(modalBajaEst)}
        onClose={() => setModalBajaEst(null)}
        onConfirm={handleConfirmarBajaEstructura}
        titulo={`Baja Lógica de ${modalBajaEst?.tipo === 'programas' ? 'Programa' : modalBajaEst?.tipo === 'niveles' ? 'Nivel' : 'Libro'}`}
        nombreRegistro={modalBajaEst?.nombre || ''}
        descripcion="El elemento dejará de mostrarse en la estructura académica operativa y podrá reactivarse desde /logs."
        loading={procesandoBaja}
        labelBoton="Ejecutar Baja"
      />
    </div>
  );
}
