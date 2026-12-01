import { Activity, ArrowLeft, Lock } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Button, ErrorBox, Field, Input } from '../components/ui';
import { api } from '../lib/api';

export default function ResetPassword() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const [form, setForm] = useState<any>({ email: params.get('email') || '', token: params.get('token') || '', password: '', password_confirmation: '' });
  const [error, setError] = useState<unknown>(null);
  const [done, setDone] = useState(false);
  const [loading, setLoading] = useState(false);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setError(null); setLoading(true);
    try { await api('/auth/reset-password', { method: 'POST', body: form }); setDone(true); setTimeout(() => navigate('/login'), 1800); }
    catch (err) { setError(err); } finally { setLoading(false); }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-50 px-5">
      <div className="w-full max-w-md">
        <Link to="/" className="mb-6 flex items-center justify-center gap-2 text-brand-800"><Activity size={22} /><span className="font-bold">SQURTX Dental Cloud</span></Link>
        <form onSubmit={submit} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
          <h1 className="text-xl font-bold text-slate-900">تعيين كلمة مرور جديدة</h1>
          {error ? <ErrorBox error={error} /> : null}
          {done ? <div className="rounded-xl bg-emerald-50 p-4 text-xs text-emerald-800">تم تعيين كلمة المرور. جارٍ تحويلك لتسجيل الدخول...</div> : <>
            <Field label="البريد الإلكتروني"><Input required type="email" dir="ltr" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
            <Field label="رمز إعادة التعيين"><Input required dir="ltr" className="font-mono text-xs" value={form.token} onChange={(e) => setForm({ ...form, token: e.target.value })} /></Field>
            <Field label="كلمة المرور الجديدة"><div className="relative"><Lock size={16} className="absolute right-3 top-3 text-slate-400" /><Input required type="password" className="pr-9" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} /></div></Field>
            <Field label="تأكيد كلمة المرور"><Input required type="password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} /></Field>
            <Button className="w-full" disabled={loading}>{loading ? 'جارٍ الحفظ...' : <>حفظ كلمة المرور <ArrowLeft size={16} /></>}</Button>
          </>}
        </form>
      </div>
    </div>
  );
}
