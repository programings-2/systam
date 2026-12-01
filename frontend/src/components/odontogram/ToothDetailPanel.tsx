import { AlertTriangle, Check, Eraser, RotateCcw, Trash2 } from 'lucide-react';
import { Badge, Button, Select, cn } from '../ui';
import { dateTime } from '../../lib/format';
import { archLabels, conditionName, dictionary, surfaceLabels, surfaceList } from './i18n';
import { toothLabel } from './layout';
import type { Lang, OdontogramCondition, OdontogramMark, SurfaceCode, ToothDefinition, ToothView } from './types';

export function Legend({ conditions, lang }: { conditions: OdontogramCondition[]; lang: Lang }) {
  const t = dictionary(lang);
  return (
    <div className="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
      <p className="mb-2 text-[11px] font-semibold text-slate-500">{t.legend}</p>
      <div className="flex flex-wrap gap-x-4 gap-y-2 text-[11px] text-slate-600">
        {conditions.map((condition) => (
          <span key={condition.id} className="inline-flex items-center gap-1.5">
            <span className="flex h-4 w-4 items-center justify-center rounded text-[9px] font-bold text-white" style={{ background: condition.display_color }}>{condition.display_symbol}</span>
            {conditionName(condition, lang)}
          </span>
        ))}
      </div>
    </div>
  );
}

function SurfaceButton({ surface, mark, selected, onClick, lang, readOnly }: {
  surface: SurfaceCode;
  mark?: OdontogramMark;
  selected: boolean;
  onClick: () => void;
  lang: Lang;
  readOnly: boolean;
}) {
  return (
    <button type="button" disabled={readOnly} onClick={onClick}
      className={cn('flex min-h-12 flex-col items-center justify-center rounded-xl border-2 px-2 py-1 text-[11px] transition', selected ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-slate-200 bg-white text-slate-600 hover:border-brand-300', readOnly && 'cursor-not-allowed opacity-70')}>
      <span className="font-medium">{surfaceLabels[lang][surface]}</span>
      <span className="mt-0.5 flex items-center gap-1 text-[9px] text-slate-400">
        {mark?.condition_id ? <><span className="inline-block h-2 w-2 rounded-full" style={{ background: mark.condition_color || '#cbd5e1' }} />{mark.condition_symbol}</> : '—'}
      </span>
    </button>
  );
}

export default function ToothDetailPanel({ tooth, view, conditions, lang, selectedSurfaces, onToggleSurface, wholeTooth, onToggleWholeTooth, conditionId, setConditionId, note, setNote, onApply, onClear, onClearMark, onClearTooth, saving, readOnly, visit, visitDiagnosisId, setVisitDiagnosisId, planItemId, setPlanItemId, history }: {
  tooth: ToothDefinition;
  view?: ToothView;
  conditions: OdontogramCondition[];
  lang: Lang;
  selectedSurfaces: SurfaceCode[];
  onToggleSurface: (surface: SurfaceCode) => void;
  wholeTooth: boolean;
  onToggleWholeTooth: () => void;
  conditionId: string;
  setConditionId: (value: string) => void;
  note: string;
  setNote: (value: string) => void;
  onApply: () => void;
  onClear: () => void;
  onClearMark: (mark: OdontogramMark) => void;
  onClearTooth: () => void;
  saving: boolean;
  readOnly: boolean;
  visit?: any;
  visitDiagnosisId: string;
  setVisitDiagnosisId: (value: string) => void;
  planItemId: string;
  setPlanItemId: (value: string) => void;
  history: OdontogramMark[];
}) {
  const t = dictionary(lang);
  const surfaces = surfaceList(tooth.position, lang);
  const planItems = (visit?.treatmentPlans || []).flatMap((plan: any) => (plan.items || []).map((item: any) => ({ ...item, plan_number: plan.plan_number, plan_title: plan.title })));
  const toothHistory = history.filter((event) => event.tooth_code === tooth.code).slice(0, 12);
  const activeMarks = (view?.marks || []).filter((mark) => mark.event_type === 'set');

  return (
    <div className="space-y-4" data-testid="tooth-detail-panel">
      <div className="rounded-2xl border border-brand-100 bg-gradient-to-br from-brand-50 to-white p-4">
        <div className="flex items-start justify-between gap-2">
          <div>
            <p className="text-[11px] text-brand-700">{t.selected}</p>
            <p className="mt-0.5 text-2xl font-bold text-slate-900">{tooth.code}</p>
            <p className="text-xs text-slate-600">{toothLabel(tooth, lang)}</p>
          </div>
          <Badge tone="teal">{archLabels[lang][tooth.dentition]} • {archLabels[lang][tooth.arch]}</Badge>
        </div>
        <div className="mt-3 grid grid-cols-2 gap-2 text-[11px] text-slate-500">
          <span>{t.position}: <b className="text-slate-700">{tooth.position}</b></span>
          <span>{t.condition}: <b className="text-slate-700">{view?.dominant ? conditionName({ name: view.dominant.condition_name || '', name_en: view.dominant.condition_name_en }, lang) : t.healthy}</b></span>
        </div>
      </div>

      {readOnly && <div className="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800"><AlertTriangle size={14} /> {t.signedVisit}</div>}

      <div>
        <div className="mb-1.5 flex items-center justify-between">
          <p className="text-xs font-semibold text-slate-700">{t.surfaces}</p>
          <span className="text-[10px] text-slate-400">{t.surfaceHint}</span>
        </div>
        <div className="grid grid-cols-3 gap-1.5 sm:grid-cols-5">
          {surfaces.map((surface) => {
            const mark = (view?.surfaces[surface] || []).filter((item) => item.event_type === 'set').at(-1);
            return <SurfaceButton key={surface} surface={surface} mark={mark} selected={selectedSurfaces.includes(surface)} onClick={() => onToggleSurface(surface)} lang={lang} readOnly={readOnly} />;
          })}
        </div>
        <button type="button" disabled={readOnly} onClick={onToggleWholeTooth}
          className={cn('mt-1.5 w-full rounded-lg border px-2 py-1.5 text-[11px] transition', wholeTooth ? 'border-brand-600 bg-brand-50 font-semibold text-brand-800' : 'border-slate-200 text-slate-500', readOnly && 'cursor-not-allowed opacity-70')}>
          {t.wholeTooth}
        </button>
      </div>

      <div>
        <p className="mb-1.5 text-xs font-semibold text-slate-700">{t.condition}</p>
        <div className="grid grid-cols-2 gap-1.5">
          {conditions.map((condition) => (
            <button key={condition.id} type="button" disabled={readOnly} onClick={() => setConditionId(condition.id)}
              className={cn('flex items-center gap-2 rounded-lg border px-2 py-1.5 text-right text-[11px] transition', conditionId === condition.id ? 'border-brand-600 bg-brand-50 font-semibold text-brand-800' : 'border-slate-200 bg-white text-slate-600 hover:border-brand-300', readOnly && 'cursor-not-allowed opacity-70')}>
              <span className="flex h-5 w-5 shrink-0 items-center justify-center rounded text-[9px] font-bold text-white" style={{ background: condition.display_color }}>{condition.display_symbol}</span>
              <span className="truncate">{conditionName(condition, lang)}</span>
              {conditionId === condition.id && <Check size={12} className="ml-auto shrink-0 text-brand-700" />}
            </button>
          ))}
        </div>
      </div>

      <div className="grid gap-2 sm:grid-cols-2">
        <label className="block text-[11px] text-slate-500 sm:col-span-2">
          {t.note}
          <input value={note} onChange={(event) => setNote(event.target.value)} disabled={readOnly} className="mt-1 w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs" placeholder={lang === 'ar' ? 'تفاصيل الحالة...' : 'Condition details...'} />
        </label>
        {visit && (
          <>
            <label className="block text-[11px] text-slate-500">
              {t.diagnosis} <span className="text-slate-300">({t.optional})</span>
              <Select value={visitDiagnosisId} onChange={(event) => setVisitDiagnosisId(event.target.value)} disabled={readOnly} className="mt-1 px-2 py-1.5 text-xs">
                <option value="">—</option>
                {(visit.visitDiagnoses || []).map((diagnosis: any) => (
                  <option key={diagnosis.id} value={diagnosis.id}>{diagnosis.diagnosis?.code} — {diagnosis.diagnosis?.name}</option>
                ))}
              </Select>
            </label>
            <label className="block text-[11px] text-slate-500">
              {t.planItem} <span className="text-slate-300">({t.optional})</span>
              <Select value={planItemId} onChange={(event) => setPlanItemId(event.target.value)} disabled={readOnly} className="mt-1 px-2 py-1.5 text-xs">
                <option value="">—</option>
                {planItems.filter((item: any) => !item.tooth_code || item.tooth_code === tooth.code).map((item: any) => (
                  <option key={item.id} value={item.id}>{item.plan_number} — {item.description}</option>
                ))}
              </Select>
            </label>
          </>
        )}
      </div>

      <div className="flex flex-wrap gap-2">
        <Button size="sm" disabled={readOnly || saving || !conditionId || (!selectedSurfaces.length && !wholeTooth)} onClick={onApply}>
          <Check size={14} /> {saving ? t.saving : t.apply}
        </Button>
        <Button size="sm" variant="outline" disabled={readOnly || saving} onClick={onClear}><Eraser size={14} /> {t.clear}</Button>
        <Button size="sm" variant="ghost" disabled={readOnly || saving || !activeMarks.length} onClick={onClearTooth}><RotateCcw size={14} /> {t.clearTooth}</Button>
      </div>

      <div>
        <p className="mb-1.5 text-xs font-semibold text-slate-700">{t.marksForTooth}</p>
        {!activeMarks.length ? <p className="rounded-lg bg-slate-50 px-3 py-2 text-[11px] text-slate-400">{t.noMarks}</p> : (
          <div className="space-y-1">
            {activeMarks.map((mark, index) => (
              <div key={`${mark.condition_id}-${mark.surface_code}-${index}`} className="flex items-center gap-2 rounded-lg border border-slate-100 px-2 py-1.5 text-[11px]">
                <span className="flex h-4 w-4 shrink-0 items-center justify-center rounded text-[8px] font-bold text-white" style={{ background: mark.condition_color || '#94a3b8' }}>{mark.condition_symbol || '•'}</span>
                <span className="min-w-0 flex-1 truncate">{mark.surface_code ? surfaceLabels[lang][mark.surface_code] : t.wholeTooth} — {conditionName({ name: mark.condition_name || '', name_en: mark.condition_name_en }, lang)}</span>
                {!readOnly && <button type="button" onClick={() => onClearMark(mark)} className="text-slate-300 hover:text-rose-600" title={t.clear}><Trash2 size={12} /></button>}
              </div>
            ))}
          </div>
        )}
      </div>

      {toothHistory.length > 0 && (
        <div>
          <p className="mb-1.5 text-xs font-semibold text-slate-700">{t.timeline}</p>
          <div className="max-h-48 space-y-1 overflow-y-auto pr-1">
            {toothHistory.map((event, index) => (
              <div key={`${event.tooth_code}-${event.effective_at}-${event.condition_id}-${event.surface_code}-${index}`} className="rounded-lg bg-slate-50 px-2 py-1.5 text-[10px] text-slate-500">
                <span className="font-medium text-slate-700">{event.event_type === 'clear' ? t.removed : conditionName({ name: event.condition_name || '', name_en: event.condition_name_en }, lang)}</span>
                {event.surface_code ? ` • ${surfaceLabels[lang][event.surface_code]}` : ''}
                <span className="float-left text-slate-400">{event.effective_at ? dateTime(event.effective_at) : ''}</span>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
