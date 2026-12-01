export const money = (value: number | string | null | undefined, currency = 'YER') => {
  const n = Number(value ?? 0);
  return `${n.toLocaleString('ar-YE', { minimumFractionDigits: 0, maximumFractionDigits: 2 })} ${currency}`;
};

export const dateTime = (value?: string | null) => {
  if (!value) return '—';
  return new Date(value).toLocaleString('ar-YE', { dateStyle: 'medium', timeStyle: 'short' });
};

export const dateOnly = (value?: string | null) => {
  if (!value) return '—';
  return new Date(value).toLocaleDateString('ar-YE', { dateStyle: 'medium' });
};

export const timeOnly = (value?: string | null) => {
  if (!value) return '—';
  return new Date(value).toLocaleTimeString('ar-YE', { hour: '2-digit', minute: '2-digit' });
};

export const toLocalInput = (d: Date) => {
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

export const fullName = (p?: { first_name?: string; middle_name?: string | null; last_name?: string } | null) =>
  p ? [p.first_name, p.middle_name, p.last_name].filter(Boolean).join(' ') : '—';

export const statusLabels: Record<string, string> = {
  active: 'نشط', inactive: 'غير نشط', archived: 'مؤرشف', suspended: 'معلق',
  booked: 'محجوز', confirmed: 'مؤكد', checked_in: 'بانتظار الكشف', in_progress: 'قيد الكشف',
  completed: 'مكتمل', cancelled: 'ملغي', no_show: 'لم يحضر', requested: 'طلب حجز',
  draft: 'مسودة', signed: 'موقع', amended: 'معدل',
  proposed: 'مقترح', approved: 'موافق عليه', partially_approved: 'موافقة جزئية', rejected: 'مرفوض',
  issued: 'صادرة', partially_paid: 'مدفوعة جزئياً', paid: 'مدفوعة', voided: 'ملغاة',
  open: 'مفتوح', closed: 'مغلق', completed_payment: 'مكتمل',
  trialing: 'تجريبي', past_due: 'متأخر', expired: 'منتهي', cancelled_sub: 'ملغي',
  pending: 'قيد الانتظار', sent: 'مرسل للمختبر', received: 'مستلم',
  receive: 'استلام', issue: 'صرف', adjust: 'تسوية', transfer: 'تحويل', return: 'إرجاع',
  cash: 'نقداً', card: 'بطاقة', bank_transfer: 'تحويل بنكي', wallet: 'محفظة',
};

export const label = (value?: string | null) => (value ? statusLabels[value] || value : '—');
