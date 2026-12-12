'use client';

import React from 'react';
import { LucideIcon, Shield } from 'lucide-react';

export interface TacticalPageLoaderProps {
  visible: boolean;
  fadingOut?: boolean;
  moduleName: string;
  icon?: LucideIcon | null;
  onDismiss?: () => void;
  fullScreen?: boolean;
}

export function TacticalPageLoader({
  visible,
  fadingOut = false,
  moduleName,
  icon: ModuleIcon,
  onDismiss,
  fullScreen = false,
}: TacticalPageLoaderProps) {
  if (!visible) return null;

  const Icon = ModuleIcon || Shield;
  const label = (moduleName || 'SISTEMA').trim().toUpperCase();

  return (
    <div
      role="status"
      aria-live="polite"
      aria-label={`Cargando módulo ${label}`}
      onClick={onDismiss}
      className={`tactical-page-loader no-print ${
        fullScreen ? 'fixed inset-0' : 'fixed top-[50px] inset-x-0 bottom-0 lg:absolute lg:inset-0'
      } z-40 flex items-center justify-center p-4 overflow-hidden select-none backdrop-blur-sm bg-[#F4F3EF]/85 dark:bg-[#0A0C0B]/85 transition-opacity duration-150 ease-out ${
        fadingOut ? 'opacity-0 pointer-events-none' : 'opacity-100 cursor-wait'
      }`}
    >

      <div className="tactical-loader-grid pointer-events-none" aria-hidden="true" />

      <div className="tactical-scan-line pointer-events-none" aria-hidden="true" />

      <div
        onClick={(e) => e.stopPropagation()}
        className="tactical-loader-card relative w-full max-w-[330px] sm:max-w-sm bg-white/95 dark:bg-[#121614]/95 border border-[#1B3B2B]/35 dark:border-[#F59E0B]/45 shadow-xl px-5 py-5 sm:px-6 sm:py-6 overflow-hidden"
      >

        <span className="absolute top-0 left-0 w-3 h-3 border-t-2 border-l-2 border-[#1B3B2B] dark:border-[#F59E0B] pointer-events-none" />
        <span className="absolute top-0 right-0 w-3 h-3 border-t-2 border-r-2 border-[#1B3B2B] dark:border-[#F59E0B] pointer-events-none" />
        <span className="absolute bottom-0 left-0 w-3 h-3 border-b-2 border-l-2 border-[#1B3B2B] dark:border-[#F59E0B] pointer-events-none" />
        <span className="absolute bottom-0 right-0 w-3 h-3 border-b-2 border-r-2 border-[#1B3B2B] dark:border-[#F59E0B] pointer-events-none" />

        <div className="tactical-scan-beam pointer-events-none" aria-hidden="true" />

        <div className="relative z-10 flex flex-col items-center text-center gap-3">

          <div className="relative flex items-center justify-center">
            <div className="w-14 h-14 rounded-full bg-[#F4F3EF] dark:bg-[#0A0C0B] border border-[#1B3B2B]/40 dark:border-[#F59E0B]/50 flex items-center justify-center p-2 shadow-inner">
              <img
                src="/images/logos/logo-eie.png"
                alt="Escudo EIE"
                className="w-full h-full object-contain"
              />
            </div>
            <div className="absolute -bottom-1 -right-1 w-6 h-6 rounded-[2px] bg-[#1B3B2B] dark:bg-[#F59E0B] text-white dark:text-zinc-950 border border-white dark:border-[#121614] flex items-center justify-center shadow-xs">
              <Icon className="w-3.5 h-3.5" />
            </div>
          </div>

          <div className="space-y-1 w-full min-w-0">
            <div className="inline-flex items-center justify-center gap-1.5 px-2.5 py-0.5 bg-[#1B3B2B]/10 dark:bg-[#F59E0B]/15 border border-[#1B3B2B]/25 dark:border-[#F59E0B]/35 text-xs sm:text-xs font-mono font-bold tracking-wider text-[#1B3B2B] dark:text-[#F59E0B] uppercase max-w-full truncate">
              <span className="w-1.5 h-1.5 rounded-full bg-emerald-600 dark:bg-[#F59E0B] animate-pulse shrink-0" />
              <span className="truncate">SACA // CARGANDO MÓDULO {label}</span>
            </div>

            <p className="text-xs font-sans font-semibold text-[#4B524E] dark:text-zinc-300 truncate">
              Escuela de Idiomas del Ejército · CEDMIL
            </p>
          </div>

          <div className="w-full space-y-1.5">
            <div className="h-1.5 w-full bg-[#EAE8E1] dark:bg-[#181E1B] border border-[#D4D4D0] dark:border-[#242B27] overflow-hidden relative">
              <div className="tactical-progress-sweep h-full w-2/5 bg-gradient-to-r from-[#1B3B2B] via-[#D97706] to-[#1B3B2B] dark:from-[#4D6B53] dark:via-[#F59E0B] dark:to-[#4D6B53]" />
            </div>
            <div className="flex items-center justify-between text-xs font-mono text-[#727A75] dark:text-zinc-400 uppercase tracking-wider">
              <span>DESPLEGANDO INTERFAZ</span>
              <span className="text-[#1B3B2B] dark:text-emerald-400 font-bold">EN LÍNEA</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}

export interface TacticalSubtabProgressBarProps {
  active: boolean;
  className?: string;
}

export function TacticalSubtabProgressBar({
  active,
  className = '',
}: TacticalSubtabProgressBarProps) {
  return (
    <div
      aria-hidden="true"
      className={`no-print pointer-events-none absolute top-0 left-0 right-0 h-[2px] z-30 overflow-hidden transition-opacity duration-150 ${
        active ? 'opacity-100' : 'opacity-0'
      } ${className}`}
    >
      <div className="h-full w-full bg-[#1B3B2B]/15 dark:bg-[#F59E0B]/15 relative overflow-hidden">
        <div className="tactical-subbar-sweep h-full w-1/3 bg-gradient-to-r from-[#1B3B2B] via-[#D97706] to-[#1B3B2B] dark:from-[#4D6B53] dark:via-[#F59E0B] dark:to-[#10B981]" />
      </div>
    </div>
  );
}

export default TacticalPageLoader;
