'use client';

import React, { useState, useEffect, useCallback } from 'react';
import {
  Database,
  Download,
  RefreshCw,
  HardDrive,
  Clock,
  CheckCircle2,
  AlertCircle,
  ShieldAlert,
  Play,
  FolderOpen,
} from 'lucide-react';
import { useAuthRole } from '@/context/SesionContext';

interface BackupFileItem {
  filename: string;
  fecha: string;
  size_bytes: number;
  size_kb: number;
  size_human: string;
}

interface BackupsResponse {
  ruta_host: string;
  ruta_contenedor: string;
  programacion: string;
  retencion_maxima: number;
  total_archivos: number;
  tamano_total_human: string;
  ultimo_respaldo: BackupFileItem | null;
  archivos: BackupFileItem[];
}

export default function DatabaseBackupsPanel() {
  const { esAdmin, esJefeAcademico, hidratado, autenticado, token, rolActivo } = useAuthRole();
  const puedeGestionarBackups = esAdmin || esJefeAcademico;

  const [data, setData] = useState<BackupsResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [generando, setGenerando] = useState(false);
  const [mensaje, setMensaje] = useState<{ tipo: 'ok' | 'error'; texto: string } | null>(null);

  const cargarBackups = useCallback(async () => {
    try {
      setLoading(true);
      const res = await fetch('/api/v1/backups', {
        headers: {
          Accept: 'application/json',
          'X-User-Rol': rolActivo || 'ADMIN',
        },
      });
      const json = await res.json();
      if (!res.ok) {
        throw new Error(json.message || 'No se pudo obtener el listado de respaldos.');
      }
      setData(json);
    } catch (err: any) {
      setMensaje({ tipo: 'error', texto: err.message || 'Error al consultar respaldos.' });
    } finally {
      setLoading(false);
    }
  }, [rolActivo]);

  useEffect(() => {
    if (!hidratado || !autenticado || !token) return;
    if (puedeGestionarBackups) {
      cargarBackups();
    } else {
      setLoading(false);
    }
  }, [hidratado, autenticado, token, puedeGestionarBackups, cargarBackups]);

  const handleGenerarManual = async () => {
    if (!puedeGestionarBackups || generando) return;
    setMensaje(null);
    setGenerando(true);
    try {
      const res = await fetch('/api/v1/backups/ejecutar', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-User-Rol': rolActivo || 'ADMIN',
        },
      });
      const json = await res.json();
      if (!res.ok) {
        throw new Error(json.detalle || json.message || 'Fallo al ejecutar respaldo manual.');
      }
      setMensaje({
        tipo: 'ok',
        texto: `${json.message}${json.archivo?.filename ? ` (${json.archivo.filename})` : ''}`,
      });
      await cargarBackups();
    } catch (err: any) {
      setMensaje({ tipo: 'error', texto: err.message || 'Error al generar respaldo.' });
    } finally {
      setGenerando(false);
    }
  };

  if (!puedeGestionarBackups) {
    return (
      <div className="h-full flex items-center justify-center p-6">
        <div className="max-w-md w-full bg-[var(--bg-card)] border border-red-500/40 rounded-[3px] p-6 text-center space-y-2.5">
          <ShieldAlert className="w-10 h-10 text-red-500 mx-auto" />
          <h3 className="text-sm font-bold text-[var(--text-main)] uppercase">
            Acceso Exclusivo de Administración
          </h3>
          <p className="text-xs text-[var(--text-muted)]">
            La generación y descarga de respaldos completos PostgreSQL (`.sql`) está restringida a Administración y Jefatura Académica.
          </p>
        </div>
      </div>
    );
  }

  return (
    <div className="h-full min-h-0 flex flex-col gap-2.5 overflow-hidden">

      <div className="bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] p-3 shrink-0 space-y-2.5 shadow-xs">
        <div className="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-[var(--border-fine)]">
          <div className="flex items-center gap-2">
            <Database className="w-4 h-4 text-[var(--military-gold-primary)]" />
            <div>
              <h2 className="text-xs font-bold uppercase tracking-wider text-[var(--text-main)]">
                Respaldos y Recuperación de Base de Datos PostgreSQL
              </h2>
              <p className="text-xs font-mono text-[var(--text-muted)]">
                Dump SQL vía `pg_dump` · Políticas automáticas SACA - CEDMIL
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={cargarBackups}
              disabled={loading || generando}
              className="btn btn-secondary text-xs px-2.5 py-1.5"
              title="Actualizar listado de respaldos"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin' : ''}`} />
              <span>Actualizar</span>
            </button>
            <button
              type="button"
              onClick={handleGenerarManual}
              disabled={generando}
              className="btn btn-primary text-xs px-3.5 py-1.5 font-bold"
            >
              {generando ? (
                <>
                  <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                  <span>Generando Dump SQL...</span>
                </>
              ) : (
                <>
                  <Play className="w-3.5 h-3.5" />
                  <span>Generar Backup Manual Ahora</span>
                </>
              )}
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-4 gap-2 text-xs">
          <div className="bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] p-2">
            <div className="flex items-center gap-1.5 text-xs font-mono uppercase text-[var(--text-muted)] font-bold">
              <FolderOpen className="w-3 h-3 text-[var(--color-accent)]" />
              <span>Ruta Mapeada (Host)</span>
            </div>
            <div className="font-mono font-bold text-[var(--text-main)] mt-0.5 truncate">
              {data?.ruta_host || './backups/'}
            </div>
          </div>

          <div className="bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] p-2">
            <div className="flex items-center gap-1.5 text-xs font-mono uppercase text-[var(--text-muted)] font-bold">
              <Clock className="w-3 h-3 text-emerald-500" />
              <span>Programación Automática</span>
            </div>
            <div className="font-mono font-semibold text-[var(--text-main)] mt-0.5 truncate">
              {data?.programacion || 'Diario 00:00 (La Paz)'}
            </div>
          </div>

          <div className="bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] p-2">
            <div className="flex items-center gap-1.5 text-xs font-mono uppercase text-[var(--text-muted)] font-bold">
              <HardDrive className="w-3 h-3 text-sky-500" />
              <span>Archivos / Retención</span>
            </div>
            <div className="font-mono font-bold text-[var(--text-main)] mt-0.5">
              {data?.total_archivos ?? 0} / {data?.retencion_maxima ?? 15} máx. ({data?.tamano_total_human || '0 B'})
            </div>
          </div>

          <div className="bg-[var(--bg-surface)] border border-[var(--border-fine)] rounded-[2px] p-2">
            <div className="text-xs font-mono uppercase text-[var(--text-muted)] font-bold">
              Último Respaldo
            </div>
            <div className="font-mono text-xs font-bold text-emerald-600 dark:text-emerald-400 mt-0.5 truncate">
              {data?.ultimo_respaldo ? data.ultimo_respaldo.fecha : 'Sin respaldos aún'}
            </div>
          </div>
        </div>

        {mensaje && (
          <div
            className={`p-2 rounded-[2px] border text-xs font-mono flex items-center gap-2 ${
              mensaje.tipo === 'ok'
                ? 'bg-emerald-950/20 border-emerald-500/40 text-emerald-600 dark:text-emerald-400'
                : 'bg-red-950/20 border-red-500/40 text-red-600 dark:text-red-400'
            }`}
          >
            {mensaje.tipo === 'ok' ? (
              <CheckCircle2 className="w-4 h-4 shrink-0" />
            ) : (
              <AlertCircle className="w-4 h-4 shrink-0" />
            )}
            <span className="break-words">{mensaje.texto}</span>
          </div>
        )}
      </div>

      <div className="flex-1 min-h-0 bg-[var(--bg-card)] border border-[var(--border-fine)] rounded-[2px] flex flex-col overflow-hidden shadow-xs">
        <div className="px-3 py-2 border-b border-[var(--border-fine)] bg-[var(--bg-surface)] flex items-center justify-between shrink-0">
          <span className="text-xs font-mono font-bold uppercase text-[var(--text-main)]">
            Historial de Archivos `.sql` en `./backups/`
          </span>
          <span className="text-xs font-mono text-[var(--text-muted)]">
            {data?.archivos?.length || 0} archivo(s) disponible(s)
          </span>
        </div>

        <div className="flex-1 min-h-0 overflow-y-auto">
          <table className="compact-table w-full">
            <thead>
              <tr>
                <th>Nombre del Respaldo (.sql)</th>
                <th>Fecha de Generación</th>
                <th className="text-right">Tamaño</th>
                <th className="text-right">Descarga Directa</th>
              </tr>
            </thead>
            <tbody>
              {loading && !data ? (
                <tr>
                  <td colSpan={4} className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                    Leyendo directorio ./backups/ ...
                  </td>
                </tr>
              ) : !data || data.archivos.length === 0 ? (
                <tr>
                  <td colSpan={4} className="p-8 text-center text-xs font-mono text-[var(--text-muted)]">
                    No existen archivos `.sql` en `./backups/`. Presione <strong>Generar Backup Manual Ahora</strong> para crear el primer respaldo.
                  </td>
                </tr>
              ) : (
                data.archivos.map((file) => (
                  <tr key={file.filename}>
                    <td className="font-mono font-bold text-xs text-[var(--text-main)]">
                      {file.filename}
                    </td>
                    <td className="font-mono text-xs text-[var(--text-muted)]">{file.fecha}</td>
                    <td className="font-mono text-xs text-right font-semibold text-[var(--text-main)]">
                      {file.size_human}
                    </td>
                    <td className="text-right">
                      <a
                        href={`/api/v1/backups/descargar/${encodeURIComponent(file.filename)}`}
                        download={file.filename}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-[2px] bg-[var(--military-green-subtle)] border border-[var(--border-accent)] text-[var(--military-green-primary)] dark:text-[var(--military-gold-primary)] hover:opacity-85 font-mono text-xs font-bold transition"
                      >
                        <Download className="w-3 h-3" />
                        <span>Descargar .sql</span>
                      </a>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
