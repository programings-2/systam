import { useQuery } from '@tanstack/react-query';
import { CalendarRange, GitCompare, History, Link2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { api } from '../../lib/api';
import { dateTime } from '../../lib/format';
import { Badge, Button, Empty, ErrorBox, Select, Spinner } from '../ui';
import { conditionName, dictionary, surfaceLabels } from './i18n';
import type { Lang, OdontogramMark, OdontogramVisitSummary, SurfaceCode, ToothDefinition } from './types';

export function HistoryPanel({ events, lang, loading, selectedTooth, onSelectTooth }: {
  events: OdontogramMark[];
  lang: Lang;
  loading: boolean;
  selectedTooth: string | null;
  onSelectTooth: (code: string) => void;
  teeth: ToothDefinition[];
}) {
  const t = dictionary(lang);
  const [filter, setFilter] = useState<'all' | 'tooth'>('all');
  const filtered = useMemo(() => filter === 'tooth' && selectedTooth ? events.filter((event) => event.tooth_code === selectedTooth) : events, [events, filter, selectedTooth]);
  const groups = useMemo(() => {
    const map = new Map<string, { key: string; visit?: any; at?: string | null; events: OdontogramMark[] }>();
    for (const event of filtered) {
      const key = event.visit_id || (event.effective_at || '').slice(0, 10) || 'none';
      const group = map.get(key) || { key, visit: (event as any).visit, at: event.effective_at, events: [] as OdontogramMark[] };
      group.events.push(event);
      map.set(key, group);
    }
    return [...map.values()];
  }, [filtered]);

  if (loading) return <Spinner label={t.loading} />;
  if (!events.length) return <Empty title={t.noHistory} />;

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        <History size={15} className="text-brand-700" />
        <span className="text-xs font-semibold text-slate-700">{t.timeline}</span>
        <Select value={filter} onChange={(event) => setFilter(event.target.value as 'all' | 'tooth')} className="ml-auto w-44 px-2 py-1.5 text-xs">
          <option value="all">{t.allTeeth}</option>
          <option value="tooth" disabled={!selectedTooth}>{selectedTooth ? `${t.tooth} ${selectedTooth}` : t.onlyAffected}</option>
        </Select>
        {selectedTooth && <Button size="sm" variant="outline" onClick={() => onSelectTooth(selectedTooth)}><Link2 size={13} /> {selectedTooth}</Button>}
      </div>
      <div className="max-h-[540px] space-y-3 overflow-y-auto pr-1">
        {groups.map((group) => (
          <div key={group.key} className="rounded-xl border border-slate-100 bg-white">
            <div className="flex items-center justify-between border-b border-slate-50 bg-slate-50/60 px-3 py-2 text-[11px]">
              <span className="font-semibold text-slate-700">{group.visit ? `${t.visit} ${group.visit.visit_number}` : (group.at ? dateTime(group.at) : t.current)}</span>
              <span className="text-slate-400">{group.events.length} {t.actions}</span>
            </div>
            <div className="divide-y divide-slate-50">
              {group.events.map((event, index) => (
                <div key={`${event.tooth_code}-${event.effective_at}-${index}`} className="flex items-center gap-2 px-3 py-2 text-[11px]">
                  <button onClick={() => onSelectTooth(event.tooth_code)} className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600 hover:bg-brand-50 hover:text-brand-700">{event.tooth_code}</button>
                  <span className="min-w-0 flex-1 truncate">
                    {event.event_type === 'clear' ? <span className="text-slate-400">{t.removed} </span> : null}
                    <span className="font-medium text-slate-700">{event.event_type === 'note' ? t.notes : conditionName({ name: event.condition_name || '', name_en: event.condition_name_en }, lang)}</span>
                    {event.surface_code && <span className="text-slate-400"> • {surfaceLabels[lang][event.surface_code]}</span>}
                    {event.notes && <span className="text-slate-400"> • {event.notes}</span>}
                  </span>
                  <span className="shrink-0 text-[10px] text-slate-400">{event.effective_at ? dateTime(event.effective_at) : ''}</span>
                </div>
              ))}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

export function ComparePanel({ patientId, visits, lang }: { patientId: string; visits: OdontogramVisitSummary[]; lang: Lang }) {
  const t = dictionary(lang);
  const candidates = visits.filter((visit) => visit.odontogram_events_count > 0);
  const chronological = [...candidates].sort((a, b) => a.started_at.localeCompare(b.started_at));
  const [from, setFrom] = useState(chronological[0]?.id || '');
  const [to, setTo] = useState(chronological.at(-1)?.id || '');
  const [applied, setApplied] = useState<{ from: string; to: string } | null>(chronological.length >= 2 ? { from: chronological[0].id, to: chronological.at(-1)!.id } : null);

  const { data, isLoading, error } = useQuery({
    queryKey: ['odontogram-compare', patientId, applied?.from, applied?.to],
    queryFn: () => api<any>(`/patients/${patientId}/odontogram/compare?from_visit_id=${applied?.from}&to_visit_id=${applied?.to}`),
    enabled: Boolean(applied?.from && applied?.to && applied.from !== applied.to),
  });

  if (candidates.length < 2) return <Empty title={t.noVisits} hint={t.compareHint} />;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-2 rounded-xl border border-slate-100 bg-slate-50/70 p-3">
        <label className="block text-[11px] text-slate-500">
          {t.fromVisit}
          <Select value={from} onChange={(event) => setFrom(event.target.value)} className="mt-1 min-w-44 px-2 py-1.5 text-xs">
            {chronological.map((visit) => <option key={visit.id} value={visit.id}>{visit.visit_number} — {dateTime(visit.started_at)}</option>)}
          </Select>
        </label>
        <CalendarRange size={16} className="mb-2 text-slate-400" />
        <label className="block text-[11px] text-slate-500">
          {t.toVisit}
          <Select value={to} onChange={(event) => setTo(event.target.value)} className="mt-1 min-w-44 px-2 py-1.5 text-xs">
            {chronological.map((visit) => <option key={visit.id} value={visit.id}>{visit.visit_number} — {dateTime(visit.started_at)}</option>)}
          </Select>
        </label>
        <Button size="sm" disabled={!from || !to || from === to} onClick={() => setApplied({ from, to })}><GitCompare size={14} /> {t.runCompare}</Button>
      </div>
      {error ? <ErrorBox error={error} /> : null}
      {isLoading ? <Spinner label={t.loading} /> : null}
      {data && (
        <div className="space-y-3">
          <div className="grid gap-2 sm:grid-cols-3">
            <div className="rounded-xl border border-slate-100 bg-white p-3"><p className="text-[10px] text-slate-400">{t.fromVisit}</p><p className="mt-1 text-sm font-semibold text-slate-800">{data.from.visit.visit_number}</p><p className="text-[10px] text-slate-400">{dateTime(data.from.at)}</p></div>
            <div className="rounded-xl border border-slate-100 bg-white p-3"><p className="text-[10px] text-slate-400">{t.toVisit}</p><p className="mt-1 text-sm font-semibold text-slate-800">{data.to.visit.visit_number}</p><p className="text-[10px] text-slate-400">{dateTime(data.to.at)}</p></div>
            <div className="rounded-xl border border-brand-100 bg-brand-50 p-3"><p className="text-[10px] text-brand-700">{t.changes}</p><p className="mt-1 text-2xl font-bold text-brand-800">{data.changes.length}</p></div>
          </div>
          {!data.changes.length ? <Empty title={t.noChanges} /> : (
            <div className="overflow-hidden rounded-xl border border-slate-100">
              {data.changes.map((change: any, index: number) => (
                <div key={`${change.key}-${index}`} className="flex flex-wrap items-center gap-2 border-b border-slate-50 px-3 py-2 text-[11px] last:border-0">
                  <span className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-600">{change.tooth_code}</span>
                  <span className="text-slate-500">{change.surface_code ? surfaceLabels[lang][change.surface_code as SurfaceCode] : t.wholeTooth}</span>
                  <Badge tone={change.type === 'added' ? 'green' : 'rose'}>{change.type === 'added' ? t.added : t.removed}</Badge>
                  {change.from && <span className="flex items-center gap-1 text-slate-500"><span className="h-2 w-2 rounded-full" style={{ background: change.from.condition_color || '#cbd5e1' }} />{conditionName({ name: change.from.condition_name || '', name_en: change.from.condition_name_en }, lang)}</span>}
                  {change.from && change.to && <span className="text-slate-300">←</span>}
                  {change.to && <span className="flex items-center gap-1 font-medium text-slate-700"><span className="h-2 w-2 rounded-full" style={{ background: change.to.condition_color || '#cbd5e1' }} />{conditionName({ name: change.to.condition_name || '', name_en: change.to.condition_name_en }, lang)}</span>}
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </div>
  );
}
