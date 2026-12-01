import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Merge, Plus, Search, UserRound } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Pagination, Select, Spinner, Table } from '../components/ui';
import { api, apiList } from '../lib/api';
import { fullName, label } from '../lib/format';
import { useAuth } from '../lib/auth';

const emptyForm = { first_name: '', middle_name: '', last_name: '', sex: 'male', phone: '', email: '', date_of_birth: '', address: '' };

export default function Patients() {
  const [search, setSearch] = useState('');
  const [term, setTerm] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState(emptyForm);
  const [error, setError] = useState<unknown>(null);
  const [mergeFor, setMergeFor] = useState<any>(null);
  const [duplicateId, setDuplicateId] = useState('');
  const [dupSearch, setDupSearch] = useState('');
  const { can } = useAuth();
  const navigate = useNavigate();
  const qc = useQueryClient();

  const { data, isLoading, error: listError } = useQuery({
    queryKey: ['patients', term, page],
    queryFn: () => apiList<any>('/patients', { query: { search: term || undefined, page, per_page: 15 } }),
  });

  const duplicates = useQuery({ queryKey: ['patients-merge-search', dupSearch], queryFn: () => apiList<any>('/patients', { query: { search: dupSearch, per_page: 20 } }), enabled: !!mergeFor });
  const merge = useMutation({
    mutationFn: () => api<any>('/patients/merge', { method: 'POST', body: { primary_patient_id: mergeFor.id, duplicate_patient_id: duplicateId } }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['patients'] }); setMergeFor(null); setDuplicateId(''); setDupSearch(''); },
    onError: setError,
  });
  const create = useMutation({
    mutationFn: (payload: any) => api<any>('/patients', { method: 'POST', body: payload }),
    onSuccess: (p) => {
      qc.invalidateQueries({ queryKey: ['patients'] });
      setOpen(false);
      setForm(emptyForm);
      navigate(`/patients/${p.id}`);
    },
    onError: setError,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    create.mutate({ ...form, middle_name: form.middle_name || null, date_of_birth: form.date_of_birth || null, email: form.email || null, address: form.address || null, phone: form.phone || null });
  };

  return (
    <div>
      <PageHeader title="المرضى" subtitle="ملفات المرضى، البحث، والتاريخ الطبي"
        action={<Button onClick={() => { setError(null); setOpen(true); }}><Plus size={16} /> مريض جديد</Button>} />

      <Card>
        <form onSubmit={(e) => { e.preventDefault(); setPage(1); setTerm(search); }} className="mb-4 flex gap-2">
          <div className="relative flex-1">
            <Search size={16} className="absolute right-3 top-3 text-slate-400" />
            <Input className="pr-9" placeholder="بحث بالاسم، رقم الملف، أو الهاتف..." value={search} onChange={(e) => setSearch(e.target.value)} />
          </div>
          <Button type="submit" variant="outline">بحث</Button>
        </form>

        {listError && <ErrorBox error={listError} />}
        {isLoading ? <Spinner /> : !data?.items.length ? (
          <Empty title="لا يوجد مرضى مطابقون" hint="أضف مريضاً جديداً أو جرّب بحثاً آخر." />
        ) : (
          <>
            <Table headers={['رقم الملف', 'الاسم', 'الجنس', 'الهاتف', 'الحالة', '']}>
              {data.items.map((p: any) => (
                <tr key={p.id} className="cursor-pointer text-xs hover:bg-slate-50" onClick={() => navigate(`/patients/${p.id}`)}>
                  <td className="px-3 py-3 font-mono text-[11px] text-slate-500">{p.medical_record_no}</td>
                  <td className="px-3 py-3">
                    <div className="flex items-center gap-2">
                      <span className="flex h-8 w-8 items-center justify-center rounded-full bg-brand-50 text-brand-700"><UserRound size={15} /></span>
                      <div><p className="font-semibold text-slate-700">{fullName(p)}</p><p className="text-[10px] text-slate-400">{p.email || '—'}</p></div>
                    </div>
                  </td>
                  <td className="px-3 py-3 text-slate-500">{p.sex === 'female' ? 'أنثى' : p.sex === 'male' ? 'ذكر' : '—'}</td>
                  <td className="px-3 py-3 text-slate-500" dir="ltr">{p.phone || '—'}</td>
                  <td className="px-3 py-3"><Badge tone={p.status === 'active' ? 'green' : 'slate'}>{label(p.status)}</Badge></td>
                  <td className="px-3 py-3 text-left"><div className="flex justify-end gap-1"><Button size="sm" variant="ghost" onClick={(e) => { e.stopPropagation(); navigate(`/patients/${p.id}`); }}>فتح</Button>{can('patients.merge') && <Button size="sm" variant="ghost" onClick={(e) => { e.stopPropagation(); setError(null); setMergeFor(p); }}><Merge size={13} /> دمج</Button>}</div></td>
                </tr>
              ))}
            </Table>
            <Pagination meta={data.meta} onPage={setPage} />
          </>
        )}
      </Card>

      <Modal open={open} onClose={() => setOpen(false)} title="إضافة مريض جديد" wide
        footer={<><Button variant="outline" onClick={() => setOpen(false)}>إلغاء</Button><Button form="patient-form" disabled={create.isPending}>{create.isPending ? 'جارٍ الحفظ...' : 'حفظ المريض'}</Button></>}>
        <form id="patient-form" onSubmit={submit} className="space-y-4">
          {error ? <ErrorBox error={error} /> : null}
          <div className="grid gap-3 sm:grid-cols-3">
            <Field label="الاسم الأول"><Input required value={form.first_name} onChange={(e) => setForm({ ...form, first_name: e.target.value })} /></Field>
            <Field label="الاسم الأوسط"><Input value={form.middle_name} onChange={(e) => setForm({ ...form, middle_name: e.target.value })} /></Field>
            <Field label="اسم العائلة"><Input required value={form.last_name} onChange={(e) => setForm({ ...form, last_name: e.target.value })} /></Field>
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="الجنس"><Select value={form.sex} onChange={(e) => setForm({ ...form, sex: e.target.value })}><option value="male">ذكر</option><option value="female">أنثى</option><option value="unknown">غير محدد</option></Select></Field>
            <Field label="تاريخ الميلاد"><Input type="date" value={form.date_of_birth} onChange={(e) => setForm({ ...form, date_of_birth: e.target.value })} /></Field>
            <Field label="الهاتف"><Input dir="ltr" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="+967..." /></Field>
            <Field label="البريد الإلكتروني"><Input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
          </div>
          <Field label="العنوان"><Input value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} /></Field>
        </form>
      </Modal>

      <Modal open={!!mergeFor} onClose={() => { setMergeFor(null); setDuplicateId(''); }} title="دمج ملف مريض مكرر" footer={<><Button variant="outline" onClick={() => setMergeFor(null)}>إلغاء</Button><Button variant="danger" disabled={!duplicateId || merge.isPending} onClick={() => merge.mutate()}>تأكيد الدمج</Button></>}>
        <div className="space-y-3">
          {error ? <ErrorBox error={error} /> : null}
          <div className="rounded-xl bg-brand-50 p-3 text-xs text-brand-900"><p className="font-semibold">الملف الأساسي: {mergeFor ? fullName(mergeFor) : ''}</p><p className="mt-1 text-[11px]">سيتم نقل المواعيد والزيارات والفواتير والمدفوعات والخطط والمختبر والمرفقات إلى هذا الملف، ثم أرشفة الملف المكرر. لا يمكن التراجع تلقائياً.</p></div>
          <Field label="بحث عن المريض المكرر"><Input value={dupSearch} onChange={(e) => setDupSearch(e.target.value)} placeholder="اسم أو رقم ملف أو هاتف" /></Field>
          <Field label="الملف المكرر"><Select value={duplicateId} onChange={(e) => setDuplicateId(e.target.value)}><option value="">اختر</option>{(duplicates.data?.items || []).filter((p: any) => p.id !== mergeFor?.id).map((p: any) => <option key={p.id} value={p.id}>{fullName(p)} — {p.medical_record_no}</option>)}</Select></Field>
          <p className="text-[11px] leading-5 text-slate-500">الملف المكرر سيُؤرشف مع الاحتفاظ برقم ملفه في سجل التدقيق.</p>
        </div>
      </Modal>
    </div>
  );
}
