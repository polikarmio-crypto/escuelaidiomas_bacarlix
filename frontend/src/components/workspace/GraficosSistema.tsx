'use client';

import React, { useState } from 'react';

export interface DonutItem {
  label: string;
  value: number;
  color: string;
  sublabel?: string;
}

export interface DonutChartProps {
  data: DonutItem[];
  title?: string;
  centerLabel?: string;
  centerValue?: string | number;
  size?: number;
  showLegend?: boolean;
  className?: string;
}

export function DonutChart({
  data,
  title,
  centerLabel = 'TOTAL',
  centerValue,
  size = 140,
  showLegend = true,
  className = '',
}: DonutChartProps) {
  const [hoveredIndex, setHoveredIndex] = useState<number | null>(null);

  const total = data.reduce((acc, curr) => acc + curr.value, 0) || 1;
  const radius = size * 0.38;
  const strokeWidth = size * 0.16;
  const center = size / 2;
  const circumference = 2 * Math.PI * radius;

  let accumulatedPercent = 0;

  const segments = data.map((item, index) => {
    const percent = item.value / total;
    const strokeDasharray = `${percent * circumference} ${circumference}`;
    const strokeDashoffset = -accumulatedPercent * circumference;
    accumulatedPercent += percent;

    return {
      ...item,
      percent: Math.round(percent * 100),
      strokeDasharray,
      strokeDashoffset,
      index,
    };
  });

  const activeItem = hoveredIndex !== null ? segments[hoveredIndex] : null;

  return (
    <div className={`flex flex-col h-full ${className}`}>
      {title && (
        <div className="flex items-center justify-between pb-2 mb-1 border-b border-[#D4D4D0] dark:border-[#242B27]">
          <span className="text-[11px] font-mono font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-300">
            {title}
          </span>
          <span className="text-[10px] font-mono text-zinc-500 tabular-nums">
            N={total}
          </span>
        </div>
      )}

      <div className="flex-1 flex flex-col sm:flex-row items-center justify-center gap-3 min-h-0">

        <div className="relative shrink-0 flex items-center justify-center w-full max-w-[140px]" style={{ maxWidth: size }}>
          <svg
            viewBox={`0 0 ${size} ${size}`}
            className="w-full h-auto transform -rotate-90"
          >

            <circle
              cx={center}
              cy={center}
              r={radius}
              fill="transparent"
              stroke="currentColor"
              strokeWidth={strokeWidth}
              className="text-[#EAE8E1] dark:text-[#181E1B]"
            />

            {segments.map((seg) => {
              const isHovered = hoveredIndex === seg.index;
              return (
                <circle
                  key={seg.index}
                  cx={center}
                  cy={center}
                  r={radius}
                  fill="transparent"
                  stroke={seg.color}
                  strokeWidth={isHovered ? strokeWidth + 4 : strokeWidth}
                  strokeDasharray={seg.strokeDasharray}
                  strokeDashoffset={seg.strokeDashoffset}
                  className="transition-all duration-200 cursor-pointer"
                  onMouseEnter={() => setHoveredIndex(seg.index)}
                  onMouseLeave={() => setHoveredIndex(null)}
                />
              );
            })}
          </svg>

          <div className="absolute inset-0 flex flex-col items-center justify-center pointer-events-none text-center px-1">
            <span className="text-base sm:text-lg font-black font-mono leading-none tracking-tight text-[#111312] dark:text-[#F4F4F0] tabular-nums">
              {activeItem
                ? `${activeItem.percent}%`
                : centerValue !== undefined
                ? centerValue
                : total}
            </span>
            <span className="text-[9px] font-mono uppercase tracking-wider text-zinc-500 mt-0.5 truncate max-w-[85px]">
              {activeItem ? activeItem.label : centerLabel}
            </span>
          </div>
        </div>

        {showLegend && (
          <div className="flex-1 flex flex-row sm:flex-col flex-wrap justify-center gap-1.5 sm:gap-1 w-full min-w-0 pr-1">
            {segments.map((seg) => {
              const isHovered = hoveredIndex === seg.index;
              return (
                <div
                  key={seg.index}
                  onMouseEnter={() => setHoveredIndex(seg.index)}
                  onMouseLeave={() => setHoveredIndex(null)}
                  className={`flex items-center justify-between text-xs font-mono py-0.5 px-1.5 rounded-xs transition-colors cursor-pointer ${
                    isHovered
                      ? 'bg-[#EAE8E1] dark:bg-[#181E1B] font-bold'
                      : 'hover:bg-zinc-100 dark:hover:bg-[#181E1B]/50'
                  }`}
                >
                  <div className="flex items-center gap-2 min-w-0">
                    <span
                      className="w-2 h-2 shrink-0 rounded-none"
                      style={{ backgroundColor: seg.color }}
                    />
                    <span className="truncate text-zinc-700 dark:text-zinc-300 text-[11px]">
                      {seg.label}
                    </span>
                  </div>
                  <div className="flex items-center gap-1.5 shrink-0 pl-2">
                    <span className="text-[11px] font-bold text-[#111312] dark:text-[#F4F4F0] tabular-nums">
                      {seg.value}
                    </span>
                    <span className="text-[10px] text-zinc-400 tabular-nums">
                      ({seg.percent}%)
                    </span>
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );
}

export interface FlagTheme {
  flag: string;
  flagCode: string;
  gradient: string;
  accent: string;
  pais: string;
}

export function FlagStripe({ gradient, pais, size = 'sm' }: { gradient: string; pais: string; size?: 'sm' | 'xs' }) {
  const dims = size === 'xs' ? 'w-4 h-2.5' : 'w-5 h-3.5';
  return (
    <span
      className={`${dims} rounded-[2px] inline-block shrink-0 border border-black/10 dark:border-white/10`}
      style={{ background: gradient }}
      title={pais}
      aria-label={pais}
    />
  );
}

export function getIdiomaFlagTheme(nombreIdioma: string): FlagTheme {
  const key = (nombreIdioma || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  if (key.includes('ingles')) {
    return {
      flag: '🇺🇸', flagCode: 'EN',
      gradient: 'linear-gradient(90deg, #012169 0%, #012169 34%, #F8FAFC 34%, #F8FAFC 66%, #C8102E 66%, #C8102E 100%)',
      accent: '#1D4ED8',
      pais: 'EE.UU. / Reino Unido',
    };
  }
  if (key.includes('frances')) {
    return {
      flag: '🇫🇷', flagCode: 'FR',
      gradient: 'linear-gradient(90deg, #0055A4 0%, #0055A4 33%, #F8FAFC 33%, #F8FAFC 67%, #EF4135 67%, #EF4135 100%)',
      accent: '#0055A4',
      pais: 'Francia',
    };
  }
  if (key.includes('portugues')) {
    return {
      flag: '🇧🇷', flagCode: 'PT',
      gradient: 'linear-gradient(90deg, #009739 0%, #009739 45%, #FEDD00 45%, #FEDD00 78%, #012169 78%, #012169 100%)',
      accent: '#009739',
      pais: 'Brasil',
    };
  }
  if (key.includes('aleman')) {
    return {
      flag: '🇩🇪', flagCode: 'DE',
      gradient: 'linear-gradient(90deg, #18181B 0%, #18181B 33%, #DD0000 33%, #DD0000 67%, #FFCE00 67%, #FFCE00 100%)',
      accent: '#DD0000',
      pais: 'Alemania',
    };
  }
  if (key.includes('ruso')) {
    return {
      flag: '🇷🇺', flagCode: 'RU',
      gradient: 'linear-gradient(90deg, #F8FAFC 0%, #F8FAFC 33%, #0039A6 33%, #0039A6 67%, #D52B1E 67%, #D52B1E 100%)',
      accent: '#0039A6',
      pais: 'Rusia',
    };
  }
  if (key.includes('mandarin') || key.includes('chino')) {
    return {
      flag: '🇨🇳', flagCode: 'CN',
      gradient: 'linear-gradient(90deg, #DE2910 0%, #DE2910 72%, #FFDE00 72%, #FFDE00 100%)',
      accent: '#DE2910',
      pais: 'China',
    };
  }
  if (key.includes('italiano')) {
    return {
      flag: '🇮🇹', flagCode: 'IT',
      gradient: 'linear-gradient(90deg, #009246 0%, #009246 33%, #F8FAFC 33%, #F8FAFC 67%, #CE2B37 67%, #CE2B37 100%)',
      accent: '#009246',
      pais: 'Italia',
    };
  }
  if (key.includes('quechua') || key.includes('aymara') || key.includes('guarani')) {
    return {
      flag: '🇧🇴', flagCode: 'BO',
      gradient: 'linear-gradient(90deg, #D52B1E 0%, #D52B1E 33%, #F9E300 33%, #F9E300 67%, #007934 67%, #007934 100%)',
      accent: '#007934',
      pais: 'Bolivia (Originario)',
    };
  }
  return {
    flag: '🏳️', flagCode: '--',
    gradient: 'linear-gradient(90deg, #1B3B2B 0%, #D97706 100%)',
    accent: '#D97706',
    pais: 'Institucional',
  };
}

export interface FlagMetricRow {
  id: number | string;
  idioma: string;
  value: number;
  percent?: number;
  sublabel?: string;
}

export function FlagProgressList({
  items,
  unit = '',
  selectedIdiomaId,
  onSelectIdioma,
}: {
  items: FlagMetricRow[];
  unit?: string;
  selectedIdiomaId?: number | null;
  onSelectIdioma?: (id: number) => void;
}) {
  const maxVal = Math.max(...items.map((i) => i.value), 1);

  return (
    <div className="space-y-1.5 overflow-y-auto pr-1">
      {items.map((item) => {
        const theme = getIdiomaFlagTheme(item.idioma);
        const widthPct = item.value > 0 ? Math.max(8, Math.round((item.value / maxVal) * 100)) : 4;
        const isSelected = selectedIdiomaId && Number(selectedIdiomaId) === Number(item.id);
        const dimmed = selectedIdiomaId && !isSelected;

        return (
          <div
            key={item.id}
            onClick={() => onSelectIdioma && typeof item.id === 'number' && onSelectIdioma(item.id)}
            className={`p-1.5 rounded-[2px] border transition-all ${
              onSelectIdioma ? 'cursor-pointer' : ''
            } ${
              isSelected
                ? 'bg-[var(--bg-surface)] border-[var(--color-accent)] ring-1 ring-[var(--color-accent)]/40'
                : 'bg-[var(--bg-surface)]/40 border-[var(--border-fine)] hover:border-[var(--color-accent)]/60'
            } ${dimmed ? 'opacity-45' : 'opacity-100'}`}
          >
            <div className="flex items-center justify-between gap-2 text-[11px] font-mono mb-1">
              <div className="flex items-center gap-1.5 min-w-0">
                <span className="text-base leading-none shrink-0" aria-hidden="true">{theme.flag}</span>
                <span className="font-bold text-[var(--text-main)] font-sans truncate">
                  {item.idioma}
                </span>
                {item.sublabel && (
                  <span className="text-[9.5px] text-[var(--text-muted)] hidden xl:inline truncate">
                    • {item.sublabel}
                  </span>
                )}
              </div>
              <div className="flex items-center gap-1.5 shrink-0 tabular-nums">
                <strong className="text-[var(--text-main)]">{item.value}</strong>
                {unit && <span className="text-[9.5px] text-[var(--text-muted)]">{unit}</span>}
                {item.percent !== undefined && (
                  <span className="text-[9.5px] px-1 rounded bg-[var(--bg-card)] border border-[var(--border-fine)] text-[var(--color-accent)] font-bold">
                    {item.percent}%
                  </span>
                )}
              </div>
            </div>
            <div className="h-2 w-full rounded-[1px] bg-[#EAE8E1] dark:bg-[#181E1B] overflow-hidden border border-black/10 dark:border-white/10">
              <div
                className="h-full transition-all duration-300"
                style={{
                  width: `${widthPct}%`,
                  background: theme.gradient,
                }}
              />
            </div>
          </div>
        );
      })}
    </div>
  );
}

export interface BarTrendItem {
  label: string;
  value: number;
  secondaryValue?: number;
  color?: string;
  background?: string;
  highlight?: boolean;
  meta?: string;
}

export interface BarTrendChartProps {
  data: BarTrendItem[];
  title?: string;
  unit?: string;
  height?: number | string;
  className?: string;
}

export function BarTrendChart({
  data,
  title,
  unit = '',
  height = 140,
  className = '',
}: BarTrendChartProps) {
  const [hoveredIndex, setHoveredIndex] = useState<number | null>(null);

  const maxValue = Math.max(...data.map((d) => Math.max(d.value, d.secondaryValue || 0)), 10);
  const roundedMax = Math.ceil(maxValue / 10) * 10;

  return (
    <div className={`flex flex-col h-full ${className}`}>
      {title && (
        <div className="flex items-center justify-between pb-2 mb-2 border-b border-[#D4D4D0] dark:border-[#242B27]">
          <span className="text-[11px] font-mono font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-300">
            {title}
          </span>
          <span className="text-[10px] font-mono text-zinc-500 tabular-nums">
            MAX: {roundedMax} {unit}
          </span>
        </div>
      )}

      <div className="flex-1 flex flex-col justify-end min-h-0 relative" style={{ height }}>

        <div className="absolute inset-0 flex flex-col justify-between pointer-events-none opacity-40">
          <div className="border-b border-dashed border-[#D4D4D0] dark:border-[#242B27] w-full" />
          <div className="border-b border-dashed border-[#D4D4D0] dark:border-[#242B27] w-full" />
          <div className="border-b border-dashed border-[#D4D4D0] dark:border-[#242B27] w-full" />
          <div className="border-b border-solid border-[#D4D4D0] dark:border-[#242B27] w-full" />
        </div>

        <div className="relative z-10 flex items-end justify-between gap-1.5 h-full pt-4 pb-1 px-1">
          {data.map((item, index) => {
            const heightPercent = Math.max((item.value / roundedMax) * 100, 4);
            const isHovered = hoveredIndex === index;
            const barColor = item.color || (item.highlight ? '#F59E0B' : '#4D6B53');

            return (
              <div
                key={index}
                className="flex-1 flex flex-col items-center h-full justify-end group cursor-pointer"
                onMouseEnter={() => setHoveredIndex(index)}
                onMouseLeave={() => setHoveredIndex(null)}
              >

                {isHovered && (
                  <div className="absolute -top-7 px-1.5 py-0.5 bg-[#121614] text-white text-[10px] font-mono font-bold border border-[#F59E0B] shadow-md z-20 pointer-events-none whitespace-nowrap animate-in fade-in zoom-in-95">
                    {item.label}: {item.value} {unit}
                  </div>
                )}

                <span
                  className={`text-[9px] font-mono tabular-nums mb-1 transition-opacity ${
                    isHovered
                      ? 'text-[#D97706] dark:text-[#F59E0B] font-bold opacity-100'
                      : 'text-zinc-500 opacity-70 group-hover:opacity-100'
                  }`}
                >
                  {item.value}
                </span>

                <div className="w-full max-w-[28px] h-full flex items-end justify-center">
                  <div
                    className="w-full rounded-none transition-all duration-300 relative"
                    style={{
                      height: `${heightPercent}%`,
                      background: isHovered ? '#D97706' : item.background || barColor,
                    }}
                  >
                    {item.highlight && (
                      <div className="absolute top-0 left-0 right-0 h-0.5 bg-[#F59E0B]" />
                    )}
                  </div>
                </div>

                <span
                  className={`text-[9px] font-mono uppercase tracking-tight mt-1.5 truncate max-w-[50px] text-center transition-colors ${
                    isHovered
                      ? 'text-[#111312] dark:text-white font-bold'
                      : 'text-zinc-500 dark:text-zinc-400'
                  }`}
                  title={item.label}
                >
                  {item.label}
                </span>
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}
