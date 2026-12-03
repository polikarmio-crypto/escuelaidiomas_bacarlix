'use client';

import { useState, useEffect, useLayoutEffect, useRef, useCallback } from 'react';

const useIsomorphicLayoutEffect = typeof window !== 'undefined' ? useLayoutEffect : useEffect;

export interface UseDynamicPaginationOptions {
  rowHeight?: number;
  minItems?: number;
  maxItems?: number;
  reservedHeight?: number;
}

export function useDynamicPagination(options: UseDynamicPaginationOptions = {}) {
  const {
    rowHeight = 56,
    minItems = 4,
    maxItems = 25,
    reservedHeight = 84,
  } = options;

  const [pageSize, setPageSize] = useState<number>(() => {
    if (typeof window !== 'undefined') {
      const estAvail = Math.max(240, window.innerHeight - 210);
      return Math.max(minItems, Math.min(maxItems, Math.floor((estAvail - 12) / rowHeight)));
    }
    return 8;
  });
  const [ready, setReady] = useState<boolean>(false);

  const [containerEl, setContainerEl] = useState<HTMLDivElement | null>(null);
  const containerElRef = useRef<HTMLDivElement | null>(null);

  const containerRef = useCallback((node: HTMLDivElement | null) => {
    containerElRef.current = node;
    setContainerEl((prev) => (prev !== node ? node : prev));
  }, []);

  const calculatePageSize = useCallback(() => {
    const container = containerElRef.current;
    if (container) {
      const tableContainer = container.matches('.workspace-table-container')
        ? container
        : (container.querySelector('.workspace-table-container') as HTMLElement | null);

      const measureTarget = tableContainer || container;
      const thead = measureTarget.querySelector('thead');
      const theadHeight = thead ? Math.ceil(thead.getBoundingClientRect().height) : 34;

      let availableBodyHeight = 0;

      if (tableContainer && tableContainer !== container && tableContainer.clientHeight > 0) {

        availableBodyHeight = Math.max(0, tableContainer.clientHeight - theadHeight);
      } else {
        const paginationBar = container.querySelector('.tactical-pagination, [class*="pagination"]') as HTMLElement | null;
        const paginationHeight = paginationBar ? Math.ceil(paginationBar.getBoundingClientRect().height) : 0;
        const reserved = paginationBar ? theadHeight + paginationHeight : theadHeight;
        availableBodyHeight = Math.max(0, container.clientHeight - (reserved || reservedHeight));
      }

      const firstRow = measureTarget.querySelector(
        'tbody tr:not([data-empty-row]):not([data-skeleton-row])'
      );
      let effectiveRowHeight = rowHeight;
      if (firstRow) {
        const renderedHeight = Math.ceil(firstRow.getBoundingClientRect().height);

        if (renderedHeight > rowHeight) {
          effectiveRowHeight = renderedHeight;
        }
      }

      const safeBody = Math.max(0, availableBodyHeight - 12);
      const safePageSize = Math.max(
        minItems,
        Math.min(maxItems, Math.floor(safeBody / effectiveRowHeight))
      );

      setPageSize((prev) => (prev !== safePageSize ? safePageSize : prev));
      setReady(true);
      return;
    }

    if (typeof window !== 'undefined') {
      const estAvail = Math.max(240, window.innerHeight - 210);
      const calculated = Math.floor((estAvail - 12) / rowHeight);
      const safe = Math.max(minItems, Math.min(maxItems, calculated));
      setPageSize((prev) => (prev !== safe ? safe : prev));
      setReady(true);
    }
  }, [rowHeight, minItems, maxItems, reservedHeight]);

  useIsomorphicLayoutEffect(() => {
    calculatePageSize();

    const element = containerEl;
    if (element) {
      let resizeObserver: ResizeObserver | null = null;
      let observedWrapper: Element | null = null;

      const syncObservers = () => {
        if (!resizeObserver) return;
        const nextWrapper = element.querySelector('.workspace-table-container');
        if (nextWrapper && nextWrapper !== element && nextWrapper !== observedWrapper) {
          if (observedWrapper) resizeObserver.unobserve(observedWrapper);
          resizeObserver.observe(nextWrapper);
          observedWrapper = nextWrapper;
        }
      };

      if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(() => {
          calculatePageSize();
        });
        resizeObserver.observe(element);
        syncObservers();
      }

      let mutationObserver: MutationObserver | null = null;
      if (typeof MutationObserver !== 'undefined') {
        mutationObserver = new MutationObserver(() => {
          syncObservers();
          calculatePageSize();
        });
        mutationObserver.observe(element, { childList: true });
      }

      return () => {
        resizeObserver?.disconnect();
        mutationObserver?.disconnect();
      };
    }

    const handleResize = () => calculatePageSize();
    window.addEventListener('resize', handleResize);
    return () => window.removeEventListener('resize', handleResize);
  }, [containerEl, calculatePageSize]);

  return { pageSize, ready, containerRef, recalculate: calculatePageSize };
}
