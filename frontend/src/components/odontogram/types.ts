export type Lang = 'ar' | 'en';
export type Dentition = 'permanent' | 'primary';
export type Arch = 'upper' | 'lower';
export type SurfaceCode = 'mesial' | 'distal' | 'buccal' | 'lingual' | 'occlusal' | 'incisal';

export interface ToothDefinition {
  code: string;
  dentition: Dentition;
  arch: Arch;
  position: number;
  display_name: string;
  display_name_en?: string | null;
}

export interface OdontogramCondition {
  id: string;
  code: string;
  name: string;
  name_en?: string | null;
  category: string;
  display_color: string;
  display_symbol: string;
}

export interface OdontogramMark {
  tooth_code: string;
  surface_code: SurfaceCode | null;
  condition_id: string | null;
  condition_code?: string | null;
  condition_name?: string | null;
  condition_name_en?: string | null;
  condition_symbol?: string | null;
  condition_color?: string | null;
  condition_category?: string | null;
  event_type: 'set' | 'clear' | 'note';
  notes?: string | null;
  visit_id?: string | null;
  visit_diagnosis_id?: string | null;
  treatment_plan_item_id?: string | null;
  effective_at?: string | null;
  recorded_by?: string | null;
}

export interface OdontogramVisitSummary {
  id: string;
  visit_number: string;
  status: string;
  started_at: string;
  signed_at?: string | null;
  odontogram_events_count: number;
}

export interface OdontogramPayload {
  patient: {
    id: string;
    medical_record_no: string;
    first_name: string;
    middle_name?: string | null;
    last_name: string;
  };
  teeth: ToothDefinition[];
  conditions: OdontogramCondition[];
  state: OdontogramMark[];
  visits: OdontogramVisitSummary[];
  last_updated_at?: string | null;
}

export interface ToothLayout {
  x: number;
  y: number;
  z: number;
  yaw: number;
  height: number;
  widthFactor: number;
  mirror: boolean;
}

export interface ToothView {
  definition: ToothDefinition;
  marks: OdontogramMark[];
  whole: OdontogramMark[];
  surfaces: Partial<Record<SurfaceCode, OdontogramMark[]>>;
  dominant: OdontogramMark | null;
}
