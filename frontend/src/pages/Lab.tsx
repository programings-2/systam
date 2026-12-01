import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Paperclip, Plus, Send, PackageCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea } from '../components/ui';
import { api, apiList, downloadFile } from '../lib/api';
import { dateOnly, fullName, label, money } from '../lib/format';
import { useAuth } from '../lib/auth';

export default function Lab() {
  const [open, setOpen] = useState(false);
  const [detail, setDetail] = useState<any>(null);
  const [error, setError] = useState<unknown>(null);
  const { branch } = useAuth();
  const [form, setForm] = useState<any>({ patient_id: '', lab_id: '', case_type: '', teeth: '', shade: '', expected_at: '', instructions: '', cost: '' });
  const [attachment, setAttachment] = useState<File | null>(null);
  const qc = useQueryClient();
  const { data, isLoading, error: listError } = useQuery({ queryKey: ['lab-cases'], queryFn: () => apiList<any>('/lab-cases', { query: { per_page: 50 } }) });
  const { data: patients } = useQuery({ queryKey: ['patients-lite'], queryFn: () => apiList<any>('/patients', { query: { per_page: 100 } }) });
  const { data: labs } = useQuery({ queryKey: ['labs'], queryFn: () => api<any>('/dental-labs') });
  const files = useQuery({ queryKey: ['lab-files', detail?.id], queryFn: () => api<any>(`/lab-cases/${detail.id}/files`), enabled: !!detail?.id });

  const refresh = () => qc.invalidateQueries({ queryKey: ['lab-cases'] });
  const create = useMutation({ mutationFn: () => api('/lab-cases', { method: 'POST', body: { ...form, branch_id: branch?.id, lab_id: form.lab_id || null, teeth: form.teeth || null, expected_at: form.expected_at || null, cost: form.cost ? Number(form.cost) : null } }), onSuccess: () => { refresh(); setOpen(false); }, onError: setError });
  const send = useMutation({ mutationFn: (id: string) => api(`/lab-cases/${id}/send`, { method: 'POST', body: {} }), onSuccess: refresh, onError: setError });
  const receive = useMutation({ mutationFn: (id: string) => api(`/lab-cases/${id}/receive`, { method: 'POST', body: {} }), onSuccess: refresh, onError: setError });
  const uploadFile = useMutation({ mutationFn: async () => { const body = new FormData(); if (attachment) body.append('file', attachment); body.append('category', 'lab'); return api(`/lab-cases/${detail.id}/files`, { method: 'POST', body }); }, onSuccess: () => { setAttachment(null); qc.invalidateQueries({ queryKey: ['lab-files', detail?.id] }); }, onError: setError });
  const deleteFile = useMutation({ mutationFn: (id: string) => api(`/lab-case-files/${id}`, { method: 'DELETE' }), onSuccess: () => qc.invalidateQueries({ queryKey: ['lab-files', detail?.id] }), onError: setError });

  const labList = labs?.data || labs || [];

  return (
    <div>
      <PageHeader title="مختبر الأسنان" subtitle="حالات المختبر، الإرسال والاستلام" action={<Button onClick={() => { setForm((f: any) => ({ ...f, branch_id: branch?.id || '' })); setOpen(true); }}><Plus size={16} /> حالة مختبر</Button>} />
      <Card>
        {listError && <ErrorBox error={listError} />}
        {isLoading ? <Spinner /> : !data?.items.length ? <Empty title="لا حالات مختبر" /> : (
          <Table headers={['الحالة', 'المريض', 'النوع', 'المختبر', 'التسليم', 'السعر', 'الحالة', '']}>
            {data.items.map((c: any) => (
              <tr key={c.id} className="text-xs">
                <td className="px-3 py-3 font-mono">{c.case_number}</td>
                <td className="px-3 py-3">{c.patient ? fullName(c.patient) : '—'}</td>
                <td className="px-3 py-3">{c.case_type}</td><td className="px-3 py-3">{c.lab?.name || '—'}</td>
                <td className="px-3 py-3">{dateOnly(c.expected_at)}</td><td className="px-3 py-3">{money(c.cost)}</td>
                <td className="px-3 py-3"><Badge tone={c.status === 'received' ? 'green' : c.status === 'sent' ? 'blue' : 'amber'}>{label(c.status)}</Badge></td>
                <td className="px-3 py-3"><div className="flex gap-1">{['new', 'needs_revision'].includes(c.status) && <Button size="sm" variant="outline" onClick={() => send.mutate(c.id)}><Send size={12} /> إرسال</Button>}{c.status === 'sent' && <Button size="sm" onClick={() => receive.mutate(c.id)}><PackageCheck size={12} /> استلام</Button>}<Button size="sm" variant="ghost" onClick={() => setDetail(c)}>تفاصيل</Button></div></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <Modal open={open} onClose={() => setOpen(false)} title="حالة مختبر جديدة" footer={<><Button variant="outline" onClick={() => setOpen(false)}>إلغاء</Button><Button disabled={!form.patient_id || !form.case_type || create.isPending} onClick={() => create.mutate()}>حفظ</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المريض"><Select value={form.patient_id} onChange={(e) => setForm({ ...form, patient_id: e.target.value })}><option value="">اختر المريض</option>{(patients?.items || []).map((p: any) => <option key={p.id} value={p.id}>{fullName(p)}</option>)}</Select></Field>
          <Field label="المختبر"><Select value={form.lab_id} onChange={(e) => setForm({ ...form, lab_id: e.target.value })}><option value="">غير محدد</option>{labList.map((l: any) => <option key={l.id} value={l.id}>{l.name}</option>)}</Select></Field>
          <Field label="نوع العمل"><Input value={form.case_type} onChange={(e) => setForm({ ...form, case_type: e.target.value })} placeholder="تاج زيركون، جسر..." /></Field>
          <div className="grid gap-3 sm:grid-cols-2"><Field label="الأسنان (مفصولة بفاصلة)"><Input value={form.teeth} onChange={(e) => setForm({ ...form, teeth: e.target.value })} /></Field><Field label="اللون"><Input value={form.shade} onChange={(e) => setForm({ ...form, shade: e.target.value })} /></Field><Field label="تاريخ التسليم"><Input type="date" value={form.expected_at} onChange={(e) => setForm({ ...form, expected_at: e.target.value })} /></Field><Field label="التكلفة"><Input type="number" min={0} value={form.cost} onChange={(e) => setForm({ ...form, cost: e.target.value })} /></Field></div>
          <Field label="ملاحظات"><Textarea value={form.instructions} onChange={(e) => setForm({ ...form, instructions: e.target.value })} /></Field>
        </div>
      </Modal>

      <Modal open={!!detail} onClose={() => setDetail(null)} title={detail ? `حالة ${detail.case_number}` : ''} footer={<Button variant="outline" onClick={() => setDetail(null)}>إغلاق</Button>}>
        {detail && <div className="space-y-3 text-xs">
          <p>المريض: <b>{fullName(detail.patient)}</b></p><p>النوع: {detail.case_type}</p><p>الأسنان: {detail.teeth || '—'}</p><p>اللون: {detail.shade || '—'}</p><p>ملاحظات: {detail.instructions || '—'}</p>
          <div className="border-t border-slate-100 pt-3">
            <p className="mb-2 flex items-center gap-1 font-semibold text-slate-700"><Paperclip size={14} /> المرفقات</p>
            {files.isLoading ? <Spinner label="جارٍ تحميل المرفقات..." /> : !(files.data || []).length ? <p className="text-slate-400">لا مرفقات.</p> : <div className="space-y-1">{(files.data || []).map((f: any) => <div key={f.id} className="flex items-center gap-2 rounded-lg bg-slate-50 p-2"><span className="min-w-0 flex-1 truncate">{f.file?.name}</span><button title="تنزيل" onClick={() => downloadFile(`/files/${f.file.id}/download`, f.file?.name || 'file')}><Download size={14} /></button><button title="حذف" className="text-rose-600" onClick={() => deleteFile.mutate(f.id)}><Trash2 size={14} /></button></div>)}</div>}
            <div className="mt-2 flex items-center gap-2"><input type="file" className="min-w-0 flex-1 text-[11px]" onChange={(e) => setAttachment(e.target.files?.[0] || null)} /><Button size="sm" disabled={!attachment || uploadFile.isPending} onClick={() => uploadFile.mutate()}>رفع</Button></div>
          </div>
        </div>}
      </Modal>
    </div>
  );
}
