'use client';

import React, { useMemo } from 'react';
import { Printer, X, FileSpreadsheet, FileText, Loader2 } from 'lucide-react';

export interface ReportSummaryItem {
  label: string;
  valor: string | number;
  highlight?: 'emerald' | 'amber' | 'red' | 'default';
}

export interface ReportColumn<T = Record<string, any>> {
  key: string;
  label: string;
  align?: 'left' | 'center' | 'right';
  render?: (row: T, index: number) => React.ReactNode;
  csvValue?: (row: T, index: number) => string | number;
}

export interface ReportSignature {
  nombre: string;
  cargo: string;
}

interface InstitutionalReportModalProps {
  isOpen: boolean;
  onClose: () => void;
  title: string;
  subtitle?: string;
  codigoDoc?: string;
  usuarioEmisor?: string;
  resumen?: ReportSummaryItem[];
  columns: ReportColumn<any>[];
  rows: any[];
  extraHeaderBlock?: React.ReactNode;
  firmas?: ReportSignature[];
  csvFilename?: string;
  loading?: boolean;
  emptyText?: string;
}

const DEFAULT_FIRMAS: ReportSignature[] = [
  { nombre: 'Responsable de Módulo', cargo: 'Elaborado / Verificado por' },
  { nombre: 'Jefatura Académica', cargo: 'V° B° Jefatura de Estudios · EIE' },
  { nombre: 'Dirección General', cargo: 'Comandante / Director EIE - CEDMIL' },
];

export default function InstitutionalReportModal({
  isOpen,
  onClose,
  title,
  subtitle,
  codigoDoc,
  usuarioEmisor,
  resumen = [],
  columns,
  rows,
  extraHeaderBlock,
  firmas = DEFAULT_FIRMAS,
  csvFilename,
  loading = false,
  emptyText = 'No existen registros para los criterios seleccionados.',
}: InstitutionalReportModalProps) {
  const fechaEmision = useMemo(() => {
    try {
      return new Intl.DateTimeFormat('es-BO', {
        dateStyle: 'medium',
        timeStyle: 'medium',
      }).format(new Date());
    } catch {
      return new Date().toLocaleString('es-BO');
    }
  }, [isOpen]);

  if (!isOpen) return null;

  const handleDownloadCsv = () => {
    const escapeCell = (val: unknown) => {
      const s = val === null || val === undefined ? '' : String(val);
      const clean = s.replace(/"/g, '""');
      return `"${clean}"`;
    };

    const header = columns.map((c) => escapeCell(c.label)).join(',');
    const body = rows.map((row, idx) =>
      columns
        .map((c) => {
          const val = c.csvValue ? c.csvValue(row, idx) : row[c.key];
          return escapeCell(val);
        })
        .join(',')
    );

    const bom = '\uFEFF';
    const csvContent = bom + [header, ...body].join('\r\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = csvFilename || `reporte_eie_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  const highlightClasses = (h?: ReportSummaryItem['highlight']) => {
    if (h === 'emerald') return 'text-emerald-700';
    if (h === 'amber') return 'text-amber-700';
    if (h === 'red') return 'text-red-700';
    return 'text-neutral-900';
  };

  return (
    <div
      className="printable-report-overlay fixed inset-0 z-[120] bg-black/75 backdrop-blur-sm flex items-start justify-center overflow-y-auto p-3 sm:p-6"
      role="dialog"
      aria-modal="true"
      aria-label={title}
    >
      <div className="w-full max-w-5xl bg-white dark:bg-zinc-900 text-zinc-950 rounded-xl shadow-2xl border border-zinc-300 dark:border-zinc-700 overflow-hidden my-auto">

        <div className="no-print report-modal-toolbar sticky top-0 bg-zinc-100 text-zinc-900 dark:bg-zinc-900 dark:text-zinc-100 px-5 py-3.5 border-b border-zinc-300 dark:border-zinc-700 flex flex-wrap items-center justify-between gap-2 z-10">
          <div className="flex items-center gap-2 min-w-0">
            <FileText className="w-5 h-5 text-emerald-700 dark:text-emerald-400 shrink-0" />
            <div className="min-w-0">
              <h3 className="text-sm font-bold text-zinc-900 dark:text-zinc-100 truncate">
                Previsualización de Documento Institucional
              </h3>
              <p className="text-[11px] text-zinc-600 dark:text-zinc-400 truncate">
                {title} · {rows.length} registro{rows.length === 1 ? '' : 's'}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            {rows.length > 0 && (
              <button
                type="button"
                onClick={handleDownloadCsv}
                className="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white hover:bg-zinc-50 dark:bg-zinc-800 dark:hover:bg-zinc-700 border border-zinc-300 dark:border-zinc-600 text-zinc-900 dark:text-zinc-100 text-xs font-semibold shadow-sm transition cursor-pointer"
              >
                <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-700 dark:text-emerald-400" />
                Exportar CSV
              </button>
            )}
            <button
              type="button"
              onClick={() => window.print()}
              disabled={loading}
              className="flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow transition cursor-pointer disabled:opacity-50"
            >
              <Printer className="w-3.5 h-3.5" />
              Imprimir / Guardar PDF
            </button>
            <button
              type="button"
              onClick={onClose}
              className="p-1.5 rounded-lg text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-800 transition cursor-pointer"
              aria-label="Cerrar reporte"
            >
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        <div id="institutional-report-sheet" className="printable-report bg-white text-zinc-950 p-6 sm:p-8 space-y-5">

          <div className="flex h-1.5 w-full rounded-full overflow-hidden">
            <div className="flex-1 bg-[#D52B1E]" />
            <div className="flex-1 bg-[#F9E300]" />
            <div className="flex-1 bg-[#007934]" />
          </div>

          <div className="border-b-2 border-zinc-800 pb-4 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div className="flex items-center gap-3.5">
              <img
                src="/images/logos/logo-eie.png"
                alt="Escudo Escuela de Idiomas del Ejército"
                className="w-14 h-14 object-contain shrink-0"
              />
              <div>
                <p className="text-[10px] font-bold tracking-[0.16em] text-zinc-600 uppercase">
                  COMANDO DE INSTITUTOS MILITARES · CEDMIL · SACA
                </p>
                <h2 className="text-base font-extrabold tracking-wider text-zinc-950 uppercase">
                  ESCUELA DE IDIOMAS DEL EJÉRCITO DE BOLIVIA
                </h2>
                <h3 className="text-xs font-bold text-emerald-800 tracking-wide uppercase mt-0.5">
                  {title}
                </h3>
                {subtitle && (
                  <p className="text-[11px] text-zinc-600 font-medium mt-0.5">{subtitle}</p>
                )}
              </div>
            </div>

            <div className="text-right text-[11px] font-mono text-zinc-800 bg-zinc-50 border border-zinc-300 rounded px-3 py-2 shrink-0">
              {codigoDoc && (
                <div>
                  <span className="font-bold text-zinc-950">DOC:</span> {codigoDoc}
                </div>
              )}
              <div>
                <span className="font-bold text-zinc-950">EMISIÓN:</span> {fechaEmision}
              </div>
              {usuarioEmisor && (
                <div>
                  <span className="font-bold text-zinc-950">OPERADOR:</span> {usuarioEmisor}
                </div>
              )}
            </div>
          </div>

          {extraHeaderBlock}

          {resumen.length > 0 && (
            <div
              className="grid gap-2.5 bg-zinc-50 p-3.5 rounded-lg border border-zinc-300 text-xs"
              style={{ gridTemplateColumns: `repeat(${Math.min(resumen.length, 4)}, minmax(0, 1fr))` }}
            >
              {resumen.map((item, i) => (
                <div key={i} className="border-r last:border-r-0 border-zinc-300 pr-2">
                  <span className="font-bold text-zinc-600 uppercase text-[10px] block">
                    {item.label}
                  </span>
                  <span className={`font-extrabold text-sm ${highlightClasses(item.highlight)}`}>
                    {item.valor}
                  </span>
                </div>
              ))}
            </div>
          )}

          {loading ? (
            <div className="py-12 flex flex-col items-center justify-center gap-2 text-zinc-600 text-xs">
              <Loader2 className="w-6 h-6 animate-spin text-emerald-700" />
              <span>Compilando documento oficial...</span>
            </div>
          ) : columns.length > 0 ? (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-[11px] border-collapse border border-zinc-300">
                <thead className="bg-zinc-200 text-zinc-950 font-bold uppercase text-[10px]">
                  <tr>
                    {columns.map((col) => (
                      <th
                        key={col.key}
                        className={`p-2 border border-zinc-300 text-zinc-950 ${
                          col.align === 'center'
                            ? 'text-center'
                            : col.align === 'right'
                            ? 'text-right'
                            : 'text-left'
                        }`}
                      >
                        {col.label}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {rows.length === 0 ? (
                    <tr>
                      <td
                        colSpan={columns.length}
                        className="p-6 text-center text-zinc-600 italic border border-zinc-300"
                      >
                        {emptyText}
                      </td>
                    </tr>
                  ) : (
                    rows.map((row, idx) => (
                      <tr key={idx} className="odd:bg-white even:bg-zinc-50 break-inside-avoid">
                        {columns.map((col) => (
                          <td
                            key={col.key}
                            className={`p-1.5 border border-zinc-300 text-zinc-800 ${
                              col.align === 'center'
                                ? 'text-center'
                                : col.align === 'right'
                                ? 'text-right'
                                : 'text-left'
                            }`}
                          >
                            {col.render ? col.render(row, idx) : row[col.key] ?? '—'}
                          </td>
                        ))}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          ) : null}

          <div className="pt-14 pb-2 grid grid-cols-1 sm:grid-cols-3 gap-6 text-center text-xs break-inside-avoid">
            {firmas.map((firma, idx) => (
              <div key={idx}>
                <div className="border-t border-zinc-800 pt-1.5 font-bold text-zinc-950">
                  {firma.nombre}
                </div>
                <div className="text-[10px] text-zinc-600">{firma.cargo}</div>
              </div>
            ))}
          </div>

          <div className="text-center text-[10px] text-zinc-600 border-t border-zinc-300 pt-2 italic">
            Documento Oficial de Control Académico y Administrativo · Sistema SACA - Escuela de Idiomas del Ejército de Bolivia
          </div>
        </div>
      </div>
    </div>
  );
}
