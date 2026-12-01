import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Banknote, FileDown, Plus, Printer, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea, cn } from '../components/ui';
import { api, apiList, downloadFile } from '../lib/api';
import { dateOnly, dateTime, fullName, label, money } from '../lib/format';
import { useAuth } from '../lib/auth';

export default function Billing() {
  const { branch } = useAuth();
  const [params, setParams] = useSearchParams();
  const [tab, setTab] = useState<'invoices' | 'payments'>('invoices');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(params.get('new') === '1');
  const [openId, setOpenId] = useState<string | null>(params.get('open'));
  const [paymentOpen, setPaymentOpen] = useState(false);
  const [refundFor, setRefundFor] = useState<any>(null);
  const [voidOpen, setVoidOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [form, setForm] = useState<any>({ patient_id: params.get('patient') || '', tax_rate: 0, issue: true, items: [{ description: '', quantity: 1, unit_price: 0, discount_amount: 0 }] });
  const [payment, setPayment] = useState<any>({ amount: '', method: 'cash', reference: '' });
  const [refund, setRefund] = useState<any>({ amount: '', reason: '' });
  const [voidReason, setVoidReason] = useState('');
  const qc = useQueryClient();

  const { data: patients } = useQuery({ queryKey: ['patients-lite'], queryFn: () => apiList<any>('/patients', { query: { per_page: 100 } }) });
  const { data: services } = useQuery({ queryKey: ['services'], queryFn: () => api<any>('/services') });
  const { data: invoices, isLoading, error: listError } = useQuery({
    queryKey: ['invoices', status, page],
    queryFn: () => apiList<any>('/invoices', { query: { status: status || undefined, page, per_page: 20 } }),
    enabled: tab === 'invoices',
  });
  const { data: payments, isLoading: paymentsLoading } = useQuery({
    queryKey: ['payments', page],
    queryFn: () => apiList<any>('/payments', { query: { page, per_page: 20 } }),
    enabled: tab === 'payments',
  });
  const { data: invoice, refetch } = useQuery({ queryKey: ['invoice', openId], queryFn: () => api<any>(`/invoices/${openId}`), enabled: !!openId });

  useEffect(() => { if (params.get('open')) setOpenId(params.get('open')); if (params.get('new') === '1') setCreateOpen(true); }, [params]);

  const refresh = () => { refetch(); qc.invalidateQueries({ queryKey: ['invoices'] }); qc.invalidateQueries({ queryKey: ['payments'] }); };
  const create = useMutation({
    mutationFn: () => api<any>('/invoices', { method: 'POST', body: { ...form, branch_id: branch?.id, tax_rate: Number(form.tax_rate), items: form.items.map((i: any) => ({ ...i, quantity: Number(i.quantity), unit_price: Number(i.unit_price), discount_amount: Number(i.discount_amount || 0) })) } }),
    onSuccess: (inv) => { qc.invalidateQueries({ queryKey: ['invoices'] }); setCreateOpen(false); setOpenId(inv.id); }, onError: setError,
  });
  const act = useMutation({
    mutationFn: ({ id, verb, body }: { id: string; verb: string; body?: any }) => api(`/invoices/${id}/${verb}`, { method: 'POST', body }),
    onSuccess: () => { refresh(); setVoidOpen(false); }, onError: setError,
  });
  const pay = useMutation({
    mutationFn: () => api('/payments', { method: 'POST', body: { invoice_id: openId, amount: Number(payment.amount), method: payment.method, reference: payment.reference || null, idempotency_key: crypto.randomUUID() } }),
    onSuccess: () => { refresh(); setPaymentOpen(false); setPayment({ amount: '', method: 'cash', reference: '' }); }, onError: setError,
  });
  const refundMut = useMutation({
    mutationFn: () => api(`/payments/${refundFor.id}/refunds`, { method: 'POST', body: { amount: Number(refund.amount), reason: refund.reason } }),
    onSuccess: () => { refresh(); setRefundFor(null); setRefund({ amount: '', reason: '' }); }, onError: setError,
  });

  const svc = services?.data || services || [];
  const updateItem = (idx: number, key: string, value: any) => { const items = [...form.items]; items[idx] = { ...items[idx], [key]: value }; setForm({ ...form, items }); };
  const total = form.items.reduce((s: number, i: any) => s + Math.max(0, Number(i.quantity) * Number(i.unit_price) - Number(i.discount_amount || 0)), 0);

  return (
    <div>
      <PageHeader title="الفواتير والمدفوعات" subtitle="إصدار، تحصيل، إيصالات، ومرتجعات"
        action={<Button onClick={() => { setError(null); setCreateOpen(true); }}><Plus size={16} /> فاتورة جديدة</Button>} />
      <div className="mb-4 flex gap-1 border-b border-slate-200">
        {([['invoices', 'الفواتير'], ['payments', 'المدفوعات']] as const).map(([key, text]) => (
          <button key={key} onClick={() => setTab(key)} className={cn('px-4 py-2 text-sm font-medium', tab === key ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{text}</button>
        ))}
      </div>

      {tab === 'invoices' ? (
        <Card>
          <div className="mb-4"><Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className="max-w-48">
            <option value="">كل الحالات</option><option value="draft">مسودة</option><option value="issued">صادرة</option><option value="partially_paid">مدفوعة جزئياً</option><option value="paid">مدفوعة</option><option value="voided">ملغاة</option>
          </Select></div>
          {listError && <ErrorBox error={listError} />}
          {isLoading ? <Spinner /> : !invoices?.items.length ? <Empty title="لا فواتير" /> : (
            <Table headers={['الفاتورة', 'المريض', 'الإجمالي', 'المدفوع', 'المتبقي', 'الحالة', 'التاريخ', '']}>
              {invoices.items.map((inv: any) => (
                <tr key={inv.id} className="cursor-pointer text-xs hover:bg-slate-50" onClick={() => setOpenId(inv.id)}>
                  <td className="px-3 py-3 font-mono">{inv.invoice_number}</td>
                  <td className="px-3 py-3">{inv.patient ? fullName(inv.patient) : '—'}</td>
                  <td className="px-3 py-3">{money(inv.total)}</td><td className="px-3 py-3 text-emerald-700">{money(inv.paid_total)}</td>
                  <td className="px-3 py-3 text-rose-600">{money(inv.balance_due)}</td>
                  <td className="px-3 py-3"><Badge tone={inv.status === 'paid' ? 'green' : inv.status === 'voided' ? 'rose' : inv.status === 'partially_paid' ? 'amber' : 'teal'}>{label(inv.status)}</Badge></td>
                  <td className="px-3 py-3 text-slate-400">{dateOnly(inv.created_at)}</td>
                  <td className="px-3 py-3 text-brand-700">فتح</td>
                </tr>
              ))}
            </Table>
          )}
        </Card>
      ) : (
        <Card>
          {paymentsLoading ? <Spinner /> : !payments?.items.length ? <Empty title="لا مدفوعات" /> : (
            <Table headers={['الإيصال', 'المريض', 'المبلغ', 'الطريقة', 'الحالة', 'التاريخ', '']}>
              {payments.items.map((p: any) => (
                <tr key={p.id} className="text-xs">
                  <td className="px-3 py-3 font-mono">{p.receipt_number || p.payment_number || p.id.slice(0, 8)}</td>
                  <td className="px-3 py-3">{p.patient ? fullName(p.patient) : p.invoice?.patient ? fullName(p.invoice.patient) : '—'}</td>
                  <td className="px-3 py-3">{money(p.amount)}</td><td className="px-3 py-3">{label(p.method)}</td>
                  <td className="px-3 py-3"><Badge tone={p.status === 'completed' ? 'green' : 'rose'}>{label(p.status)}</Badge></td>
                  <td className="px-3 py-3 text-slate-400">{dateTime(p.received_at || p.created_at)}</td>
                  <td className="px-3 py-3"><button className="text-brand-700" onClick={() => downloadFile(`/receipts/${p.id}/pdf`, `receipt-${p.id}.pdf`)}>إيصال PDF</button></td>
                </tr>
              ))}
            </Table>
          )}
        </Card>
      )}

      <Modal open={createOpen} onClose={() => { setCreateOpen(false); setParams({}); }} title="فاتورة جديدة" wide
        footer={<><Button variant="outline" onClick={() => { setCreateOpen(false); setParams({}); }}>إلغاء</Button><Button disabled={!form.patient_id || create.isPending} onClick={() => create.mutate()}>إنشاء الفاتورة</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المريض"><Select value={form.patient_id} onChange={(e) => setForm({ ...form, patient_id: e.target.value })}><option value="">اختر المريض</option>{(patients?.items || []).map((p: any) => <option key={p.id} value={p.id}>{fullName(p)} — {p.medical_record_no}</option>)}</Select></Field>
          {form.items.map((it: any, idx: number) => (
            <div key={idx} className="grid gap-2 rounded-xl border border-slate-100 p-3 sm:grid-cols-12">
              <div className="sm:col-span-5"><Field label="البند"><Select value={it.service_id || ''} onChange={(e) => { const s = svc.find((x: any) => x.id === e.target.value); updateItem(idx, 'service_id', e.target.value); updateItem(idx, 'description', s?.name || it.description); updateItem(idx, 'unit_price', Number(s?.default_price || 0)); }}><option value="">بند مخصص</option>{svc.map((s: any) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field></div>
              <div className="sm:col-span-4"><Field label="الوصف"><Input value={it.description} onChange={(e) => updateItem(idx, 'description', e.target.value)} /></Field></div>
              <div className="sm:col-span-1"><Field label="الكمية"><Input type="number" min={0.01} value={it.quantity} onChange={(e) => updateItem(idx, 'quantity', e.target.value)} /></Field></div>
              <div className="sm:col-span-2"><Field label="السعر"><Input type="number" min={0} value={it.unit_price} onChange={(e) => updateItem(idx, 'unit_price', e.target.value)} /></Field></div>
            </div>
          ))}
          <div className="flex items-center justify-between"><Button size="sm" variant="outline" onClick={() => setForm({ ...form, items: [...form.items, { description: '', quantity: 1, unit_price: 0, discount_amount: 0 }] })}><Plus size={13} /> بند</Button><p className="text-sm font-bold">الإجمالي: {money(total)}</p></div>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="نسبة الضريبة %"><Input type="number" min={0} max={100} value={form.tax_rate} onChange={(e) => setForm({ ...form, tax_rate: e.target.value })} /></Field>
            <label className="flex items-end gap-2 pb-2 text-xs text-slate-600"><input type="checkbox" checked={form.issue} onChange={(e) => setForm({ ...form, issue: e.target.checked })} /> إصدار الفاتورة فوراً</label>
          </div>
        </div>
      </Modal>

      <Modal open={!!openId} onClose={() => { setOpenId(null); setParams({}); }} title={invoice ? `فاتورة ${invoice.invoice_number}` : 'الفاتورة'} wide
        footer={<><Button variant="outline" onClick={() => { setOpenId(null); setParams({}); }}>إغلاق</Button>
          {invoice?.status === 'draft' && <Button onClick={() => act.mutate({ id: invoice.id, verb: 'issue' })}>إصدار</Button>}
          {invoice && !['voided', 'draft'].includes(invoice.status) && Number(invoice.balance_due) > 0 && <Button onClick={() => { setPayment({ amount: invoice.balance_due, method: 'cash', reference: '' }); setPaymentOpen(true); }}><Banknote size={14} /> تحصيل</Button>}
          {invoice && invoice.status !== 'voided' && <Button variant="outline" onClick={() => downloadFile(`/invoices/${invoice.id}/pdf`, `${invoice.invoice_number}.pdf`)}><FileDown size={14} /> PDF</Button>}
          {invoice && invoice.status !== 'voided' && <Button variant="ghost" className="text-rose-600" onClick={() => setVoidOpen(true)}>إلغاء الفاتورة</Button>}
        </>}>
        {!invoice ? <Spinner /> : (
          <div className="space-y-4">
            {error ? <ErrorBox error={error} /> : null}
            <div className="grid gap-2 text-xs sm:grid-cols-3">
              <div className="rounded-lg bg-slate-50 p-3"><p className="text-slate-400">المريض</p><p className="font-medium">{fullName(invoice.patient)}</p></div>
              <div className="rounded-lg bg-slate-50 p-3"><p className="text-slate-400">الحالة</p><Badge>{label(invoice.status)}</Badge></div>
              <div className="rounded-lg bg-slate-50 p-3"><p className="text-slate-400">المتبقي</p><p className="font-bold text-rose-600">{money(invoice.balance_due)}</p></div>
            </div>
            <Table headers={['البند', 'الكمية', 'السعر', 'الإجمالي']}>
              {(invoice.items || []).map((i: any) => <tr key={i.id} className="text-xs"><td className="px-3 py-2">{i.description}</td><td className="px-3 py-2">{i.quantity}</td><td className="px-3 py-2">{money(i.unit_price)}</td><td className="px-3 py-2">{money(i.line_total)}</td></tr>)}
            </Table>
            <div className="flex justify-end gap-6 text-xs"><span>الإجمالي: <b>{money(invoice.total)}</b></span><span>المدفوع: <b className="text-emerald-700">{money(invoice.paid_total)}</b></span></div>
            <div>
              <p className="mb-2 text-xs font-semibold text-slate-600">المدفوعات</p>
              {!invoice.payments?.length ? <p className="text-xs text-slate-400">لا مدفوعات بعد.</p> : invoice.payments.map((p: any) => (
                <div key={p.id} className="flex items-center justify-between border-b border-slate-50 py-2 text-xs">
                  <span>{money(p.amount)} — {label(p.method)} <span className="text-slate-400">{dateTime(p.received_at || p.created_at)}</span></span>
                  <div className="flex items-center gap-2"><Badge tone={p.status === 'completed' ? 'green' : 'rose'}>{label(p.status)}</Badge>
                    <button className="text-brand-700" onClick={() => downloadFile(`/receipts/${p.id}/pdf`, `receipt-${p.id}.pdf`)}><Printer size={14} /></button>
                    {p.status === 'completed' && <button className="text-rose-600" onClick={() => { setRefundFor(p); setRefund({ amount: '', reason: '' }); }}><Undo2 size={14} /></button>}
                  </div>
                </div>
              ))}
            </div>
          </div>
        )}
      </Modal>

      <Modal open={paymentOpen} onClose={() => setPaymentOpen(false)} title="تحصيل دفعة" footer={<><Button variant="outline" onClick={() => setPaymentOpen(false)}>إلغاء</Button><Button disabled={!payment.amount || pay.isPending} onClick={() => pay.mutate()}>تسجيل الدفعة</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <Field label="المبلغ"><Input type="number" min={0.01} value={payment.amount} onChange={(e) => setPayment({ ...payment, amount: e.target.value })} /></Field>
          <Field label="طريقة الدفع"><Select value={payment.method} onChange={(e) => setPayment({ ...payment, method: e.target.value })}><option value="cash">نقداً</option><option value="card">بطاقة</option><option value="bank_transfer">تحويل بنكي</option><option value="wallet">محفظة</option></Select></Field>
          <Field label="المرجع"><Input value={payment.reference} onChange={(e) => setPayment({ ...payment, reference: e.target.value })} /></Field>
        </div>
      </Modal>

      <Modal open={!!refundFor} onClose={() => setRefundFor(null)} title="إرجاع دفعة" footer={<><Button variant="outline" onClick={() => setRefundFor(null)}>إلغاء</Button><Button variant="danger" disabled={!refund.amount || !refund.reason || refundMut.isPending} onClick={() => refundMut.mutate()}>تأكيد الإرجاع</Button></>}>
        <div className="space-y-3"><p className="text-xs text-slate-500">الدفعة الأصلية: {refundFor ? money(refundFor.amount) : ''}</p><Field label="المبلغ"><Input type="number" min={0.01} value={refund.amount} onChange={(e) => setRefund({ ...refund, amount: e.target.value })} /></Field><Field label="السبب"><Textarea value={refund.reason} onChange={(e) => setRefund({ ...refund, reason: e.target.value })} /></Field></div>
      </Modal>

      <Modal open={voidOpen} onClose={() => setVoidOpen(false)} title="إلغاء الفاتورة" footer={<><Button variant="outline" onClick={() => setVoidOpen(false)}>رجوع</Button><Button variant="danger" disabled={!voidReason || act.isPending} onClick={() => invoice && act.mutate({ id: invoice.id, verb: 'void', body: { reason: voidReason } })}>تأكيد الإلغاء</Button></>}>
        <Field label="سبب الإلغاء"><Textarea value={voidReason} onChange={(e) => setVoidReason(e.target.value)} /></Field>
      </Modal>
    </div>
  );
}
