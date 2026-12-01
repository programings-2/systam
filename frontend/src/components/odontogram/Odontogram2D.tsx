import { cn } from '../ui';
import { dominantMark, toothLabel } from './layout';
import { archLabels, dictionary, surfaceLabels, surfaceList } from './i18n';
import type { Lang, OdontogramCondition, SurfaceCode, ToothDefinition, ToothView } from './types';

function ToothCell({ tooth, view, conditions, selected, onSelect, lang }: {
  tooth: ToothDefinition;
  view?: ToothView;
  conditions: OdontogramCondition[];
  selected: boolean;
  onSelect: () => void;
  lang: Lang;
}) {
  const mark = dominantMark(view?.marks || []);
  const condition = mark?.condition_id ? conditions.find((c) => c.id === mark.condition_id) : null;
  const color = condition?.display_color || '#ffffff';
  const isMissing = condition?.code === 'missing' || condition?.code === 'extracted';
  const surfaces = surfaceList(tooth.position, lang);

  return (
    <button
      type="button"
      onClick={onSelect}
      title={`${tooth.code} — ${toothLabel(tooth, lang)}`}
      className={cn('group flex w-10 flex-col items-center gap-1 rounded-lg p-1 transition sm:w-11', selected ? 'bg-brand-50 ring-2 ring-brand-500' : 'hover:bg-slate-50')}
    >
      <span className={cn('text-[10px] font-semibold', selected ? 'text-brand-700' : 'text-slate-400')}>{tooth.code}</span>
      <span
        className={cn('relative flex h-10 w-8 items-center justify-center rounded-md border-2 bg-white text-[12px] font-bold shadow-sm sm:h-11 sm:w-9', isMissing && 'border-dashed opacity-55')}
        style={{ borderColor: condition ? color : '#e2e8f0', color: condition ? color : '#64748b', backgroundColor: condition ? `${color}18` : undefined }}
      >
        {condition?.display_symbol || '—'}
        {(view?.marks.filter((m) => m.event_type === 'set').length || 0) > 1 && (
          <span className="absolute -left-1 -top-1 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-slate-700 px-0.5 text-[8px] text-white">
            {view?.marks.filter((m) => m.event_type === 'set').length}
          </span>
        )}
      </span>
      <span className="flex gap-0.5">
        {surfaces.map((surface: SurfaceCode) => {
          const surfaceMark = view?.surfaces[surface]?.find((m) => m.event_type === 'set');
          const surfaceCondition = surfaceMark?.condition_id ? conditions.find((c) => c.id === surfaceMark.condition_id) : null;
          return <span key={surface} title={surfaceLabels[lang][surface]} className="h-1.5 w-1.5 rounded-sm border border-slate-200" style={{ background: surfaceCondition?.display_color || '#fff' }} />;
        })}
      </span>
    </button>
  );
}

function ArchRow({ teeth, views, conditions, selected, onSelect, lang, label }: {
  teeth: ToothDefinition[];
  views: Record<string, ToothView>;
  conditions: OdontogramCondition[];
  selected: string | null;
  onSelect: (code: string) => void;
  lang: Lang;
  label: string;
}) {
  return (
    <div>
      <p className="mb-2 text-center text-[11px] font-medium text-slate-400">{label}</p>
      <div className="flex items-center justify-center gap-0.5" dir="ltr">
        {teeth.map((tooth, index) => (
          <div key={tooth.code} className="flex items-center">
            {index === teeth.length / 2 && <span className="mx-1 h-10 w-px bg-slate-200" />}
            <ToothCell tooth={tooth} view={views[tooth.code]} conditions={conditions} selected={selected === tooth.code} onSelect={() => onSelect(tooth.code)} lang={lang} />
          </div>
        ))}
      </div>
    </div>
  );
}

export default function Odontogram2D({ teeth, views, conditions, selected, onSelect, lang, dentition }: {
  teeth: ToothDefinition[];
  views: Record<string, ToothView>;
  conditions: OdontogramCondition[];
  selected: string | null;
  onSelect: (code: string) => void;
  lang: Lang;
  dentition: 'permanent' | 'primary';
}) {
  const t = dictionary(lang);
  const list = teeth.filter((tooth) => tooth.dentition === dentition);
  const upper = list.filter((tooth) => tooth.arch === 'upper');
  const lower = list.filter((tooth) => tooth.arch === 'lower');
  const right = (items: ToothDefinition[]) => items.filter((tooth) => ['1', '4', '5', '8'].includes(tooth.code[0])).sort((a, b) => b.code.localeCompare(a.code));
  const left = (items: ToothDefinition[]) => items.filter((tooth) => ['2', '3', '6', '7'].includes(tooth.code[0])).sort((a, b) => a.code.localeCompare(b.code));

  return (
    <div className="overflow-x-auto rounded-2xl border border-slate-200 bg-white p-4" dir={lang === 'ar' ? 'rtl' : 'ltr'}>
      <div className="min-w-[640px] space-y-5">
        <ArchRow teeth={[...right(upper), ...left(upper)]} views={views} conditions={conditions} selected={selected} onSelect={onSelect} lang={lang} label={`${archLabels[lang][dentition]} • ${t.upper}`} />
        <div className="border-t border-dashed border-slate-200" />
        <ArchRow teeth={[...right(lower), ...left(lower)]} views={views} conditions={conditions} selected={selected} onSelect={onSelect} lang={lang} label={`${archLabels[lang][dentition]} • ${t.lower}`} />
      </div>
    </div>
  );
}
