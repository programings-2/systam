export type ApiEnvelope<T> = { data: T; meta?: any };

export class ApiError extends Error {
  status: number;
  code: string;
  details: any;
  constructor(status: number, code: string, message: string, details?: any) {
    super(message);
    this.status = status;
    this.code = code;
    this.details = details;
  }
}

const TOKEN_KEY = 'squrtx.token';
const TENANT_KEY = 'squrtx.tenant';
const BRANCH_KEY = 'squrtx.branch';

export const storage = {
  get token() { return localStorage.getItem(TOKEN_KEY); },
  set token(v: string | null) { v ? localStorage.setItem(TOKEN_KEY, v) : localStorage.removeItem(TOKEN_KEY); },
  get tenant() { return localStorage.getItem(TENANT_KEY); },
  set tenant(v: string | null) { v ? localStorage.setItem(TENANT_KEY, v) : localStorage.removeItem(TENANT_KEY); },
  get branch() { return localStorage.getItem(BRANCH_KEY); },
  set branch(v: string | null) { v ? localStorage.setItem(BRANCH_KEY, v) : localStorage.removeItem(BRANCH_KEY); },
};

export function clearSession() {
  storage.token = null;
  storage.tenant = null;
  storage.branch = null;
}

type Options = {
  method?: string;
  body?: any;
  query?: Record<string, string | number | boolean | undefined | null>;
  headers?: Record<string, string>;
  tenant?: string | null;
  branch?: string | null;
  raw?: boolean;
};

function buildUrl(path: string, query?: Options['query']) {
  const base = path.startsWith('http') ? path : `/api/v1${path.startsWith('/') ? path : '/' + path}`;
  if (!query) return base;
  const params = new URLSearchParams();
  Object.entries(query).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '') params.set(k, String(v));
  });
  const qs = params.toString();
  return qs ? `${base}${base.includes('?') ? '&' : '?'}${qs}` : base;
}

export async function api<T = any>(path: string, opts: Options = {}): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    ...opts.headers,
  };
  if (opts.body !== undefined && !(opts.body instanceof FormData)) headers['Content-Type'] = 'application/json';
  const token = storage.token;
  if (token) headers.Authorization = `Bearer ${token}`;
  const tenant = opts.tenant !== undefined ? opts.tenant : storage.tenant;
  if (tenant) headers['X-Tenant-Id'] = tenant;
  const branch = opts.branch !== undefined ? opts.branch : storage.branch;
  if (branch) headers['X-Branch-Id'] = branch;

  const res = await fetch(buildUrl(path, opts.query), {
    method: opts.method || (opts.body !== undefined ? 'POST' : 'GET'),
    headers,
    body: opts.body instanceof FormData ? opts.body : opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
  });

  if (res.status === 401 && !path.includes('/auth/login') && !path.includes('/portal/login')) {
    clearSession();
    if (location.pathname !== '/login') location.assign('/login');
  }

  const contentType = res.headers.get('content-type') || '';
  if (!contentType.includes('application/json')) {
    if (!res.ok) throw new ApiError(res.status, 'SERVER_ERROR', 'حدث خطأ في الخادم');
    return (await res.blob()) as unknown as T;
  }

  const payload = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new ApiError(res.status, payload.code || 'ERROR', payload.message || 'تعذر إكمال الطلب', payload.errors || payload.details);
  }
  return (payload.data !== undefined ? payload.data : payload) as T;
}

export async function downloadFile(path: string, filename: string) {
  const headers: Record<string, string> = { Accept: 'application/pdf' };
  if (storage.token) headers.Authorization = `Bearer ${storage.token}`;
  if (storage.tenant) headers['X-Tenant-Id'] = storage.tenant;
  if (storage.branch) headers['X-Branch-Id'] = storage.branch;
  const res = await fetch(buildUrl(path), { headers });
  if (!res.ok) throw new ApiError(res.status, 'DOWNLOAD_FAILED', 'تعذر تنزيل الملف');
  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

export async function apiList<T = any>(path: string, opts: Options = {}): Promise<{ items: T[]; meta: any }> {
  const headers: Record<string, string> = { Accept: 'application/json', ...opts.headers };
  if (opts.body !== undefined && !(opts.body instanceof FormData)) headers['Content-Type'] = 'application/json';
  if (storage.token) headers.Authorization = `Bearer ${storage.token}`;
  const tenant = opts.tenant !== undefined ? opts.tenant : storage.tenant;
  if (tenant) headers['X-Tenant-Id'] = tenant;
  const branch = opts.branch !== undefined ? opts.branch : storage.branch;
  if (branch) headers['X-Branch-Id'] = branch;
  const res = await fetch(buildUrl(path, opts.query), {
    method: opts.method || (opts.body !== undefined ? 'POST' : 'GET'),
    headers,
    body: opts.body instanceof FormData ? opts.body : opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
  });
  const payload = await res.json().catch(() => ({}));
  if (!res.ok) throw new ApiError(res.status, payload.code || 'ERROR', payload.message || 'تعذر إكمال الطلب', payload.errors || payload.details);
  return { items: payload.data || [], meta: payload.meta };
}
