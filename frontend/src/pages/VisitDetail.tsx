import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, CheckCircle2, ClipboardPlus, Pill, Save, Stethoscope } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import Odontogram from '../components/Odontogram';
import { Badge, Button, Card, Confirm, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea, cn } from '../components/ui';
import { api } from '../lib/api';
import { dateTime, fullName, label } from '../lib/format';

export default function VisitDetail() {
  const { id = '' } = useParams();
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [error, setError] = useState<unknown>(null);
  const [signOpen, setSignOpen] = useState(false);
  const [diagnosisOpen, setDiagnosisOpen] = useState(false);
  const [planOpen, setPlanOpen] = useState(false);
  const [rxOpen, setRxOpen] = useState(false);
  const [dx, setDx] = useState<any>({ diagnosis_id: '', tooth_code: '', notes: '' });
  const [plan, setPlan] = useState<any>({ title: '', notes: '' });
  const [rx, setRx] = useState<any>({ medication_name: '', dose: '', frequency: 'مرتين يومياً', duration: '5 أيام', instructions: '' });

  const { data: visit, isLoading, error: loadError } = useQuery({ queryKey: ['visit', id], queryFn: () => api<any>(`/visits/${id}`) });
  const { data: diagnosesDict } = useQuery({ queryKey: ['diagnoses'], queryFn: () => api<any>('/diagnoses') });

  const refresh = () => { qc.invalidateQueries({ queryKey: ['visit', id] }); qc.invalidateQueries({ queryKey: ['dashboard'] }); };

  const update = useMutation({
    mutationFn: (body: any) => api(`/visits/${id}`, { method: 'PATCH', body }),
    onSuccess: refresh, onError: setError,
  });
  const act = useMutation({
    mutationFn: ({ verb, body }: { verb: string; body?: any }) => api(`/visits/${id}/${verb}`, { method: 'POST', body }),
    onSuccess: () => { refresh(); setSignOpen(false); setDiagnosisOpen(false); setPlanOpen(false); setRxOpen(false); },
    onError: setError,
  });
  const createDiagnosis = useMutation({
    mutationFn: () => api(`/visits/${id}/diagnoses`, { method: 'POST', body: { ...dx, tooth_code: dx.tooth_code || null } }),
    onSuccess: () => { refresh(); setDiagnosisOpen(false); setDx({ diagnosis_id: '', tooth_code: '', notes: '' }); },
    onError: setError,
  });
  const createPlan = useMutation({
    mutationFn: () => api('/treatment-plans', { method: 'POST', body: { patient_id: visit.patient_id, branch_id: visit.branch_id, visit_id: id, title: plan.title || null, notes: plan.notes || null } }),
    onSuccess: (p: any) => { refresh(); setPlanOpen(false); setPlan({ title: '', notes: '' }); navigate(`/treatment-plans?open=${p.id}`); },
    onError: setError,
  });
  const createRx = useMutation({
    mutationFn: () => api('/prescriptions', { method: 'POST', body: { patient_id: visit.patient_id, visit_id: id, items: [rx] } }),
    onSuccess: () => { refresh(); setRxOpen(false); },
    onError: setError,
  });

  if (isLoading) return <Spinner />;
  if (loadError) return <ErrorBox error={loadError} />;

  const draft = visit.status === 'draft';
  const dict = diagnosesDict?.data || diagnosesDict || [];

  return (
    <div className="space-y-5">
      <button onClick={() => navigate(-1)} className="flex items-center gap-1 text-xs text-slate-500"><ArrowRight size={14} /> رجوع</button>
      <PageHeader title={`زيارة ${visit.visit_number}`} subtitle={`${fullName(visit.patient)} • ${visit.patient?.medical_record_no} • ${dateTime(visit.started_at)}`}
        action={<div className="flex flex-wrap gap-2">
          {draft && <Button onClick={() => setSignOpen(true)}><CheckCircle2 size={16} /> توقيع وإغلاق سريري</Button>}
          {visit.status === 'signed' && <Button onClick={() => act.mutate({ verb: 'close' })}>إغلاق الزيارة</Button>}
          <Badge tone={draft ? 'amber' : 'green'}>{label(visit.status)}</Badge>
        </div>} />
      {error ? <ErrorBox error={error} /> : null}

      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2" title="السجل السريري">
          <div className="space-y-3">
            <Field label="الشكوى الرئيسية"><Textarea disabled={!draft} defaultValue={visit.chief_complaint || ''} onBlur={(e) => draft && update.mutate({ chief_complaint: e.target.value })} /></Field>
            <Field label="الملاحظات السريرية"><Textarea disabled={!draft} className="min-h-40" defaultValue={visit.clinical_notes || ''} onBlur={(e) => draft && update.mutate({ clinical_notes: e.target.value })} /></Field>
            {draft && <p className="text-[11px] text-slate-400">يُحفظ تلقائياً عند الخروج من الحقل. بعد التوقيع لا يمكن التعديل إلا عبر إضافة تصحيح.</p>}
          </div>
        </Card>
        <Card title="بيانات الزيارة">
          <dl className="space-y-2 text-xs">
            {[['الطبيب', visit.doctor?.name], ['الفرع', visit.branch?.name], ['الغرفة', visit.room?.name], ['الحالة', label(visit.status)], ['وقت البدء', dateTime(visit.started_at)], ['وقت التوقيع', dateTime(visit.signed_at)]].map(([k, v]) => (
              <div key={k as string} className="flex justify-between border-b border-slate-50 pb-1"><dt className="text-slate-400">{k}</dt><dd className="font-medium text-slate-700">{v || '—'}</dd></div>
            ))}
          </dl>
        </Card>
      </div>

      <Card title="التشخيصات" action={draft && <Button size="sm" variant="outline" onClick={() => setDiagnosisOpen(true)}><Stethoscope size={14} /> تشخيص</Button>}>
        {!visit.visit_diagnoses?.length ? <Empty title="لا تشخيصات مسجلة" /> : (
          <Table headers={['التشخيص', 'السن', 'ملاحظات', '']}>
            {visit.visit_diagnoses.map((d: any) => (
              <tr key={d.id} className="text-xs">
                <td className="px-3 py-3">{d.diagnosis?.name || d.diagnosis_name || d.diagnosis_id}</td>
                <td className="px-3 py-3">{d.tooth_code || '—'}</td><td className="px-3 py-3 text-slate-500">{d.notes || '—'}</td>
                <td className="px-3 py-3">{draft && <button className="text-rose-600" onClick={() => api(`/visits/${id}/diagnoses/${d.id}`, { method: 'DELETE' }).then(refresh)}>حذف</button>}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <Card title="مخطط الأسنان"><Odontogram patientId={visit.patient_id} visitId={id} visit={visit} /></Card>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="خطط العلاج" action={<Button size="sm" variant="outline" onClick={() => setPlanOpen(true)}><ClipboardPlus size={14} /> خطة</Button>}>
          {!visit.treatment_plans?.length ? <Empty title="لا خطط علاج" /> : visit.treatment_plans.map((p: any) => (
            <Link key={p.id} to={`/treatment-plans?open=${p.id}`} className="flex items-center justify-between border-b border-slate-50 py-2 text-xs">
              <span className="font-medium">{p.title || p.plan_number}</span><Badge>{label(p.status)}</Badge>
            </Link>
          ))}
        </Card>
        <Card title="الوصفات" action={<Button size="sm" variant="outline" onClick={() => setRxOpen(true)}><Pill size={14} /> وصفة</Button>}>
          {!visit.prescriptions?.length ? <Empty title="لا وصفات" /> : visit.prescriptions.map((p: any) => (
            <div key={p.id} className="flex items-center justify-between border-b border-slate-50 py-2 text-xs"><span>{p.prescription_number}</span><Badge>{label(p.status)}</Badge></div>
          ))}
        </Card>
      </div>

      {visit.amendments?.length > 0 && (
        <Card title="التصحيحات"><div className="space-y-2">{visit.amendments.map((a: any) => <div key={a.id} className="rounded-lg bg-amber-50 p-3 text-xs"><p>{a.reason}</p><p className="text-slate-400">{a.amended_by?.name} • {dateTime(a.amended_at)}</p></div>)}</div></Card>
      )}

      <Confirm open={signOpen} title="توقيع الزيارة" message="بعد التوقيع يصبح السجل السريري غير قابل للتعديل المباشر، وأي تغيير يتطلب تصحيحاً موثقاً. هل تريد المتابعة؟" onCancel={() => setSignOpen(false)} onConfirm={() => act.mutate({ verb: 'sign' })} loading={act.isPending} />

      <Modal open={diagnosisOpen} onClose={() => setDiagnosisOpen(false)} title="إضافة تشخيص" footer={<><Button variant="outline" onClick={() => setDiagnosisOpen(false)}>إلغاء</Button><Button disabled={!dx.diagnosis_id || createDiagnosis.isPending} onClick={() => createDiagnosis.mutate()}>إضافة</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="التشخيص"><Select value={dx.diagnosis_id} onChange={(e) => setDx({ ...dx, diagnosis_id: e.target.value })}><option value="">اختر التشخيص</option>{dict.map((d: any) => <option key={d.id} value={d.id}>{d.name} ({d.code})</option>)}</Select></Field>
          <Field label="رقم السن"><Input value={dx.tooth_code} onChange={(e) => setDx({ ...dx, tooth_code: e.target.value })} placeholder="16" /></Field>
          <Field label="ملاحظات"><Textarea value={dx.notes} onChange={(e) => setDx({ ...dx, notes: e.target.value })} /></Field>
        </div>
      </Modal>

      <Modal open={planOpen} onClose={() => setPlanOpen(false)} title="خطة علاج جديدة" footer={<><Button variant="outline" onClick={() => setPlanOpen(false)}>إلغاء</Button><Button disabled={createPlan.isPending} onClick={() => createPlan.mutate()}>إنشاء</Button></>}>
        <div className="space-y-3"><Field label="عنوان الخطة"><Input value={plan.title} onChange={(e) => setPlan({ ...plan, title: e.target.value })} /></Field><Field label="ملاحظات"><Textarea value={plan.notes} onChange={(e) => setPlan({ ...plan, notes: e.target.value })} /></Field></div>
      </Modal>

      <Modal open={rxOpen} onClose={() => setRxOpen(false)} title="وصفة طبية" footer={<><Button variant="outline" onClick={() => setRxOpen(false)}>إلغاء</Button><Button disabled={!rx.medication_name || !rx.dose || createRx.isPending} onClick={() => createRx.mutate()}>إصدار</Button></>}>
        <div className="space-y-3">
          <Field label="الدواء"><Input value={rx.medication_name} onChange={(e) => setRx({ ...rx, medication_name: e.target.value })} /></Field>
          <Field label="الجرعة"><Input value={rx.dose} onChange={(e) => setRx({ ...rx, dose: e.target.value })} placeholder="500mg" /></Field>
          <div className="grid gap-3 sm:grid-cols-2"><Field label="التكرار"><Input value={rx.frequency} onChange={(e) => setRx({ ...rx, frequency: e.target.value })} /></Field><Field label="المدة"><Input value={rx.duration} onChange={(e) => setRx({ ...rx, duration: e.target.value })} /></Field></div>
          <Field label="تعليمات"><Textarea value={rx.instructions} onChange={(e) => setRx({ ...rx, instructions: e.target.value })} /></Field>
        </div>
      </Modal>
    </div>
  );
}
