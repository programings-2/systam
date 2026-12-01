import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, FilePlus2, Plus, ReceiptText } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea } from '../components/ui';
import { api, apiList } from '../lib/api';
import { dateOnly, fullName, label, money } from '../lib/format';
import { useAuth } from '../lib/auth';

export default function TreatmentPlans() {
  const [params, setParams] = useSearchParams();
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState('');
  const [openId, setOpenId] = useState<string | null>(params.get('open'));
  const [createOpen, setCreateOpen] = useState(false);
  const [approveOpen, setApproveOpen] = useState(false);
  const [itemOpen, setItemOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [form, setForm] = useState<any>({ patient_id: '', title: '', notes: '' });
  const [approval, setApproval] = useState<any>({ decision: 'approved', approved_by_name: '', method: 'in_person', notes: '' });
  const [item, setItem] = useState<any>({ service_id: '', description: '', quantity: 1, unit_price: 0, tooth_code: '' });
  const navigate = useNavigate();
  const { branch } = useAuth();
  const qc = useQueryClient();

  const { data, isLoading, error: listError } = useQuery({
    queryKey: ['plans', status, page],
    queryFn: () => apiList<any>('/treatment-plans', { query: { status: status || undefined, page, per_page: 20 } }),
  });
  const { data: patients } = useQuery({ queryKey: ['patients-lite'], queryFn: () => apiList<any>('/patients', { query: { per_page: 100 } }) });
  const { data: services } = useQuery({ queryKey: ['services'], queryFn: () => api<any>('/services') });
  const { data: plan, refetch } = useQuery({ queryKey: ['plan', openId], queryFn: () => api<any>(`/treatment-plans/${openId}`), enabled: !!openId });

  useEffect(() => { if (params.get('open')) setOpenId(params.get('open')); }, [params]);

  const refresh = () => { refetch(); qc.invalidateQueries({ queryKey: ['plans'] }); };
  const create = useMutation({ mutationFn: () => api<any>('/treatment-plans', { method: 'POST', body: { ...form, branch_id: branch?.id, notes: form.notes || null } }), onSuccess: (p) => { qc.invalidateQueries({ queryKey: ['plans'] }); setCreateOpen(false); setOpenId(p.id); }, onError: setError });
  const addItem = useMutation({
    mutationFn: () => api(`/treatment-plans/${openId}/items`, { method: 'POST', body: { ...item, service_id: item.service_id || null, tooth_code: item.tooth_code || null, unit_price: Number(item.unit_price), quantity: Number(item.quantity) } }),
    onSuccess: () => { refresh(); setItemOpen(false); setItem({ service_id: '', description: '', quantity: 1, unit_price: 0, tooth_code: '' }); }, onError: setError,
  });
  const approve = useMutation({ mutationFn: () => api(`/treatment-plans/${openId}/approve`, { method: 'POST', body: approval }), onSuccess: () => { refresh(); setApproveOpen(false); }, onError: setError });
  const invoice = useMutation({ mutationFn: () => api<any>(`/treatment-plans/${openId}/invoice`, { method: 'POST' }), onSuccess: (inv) => { refresh(); navigate(`/billing?open=${inv.id}`); }, onError: setError });
  const completeItem = useMutation({ mutationFn: (itemId: string) => api(`/treatment-plans/${openId}/items/${itemId}/complete`, { method: 'POST' }), onSuccess: refresh, onError: setError });

  const svc = services?.data || services || [];
  const locked = plan && ['approved', 'partially_approved', 'completed', 'cancelled'].includes(plan.status);

  return (
    <div>
      <PageHeader title="خطط العلاج" subtitle="اقتراح، موافقة، تنفيذ، وفوترة"
        action={<Button onClick={() => { setError(null); setCreateOpen(true); }}><Plus size={16} /> خطة جديدة</Button>} />
      <Card>
        <div className="mb-4 flex gap-2">
          <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className="max-w-48">
            <option value="">كل الحالات</option><option value="proposed">مقترح</option><option value="approved">موافق عليه</option><option value="partially_approved">موافقة جزئية</option><option value="rejected">مرفوض</option><option value="completed">مكتمل</option>
          </Select>
        </div>
        {listError && <ErrorBox error={listError} />}
        {isLoading ? <Spinner /> : !data?.items.length ? <Empty title="لا خطط علاج" /> : (
          <Table headers={['الخطة', 'المريض', 'الإجمالي', 'الحالة', 'التاريخ', '']}>
            {data.items.map((p: any) => (
              <tr key={p.id} className="cursor-pointer text-xs hover:bg-slate-50" onClick={() => setOpenId(p.id)}>
                <td className="px-3 py-3"><p className="font-semibold">{p.title || p.plan_number}</p><p className="text-[10px] text-slate-400">{p.plan_number} • {p.items_count} بند</p></td>
                <td className="px-3 py-3">{p.patient ? fullName(p.patient) : '—'}</td>
                <td className="px-3 py-3">{money(p.total)}</td>
                <td className="px-3 py-3"><Badge tone={p.status === 'approved' ? 'green' : p.status === 'rejected' ? 'rose' : 'amber'}>{label(p.status)}</Badge></td>
                <td className="px-3 py-3 text-slate-400">{dateOnly(p.created_at)}</td>
                <td className="px-3 py-3 text-brand-700">فتح</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <Modal open={createOpen} onClose={() => setCreateOpen(false)} title="خطة علاج جديدة" footer={<><Button variant="outline" onClick={() => setCreateOpen(false)}>إلغاء</Button><Button disabled={!form.patient_id || create.isPending} onClick={() => create.mutate()}>إنشاء</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المريض"><Select value={form.patient_id} onChange={(e) => setForm({ ...form, patient_id: e.target.value })}><option value="">اختر المريض</option>{(patients?.items || []).map((p: any) => <option key={p.id} value={p.id}>{fullName(p)} — {p.medical_record_no}</option>)}</Select></Field>
          <Field label="العنوان"><Input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} /></Field>
          <Field label="ملاحظات"><Textarea value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} /></Field>
        </div>
      </Modal>

      <Modal open={!!openId} onClose={() => { setOpenId(null); setParams({}); }} title={plan ? `خطة ${plan.plan_number}` : 'خطة العلاج'} wide
        footer={<><Button variant="outline" onClick={() => { setOpenId(null); setParams({}); }}>إغلاق</Button>
          {plan && !locked && <Button variant="outline" onClick={() => setItemOpen(true)}><FilePlus2 size={14} /> إضافة بند</Button>}
          {plan && ['proposed', 'partially_approved'].includes(plan.status) && <Button onClick={() => { setApproval({ ...approval, approved_by_name: fullName(plan.patient) }); setApproveOpen(true); }}><CheckCircle2 size={14} /> تسجيل موافقة</Button>}
          {plan && ['approved', 'partially_approved', 'completed'].includes(plan.status) && <Button onClick={() => invoice.mutate()}><ReceiptText size={14} /> إنشاء فاتورة</Button>}
        </>}>
        {error ? <ErrorBox error={error} /> : null}
        {!plan ? <Spinner /> : (
          <div className="space-y-4">
            <div className="grid gap-2 text-xs sm:grid-cols-2">
              <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">المريض</span><span className="font-medium">{fullName(plan.patient)}</span></div>
              <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">الحالة</span><Badge>{label(plan.status)}</Badge></div>
              <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">الإجمالي</span><span className="font-bold">{money(plan.total)}</span></div>
              <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">الخصم</span><span>{money(plan.discount_total)}</span></div>
            </div>
            <Table headers={['البند', 'السن', 'الكمية', 'السعر', 'الإجمالي', 'الحالة', '']}>
              {(plan.items || []).map((it: any) => (
                <tr key={it.id} className="text-xs">
                  <td className="px-3 py-2">{it.description}</td><td className="px-3 py-2">{it.tooth_code || '—'}</td>
                  <td className="px-3 py-2">{it.quantity}</td><td className="px-3 py-2">{money(it.unit_price)}</td><td className="px-3 py-2">{money(it.line_total)}</td>
                  <td className="px-3 py-2"><Badge>{label(it.status)}</Badge></td>
                  <td className="px-3 py-2">{['approved', 'in_progress'].includes(it.status) && <button className="text-emerald-700" onClick={() => completeItem.mutate(it.id)}>تنفيذ</button>}</td>
                </tr>
              ))}
            </Table>
            {plan.approvals?.length > 0 && <div className="rounded-xl bg-emerald-50 p-3 text-xs text-emerald-800">تمت الموافقة بواسطة {plan.approvals[0].approved_by_name} — {dateOnly(plan.approvals[0].created_at)}</div>}
          </div>
        )}
      </Modal>

      <Modal open={itemOpen} onClose={() => setItemOpen(false)} title="إضافة بند للخطة" footer={<><Button variant="outline" onClick={() => setItemOpen(false)}>إلغاء</Button><Button disabled={!item.description || addItem.isPending} onClick={() => addItem.mutate()}>إضافة</Button></>}>
        <div className="space-y-3">
          <Field label="الخدمة"><Select value={item.service_id} onChange={(e) => { const s = svc.find((x: any) => x.id === e.target.value); setItem({ ...item, service_id: e.target.value, description: s?.name || item.description, unit_price: Number(s?.default_price || 0) }); }}><option value="">بند مخصص</option>{svc.map((s: any) => <option key={s.id} value={s.id}>{s.name} — {money(s.default_price)}</option>)}</Select></Field>
          <Field label="الوصف"><Input value={item.description} onChange={(e) => setItem({ ...item, description: e.target.value })} /></Field>
          <div className="grid gap-3 sm:grid-cols-3"><Field label="السن"><Input value={item.tooth_code} onChange={(e) => setItem({ ...item, tooth_code: e.target.value })} /></Field><Field label="الكمية"><Input type="number" min={0.01} step={0.01} value={item.quantity} onChange={(e) => setItem({ ...item, quantity: e.target.value })} /></Field><Field label="سعر الوحدة"><Input type="number" min={0} value={item.unit_price} onChange={(e) => setItem({ ...item, unit_price: e.target.value })} /></Field></div>
        </div>
      </Modal>

      <Modal open={approveOpen} onClose={() => setApproveOpen(false)} title="تسجيل موافقة المريض" footer={<><Button variant="outline" onClick={() => setApproveOpen(false)}>إلغاء</Button><Button disabled={!approval.approved_by_name || approve.isPending} onClick={() => approve.mutate()}>حفظ</Button></>}>
        <div className="space-y-3">
          <Field label="القرار"><Select value={approval.decision} onChange={(e) => setApproval({ ...approval, decision: e.target.value })}><option value="approved">موافقة كاملة</option><option value="rejected">رفض</option></Select></Field>
          <Field label="اسم الموافق"><Input value={approval.approved_by_name} onChange={(e) => setApproval({ ...approval, approved_by_name: e.target.value })} /></Field>
          <Field label="طريقة الموافقة"><Select value={approval.method} onChange={(e) => setApproval({ ...approval, method: e.target.value })}><option value="in_person">حضورياً</option><option value="phone">هاتفياً</option><option value="portal">عبر البوابة</option><option value="signature">توقيع</option></Select></Field>
          <Field label="ملاحظات"><Textarea value={approval.notes} onChange={(e) => setApproval({ ...approval, notes: e.target.value })} /></Field>
        </div>
      </Modal>
    </div>
  );
}
