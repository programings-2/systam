import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Building2, KeyRound, Plus, ShieldCheck, Stethoscope, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, cn } from '../components/ui';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { label, money } from '../lib/format';

export default function Settings() {
  const { tenant, can } = useAuth();
  const [tab, setTab] = useState<'general' | 'branches' | 'services' | 'rooms' | 'security'>('general');
  const [branchOpen, setBranchOpen] = useState(false);
  const [serviceOpen, setServiceOpen] = useState(false);
  const [roomOpen, setRoomOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [saved, setSaved] = useState(false);
  const [general, setGeneral] = useState<any>({ tax_rate: 0, invoice_due_days: 7, appointment_slot_minutes: 30, allow_double_booking: false, receipt_footer: '' });
  const [branchForm, setBranchForm] = useState<any>({ name: '', code: '', phone: '', address: '' });
  const [serviceForm, setServiceForm] = useState<any>({ code: '', name: '', category: '', default_duration_minutes: 30, default_price: 0 });
  const [roomForm, setRoomForm] = useState<any>({ name: '', chair_code: '' });
  const [mfaSetupData, setMfaSetupData] = useState<any>(null);
  const [mfaCode, setMfaCode] = useState('');
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
  const [disableForm, setDisableForm] = useState({ password: '', code: '' });
  const qc = useQueryClient();

  const branches = useQuery({ queryKey: ['branches'], queryFn: () => api<any>('/branches') });
  const services = useQuery({ queryKey: ['services'], queryFn: () => api<any>('/services') });
  const rooms = useQuery({ queryKey: ['rooms'], queryFn: () => api<any>('/rooms') });
  const mfa = useQuery({ queryKey: ['mfa'], queryFn: () => api<any>('/auth/mfa') });
  const sessions = useQuery({ queryKey: ['sessions'], queryFn: () => api<any>('/auth/sessions') });

  const branchList = branches.data?.data || branches.data || [];
  const serviceList = services.data?.data || services.data || [];
  const roomList = rooms.data?.data || rooms.data || [];

  const refresh = () => { qc.invalidateQueries({ queryKey: ['branches'] }); qc.invalidateQueries({ queryKey: ['services'] }); qc.invalidateQueries({ queryKey: ['rooms'] }); };
  const saveGeneral = useMutation({ mutationFn: () => api('/tenant/settings', { method: 'PATCH', body: { ...general, tax_rate: Number(general.tax_rate), invoice_due_days: Number(general.invoice_due_days), appointment_slot_minutes: Number(general.appointment_slot_minutes) } }), onSuccess: () => { setSaved(true); setTimeout(() => setSaved(false), 2500); }, onError: setError });
  const createBranch = useMutation({ mutationFn: () => api('/branches', { method: 'POST', body: branchForm }), onSuccess: () => { refresh(); setBranchOpen(false); }, onError: setError });
  const createService = useMutation({ mutationFn: () => api('/services', { method: 'POST', body: { ...serviceForm, default_duration_minutes: Number(serviceForm.default_duration_minutes), default_price: Number(serviceForm.default_price) } }), onSuccess: () => { refresh(); setServiceOpen(false); }, onError: setError });
  const createRoom = useMutation({ mutationFn: () => api('/rooms', { method: 'POST', body: { ...roomForm, branch_id: branchList[0]?.id } }), onSuccess: () => { refresh(); setRoomOpen(false); }, onError: setError });
  const setupMfa = useMutation({ mutationFn: () => api<any>('/auth/mfa/setup', { method: 'POST' }), onSuccess: (data) => setMfaSetupData(data), onError: setError });
  const enableMfa = useMutation({ mutationFn: () => api<any>('/auth/mfa/enable', { method: 'POST', body: { code: mfaCode } }), onSuccess: (data) => { setRecoveryCodes(data.recovery_codes || []); setMfaCode(''); setMfaSetupData(null); qc.invalidateQueries({ queryKey: ['mfa'] }); }, onError: setError });
  const disableMfa = useMutation({ mutationFn: () => api('/auth/mfa/disable', { method: 'POST', body: disableForm }), onSuccess: () => { setDisableForm({ password: '', code: '' }); qc.invalidateQueries({ queryKey: ['mfa'] }); }, onError: setError });
  const revokeSession = useMutation({ mutationFn: (id: string) => api(`/auth/sessions/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['sessions'] }), onError: setError });

  const tabs = [['general', 'الإعدادات العامة'], ['branches', 'الفروع'], ['services', 'الخدمات'], ['rooms', 'الغرف والكراسي'], ['security', 'الأمان والجلسات']] as const;

  return (
    <div className="space-y-4">
      <PageHeader title="إعدادات العيادة" subtitle={`${tenant?.name} — ${tenant?.currency} • ${tenant?.timezone}`} />
      {error ? <ErrorBox error={error} /> : null}
      {saved && <div className="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700">تم حفظ الإعدادات.</div>}
      <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
        {tabs.map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('whitespace-nowrap px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
      </div>

      {tab === 'general' && <Card title="الافتراضيات المالية والتشغيلية">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="نسبة الضريبة %"><Input type="number" min={0} max={100} value={general.tax_rate} onChange={(e) => setGeneral({ ...general, tax_rate: e.target.value })} /></Field>
          <Field label="أيام استحقاق الفاتورة"><Input type="number" min={0} max={365} value={general.invoice_due_days} onChange={(e) => setGeneral({ ...general, invoice_due_days: e.target.value })} /></Field>
          <Field label="مدة خانة الموعد (دقائق)"><Select value={general.appointment_slot_minutes} onChange={(e) => setGeneral({ ...general, appointment_slot_minutes: e.target.value })}>{[10, 15, 20, 30, 45, 60].map((n) => <option key={n} value={n}>{n}</option>)}</Select></Field>
          <label className="flex items-end gap-2 pb-2 text-xs text-slate-600"><input type="checkbox" checked={general.allow_double_booking} onChange={(e) => setGeneral({ ...general, allow_double_booking: e.target.checked })} /> السماح بالحجز المزدوج مع تسجيل السبب</label>
          <Field label="تذييل الإيصال" className="sm:col-span-2"><Input value={general.receipt_footer} onChange={(e) => setGeneral({ ...general, receipt_footer: e.target.value })} /></Field>
        </div>
        <div className="mt-4"><Button disabled={!can('tenant.settings.update') || saveGeneral.isPending} onClick={() => saveGeneral.mutate()}>حفظ الإعدادات</Button></div>
      </Card>}

      {tab === 'branches' && <Card action={can('branches.create') && <Button size="sm" onClick={() => setBranchOpen(true)}><Plus size={14} /> فرع</Button>}>
        {branches.isLoading ? <Spinner /> : !branchList.length ? <Empty title="لا فروع" /> : (
          <Table headers={['الفرع', 'الكود', 'الهاتف', 'العنوان', 'الحالة']}>
            {branchList.map((b: any) => <tr key={b.id} className="text-xs"><td className="px-3 py-3 font-semibold">{b.name} {b.is_primary && <Badge tone="teal">رئيسي</Badge>}</td><td className="px-3 py-3 font-mono">{b.code}</td><td className="px-3 py-3" dir="ltr">{b.phone || '—'}</td><td className="px-3 py-3">{b.address || '—'}</td><td className="px-3 py-3"><Badge tone={b.status === 'active' ? 'green' : 'rose'}>{label(b.status)}</Badge></td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'services' && <Card action={can('services.manage') && <Button size="sm" onClick={() => setServiceOpen(true)}><Plus size={14} /> خدمة</Button>}>
        {services.isLoading ? <Spinner /> : !serviceList.length ? <Empty title="لا خدمات" /> : (
          <Table headers={['الكود', 'الخدمة', 'التصنيف', 'المدة', 'السعر', 'الحالة']}>
            {serviceList.map((s: any) => <tr key={s.id} className="text-xs"><td className="px-3 py-3 font-mono">{s.code}</td><td className="px-3 py-3">{s.name}</td><td className="px-3 py-3">{s.category || '—'}</td><td className="px-3 py-3">{s.default_duration_minutes} د</td><td className="px-3 py-3">{money(s.default_price)}</td><td className="px-3 py-3"><Badge tone={s.is_active ? 'green' : 'slate'}>{s.is_active ? 'نشطة' : 'متوقفة'}</Badge></td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'rooms' && <Card action={can('branches.update') && <Button size="sm" onClick={() => setRoomOpen(true)}><Plus size={14} /> غرفة</Button>}>
        {rooms.isLoading ? <Spinner /> : !roomList.length ? <Empty title="لا غرف" /> : (
          <Table headers={['الغرفة', 'الكرسي', 'الفرع', 'الحالة']}>
            {roomList.map((r: any) => <tr key={r.id} className="text-xs"><td className="px-3 py-3">{r.name}</td><td className="px-3 py-3">{r.chair_code || '—'}</td><td className="px-3 py-3">{r.branch?.name || '—'}</td><td className="px-3 py-3"><Badge tone="green">{label(r.status)}</Badge></td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'security' && <div className="grid gap-4 lg:grid-cols-2">
        <Card title="المصادقة الثنائية (TOTP)">
          <div className="flex items-start gap-3">
            <span className="rounded-xl bg-brand-50 p-2 text-brand-700"><ShieldCheck size={20} /></span>
            <div className="flex-1">
              <p className="text-sm font-semibold text-slate-800">{mfa.data?.enabled ? 'مفعلة' : 'غير مفعلة'}</p>
              <p className="mt-1 text-xs leading-6 text-slate-500">احمِ حسابك برمز متغير كل 30 ثانية من تطبيق المصادقة. تُحفظ رموز الاسترداد مشفرة.</p>
              {mfa.data?.enabled ? <p className="mt-2 text-[11px] text-slate-400">رموز استرداد متبقية: {mfa.data.recovery_codes_remaining}</p> : null}
            </div>
          </div>
          {!mfa.data?.enabled && !mfaSetupData && <Button className="mt-4" variant="outline" onClick={() => setupMfa.mutate()} disabled={setupMfa.isPending}><KeyRound size={15} /> بدء الإعداد</Button>}
          {mfaSetupData && <div className="mt-4 space-y-3 rounded-xl bg-slate-50 p-4">
            <p className="text-xs text-slate-600">أضف الحساب يدوياً باستخدام هذا المفتاح:</p>
            <code className="block break-all rounded-lg bg-white p-2 text-center text-sm font-bold tracking-wider" dir="ltr">{mfaSetupData.secret}</code>
            <a className="block break-all text-[10px] text-brand-700" dir="ltr" href={mfaSetupData.otpauth_url}>{mfaSetupData.otpauth_url}</a>
            <Field label="رمز التحقق"><Input inputMode="numeric" maxLength={6} value={mfaCode} onChange={(e) => setMfaCode(e.target.value)} placeholder="123456" /></Field>
            <Button disabled={mfaCode.length !== 6 || enableMfa.isPending} onClick={() => enableMfa.mutate()}>تفعيل</Button>
          </div>}
          {recoveryCodes.length > 0 && <div className="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p className="text-xs font-semibold text-amber-800">احفظ رموز الاسترداد الآن — لن تُعرض مرة أخرى</p>
            <div className="mt-2 grid grid-cols-2 gap-1 font-mono text-[11px]" dir="ltr">{recoveryCodes.map((c) => <span key={c}>{c}</span>)}</div>
          </div>}
          {mfa.data?.enabled && <div className="mt-4 space-y-2 border-t border-slate-100 pt-4">
            <p className="text-xs font-semibold text-slate-600">تعطيل المصادقة</p>
            <Input type="password" placeholder="كلمة المرور الحالية" value={disableForm.password} onChange={(e) => setDisableForm({ ...disableForm, password: e.target.value })} />
            <Input placeholder="رمز TOTP أو رمز استرداد" value={disableForm.code} onChange={(e) => setDisableForm({ ...disableForm, code: e.target.value })} />
            <Button variant="danger" disabled={!disableForm.password || !disableForm.code || disableMfa.isPending} onClick={() => disableMfa.mutate()}>تعطيل</Button>
          </div>}
        </Card>
        <Card title="الأجهزة والجلسات">
          {sessions.isLoading ? <Spinner /> : !(sessions.data || []).length ? <Empty title="لا جلسات" /> : <div className="space-y-2">{(sessions.data || []).map((s: any) => <div key={s.id} className="flex items-center justify-between gap-2 rounded-xl border border-slate-100 p-3 text-xs">
            <div className="min-w-0"><p className="truncate font-medium text-slate-700">{s.user_agent || 'جهاز غير معروف'} {s.is_current && <Badge tone="green">الحالية</Badge>}</p><p className="mt-0.5 text-[10px] text-slate-400" dir="ltr">{s.ip_address} • {new Date(s.created_at).toLocaleString('ar')}</p></div>
            {!s.is_current && !s.revoked_at && <Button size="sm" variant="ghost" onClick={() => revokeSession.mutate(s.id)}><Trash2 size={13} /> إنهاء</Button>}
          </div>)}</div>}
        </Card>
      </div>}

      <Modal open={branchOpen} onClose={() => setBranchOpen(false)} title="فرع جديد" footer={<><Button variant="outline" onClick={() => setBranchOpen(false)}>إلغاء</Button><Button disabled={!branchForm.name || !branchForm.code || createBranch.isPending} onClick={() => createBranch.mutate()}>حفظ</Button></>}>
        <div className="space-y-3"><Field label="الاسم"><Input value={branchForm.name} onChange={(e) => setBranchForm({ ...branchForm, name: e.target.value })} /></Field><Field label="الكود"><Input value={branchForm.code} onChange={(e) => setBranchForm({ ...branchForm, code: e.target.value })} /></Field><Field label="الهاتف"><Input value={branchForm.phone} onChange={(e) => setBranchForm({ ...branchForm, phone: e.target.value })} /></Field><Field label="العنوان"><Input value={branchForm.address} onChange={(e) => setBranchForm({ ...branchForm, address: e.target.value })} /></Field></div>
      </Modal>
      <Modal open={serviceOpen} onClose={() => setServiceOpen(false)} title="خدمة جديدة" footer={<><Button variant="outline" onClick={() => setServiceOpen(false)}>إلغاء</Button><Button disabled={!serviceForm.code || !serviceForm.name || createService.isPending} onClick={() => createService.mutate()}>حفظ</Button></>}>
        <div className="space-y-3"><div className="grid gap-3 sm:grid-cols-2"><Field label="الكود"><Input value={serviceForm.code} onChange={(e) => setServiceForm({ ...serviceForm, code: e.target.value })} /></Field><Field label="الاسم"><Input value={serviceForm.name} onChange={(e) => setServiceForm({ ...serviceForm, name: e.target.value })} /></Field><Field label="التصنيف"><Input value={serviceForm.category} onChange={(e) => setServiceForm({ ...serviceForm, category: e.target.value })} /></Field><Field label="المدة (د)"><Input type="number" min={5} max={480} value={serviceForm.default_duration_minutes} onChange={(e) => setServiceForm({ ...serviceForm, default_duration_minutes: e.target.value })} /></Field><Field label="السعر"><Input type="number" min={0} value={serviceForm.default_price} onChange={(e) => setServiceForm({ ...serviceForm, default_price: e.target.value })} /></Field></div></div>
      </Modal>
      <Modal open={roomOpen} onClose={() => setRoomOpen(false)} title="غرفة جديدة" footer={<><Button variant="outline" onClick={() => setRoomOpen(false)}>إلغاء</Button><Button disabled={!roomForm.name || createRoom.isPending} onClick={() => createRoom.mutate()}>حفظ</Button></>}>
        <div className="space-y-3"><Field label="اسم الغرفة"><Input value={roomForm.name} onChange={(e) => setRoomForm({ ...roomForm, name: e.target.value })} /></Field><Field label="كود الكرسي"><Input value={roomForm.chair_code} onChange={(e) => setRoomForm({ ...roomForm, chair_code: e.target.value })} /></Field><p className="text-[11px] text-slate-400">ستُضاف إلى الفرع: {branchList[0]?.name}</p></div>
      </Modal>
    </div>
  );
}
