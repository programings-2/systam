const KEY = 'squrtx.portal';

export type PortalSession = { token: string; patient: any; tenant: any };

export function getPortalSession(): PortalSession | null {
  try { const raw = localStorage.getItem(KEY); return raw ? JSON.parse(raw) : null; } catch { return null; }
}
export function setPortalSession(s: PortalSession | null) {
  if (s) localStorage.setItem(KEY, JSON.stringify(s)); else localStorage.removeItem(KEY);
}

export async function portalApi<T = any>(path: string, opts: { method?: string; body?: any; query?: Record<string, any> } = {}): Promise<T> {
  const session = getPortalSession();
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json';
  if (session?.token) headers.Authorization = `Bearer ${session.token}`;
  const params = new URLSearchParams();
  Object.entries(opts.query || {}).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') params.set(k, String(v)); });
  const qs = params.toString();
  const res = await fetch(`/api/v1/portal${path}${qs ? '?' + qs : ''}`, {
    method: opts.method || (opts.body !== undefined ? 'POST' : 'GET'),
    headers,
    body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
  });
  const payload = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401) setPortalSession(null);
    const err: any = new Error(payload.message || 'تعذر إكمال الطلب');
    err.status = res.status; err.code = payload.code; err.details = payload.errors;
    throw err;
  }
  return (payload.data !== undefined ? payload.data : payload) as T;
}
