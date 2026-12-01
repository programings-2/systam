import { Activity, ArrowLeft, Mail } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Button, ErrorBox, Field, Input } from '../components/ui';
import { api } from '../lib/api';

export default function ForgotPassword() {
  const [email, setEmail] = useState('');
  const [sent, setSent] = useState<any>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(false);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setError(null); setLoading(true);
    try {
      const res = await api<any>('/auth/forgot-password', { method: 'POST', body: { email } });
      setSent(res);
    } catch (err) { setError(err); } finally { setLoading(false); }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-50 px-5">
      <div className="w-full max-w-md">
        <Link to="/login" className="mb-6 flex items-center justify-center gap-2 text-brand-800"><Activity size={22} /><span className="font-bold">SQURTX Dental Cloud</span></Link>
        <form onSubmit={submit} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
          <h1 className="text-xl font-bold text-slate-900">استعادة كلمة المرور</h1>
          <p className="text-xs leading-6 text-slate-500">أدخل بريد حسابك وسنرسل رمزاً صالحاً لمدة ساعة.</p>
          {error ? <ErrorBox error={error} /> : null}
          {sent ? <div className="rounded-xl bg-emerald-50 p-4 text-xs leading-6 text-emerald-800"><p>{sent.message}</p>{sent.debug?.reset_token && <p className="mt-2 break-all rounded-lg bg-white p-2 font-mono text-[10px] text-slate-600">رمز التطوير: {sent.debug.reset_token}</p>}<Link to={sent.debug?.reset_token ? `/reset-password?token=${sent.debug.reset_token}&email=${encodeURIComponent(email)}` : '/login'} className="mt-3 inline-block font-semibold text-brand-700">متابعة إعادة التعيين</Link></div> : null}
          <Field label="البريد الإلكتروني"><div className="relative"><Mail size={16} className="absolute right-3 top-3 text-slate-400" /><Input required type="email" dir="ltr" className="pr-9" value={email} onChange={(e) => setEmail(e.target.value)} /></div></Field>
          <Button className="w-full" disabled={loading || !!sent}>{loading ? 'جارٍ الإرسال...' : <>إرسال الرمز <ArrowLeft size={16} /></>}</Button>
          <Link to="/login" className="block text-center text-xs text-slate-500 hover:text-brand-700">العودة لتسجيل الدخول</Link>
        </form>
      </div>
    </div>
  );
}
