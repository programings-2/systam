import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, clearSession, storage } from './api';

export type Branch = { id: string; name: string; code: string; is_primary?: boolean };
export type Tenant = { id: string; name: string; slug: string; currency: string; timezone: string; status: string };
export type Membership = {
  id: string;
  is_owner: boolean;
  tenant: Tenant;
  roles: { id: string; name: string; slug: string }[];
  branches: Branch[];
  permissions: string[];
};
export type Session = {
  token: string;
  user: { id: string; name: string; email: string; phone?: string };
  memberships: Membership[];
  platform: { is_staff: boolean; permissions: string[] };
};

type AuthState = {
  session: Session | null;
  membership: Membership | null;
  tenant: Tenant | null;
  branch: Branch | null;
  loading: boolean;
  can: (permission: string) => boolean;
  login: (email: string, password: string, mfaCode?: string) => Promise<Session>;
  logout: () => Promise<void>;
  switchTenant: (tenantId: string) => void;
  switchBranch: (branchId: string) => void;
  refresh: () => Promise<void>;
};

const SESSION_KEY = 'squrtx.session';
const AuthContext = createContext<AuthState | null>(null);

function readSession(): Session | null {
  try {
    const raw = localStorage.getItem(SESSION_KEY);
    return raw ? (JSON.parse(raw) as Session) : null;
  } catch {
    return null;
  }
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [session, setSession] = useState<Session | null>(() => readSession());
  const [loading, setLoading] = useState(!!readSession()?.token);

  const persist = useCallback((next: Session | null) => {
    setSession(next);
    if (next) {
      localStorage.setItem(SESSION_KEY, JSON.stringify(next));
      storage.token = next.token;
    } else {
      localStorage.removeItem(SESSION_KEY);
      clearSession();
    }
  }, []);

  const refresh = useCallback(async () => {
    if (!storage.token) {
      setLoading(false);
      return;
    }
    try {
      const me = await api<any>('/auth/me');
      const current = readSession();
      if (current) persist({ ...current, user: me.user, memberships: me.memberships, platform: me.platform });
    } catch {
      persist(null);
    } finally {
      setLoading(false);
    }
  }, [persist]);

  useEffect(() => {
    if (session) {
      storage.token = session.token;
      if (!storage.tenant && session.memberships[0]) storage.tenant = session.memberships[0].tenant.id;
      if (!storage.branch && session.memberships[0]?.branches[0]) storage.branch = session.memberships[0].branches[0].id;
    }
    refresh();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const login = useCallback(async (email: string, password: string, mfaCode?: string) => {
    const data = await api<any>('/auth/login', { method: 'POST', body: { email, password, ...(mfaCode ? { mfa_code: mfaCode } : {}) } });
    const next: Session = {
      token: data.token,
      user: data.user,
      memberships: data.memberships,
      platform: data.platform,
    };
    persist(next);
    const first = next.memberships[0];
    storage.tenant = first?.tenant.id || null;
    storage.branch = first?.branches[0]?.id || null;
    setLoading(false);
    return next;
  }, [persist]);

  const logout = useCallback(async () => {
    try { await api('/auth/logout', { method: 'POST' }); } catch { /* ignore */ }
    persist(null);
  }, [persist]);

  const switchTenant = useCallback((tenantId: string) => {
    const membership = session?.memberships.find((m) => m.tenant.id === tenantId) || null;
    storage.tenant = tenantId;
    storage.branch = membership?.branches[0]?.id || null;
    setSession((s) => (s ? { ...s } : s));
    window.location.reload();
  }, [session]);

  const switchBranch = useCallback((branchId: string) => {
    storage.branch = branchId;
    setSession((s) => (s ? { ...s } : s));
    window.location.reload();
  }, []);

  const membership = useMemo(() => {
    if (!session) return null;
    return session.memberships.find((m) => m.tenant.id === storage.tenant) || session.memberships[0] || null;
  }, [session]);

  const tenant = membership?.tenant || null;
  const branch = membership?.branches.find((b) => b.id === storage.branch) || membership?.branches[0] || null;

  const can = useCallback((permission: string) => {
    if (!membership) return false;
    if (membership.is_owner) return true;
    return membership.permissions.includes(permission);
  }, [membership]);

  const value: AuthState = {
    session, membership, tenant, branch, loading, can,
    login, logout, switchTenant, switchBranch, refresh,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
