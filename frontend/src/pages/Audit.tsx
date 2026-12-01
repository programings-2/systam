import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Badge, Card, Empty, ErrorBox, Input, PageHeader, Spinner, Table } from '../components/ui';
import { apiList } from '../lib/api';
import { dateTime } from '../lib/format';

export default function Audit() {
  const [page, setPage] = useState(1);
  const { data, isLoading, error } = useQuery({ queryKey: ['audit', page], queryFn: () => apiList<any>('/audit-logs', { query: { page, per_page: 30 } }) });
  return (
    <div>
      <PageHeader title="سجل التدقيق" subtitle="كل عملية حساسة مسجلة مع المستخدم والوقت" />
      {error ? <ErrorBox error={error} /> : null}
      <Card>
        {isLoading ? <Spinner /> : !data?.items.length ? <Empty title="لا سجلات" /> : (
          <Table headers={['الحدث', 'المستخدم', 'الكيان', 'الوقت', 'التفاصيل']}>
            {data.items.map((l: any) => (
              <tr key={l.id} className="text-xs">
                <td className="px-3 py-3"><Badge tone="teal">{l.action || l.event}</Badge></td>
                <td className="px-3 py-3">{l.actor?.name || l.user?.name || '—'}</td>
                <td className="px-3 py-3">{l.auditable_type?.split('\\').pop() || l.entity_type || '—'}</td>
                <td className="px-3 py-3">{dateTime(l.created_at)}</td>
                <td className="px-3 py-3 max-w-xs truncate text-slate-400" title={JSON.stringify(l.metadata || l.properties)}>{JSON.stringify(l.metadata || l.properties || {})}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </div>
  );
}
