import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Package, Plus, Truck } from 'lucide-react';
import { useState } from 'react';
import { Badge, Button, Card, Empty, ErrorBox, Field, Input, Modal, PageHeader, Select, Spinner, Table, cn } from '../components/ui';
import { api, apiList } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateOnly, label, money } from '../lib/format';

export default function Inventory() {
  const { branch } = useAuth();
  const [tab, setTab] = useState<'stock' | 'items' | 'movements' | 'suppliers' | 'purchases'>('stock');
  const [itemOpen, setItemOpen] = useState(false);
  const [moveOpen, setMoveOpen] = useState(false);
  const [supplierOpen, setSupplierOpen] = useState(false);
  const [poOpen, setPoOpen] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [itemForm, setItemForm] = useState<any>({ sku: '', name: '', category: '', unit: 'علبة', reorder_level: 0 });
  const [moveForm, setMoveForm] = useState<any>({ item_id: '', movement_type: 'receive', quantity: '', unit_cost: '', reason: '' });
  const [supplierForm, setSupplierForm] = useState<any>({ name: '', phone: '', email: '' });
  const [poForm, setPoForm] = useState<any>({ supplier_id: '', item_id: '', quantity: '', unit_cost: '' });
  const qc = useQueryClient();

  const stock = useQuery({ queryKey: ['stock'], queryFn: () => api<any>('/inventory/stock') });
  const items = useQuery({ queryKey: ['inventory-items'], queryFn: () => apiList<any>('/inventory/items', { query: { per_page: 100 } }) });
  const movements = useQuery({ queryKey: ['inventory-movements'], queryFn: () => apiList<any>('/inventory/movements', { query: { per_page: 50 } }) });
  const suppliers = useQuery({ queryKey: ['suppliers'], queryFn: () => apiList<any>('/suppliers', { query: { per_page: 100 } }) });
  const orders = useQuery({ queryKey: ['purchase-orders'], queryFn: () => apiList<any>('/purchase-orders', { query: { per_page: 50 } }) });

  const refresh = () => { qc.invalidateQueries({ queryKey: ['stock'] }); qc.invalidateQueries({ queryKey: ['inventory-items'] }); qc.invalidateQueries({ queryKey: ['inventory-movements'] }); qc.invalidateQueries({ queryKey: ['suppliers'] }); qc.invalidateQueries({ queryKey: ['purchase-orders'] }); };
  const createItem = useMutation({ mutationFn: () => api('/inventory/items', { method: 'POST', body: { ...itemForm, reorder_level: Number(itemForm.reorder_level) } }), onSuccess: () => { refresh(); setItemOpen(false); }, onError: setError });
  const createMove = useMutation({ mutationFn: () => api('/inventory/movements', { method: 'POST', body: { ...moveForm, branch_id: branch?.id, quantity: Number(moveForm.quantity), unit_cost: moveForm.unit_cost ? Number(moveForm.unit_cost) : null } }), onSuccess: () => { refresh(); setMoveOpen(false); }, onError: setError });
  const createSupplier = useMutation({ mutationFn: () => api('/suppliers', { method: 'POST', body: supplierForm }), onSuccess: () => { refresh(); setSupplierOpen(false); }, onError: setError });
  const createPo = useMutation({ mutationFn: () => api('/purchase-orders', { method: 'POST', body: { branch_id: branch?.id, supplier_id: poForm.supplier_id || null, items: [{ item_id: poForm.item_id, quantity: Number(poForm.quantity), unit_cost: Number(poForm.unit_cost) }] } }), onSuccess: () => { refresh(); setPoOpen(false); }, onError: setError });

  const stockData = stock.data?.stock || [];
  const itemList = items.data?.items || [];
  const tabs = [['stock', 'المخزون'], ['items', 'الأصناف'], ['movements', 'الحركات'], ['suppliers', 'الموردون'], ['purchases', 'أوامر الشراء']] as const;

  return (
    <div className="space-y-4">
      <PageHeader title="المخزون والمشتريات" subtitle="أصناف، كميات، حركات، موردون، وأوامر شراء"
        action={<div className="flex gap-2"><Button variant="outline" size="sm" onClick={() => setMoveOpen(true)}><Package size={14} /> حركة</Button><Button size="sm" onClick={() => setItemOpen(true)}><Plus size={14} /> صنف</Button></div>} />
      {error ? <ErrorBox error={error} /> : null}
      <div className="flex gap-1 overflow-x-auto border-b border-slate-200">
        {tabs.map(([k, t]) => <button key={k} onClick={() => setTab(k)} className={cn('whitespace-nowrap px-4 py-2 text-sm font-medium', tab === k ? 'border-b-2 border-brand-700 text-brand-800' : 'text-slate-500')}>{t}</button>)}
      </div>

      {tab === 'stock' && <Card>
        {stock.isLoading ? <Spinner /> : !stockData.length ? <Empty title="لا مخزون مسجل" /> : (
          <Table headers={['الصنف', 'الكمية', 'القيمة', 'حد الطلب', 'تنبيه']}>
            {stockData.map((s: any) => <tr key={s.item_id} className="text-xs"><td className="px-3 py-3">{s.name}<p className="text-[10px] text-slate-400">{s.sku}</p></td><td className="px-3 py-3 font-semibold">{s.quantity} {s.unit}</td><td className="px-3 py-3">{money(s.value)}</td><td className="px-3 py-3">{s.reorder_level}</td><td className="px-3 py-3">{s.below_reorder ? <Badge tone="rose">إعادة طلب</Badge> : <Badge tone="green">جيد</Badge>}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'items' && <Card action={<Button size="sm" variant="outline" onClick={() => setItemOpen(true)}><Plus size={14} /> صنف</Button>}>
        {items.isLoading ? <Spinner /> : !itemList.length ? <Empty title="لا أصناف" /> : (
          <Table headers={['SKU', 'الاسم', 'التصنيف', 'الوحدة', 'حد الطلب']}>
            {itemList.map((i: any) => <tr key={i.id} className="text-xs"><td className="px-3 py-3 font-mono">{i.sku}</td><td className="px-3 py-3">{i.name}</td><td className="px-3 py-3">{i.category || '—'}</td><td className="px-3 py-3">{i.unit}</td><td className="px-3 py-3">{i.reorder_level}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'movements' && <Card>
        {movements.isLoading ? <Spinner /> : !movements.data?.items.length ? <Empty title="لا حركات" /> : (
          <Table headers={['الصنف', 'النوع', 'الكمية', 'التكلفة', 'السبب', 'التاريخ']}>
            {movements.data.items.map((m: any) => <tr key={m.id} className="text-xs"><td className="px-3 py-3">{m.item?.name || m.item_id}</td><td className="px-3 py-3"><Badge>{label(m.movement_type)}</Badge></td><td className="px-3 py-3">{m.quantity}</td><td className="px-3 py-3">{money(m.unit_cost)}</td><td className="px-3 py-3">{m.reason || '—'}</td><td className="px-3 py-3">{dateOnly(m.created_at)}</td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'suppliers' && <Card action={<Button size="sm" variant="outline" onClick={() => setSupplierOpen(true)}><Truck size={14} /> مورد</Button>}>
        {suppliers.isLoading ? <Spinner /> : !suppliers.data?.items.length ? <Empty title="لا موردون" /> : (
          <Table headers={['الاسم', 'الهاتف', 'البريد', 'الحالة']}>
            {suppliers.data.items.map((s: any) => <tr key={s.id} className="text-xs"><td className="px-3 py-3">{s.name}</td><td className="px-3 py-3" dir="ltr">{s.phone || '—'}</td><td className="px-3 py-3">{s.email || '—'}</td><td className="px-3 py-3"><Badge tone="green">{label(s.status)}</Badge></td></tr>)}
          </Table>
        )}
      </Card>}

      {tab === 'purchases' && <Card action={<Button size="sm" variant="outline" onClick={() => setPoOpen(true)}><Plus size={14} /> أمر شراء</Button>}>
        {orders.isLoading ? <Spinner /> : !orders.data?.items.length ? <Empty title="لا أوامر شراء" /> : (
          <Table headers={['الرقم', 'المورد', 'الحالة', 'الإجمالي', 'التاريخ']}>
            {orders.data.items.map((o: any) => <tr key={o.id} className="text-xs"><td className="px-3 py-3 font-mono">{o.order_number}</td><td className="px-3 py-3">{o.supplier?.name || '—'}</td><td className="px-3 py-3"><Badge>{label(o.status)}</Badge></td><td className="px-3 py-3">{money(o.total)}</td><td className="px-3 py-3">{dateOnly(o.created_at)}</td></tr>)}
          </Table>
        )}
      </Card>}

      <Modal open={itemOpen} onClose={() => setItemOpen(false)} title="صنف جديد" footer={<><Button variant="outline" onClick={() => setItemOpen(false)}>إلغاء</Button><Button disabled={!itemForm.sku || !itemForm.name || createItem.isPending} onClick={() => createItem.mutate()}>حفظ</Button></>}>
        <div className="space-y-3"><div className="grid gap-3 sm:grid-cols-2"><Field label="SKU"><Input value={itemForm.sku} onChange={(e) => setItemForm({ ...itemForm, sku: e.target.value })} /></Field><Field label="الاسم"><Input value={itemForm.name} onChange={(e) => setItemForm({ ...itemForm, name: e.target.value })} /></Field><Field label="التصنيف"><Input value={itemForm.category} onChange={(e) => setItemForm({ ...itemForm, category: e.target.value })} /></Field><Field label="الوحدة"><Input value={itemForm.unit} onChange={(e) => setItemForm({ ...itemForm, unit: e.target.value })} /></Field><Field label="حد إعادة الطلب"><Input type="number" min={0} value={itemForm.reorder_level} onChange={(e) => setItemForm({ ...itemForm, reorder_level: e.target.value })} /></Field></div></div>
      </Modal>
      <Modal open={moveOpen} onClose={() => setMoveOpen(false)} title="حركة مخزون" footer={<><Button variant="outline" onClick={() => setMoveOpen(false)}>إلغاء</Button><Button disabled={!moveForm.item_id || !moveForm.quantity || createMove.isPending} onClick={() => createMove.mutate()}>تسجيل</Button></>}>
        <div className="space-y-3"><Field label="الصنف"><Select value={moveForm.item_id} onChange={(e) => setMoveForm({ ...moveForm, item_id: e.target.value })}><option value="">اختر</option>{itemList.map((i: any) => <option key={i.id} value={i.id}>{i.name}</option>)}</Select></Field><Field label="النوع"><Select value={moveForm.movement_type} onChange={(e) => setMoveForm({ ...moveForm, movement_type: e.target.value })}><option value="receive">استلام</option><option value="issue">صرف</option><option value="adjustment_in">تسوية إضافة</option><option value="adjustment_out">تسوية خصم</option><option value="return_in">إرجاع</option></Select></Field><div className="grid gap-3 sm:grid-cols-2"><Field label="الكمية"><Input type="number" min={0.01} value={moveForm.quantity} onChange={(e) => setMoveForm({ ...moveForm, quantity: e.target.value })} /></Field><Field label="تكلفة الوحدة"><Input type="number" min={0} value={moveForm.unit_cost} onChange={(e) => setMoveForm({ ...moveForm, unit_cost: e.target.value })} /></Field></div><Field label="السبب"><Input value={moveForm.reason} onChange={(e) => setMoveForm({ ...moveForm, reason: e.target.value })} /></Field></div>
      </Modal>
      <Modal open={supplierOpen} onClose={() => setSupplierOpen(false)} title="مورد جديد" footer={<><Button variant="outline" onClick={() => setSupplierOpen(false)}>إلغاء</Button><Button disabled={!supplierForm.name || createSupplier.isPending} onClick={() => createSupplier.mutate()}>حفظ</Button></>}>
        <div className="space-y-3"><Field label="الاسم"><Input value={supplierForm.name} onChange={(e) => setSupplierForm({ ...supplierForm, name: e.target.value })} /></Field><Field label="الهاتف"><Input value={supplierForm.phone} onChange={(e) => setSupplierForm({ ...supplierForm, phone: e.target.value })} /></Field><Field label="البريد"><Input value={supplierForm.email} onChange={(e) => setSupplierForm({ ...supplierForm, email: e.target.value })} /></Field></div>
      </Modal>
      <Modal open={poOpen} onClose={() => setPoOpen(false)} title="أمر شراء" footer={<><Button variant="outline" onClick={() => setPoOpen(false)}>إلغاء</Button><Button disabled={!poForm.item_id || !poForm.quantity || createPo.isPending} onClick={() => createPo.mutate()}>إنشاء</Button></>}>
        <div className="space-y-3"><Field label="المورد"><Select value={poForm.supplier_id} onChange={(e) => setPoForm({ ...poForm, supplier_id: e.target.value })}><option value="">غير محدد</option>{(suppliers.data?.items || []).map((s: any) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field><Field label="الصنف"><Select value={poForm.item_id} onChange={(e) => setPoForm({ ...poForm, item_id: e.target.value })}><option value="">اختر</option>{itemList.map((i: any) => <option key={i.id} value={i.id}>{i.name}</option>)}</Select></Field><div className="grid gap-3 sm:grid-cols-2"><Field label="الكمية"><Input type="number" min={0.01} value={poForm.quantity} onChange={(e) => setPoForm({ ...poForm, quantity: e.target.value })} /></Field><Field label="تكلفة الوحدة"><Input type="number" min={0} value={poForm.unit_cost} onChange={(e) => setPoForm({ ...poForm, unit_cost: e.target.value })} /></Field></div></div>
      </Modal>
    </div>
  );
}
