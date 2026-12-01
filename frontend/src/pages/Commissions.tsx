import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { HandCoins, Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, cn } from '../components/ui';
import { api, apiList } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateOnly, money } from '../lib/format';

export default function Commissions() {
  const { can, branch } = useAuth();
  const qc = useQueryClient();
  const [tab, setTab] = useState<'summary' | 'rules' | 'entries' | 'payouts'>('summary');
  const [error, setError] = useState<unknown>(null);
  const [ruleOpen, setRuleOpen] = useState(false);
  const [payoutOpen, setPayoutOpen] = useState(false);
  const [rule, setRule] = useState<any>({ doctor_user_id: '', service_id: '', calculation_basis: 'percent_of_paid', rate: 10, effective_from: new Date().toISOString().slice(0, 10), effective_to: '' });
  const [payout, setPayout] = useState<any>({ doctor_user_id: '', period_start: new Date().toISOString().slice(0, 8) + '01', period_end: new Date().toISOString().slice(0, 10), amount: '', notes: '' });
  const [range, setRange] = useState({ date_from: new Date().toISOString().slice(0, 8) + '01', date_to: new Date().toISOString().slice(0, 10), doctor_user_id: '' });

  const doctors = useQuery({ queryKey: ['doctors'], queryFn: () => api<any>('/doctors') });
  const services = useQuery({ queryKey: ['services'], queryFn: () => api<any>('/services') });
  const rules = useQuery({ queryKey: ['commission-rules'], queryFn: () => api<any>('/commissions/rules') });
  const summary = useQuery({ queryKey: ['commission-summary', range], queryFn: () => api<any>('/commissions/summary', { query: range }) });
  const entries = useQuery({ queryKey: ['commission-entries'], queryFn: () => apiList<any>('/commissions/entries', { query: { per_page: 50 } }) });
  const payouts = useQuery({ queryKey: ['commission-payouts'], queryFn: () => api<any>('/commissions/payouts') });

  const doctorList = doctors.data?.data || doctors.data || [];
  const serviceList = services.data?.data || services.data || [];
  const ruleList = rules.data?.data || rules.data || [];
  const payoutList = payouts.data?.data || payouts.data || [];
  const refresh = () => { qc.invalidateQueries({ queryKey: ['commission-rules'] }); qc.invalidateQueries({ queryKey: ['commission-summary'] }); qc.invalidateQueries({ queryKey: ['commission-entries'] }); qc.invalidateQueries({ queryKey: ['commission-payouts'] }); };

  const createRule = useMutation({ mutationFn: () => api('/commissions/rules', { method: 'POST', body: { ...rule, service_id: rule.service_id || null, effective_to: rule.effective_to || null, rate: Number(rule.rate) } }), onSuccess: () => { refresh(); setRuleOpen(false); }, onError: setError });
  const createPayout = useMutation({ mutationFn: () => api('/commissions/payouts', { method: 'POST', body: { ...payout, amount: Number(payout.amount) } }), onSuccess: () => { refresh(); setPayoutOpen(false); }, onError: setError });
  const deleteRule = useMutation({ mutationFn: (id: string) => api(`/commissions/rules/${id}`, { method: 'DELETE' }), onSuccess: refresh, onError: setError });

  const canManage = can('staff.update');
  const tabs = [['summary', 'المستحقات'], ['rules', 'قواعد العمولات'], ['entries', 'القيود'], ['payouts', 'المدفوعات']] as const;

  return (
    <div className="space-y-4">
      <PageHeader title="عمولات الأطباء" subtitle={`احتساب المستحقات والمدفوعات${branch ? ` — ${branch.name}` : ''}`} action={canManage && <Button size="sm" onClick={() => setRuleOpen(true)}><Plus size={14} /> قاعدة عمولة</Button>} />
      {error ? <ErrorBox error={error} /> : null}
      <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
        {tabs.map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('whitespace-nowrap px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
      </div>

      {tab === 'summary' && <>
        <Card><div className="grid gap-3 sm:grid-cols-4">
          <Field label="من"><Input type="date" value={range.date_from} onChange={(e) => setRange({ ...range, date_from: e.target.value })} /></Field>
          <Field label="إلى"><Input type="date" value={range.date_to} onChange={(e) => setRange({ ...range, date_to: e.target.value })} /></Field>
          <Field label="الطبيب"><Select value={range.doctor_user_id} onChange={(e) => setRange({ ...range, doctor_user_id: e.target.value })}><option value="">الكل</option>{doctorList.map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}</Select></Field>
          <div className="flex items-end"><Button variant="outline" className="w-full" onClick={() => summary.refetch()}>تحديث</Button></div>
        </div></Card>
        <div className="grid gap-3 sm:grid-cols-2">
          <Card><p className="text-xs text-slate-500">إجمالي المستحق</p><p className="mt-2 text-2xl font-bold text-brand-800">{money(summary.data?.totals?.accrued || 0)}</p></Card>
          <Card><p className="text-xs text-slate-500">إجمالي المدفوع</p><p className="mt-2 text-2xl font-bold text-emerald-700">{money(summary.data?.totals?.paid || 0)}</p></Card>
        </div>
        <Card title="المستحقات حسب الطبيب" action={canManage && <Button size="sm" variant="outline" onClick={() => setPayoutOpen(true)}><HandCoins size={14} /> تسجيل صرف</Button>}>
          {summary.isLoading ? <Spinner /> : !(summary.data?.doctors || []).length ? <Empty title="لا عمولات في الفترة" hint="تظهر العمولات بعد تسجيل دفعات على فواتير مرتبطة بأطباء لديهم قواعد سارية." /> : (
            <Table headers={['الطبيب', 'القيود', 'المستحق', 'المدفوع', 'المتبقي']}>
              {(summary.data?.doctors || []).map((d: any) => <tr key={d.doctor_user_id} className="text-xs"><td className="px-3 py-3 font-semibold">{d.doctor?.name || '—'}</td><td className="px-3 py-3">{d.entries}</td><td className="px-3 py-3">{money(d.accrued)}</td><td className="px-3 py-3">{money(d.paid)}</td><td className="px-3 py-3 font-semibold text-brand-800">{money(d.outstanding)}</td></tr>)}
            </Table>
          )}
        </Card>
      </>}

      {tab === 'rules' && <Card title="قواعد العمولات" action={canManage && <Button size="sm" onClick={() => setRuleOpen(true)}><Plus size={14} /> قاعدة</Button>}>
        {rules.isLoading ? <Spinner /> : !ruleList.length ? <Empty title="لا قواعد عمولات" hint="أضف قاعدة لكل طبيب، ويمكن تخصيصها لخدمة معينة." /> : (
          <Table headers={['الطبيب', 'الخدمة', 'الأساس', 'النسبة/القيمة', 'من', 'إلى', '']}>
            {ruleList.map((r: any) => <tr key={r.id} className="text-xs"><td className="px-3 py-3 font-semibold">{r.doctor?.name}</td><td className="px-3 py-3">{r.service?.name || 'كل الخدمات'}</td><td className="px-3 py-3">{labelBasis(r.calculation_basis)}</td><td className="px-3 py-3">{r.calculation_basis === 'fixed_per_item' ? money(r.rate) : `${Number(r.rate)}%`}</td><td className="px-3 py-3">{dateOnly(r.effective_from)}</td><td className="px-3 py-3">{r.effective_to ? dateOnly(r.effective_to) : 'مفتوحة'}</td><td className="px-3 py-3">{canManage && <Button size="sm" variant="ghost" onClick={() => deleteRule.mutate(r.id)}>حذف</Button>}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'entries' && <Card title="قيود العمولات">
        {entries.isLoading ? <Spinner /> : !(entries.data?.items || []).length ? <Empty title="لا قيود" /> : (
          <Table headers={['التاريخ', 'الطبيب', 'الفاتورة', 'الأساس', 'العمولة', 'الحالة']}>
            {(entries.data?.items || []).map((e: any) => <tr key={e.id} className="text-xs"><td className="px-3 py-3">{dateOnly(e.created_at)}</td><td className="px-3 py-3">{e.doctor?.name}</td><td className="px-3 py-3">{e.invoice_item?.invoice?.invoice_number || '—'}</td><td className="px-3 py-3">{money(e.basis_amount)}</td><td className="px-3 py-3 font-semibold">{money(e.commission_amount)}</td><td className="px-3 py-3"><Badge tone={e.status === 'accrued' ? 'amber' : 'green'}>{e.status === 'accrued' ? 'مستحق' : e.status}</Badge></td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'payouts' && <Card title="سجل الصرف" action={canManage && <Button size="sm" onClick={() => setPayoutOpen(true)}><Plus size={14} /> صرف</Button>}>
        {payouts.isLoading ? <Spinner /> : !payoutList.length ? <Empty title="لا مدفوعات عمولات" /> : (
          <Table headers={['الطبيب', 'الفترة', 'المبلغ', 'الحالة', 'تاريخ الصرف', 'ملاحظات']}>
            {payoutList.map((p: any) => <tr key={p.id} className="text-xs"><td className="px-3 py-3 font-semibold">{p.doctor?.name}</td><td className="px-3 py-3">{dateOnly(p.period_start)} — {dateOnly(p.period_end)}</td><td className="px-3 py-3">{money(p.amount)}</td><td className="px-3 py-3"><Badge tone="green">مدفوع</Badge></td><td className="px-3 py-3">{dateOnly(p.paid_at)}</td><td className="px-3 py-3">{p.notes || '—'}</td></tr>)}
          </Table>
        )}
      </Card>}

      <Modal open={ruleOpen} onClose={() => setRuleOpen(false)} title="قاعدة عمولة" footer={<><Button variant="outline" onClick={() => setRuleOpen(false)}>إلغاء</Button><Button disabled={!rule.doctor_user_id || !rule.rate || createRule.isPending} onClick={() => createRule.mutate()}>حفظ</Button></>}>
        <div className="space-y-3">
          <Field label="الطبيب"><Select value={rule.doctor_user_id} onChange={(e) => setRule({ ...rule, doctor_user_id: e.target.value })}><option value="">اختر</option>{doctorList.map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}</Select></Field>
          <Field label="الخدمة (اختياري)"><Select value={rule.service_id} onChange={(e) => setRule({ ...rule, service_id: e.target.value })}><option value="">كل الخدمات</option>{serviceList.map((s: any) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="الأساس"><Select value={rule.calculation_basis} onChange={(e) => setRule({ ...rule, calculation_basis: e.target.value })}><option value="percent_of_paid">نسبة من المدفوع</option><option value="percent_of_billed">نسبة من المفوتر</option><option value="fixed_per_item">مبلغ ثابت لكل بند</option></Select></Field>
            <Field label={rule.calculation_basis === 'fixed_per_item' ? 'المبلغ' : 'النسبة %'}><Input type="number" min={0} step="0.01" value={rule.rate} onChange={(e) => setRule({ ...rule, rate: e.target.value })} /></Field>
            <Field label="سارية من"><Input type="date" value={rule.effective_from} onChange={(e) => setRule({ ...rule, effective_from: e.target.value })} /></Field>
            <Field label="سارية إلى"><Input type="date" value={rule.effective_to} onChange={(e) => setRule({ ...rule, effective_to: e.target.value })} /></Field>
          </div>
        </div>
      </Modal>

      <Modal open={payoutOpen} onClose={() => setPayoutOpen(false)} title="تسجيل صرف عمولة" footer={<><Button variant="outline" onClick={() => setPayoutOpen(false)}>إلغاء</Button><Button disabled={!payout.doctor_user_id || !payout.amount || createPayout.isPending} onClick={() => createPayout.mutate()}>حفظ</Button></>}>
        <div className="space-y-3">
          <Field label="الطبيب"><Select value={payout.doctor_user_id} onChange={(e) => setPayout({ ...payout, doctor_user_id: e.target.value })}><option value="">اختر</option>{doctorList.map((d: any) => <option key={d.id} value={d.id}>{d.name}</option>)}</Select></Field>
          <div className="grid gap-3 sm:grid-cols-2"><Field label="من"><Input type="date" value={payout.period_start} onChange={(e) => setPayout({ ...payout, period_start: e.target.value })} /></Field><Field label="إلى"><Input type="date" value={payout.period_end} onChange={(e) => setPayout({ ...payout, period_end: e.target.value })} /></Field></div>
          <Field label="المبلغ"><Input type="number" min={0.01} step="0.01" value={payout.amount} onChange={(e) => setPayout({ ...payout, amount: e.target.value })} /></Field>
          <Field label="ملاحظات"><Input value={payout.notes} onChange={(e) => setPayout({ ...payout, notes: e.target.value })} /></Field>
        </div>
      </Modal>
    </div>
  );
}

function labelBasis(value: string) {
  return value === 'percent_of_paid' ? 'من المدفوع' : value === 'percent_of_billed' ? 'من المفوتر' : 'ثابت لكل بند';
}
