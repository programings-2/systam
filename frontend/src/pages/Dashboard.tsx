import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, CalendarDays, Clock3, Plus, Users } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { Badge, Button, Card, Empty, PageHeader, Spinner, Stat, Table } from '../components/ui';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateTime, label, money, timeOnly } from '../lib/format';

export default function Dashboard() {
  const { tenant } = useAuth();
  const navigate = useNavigate();
  const { data, isLoading } = useQuery({ queryKey: ['dashboard'], queryFn: () => api<any>('/dashboard/overview') });

  if (isLoading) return <Spinner />;

  const appointments = data?.appointments_today || [];
  const visits = data?.in_progress_visits || [];

  return (
    <div className="space-y-6">
      <PageHeader title={`صباح الخير، ${tenant?.name || ''}`} subtitle={new Date().toLocaleDateString('ar-YE', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}
        action={<Button onClick={() => navigate('/appointments?new=1')}><Plus size={16} /> موعد جديد</Button>} />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label="مواعيد اليوم" value={data?.appointments_today_count ?? 0} hint="مواعيد الفرع النشط" />
        <Stat label="بانتظار الكشف" value={data?.waiting_count ?? 0} hint="تم تسجيل وصولهم" tone="amber" />
        <Stat label="زيارات قيد الكشف" value={visits.length} hint="سجلات سريرية مفتوحة" tone="blue" />
        <Stat label="مرضى جدد هذا الشهر" value={data?.new_patients_month ?? 0} hint="خلال 30 يوماً" tone="rose" />
      </div>

      <div className="grid gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2" title="مواعيد اليوم" action={<Link to="/appointments" className="text-xs font-medium text-brand-700">عرض الكل</Link>}>
          {appointments.length === 0 ? (
            <Empty title="لا توجد مواعيد اليوم" hint="ابدأ بحجز موعد جديد أو راجع تقويم الأسبوع." action={<Button size="sm" variant="outline" onClick={() => navigate('/appointments?new=1')}>حجز موعد</Button>} />
          ) : (
            <Table headers={['الوقت', 'المريض', 'الطبيب', 'الحالة', 'إجراء']}>
              {appointments.map((a: any) => (
                <tr key={a.id} className="text-xs">
                  <td className="px-3 py-3 font-semibold text-slate-700">{timeOnly(a.starts_at)}</td>
                  <td className="px-3 py-3">{a.patient ? [a.patient.first_name, a.patient.last_name].join(' ') : '—'}<p className="text-[10px] text-slate-400">{a.patient?.medical_record_no}</p></td>
                  <td className="px-3 py-3 text-slate-500">{a.doctor?.name || '—'}</td>
                  <td className="px-3 py-3"><Badge tone={a.status === 'checked_in' ? 'amber' : a.status === 'in_progress' ? 'blue' : 'teal'}>{label(a.status)}</Badge></td>
                  <td className="px-3 py-3">
                    <Button size="sm" variant="outline" onClick={() => navigate(`/appointments?open=${a.id}`)}>فتح</Button>
                  </td>
                </tr>
              ))}
            </Table>
          )}
        </Card>

        <Card title="زيارات قيد الكشف">
          {visits.length === 0 ? <Empty title="لا توجد زيارات مفتوحة" hint="تبدأ الزيارة عند تحويل موعد إلى كشف." /> : (
            <div className="space-y-3">
              {visits.map((v: any) => (
                <Link key={v.id} to={`/visits/${v.id}`} className="flex items-center justify-between rounded-xl border border-slate-100 p-3 hover:bg-slate-50">
                  <div>
                    <p className="text-sm font-medium text-slate-700">{v.patient ? [v.patient.first_name, v.patient.last_name].join(' ') : v.visit_number}</p>
                    <p className="text-[11px] text-slate-400">{v.chief_complaint || 'بدون شكوى مسجلة'} • {timeOnly(v.started_at)}</p>
                  </div>
                  <ArrowLeft size={16} className="text-slate-400" />
                </Link>
              ))}
            </div>
          )}
        </Card>
      </div>

      <div className="grid gap-4 sm:grid-cols-3">
        <Link to="/patients" className="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-brand-300">
          <Users className="text-brand-700" size={22} /><p className="mt-3 text-sm font-semibold">إدارة المرضى</p><p className="mt-1 text-xs text-slate-500">بحث، ملفات طبية، مخطط أسنان، وموافقات.</p>
        </Link>
        <Link to="/billing" className="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-brand-300">
          <Clock3 className="text-brand-700" size={22} /><p className="mt-3 text-sm font-semibold">الفواتير والتحصيل</p><p className="mt-1 text-xs text-slate-500">إصدار فاتورة، تسجيل دفعة، وطباعة PDF.</p>
        </Link>
        <Link to="/reports" className="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:border-brand-300">
          <CalendarDays className="text-brand-700" size={22} /><p className="mt-3 text-sm font-semibold">التقارير</p><p className="mt-1 text-xs text-slate-500">الإيرادات، المواعيد، والنشاط السريري.</p>
        </Link>
      </div>
    </div>
  );
}
