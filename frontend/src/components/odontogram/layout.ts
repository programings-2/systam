import type { Arch, Dentition, OdontogramMark, SurfaceCode, ToothDefinition, ToothLayout, ToothView } from './types';

export const ASSET_BASE = import.meta.env.BASE_URL;
export const MODEL_BASE = `${ASSET_BASE}models/dental/`;
export const DRACO_BASE = `${ASSET_BASE}draco/`;

export const MODEL_FILES: Record<Dentition, Record<Arch, string[]>> = {
  permanent: {
    upper: [
      'maxillary_left_central_incisor',
      'maxillary_lateral_incisor',
      'maxillary_canine',
      'maxillary_first_premolar',
      'maxillary_second_premolar',
      'maxillary_first_molar',
      'maxillary_second_molar',
      'maxillary_third_molar',
    ],
    lower: [
      'mandibular_left_central_incisor',
      'mandibular_left_lateral_incisor',
      'mandibular_left_canine',
      'mandibular_first_premolar',
      'mandibular_left_second_premolar',
      'mandibular_first_molar',
      'mandibular_second_molar',
      'mandibular_third_molar',
    ],
  },
  primary: {
    upper: [
      'primary_upper_left_central_incisor_fdi_61',
      'primary_upper_left_lateral_incisor_fdi_62',
      'primary_upper_left_canine_fdi_63',
      'primary_upper_left_first_molar_fdi_64',
      'primary_upper_left_second_molar_fdi_65',
    ],
    lower: [
      'primary_lower_left_central_incisor_fdi_71',
      'primary_lower_left_lateral_incisor_fdi_72',
      'primary_lower_left_canine_fdi_73',
      'primary_lower_left_first_molar_fdi_74',
      'primary_lower_left_second_molar_fdi_75',
    ],
  },
};

const ARCH_A: Record<Dentition, number> = { permanent: 4.5, primary: 3.0 };
const ARCH_B: Record<Dentition, number> = { permanent: 3.0, primary: 2.2 };

const X_POSITIONS: Record<Dentition, number[]> = {
  permanent: [0.38, 0.96, 1.52, 2.06, 2.62, 3.18, 3.72, 4.18],
  primary: [0.30, 0.78, 1.24, 1.66, 2.02],
};

const PERMANENT_HEIGHT = [1.15, 1.08, 1.20, 1.0, 0.95, 0.85, 0.80, 0.75];
const PRIMARY_HEIGHT = [0.80, 0.75, 0.85, 0.70, 0.65];
const PERMANENT_WIDTH = [0.95, 0.95, 0.95, 0.95, 0.92, 0.85, 0.82, 0.80];
const PRIMARY_WIDTH = [0.95, 0.95, 0.95, 0.90, 0.85];

export function dentitionOf(code: string): Dentition {
  return Number(code[0]) >= 5 ? 'primary' : 'permanent';
}

export function archOf(code: string): Arch {
  return ['1', '2', '5', '6'].includes(code[0]) ? 'upper' : 'lower';
}

export function sideOf(code: string): 'right' | 'left' {
  return ['1', '4', '5', '8'].includes(code[0]) ? 'right' : 'left';
}

export function modelIndexFor(code: string): number {
  return Number(code[1]) - 1;
}

export function modelPathFor(code: string): string {
  const dentition = dentitionOf(code);
  const arch = archOf(code);
  return `${MODEL_BASE}${MODEL_FILES[dentition][arch][modelIndexFor(code)]}.glb`;
}

export function toothLayout(code: string): ToothLayout {
  const dentition = dentitionOf(code);
  const arch = archOf(code);
  const position = Number(code[1]);
  const side = sideOf(code);
  const sign = side === 'left' ? 1 : -1;
  const a = ARCH_A[dentition];
  const b = ARCH_B[dentition];
  const x = sign * X_POSITIONS[dentition][position - 1];
  const z = b * Math.sqrt(Math.max(0.05, 1 - (Math.abs(x) / a) ** 2));
  const y = arch === 'upper' ? 0.6 : -0.6;
  const nx = sign * Math.abs(x) / (a * a);
  const nz = z / (b * b);
  const yaw = Math.atan2(nx, nz);
  const height = (dentition === 'permanent' ? PERMANENT_HEIGHT : PRIMARY_HEIGHT)[position - 1];
  const widthFactor = (dentition === 'permanent' ? PERMANENT_WIDTH : PRIMARY_WIDTH)[position - 1];

  return { x, y, z, yaw, height, widthFactor, mirror: side === 'right' };
}

export function archCurvePoints(dentition: Dentition, arch: Arch, rootSide = false) {
  const points: [number, number, number][] = [];
  const a = ARCH_A[dentition] + (rootSide ? 0.02 : 0);
  const b = ARCH_B[dentition] + (rootSide ? 0.02 : 0);
  for (let i = 0; i <= 40; i++) {
    const theta = -1.32 + (2.64 * i) / 40;
    const y = arch === 'upper' ? (dentition === 'primary' ? 0.72 : 0.9) : (dentition === 'primary' ? -0.72 : -0.9);
    points.push([a * Math.sin(theta), y, b * Math.cos(theta)]);
  }
  return points;
}

const SEVERITY: Record<string, number> = {
  extracted: 100,
  missing: 95,
  implant: 90,
  crown: 80,
  root_canal: 70,
  fracture: 65,
  caries: 60,
  filled: 50,
  under_treatment: 40,
  bridge: 35,
  denture: 30,
  healthy: 0,
};

export function dominantMark(marks: OdontogramMark[]): OdontogramMark | null {
  const active = marks.filter((m) => m.event_type === 'set' && m.condition_id);
  if (!active.length) return null;
  return [...active].sort((a, b) => (SEVERITY[b.condition_code || ''] ?? 10) - (SEVERITY[a.condition_code || ''] ?? 10))[0];
}

export function buildToothView(definition: ToothDefinition, marks: OdontogramMark[]): ToothView {
  const surfaces: Partial<Record<SurfaceCode, OdontogramMark[]>> = {};
  for (const mark of marks) {
    if (mark.surface_code) {
      (surfaces[mark.surface_code] ||= []).push(mark);
    }
  }
  return {
    definition,
    marks,
    whole: marks.filter((m) => !m.surface_code),
    surfaces,
    dominant: dominantMark(marks),
  };
}

export function buildToothMap(teeth: ToothDefinition[], state: OdontogramMark[]) {
  const marksByTooth: Record<string, OdontogramMark[]> = {};
  for (const mark of state) (marksByTooth[mark.tooth_code] ||= []).push(mark);
  const map: Record<string, ToothView> = {};
  for (const tooth of teeth) map[tooth.code] = buildToothView(tooth, marksByTooth[tooth.code] || []);
  return map;
}

export function toothLabel(tooth: ToothDefinition, lang: 'ar' | 'en') {
  return lang === 'en' && tooth.display_name_en ? tooth.display_name_en : tooth.display_name;
}

export function surfaceLabelFor(position: number, lang: 'ar' | 'en') {
  return position >= 4 ? (lang === 'ar' ? 'إطباقي' : 'Occlusal') : (lang === 'ar' ? 'قاطع' : 'Incisal');
}
