'use client';

interface CacheEntry<T> {
  data: T;
  updatedAt: number;
}

const memoryCache = new Map<string, CacheEntry<unknown>>();
const MAX_CACHE_ENTRIES = 120;
const DEFAULT_STALE_TIME_MS = 30_000;

export function getCachedData<T>(
  key: string,
  ttlMs = DEFAULT_STALE_TIME_MS
): { data: T; isFresh: boolean } | null {
  const entry = memoryCache.get(key) as CacheEntry<T> | undefined;
  if (!entry) return null;
  const age = Date.now() - entry.updatedAt;
  return {
    data: entry.data,
    isFresh: age < ttlMs,
  };
}

export function setCachedData<T>(key: string, data: T): void {
  if (memoryCache.size >= MAX_CACHE_ENTRIES && !memoryCache.has(key)) {
    const oldestKey = memoryCache.keys().next().value;
    if (oldestKey !== undefined) {
      memoryCache.delete(oldestKey);
    }
  }
  memoryCache.set(key, { data, updatedAt: Date.now() });
}

export function invalidateCache(prefix?: string): void {
  if (!prefix) {
    memoryCache.clear();
    return;
  }
  for (const key of Array.from(memoryCache.keys())) {
    if (key.startsWith(prefix)) {
      memoryCache.delete(key);
    }
  }
}

export interface SwrFetchOptions<T> {
  signal?: AbortSignal;
  onCacheHit?: (cachedData: T) => void;
  bypassCache?: boolean;
  cacheTtlMs?: number;
}

export async function swrFetchJson<T>(
  url: string,
  options: SwrFetchOptions<T> = {}
): Promise<T> {
  const { signal, onCacheHit, bypassCache = false, cacheTtlMs = DEFAULT_STALE_TIME_MS } = options;

  if (!bypassCache) {
    const cached = getCachedData<T>(url, cacheTtlMs);
    if (cached && onCacheHit) {
      onCacheHit(cached.data);
    }
  }

  const res = await fetch(url, { signal });
  if (!res.ok) {
    let errMsg = `Error HTTP ${res.status}`;
    try {
      const errBody = await res.json();
      if (errBody?.error) errMsg = errBody.error;
      else if (errBody?.message) errMsg = errBody.message;
    } catch {

    }
    const err = new Error(errMsg) as Error & { status?: number };
    err.status = res.status;
    throw err;
  }

  const freshData = (await res.json()) as T;
  setCachedData<T>(url, freshData);
  return freshData;
}

export function prefetchApi(url: string): void {
  if (typeof window === 'undefined') return;
  try {
    if (url.includes('/api/v1/')) {
      const token = sessionStorage.getItem('eie_token');
      if (!token) return;
    }
  } catch {
    return;
  }

  const cached = getCachedData(url, 20_000);
  if (cached?.isFresh) return;

  fetch(url)
    .then((res) => (res.ok ? res.json() : null))
    .then((data) => {
      if (data !== null) {
        setCachedData(url, data);
      }
    })
    .catch(() => {

    });
}
