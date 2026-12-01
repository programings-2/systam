import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, CalendarPlus, Download, FileText, Plus, ReceiptText, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import Odontogram from '../components/Odontogram';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea, cn } from '../components/ui';
import { api, downloadFile } from '../lib/api';
import { dateOnly, dateTime, fullName, label, money, statusLabels } from '../lib/format';

const tabs = [
  ['odontogram', 'مخطط الأسنان'], ['overview', 'نظرة عامة'], ['medical', 'التاريخ الطبي'], ['visits', 'الزيارات'],
  ['billing', 'الفواتير'], ['files', 'المستندات'], ['consents', 'الموافقات'],
];

export default function PatientDetail() {
  const { id = '' } = useParams();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [tab, setTab] = useState('odontogram');
  const [error, setError] = useState<unknown>(null);
  const [modal, setModal] = useState<null | 'history' | 'allergy' | 'medication' | 'consent'>(null);
  const [form, setForm] = useState<any>({});
  const fileRef = useRef<HTMLInputElement>(null);

  const { data, isLoading, error: loadError } = useQuery({ queryKey: ['patient', id], queryFn: () => api<any>(`/patients/${id}`) });
  const patient = data?.patient;
  const statement = data?.statement || data?.summary || {
    invoiced: (data?.invoices || []).reduce((sum: number, i: any) => sum + Number(i.total || 0), 0),
    balance: (data?.invoices || []).filter((i: any) => i.status !== 'voided').reduce((sum: number, i: any) => sum + Number(i.balance_due || 0), 0),
  };

  const refresh = () => qc.invalidateQueries({ queryKey: ['patient', id] });

  const mutation = useMutation({
    mutationFn: ({ path, body }: { path: string; body?: any }) => api(path, { method: 'POST', body }),
    onSuccess: () => { refresh(); setModal(null); setForm({}); },
    onError: setError,
  });

  const upload = useMutation({
    mutationFn: (fd: FormData) => api(`/patients/${id}/files`, { method: 'POST', body: fd }),
    onSuccess: () => { refresh(); if (fileRef.current) fileRef.current.value = ''; },
    onError: setError,
  });

  const archive = useMutation({
    mutationFn: () => api(`/patients/${id}/archive`, { method: 'POST' }),
    onSuccess: () => { refresh(); },
    onError: setError,
  });

  if (isLoading) return <Spinner />;
  if (loadError) return <ErrorBox error={loadError} />;

  const submitModal = (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    if (modal === 'history') mutation.mutate({ path: `/patients/${id}/medical-history`, body: form });
    if (modal === 'allergy') mutation.mutate({ path: `/patients/${id}/allergies`, body: form });
    if (modal === 'medication') mutation.mutate({ path: `/patients/${id}/medications`, body: form });
    if (modal === 'consent') mutation.mutate({ path: `/patients/${id}/consents`, body: { ...form, version: form.version || '1.0' } });
  };

  const exportJson = async () => {
    const payload = await api<any>(`/patients/${id}/export`);
    const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${patient?.medical_record_no || 'patient'}.json`;
    a.click();
  };

  return (
    <div className="space-y-5">
      <button onClick={() => navigate('/patients')} className="flex items-center gap-1 text-xs text-slate-500 hover:text-slate-700"><ArrowRight size={14} /> عودة للمرضى</button>
      <PageHeader title={fullName(patient)} subtitle={`${patient?.medical_record_no} • ${patient?.phone || 'بدون هاتف'}`}
        action={
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" size="sm" onClick={() => navigate(`/appointments?new=1&patient=${id}`)}><CalendarPlus size={15} /> موعد</Button>
            <Button variant="outline" size="sm" onClick={() => navigate(`/billing?new=1&patient=${id}`)}><ReceiptText size={15} /> فاتورة</Button>
            <Button variant="outline" size="sm" onClick={exportJson}><Download size={15} /> تصدير</Button>
            {patient?.status === 'active' && <Button variant="ghost" size="sm" className="text-rose-600" onClick={() => archive.mutate()}><Trash2 size={15} /> أرشفة</Button>}
          </div>
        } />
      {error ? <ErrorBox error={error} /> : null}

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card><p className="text-[11px] text-slate-400">الحالة</p><div className="mt-1"><Badge tone={patient?.status === 'active' ? 'green' : 'slate'}>{label(patient?.status)}</Badge></div></Card>
        <Card><p className="text-[11px] text-slate-400">الجنس / الميلاد</p><p className="mt-1 text-sm font-semibold">{patient?.sex === 'female' ? 'أنثى' : patient?.sex === 'male' ? 'ذكر' : '—'} • {dateOnly(patient?.date_of_birth)}</p></Card>
        <Card><p className="text-[11px] text-slate-400">إجمالي الفواتير</p><p className="mt-1 text-sm font-semibold">{money(statement?.invoiced ?? 0, patient?.currency || 'YER')}</p></Card>
        <Card><p className="text-[11px] text-slate-400">الرصيد المستحق</p><p className={cn('mt-1 text-sm font-semibold', Number(statement?.balance) > 0 ? 'text-rose-600' : 'text-emerald-600')}>{money(statement?.balance ?? 0, patient?.currency || 'YER')}</p></Card>
      </div>

      <div className="flex gap-1 overflow-x-auto border-b border-slate-200 pb-1">
        {tabs.map(([key, text]) => (
          <button key={key} onClick={() => setTab(key)} className={cn('whitespace-nowrap rounded-t-lg px-4 py-2 text-xs font-medium', tab === key ? 'bg-white text-brand-800 shadow-sm' : 'text-slate-500 hover:bg-white/60')}>{text}</button>
        ))}
      </div>

      {tab === 'overview' && (
        <div className="grid gap-4 lg:grid-cols-2">
          <Card title="بيانات الاتصال">
            <dl className="space-y-2 text-xs">
              {[['الهاتف', patient?.phone], ['البريد', patient?.email], ['العنوان', patient?.address], ['جهة اتصال طارئة', patient?.emergency_contact?.name], ['هاتف الطارئة', patient?.emergency_contact?.phone]].map(([k, v]) => (
                <div key={k as string} className="flex justify-between gap-4 border-b border-slate-50 pb-1"><dt className="text-slate-400">{k}</dt><dd className="font-medium text-slate-700">{v || '—'}</dd></div>
              ))}
            </dl>
          </Card>
          <Card title="أحدث المواعيد">
            {!data?.appointments?.length ? <Empty title="لا مواعيد" /> : (
              <div className="space-y-2">
                {data.appointments.slice(0, 5).map((a: any) => (
                  <div key={a.id} className="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2 text-xs">
                    <span>{dateTime(a.starts_at)}</span><Badge tone="teal">{label(a.status)}</Badge>
                  </div>
                ))}
              </div>
            )}
          </Card>
        </div>
      )}

      {tab === 'medical' && (
        <div className="grid gap-4 lg:grid-cols-3">
          <Card title="التاريخ المرضي" action={<Button size="sm" variant="ghost" onClick={() => { setError(null); setModal('history'); }}><Plus size={14} /></Button>}>
            {!data?.medical_history?.length ? <Empty title="لا يوجد تاريخ مسجل" /> : data.medical_history.map((h: any) => (
              <div key={h.id} className="border-b border-slate-50 py-2 text-xs"><p className="font-medium">{h.condition_name}</p><p className="text-slate-400">{h.details || ''}</p></div>
            ))}
          </Card>
          <Card title="الحساسية" action={<Button size="sm" variant="ghost" onClick={() => { setError(null); setModal('allergy'); }}><Plus size={14} /></Button>}>
            {!data?.allergies?.length ? <Empty title="لا حساسية مسجلة" /> : data.allergies.map((a: any) => (
              <div key={a.id} className="border-b border-slate-50 py-2 text-xs"><p className="font-medium">{a.substance}</p><p className="text-slate-400">{a.reaction || ''} • {label(a.severity)}</p></div>
            ))}
          </Card>
          <Card title="الأدوية" action={<Button size="sm" variant="ghost" onClick={() => { setError(null); setModal('medication'); }}><Plus size={14} /></Button>}>
            {!data?.medications?.length ? <Empty title="لا أدوية" /> : data.medications.map((m: any) => (
              <div key={m.id} className="border-b border-slate-50 py-2 text-xs"><p className="font-medium">{m.medication_name}</p><p className="text-slate-400">{m.dose || ''}</p></div>
            ))}
          </Card>
        </div>
      )}

      {tab === 'visits' && (
        <Card>
          {!data?.visits?.length ? <Empty title="لا زيارات مسجلة" hint="تبدأ الزيارة من موعد مؤكد." /> : (
            <Table headers={['رقم الزيارة', 'التاريخ', 'الشكوى', 'الحالة', '']}>
              {data.visits.map((v: any) => (
                <tr key={v.id} className="text-xs">
                  <td className="px-3 py-3 font-mono">{v.visit_number}</td>
                  <td className="px-3 py-3">{dateTime(v.started_at || v.created_at)}</td>
                  <td className="px-3 py-3">{v.chief_complaint || '—'}</td>
                  <td className="px-3 py-3"><Badge>{label(v.status)}</Badge></td>
                  <td className="px-3 py-3"><Link to={`/visits/${v.id}`} className="text-brand-700">فتح</Link></td>
                </tr>
              ))}
            </Table>
          )}
        </Card>
      )}

      {tab === 'odontogram' && <Odontogram patientId={id} />}

      {tab === 'billing' && (
        <Card title="فواتير المريض" action={<Button size="sm" onClick={() => navigate(`/billing?new=1&patient=${id}`)}><Plus size={14} /> فاتورة</Button>}>
          {!data?.invoices?.length ? <Empty title="لا فواتير" /> : (
            <Table headers={['الرقم', 'الإجمالي', 'المدفوع', 'المتبقي', 'الحالة', '']}>
              {data.invoices.map((inv: any) => (
                <tr key={inv.id} className="text-xs">
                  <td className="px-3 py-3 font-mono">{inv.invoice_number}</td>
                  <td className="px-3 py-3">{money(inv.total)}</td><td className="px-3 py-3">{money(inv.paid_total)}</td>
                  <td className="px-3 py-3">{money(inv.balance_due)}</td><td className="px-3 py-3"><Badge>{label(inv.status)}</Badge></td>
                  <td className="px-3 py-3"><button className="text-brand-700" onClick={() => downloadFile(`/invoices/${inv.id}/pdf`, `${inv.invoice_number}.pdf`)}>PDF</button></td>
                </tr>
              ))}
            </Table>
          )}
        </Card>
      )}

      {tab === 'files' && (
        <Card title="المستندات" action={
          <div className="flex items-center gap-2">
            <input ref={fileRef} type="file" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (!f) return; const fd = new FormData(); fd.append('file', f); fd.append('category', 'general'); fd.append('visible_to_patient', '0'); upload.mutate(fd); }} />
            <Button size="sm" variant="outline" onClick={() => fileRef.current?.click()}><Upload size={14} /> رفع ملف</Button>
          </div>
        }>
          {!data?.files?.length ? <Empty title="لا مستندات" hint="ارفع صور أشعة أو تقارير أو موافقات." /> : (
            <div className="space-y-2">
              {data.files.map((f: any) => (
                <div key={f.id} className="flex items-center justify-between rounded-lg border border-slate-100 p-3 text-xs">
                  <div className="flex items-center gap-2"><FileText size={16} className="text-slate-400" /><div><p className="font-medium">{f.original_name || f.file_object?.original_name}</p><p className="text-slate-400">{f.category} • {dateOnly(f.created_at)}</p></div></div>
                  <button className="text-brand-700" onClick={() => downloadFile(`/files/${f.file_object_id || f.file_object?.id}/download`, f.original_name || 'file')}>تنزيل</button>
                </div>
              ))}
            </div>
          )}
        </Card>
      )}

      {tab === 'consents' && (
        <Card title="الموافقات" action={<Button size="sm" onClick={() => { setError(null); setModal('consent'); }}><Plus size={14} /> موافقة</Button>}>
          {!data?.consents?.length ? <Empty title="لا موافقات" /> : (
            <Table headers={['النوع', 'الإصدار', 'الموقع', 'التاريخ']}>
              {data.consents.map((c: any) => <tr key={c.id} className="text-xs"><td className="px-3 py-3">{c.consent_type}</td><td className="px-3 py-3">{c.version}</td><td className="px-3 py-3">{c.signed_by_name}</td><td className="px-3 py-3">{dateTime(c.signed_at)}</td></tr>)}
            </Table>
          )}
        </Card>
      )}

      <Modal open={!!modal} onClose={() => setModal(null)} title={modal === 'history' ? 'إضافة تاريخ مرضي' : modal === 'allergy' ? 'إضافة حساسية' : modal === 'medication' ? 'إضافة دواء' : 'تسجيل موافقة'}
        footer={<><Button variant="outline" onClick={() => setModal(null)}>إلغاء</Button><Button form="detail-form" disabled={mutation.isPending}>حفظ</Button></>}>
        <form id="detail-form" onSubmit={submitModal} className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          {modal === 'history' && <>
            <Field label="الحالة"><Input required value={form.condition_name || ''} onChange={(e) => setForm({ ...form, condition_name: e.target.value })} /></Field>
            <Field label="التفاصيل"><Textarea value={form.details || ''} onChange={(e) => setForm({ ...form, details: e.target.value })} /></Field>
          </>}
          {modal === 'allergy' && <>
            <Field label="المادة"><Input required value={form.substance || ''} onChange={(e) => setForm({ ...form, substance: e.target.value })} /></Field>
            <Field label="رد الفعل"><Input value={form.reaction || ''} onChange={(e) => setForm({ ...form, reaction: e.target.value })} /></Field>
            <Field label="الشدة"><Select value={form.severity || 'unknown'} onChange={(e) => setForm({ ...form, severity: e.target.value })}><option value="unknown">غير معروفة</option><option value="low">منخفضة</option><option value="medium">متوسطة</option><option value="high">عالية</option></Select></Field>
          </>}
          {modal === 'medication' && <>
            <Field label="الدواء"><Input required value={form.medication_name || ''} onChange={(e) => setForm({ ...form, medication_name: e.target.value })} /></Field>
            <Field label="الجرعة"><Input value={form.dose || ''} onChange={(e) => setForm({ ...form, dose: e.target.value })} /></Field>
          </>}
          {modal === 'consent' && <>
            <Field label="نوع الموافقة"><Input required placeholder="treatment" value={form.consent_type || ''} onChange={(e) => setForm({ ...form, consent_type: e.target.value })} /></Field>
            <Field label="اسم الموقّع"><Input required value={form.signed_by_name || ''} onChange={(e) => setForm({ ...form, signed_by_name: e.target.value })} /></Field>
            <Field label="الإصدار"><Input value={form.version || '1.0'} onChange={(e) => setForm({ ...form, version: e.target.value })} /></Field>
          </>}
        </form>
      </Modal>
    </div>
  );
}
