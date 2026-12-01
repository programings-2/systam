import { Activity, ArrowRight, Lock, Mail } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, ErrorBox, Field, Input } from '../components/ui';
import { portalApi, setPortalSession } from '../lib/portal';

export default function PortalLogin() {
  const [email, setEmail] = useState('portal.a@demo.squrtx.test');
  const [password, setPassword] = useState('DemoPass123!');
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(false);
  const navigate = useNavigate();

  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setError(null); setLoading(true);
    try {
      const data = await portalApi<any>('/login', { body: { email, password } });
      setPortalSession({ token: data.token, patient: data.patient, tenant: data.tenant });
      navigate('/portal');
    } catch (err) { setError(err); } finally { setLoading(false); }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-brand-900 via-brand-800 to-brand-700 px-5 py-10">
      <form onSubmit={submit} className="w-full max-w-sm space-y-5 rounded-3xl bg-white p-7 shadow-2xl">
        <div className="flex items-center gap-2 text-brand-800"><Activity size={24} /><span className="text-lg font-bold">SQURTX</span></div>
        <div><h1 className="text-xl font-bold text-slate-900">بوابة المريض</h1><p className="mt-1 text-xs text-slate-500">تابع مواعيدك وخطط علاجك وفواتيرك بأمان.</p></div>
        {error ? <ErrorBox error={error} /> : null}
        <Field label="البريد الإلكتروني"><div className="relative"><Mail size={16} className="absolute right-3 top-3 text-slate-400" /><Input className="pr-9" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} /></div></Field>
        <Field label="كلمة المرور"><div className="relative"><Lock size={16} className="absolute right-3 top-3 text-slate-400" /><Input className="pr-9" type="password" required value={password} onChange={(e) => setPassword(e.target.value)} /></div></Field>
        <Button className="w-full" disabled={loading}>{loading ? 'جارٍ الدخول...' : <>دخول <ArrowRight size={16} /></>}</Button>
        <div className="rounded-xl bg-slate-50 p-3 text-[11px] leading-6 text-slate-500"><p>تجريبي: portal.a@demo.squrtx.test</p><p>كلمة المرور: DemoPass123!</p></div>
        <Link to="/login" className="block text-center text-xs font-medium text-brand-700">دخول موظفي العيادة</Link>
      </form>
    </div>
  );
}
