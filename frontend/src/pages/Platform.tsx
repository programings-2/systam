import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, LifeBuoy, Megaphone, PauseCircle, Pencil, Plus, RefreshCw, ToggleLeft } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Stat, Table, Textarea, cn } from '../components/ui';
import { api, apiList } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateOnly, dateTime, label, money } from '../lib/format';

const limitKeys = ['branches', 'users', 'doctors', 'patients', 'storage_mb', 'sms_reminders'];
const featureKeys = ['patient_portal', 'reports', 'lab', 'inventory', 'integrations'];
const supportPermissions = ['patients.view', 'appointments.view', 'clinical_records.view', 'treatment_plans.view', 'prescriptions.view', 'invoices.view', 'payments.view', 'reports.view', 'inventory.view', 'lab_cases.view'];
const emptyPlan = { code: '', name: '', description: '', price: '', currency: 'YER', billing_interval: 'monthly', is_active: true, limits: { branches: 1, users: 3, doctors: 1, patients: 200, storage_mb: 500, sms_reminders: 0 }, features: { patient_portal: false, reports: true, lab: false, inventory: false, integrations: false } };

export default function Platform() {
  const { session } = useAuth();
  const [tab, setTab] = useState<'overview' | 'tenants' | 'plans' | 'subscriptions' | 'invoices' | 'support' | 'staff' | 'audit' | 'usage' | 'flags' | 'announcements'>('overview');
  const [tenantOpen, setTenantOpen] = useState(false);
  const [payFor, setPayFor] = useState<any>(null);
  const [planOpen, setPlanOpen] = useState(false);
  const [editingPlan, setEditingPlan] = useState<any>(null);
  const [supportOpen, setSupportOpen] = useState(false);
  const [flagOpen, setFlagOpen] = useState(false);
  const [announcementOpen, setAnnouncementOpen] = useState(false);
  const [flagForm, setFlagForm] = useState<any>({ key: '', name: '', description: '', enabled: false });
  const [announcementForm, setAnnouncementForm] = useState<any>({ title: '', body: '', severity: 'info', audience: 'all', is_active: true, starts_at: '', ends_at: '' });
  const [error, setError] = useState<unknown>(null);
  const [tenantForm, setTenantForm] = useState<any>({ name: '', legal_name: '', phone: '', email: '', currency: 'YER', timezone: 'Asia/Aden', plan_code: 'professional', trial_days: 14, owner_name: '', owner_email: '', owner_password: '', branch_name: 'الفرع الرئيسي' });
  const [payForm, setPayForm] = useState<any>({ amount: '', method: 'bank_transfer', reference: '' });
  const [planForm, setPlanForm] = useState<any>(emptyPlan);
  const [supportForm, setSupportForm] = useState<any>({ tenant_id: '', support_user_id: session?.user?.id || '', owner_user_id: '', reason: '', duration_minutes: 60, permissions: ['patients.view'] });
  const qc = useQueryClient();
  const allowed = session?.platform?.is_staff;

  const dash = useQuery({ queryKey: ['platform-dashboard'], queryFn: () => api<any>('/platform/dashboard'), enabled: allowed });
  const tenants = useQuery({ queryKey: ['platform-tenants'], queryFn: () => apiList<any>('/platform/tenants', { query: { per_page: 100 } }), enabled: allowed });
  const plans = useQuery({ queryKey: ['platform-plans'], queryFn: () => api<any>('/platform/plans'), enabled: allowed });
  const subs = useQuery({ queryKey: ['platform-subs'], queryFn: () => apiList<any>('/platform/subscriptions', { query: { per_page: 100 } }), enabled: allowed });
  const usage = useQuery({ queryKey: ['platform-usage'], queryFn: () => api<any>('/platform/usage'), enabled: allowed });
  const invoices = useQuery({ queryKey: ['platform-invoices'], queryFn: () => apiList<any>('/platform/invoices', { query: { per_page: 100 } }), enabled: allowed && tab === 'invoices' });
  const grants = useQuery({ queryKey: ['platform-grants'], queryFn: () => api<any>('/platform/support-access-grants'), enabled: allowed && tab === 'support' });
  const staff = useQuery({ queryKey: ['platform-staff'], queryFn: () => api<any>('/platform/staff'), enabled: allowed && (tab === 'staff' || supportOpen) });
  const audit = useQuery({ queryKey: ['platform-audit'], queryFn: () => apiList<any>('/platform/audit-logs', { query: { per_page: 100 } }), enabled: allowed && tab === 'audit' });
  const flags = useQuery({ queryKey: ['platform-flags'], queryFn: () => api<any>('/platform/feature-flags'), enabled: allowed && tab === 'flags' });
  const announcements = useQuery({ queryKey: ['platform-announcements'], queryFn: () => api<any>('/platform/announcements'), enabled: allowed && tab === 'announcements' });
  const supportTenant = useQuery({ queryKey: ['platform-tenant', supportForm.tenant_id], queryFn: () => api<any>(`/platform/tenants/${supportForm.tenant_id}`), enabled: allowed && supportOpen && !!supportForm.tenant_id });

  const refresh = () => { ['platform-dashboard', 'platform-tenants', 'platform-subs', 'platform-usage', 'platform-invoices', 'platform-grants', 'platform-staff', 'platform-audit'].forEach((k) => qc.invalidateQueries({ queryKey: [k] })); };
  const createTenant = useMutation({ mutationFn: () => api('/platform/tenants', { method: 'POST', body: { ...tenantForm, trial_days: Number(tenantForm.trial_days) } }), onSuccess: () => { refresh(); setTenantOpen(false); }, onError: setError });
  const toggle = useMutation({ mutationFn: ({ id, action }: { id: string; action: 'suspend' | 'activate' }) => api(`/platform/tenants/${id}/${action}`, { method: 'POST' }), onSuccess: refresh, onError: setError });
  const record = useMutation({ mutationFn: () => api(`/platform/subscriptions/${payFor.id}/record-payment`, { method: 'POST', body: { ...payForm, amount: Number(payForm.amount) } }), onSuccess: () => { refresh(); setPayFor(null); }, onError: setError });
  const savePlan = useMutation({
    mutationFn: () => {
      const body: any = { name: planForm.name, description: planForm.description || null, price: Number(planForm.price), currency: planForm.currency, is_active: planForm.is_active, features: { ...planForm.limits, ...planForm.features } };
      if (!editingPlan) { body.code = planForm.code; body.billing_interval = planForm.billing_interval; }
      return editingPlan ? api(`/platform/plans/${editingPlan.id}`, { method: 'PATCH', body }) : api('/platform/plans', { method: 'POST', body });
    },
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['platform-plans'] }); setPlanOpen(false); setEditingPlan(null); setPlanForm(emptyPlan); }, onError: setError,
  });
  const createGrant = useMutation({ mutationFn: () => api('/platform/support-access-grants', { method: 'POST', body: { ...supportForm, duration_minutes: Number(supportForm.duration_minutes), owner_user_id: supportForm.owner_user_id || supportTenant.data?.owner?.id } }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['platform-grants'] }); setSupportOpen(false); }, onError: setError });
  const createFlag = useMutation({ mutationFn: () => api('/platform/feature-flags', { method: 'POST', body: flagForm }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['platform-flags'] }); setFlagOpen(false); }, onError: setError });
  const toggleFlag = useMutation({ mutationFn: ({ id, enabled }: { id: string; enabled: boolean }) => api(`/platform/feature-flags/${id}`, { method: 'PATCH', body: { enabled } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['platform-flags'] }), onError: setError });
  const createAnnouncement = useMutation({ mutationFn: () => api('/platform/announcements', { method: 'POST', body: { ...announcementForm, starts_at: announcementForm.starts_at || null, ends_at: announcementForm.ends_at || null } }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['platform-announcements'] }); setAnnouncementOpen(false); }, onError: setError });
  const deleteAnnouncement = useMutation({ mutationFn: (id: string) => api(`/platform/announcements/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['platform-announcements'] }), onError: setError });
  const revokeGrant = useMutation({ mutationFn: (id: string) => api(`/platform/support-access-grants/${id}/revoke`, { method: 'POST' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['platform-grants'] }), onError: setError });

  if (!allowed) return <Card><Empty title="هذه الصفحة لموظفي منصة SQURTX فقط" hint="سجّل الدخول بحساب منصة معتمد." /></Card>;

  const d = dash.data;
  const tenantList = tenants.data?.items || [];
  const planList = plans.data?.data || plans.data || [];
  const subList = subs.data?.items || [];
  const tabs = [['overview', 'نظرة عامة'], ['tenants', 'المؤسسات'], ['plans', 'الخطط'], ['subscriptions', 'الاشتراكات'], ['invoices', 'فواتير المنصة'], ['support', 'وصول الدعم'], ['staff', 'فريق المنصة'], ['audit', 'التدقيق'], ['usage', 'الاستخدام'], ['flags', 'الميزات'], ['announcements', 'الإعلانات']] as const;

  const openPlan = (p?: any) => {
    setError(null);
    if (p) {
      const f = Object.fromEntries((p.features || []).map((x: any) => [x.feature_key, x.feature_value?.value ?? x.feature_value]));
      setEditingPlan(p);
      setPlanForm({ code: p.code, name: p.name, description: p.description || '', price: p.price, currency: p.currency, billing_interval: p.billing_interval, is_active: p.is_active, limits: Object.fromEntries(limitKeys.map((k) => [k, f[k] ?? 0])), features: Object.fromEntries(featureKeys.map((k) => [k, !!f[k]])) });
    } else { setEditingPlan(null); setPlanForm(emptyPlan); }
    setPlanOpen(true);
  };

  return (
    <div className="space-y-4">
      <PageHeader title="إدارة منصة SQURTX" subtitle="المؤسسات، الخطط، الاشتراكات، الدعم، والتدقيق — دون وصول للسجلات الطبية"
        action={<div className="flex gap-2"><Button variant="outline" size="sm" onClick={() => { refresh(); dash.refetch(); tenants.refetch(); subs.refetch(); usage.refetch(); }}><RefreshCw size={14} /> تحديث</Button><Button size="sm" onClick={() => setTenantOpen(true)}><Plus size={14} /> مؤسسة</Button></div>} />
      {error ? <ErrorBox error={error} /> : null}
      <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
        {tabs.map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('whitespace-nowrap px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
      </div>

      {tab === 'overview' && (dash.isLoading ? <Spinner /> : !d ? <ErrorBox error="لا بيانات" /> : <>
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <Stat label="المؤسسات" value={d.tenants?.total ?? 0} hint={`${d.tenants?.active ?? 0} نشطة • ${d.tenants?.suspended ?? 0} معلقة`} />
          <Stat label="الاشتراكات النشطة" value={d.subscriptions?.active ?? 0} tone="blue" hint={`${d.subscriptions?.past_due ?? 0} متأخرة`} />
          <Stat label="الإيراد الشهري المتكرر" value={money(d.billing?.mrr, d.billing?.currency)} tone="amber" />
          <Stat label="الإيراد السنوي" value={money(d.billing?.arr, d.billing?.currency)} tone="rose" />
        </div>
        <div className="grid gap-4 lg:grid-cols-2">
          <Card title="مؤسسات جديدة (30 يوماً)"><p className="text-3xl font-bold text-brand-800">{d.tenants?.new_last_30_days ?? 0}</p></Card>
          <Card title="فواتير غير مدفوعة"><p className="text-3xl font-bold text-rose-600">{d.billing?.unpaid_invoices ?? 0}</p></Card>
        </div>
      </>)}

      {tab === 'tenants' && <Card>
        {tenants.isLoading ? <Spinner /> : !tenantList.length ? <Empty title="لا مؤسسات" /> : (
          <Table headers={['المؤسسة', 'الخطة', 'الحالة', 'الاستخدام', 'التجربة', '']}>
            {tenantList.map((t: any) => (
              <tr key={t.id} className="text-xs">
                <td className="px-3 py-3"><p className="font-semibold">{t.name}</p><p className="text-[10px] text-slate-400">{t.slug} • {t.currency}</p></td>
                <td className="px-3 py-3">{t.subscription?.plan?.name || t.subscription?.plan || '—'}</td>
                <td className="px-3 py-3"><Badge tone={t.status === 'active' ? 'green' : 'rose'}>{label(t.status)}</Badge></td>
                <td className="px-3 py-3 text-slate-500">{t.usage?.patients ?? 0} مريض • {t.usage?.users ?? 0} مستخدم • {t.usage?.branches ?? 0} فرع</td>
                <td className="px-3 py-3">{dateOnly(t.subscription?.trial_ends_at)}</td>
                <td className="px-3 py-3">{t.status === 'active' ? <Button size="sm" variant="ghost" className="text-rose-600" onClick={() => toggle.mutate({ id: t.id, action: 'suspend' })}><PauseCircle size={14} /> تعليق</Button> : <Button size="sm" variant="outline" onClick={() => toggle.mutate({ id: t.id, action: 'activate' })}><CheckCircle2 size={14} /> تفعيل</Button>}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>}

      {tab === 'plans' && <div className="space-y-3">
        <div className="flex justify-end"><Button size="sm" onClick={() => openPlan()}><Plus size={14} /> خطة جديدة</Button></div>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {planList.map((p: any) => (
            <Card key={p.id}>
              <div className="flex items-start justify-between gap-2"><div><p className="text-lg font-bold">{p.name}</p><p className="text-[10px] font-mono text-slate-400">{p.code}</p></div><div className="flex items-center gap-1"><Badge tone={p.is_active ? 'green' : 'slate'}>{p.is_active ? 'نشطة' : 'متوقفة'}</Badge><button className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-brand-700" onClick={() => openPlan(p)}><Pencil size={14} /></button></div></div>
              <p className="mt-1 min-h-8 text-xs text-slate-500">{p.description}</p>
              <p className="mt-3 whitespace-nowrap text-xl font-bold text-brand-800">{money(p.price, p.currency)} <span className="text-xs font-normal text-slate-400">/ {p.billing_interval === 'monthly' ? 'شهري' : 'سنوي'}</span></p>
              <div className="mt-3 space-y-1 text-[11px] text-slate-500">{(p.features || []).map((f: any) => <div key={f.id} className="flex justify-between border-b border-slate-50 pb-1"><span>{featureLabel(f.feature_key)}</span><span className="font-medium">{typeof f.feature_value?.value === 'boolean' ? (f.feature_value.value ? <CheckCircle2 size={14} className="text-emerald-600" /> : '—') : String(f.feature_value?.value ?? f.feature_value)}</span></div>)}</div>
            </Card>
          ))}
        </div>
      </div>}

      {tab === 'subscriptions' && <Card>
        {subs.isLoading ? <Spinner /> : !subList.length ? <Empty title="لا اشتراكات" /> : (
          <Table headers={['المؤسسة', 'الخطة', 'الحالة', 'الفترة', 'التجديد', '']}>
            {subList.map((s: any) => (
              <tr key={s.id} className="text-xs">
                <td className="px-3 py-3">{s.tenant?.name || s.tenant_id}</td>
                <td className="px-3 py-3">{s.plan?.name || s.plan_id}</td>
                <td className="px-3 py-3"><Badge tone={s.status === 'active' ? 'green' : s.status === 'past_due' ? 'amber' : 'rose'}>{label(s.status)}</Badge></td>
                <td className="px-3 py-3">{dateOnly(s.current_period_start)} — {dateOnly(s.current_period_end)}</td>
                <td className="px-3 py-3">{s.cancel_at_period_end ? 'يتوقف' : 'تلقائي'}</td>
                <td className="px-3 py-3"><Button size="sm" variant="outline" onClick={() => { setPayFor(s); setPayForm({ amount: s.plan?.price || '', method: 'bank_transfer', reference: '' }); }}>تسجيل دفعة</Button></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>}

      {tab === 'invoices' && <Card title="فواتير اشتراكات المنصة">
        {invoices.isLoading ? <Spinner /> : !invoices.data?.items.length ? <Empty title="لا فواتير منصة" /> : (
          <Table headers={['الفاتورة', 'المؤسسة', 'المبلغ', 'الحالة', 'الإصدار', 'الاستحقاق']}>
            {invoices.data.items.map((i: any) => <tr key={i.id} className="text-xs"><td className="px-3 py-3 font-mono">{i.invoice_number}</td><td className="px-3 py-3">{i.tenant?.name || i.tenant_id}</td><td className="px-3 py-3">{money(i.amount, i.currency)}</td><td className="px-3 py-3"><Badge tone={i.status === 'paid' ? 'green' : i.status === 'overdue' ? 'rose' : 'amber'}>{label(i.status)}</Badge></td><td className="px-3 py-3">{dateOnly(i.issued_at)}</td><td className="px-3 py-3">{dateOnly(i.due_at)}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'support' && <Card title="وصول الدعم المؤقت" action={<Button size="sm" onClick={() => { setError(null); setSupportForm({ tenant_id: tenantList[0]?.id || '', support_user_id: session?.user?.id || '', owner_user_id: '', reason: '', duration_minutes: 60, permissions: ['patients.view'] }); setSupportOpen(true); }}><LifeBuoy size={14} /> منح وصول</Button>}>
        {grants.isLoading ? <Spinner /> : !grants.data?.length ? <Empty title="لا أذونات دعم" hint="وصول الدعم يتطلب موافقة مالك العيادة ونطاقاً وسبباً ومدة." /> : (
          <Table headers={['المؤسسة', 'موظف الدعم', 'الصلاحيات', 'السبب', 'الانتهاء', 'الحالة', '']}>
            {grants.data.map((g: any) => <tr key={g.id} className="text-xs"><td className="px-3 py-3">{g.tenant?.name}</td><td className="px-3 py-3">{g.support_user?.name}</td><td className="px-3 py-3 text-[10px]">{(g.scope?.permissions || []).join(' • ')}</td><td className="px-3 py-3 max-w-40 truncate">{g.reason}</td><td className="px-3 py-3">{dateTime(g.expires_at)}</td><td className="px-3 py-3"><Badge tone={g.revoked_at ? 'rose' : new Date(g.expires_at) < new Date() ? 'slate' : 'green'}>{g.revoked_at ? 'ملغى' : new Date(g.expires_at) < new Date() ? 'منتهي' : 'نشط'}</Badge></td><td className="px-3 py-3">{!g.revoked_at && <button className="text-rose-600" onClick={() => revokeGrant.mutate(g.id)}>إلغاء</button>}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'staff' && <Card title="فريق منصة SQURTX">
        {staff.isLoading ? <Spinner /> : !staff.data?.length ? <Empty title="لا موظفي منصة" /> : (
          <Table headers={['الاسم', 'البريد', 'الدور', 'MFA', 'الحالة', 'تاريخ الإضافة']}>
            {staff.data.map((s: any) => <tr key={s.id} className="text-xs"><td className="px-3 py-3 font-semibold">{s.user?.name}</td><td className="px-3 py-3" dir="ltr">{s.user?.email}</td><td className="px-3 py-3">{s.role?.name || '—'}</td><td className="px-3 py-3">{s.mfa_enabled ? <CheckCircle2 size={14} className="text-emerald-600" /> : '—'}</td><td className="px-3 py-3"><Badge tone={s.status === 'active' ? 'green' : 'rose'}>{label(s.status)}</Badge></td><td className="px-3 py-3">{dateOnly(s.created_at)}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'audit' && <Card title="سجل تدقيق المنصة">
        {audit.isLoading ? <Spinner /> : !audit.data?.items.length ? <Empty title="لا أحداث" /> : (
          <Table headers={['الحدث', 'الفاعل', 'المؤسسة', 'IP', 'الوقت']}>
            {audit.data.items.map((a: any) => <tr key={a.id} className="text-xs"><td className="px-3 py-3 font-mono text-[10px]">{a.action}</td><td className="px-3 py-3">{a.actor?.name || a.actor_user_id || '—'}</td><td className="px-3 py-3">{a.tenant?.name || '—'}</td><td className="px-3 py-3" dir="ltr">{a.ip_address || '—'}</td><td className="px-3 py-3">{dateTime(a.created_at)}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'flags' && <Card title="ميزات المنصة (Feature Flags)" action={<Button size="sm" onClick={() => { setFlagForm({ key: '', name: '', description: '', enabled: false }); setFlagOpen(true); }}><Plus size={14} /> ميزة</Button>}>
        {flags.isLoading ? <Spinner /> : !(flags.data || []).length ? <Empty title="لا ميزات معرّفة" hint="أضف مفاتيح مثل patient_portal أو sms_reminders لتفعيلها على مستوى المنصة." /> : (
          <Table headers={['المفتاح', 'الاسم', 'الوصف', 'الحالة', '']}>
            {(flags.data || []).map((f: any) => <tr key={f.id} className="text-xs"><td className="px-3 py-3 font-mono" dir="ltr">{f.key}</td><td className="px-3 py-3 font-semibold">{f.name}</td><td className="px-3 py-3 max-w-64 truncate">{f.description || '—'}</td><td className="px-3 py-3"><Badge tone={f.enabled ? 'green' : 'slate'}>{f.enabled ? 'مفعلة' : 'متوقفة'}</Badge></td><td className="px-3 py-3"><Button size="sm" variant="outline" onClick={() => toggleFlag.mutate({ id: f.id, enabled: !f.enabled })}><ToggleLeft size={13} /> {f.enabled ? 'إيقاف' : 'تفعيل'}</Button></td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'announcements' && <Card title="الإعلانات العامة" action={<Button size="sm" onClick={() => { setAnnouncementForm({ title: '', body: '', severity: 'info', audience: 'all', is_active: true, starts_at: '', ends_at: '' }); setAnnouncementOpen(true); }}><Megaphone size={14} /> إعلان</Button>}>
        {announcements.isLoading ? <Spinner /> : !(announcements.data || []).length ? <Empty title="لا إعلانات" hint="تظهر الإعلانات النشطة داخل لوحات العيادات و/أو المنصة حسب الجمهور." /> : (
          <div className="space-y-3">{(announcements.data || []).map((a: any) => <div key={a.id} className="rounded-xl border border-slate-100 p-4"><div className="flex flex-wrap items-center gap-2"><Badge tone={a.severity === 'critical' ? 'rose' : a.severity === 'warning' ? 'amber' : a.severity === 'success' ? 'green' : 'blue'}>{label(a.severity)}</Badge><span className="text-sm font-semibold text-slate-800">{a.title}</span><Badge tone={a.is_active ? 'green' : 'slate'}>{a.is_active ? 'نشط' : 'متوقف'}</Badge><Badge tone="slate">{a.audience === 'all' ? 'الجميع' : a.audience === 'tenants' ? 'العيادات' : 'المنصة'}</Badge><button className="mr-auto text-xs text-rose-600" onClick={() => deleteAnnouncement.mutate(a.id)}>حذف</button></div><p className="mt-2 whitespace-pre-wrap text-xs leading-6 text-slate-600">{a.body}</p><p className="mt-2 text-[10px] text-slate-400">{dateTime(a.created_at)}</p></div>)}</div>
        )}
      </Card>}

      {tab === 'usage' && (usage.isLoading ? <Spinner /> : usage.data && <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label="المؤسسات" value={usage.data.tenants?.total ?? 0} /><Stat label="المرضى" value={usage.data.patients ?? 0} tone="blue" /><Stat label="المواعيد" value={usage.data.appointments ?? 0} tone="amber" /><Stat label="المدفوعات" value={money(usage.data.payments_total)} tone="rose" />
      </div>)}

      <Modal open={tenantOpen} onClose={() => setTenantOpen(false)} title="تأسيس مؤسسة جديدة" wide footer={<><Button variant="outline" onClick={() => setTenantOpen(false)}>إلغاء</Button><Button disabled={!tenantForm.name || !tenantForm.owner_email || !tenantForm.owner_password || createTenant.isPending} onClick={() => createTenant.mutate()}>تأسيس المؤسسة</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="اسم العيادة"><Input value={tenantForm.name} onChange={(e) => setTenantForm({ ...tenantForm, name: e.target.value })} /></Field>
            <Field label="الاسم القانوني"><Input value={tenantForm.legal_name} onChange={(e) => setTenantForm({ ...tenantForm, legal_name: e.target.value })} /></Field>
            <Field label="الهاتف"><Input value={tenantForm.phone} onChange={(e) => setTenantForm({ ...tenantForm, phone: e.target.value })} /></Field>
            <Field label="البريد"><Input value={tenantForm.email} onChange={(e) => setTenantForm({ ...tenantForm, email: e.target.value })} /></Field>
            <Field label="الخطة"><Select value={tenantForm.plan_code} onChange={(e) => setTenantForm({ ...tenantForm, plan_code: e.target.value })}>{planList.map((p: any) => <option key={p.code} value={p.code}>{p.name}</option>)}</Select></Field>
            <Field label="أيام التجربة"><Input type="number" min={0} max={90} value={tenantForm.trial_days} onChange={(e) => setTenantForm({ ...tenantForm, trial_days: e.target.value })} /></Field>
            <Field label="اسم المالك"><Input value={tenantForm.owner_name} onChange={(e) => setTenantForm({ ...tenantForm, owner_name: e.target.value })} /></Field>
            <Field label="بريد المالك"><Input type="email" value={tenantForm.owner_email} onChange={(e) => setTenantForm({ ...tenantForm, owner_email: e.target.value })} /></Field>
            <Field label="كلمة مرور المالك"><Input type="password" value={tenantForm.owner_password} onChange={(e) => setTenantForm({ ...tenantForm, owner_password: e.target.value })} /></Field>
            <Field label="اسم الفرع الرئيسي"><Input value={tenantForm.branch_name} onChange={(e) => setTenantForm({ ...tenantForm, branch_name: e.target.value })} /></Field>
          </div>
        </div>
      </Modal>

      <Modal open={!!payFor} onClose={() => setPayFor(null)} title="تسجيل دفعة اشتراك" footer={<><Button variant="outline" onClick={() => setPayFor(null)}>إلغاء</Button><Button disabled={!payForm.amount || !payForm.reference || record.isPending} onClick={() => record.mutate()}>تسجيل</Button></>}>
        <div className="space-y-3">{error ? <ErrorBox error={error} /> : null}<Field label="المبلغ"><Input type="number" min={0.01} value={payForm.amount} onChange={(e) => setPayForm({ ...payForm, amount: e.target.value })} /></Field><Field label="الطريقة"><Select value={payForm.method} onChange={(e) => setPayForm({ ...payForm, method: e.target.value })}><option value="bank_transfer">تحويل بنكي</option><option value="cash">نقداً</option><option value="card">بطاقة</option></Select></Field><Field label="المرجع"><Input value={payForm.reference} onChange={(e) => setPayForm({ ...payForm, reference: e.target.value })} /></Field></div>
      </Modal>

      <Modal open={planOpen} onClose={() => setPlanOpen(false)} title={editingPlan ? `تعديل خطة ${editingPlan.name}` : 'خطة جديدة'} wide footer={<><Button variant="outline" onClick={() => setPlanOpen(false)}>إلغاء</Button><Button disabled={!planForm.name || !planForm.price || (!editingPlan && !planForm.code) || savePlan.isPending} onClick={() => savePlan.mutate()}>{editingPlan ? 'حفظ التعديلات' : 'إنشاء الخطة'}</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="الاسم"><Input value={planForm.name} onChange={(e) => setPlanForm({ ...planForm, name: e.target.value })} /></Field>
            <Field label="الكود"><Input disabled={!!editingPlan} dir="ltr" value={planForm.code} onChange={(e) => setPlanForm({ ...planForm, code: e.target.value })} /></Field>
            <Field label="السعر"><Input type="number" min={0} value={planForm.price} onChange={(e) => setPlanForm({ ...planForm, price: e.target.value })} /></Field>
            <Field label="العملة"><Input dir="ltr" maxLength={3} value={planForm.currency} onChange={(e) => setPlanForm({ ...planForm, currency: e.target.value.toUpperCase() })} /></Field>
            {!editingPlan && <Field label="دورة الفوترة"><Select value={planForm.billing_interval} onChange={(e) => setPlanForm({ ...planForm, billing_interval: e.target.value })}><option value="monthly">شهري</option><option value="yearly">سنوي</option></Select></Field>}
            <Field label="الحالة"><Select value={planForm.is_active ? '1' : '0'} onChange={(e) => setPlanForm({ ...planForm, is_active: e.target.value === '1' })}><option value="1">نشطة</option><option value="0">متوقفة</option></Select></Field>
            <Field label="الوصف" className="sm:col-span-2"><Input value={planForm.description} onChange={(e) => setPlanForm({ ...planForm, description: e.target.value })} /></Field>
          </div>
          <p className="text-xs font-semibold text-slate-600">الحدود</p>
          <div className="grid gap-3 sm:grid-cols-3">{limitKeys.map((k) => <Field key={k} label={featureLabel(k)}><Input type="number" min={0} value={planForm.limits[k]} onChange={(e) => setPlanForm({ ...planForm, limits: { ...planForm.limits, [k]: Number(e.target.value) } })} /></Field>)}</div>
          <p className="text-xs font-semibold text-slate-600">الميزات</p>
          <div className="flex flex-wrap gap-2">{featureKeys.map((k) => <label key={k} className={cn('flex items-center gap-1 rounded-lg border px-2 py-1 text-xs', planForm.features[k] ? 'border-brand-300 bg-brand-50 text-brand-800' : 'border-slate-200 text-slate-600')}><input type="checkbox" className="hidden" checked={planForm.features[k]} onChange={() => setPlanForm({ ...planForm, features: { ...planForm.features, [k]: !planForm.features[k] } })} />{featureLabel(k)}</label>)}</div>
        </div>
      </Modal>

      <Modal open={flagOpen} onClose={() => setFlagOpen(false)} title="ميزة منصة جديدة" footer={<><Button variant="outline" onClick={() => setFlagOpen(false)}>إلغاء</Button><Button disabled={!flagForm.key || !flagForm.name || createFlag.isPending} onClick={() => createFlag.mutate()}>حفظ</Button></>}>
        <div className="space-y-3"><Field label="المفتاح"><Input dir="ltr" placeholder="patient_portal" value={flagForm.key} onChange={(e) => setFlagForm({ ...flagForm, key: e.target.value.toLowerCase() })} /></Field><Field label="الاسم"><Input value={flagForm.name} onChange={(e) => setFlagForm({ ...flagForm, name: e.target.value })} /></Field><Field label="الوصف"><Textarea value={flagForm.description} onChange={(e) => setFlagForm({ ...flagForm, description: e.target.value })} /></Field><label className="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" checked={flagForm.enabled} onChange={(e) => setFlagForm({ ...flagForm, enabled: e.target.checked })} /> مفعلة فوراً</label></div>
      </Modal>

      <Modal open={announcementOpen} onClose={() => setAnnouncementOpen(false)} title="إعلان عام" wide footer={<><Button variant="outline" onClick={() => setAnnouncementOpen(false)}>إلغاء</Button><Button disabled={!announcementForm.title || !announcementForm.body || createAnnouncement.isPending} onClick={() => createAnnouncement.mutate()}>نشر</Button></>}>
        <div className="space-y-3"><Field label="العنوان"><Input value={announcementForm.title} onChange={(e) => setAnnouncementForm({ ...announcementForm, title: e.target.value })} /></Field><Field label="النص"><Textarea value={announcementForm.body} onChange={(e) => setAnnouncementForm({ ...announcementForm, body: e.target.value })} /></Field><div className="grid gap-3 sm:grid-cols-3"><Field label="الأهمية"><Select value={announcementForm.severity} onChange={(e) => setAnnouncementForm({ ...announcementForm, severity: e.target.value })}><option value="info">معلومة</option><option value="success">نجاح</option><option value="warning">تحذير</option><option value="critical">حرج</option></Select></Field><Field label="الجمهور"><Select value={announcementForm.audience} onChange={(e) => setAnnouncementForm({ ...announcementForm, audience: e.target.value })}><option value="all">الجميع</option><option value="tenants">العيادات</option><option value="platform">المنصة</option></Select></Field><Field label="نشط"><Select value={announcementForm.is_active ? '1' : '0'} onChange={(e) => setAnnouncementForm({ ...announcementForm, is_active: e.target.value === '1' })}><option value="1">نعم</option><option value="0">لا</option></Select></Field><Field label="يبدأ"><Input type="datetime-local" value={announcementForm.starts_at} onChange={(e) => setAnnouncementForm({ ...announcementForm, starts_at: e.target.value })} /></Field><Field label="ينتهي"><Input type="datetime-local" value={announcementForm.ends_at} onChange={(e) => setAnnouncementForm({ ...announcementForm, ends_at: e.target.value })} /></Field></div></div>
      </Modal>

      <Modal open={supportOpen} onClose={() => setSupportOpen(false)} title="منح وصول دعم مؤقت" wide footer={<><Button variant="outline" onClick={() => setSupportOpen(false)}>إلغاء</Button><Button disabled={!supportForm.tenant_id || !supportForm.support_user_id || !supportForm.reason || !supportForm.permissions.length || createGrant.isPending} onClick={() => createGrant.mutate()}>منح الوصول</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="المؤسسة"><Select value={supportForm.tenant_id} onChange={(e) => setSupportForm({ ...supportForm, tenant_id: e.target.value, owner_user_id: '' })}><option value="">اختر</option>{tenantList.map((t: any) => <option key={t.id} value={t.id}>{t.name}</option>)}</Select></Field>
            <Field label="مالك العيادة (الموافقة)"><Input disabled value={supportTenant.data?.owner?.name || 'يُحدد تلقائياً'} /></Field>
            <Field label="موظف الدعم"><Select value={supportForm.support_user_id} onChange={(e) => setSupportForm({ ...supportForm, support_user_id: e.target.value })}><option value="">اختر</option>{(staff.data || []).filter((s: any) => s.status === 'active').map((s: any) => <option key={s.user_id} value={s.user_id}>{s.user?.name} — {s.role?.name || 'دعم'}</option>)}</Select></Field>
            <Field label="المدة (دقائق)"><Input type="number" min={15} max={480} value={supportForm.duration_minutes} onChange={(e) => setSupportForm({ ...supportForm, duration_minutes: e.target.value })} /></Field>
            <Field label="السبب" className="sm:col-span-2"><Textarea value={supportForm.reason} onChange={(e) => setSupportForm({ ...supportForm, reason: e.target.value })} /></Field>
          </div>
          <p className="text-xs font-semibold text-slate-600">نطاق الصلاحيات</p>
          <div className="flex flex-wrap gap-2">{supportPermissions.map((p) => <label key={p} className={cn('flex items-center gap-1 rounded-lg border px-2 py-1 text-[11px]', supportForm.permissions.includes(p) ? 'border-brand-300 bg-brand-50 text-brand-800' : 'border-slate-200 text-slate-600')}><input type="checkbox" className="hidden" checked={supportForm.permissions.includes(p)} onChange={() => setSupportForm({ ...supportForm, permissions: supportForm.permissions.includes(p) ? supportForm.permissions.filter((x: string) => x !== p) : [...supportForm.permissions, p] })} />{p}</label>)}</div>
          <p className="text-[11px] leading-5 text-slate-400">لا يُمنح الوصول إلا بموافقة مالك العيادة، وينتهي تلقائياً بانتهاء المدة، ويُسجل في التدقيق.</p>
        </div>
      </Modal>
    </div>
  );
}

function featureLabel(key: string) {
  const map: Record<string, string> = { branches: 'الفروع', users: 'المستخدمون', doctors: 'الأطباء', patients: 'المرضى', storage_mb: 'التخزين (MB)', sms_reminders: 'تذكيرات SMS', patient_portal: 'بوابة المريض', reports: 'التقارير', lab: 'المختبر', inventory: 'المخزون', integrations: 'التكاملات' };
  return map[key] || key;
}
