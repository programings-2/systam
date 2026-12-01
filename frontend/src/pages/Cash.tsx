import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowDownCircle, ArrowUpCircle, Lock, Unlock } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, Textarea } from '../components/ui';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateTime, label, money } from '../lib/format';

export default function Cash() {
  const { branch } = useAuth();
  const qc = useQueryClient();
  const [openOpen, setOpenOpen] = useState(false);
  const [closeOpen, setCloseOpen] = useState(false);
  const [moveOpen, setMoveOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [opening, setOpening] = useState('');
  const [counted, setCounted] = useState('');
  const [notes, setNotes] = useState('');
  const [movement, setMovement] = useState<any>({ movement_type: 'cash_in', amount: '', description: '' });

  const { data: current, isLoading, refetch } = useQuery({
    queryKey: ['cash-current', branch?.id],
    queryFn: async () => { const r = await api<any>('/cash-sessions/current'); return r?.session ? { ...r.session, expected_amount: r.expected_amount } : null; },
  });
  const { data: sessions } = useQuery({ queryKey: ['cash-sessions'], queryFn: () => api<any>('/cash-sessions') });

  const refresh = () => { refetch(); qc.invalidateQueries({ queryKey: ['cash-sessions'] }); };
  const open = useMutation({ mutationFn: () => api('/cash-sessions/open', { method: 'POST', body: { branch_id: branch?.id, opening_amount: Number(opening) } }), onSuccess: () => { refresh(); setOpenOpen(false); }, onError: setError });
  const close = useMutation({ mutationFn: () => api(`/cash-sessions/${current.id}/close`, { method: 'POST', body: { counted_amount: Number(counted), notes: notes || null } }), onSuccess: () => { refresh(); setCloseOpen(false); }, onError: setError });
  const move = useMutation({ mutationFn: () => api(`/cash-sessions/${current.id}/movements`, { method: 'POST', body: { ...movement, amount: Number(movement.amount) } }), onSuccess: () => { refresh(); setMoveOpen(false); setMovement({ movement_type: 'cash_in', amount: '', description: '' }); }, onError: setError });

  const list = sessions?.data || sessions || [];

  return (
    <div className="space-y-5">
      <PageHeader title="الصندوق" subtitle="فتح وإغلاق وردية الصندوق وتسوية النقدية" />
      {error ? <ErrorBox error={error} /> : null}
      {isLoading ? <Spinner /> : current ? (
        <Card title={`صندوق مفتوح — ${branch?.name}`} action={<div className="flex gap-2"><Button size="sm" variant="outline" onClick={() => setMoveOpen(true)}>حركة نقدية</Button><Button size="sm" onClick={() => { setCounted(''); setCloseOpen(true); }}><Lock size={14} /> إغلاق</Button></div>}>
          <div className="grid gap-3 sm:grid-cols-3">
            <div className="rounded-xl bg-brand-50 p-4"><p className="text-[11px] text-brand-700">الرصيد الافتتاحي</p><p className="mt-1 text-xl font-bold text-brand-900">{money(current.opening_amount)}</p></div>
            <div className="rounded-xl bg-emerald-50 p-4"><p className="text-[11px] text-emerald-700">المتوقع</p><p className="mt-1 text-xl font-bold text-emerald-900">{money(current.expected_amount || current.opening_amount)}</p></div>
            <div className="rounded-xl bg-slate-50 p-4"><p className="text-[11px] text-slate-500">وقت الفتح</p><p className="mt-1 text-sm font-semibold">{dateTime(current.opened_at)}</p></div>
          </div>
          <div className="mt-4">
            <p className="mb-2 text-xs font-semibold text-slate-600">الحركات</p>
            {!current.movements?.length ? <p className="text-xs text-slate-400">لا حركات نقدية.</p> : current.movements.map((m: any) => (
              <div key={m.id} className="flex items-center justify-between border-b border-slate-50 py-2 text-xs">
                <span className="flex items-center gap-2">{m.movement_type === 'cash_in' ? <ArrowDownCircle size={14} className="text-emerald-600" /> : <ArrowUpCircle size={14} className="text-rose-600" />}{m.description}</span>
                <span className={m.movement_type === 'cash_in' ? 'text-emerald-700' : 'text-rose-600'}>{m.movement_type === 'cash_in' ? '+' : '-'}{money(m.amount)}</span>
              </div>
            ))}
          </div>
        </Card>
      ) : (
        <Card><Empty title="لا يوجد صندوق مفتوح لهذا الفرع" hint="افتح صندوقاً جديداً لتسجيل التحصيل النقدي." action={<Button onClick={() => setOpenOpen(true)}><Unlock size={14} /> فتح الصندوق</Button>} /></Card>
      )}

      <Card title="سجل الصناديق">
        {!list.length ? <Empty title="لا سجلات" /> : (
          <Table headers={['الفتح', 'الإغلاق', 'الافتتاحي', 'المتوقع', 'المعدود', 'الفرق', 'الحالة']}>
            {list.map((s: any) => (
              <tr key={s.id} className="text-xs">
                <td className="px-3 py-3">{dateTime(s.opened_at)}</td><td className="px-3 py-3">{dateTime(s.closed_at)}</td>
                <td className="px-3 py-3">{money(s.opening_amount)}</td><td className="px-3 py-3">{money(s.expected_amount)}</td>
                <td className="px-3 py-3">{money(s.counted_amount)}</td><td className={`px-3 py-3 ${Number(s.difference_amount) < 0 ? 'text-rose-600' : 'text-emerald-700'}`}>{money(s.difference_amount)}</td>
                <td className="px-3 py-3"><Badge tone={s.status === 'open' ? 'amber' : 'green'}>{label(s.status)}</Badge></td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      <Modal open={openOpen} onClose={() => setOpenOpen(false)} title="فتح الصندوق" footer={<><Button variant="outline" onClick={() => setOpenOpen(false)}>إلغاء</Button><Button disabled={!opening || open.isPending} onClick={() => open.mutate()}>فتح</Button></>}>
        <Field label="الرصيد الافتتاحي"><Input type="number" min={0} value={opening} onChange={(e) => setOpening(e.target.value)} /></Field>
      </Modal>
      <Modal open={closeOpen} onClose={() => setCloseOpen(false)} title="إغلاق الصندوق" footer={<><Button variant="outline" onClick={() => setCloseOpen(false)}>إلغاء</Button><Button disabled={!counted || close.isPending} onClick={() => close.mutate()}>تأكيد الإغلاق</Button></>}>
        <div className="space-y-3"><Field label="المبلغ المعدود"><Input type="number" min={0} value={counted} onChange={(e) => setCounted(e.target.value)} /></Field><Field label="ملاحظات"><Textarea value={notes} onChange={(e) => setNotes(e.target.value)} /></Field></div>
      </Modal>
      <Modal open={moveOpen} onClose={() => setMoveOpen(false)} title="حركة نقدية" footer={<><Button variant="outline" onClick={() => setMoveOpen(false)}>إلغاء</Button><Button disabled={!movement.amount || !movement.description || move.isPending} onClick={() => move.mutate()}>تسجيل</Button></>}>
        <div className="space-y-3">
          <Field label="النوع"><Select value={movement.movement_type} onChange={(e) => setMovement({ ...movement, movement_type: e.target.value })}><option value="cash_in">إيداع نقدي</option><option value="cash_out">سحب نقدي</option></Select></Field>
          <Field label="المبلغ"><Input type="number" min={0.01} value={movement.amount} onChange={(e) => setMovement({ ...movement, amount: e.target.value })} /></Field>
          <Field label="الوصف"><Input value={movement.description} onChange={(e) => setMovement({ ...movement, description: e.target.value })} /></Field>
        </div>
      </Modal>
    </div>
  );
}
