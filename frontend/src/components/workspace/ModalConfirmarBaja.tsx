'use client';

import React, { useState, useEffect } from 'react';
import { AlertTriangle, Trash2, X, ShieldAlert } from 'lucide-react';

export interface ConfirmBajaModalProps {
  open: boolean;
  onClose: () => void;
  onConfirm: () => void | Promise<void>;
  titulo?: string;
  descripcion?: string;
  nombreRegistro: string;
  esFisica?: boolean;
  loading?: boolean;
  labelBoton?: string;
}

export function ConfirmBajaModal({
  open,
  onClose,
  onConfirm,
  titulo = 'Confirmar Baja Lógica',
  descripcion,
  nombreRegistro,
  esFisica = false,
  loading = false,
  labelBoton,
}: ConfirmBajaModalProps) {
  const [confirmText, setConfirmText] = useState('');

  useEffect(() => {
    if (open) {
      setConfirmText('');
    }
  }, [open, nombreRegistro]);

  if (!open) return null;

  const isConfirmed = confirmText.trim() === 'CONFIRMAR';
  const accentBorder = esFisica
    ? 'border-red-500/50 dark:border-red-500/40'
    : 'border-amber-500/50 dark:border-amber-500/40 dark:border-amber-500/60';
  const badgeBg = esFisica
    ? 'bg-red-500/10 border-red-500/30 text-red-700 dark:text-red-300'
    : 'bg-amber-500/10 border-amber-500/30 text-amber-700 dark:text-amber-300';

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!isConfirmed || loading) return;
    await onConfirm();
  };

  return (
    <div
      className="fixed inset-0 z-[110] bg-black/75 backdrop-blur-[2px] flex items-start sm:items-center justify-center overflow-y-auto p-3 sm:p-4"
      role="dialog"
      aria-modal="true"
      aria-labelledby="confirm-baja-title"
    >
      <div
        className={`bg-[var(--bg-card)] border ${accentBorder} rounded-[3px] mx-auto my-auto max-w-md w-full p-4 sm:p-5 shadow-2xl space-y-3.5 sm:space-y-4`}
      >

        <div className="flex items-start justify-between gap-3">
          <div className="flex items-center gap-2.5">
            <div
              className={`w-9 h-9 rounded-[2px] flex items-center justify-center shrink-0 border ${
                esFisica
                  ? 'bg-red-500/15 border-red-500/40 text-red-600 dark:text-red-400'
                  : 'bg-amber-500/15 border-amber-500/40 dark:border-amber-500/60 text-amber-600 dark:text-amber-400'
              }`}
            >
              {esFisica ? <Trash2 className="w-4 h-4" /> : <AlertTriangle className="w-4 h-4" />}
            </div>
            <div>
              <h3
                id="confirm-baja-title"
                className="text-sm font-bold text-[var(--text-main)] leading-tight"
              >
                {titulo}
              </h3>
              <p className="text-[10.5px] font-mono text-[var(--text-muted)] uppercase tracking-wider mt-0.5">
                {esFisica ? 'Acción Irreversible' : 'Control de Auditoría SACA'}
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            disabled={loading}
            className="text-[var(--text-muted)] hover:text-[var(--text-main)] p-1 rounded transition"
            aria-label="Cerrar modal"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        <div className={`p-3 rounded-[2px] border text-xs space-y-1.5 ${badgeBg}`}>
          <div className="flex items-start gap-2">
            <ShieldAlert className="w-4 h-4 shrink-0 mt-0.5" />
            <p className="font-semibold leading-snug">
              ¿Está seguro de dar de baja este registro? Dejará de estar disponible en el sistema operativo.
            </p>
          </div>
          {descripcion && (
            <p className="text-[11px] opacity-90 pl-6 leading-snug">{descripcion}</p>
          )}
        </div>

        <div className="px-3 py-2 rounded-[2px] bg-[var(--bg-surface)] border border-[var(--border-fine)]">
          <span className="block text-[10px] font-mono uppercase tracking-wider text-[var(--text-muted)]">
            Registro Seleccionado
          </span>
          <p className="text-xs font-bold text-[var(--text-main)] font-mono mt-0.5 break-words">
            {nombreRegistro}
          </p>
        </div>

        <form onSubmit={handleSubmit} className="space-y-3">
          <div className="space-y-1.5">
            <label
              htmlFor="confirm-baja-input"
              className="block text-xs text-[var(--text-main)] leading-snug"
            >
              Para confirmar, escriba la palabra{' '}
              <strong
                className={`font-mono px-1 py-0.2 rounded ${
                  esFisica
                    ? 'bg-red-500/15 text-red-600 dark:text-red-400'
                    : 'bg-amber-500/15 text-amber-700 dark:text-amber-400'
                }`}
              >
                CONFIRMAR
              </strong>{' '}
              en el recuadro:
            </label>
            <input
              id="confirm-baja-input"
              type="text"
              autoFocus
              autoComplete="off"
              spellCheck={false}
              value={confirmText}
              onChange={(e) => setConfirmText(e.target.value)}
              placeholder="Escriba CONFIRMAR"
              className="w-full bg-[var(--bg-surface)] border border-[var(--border-fine)] focus:border-[var(--color-accent)] rounded-[2px] px-3 py-2 text-xs font-mono text-[var(--text-main)] outline-none transition"
            />
          </div>

          <div className="flex items-center justify-end gap-2 pt-2 border-t border-[var(--border-fine)]">
            <button
              type="button"
              onClick={onClose}
              disabled={loading}
              className="btn btn-secondary text-xs px-3 py-1.5"
            >
              Cancelar
            </button>
            <button
              type="submit"
              disabled={!isConfirmed || loading}
              className={`px-3.5 py-1.5 rounded-[2px] text-xs font-bold font-mono transition flex items-center gap-1.5 ${
                !isConfirmed || loading
                  ? 'bg-zinc-300 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-500 cursor-not-allowed opacity-60'
                  : esFisica
                    ? 'bg-red-600 hover:bg-red-700 text-white shadow-xs cursor-pointer'
                    : 'bg-amber-600 hover:bg-amber-700 text-white shadow-xs cursor-pointer'
              }`}
            >
              {loading
                ? 'Procesando...'
                : labelBoton || (esFisica ? 'Eliminar Definitivamente' : 'Ejecutar Baja')}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
