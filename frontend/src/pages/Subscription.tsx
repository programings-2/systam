import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, CreditCard } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Modal, PageHeader, Spinner, Table } from '../components/ui';
import { api } from '../lib/api';
import { dateOnly, dateTime, label, money } from '../lib/format';

export default function Subscription() {
  const [changeOpen, setChangeOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const qc = useQueryClient();
  const { data, isLoading, error: loadError } = useQuery({ queryKey: ['subscription'], queryFn: () => api<any>('/subscription') });
  const { data: plans } = useQuery({ queryKey: ['subscription-plans'], queryFn: () => api<any>('/subscription/plans') });
  const { data: invoices } = useQuery({ queryKey: ['subscription-invoices'], queryFn: () => api<any>('/subscription/invoices') });

  const refresh = () => { qc.invalidateQueries({ queryKey: ['subscription'] }); qc.invalidateQueries({ queryKey: ['subscription-invoices'] }); };
  const change = useMutation({ mutationFn: (planId: string) => api('/subscription/change-plan', { method: 'POST', body: { plan_id: planId } }), onSuccess: () => { refresh(); setChangeOpen(false); }, onError: setError });
  const cancel = useMutation({ mutationFn: () => api('/subscription/cancel', { method: 'POST' }), onSuccess: refresh, onError: setError });

  if (isLoading) return <Spinner />;
  if (loadError) return <ErrorBox error={loadError} />;
  const sub = data?.subscription;
  const plan = sub?.plan || data?.plan;
  const planList = plans?.data || plans || [];
  const invList = invoices?.data || invoices || [];

  return (
    <div className="space-y-5">
      <PageHeader title="الاشتراك والخطة" subtitle="خطة SQURTX، الاستحقاقات، والفواتير" action={<Button variant="outline" onClick={() => setChangeOpen(true)}><CreditCard size={15} /> تغيير الخطة</Button>} />
      {error ? <ErrorBox error={error} /> : null}
      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2" title="الخطة الحالية">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div><p className="text-2xl font-bold text-brand-800">{plan?.name}</p><p className="mt-1 text-xs text-slate-500">{plan?.description}</p><p className="mt-2 whitespace-nowrap text-lg font-semibold">{money(plan?.price, plan?.currency)} <span className="text-xs font-normal text-slate-400">/ {plan?.billing_interval === 'monthly' ? 'شهرياً' : 'سنوياً'}</span></p></div>
            <Badge tone={sub?.status === 'active' || sub?.status === 'trialing' ? 'green' : 'rose'}>{label(sub?.status)}</Badge>
          </div>
          <div className="mt-4 grid gap-2 text-xs sm:grid-cols-2">
            <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">بداية الفترة</span><span>{dateOnly(sub?.current_period_start)}</span></div>
            <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">نهاية الفترة</span><span>{dateOnly(sub?.current_period_end)}</span></div>
            <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">تجديد تلقائي</span><span>{sub?.cancel_at_period_end ? 'سيتوقف' : 'نعم'}</span></div>
            <div className="flex justify-between rounded-lg bg-slate-50 p-3"><span className="text-slate-400">نهاية التجربة</span><span>{dateOnly(sub?.trial_ends_at)}</span></div>
          </div>
          {!sub?.cancel_at_period_end && <Button variant="ghost" className="mt-3 text-rose-600" onClick={() => cancel.mutate()}>إلغاء التجديد في نهاية الفترة</Button>}
        </Card>
        <Card title="الاستحقاقات">
          <ul className="space-y-2 text-xs">
            {plan?.features && Object.entries(plan.features).map(([k, v]) => (
              <li key={k} className="flex items-center justify-between border-b border-slate-50 pb-1"><span className="text-slate-500">{featureLabel(k)}</span><span className="font-medium">{typeof v === 'boolean' ? (v ? <CheckCircle2 size={15} className="text-emerald-600" /> : '—') : String(v)}</span></li>
            ))}
          </ul>
        </Card>
      </div>

      <Card title="فواتير الاشتراك">
        {!invList.length ? <Empty title="لا فواتير اشتراك" /> : (
          <Table headers={['الرقم', 'المبلغ', 'الحالة', 'الإصدار', 'الاستحقاق']}>
            {invList.map((i: any) => <tr key={i.id} className="text-xs"><td className="px-3 py-3 font-mono">{i.invoice_number}</td><td className="px-3 py-3">{money(i.total, i.currency)}</td><td className="px-3 py-3"><Badge>{label(i.status)}</Badge></td><td className="px-3 py-3">{dateTime(i.issued_at)}</td><td className="px-3 py-3">{dateOnly(i.due_at)}</td></tr>)}
          </Table>
        )}
      </Card>

      <Modal open={changeOpen} onClose={() => setChangeOpen(false)} title="تغيير خطة الاشتراك" wide footer={<Button variant="outline" onClick={() => setChangeOpen(false)}>إغلاق</Button>}>
        <div className="grid gap-3 sm:grid-cols-3">
          {planList.map((p: any) => (
            <div key={p.id} className={`rounded-2xl border p-4 ${p.id === plan?.id ? 'border-brand-500 bg-brand-50' : 'border-slate-200'}`}>
              <p className="text-sm font-bold">{p.name}</p><p className="mt-1 text-xs text-slate-500">{p.description}</p>
              <p className="mt-3 text-lg font-semibold">{money(p.price, p.currency)}</p>
              <Button size="sm" className="mt-3 w-full" variant={p.id === plan?.id ? 'outline' : 'primary'} disabled={p.id === plan?.id || change.isPending} onClick={() => change.mutate(p.id)}>{p.id === plan?.id ? 'الخطة الحالية' : 'اختيار'}</Button>
            </div>
          ))}
        </div>
      </Modal>
    </div>
  );
}

function featureLabel(key: string) {
  const map: Record<string, string> = { branches: 'الفروع', users: 'المستخدمون', doctors: 'الأطباء', patients: 'المرضى', storage_mb: 'التخزين (MB)', sms_reminders: 'تذكيرات SMS', patient_portal: 'بوابة المريض', reports: 'التقارير', lab: 'المختبر', inventory: 'المخزون', integrations: 'التكاملات' };
  return map[key] || key;
}
