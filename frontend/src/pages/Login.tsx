import { Activity, ArrowLeft, KeyRound, Lock, Mail } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, ErrorBox, Field, Input } from '../components/ui';
import { useAuth } from '../lib/auth';

export default function Login() {
  const { login } = useAuth();
  const [email, setEmail] = useState('owner.a@demo.squrtx.test');
  const [password, setPassword] = useState('DemoPass123!');
  const [mfaCode, setMfaCode] = useState('');
  const [mfaRequired, setMfaRequired] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(false);
  const navigate = useNavigate();

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setLoading(true);
    try {
      const session = await login(email, password, mfaRequired ? mfaCode : undefined);
      navigate(session.memberships.length ? '/dashboard' : session.platform.is_staff ? '/platform' : '/');
    } catch (err: any) {
      if (err?.code === 'MFA_REQUIRED' || err?.status === 428) setMfaRequired(true);
      setError(err);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="grid min-h-screen lg:grid-cols-2">
      <div className="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-brand-900 via-brand-800 to-brand-700 p-12 text-white lg:flex">
        <div className="absolute -left-24 -top-24 h-96 w-96 rounded-full bg-white/5" />
        <div className="absolute -bottom-32 -right-16 h-96 w-96 rounded-full bg-brand-500/20" />
        <div className="relative flex items-center gap-3">
          <div className="flex h-11 w-11 items-center justify-center rounded-2xl bg-white/15"><Activity size={22} /></div>
          <div><p className="text-lg font-bold">SQURTX</p><p className="text-xs text-white/60">Dental Cloud</p></div>
        </div>
        <div className="relative max-w-md">
          <h1 className="text-3xl font-bold leading-relaxed">منصة إدارة عيادات الأسنان<br />للمؤسسات متعددة الفروع</h1>
          <p className="mt-4 text-sm leading-7 text-white/70">سجلات سريرية، مخطط أسنان تفاعلي، مواعيد، فواتير وصندوق، مختبر ومخزون، تقارير، وبوابة مرضى — كل ذلك معزولاً لكل عيادة وآمناً.</p>
          <ul className="mt-6 space-y-2 text-xs text-white/60">
            <li>• عزل بيانات كامل لكل مؤسسة وفرع</li>
            <li>• صلاحيات دقيقة حسب الدور</li>
            <li>• اشتراكات وخطط وإدارة مركزية</li>
          </ul>
        </div>
        <p className="relative text-[11px] text-white/40">© {new Date().getFullYear()} SQURTX. جميع الحقوق محفوظة.</p>
      </div>

      <div className="flex items-center justify-center px-5 py-10">
        <form onSubmit={submit} className="w-full max-w-sm space-y-5">
          <div className="lg:hidden">
            <div className="flex items-center gap-2 text-brand-800"><Activity size={22} /><span className="text-lg font-bold">SQURTX Dental Cloud</span></div>
          </div>
          <div>
            <h2 className="text-2xl font-bold text-slate-900">تسجيل الدخول</h2>
            <p className="mt-1 text-sm text-slate-500">ادخل إلى مساحة عمل عيادتك.</p>
          </div>
          {error ? <ErrorBox error={error} /> : null}
          <Field label="البريد الإلكتروني">
            <div className="relative">
              <Mail size={16} className="absolute right-3 top-3 text-slate-400" />
              <Input className="pr-9" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder="name@clinic.com" />
            </div>
          </Field>
          <Field label="كلمة المرور">
            <div className="relative">
              <Lock size={16} className="absolute right-3 top-3 text-slate-400" />
              <Input className="pr-9" type="password" required value={password} onChange={(e) => setPassword(e.target.value)} placeholder="••••••••" />
            </div>
          </Field>
          {mfaRequired && <Field label="رمز المصادقة الثنائية" hint="أدخل الرمز من تطبيق المصادقة أو رمز استرداد.">
            <div className="relative">
              <KeyRound size={16} className="absolute right-3 top-3 text-slate-400" />
              <Input className="pr-9" required autoFocus value={mfaCode} onChange={(e) => setMfaCode(e.target.value)} placeholder="123456" inputMode="numeric" />
            </div>
          </Field>}
          <Button className="w-full" disabled={loading}>{loading ? 'جارٍ الدخول...' : <>دخول <ArrowLeft size={16} /></>}</Button>
          <div className="rounded-xl bg-slate-50 p-3 text-[11px] leading-6 text-slate-500">
            <p className="font-semibold text-slate-600">حسابات العرض التجريبي</p>
            <p>مالك العيادة: owner.a@demo.squrtx.test</p>
            <p>مدير المنصة: platform@demo.squrtx.test</p>
            <p>كلمة المرور: DemoPass123!</p>
          </div>
          <div className="flex items-center justify-between text-xs text-slate-500">
            <Link to="/forgot-password" className="font-semibold text-brand-700">نسيت كلمة المرور؟</Link>
            <Link to="/register" className="font-semibold text-brand-700">تسجيل عيادة جديدة</Link>
          </div>
          <div className="flex items-center justify-between text-xs text-slate-500">
            <span>مريض؟</span>
            <Link to="/portal/login" className="font-semibold text-brand-700">الدخول إلى بوابة المريض</Link>
          </div>
        </form>
      </div>
    </div>
  );
}
