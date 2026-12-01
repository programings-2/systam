import {
  Activity, Bell, Building2, CalendarDays, ChevronDown, CreditCard, FlaskConical, LayoutDashboard,
  LogOut, Menu, Package, Pill, ReceiptText, Settings, ShieldCheck, Stethoscope, Users, Wallet, X, FileBarChart, ClipboardList, HandCoins,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { cn } from './ui';

const items = [
  { to: '/dashboard', label: 'لوحة التحكم', icon: LayoutDashboard, perm: 'appointments.view' },
  { to: '/patients', label: 'المرضى', icon: Users, perm: 'patients.view' },
  { to: '/appointments', label: 'المواعيد', icon: CalendarDays, perm: 'appointments.view' },
  { to: '/treatment-plans', label: 'خطط العلاج', icon: ClipboardList, perm: 'treatment_plans.view' },
  { to: '/prescriptions', label: 'الوصفات', icon: Pill, perm: 'prescriptions.view' },
  { to: '/billing', label: 'الفواتير والمدفوعات', icon: ReceiptText, perm: 'invoices.view' },
  { to: '/cash', label: 'الصندوق', icon: Wallet, perm: 'cash_sessions.open' },
  { to: '/lab', label: 'مختبر الأسنان', icon: FlaskConical, perm: 'lab_cases.view' },
  { to: '/inventory', label: 'المخزون', icon: Package, perm: 'inventory.view' },
  { to: '/reports', label: 'التقارير', icon: FileBarChart, perm: 'reports.view' },
  { to: '/commissions', label: 'عمولات الأطباء', icon: HandCoins, perm: 'financial_reports.view' },
  { to: '/staff', label: 'الموظفون والأدوار', icon: Stethoscope, perm: 'staff.view' },
  { to: '/settings', label: 'إعدادات العيادة', icon: Settings, perm: 'tenant.settings.view' },
  { to: '/subscription', label: 'الاشتراك والخطة', icon: CreditCard, perm: 'tenant.settings.view' },
  { to: '/audit', label: 'سجل التدقيق', icon: ShieldCheck, perm: 'audit.view' },
];

export default function Layout() {
  const { session, membership, tenant, branch, can, logout, switchTenant, switchBranch } = useAuth();
  const [open, setOpen] = useState(false);
  const [userMenu, setUserMenu] = useState(false);
  const [notifications, setNotifications] = useState<any[]>([]);
  const [announcements, setAnnouncements] = useState<any[]>([]);
  const navigate = useNavigate();

  useEffect(() => {
    api<any>('/notifications', { query: { per_page: 6 } }).then((r) => setNotifications(r.items || r.data || [])).catch(() => {});
    api<any>('/announcements').then((r) => setAnnouncements(r || [])).catch(() => {});
  }, []);

  const unread = notifications.filter((n) => !n.read_at).length;
  const platform = session?.platform?.is_staff;

  const nav = items.filter((i) => can(i.perm));

  return (
    <div className="flex min-h-screen bg-slate-50">
      <aside className={cn('fixed inset-y-0 right-0 z-40 w-64 transform border-l border-slate-200 bg-white transition-transform lg:static lg:translate-x-0', open ? 'translate-x-0' : 'translate-x-full lg:translate-x-0')}>
        <div className="flex h-16 items-center gap-3 border-b border-slate-100 px-5">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-700 text-white"><Activity size={18} /></div>
          <div>
            <p className="text-sm font-bold text-slate-900">SQURTX</p>
            <p className="text-[10px] text-slate-400">Dental Cloud</p>
          </div>
          <button className="mr-auto lg:hidden" onClick={() => setOpen(false)}><X size={18} /></button>
        </div>
        <nav className="space-y-0.5 overflow-y-auto px-3 py-4" style={{ maxHeight: 'calc(100vh - 8rem)' }}>
          {nav.map(({ to, label, icon: Icon }) => (
            <NavLink key={to} to={to} end={to === '/dashboard'} onClick={() => setOpen(false)}
              className={({ isActive }) => cn('flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition',
                isActive ? 'bg-brand-50 font-semibold text-brand-800' : 'text-slate-600 hover:bg-slate-50')}>
              <Icon size={17} /> {label}
            </NavLink>
          ))}
          {platform && (
            <NavLink to="/platform" onClick={() => setOpen(false)}
              className={({ isActive }) => cn('mt-2 flex items-center gap-3 rounded-xl border border-dashed border-brand-200 px-3 py-2.5 text-sm',
                isActive ? 'bg-brand-50 font-semibold text-brand-800' : 'text-brand-700 hover:bg-brand-50')}>
              <Building2 size={17} /> إدارة منصة SQURTX
            </NavLink>
          )}
        </nav>
        <div className="absolute bottom-0 w-full border-t border-slate-100 p-3 text-[10px] text-slate-400">
          SQURTX Dental Cloud v1.0
        </div>
      </aside>

      {open && <div className="fixed inset-0 z-30 bg-slate-900/30 lg:hidden" onClick={() => setOpen(false)} />}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur lg:px-6">
          <button className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden" onClick={() => setOpen(true)}><Menu size={20} /></button>
          <div className="hidden items-center gap-2 text-sm text-slate-600 sm:flex">
            <Building2 size={16} className="text-brand-700" />
            <span className="font-semibold">{tenant?.name}</span>
          </div>
          <div className="mr-auto flex items-center gap-2">
            {membership && membership.branches.length > 0 && (
              <select value={branch?.id || ''} onChange={(e) => switchBranch(e.target.value)}
                className="max-w-40 rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs text-slate-600">
                {membership.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
            )}
            {session && session.memberships.length > 1 && (
              <select value={tenant?.id || ''} onChange={(e) => switchTenant(e.target.value)}
                className="hidden max-w-44 rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs text-slate-600 sm:block">
                {session.memberships.map((m) => <option key={m.tenant.id} value={m.tenant.id}>{m.tenant.name}</option>)}
              </select>
            )}
            <button className="relative rounded-lg p-2 text-slate-500 hover:bg-slate-100" title="الإشعارات">
              <Bell size={18} />
              {unread > 0 && <span className="absolute -left-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[9px] text-white">{unread}</span>}
            </button>
            <div className="relative">
              <button onClick={() => setUserMenu((v) => !v)} className="flex items-center gap-2 rounded-xl px-2 py-1.5 hover:bg-slate-100">
                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand-100 text-xs font-bold text-brand-800">
                  {session?.user?.name?.slice(0, 1) || '؟'}
                </span>
                <span className="hidden text-xs font-medium text-slate-700 sm:block">{session?.user?.name}</span>
                <ChevronDown size={14} className="text-slate-400" />
              </button>
              {userMenu && (
                <div className="absolute left-0 top-11 w-52 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                  <p className="px-2 py-1 text-[11px] text-slate-400">{session?.user?.email}</p>
                  <button onClick={() => navigate('/settings')} className="flex w-full items-center gap-2 rounded-lg px-2 py-2 text-xs text-slate-600 hover:bg-slate-50"><Settings size={14} /> الإعدادات</button>
                  <button onClick={async () => { await logout(); navigate('/login'); }} className="flex w-full items-center gap-2 rounded-lg px-2 py-2 text-xs text-rose-600 hover:bg-rose-50"><LogOut size={14} /> تسجيل الخروج</button>
                </div>
              )}
            </div>
          </div>
        </header>
        <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 lg:px-8">
          {announcements.slice(0, 2).map((a) => <div key={a.id} className={cn('mb-4 rounded-xl border px-4 py-3 text-xs', a.severity === 'critical' ? 'border-rose-200 bg-rose-50 text-rose-800' : a.severity === 'warning' ? 'border-amber-200 bg-amber-50 text-amber-800' : a.severity === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-blue-200 bg-blue-50 text-blue-800')}>
            <span className="font-bold">{a.title}</span> — <span className="whitespace-pre-wrap">{a.body}</span>
          </div>)}
          <Outlet />
        </main>
      </div>
    </div>
  );
}
