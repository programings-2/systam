import { Activity, ArrowLeft, CalendarDays, CheckCircle2, FileText, FlaskConical, ShieldCheck, Users } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { Link, Navigate } from 'react-router-dom';
import { Button, Card, Spinner } from '../components/ui';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { money } from '../lib/format';

const features = [
  { icon: CalendarDays, title: 'مواعيد واستقبال', text: 'تقويم، منع تعارض الأطباء والكراسي، قائمة انتظار، وتسجيل وصول.' },
  { icon: FileText, title: 'سجل سريري موقّع', text: 'زيارات، تشخيصات، مخطط أسنان تفاعلي، Amendments، ووصفات.' },
  { icon: Users, title: 'بوابة المرضى', text: 'مواعيد، خطط معتمدة، فواتير وإيصالات ومستندات منشورة.' },
  { icon: FlaskConical, title: 'مختبر ومخزون', text: 'حالات مختبر وتنبيهات تأخير، مخزون ومشتريات وحدود إعادة الطلب.' },
  { icon: ShieldCheck, title: 'عزل وأمان', text: 'عزل كامل لكل عيادة وفرع، صلاحيات دقيقة، وسجل تدقيق.' },
  { icon: CheckCircle2, title: 'تقارير واشتراكات', text: 'مؤشرات مالية وتشغيلية، تصدير محكوم، وخطط SaaS قابلة للتعديل.' },
];

export default function Landing() {
  const { session } = useAuth();
  const plans = useQuery({ queryKey: ['public-plans'], queryFn: () => api<any>('/plans') });
  const list = plans.data?.data || plans.data || [];

  if (session) {
    const target = session.memberships.length === 0 && session.platform?.is_staff ? '/platform' : '/dashboard';
    return <Navigate to={target} replace />;
  }

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="border-b border-slate-200 bg-white/90 backdrop-blur">
        <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-4">
          <div className="flex items-center gap-3">
            <div className="flex h-10 w-10 items-center justify-center rounded-2xl bg-brand-800 text-white"><Activity size={20} /></div>
            <div><p className="text-base font-bold text-slate-900">SQURTX</p><p className="text-[10px] text-slate-400">Dental Cloud</p></div>
          </div>
          <nav className="flex items-center gap-2 text-sm">
            <Link to="/login" className="rounded-xl px-3 py-2 text-slate-600 hover:bg-slate-100">دخول</Link>
            <Link to="/register"><Button size="sm">ابدأ الآن</Button></Link>
          </nav>
        </div>
      </header>

      <section className="relative overflow-hidden bg-gradient-to-br from-brand-900 via-brand-800 to-brand-700 text-white">
        <div className="absolute -left-24 -top-24 h-96 w-96 rounded-full bg-white/5" />
        <div className="absolute -bottom-32 -right-16 h-96 w-96 rounded-full bg-brand-500/20" />
        <div className="relative mx-auto grid max-w-6xl gap-10 px-5 py-20 lg:grid-cols-2 lg:items-center">
          <div>
            <span className="rounded-full bg-white/10 px-3 py-1 text-[11px] text-white/80">منصة سعودية لإدارة عيادات الأسنان</span>
            <h1 className="mt-5 text-4xl font-bold leading-[1.35]">عيادتك كلها في نظام واحد<br />من الاستقبال إلى التحصيل</h1>
            <p className="mt-5 max-w-xl text-sm leading-8 text-white/70">SQURTX Dental Cloud يجمع المواعيد والسجل السريري والمخطط السني والفوترة والصندوق والمختبر والمخزون والتقارير، مع عزل بيانات كل عيادة وفرع وصلاحيات دقيقة.</p>
            <div className="mt-8 flex flex-wrap gap-3">
              <Link to="/register"><Button size="md">أسّس عيادتك <ArrowLeft size={16} /></Button></Link>
              <Link to="/login"><Button size="md" variant="outline" className="border-white/30 bg-white/5 text-white hover:bg-white/10">لدي حساب</Button></Link>
            </div>
            <div className="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-[11px] text-white/60">
              <span>• تجربة مجانية</span><span>• بدون بطاقة</span><span>• ترقية فورية</span><span>• دعم فني</span>
            </div>
          </div>
          <div className="rounded-3xl border border-white/10 bg-white/5 p-4 shadow-2xl backdrop-blur">
            <div className="rounded-2xl bg-white p-5 text-slate-800">
              <div className="flex items-center justify-between border-b border-slate-100 pb-3"><p className="text-sm font-bold">لوحة العيادة</p><span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] text-emerald-700">مباشر</span></div>
              <div className="mt-4 grid grid-cols-2 gap-3 text-xs">
                <div className="rounded-xl bg-slate-50 p-3"><p className="text-slate-400">مواعيد اليوم</p><p className="mt-1 text-2xl font-bold">18</p></div>
                <div className="rounded-xl bg-brand-50 p-3"><p className="text-brand-700/70">محصّل اليوم</p><p className="mt-1 text-lg font-bold text-brand-800">YER 245,000</p></div>
                <div className="rounded-xl bg-slate-50 p-3"><p className="text-slate-400">مرضى جدد</p><p className="mt-1 text-2xl font-bold">6</p></div>
                <div className="rounded-xl bg-slate-50 p-3"><p className="text-slate-400">مستحقات</p><p className="mt-1 text-lg font-bold text-rose-600">YER 82,000</p></div>
              </div>
              <div className="mt-4 space-y-2 text-[11px]">
                <div className="flex justify-between rounded-lg bg-slate-50 px-3 py-2"><span>10:30 — محمد صالح</span><span className="text-brand-700">حشوة</span></div>
                <div className="flex justify-between rounded-lg bg-slate-50 px-3 py-2"><span>11:15 — سارة أحمد</span><span className="text-brand-700">تنظيف</span></div>
                <div className="flex justify-between rounded-lg bg-slate-50 px-3 py-2"><span>12:00 — خالد عمر</span><span className="text-amber-600">بانتظار الوصول</span></div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-16">
        <div className="text-center"><h2 className="text-2xl font-bold text-slate-900">كل ما تحتاجه العيادة</h2><p className="mt-2 text-sm text-slate-500">وحدات مترابطة تعمل معاً دون إدخال مزدوج.</p></div>
        <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {features.map((f) => <Card key={f.title}><div className="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><f.icon size={20} /></div><p className="mt-3 text-sm font-bold text-slate-800">{f.title}</p><p className="mt-1 text-xs leading-6 text-slate-500">{f.text}</p></Card>)}
        </div>
      </section>

      <section className="bg-white py-16">
        <div className="mx-auto max-w-6xl px-5">
          <div className="text-center"><h2 className="text-2xl font-bold text-slate-900">خطط تناسب حجم عيادتك</h2><p className="mt-2 text-sm text-slate-500">أسعار وحدود قابلة للتعديل من إدارة المنصة. اشتراك شهري أو سنوي.</p></div>
          {plans.isLoading ? <Spinner /> : (
            <div className="mt-8 grid gap-4 lg:grid-cols-3">
              {list.map((p: any, idx: number) => (
                <div key={p.id} className={`rounded-2xl border p-6 ${idx === 1 ? 'border-brand-300 bg-brand-50/50 shadow-lg' : 'border-slate-200 bg-white'}`}>
                  <div className="flex items-center justify-between"><p className="text-lg font-bold text-slate-900">{p.name}</p>{idx === 1 && <span className="rounded-full bg-brand-700 px-2 py-0.5 text-[10px] text-white">الأكثر اختياراً</span>}</div>
                  <p className="mt-1 min-h-10 text-xs leading-5 text-slate-500">{p.description}</p>
                  <p className="mt-4 text-3xl font-bold text-brand-800">{money(p.price, p.currency)}<span className="text-xs font-normal text-slate-400"> / {p.billing_interval === 'yearly' ? 'سنوي' : 'شهري'}</span></p>
                  <ul className="mt-4 space-y-2 text-xs text-slate-600">
                    {Object.entries(p.features || {}).slice(0, 6).map(([k, v]) => <li key={k} className="flex items-center gap-2"><CheckCircle2 size={14} className="text-emerald-600" /><span>{featureLabel(k)}: {typeof v === 'boolean' ? (v ? 'متاح' : 'غير متاح') : String(v)}</span></li>)}
                  </ul>
                  <Link to={`/register?plan=${p.code}`} className="mt-6 block"><Button className="w-full" variant={idx === 1 ? 'primary' : 'outline'}>ابدأ بهذه الخطة</Button></Link>
                </div>
              ))}
            </div>
          )}
        </div>
      </section>

      <footer className="border-t border-slate-200 bg-slate-50 py-8">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-5 text-xs text-slate-500">
          <p>© {new Date().getFullYear()} SQURTX. جميع الحقوق محفوظة.</p>
          <div className="flex gap-4"><Link to="/login" className="hover:text-brand-700">دخول العيادة</Link><Link to="/portal/login" className="hover:text-brand-700">بوابة المريض</Link><Link to="/register" className="hover:text-brand-700">تسجيل عيادة</Link></div>
        </div>
      </footer>
    </div>
  );
}

function featureLabel(key: string) {
  const map: Record<string, string> = { branches: 'الفروع', users: 'المستخدمون', doctors: 'الأطباء', patients: 'المرضى', storage_mb: 'التخزين MB', sms_reminders: 'تذكيرات SMS', patient_portal: 'بوابة المريض', reports: 'التقارير', lab: 'المختبر', inventory: 'المخزون', integrations: 'التكاملات' };
  return map[key] || key;
}
