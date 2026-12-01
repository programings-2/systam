import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Mail, Plus, ShieldCheck, UserX } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, cn } from '../components/ui';
import { api, apiList } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateOnly, label } from '../lib/format';

export default function Staff() {
  const { membership, can } = useAuth();
  const [tab, setTab] = useState<'staff' | 'invitations' | 'roles'>('staff');
  const [inviteOpen, setInviteOpen] = useState(false);
  const [roleOpen, setRoleOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [invite, setInvite] = useState<any>({ email: '', role_id: '', branch_ids: membership?.branches[0] ? [membership.branches[0].id] : [], job_title: '', specialty: '' });
  const [roleForm, setRoleForm] = useState<any>({ name: '', permissions: [] as string[] });
  const qc = useQueryClient();

  const staff = useQuery({ queryKey: ['staff'], queryFn: () => apiList<any>('/staff', { query: { per_page: 100 } }) });
  const invitations = useQuery({ queryKey: ['invitations'], queryFn: () => apiList<any>('/staff/invitations', { query: { per_page: 100 } }) });
  const roles = useQuery({ queryKey: ['roles'], queryFn: () => api<any>('/roles') });
  const permissions = useQuery({ queryKey: ['permissions'], queryFn: () => api<any>('/permissions') });

  const refresh = () => { qc.invalidateQueries({ queryKey: ['staff'] }); qc.invalidateQueries({ queryKey: ['invitations'] }); qc.invalidateQueries({ queryKey: ['roles'] }); };
  const sendInvite = useMutation({ mutationFn: () => api('/staff/invitations', { method: 'POST', body: { ...invite, job_title: invite.job_title || null, specialty: invite.specialty || null } }), onSuccess: () => { refresh(); setInviteOpen(false); setTab('invitations'); }, onError: setError });
  const deactivate = useMutation({ mutationFn: (id: string) => api(`/staff/${id}/deactivate`, { method: 'POST', body: { reason: 'تعطيل من الواجهة' } }), onSuccess: refresh, onError: setError });
  const revoke = useMutation({ mutationFn: (id: string) => api(`/staff/invitations/${id}`, { method: 'DELETE' }), onSuccess: refresh, onError: setError });
  const createRole = useMutation({ mutationFn: () => api('/roles', { method: 'POST', body: roleForm }), onSuccess: () => { refresh(); setRoleOpen(false); }, onError: setError });

  const roleList = roles.data?.data || roles.data || [];
  const permGroups = permissions.data || {};
  const allPerms = Object.values(permGroups).flat() as any[];

  const togglePerm = (key: string) => setRoleForm((f: any) => ({ ...f, permissions: f.permissions.includes(key) ? f.permissions.filter((p: string) => p !== key) : [...f.permissions, key] }));

  return (
    <div className="space-y-4">
      <PageHeader title="الموظفون والأدوار" subtitle="دعوات، عضوية الفروع، وصلاحيات دقيقة"
        action={<div className="flex gap-2">{can('roles.manage') && <Button variant="outline" size="sm" onClick={() => setRoleOpen(true)}><ShieldCheck size={14} /> دور</Button>}{can('staff.invite') && <Button size="sm" onClick={() => setInviteOpen(true)}><Plus size={14} /> دعوة موظف</Button>}</div>} />
      <div className="flex gap-1 border-b border-slate-200">
        {([['staff', 'الفريق'], ['invitations', 'الدعوات'], ['roles', 'الأدوار والصلاحيات']] as const).map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
      </div>
      {error ? <ErrorBox error={error} /> : null}

      {tab === 'staff' && <Card>
        {staff.isLoading ? <Spinner /> : !staff.data?.items.length ? <Empty title="لا موظفون" /> : (
          <Table headers={['الموظف', 'الكود', 'المسمى', 'الأدوار', 'الفروع', 'الحالة', '']}>
            {staff.data.items.map((s: any) => (
              <tr key={s.id} className="text-xs">
                <td className="px-3 py-3"><p className="font-semibold">{s.user?.name}</p><p className="text-[10px] text-slate-400">{s.user?.email}</p></td>
                <td className="px-3 py-3 font-mono">{s.employee_code}</td><td className="px-3 py-3">{s.job_title || '—'}</td>
                <td className="px-3 py-3">{s.membership?.roles?.map((r: any) => <Badge key={r.id} tone="teal">{r.name}</Badge>)}</td>
                <td className="px-3 py-3">{s.membership?.branches?.map((b: any) => b.name).join('، ')}</td>
                <td className="px-3 py-3"><Badge tone={s.employment_status === 'active' ? 'green' : 'rose'}>{label(s.employment_status)}</Badge></td>
                <td className="px-3 py-3">{can('staff.deactivate') && s.employment_status === 'active' && <button className="text-rose-600" onClick={() => deactivate.mutate(s.id)}><UserX size={14} /></button>}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>}

      {tab === 'invitations' && <Card>
        {invitations.isLoading ? <Spinner /> : !invitations.data?.items.length ? <Empty title="لا دعوات" /> : (
          <Table headers={['البريد', 'الدور', 'الحالة', 'الانتهاء', '']}>
            {invitations.data.items.map((i: any) => <tr key={i.id} className="text-xs"><td className="px-3 py-3" dir="ltr">{i.email}</td><td className="px-3 py-3">{i.role?.name || i.role_id}</td><td className="px-3 py-3"><Badge>{label(i.status)}</Badge></td><td className="px-3 py-3">{dateOnly(i.expires_at)}</td><td className="px-3 py-3">{i.status === 'pending' && <button className="text-rose-600" onClick={() => revoke.mutate(i.id)}>إلغاء</button>}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'roles' && <Card>
        {roles.isLoading ? <Spinner /> : (
          <div className="space-y-3">
            {roleList.map((r: any) => <div key={r.id} className="rounded-xl border border-slate-100 p-3"><div className="flex items-center justify-between"><p className="text-sm font-semibold">{r.name} {r.is_system && <Badge>نظام</Badge>}</p><span className="text-[11px] text-slate-400">{r.permissions?.length} صلاحية</span></div><p className="mt-1 text-[11px] leading-5 text-slate-400">{r.permissions?.join(' • ')}</p></div>)}
          </div>
        )}
      </Card>}

      <Modal open={inviteOpen} onClose={() => setInviteOpen(false)} title="دعوة موظف" footer={<><Button variant="outline" onClick={() => setInviteOpen(false)}>إلغاء</Button><Button disabled={!invite.email || !invite.role_id || sendInvite.isPending} onClick={() => sendInvite.mutate()}><Mail size={14} /> إرسال الدعوة</Button></>}>
        <div className="space-y-3">
          <Field label="البريد الإلكتروني"><Input type="email" dir="ltr" value={invite.email} onChange={(e) => setInvite({ ...invite, email: e.target.value })} /></Field>
          <Field label="الدور"><Select value={invite.role_id} onChange={(e) => setInvite({ ...invite, role_id: e.target.value })}><option value="">اختر</option>{roleList.filter((r: any) => r.slug !== 'tenant_owner').map((r: any) => <option key={r.id} value={r.id}>{r.name}</option>)}</Select></Field>
          <Field label="الفروع"><div className="flex flex-wrap gap-2">{membership?.branches.map((b) => <label key={b.id} className="flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs"><input type="checkbox" checked={invite.branch_ids.includes(b.id)} onChange={(e) => setInvite({ ...invite, branch_ids: e.target.checked ? [...invite.branch_ids, b.id] : invite.branch_ids.filter((x: string) => x !== b.id) })} />{b.name}</label>)}</div></Field>
          <div className="grid gap-3 sm:grid-cols-2"><Field label="المسمى الوظيفي"><Input value={invite.job_title} onChange={(e) => setInvite({ ...invite, job_title: e.target.value })} /></Field><Field label="التخصص"><Input value={invite.specialty} onChange={(e) => setInvite({ ...invite, specialty: e.target.value })} /></Field></div>
        </div>
      </Modal>

      <Modal open={roleOpen} onClose={() => setRoleOpen(false)} title="دور مخصص" wide footer={<><Button variant="outline" onClick={() => setRoleOpen(false)}>إلغاء</Button><Button disabled={!roleForm.name || !roleForm.permissions.length || createRole.isPending} onClick={() => createRole.mutate()}>إنشاء الدور</Button></>}>
        <div className="space-y-3">
          <Field label="اسم الدور"><Input value={roleForm.name} onChange={(e) => setRoleForm({ ...roleForm, name: e.target.value })} /></Field>
          <div className="max-h-80 space-y-3 overflow-y-auto rounded-xl border border-slate-100 p-3">
            {Object.entries(permGroups).map(([group, perms]: any) => (
              <div key={group}><p className="mb-1 text-[11px] font-semibold text-slate-500">{group}</p><div className="flex flex-wrap gap-1.5">{(perms as any[]).map((p) => <label key={p.key} className={cn('flex items-center gap-1 rounded-lg border px-2 py-1 text-[11px]', roleForm.permissions.includes(p.key) ? 'border-brand-300 bg-brand-50 text-brand-800' : 'border-slate-200 text-slate-600')}><input type="checkbox" className="hidden" checked={roleForm.permissions.includes(p.key)} onChange={() => togglePerm(p.key)} />{p.description || p.key}</label>)}</div></div>
            ))}
          </div>
        </div>
      </Modal>
    </div>
  );
}
