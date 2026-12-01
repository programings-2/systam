import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarDays, CheckCircle2, Clock3, ListPlus, PlayCircle, Plus, XCircle } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea } from '../components/ui';
import { api, apiList } from '../lib/api';
import { dateOnly, dateTime, fullName, label, toLocalInput } from '../lib/format';
import { useAuth } from '../lib/auth';

export default function Appointments() {
  const { branch } = useAuth();
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10));
  const [status, setStatus] = useState('');
  const [createOpen, setCreateOpen] = useState(params.get('new') === '1');
  const [selected, setSelected] = useState<any>(null);
  const [error, setError] = useState<unknown>(null);
  const [cancelReason, setCancelReason] = useState('');
  const [showCancel, setShowCancel] = useState(false);
  const [waitlistOpen, setWaitlistOpen] = useState(false);
  const [waitlistForm, setWaitlistForm] = useState<any>({ patient_id: '', preferred_doctor_id: '', preferred_date: '', notes: '' });

  const initialStart = useMemo(() => {
    const d = new Date(); d.setDate(d.getDate() + 1); d.setHours(10, 0, 0, 0);
    return toLocalInput(d);
  }, []);
  const [form, setForm] = useState<any>({ patient_id: params.get('patient') || '', doctor_user_id: '', service_id: '', branch_id: '', starts_at: initialStart, duration_minutes: 30, reason: '' });

  const { data: lookups } = useQuery({
    queryKey: ['appointment-lookups'],
    queryFn: async () => {
      const [doctors, services, patients, rooms] = await Promise.all([
        api<any>('/doctors'), api<any>('/services'), apiList<any>('/patients', { query: { per_page: 100 } }), api<any>('/rooms'),
      ]);
      return { doctors: doctors.data || doctors, services: services.data || services, patients: patients.items, rooms: rooms.data || rooms };
    },
  });

  const { data, isLoading, error: listError } = useQuery({
    queryKey: ['appointments', date, status],
    queryFn: () => apiList<any>('/appointments', { query: { date, status: status || undefined, paginate: 1, per_page: 100 } }),
  });

  useEffect(() => {
    if (params.get('new') === '1') setCreateOpen(true);
    const openId = params.get('open');
    if (openId && data?.items) {
      const found = data.items.find((a: any) => a.id === openId);
      if (found) setSelected(found);
    }
  }, [params, data]);

  useEffect(() => {
    if (!form.branch_id && data?.items?.[0]?.branch_id) setForm((f: any) => ({ ...f, branch_id: data.items[0].branch_id }));
  }, [data]);

  const create = useMutation({
    mutationFn: (payload: any) => api<any>('/appointments', { method: 'POST', body: payload }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['appointments'] }); setCreateOpen(false); setParams({}); },
    onError: setError,
  });

  const waitlist = useQuery({ queryKey: ['waitlist'], queryFn: () => api<any>('/waitlist') });
  const addWaitlist = useMutation({ mutationFn: () => api('/waitlist', { method: 'POST', body: { ...waitlistForm, branch_id: branch?.id, preferred_doctor_id: waitlistForm.preferred_doctor_id || null, preferred_date: waitlistForm.preferred_date || null } }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['waitlist'] }); setWaitlistOpen(false); }, onError: setError });
  const updateWaitlist = useMutation({ mutationFn: ({ id, status }: { id: string; status: string }) => api(`/waitlist/${id}`, { method: 'PATCH', body: { status } }), onSuccess: () => qc.invalidateQueries({ queryKey: ['waitlist'] }), onError: setError });

  const action = useMutation({
    mutationFn: ({ id, verb, body }: { id: string; verb: string; body?: any }) => api<any>(`/appointments/${id}/${verb}`, { method: 'POST', body }),
    onSuccess: (res, vars) => {
      qc.invalidateQueries({ queryKey: ['appointments'] });
      setShowCancel(false);
      if (vars.verb === 'start' && res?.id) navigate(`/visits/${res.id}`);
      else setSelected(null);
    },
    onError: setError,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault(); setError(null);
    create.mutate({ ...form, service_id: form.service_id || null, branch_id: form.branch_id || branch?.id || data?.items?.[0]?.branch_id, reason: form.reason || null });
  };

  const doctors = lookups?.doctors || [];
  const services = lookups?.services || [];
  const patients = lookups?.patients || [];

  const statusTone = (s: string) => s === 'checked_in' ? 'amber' : s === 'in_progress' ? 'blue' : s === 'completed' ? 'green' : s === 'cancelled' || s === 'no_show' ? 'rose' : 'teal';

  return (
    <div>
      <PageHeader title="المواعيد" subtitle="تقويم يومي، استقبال، وقائمة الانتظار"
        action={<Button onClick={() => { setError(null); setCreateOpen(true); }}><Plus size={16} /> حجز موعد</Button>} />
      <Card>
        <div className="mb-4 flex flex-wrap items-end gap-2">
          <Field label="التاريخ"><Input type="date" value={date} onChange={(e) => setDate(e.target.value)} /></Field>
          <Field label="الحالة"><Select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">الكل</option><option value="booked">محجوز</option><option value="confirmed">مؤكد</option>
            <option value="checked_in">بانتظار الكشف</option><option value="in_progress">قيد الكشف</option>
            <option value="completed">مكتمل</option><option value="cancelled">ملغي</option><option value="no_show">لم يحضر</option>
          </Select></Field>
          <Badge tone="teal">{data?.items?.length || 0} موعد</Badge>
        </div>
        {listError && <ErrorBox error={listError} />}
        {isLoading ? <Spinner /> : !data?.items.length ? <Empty title="لا مواعيد في هذا اليوم" hint="غيّر التاريخ أو احجز موعداً جديداً." /> : (
          <Table headers={['الوقت', 'المريض', 'الطبيب', 'الخدمة', 'الحالة', 'إجراءات']}>
            {data.items.map((a: any) => (
              <tr key={a.id} className="text-xs">
                <td className="px-3 py-3"><div className="flex items-center gap-1 font-semibold text-slate-700"><Clock3 size={13} />{new Date(a.starts_at).toLocaleTimeString('ar-YE', { hour: '2-digit', minute: '2-digit' })}</div></td>
                <td className="px-3 py-3">{a.patient ? fullName(a.patient) : '—'}<p className="text-[10px] text-slate-400">{a.patient?.medical_record_no}</p></td>
                <td className="px-3 py-3 text-slate-500">{a.doctor?.name || '—'}</td>
                <td className="px-3 py-3 text-slate-500">{a.service?.name || '—'}</td>
                <td className="px-3 py-3"><Badge tone={statusTone(a.status) as any}>{label(a.status)}</Badge></td>
                <td className="px-3 py-3"><div className="flex flex-wrap gap-1">
                  {a.status === 'booked' && <Button size="sm" variant="outline" onClick={() => action.mutate({ id: a.id, verb: 'confirm' })}>تأكيد</Button>}
                  {['booked', 'confirmed'].includes(a.status) && <Button size="sm" variant="outline" onClick={() => action.mutate({ id: a.id, verb: 'check-in' })}>وصول</Button>}
                  {['checked_in', 'confirmed', 'booked'].includes(a.status) && <Button size="sm" onClick={() => action.mutate({ id: a.id, verb: 'start' })}><PlayCircle size={13} /> بدء</Button>}
                  {!['completed', 'cancelled'].includes(a.status) && <Button size="sm" variant="ghost" className="text-rose-600" onClick={() => { setSelected(a); setShowCancel(true); }}>إلغاء</Button>}
                </div></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <div className="mt-4">
        <Card title={`قائمة الانتظار (${(waitlist.data || []).length})`} action={<Button size="sm" variant="outline" onClick={() => { setError(null); setWaitlistOpen(true); }}><ListPlus size={14} /> إضافة للقائمة</Button>}>
          {waitlist.isLoading ? <Spinner /> : !(waitlist.data || []).length ? <Empty title="قائمة الانتظار فارغة" hint="أضف المرضى المنتظرين لموعد أقرب." /> : (
            <Table headers={['المريض', 'الطبيب المفضل', 'التاريخ المفضل', 'ملاحظات', 'الحالة']}>
              {(waitlist.data || []).map((w: any) => <tr key={w.id} className="text-xs"><td className="px-3 py-3 font-semibold">{w.patient ? fullName(w.patient) : '—'}<p className="text-[10px] text-slate-400" dir="ltr">{w.patient?.phone}</p></td><td className="px-3 py-3">{w.preferred_doctor?.name || '—'}</td><td className="px-3 py-3">{w.preferred_date ? dateOnly(w.preferred_date) : '—'}</td><td className="px-3 py-3 max-w-48 truncate">{w.notes || '—'}</td><td className="px-3 py-3"><Select className="!w-32 !py-1 !text-[11px]" value={w.status} onChange={(e) => updateWaitlist.mutate({ id: w.id, status: e.target.value })}><option value="waiting">منتظر</option><option value="contacted">تم التواصل</option><option value="scheduled">تم الحجز</option><option value="cancelled">ملغي</option></Select></td></tr>)}
            </Table>
          )}
        </Card>
      </div>

      <Modal open={createOpen} onClose={() => { setCreateOpen(false); setParams({}); }} title="حجز موعد جديد" wide
        footer={<><Button variant="outline" onClick={() => { setCreateOpen(false); setParams({}); }}>إلغاء</Button><Button form="appointment-form" disabled={create.isPending}>{create.isPending ? 'جارٍ الحجز...' : 'حجز الموعد'}</Button></>}>
        <form id="appointment-form" onSubmit={submit} className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المريض">
            <Select required value={form.patient_id} onChange={(e) => setForm({ ...form, patient_id: e.target.value })}>
              <option value="">اختر المريض</option>
              {patients.map((p: any) => <option key={p.id} value={p.id}>{fullName(p)} — {p.medical_record_no}</option>)}
            </Select>
          </Field>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="الطبيب"><Select required value={form.doctor_user_id} onChange={(e) => setForm({ ...form, doctor_user_id: e.target.value })}>
              <option value="">اختر الطبيب</option>{doctors.map((d: any) => <option key={d.user_id} value={d.user_id}>{d.name}</option>)}
            </Select></Field>
            <Field label="الخدمة"><Select value={form.service_id} onChange={(e) => { const s = services.find((x: any) => x.id === e.target.value); setForm({ ...form, service_id: e.target.value, duration_minutes: s?.default_duration_minutes || 30 }); }}>
              <option value="">بدون خدمة</option>{services.filter((s: any) => s.is_active).map((s: any) => <option key={s.id} value={s.id}>{s.name} ({s.default_duration_minutes} د)</option>)}
            </Select></Field>
            <Field label="وقت البداية"><Input type="datetime-local" required value={form.starts_at} onChange={(e) => setForm({ ...form, starts_at: e.target.value })} /></Field>
            <Field label="المدة (دقائق)"><Input type="number" min={5} max={480} value={form.duration_minutes} onChange={(e) => setForm({ ...form, duration_minutes: Number(e.target.value) })} /></Field>
          </div>
          <Field label="سبب الزيارة"><Textarea value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} /></Field>
        </form>
      </Modal>

      <Modal open={!!selected && !showCancel} onClose={() => setSelected(null)} title="تفاصيل الموعد"
        footer={<Button variant="outline" onClick={() => setSelected(null)}>إغلاق</Button>}>
        {selected && (
          <div className="space-y-3 text-sm">
            <div className="flex justify-between"><span className="text-slate-400">المريض</span><span className="font-medium">{fullName(selected.patient)}</span></div>
            <div className="flex justify-between"><span className="text-slate-400">الوقت</span><span>{dateTime(selected.starts_at)}</span></div>
            <div className="flex justify-between"><span className="text-slate-400">الحالة</span><Badge tone={statusTone(selected.status) as any}>{label(selected.status)}</Badge></div>
            <div className="flex justify-between"><span className="text-slate-400">السبب</span><span>{selected.reason || '—'}</span></div>
            <div className="flex flex-wrap gap-2 pt-2">
              {['booked', 'confirmed'].includes(selected.status) && <Button size="sm" variant="outline" onClick={() => action.mutate({ id: selected.id, verb: 'check-in' })}><CheckCircle2 size={14} /> تسجيل وصول</Button>}
              {['booked', 'confirmed', 'checked_in'].includes(selected.status) && <Button size="sm" onClick={() => action.mutate({ id: selected.id, verb: 'start' })}><PlayCircle size={14} /> بدء الكشف</Button>}
            </div>
          </div>
        )}
      </Modal>

      <Modal open={showCancel} onClose={() => setShowCancel(false)} title="إلغاء الموعد"
        footer={<><Button variant="outline" onClick={() => setShowCancel(false)}>رجوع</Button><Button variant="danger" disabled={!cancelReason || action.isPending} onClick={() => selected && action.mutate({ id: selected.id, verb: 'cancel', body: { reason: cancelReason } })}>تأكيد الإلغاء</Button></>}>
        <Field label="سبب الإلغاء"><Textarea value={cancelReason} onChange={(e) => setCancelReason(e.target.value)} /></Field>
      </Modal>

      <Modal open={waitlistOpen} onClose={() => setWaitlistOpen(false)} title="إضافة إلى قائمة الانتظار" footer={<><Button variant="outline" onClick={() => setWaitlistOpen(false)}>إلغاء</Button><Button disabled={!waitlistForm.patient_id || addWaitlist.isPending} onClick={() => addWaitlist.mutate()}>حفظ</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المريض"><Select value={waitlistForm.patient_id} onChange={(e) => setWaitlistForm({ ...waitlistForm, patient_id: e.target.value })}><option value="">اختر</option>{patients.map((p: any) => <option key={p.id} value={p.id}>{fullName(p)} — {p.medical_record_no}</option>)}</Select></Field>
          <Field label="الطبيب المفضل"><Select value={waitlistForm.preferred_doctor_id} onChange={(e) => setWaitlistForm({ ...waitlistForm, preferred_doctor_id: e.target.value })}><option value="">أي طبيب</option>{doctors.map((d: any) => <option key={d.user_id} value={d.user_id}>{d.name}</option>)}</Select></Field>
          <Field label="التاريخ المفضل"><Input type="date" value={waitlistForm.preferred_date} onChange={(e) => setWaitlistForm({ ...waitlistForm, preferred_date: e.target.value })} /></Field>
          <Field label="ملاحظات"><Textarea value={waitlistForm.notes} onChange={(e) => setWaitlistForm({ ...waitlistForm, notes: e.target.value })} /></Field>
        </div>
      </Modal>
    </div>
  );
}
