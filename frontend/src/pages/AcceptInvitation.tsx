import { Activity, ArrowLeft, CheckCircle2, Lock, User } from 'lucide-react';
import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Button, ErrorBox, Field, Input } from '../components/ui';
import { api, storage } from '../lib/api';

export default function AcceptInvitation() {
  const [params] = useSearchParams();
  const [form, setForm] = useState<any>({ token: params.get('token') || '', name: '', password: '', password_confirmation: '' });
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(false);
  const [done, setDone] = useState(false);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setError(null); setLoading(true);
    try {
      const res = await api<any>('/auth/accept-invitation', { method: 'POST', body: form });
      const session = { token: res.token, user: res.user, memberships: res.memberships, platform: { is_staff: false, permissions: [] } };
      localStorage.setItem('squrtx.session', JSON.stringify(session));
      storage.token = res.token;
      storage.tenant = res.memberships?.[0]?.tenant?.id || null;
      storage.branch = res.memberships?.[0]?.branches?.[0]?.id || null;
      setDone(true);
      setTimeout(() => { window.location.href = '/'; }, 800);
    } catch (err) { setError(err); } finally { setLoading(false); }
  };

  return (
    <div className="flex min-h-screen items-center justify-center bg-slate-50 px-5">
      <div className="w-full max-w-md">
        <Link to="/" className="mb-6 flex items-center justify-center gap-2 text-brand-800"><Activity size={22} /><span className="font-bold">SQURTX Dental Cloud</span></Link>
        <form onSubmit={submit} className="space-y-4 rounded-2xl border border-slate-200 bg-white p-6">
          <h1 className="text-xl font-bold text-slate-900">قبول دعوة الانضمام</h1>
          <p className="text-xs leading-6 text-slate-500">أكمل بياناتك للانضمام إلى فريق العيادة. ستصلك صلاحيات الدور والفروع المحددة في الدعوة.</p>
          {error ? <ErrorBox error={error} /> : null}
          {done ? <div className="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-xs text-emerald-800"><CheckCircle2 size={16} /> تم قبول الدعوة. جارٍ الدخول...</div> : <>
            <Field label="رمز الدعوة"><Input required dir="ltr" className="font-mono text-xs" value={form.token} onChange={(e) => setForm({ ...form, token: e.target.value })} /></Field>
            <Field label="الاسم الكامل"><div className="relative"><User size={16} className="absolute right-3 top-3 text-slate-400" /><Input required className="pr-9" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} /></div></Field>
            <Field label="كلمة المرور"><div className="relative"><Lock size={16} className="absolute right-3 top-3 text-slate-400" /><Input required type="password" className="pr-9" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} /></div></Field>
            <Field label="تأكيد كلمة المرور"><Input required type="password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} /></Field>
            <Button className="w-full" disabled={loading}>{loading ? 'جارٍ القبول...' : <>قبول الدعوة <ArrowLeft size={16} /></>}</Button>
          </>}
        </form>
      </div>
    </div>
  );
}
