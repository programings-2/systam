import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea } from '../components/ui';
import { api, apiList } from '../lib/api';
import { dateOnly, fullName, label } from '../lib/format';

export default function Prescriptions() {
  const [open, setOpen] = useState(false);
  const [detail, setDetail] = useState<any>(null);
  const [error, setError] = useState<unknown>(null);
  const [form, setForm] = useState<any>({ patient_id: '', notes: '', items: [{ medication_name: '', dose: '', frequency: '', duration: '', instructions: '' }] });
  const qc = useQueryClient();
  const { data, isLoading, error: listError } = useQuery({ queryKey: ['prescriptions'], queryFn: () => apiList<any>('/prescriptions', { query: { per_page: 50 } }) });
  const { data: patients } = useQuery({ queryKey: ['patients-lite'], queryFn: () => apiList<any>('/patients', { query: { per_page: 100 } }) });

  const create = useMutation({ mutationFn: () => api('/prescriptions', { method: 'POST', body: { ...form, notes: form.notes || null } }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['prescriptions'] }); setOpen(false); }, onError: setError });
  const cancel = useMutation({ mutationFn: (id: string) => api(`/prescriptions/${id}/cancel`, { method: 'POST', body: { reason: 'إلغاء من الواجهة' } }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['prescriptions'] }); setDetail(null); }, onError: setError });

  const updateItem = (idx: number, key: string, value: string) => {
    const items = [...form.items]; items[idx] = { ...items[idx], [key]: value }; setForm({ ...form, items });
  };

  return (
    <div>
      <PageHeader title="الوصفات الطبية" subtitle="إصدار ومتابعة الوصفات" action={<Button onClick={() => setOpen(true)}><Plus size={16} /> وصفة جديدة</Button>} />
      <Card>
        {listError && <ErrorBox error={listError} />}
        {isLoading ? <Spinner /> : !data?.items.length ? <Empty title="لا وصفات" /> : (
          <Table headers={['الرقم', 'المريض', 'التاريخ', 'الحالة', '']}>
            {data.items.map((p: any) => (
              <tr key={p.id} className="text-xs">
                <td className="px-3 py-3 font-mono">{p.prescription_number}</td>
                <td className="px-3 py-3">{p.patient ? fullName(p.patient) : '—'}</td>
                <td className="px-3 py-3">{dateOnly(p.created_at)}</td>
                <td className="px-3 py-3"><Badge tone={p.status === 'cancelled' ? 'rose' : 'green'}>{label(p.status)}</Badge></td>
                <td className="px-3 py-3"><div className="flex gap-2"><Button size="sm" variant="outline" onClick={() => setDetail(p)}><Eye size={13} /> عرض</Button>{p.status !== 'cancelled' && <Button size="sm" variant="ghost" className="text-rose-600" onClick={() => cancel.mutate(p.id)}>إلغاء</Button>}</div></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <Modal open={open} onClose={() => setOpen(false)} title="وصفة طبية جديدة" wide footer={<><Button variant="outline" onClick={() => setOpen(false)}>إلغاء</Button><Button disabled={!form.patient_id || form.items.some((it: any) => !it.medication_name || !it.dose || !it.frequency) || create.isPending} onClick={() => create.mutate()}>إصدار</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المريض"><Select value={form.patient_id} onChange={(e) => setForm({ ...form, patient_id: e.target.value })}><option value="">اختر المريض</option>{(patients?.items || []).map((p: any) => <option key={p.id} value={p.id}>{fullName(p)}</option>)}</Select></Field>
          {form.items.map((it: any, idx: number) => (
            <div key={idx} className="space-y-2 rounded-xl border border-slate-100 p-3">
              <div className="grid gap-2 sm:grid-cols-2">
                <Field label="الدواء"><Input value={it.medication_name} onChange={(e) => updateItem(idx, 'medication_name', e.target.value)} /></Field>
                <Field label="الجرعة"><Input value={it.dose} onChange={(e) => updateItem(idx, 'dose', e.target.value)} /></Field>
                <Field label="التكرار"><Input value={it.frequency} onChange={(e) => updateItem(idx, 'frequency', e.target.value)} /></Field>
                <Field label="المدة"><Input value={it.duration} onChange={(e) => updateItem(idx, 'duration', e.target.value)} /></Field>
              </div>
              <Field label="تعليمات"><Textarea value={it.instructions} onChange={(e) => updateItem(idx, 'instructions', e.target.value)} /></Field>
            </div>
          ))}
          <Button size="sm" variant="outline" onClick={() => setForm({ ...form, items: [...form.items, { medication_name: '', dose: '', frequency: '', duration: '', instructions: '' }] })}><Plus size={13} /> دواء آخر</Button>
          <Field label="ملاحظات عامة"><Textarea value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} /></Field>
        </div>
      </Modal>

      <Modal open={!!detail} onClose={() => setDetail(null)} title={detail ? `وصفة ${detail.prescription_number}` : ''} wide footer={<Button variant="outline" onClick={() => setDetail(null)}>إغلاق</Button>}>
        {detail && <div className="space-y-2 text-xs">
          <p className="text-slate-500">المريض: <span className="font-medium text-slate-800">{fullName(detail.patient)}</span></p>
          {(detail.items || []).map((i: any) => <div key={i.id} className="rounded-lg border border-slate-100 p-3"><p className="font-semibold">{i.medication_name} — {i.dose}</p><p className="text-slate-500">{i.frequency} • {i.duration}</p>{i.instructions && <p className="text-slate-400">{i.instructions}</p>}</div>)}
        </div>}
      </Modal>
    </div>
  );
}
