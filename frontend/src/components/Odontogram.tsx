import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Box, Eye, EyeOff, GitCompare, History, Languages, LayoutGrid, Printer, RotateCcw, Scan } from 'lucide-react';
import { lazy, Suspense, useEffect, useMemo, useState } from 'react';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import { dateTime, fullName } from '../lib/format';
import { Badge, Button, ErrorBox, Spinner, cn } from './ui';
import Odontogram2D from './odontogram/Odontogram2D';
import { ComparePanel, HistoryPanel } from './odontogram/HistoryComparePanels';
import ToothDetailPanel, { Legend } from './odontogram/ToothDetailPanel';
import type { CameraView } from './odontogram/ToothScene';
import { conditionName, dictionary, surfaceLabels } from './odontogram/i18n';
import { buildToothMap, dentitionOf } from './odontogram/layout';
import type { Dentition, Lang, OdontogramMark, OdontogramPayload, SurfaceCode } from './odontogram/types';

const ToothScene = lazy(() => import('./odontogram/ToothScene'));

type Tab = 'current' | 'history' | 'compare';
type Mode = '3d' | '2d';
type ArchView = 'both' | 'upper' | 'lower';

function supportsWebGL(): boolean {
  try {
    const canvas = document.createElement('canvas');
    return Boolean(window.WebGLRenderingContext && (canvas.getContext('webgl2') || canvas.getContext('webgl')));
  } catch {
    return false;
  }
}

function normalizeHistory(events: any[]): OdontogramMark[] {
  return (events || []).map((event) => ({
    ...event,
    condition_name: event.condition?.name,
    condition_name_en: event.condition?.name_en,
    condition_symbol: event.condition?.display_symbol,
    condition_color: event.condition?.display_color,
    condition_code: event.condition?.code,
    condition_category: event.condition?.category,
  }));
}

export default function Odontogram({ patientId, visitId, visit }: { patientId: string; visitId?: string; visit?: any }) {
  const qc = useQueryClient();
  const { session } = useAuth();
  const userKey = session?.user.id ?? 'guest';
  const langKey = `squrtx.odontogram.lang.${userKey}`;
  const modeKey = `squrtx.odontogram.mode.${userKey}`;
  const webglSupported = useMemo(supportsWebGL, []);
  const [lang, setLang] = useState<Lang>(() => (localStorage.getItem(langKey) === 'en' ? 'en' : 'ar'));
  const [tab, setTab] = useState<Tab>('current');
  const [mode, setMode] = useState<Mode>(() => {
    if (!webglSupported) return '2d';
    return localStorage.getItem(modeKey) === '2d' ? '2d' : '3d';
  });
  const chooseMode = (next: Mode) => {
    setMode(next);
    localStorage.setItem(modeKey, next);
  };
  const [dentition, setDentition] = useState<Dentition>('permanent');
  const [selected, setSelected] = useState<string | null>(null);
  const [selectedSurfaces, setSelectedSurfaces] = useState<SurfaceCode[]>([]);
  const [wholeTooth, setWholeTooth] = useState(false);
  const [conditionId, setConditionId] = useState('');
  const [note, setNote] = useState('');
  const [visitDiagnosisId, setVisitDiagnosisId] = useState('');
  const [planItemId, setPlanItemId] = useState('');
  const [showLabels, setShowLabels] = useState(true);
  const [showGums, setShowGums] = useState(true);
  const [archView, setArchView] = useState<ArchView>('both');
  const upperVisible = archView !== 'lower';
  const lowerVisible = archView !== 'upper';
  const [cameraView, setCameraView] = useState<CameraView>('front');
  const [autoRotate, setAutoRotate] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const [saved, setSaved] = useState(false);

  const t = dictionary(lang);
  const readOnly = Boolean(visit && visit.status && visit.status !== 'draft');

  useEffect(() => {
    localStorage.setItem(langKey, lang);
  }, [lang, langKey]);

  useEffect(() => {
    if (!saved) return;
    const timer = window.setTimeout(() => setSaved(false), 3000);
    return () => window.clearTimeout(timer);
  }, [saved]);

  const { data, isLoading, error: loadError } = useQuery({
    queryKey: ['odontogram', patientId],
    queryFn: () => api<OdontogramPayload>(`/patients/${patientId}/odontogram`),
  });

  const { data: historyRaw, isLoading: historyLoading } = useQuery({
    queryKey: ['odontogram-history', patientId],
    queryFn: () => api<any[]>(`/patients/${patientId}/odontogram/history`),
  });

  const history = useMemo(() => normalizeHistory(historyRaw || []), [historyRaw]);

  const save = useMutation({
    mutationFn: (events: any[]) => api(`/patients/${patientId}/odontogram/events`, {
      method: 'POST',
      body: { visit_id: visitId || null, events },
    }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['odontogram', patientId] });
      qc.invalidateQueries({ queryKey: ['odontogram-history', patientId] });
      qc.invalidateQueries({ queryKey: ['patient', patientId] });
      if (visitId) qc.invalidateQueries({ queryKey: ['visit', visitId] });
      setNote('');
      setSaved(true);
    },
    onError: setError,
  });

  const teeth = data?.teeth || [];
  const conditions = data?.conditions || [];
  const views = useMemo(() => buildToothMap(teeth, data?.state || []), [teeth, data?.state]);
  const selectedTooth = teeth.find((tooth) => tooth.code === selected);
  const selectedView = selected ? views[selected] : undefined;

  const summary = useMemo(() => {
    const marks = (data?.state || []).filter((mark) => mark.event_type === 'set');
    const affected = new Set(marks.map((mark) => mark.tooth_code));
    return { marks, affected: affected.size };
  }, [data?.state]);

  if (isLoading) return <Spinner label={t.loading} />;
  if (loadError) return <ErrorBox error={loadError} />;
  if (!data) return <ErrorBox error={new Error(t.modelError)} />;

  const selectTooth = (code: string) => {
    setError(null);
    setSelected(code);
    setSelectedSurfaces([]);
    setWholeTooth(false);
    const nextDentition = dentitionOf(code);
    if (nextDentition !== dentition) setDentition(nextDentition);
  };

  const toggleSurface = (surface: SurfaceCode) => {
    setWholeTooth(false);
    setSelectedSurfaces((current) => current.includes(surface) ? current.filter((item) => item !== surface) : [...current, surface]);
    const existing = selectedView?.surfaces[surface]?.filter((mark) => mark.event_type === 'set').at(-1);
    if (existing?.condition_id) setConditionId(existing.condition_id);
  };

  const toggleWholeTooth = () => {
    setWholeTooth((value) => !value);
    setSelectedSurfaces([]);
    const existing = selectedView?.whole.filter((mark) => mark.event_type === 'set').at(-1);
    if (existing?.condition_id) setConditionId(existing.condition_id);
  };

  const contextFields = () => ({
    visit_diagnosis_id: visitDiagnosisId || null,
    treatment_plan_item_id: planItemId || null,
  });

  const applyCondition = () => {
    if (!selected || !selectedView) return;
    if (!conditionId) { setError(new Error(t.selectConditionFirst)); return; }
    if (!selectedSurfaces.length && !wholeTooth) { setError(new Error(t.selectSurfaceFirst)); return; }
    const surfaces: (SurfaceCode | null)[] = wholeTooth ? [null] : selectedSurfaces;
    const events: any[] = [];
    for (const surface of surfaces) {
      const existing = surface ? (selectedView.surfaces[surface] || []) : selectedView.whole;
      for (const mark of existing.filter((item) => item.event_type === 'set')) {
        events.push({ tooth_code: selected, surface_code: surface, condition_id: mark.condition_id, event_type: 'clear' });
      }
      events.push({ tooth_code: selected, surface_code: surface, condition_id: conditionId, event_type: 'set', notes: note || null, ...contextFields() });
    }
    save.mutate(events);
  };

  const clearMarks = (marks: OdontogramMark[]) => {
    const active = marks.filter((mark) => mark.event_type === 'set');
    if (!active.length) return;
    save.mutate(active.map((mark) => ({
      tooth_code: mark.tooth_code,
      surface_code: mark.surface_code,
      condition_id: mark.condition_id,
      event_type: 'clear',
      ...contextFields(),
    })));
  };

  const clearSelection = () => {
    if (!selectedView) return;
    if (selectedSurfaces.length) {
      clearMarks(selectedSurfaces.flatMap((surface) => selectedView.surfaces[surface] || []));
    } else if (wholeTooth) {
      clearMarks(selectedView.whole);
    } else {
      clearMarks(selectedView.marks);
    }
  };

  const clearTooth = () => selectedView && clearMarks(selectedView.marks);

  const detailPanel = selectedTooth ? (
    <ToothDetailPanel
      tooth={selectedTooth}
      view={selectedView}
      conditions={conditions}
      lang={lang}
      selectedSurfaces={selectedSurfaces}
      onToggleSurface={toggleSurface}
      wholeTooth={wholeTooth}
      onToggleWholeTooth={toggleWholeTooth}
      conditionId={conditionId}
      setConditionId={setConditionId}
      note={note}
      setNote={setNote}
      onApply={applyCondition}
      onClear={clearSelection}
      onClearMark={(mark) => clearMarks([mark])}
      onClearTooth={clearTooth}
      saving={save.isPending}
      readOnly={readOnly}
      visit={visit}
      visitDiagnosisId={visitDiagnosisId}
      setVisitDiagnosisId={setVisitDiagnosisId}
      planItemId={planItemId}
      setPlanItemId={setPlanItemId}
      history={history}
    />
  ) : null;

  return (
    <div className="space-y-4" dir={lang === 'ar' ? 'rtl' : 'ltr'} lang={lang}>
      <div className="flex flex-wrap items-start justify-between gap-3 print:hidden">
        <div>
          <div className="flex items-center gap-2">
            <h3 className="text-base font-bold text-slate-900">{t.title}</h3>
            <Badge tone="teal">3D</Badge>
            {data.last_updated_at && <span className="text-[10px] text-slate-400">{t.generated}: {dateTime(data.last_updated_at)}</span>}
          </div>
          <p className="mt-0.5 text-[11px] text-slate-500">{t.subtitle}</p>
        </div>
        <div className="flex flex-wrap items-center gap-1.5">
          <Button size="sm" variant="outline" onClick={() => setLang(lang === 'ar' ? 'en' : 'ar')}><Languages size={14} /> {t.language}</Button>
          <Button size="sm" variant="outline" onClick={() => window.print()}><Printer size={14} /> {t.print}</Button>
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-2 print:hidden">
        <div className="flex flex-wrap gap-1.5">
          {([['current', t.current, Scan], ['history', t.history, History], ['compare', t.compare, GitCompare]] as const).map(([key, title, Icon]) => (
            <button key={key} onClick={() => setTab(key as Tab)} className={cn('inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-xs font-medium transition', tab === key ? 'bg-brand-700 text-white shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50')}>
              <Icon size={14} /> {title}
            </button>
          ))}
        </div>
        {tab === 'current' && (
          <div className="flex flex-wrap items-center gap-1.5">
            <div className="flex rounded-xl bg-white p-0.5 ring-1 ring-slate-200">
              <button onClick={() => chooseMode('3d')} className={cn('inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px]', mode === '3d' ? 'bg-brand-700 text-white' : 'text-slate-500')}><Box size={13} /> {t.view3d}</button>
              <button onClick={() => chooseMode('2d')} className={cn('inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px]', mode === '2d' ? 'bg-brand-700 text-white' : 'text-slate-500')}><LayoutGrid size={13} /> {t.view2d}</button>
            </div>
            <div className="flex rounded-xl bg-white p-0.5 ring-1 ring-slate-200">
              <button onClick={() => { setDentition('permanent'); setSelected(null); }} className={cn('rounded-lg px-2.5 py-1.5 text-[11px]', dentition === 'permanent' ? 'bg-slate-800 text-white' : 'text-slate-500')}>{t.permanent}</button>
              <button onClick={() => { setDentition('primary'); setSelected(null); }} className={cn('rounded-lg px-2.5 py-1.5 text-[11px]', dentition === 'primary' ? 'bg-slate-800 text-white' : 'text-slate-500')}>{t.primary}</button>
            </div>
          </div>
        )}
      </div>

      {!webglSupported && <div className="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 print:hidden">{t.webglUnavailable}</div>}
      {error ? <ErrorBox error={error} /> : null}
      {saved && <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-700 print:hidden">{t.saveSuccess}</div>}

      {tab === 'current' && (
        <>
          {mode === '3d' ? (
            <div className="grid gap-3 xl:grid-cols-[minmax(0,1fr)_390px]">
              <div className="space-y-2">
                <Suspense fallback={<div className="flex h-[560px] items-center justify-center rounded-2xl border border-slate-200 bg-white"><Spinner label={t.loading} /></div>}>
                <ToothScene
                  teeth={teeth}
                  views={views}
                  conditions={conditions}
                  selected={selected}
                  onSelect={selectTooth}
                  dentition={dentition}
                  lang={lang}
                  showLabels={showLabels}
                  showGums={showGums}
                  upperVisible={upperVisible}
                  lowerVisible={lowerVisible}
                  cameraView={cameraView}
                  autoRotate={autoRotate}
                  onFallback={() => setMode('2d')}
                />
                </Suspense>
                <div className="flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-100 bg-white p-2 print:hidden">
                  <Button size="sm" variant="outline" onClick={() => setCameraView('front')}>{t.front}</Button>
                  <Button size="sm" variant="outline" onClick={() => setCameraView('top')}>{t.top}</Button>
                  <Button size="sm" variant="outline" onClick={() => setCameraView('bottom')}>{t.bottom}</Button>
                  <Button size="sm" variant="outline" onClick={() => setCameraView('left')}>{t.left}</Button>
                  <Button size="sm" variant="outline" onClick={() => setCameraView('right')}>{t.right}</Button>
                  <Button size="sm" variant="ghost" onClick={() => setCameraView('reset')}><RotateCcw size={13} /> {t.resetView}</Button>
                  <span className="mx-1 h-5 w-px bg-slate-200" />
                  <button onClick={() => setShowLabels((value) => !value)} className={cn('inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-[11px]', showLabels ? 'bg-brand-50 text-brand-700' : 'text-slate-400')}>{showLabels ? <Eye size={13} /> : <EyeOff size={13} />} {t.showLabels}</button>
                  <button onClick={() => setShowGums((value) => !value)} className={cn('inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-[11px]', showGums ? 'bg-brand-50 text-brand-700' : 'text-slate-400')}>{t.showGums}</button>
                  <div className="flex rounded-lg bg-slate-50 p-0.5 ring-1 ring-slate-200">
                    {([['both', t.archBoth], ['upper', t.archUpperOnly], ['lower', t.archLowerOnly]] as const).map(([key, label]) => (
                      <button key={key} onClick={() => setArchView(key)} className={cn('rounded-md px-2 py-1 text-[10px]', archView === key ? 'bg-white font-semibold text-brand-700 shadow-sm' : 'text-slate-500')}>{label}</button>
                    ))}
                  </div>
                  <select
                    value={selected ?? ''}
                    onChange={(event) => event.target.value && selectTooth(event.target.value)}
                    aria-label={t.selectTooth}
                    className="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-[11px] text-slate-600"
                  >
                    <option value="">{t.selectTooth}</option>
                    {teeth.filter((tooth) => tooth.dentition === dentition).sort((a, b) => a.code.localeCompare(b.code)).map((tooth) => (
                      <option key={tooth.code} value={tooth.code}>{tooth.code} — {tooth.display_name}</option>
                    ))}
                  </select>
                  <button onClick={() => setAutoRotate((value) => !value)} className={cn('ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-[11px]', autoRotate ? 'bg-brand-50 text-brand-700' : 'text-slate-400')}>{t.rotateHint.split('•')[0]}</button>
                </div>
              </div>
              <div className="rounded-2xl border border-slate-200 bg-white p-4">
                {detailPanel || (
                  <div className="flex h-full min-h-80 flex-col items-center justify-center gap-3 text-center">
                    <div className="rounded-full bg-brand-50 p-4 text-brand-600"><Scan size={30} /></div>
                    <div>
                      <p className="text-sm font-semibold text-slate-700">{t.selectTooth}</p>
                      <p className="mt-1 max-w-xs text-xs text-slate-400">{t.selectHint}</p>
                    </div>
                    <div className="grid grid-cols-2 gap-2 text-center">
                      <div className="rounded-xl bg-slate-50 px-3 py-2"><p className="text-lg font-bold text-slate-800">{summary.affected}</p><p className="text-[10px] text-slate-400">{t.affectedTeeth}</p></div>
                      <div className="rounded-xl bg-slate-50 px-3 py-2"><p className="text-lg font-bold text-slate-800">{summary.marks.length}</p><p className="text-[10px] text-slate-400">{t.totalMarks}</p></div>
                    </div>
                  </div>
                )}
              </div>
            </div>
          ) : (
            <div className="grid gap-3 xl:grid-cols-[minmax(0,1fr)_390px]">
              <div className="space-y-2">
                <Odontogram2D teeth={teeth} views={views} conditions={conditions} selected={selected} onSelect={selectTooth} lang={lang} dentition={dentition} />
                <Legend conditions={conditions} lang={lang} />
              </div>
              <div className="rounded-2xl border border-slate-200 bg-white p-4">
                {detailPanel || <div className="flex min-h-80 flex-col items-center justify-center text-center text-sm text-slate-400"><p>{t.selectTooth}</p><p className="mt-1 text-xs">{t.selectHint}</p></div>}
              </div>
            </div>
          )}
          {mode === '3d' && <Legend conditions={conditions} lang={lang} />}
        </>
      )}

      {tab === 'history' && (
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
          <HistoryPanel events={history} lang={lang} loading={historyLoading} selectedTooth={selected} onSelectTooth={selectTooth} teeth={teeth} />
        </div>
      )}

      {tab === 'compare' && (
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
          <ComparePanel patientId={patientId} visits={data.visits || []} lang={lang} />
        </div>
      )}

      <div className="odontogram-print hidden" dir={lang === 'ar' ? 'rtl' : 'ltr'}>
        <div className="mb-4 flex items-start justify-between border-b-2 border-slate-800 pb-3">
          <div>
            <h1 className="text-xl font-bold text-slate-900">{t.printTitle}</h1>
            <p className="text-xs text-slate-600">{fullName(data.patient)} • {data.patient.medical_record_no}</p>
          </div>
          <div className="text-left text-[10px] text-slate-500">
            <p>SQURTX Dental Cloud</p>
            <p>{t.generated}: {new Date().toLocaleString(lang === 'ar' ? 'ar' : 'en')}</p>
            {visit && <p>{t.visit}: {visit.visit_number}</p>}
          </div>
        </div>
        <Odontogram2D teeth={teeth} views={views} conditions={conditions} selected={null} onSelect={() => {}} lang={lang} dentition={dentition} />
        <div className="mt-3"><Legend conditions={conditions} lang={lang} /></div>
        <table className="mt-4 w-full border-collapse text-[10px]">
          <thead><tr className="border-b border-slate-300 text-right"><th className="p-1">{t.tooth}</th><th className="p-1">{t.surface}</th><th className="p-1">{t.condition}</th><th className="p-1">{t.note}</th><th className="p-1">{t.time}</th></tr></thead>
          <tbody>
            {summary.marks.map((mark, index) => (
              <tr key={`${mark.tooth_code}-${mark.surface_code}-${index}`} className="border-b border-slate-100">
                <td className="p-1 font-bold">{mark.tooth_code}</td>
                <td className="p-1">{mark.surface_code ? surfaceLabels[lang][mark.surface_code] : t.wholeTooth}</td>
                <td className="p-1">{conditionName({ name: mark.condition_name || '', name_en: mark.condition_name_en }, lang)}</td>
                <td className="p-1">{mark.notes || '—'}</td>
                <td className="p-1">{mark.effective_at ? dateTime(mark.effective_at) : '—'}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
