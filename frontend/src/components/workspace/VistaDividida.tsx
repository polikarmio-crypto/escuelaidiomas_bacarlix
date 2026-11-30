'use client';

import React, { useEffect, useState } from 'react';
import {
  Search,
  Plus,
  RefreshCw,
  ChevronLeft,
  ChevronRight,
  ChevronsLeft,
  ChevronsRight,
  X,
  FileText,
} from 'lucide-react';
import { useDynamicPagination } from '@/hooks/useDynamicPagination';
import { TacticalSubtabProgressBar } from '@/components/workspace/PantallaCarga';

export interface TableSkeletonRowsProps {
  rows?: number;
  columns: number;
  rowHeight?: 44 | 56 | 60;
}

export function TableSkeletonRows({ rows = 8, columns, rowHeight = 56 }: TableSkeletonRowsProps) {
  const heightClass =
    rowHeight === 44
      ? 'min-h-[44px] h-[44px] row-1line'
      : rowHeight === 60
      ? 'min-h-[60px] h-[60px]'
      : 'min-h-[56px] h-[56px] row-2line';
  return (
    <>
      {Array.from({ length: rows }).map((_, rIdx) => (
        <tr key={`skeleton-${rIdx}`} data-skeleton-row="true" className={heightClass}>
          {Array.from({ length: columns }).map((__, cIdx) => (
            <td key={`skeleton-${rIdx}-${cIdx}`}>
              <div className="space-y-1.5 animate-pulse">
                <div
                  className="h-3 rounded-[2px] bg-zinc-300/70 dark:bg-zinc-800/80"
                  style={{ width: cIdx === 0 ? '68%' : cIdx === columns - 1 ? '55%' : '82%' }}
                />
                {rowHeight === 56 && cIdx <= 2 && (
                  <div className="h-2 rounded-[2px] bg-zinc-200/70 dark:bg-zinc-800/50 w-1/2" />
                )}
              </div>
            </td>
          ))}
        </tr>
      ))}
    </>
  );
}

export interface MetricItem {
  label: string;
  value: string | number;
  color?: string;
  sub?: string;
}

export interface PaginationConfig {
  currentPage: number;
  totalPages: number;
  totalItems: number;
  pageSize: number;
  onPageChange: (page: number) => void;
}

export interface WorkspaceSplitLayoutProps {

  title: string;
  subtitle?: string;
  metrics?: MetricItem[];
  searchQuery?: string;
  onSearchChange?: (query: string) => void;
  searchPlaceholder?: string;
  filterControls?: React.ReactNode;
  onNew?: () => void;
  newLabel?: string;
  onRefresh?: () => void;
  isRefreshing?: boolean;
  isLoading?: boolean;
  extraActions?: React.ReactNode;

  tableContent: React.ReactNode;
  pagination?: PaginationConfig;
  rowHeight?: 44 | 56;
  onPageSizeChange?: (pageSize: number) => void;
  skeletonColumns?: number;

  inspectorTitle?: string;
  inspectorSubtitle?: string;
  inspectorContent?: React.ReactNode;
  inspectorActions?: React.ReactNode;
  onCloseInspector?: () => void;
  hasSelection?: boolean;
  emptyInspectorMessage?: string;
  isEditing?: boolean;
}

export default function WorkspaceSplitLayout({
  title,
  metrics = [],
  searchQuery,
  onSearchChange,
  searchPlaceholder = 'Buscar registro...',
  filterControls,
  onNew,
  newLabel = 'Nuevo Registro',
  onRefresh,
  isRefreshing = false,
  isLoading = false,
  extraActions,
  tableContent,
  pagination,
  rowHeight = 56,
  onPageSizeChange,
  skeletonColumns = 6,
  inspectorTitle = 'EXPEDIENTE // DETALLE',
  inspectorSubtitle,
  inspectorContent,
  inspectorActions,
  onCloseInspector,
  hasSelection = false,
  emptyInspectorMessage = 'Seleccione un registro de la tabla para inspeccionar su ficha técnica o pulse [+ Nuevo].',
  isEditing = false,
}: WorkspaceSplitLayoutProps) {
  const [mobileInspectorOpen, setMobileInspectorOpen] = useState(false);
  const [subtabPulse, setSubtabPulse] = useState(false);

  useEffect(() => {
    if (isEditing) {
      setMobileInspectorOpen(true);
    }
  }, [isEditing]);

  useEffect(() => {
    setSubtabPulse(true);
    const t = setTimeout(() => setSubtabPulse(false), 220);
    return () => clearTimeout(t);
  }, [searchQuery, pagination?.currentPage]);

  const { pageSize: measuredPageSize, containerRef } = useDynamicPagination({
    rowHeight,
    minItems: 4,
    maxItems: 25,
  });

  useEffect(() => {
    if (onPageSizeChange) {
      onPageSizeChange(measuredPageSize);
    }
  }, [measuredPageSize, onPageSizeChange]);

  const effectivePageSize = pagination?.pageSize || measuredPageSize;

  const startItem = pagination
    ? Math.min((pagination.currentPage - 1) * effectivePageSize + 1, pagination.totalItems)
    : 0;
  const endItem = pagination
    ? Math.min(pagination.currentPage * effectivePageSize, pagination.totalItems)
    : 0;

  return (
    <div className="min-h-0 lg:h-full w-full flex flex-col lg:overflow-hidden bg-[var(--bg-base)] text-[var(--text-main)] font-sans">

      <header className="min-h-[48px] bg-white dark:bg-[#121614] border-b border-[#D4D4D0] dark:border-[#242B27] px-3 sm:px-4 py-2 xl:py-1.5 flex flex-wrap xl:flex-nowrap items-center justify-between gap-2 sm:gap-3 shrink-0 z-10 shadow-xs">

        <div className="flex items-center gap-3 min-w-0">
          <div className="flex items-center gap-2 shrink-0">
            <span className="w-2 h-2 rounded-none bg-[#D97706] dark:bg-[#F59E0B]" />
            <h1 className="text-xs sm:text-sm font-black font-display uppercase tracking-tight truncate text-[#111312] dark:text-white">
              {title}
            </h1>
          </div>

          {metrics.length > 0 && (
            <div className="hidden xl:flex items-center gap-3 pl-3 border-l border-[#D4D4D0] dark:border-[#242B27] text-xs font-mono">
              {metrics.map((m, idx) => (
                <div key={idx} className="flex items-center gap-1.5 whitespace-nowrap">
                  <span className="text-[10px] text-zinc-500 uppercase">{m.label}:</span>
                  <span
                    className="font-bold tabular-nums"
                    style={{ color: m.color || 'inherit' }}
                  >
                    {m.value}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="flex flex-wrap lg:flex-nowrap items-center gap-1.5 sm:gap-2 w-full lg:w-auto justify-end">

          {onSearchChange !== undefined && (
            <div className="relative flex-1 min-w-[140px] sm:flex-initial sm:w-52">
              <Search className="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-zinc-400 pointer-events-none" />
              <input
                type="text"
                value={searchQuery ?? ''}
                onChange={(e) => onSearchChange(e.target.value)}
                placeholder={searchPlaceholder}
                className="w-full bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] focus:border-[#D97706] dark:focus:border-[#F59E0B] pl-8 pr-2.5 py-1.5 text-xs font-mono text-[#111312] dark:text-white outline-none rounded-none"
              />
            </div>
          )}

          {filterControls && (
            <div className="flex flex-wrap items-center gap-1.5">{filterControls}</div>
          )}

          {onRefresh && (
            <button
              onClick={onRefresh}
              disabled={isRefreshing}
              className="p-2 sm:p-1.5 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] hover:border-zinc-400 text-zinc-600 dark:text-zinc-400 hover:text-black dark:hover:text-white transition disabled:opacity-50"
              title="Actualizar datos"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${isRefreshing ? 'animate-spin' : ''}`} />
            </button>
          )}

          {extraActions}

          {onNew && (
            <button
              onClick={() => {
                setMobileInspectorOpen(true);
                onNew();
              }}
              className="px-3 py-1.5 min-h-[34px] bg-[#F59E0B] hover:bg-[#D97706] text-zinc-950 font-mono font-black text-xs uppercase tracking-wider transition flex items-center gap-1.5 shadow-xs shrink-0"
            >
              <Plus className="w-3.5 h-3.5 text-zinc-950" />
              <span className="hidden sm:inline text-zinc-950">{newLabel}</span>
              <span className="sm:hidden text-zinc-950">Nuevo</span>
            </button>
          )}
        </div>
      </header>

      <div className="flex-1 grid grid-cols-12 min-h-0 lg:overflow-hidden relative">
        <TacticalSubtabProgressBar active={Boolean(isRefreshing || isLoading || subtabPulse)} />

        <div
          ref={containerRef}
          className="col-span-12 lg:col-span-8 flex flex-col justify-between min-h-0 lg:overflow-hidden lg:border-r border-[#D4D4D0] dark:border-[#242B27] bg-[var(--bg-base)]"
        >

          <div
            onClickCapture={() => {
              if (typeof window !== 'undefined' && window.innerWidth < 1024) {
                setMobileInspectorOpen(true);
              }
            }}
            className="workspace-table-container flex-1 min-h-0 overflow-x-auto lg:overflow-y-hidden flex flex-col justify-between"
          >
            {isLoading && (!pagination || pagination.totalItems === 0) ? (
              <table className="compact-table w-full min-w-[600px]">
                <thead>
                  <tr>
                    {Array.from({ length: skeletonColumns }).map((_, idx) => (
                      <th key={idx}>
                        <div className="h-2.5 w-16 rounded-[2px] bg-zinc-300/70 dark:bg-zinc-700/60 animate-pulse" />
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="overflow-hidden">
                  <TableSkeletonRows rows={effectivePageSize} columns={skeletonColumns} rowHeight={rowHeight} />
                </tbody>
              </table>
            ) : (
              <div className="flex-1 min-h-0 overflow-x-auto lg:overflow-hidden animate-panel-fade">{tableContent}</div>
            )}
          </div>

          {pagination && (
            <div className="tactical-pagination min-h-[44px] lg:h-11 lg:max-h-[44px] bg-white dark:bg-[#121614] border-t border-[#D4D4D0] dark:border-[#242B27] px-2.5 sm:px-4 py-1.5 lg:py-0 flex flex-wrap items-center justify-between gap-2 text-xs font-mono shrink-0">

              <div className="text-zinc-600 dark:text-zinc-400 text-[11px] tabular-nums">
                <span className="hidden sm:inline">Mostrando </span>
                <strong className="text-[#111312] dark:text-white">
                  {pagination.totalItems === 0 ? 0 : `${startItem}–${endItem}`}
                </strong>{' '}
                de <strong className="text-[#111312] dark:text-white">{pagination.totalItems}</strong>
              </div>

              <div className="flex items-center gap-1.5">
                {hasSelection && !mobileInspectorOpen && (
                  <button
                    type="button"
                    onClick={() => setMobileInspectorOpen(true)}
                    className="lg:hidden px-2 py-1 bg-[#EAE8E1] dark:bg-[#181E1B] border border-[#D4D4D0] dark:border-[#242B27] text-[10px] font-bold text-[#D97706] dark:text-[#F59E0B] uppercase"
                  >
                    Ver Ficha
                  </button>
                )}

                <div className="flex items-center gap-1">
                  <button
                    onClick={() => pagination.onPageChange(1)}
                    disabled={pagination.currentPage <= 1}
                    className="hidden sm:inline-flex p-1 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] text-zinc-700 dark:text-zinc-300 disabled:opacity-30 disabled:pointer-events-none hover:border-[#D97706] dark:hover:border-[#F59E0B] transition"
                    title="Primera página"
                  >
                    <ChevronsLeft className="w-3.5 h-3.5" />
                  </button>
                  <button
                    onClick={() => pagination.onPageChange(pagination.currentPage - 1)}
                    disabled={pagination.currentPage <= 1}
                    className="p-1.5 sm:p-1 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] text-zinc-700 dark:text-zinc-300 disabled:opacity-30 disabled:pointer-events-none hover:border-[#D97706] dark:hover:border-[#F59E0B] transition"
                    title="Página anterior"
                  >
                    <ChevronLeft className="w-3.5 h-3.5" />
                  </button>

                  <span className="px-2 sm:px-2.5 py-0.5 bg-[#EAE8E1] dark:bg-[#181E1B] border border-[#D4D4D0] dark:border-[#242B27] text-[11px] font-bold text-[#D97706] dark:text-[#F59E0B] tabular-nums whitespace-nowrap">
                    {pagination.currentPage} / {Math.max(pagination.totalPages, 1)}
                  </span>

                  <button
                    onClick={() => pagination.onPageChange(pagination.currentPage + 1)}
                    disabled={pagination.currentPage >= pagination.totalPages}
                    className="p-1.5 sm:p-1 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] text-zinc-700 dark:text-zinc-300 disabled:opacity-30 disabled:pointer-events-none hover:border-[#D97706] dark:hover:border-[#F59E0B] transition"
                    title="Siguiente página"
                  >
                    <ChevronRight className="w-3.5 h-3.5" />
                  </button>
                  <button
                    onClick={() => pagination.onPageChange(pagination.totalPages)}
                    disabled={pagination.currentPage >= pagination.totalPages}
                    className="hidden sm:inline-flex p-1 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] text-zinc-700 dark:text-zinc-300 disabled:opacity-30 disabled:pointer-events-none hover:border-[#D97706] dark:hover:border-[#F59E0B] transition"
                    title="Última página"
                  >
                    <ChevronsRight className="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
            </div>
          )}
        </div>

        <div
          className={`${
            mobileInspectorOpen && (hasSelection || isEditing)
              ? 'fixed inset-0 z-[95] bg-black/70 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4 lg:static lg:inset-auto lg:z-auto lg:bg-transparent lg:backdrop-blur-none lg:flex lg:p-0'
              : 'hidden lg:flex'
          } lg:col-span-4 flex-col min-h-0 lg:overflow-hidden`}
          onClick={() => {
            if (typeof window !== 'undefined' && window.innerWidth < 1024) {
              setMobileInspectorOpen(false);
            }
          }}
        >
          <div
            onClick={(e) => e.stopPropagation()}
            className="w-full max-h-[88dvh] sm:max-w-lg lg:max-w-none lg:max-h-none lg:h-full flex flex-col min-h-0 overflow-hidden bg-white dark:bg-[#121614] border-t sm:border lg:border-t-0 lg:border-0 border-[#D4D4D0] dark:border-[#242B27] rounded-t-xl sm:rounded-lg lg:rounded-none shadow-2xl lg:shadow-none"
          >

            <div className="p-3 border-b border-[#D4D4D0] dark:border-[#242B27] flex items-center justify-between shrink-0 bg-[#F4F3EF]/60 dark:bg-[#0D100F]">
              <div className="flex items-center gap-2 min-w-0">
                <span className="w-1.5 h-1.5 bg-[#D97706] dark:bg-[#F59E0B]" />
                <div className="min-w-0">
                  <span className="text-[11px] font-mono font-bold uppercase tracking-wider text-[#111312] dark:text-white block truncate">
                    {isEditing ? 'MODO EDICIÓN // FORMULARIO' : inspectorTitle}
                  </span>
                  {inspectorSubtitle && (
                    <span className="text-[10px] font-mono text-zinc-500 block truncate">
                      {inspectorSubtitle}
                    </span>
                  )}
                </div>
              </div>

              {(onCloseInspector || mobileInspectorOpen) && (hasSelection || isEditing) && (
                <button
                  type="button"
                  onClick={() => {
                    setMobileInspectorOpen(false);
                    if (onCloseInspector) onCloseInspector();
                  }}
                  className="p-1.5 text-zinc-500 hover:text-black dark:hover:text-white transition"
                  title="Cerrar ficha"
                  aria-label="Cerrar panel inspector"
                >
                  <X className="w-4 h-4" />
                </button>
              )}
            </div>

            <div className="flex-1 min-h-0 overflow-y-auto p-3 sm:p-4">
              {hasSelection || isEditing ? (
                inspectorContent
              ) : (
                <div className="h-full flex flex-col items-center justify-center text-center p-6 space-y-3 text-zinc-500">
                  <div className="w-12 h-12 bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#D4D4D0] dark:border-[#242B27] flex items-center justify-center text-zinc-400">
                    <FileText className="w-6 h-6 stroke-[1.5]" />
                  </div>
                  <div className="space-y-1 max-w-xs">
                    <p className="text-xs font-mono font-bold text-zinc-700 dark:text-zinc-300 uppercase">
                      Consola de Inspección
                    </p>
                    <p className="text-[11px] font-mono leading-relaxed text-zinc-500">
                      {emptyInspectorMessage}
                    </p>
                  </div>
                </div>
              )}
            </div>

            {(hasSelection || isEditing) && inspectorActions && (
              <div className="p-3 border-t border-[#D4D4D0] dark:border-[#242B27] bg-[#F4F3EF]/50 dark:bg-[#0D100F] shrink-0">
                {inspectorActions}
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
