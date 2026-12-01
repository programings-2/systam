import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Activity, CalendarPlus, Download, FileText, LogOut, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, Select, Spinner, Table, Textarea, cn } from '../components/ui';
import { dateOnly, dateTime, fullName, label, money } from '../lib/format';
import { getPortalSession, portalApi, setPortalSession } from '../lib/portal';

export default function PortalDashboard() {
  const session = getPortalSession();
  const [tab, setTab] = useState<'appointments' | 'plans' | 'invoices' | 'documents'>('appointments');
  const [requestOpen, setRequestOpen] = useState(false);
  const [decideFor, setDecideFor] = useState<any>(null);
  const [error, setError] = useState<unknown>(null);
  const [form, setForm] = useState<any>({ doctor_user_id: '', service_id: '', starts_at: '', reason: '' });
  const [decision, setDecision] = useState<any>({ decision: 'approved', approved_by_name: '', notes: '' });
  const navigate = useNavigate();
  const qc = useQueryClient();

  const me = useQuery({ queryKey: ['portal-me'], queryFn: () => portalApi<any>('/me') });
  const appointments = useQuery({ queryKey: ['portal-appointments'], queryFn: () => portalApi<any>('/appointments') });
  const plans = useQuery({ queryKey: ['portal-plans'], queryFn: () => portalApi<any>('/treatment-plans') });
  const invoices = useQuery({ queryKey: ['portal-invoices'], queryFn: () => portalApi<any>('/invoices') });
  const documents = useQuery({ queryKey: ['portal-documents'], queryFn: () => portalApi<any>('/documents') });
  const doctors = useQuery({ queryKey: ['portal-doctors'], queryFn: () => portalApi<any>('/doctors'), enabled: requestOpen });
  const services = useQuery({ queryKey: ['portal-services'], queryFn: () => portalApi<any>('/services'), enabled: requestOpen });

  const refresh = () => { qc.invalidateQueries({ queryKey: ['portal-appointments'] }); qc.invalidateQueries({ queryKey: ['portal-plans'] }); };
  const request = useMutation({ mutationFn: () => portalApi('/appointments', { body: { ...form, service_id: form.service_id || null, reason: form.reason || null } }), onSuccess: () => { refresh(); setRequestOpen(false); setTab('appointments'); }, onError: setError });
  const decide = useMutation({ mutationFn: () => portalApi(`/treatment-plans/${decideFor.id}/decision`, { body: decision }), onSuccess: () => { refresh(); setDecideFor(null); }, onError: setError });

  if (!session) { navigate('/portal/login'); return null; }

  const logout = () => { setPortalSession(null); navigate('/portal/login'); };
  const patient = me.data?.patient || session.patient;
  const tenant = me.data?.tenant || session.tenant;
  const tabs = [['appointments', 'مواعيدي'], ['plans', 'خطط العلاج'], ['invoices', 'فواتيري'], ['documents', 'مستنداتي']] as const;
  const appts = appointments.data || [];
  const planList = plans.data || [];
  const invList = invoices.data || [];
  const docList = documents.data || [];

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex h-16 max-w-5xl items-center gap-3 px-4">
          <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-700 text-white"><Activity size={18} /></div>
          <div><p className="text-sm font-bold">SQURTX</p><p className="text-[10px] text-slate-400">بوابة المريض</p></div>
          <div className="mr-auto flex items-center gap-3"><div className="text-left"><p className="text-xs font-semibold">{fullName(patient)}</p><p className="text-[10px] text-slate-400">{patient?.medical_record_no} • {tenant?.name}</p></div><button onClick={logout} className="rounded-lg p-2 text-slate-500 hover:bg-slate-100"><LogOut size={16} /></button></div>
        </div>
      </header>
      <main className="mx-auto max-w-5xl space-y-4 px-4 py-6">
        {error ? <ErrorBox error={error} /> : null}
        <div className="rounded-2xl bg-gradient-to-br from-brand-800 to-brand-600 p-6 text-white">
          <p className="text-xs text-white/70">مرحباً</p><h1 className="mt-1 text-2xl font-bold">{fullName(patient)}</h1>
          <p className="mt-1 text-xs text-white/70">رقم الملف: {patient?.medical_record_no} • {tenant?.name}</p>
        </div>
        <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
          {tabs.map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('whitespace-nowrap px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
        </div>

        {tab === 'appointments' && <Card title="مواعيدي" action={<Button size="sm" onClick={() => setRequestOpen(true)}><CalendarPlus size={14} /> طلب موعد</Button>}>
          {appointments.isLoading ? <Spinner /> : !appts.length ? <Empty title="لا مواعيد" hint="اطلب موعداً جديداً وسيتواصل معك فريق العيادة." /> : (
            <Table headers={['التاريخ', 'الطبيب', 'السبب', 'الحالة']}>
              {appts.map((a: any) => <tr key={a.id} className="text-xs"><td className="px-3 py-3">{dateTime(a.starts_at)}</td><td className="px-3 py-3">{a.doctor?.name || '—'}</td><td className="px-3 py-3">{a.reason || '—'}</td><td className="px-3 py-3"><Badge>{label(a.status)}</Badge></td></tr>)}
            </Table>
          )}
        </Card>}

        {tab === 'plans' && <Card title="خطط العلاج">
          {plans.isLoading ? <Spinner /> : !planList.length ? <Empty title="لا خطط علاج" /> : (
            <div className="space-y-3">{planList.map((p: any) => (
              <div key={p.id} className="rounded-xl border border-slate-100 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2"><div><p className="text-sm font-semibold">{p.title || p.plan_number}</p><p className="text-[11px] text-slate-400">{dateOnly(p.created_at)} • {money(p.total, tenant?.currency)}</p></div><Badge tone={p.status === 'approved' ? 'green' : p.status === 'rejected' ? 'rose' : 'amber'}>{label(p.status)}</Badge></div>
                {(p.items || []).length > 0 && <div className="mt-2 space-y-1">{p.items.map((i: any) => <div key={i.id} className="flex justify-between text-xs text-slate-500"><span>{i.description}</span><span>{money(i.line_total)}</span></div>)}</div>}
                {['proposed', 'draft'].includes(p.status) && <Button size="sm" className="mt-3" onClick={() => { setDecideFor(p); setDecision({ decision: 'approved', approved_by_name: fullName(patient), notes: '' }); }}>مراجعة والموافقة</Button>}
              </div>
            ))}</div>
          )}
        </Card>}

        {tab === 'invoices' && <Card title="فواتيري">
          {invoices.isLoading ? <Spinner /> : !invList.length ? <Empty title="لا فواتير" /> : (
            <Table headers={['الفاتورة', 'الإجمالي', 'المدفوع', 'المتبقي', 'الحالة', '']}>
              {invList.map((i: any) => <tr key={i.id} className="text-xs"><td className="px-3 py-3 font-mono">{i.invoice_number}</td><td className="px-3 py-3">{money(i.total, i.currency)}</td><td className="px-3 py-3">{money(i.paid_total)}</td><td className="px-3 py-3">{money(i.balance_due)}</td><td className="px-3 py-3"><Badge>{label(i.status)}</Badge></td><td className="px-3 py-3"><ReceiptText size={14} className="text-slate-400" /></td></tr>)}
            </Table>
          )}
        </Card>}

        {tab === 'documents' && <Card title="مستنداتي">
          {documents.isLoading ? <Spinner /> : !docList.length ? <Empty title="لا مستندات متاحة" /> : (
            <div className="space-y-2">{docList.map((d: any) => <div key={d.id} className="flex items-center justify-between rounded-lg border border-slate-100 p-3 text-xs"><span className="flex items-center gap-2"><FileText size={15} className="text-slate-400" />{d.original_name || d.name}</span><button className="flex items-center gap-1 text-brand-700" onClick={() => window.open(`/api/v1/portal/files/${d.file_object_id || d.id}/download?token=${session.token}`, '_blank')}><Download size={13} /> تنزيل</button></div>)}</div>
          )}
        </Card>}

        <Modal open={requestOpen} onClose={() => setRequestOpen(false)} title="طلب موعد جديد" footer={<><Button variant="outline" onClick={() => setRequestOpen(false)}>إلغاء</Button><Button disabled={!form.doctor_user_id || !form.starts_at || request.isPending} onClick={() => request.mutate()}>إرسال الطلب</Button></>}>
          <div className="space-y-3">
            <Field label="الطبيب"><Select value={form.doctor_user_id} onChange={(e) => setForm({ ...form, doctor_user_id: e.target.value })}><option value="">اختر</option>{(doctors.data || []).map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}</Select></Field>
            <Field label="الخدمة"><Select value={form.service_id} onChange={(e) => setForm({ ...form, service_id: e.target.value })}><option value="">غير محدد</option>{(services.data || []).map((s: any) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
            <Field label="الوقت المفضل"><Input type="datetime-local" value={form.starts_at} onChange={(e) => setForm({ ...form, starts_at: e.target.value })} /></Field>
            <Field label="سبب الزيارة"><Textarea value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} /></Field>
          </div>
        </Modal>

        <Modal open={!!decideFor} onClose={() => setDecideFor(null)} title="قرار خطة العلاج" footer={<><Button variant="outline" onClick={() => setDecideFor(null)}>إلغاء</Button><Button variant={decision.decision === 'rejected' ? 'danger' : 'primary'} disabled={!decision.approved_by_name || decide.isPending} onClick={() => decide.mutate()}>{decision.decision === 'rejected' ? 'رفض الخطة' : 'الموافقة على الخطة'}</Button></>}>
          <div className="space-y-3">
            <Field label="القرار"><Select value={decision.decision} onChange={(e) => setDecision({ ...decision, decision: e.target.value })}><option value="approved">موافقة</option><option value="rejected">رفض</option></Select></Field>
            <Field label="الاسم"><Input value={decision.approved_by_name} onChange={(e) => setDecision({ ...decision, approved_by_name: e.target.value })} /></Field>
            <Field label="ملاحظات"><Textarea value={decision.notes} onChange={(e) => setDecision({ ...decision, notes: e.target.value })} /></Field>
          </div>
        </Modal>
      </main>
    </div>
  );
}
