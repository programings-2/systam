import { useQuery } from '@tanstack/react-query';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, ErrorBox, Field, Input, PageHeader, Select, Spinner, Stat, Table, cn } from '../components/ui';
import { api } from '../lib/api';
import { dateOnly, label, money } from '../lib/format';

export default function Reports() {
  const [tab, setTab] = useState<'overview' | 'revenue' | 'appointments' | 'clinical' | 'inventory'>('overview');
  const [from, setFrom] = useState(() => { const d = new Date(); d.setDate(d.getDate() - 30); return d.toISOString().slice(0, 10); });
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10));
  const [error, setError] = useState<unknown>(null);
  const query = useQuery({ queryKey: ['report', tab, from, to], queryFn: () => api<any>(`/reports/${tab === 'overview' ? 'overview' : tab === 'clinical' ? 'clinical-activity' : tab}`, { query: { from, to } }) });

  const exportCsv = async () => {
    try {
      const blob = await api<Blob>('/reports/exports', { method: 'POST', body: { type: tab === 'overview' ? 'revenue' : tab === 'clinical' ? 'clinical' : tab, from, to } });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a'); a.href = url; a.download = `${tab}-${from}.csv`; a.click(); URL.revokeObjectURL(url);
    } catch (e) { setError(e); }
  };

  const tabs = [['overview', 'نظرة عامة'], ['revenue', 'الإيرادات'], ['appointments', 'المواعيد'], ['clinical', 'النشاط السريري'], ['inventory', 'المخزون']] as const;
  const d = query.data;

  return (
    <div className="space-y-4">
      <PageHeader title="التقارير والتحليلات" subtitle="مؤشرات تشغيلية ومالية قابلة للتصدير"
        action={<Button variant="outline" onClick={exportCsv}><Download size={15} /> تصدير CSV</Button>} />
      <Card>
        <div className="flex flex-wrap items-end gap-2">
          <Field label="من"><Input type="date" value={from} onChange={(e) => setFrom(e.target.value)} /></Field>
          <Field label="إلى"><Input type="date" value={to} onChange={(e) => setTo(e.target.value)} /></Field>
        </div>
      </Card>
      <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
        {tabs.map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('whitespace-nowrap px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
      </div>
      {error ? <ErrorBox error={error} /> : null}
      {query.error && <ErrorBox error={query.error} />}
      {query.isLoading ? <Spinner /> : !d ? <ErrorBox error="لا بيانات" /> : (
        <>
          {tab === 'overview' && <>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <Stat label="المواعيد" value={d.appointments?.total ?? 0} hint={`حضور ${d.appointments?.attendance_rate ?? '—'}%`} />
              <Stat label="مرضى جدد" value={d.patients?.new ?? 0} tone="blue" />
              <Stat label="المحصّل الصافي" value={money(d.finance?.net_collected)} tone="amber" />
              <Stat label="المستحق" value={money(d.finance?.outstanding)} tone="rose" />
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
              <Card title="المواعيد حسب الحالة"><Table headers={['الحالة', 'العدد']}>{(d.appointments?.by_status || []).map((r: any) => <tr key={r.status} className="text-xs"><td className="px-3 py-3">{label(r.status)}</td><td className="px-3 py-3">{r.count}</td></tr>)}</Table></Card>
              <Card title="الملخص المالي">
                <dl className="space-y-2 text-xs">{[['المفوتر', d.finance?.invoiced], ['المحصّل', d.finance?.collected], ['المرتجعات', d.finance?.refunds], ['الصافي', d.finance?.net_collected], ['المستحق', d.finance?.outstanding]].map(([k, v]) => <div key={k as string} className="flex justify-between border-b border-slate-50 pb-1"><dt className="text-slate-400">{k}</dt><dd className="font-semibold">{money(v as any)}</dd></div>)}</dl>
              </Card>
            </div>
          </>}
          {tab === 'revenue' && <>
            <div className="grid gap-4 sm:grid-cols-3"><Stat label="الإيراد الإجمالي" value={money(d.total ?? d.summary?.total ?? 0)} /><Stat label="عدد المدفوعات" value={d.payments_count ?? d.count ?? 0} tone="blue" /><Stat label="متوسط الدفعة" value={money(d.average ?? d.summary?.average ?? 0)} tone="amber" /></div>
            <Card title="الإيراد حسب الطريقة"><Table headers={['الطريقة', 'المبلغ', 'العدد']}>{(d.by_method || d.methods || []).map((r: any) => <tr key={r.method} className="text-xs"><td className="px-3 py-3">{label(r.method)}</td><td className="px-3 py-3">{money(r.total)}</td><td className="px-3 py-3">{r.count}</td></tr>)}</Table></Card>
            {Array.isArray(d.by_day) && <Card title="الإيراد اليومي"><Table headers={['اليوم', 'المبلغ']}>{d.by_day.map((r: any) => <tr key={r.date} className="text-xs"><td className="px-3 py-3">{dateOnly(r.date)}</td><td className="px-3 py-3">{money(r.total)}</td></tr>)}</Table></Card>}
          </>}
          {tab === 'appointments' && <>
            <div className="grid gap-4 sm:grid-cols-4"><Stat label="الإجمالي" value={d.total ?? 0} /><Stat label="مكتمل" value={d.completed ?? 0} tone="blue" /><Stat label="لم يحضر" value={d.no_show ?? 0} tone="rose" /><Stat label="نسبة الحضور" value={`${d.attendance_rate ?? '—'}%`} tone="amber" /></div>
            <Card title="حسب الحالة"><Table headers={['الحالة', 'العدد']}>{(d.by_status || []).map((r: any) => <tr key={r.status} className="text-xs"><td className="px-3 py-3">{label(r.status)}</td><td className="px-3 py-3">{r.count}</td></tr>)}</Table></Card>
          </>}
          {tab === 'clinical' && <>
            <div className="grid gap-4 sm:grid-cols-3"><Stat label="الزيارات" value={d.visits?.total ?? d.total_visits ?? 0} /><Stat label="متوسط المدة (د)" value={d.visits?.avg_duration_minutes ?? d.avg_duration ?? '—'} tone="blue" /><Stat label="الخطط المعتمدة" value={d.treatment_plans?.approved ?? d.approved_plans ?? 0} tone="amber" /></div>
            {Array.isArray(d.by_diagnosis) && <Card title="التشخيصات"><Table headers={['التشخيص', 'العدد']}>{d.by_diagnosis.map((r: any) => <tr key={r.name} className="text-xs"><td className="px-3 py-3">{r.name}</td><td className="px-3 py-3">{r.count}</td></tr>)}</Table></Card>}
          </>}
          {tab === 'inventory' && <>
            <div className="grid gap-4 sm:grid-cols-3"><Stat label="قيمة المخزون" value={money(d.total_value ?? d.value ?? 0)} /><Stat label="أصناف منخفضة" value={d.low_stock_count ?? 0} tone="rose" /><Stat label="أصناف" value={d.items_count ?? d.items?.length ?? 0} tone="blue" /></div>
            {Array.isArray(d.stock) && <Card title="تفاصيل المخزون"><Table headers={['الصنف', 'الكمية', 'القيمة']}>{d.stock.map((s: any) => <tr key={s.item_id || s.sku} className="text-xs"><td className="px-3 py-3">{s.name}</td><td className="px-3 py-3">{s.quantity}</td><td className="px-3 py-3">{money(s.value)}</td></tr>)}</Table></Card>}
          </>}
        </>
      )}
    </div>
  );
}
