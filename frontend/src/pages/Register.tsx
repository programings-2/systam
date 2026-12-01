import { Activity, ArrowLeft, Building2, CheckCircle2, Lock, Mail, Phone, User } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Button, ErrorBox, Field, Input, Select } from '../components/ui';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';

export default function Register() {
  const [params] = useSearchParams();
  const { login } = useAuth();
  const navigate = useNavigate();
  const [form, setForm] = useState<any>({ clinic_name: '', branch_name: 'الفرع الرئيسي', owner_name: '', owner_email: '', owner_phone: '', owner_password: '', owner_password_confirmation: '', currency: 'YER', timezone: 'Asia/Aden', plan_code: params.get('plan') || 'starter' });
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(false);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setError(null); setLoading(true);
    try {
      await api('/auth/register', { method: 'POST', body: form });
      await login(form.owner_email, form.owner_password);
      navigate('/dashboard');
    } catch (err) {
      setError(err);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="min-h-screen bg-slate-50">
      <header className="border-b border-slate-200 bg-white"><div className="mx-auto flex max-w-5xl items-center justify-between px-5 py-4"><Link to="/" className="flex items-center gap-2 text-brand-800"><Activity size={22} /><span className="font-bold">SQURTX Dental Cloud</span></Link><Link to="/login" className="text-sm text-slate-600 hover:text-brand-700">لدي حساب</Link></div></header>
      <div className="mx-auto grid max-w-5xl gap-8 px-5 py-10 lg:grid-cols-5">
        <div className="lg:col-span-3">
          <h1 className="text-2xl font-bold text-slate-900">تأسيس عيادة جديدة</h1>
          <p className="mt-1 text-sm text-slate-500">أنشئ مساحة عمل معزولة لعيادتك، وابدأ بخطة تجريبية قابلة للترقية.</p>
          <form onSubmit={submit} className="mt-6 space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
            {error ? <ErrorBox error={error} /> : null}
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="اسم العيادة"><div className="relative"><Building2 size={15} className="absolute right-3 top-3 text-slate-400" /><Input required className="pr-9" value={form.clinic_name} onChange={(e) => setForm({ ...form, clinic_name: e.target.value })} /></div></Field>
              <Field label="اسم الفرع الرئيسي"><Input value={form.branch_name} onChange={(e) => setForm({ ...form, branch_name: e.target.value })} /></Field>
              <Field label="اسم المالك"><div className="relative"><User size={15} className="absolute right-3 top-3 text-slate-400" /><Input required className="pr-9" value={form.owner_name} onChange={(e) => setForm({ ...form, owner_name: e.target.value })} /></div></Field>
              <Field label="هاتف المالك"><div className="relative"><Phone size={15} className="absolute right-3 top-3 text-slate-400" /><Input className="pr-9" dir="ltr" value={form.owner_phone} onChange={(e) => setForm({ ...form, owner_phone: e.target.value })} /></div></Field>
              <Field label="البريد الإلكتروني"><div className="relative"><Mail size={15} className="absolute right-3 top-3 text-slate-400" /><Input required type="email" dir="ltr" className="pr-9" value={form.owner_email} onChange={(e) => setForm({ ...form, owner_email: e.target.value })} /></div></Field>
              <Field label="الخطة"><Select value={form.plan_code} onChange={(e) => setForm({ ...form, plan_code: e.target.value })}><option value="starter">Starter</option><option value="professional">Professional</option><option value="enterprise">Enterprise</option></Select></Field>
              <Field label="كلمة المرور"><div className="relative"><Lock size={15} className="absolute right-3 top-3 text-slate-400" /><Input required type="password" className="pr-9" value={form.owner_password} onChange={(e) => setForm({ ...form, owner_password: e.target.value })} /></div></Field>
              <Field label="تأكيد كلمة المرور"><Input required type="password" value={form.owner_password_confirmation} onChange={(e) => setForm({ ...form, owner_password_confirmation: e.target.value })} /></Field>
            </div>
            <Button className="w-full" disabled={loading}>{loading ? 'جارٍ تأسيس العيادة...' : <>تأسيس العيادة <ArrowLeft size={16} /></>}</Button>
            <p className="text-center text-[11px] text-slate-400">بالمتابعة أنت توافق على شروط الاستخدام وسياسة الخصوصية.</p>
          </form>
        </div>
        <aside className="lg:col-span-2">
          <div className="rounded-2xl bg-brand-800 p-6 text-white">
            <p className="text-sm font-bold">ما الذي تحصل عليه؟</p>
            <ul className="mt-4 space-y-3 text-xs leading-6 text-white/75">
              {['بيانات معزولة لكل عيادة وفرع', 'فروع وموظفون وصلاحيات دقيقة', 'مواعيد وسجل سريري ومخطط أسنان', 'فواتير ومدفوعات وصندوق ومرتجعات', 'مختبر ومخزون وتقارير قابلة للتصدير', 'بوابة مرضى واشتراك قابل للترقية'].map((x) => <li key={x} className="flex gap-2"><CheckCircle2 size={15} className="mt-0.5 shrink-0 text-emerald-300" />{x}</li>)}
            </ul>
          </div>
          <div className="mt-4 rounded-2xl border border-slate-200 bg-white p-5 text-xs leading-6 text-slate-500"><p className="font-semibold text-slate-700">ملاحظة</p><p className="mt-1">يتم إنشاء حساب المالك ودعوته تلقائياً. يمكنك إضافة بقية الفريق من صفحة الموظفين بعد الدخول.</p></div>
        </aside>
      </div>
    </div>
  );
}
