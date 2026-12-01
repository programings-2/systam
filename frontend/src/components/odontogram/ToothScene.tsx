import { OrbitControls, useCursor, useGLTF } from '@react-three/drei';
import { Canvas, useThree, type ThreeEvent } from '@react-three/fiber';
import { Component, Suspense, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import * as THREE from 'three';
import { DRACO_BASE, MODEL_FILES, archCurvePoints, dentitionOf, dominantMark, toothLabel, toothLayout } from './layout';
import { dictionary } from './i18n';
import type { Dentition, Lang, OdontogramCondition, ToothDefinition, ToothView } from './types';

export type CameraView = 'front' | 'top' | 'bottom' | 'left' | 'right' | 'reset';

interface SceneProps {
  teeth: ToothDefinition[];
  views: Record<string, ToothView>;
  conditions: OdontogramCondition[];
  selected: string | null;
  onSelect: (code: string) => void;
  dentition: Dentition;
  lang: Lang;
  showLabels: boolean;
  showGums: boolean;
  upperVisible: boolean;
  lowerVisible: boolean;
  cameraView: CameraView;
  autoRotate: boolean;
  onFallback?: () => void;
}

function MaterialisedTooth({ scene, layout, arch, dentition, mark, selected, hovered, onSelect, onHover, label, showLabel }: {
  scene: THREE.Group;
  layout: ReturnType<typeof toothLayout>;
  arch: 'upper' | 'lower';
  dentition: Dentition;
  mark: OdontogramCondition | null;
  selected: boolean;
  hovered: boolean;
  onSelect: () => void;
  onHover: (value: boolean) => void;
  label: string;
  showLabel: boolean;
}) {
  const clone = useMemo(() => {
    const copy = scene.clone(true);
    copy.traverse((object) => {
      if ((object as THREE.Mesh).isMesh) {
        const mesh = object as THREE.Mesh;
        mesh.castShadow = true;
        mesh.receiveShadow = true;
        const cloneMaterial = (material: THREE.Material) => {
          const next = material.clone() as THREE.MeshStandardMaterial;
          next.side = THREE.DoubleSide;
          return next;
        };
        mesh.material = Array.isArray(mesh.material)
          ? mesh.material.map(cloneMaterial)
          : cloneMaterial(mesh.material);
      }
    });
    return copy;
  }, [scene]);

  const box = useMemo(() => new THREE.Box3().setFromObject(clone), [clone]);
  const center = useMemo(() => box.getCenter(new THREE.Vector3()), [box]);
  const size = useMemo(() => box.getSize(new THREE.Vector3()), [box]);
  const scale = layout.height / Math.max(size.y, 0.001);

  const color = mark?.display_color && mark.display_color !== '#FFFFFF' ? mark.display_color : '#fffdf7';
  const missing = mark?.code === 'missing' || mark?.code === 'extracted';

  useEffect(() => {
    clone.traverse((object) => {
      if (!(object as THREE.Mesh).isMesh) return;
      const mesh = object as THREE.Mesh;
      const materials = Array.isArray(mesh.material) ? mesh.material : [mesh.material];
      for (const material of materials) {
        const mat = material as THREE.MeshStandardMaterial;
        if (!mat.color) continue;
        mat.map = null;
        mat.color.set(color);
        mat.emissive.set(selected ? '#0d9488' : hovered ? '#14b8a6' : '#000000');
        mat.emissiveIntensity = selected ? 0.75 : hovered ? 0.32 : 0;
        mat.roughness = 0.42;
        mat.metalness = 0.02;
        mat.transparent = missing;
        mat.opacity = missing ? 0.3 : 1;
        mat.depthWrite = !missing;
        mat.needsUpdate = true;
      }
    });
  }, [clone, color, missing, selected, hovered]);

  useCursor(hovered);

  const onClick = (event: ThreeEvent<MouseEvent>) => {
    event.stopPropagation();
    onSelect();
  };

  return (
    <group position={[layout.x, layout.y, layout.z]} rotation={[0, layout.yaw, 0]} scale={[layout.mirror ? -1 : 1, 1, 1]}>
      <group>
        <group scale={[scale * layout.widthFactor, scale, scale * layout.widthFactor]}>
          <group position={[-center.x, -center.y, -center.z]}>
            <primitive object={clone} onClick={onClick} onPointerOver={(e: ThreeEvent<PointerEvent>) => { e.stopPropagation(); onHover(true); }} onPointerOut={() => onHover(false)} />
          </group>
        </group>
      </group>
      {showLabel && (
        <ToothLabel
          text={label}
          selected={selected}
          position={[0, arch === 'upper' ? (dentition === 'primary' ? 0.95 : 1.18) : (dentition === 'primary' ? -0.95 : -1.18), 0]}
        />
      )}
    </group>
  );
}

function ToothLabel({ text, selected, position }: { text: string; selected: boolean; position: [number, number, number] }) {
  const texture = useMemo(() => {
    const canvas = document.createElement('canvas');
    canvas.width = 160;
    canvas.height = 80;
    const context = canvas.getContext('2d');
    if (!context) return new THREE.CanvasTexture(canvas);
    context.clearRect(0, 0, canvas.width, canvas.height);
    context.beginPath();
    context.roundRect(4, 4, canvas.width - 8, canvas.height - 8, 16);
    context.fillStyle = selected ? '#0f766e' : 'rgba(255,255,255,0.96)';
    context.fill();
    context.lineWidth = 3;
    context.strokeStyle = selected ? '#0f766e' : '#e2e8f0';
    context.stroke();
    context.fillStyle = selected ? '#ffffff' : '#475569';
    context.font = 'bold 40px system-ui, sans-serif';
    context.textAlign = 'center';
    context.textBaseline = 'middle';
    context.fillText(text, canvas.width / 2, canvas.height / 2 + 2);
    const map = new THREE.CanvasTexture(canvas);
    map.anisotropy = 4;
    return map;
  }, [text, selected]);

  useEffect(() => () => texture.dispose(), [texture]);

  return (
    <sprite position={position} scale={[0.46, 0.23, 1]} renderOrder={10}>
      <spriteMaterial map={texture} transparent depthTest={false} depthWrite={false} toneMapped={false} alphaTest={0.01} />
    </sprite>
  );
}

function Gingiva({ dentition, arch }: { dentition: Dentition; arch: 'upper' | 'lower' }) {
  const curve = useMemo(() => {
    const points = archCurvePoints(dentition, arch).map(([x, y, z]) => new THREE.Vector3(x, y, z));
    return new THREE.CatmullRomCurve3(points);
  }, [dentition, arch]);
  const radius = dentition === 'primary' ? 0.2 : 0.3;
  const geometry = useMemo(() => new THREE.TubeGeometry(curve, 96, radius, 12, false), [curve, radius]);

  return (
    <mesh geometry={geometry} scale={[1, dentition === 'primary' ? 1 : 1.15, 1]} castShadow receiveShadow>
      <meshStandardMaterial color={arch === 'upper' ? '#e8a0a6' : '#df929b'} roughness={0.82} metalness={0} />
    </mesh>
  );
}

function Arch({ dentition, arch, teeth, views, conditions, selected, onSelect, lang, showLabels, showGums, visible }: {
  dentition: Dentition;
  arch: 'upper' | 'lower';
  teeth: ToothDefinition[];
  views: Record<string, ToothView>;
  conditions: OdontogramCondition[];
  selected: string | null;
  onSelect: (code: string) => void;
  lang: Lang;
  showLabels: boolean;
  showGums: boolean;
  visible: boolean;
}) {
  const paths = useMemo(() => MODEL_FILES[dentition][arch].map((file) => `${import.meta.env.BASE_URL}models/dental/${file}.glb`), [dentition, arch]);
  const models = useGLTF(paths, DRACO_BASE);
  const [hovered, setHovered] = useState<string | null>(null);

  if (!visible) return null;

  return (
    <group>
      {showGums && <Gingiva dentition={dentition} arch={arch} />}
      {teeth.map((tooth) => {
        const model = models[Number(tooth.code[1]) - 1];
        if (!model) return null;
        const view = views[tooth.code];
        const mark = dominantMark(view?.marks || []);
        const condition = mark?.condition_id ? conditions.find((c) => c.id === mark.condition_id) || null : null;
        return (
          <MaterialisedTooth
            key={tooth.code}
            scene={model.scene}
            layout={toothLayout(tooth.code)}
            arch={arch}
            dentition={dentition}
            mark={condition}
            selected={selected === tooth.code}
            hovered={hovered === tooth.code}
            onSelect={() => onSelect(tooth.code)}
            onHover={(value) => setHovered(value ? tooth.code : null)}
            label={tooth.code}
            showLabel={showLabels}
          />
        );
      })}
    </group>
  );
}

function CameraRig({ view, dentition, focus }: { view: CameraView; dentition: Dentition; focus: 'both' | 'upper' | 'lower' }) {
  const { camera } = useThree();
  const controls = useThree((state) => state.controls) as any;
  const target = useRef(new THREE.Vector3(0, 0, 0));

  useEffect(() => {
    const distance = (dentition === 'primary' ? 0.74 : 1) * 1;
    const focusY = focus === 'upper' ? 0.55 : focus === 'lower' ? -0.55 : 0;
    const positions: Record<CameraView, [number, number, number]> = {
      front: [0, focusY + 0.35, 15 * distance],
      top: [0, 14 * distance, focusY + 0.02],
      bottom: [0, -14 * distance, focusY + 0.02],
      left: [14 * distance, focusY + 0.2, 0.02],
      right: [-14 * distance, focusY + 0.2, 0.02],
      reset: [0, focusY + 0.35, 15 * distance],
    };
    const [x, y, z] = positions[view];
    camera.position.set(x, y, z);
    camera.up.set(0, 1, 0);
    target.current.set(0, focusY, 0);
    if (controls) {
      controls.target.copy(target.current);
      controls.update();
    }
  }, [camera, controls, view, dentition, focus]);

  return null;
}

class SceneErrorBoundary extends Component<{ children: ReactNode; fallback: ReactNode }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() { return { failed: true }; }
  render() { return this.state.failed ? this.props.fallback : this.props.children; }
}

export default function ToothScene(props: SceneProps) {
  const t = dictionary(props.lang);
  const permanent = props.teeth.filter((tooth) => tooth.dentition === 'permanent');
  const primary = props.teeth.filter((tooth) => tooth.dentition === 'primary');
  const list = props.dentition === 'permanent' ? permanent : primary;

  return (
    <SceneErrorBoundary fallback={<div className="flex h-[520px] flex-col items-center justify-center gap-3 rounded-xl bg-slate-50 p-6 text-center text-sm text-rose-600"><p>{t.modelError}</p>{props.onFallback && <button type="button" onClick={props.onFallback} className="rounded-lg bg-brand-700 px-3 py-2 text-xs font-semibold text-white">{t.use2d}</button>}</div>}>
      <div className="relative h-[520px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-b from-slate-50 to-white sm:h-[620px]" dir="ltr" data-testid="tooth-scene">
        <Canvas dpr={[1, 1.8]} shadows camera={{ position: [0, 0.35, 15], fov: 32, near: 0.1, far: 60 }} gl={{ antialias: true, powerPreference: 'high-performance' }}>
          <color attach="background" args={['#f8fafc']} />
          <ambientLight intensity={0.85} />
          <hemisphereLight intensity={0.55} color="#ffffff" groundColor="#e2e8f0" />
          <directionalLight position={[5, 8, 7]} intensity={1.8} castShadow shadow-mapSize={[1024, 1024]} />
          <directionalLight position={[-6, 4, -5]} intensity={0.7} color="#dbeafe" />
          <pointLight position={[0, -4, 4]} intensity={0.5} color="#fff1f2" />
          <Suspense fallback={null}>
            <Arch
              dentition={props.dentition}
              arch="upper"
              teeth={list.filter((tooth) => tooth.arch === 'upper')}
              views={props.views}
              conditions={props.conditions}
              selected={props.selected}
              onSelect={props.onSelect}
              lang={props.lang}
              showLabels={props.showLabels}
              showGums={props.showGums}
              visible={props.upperVisible}
            />
            <Arch
              dentition={props.dentition}
              arch="lower"
              teeth={list.filter((tooth) => tooth.arch === 'lower')}
              views={props.views}
              conditions={props.conditions}
              selected={props.selected}
              onSelect={props.onSelect}
              lang={props.lang}
              showLabels={props.showLabels}
              showGums={props.showGums}
              visible={props.lowerVisible}
            />
          </Suspense>
          <OrbitControls makeDefault enableDamping dampingFactor={0.08} enablePan minDistance={4.2} maxDistance={26} maxPolarAngle={Math.PI * 0.92} minPolarAngle={Math.PI * 0.08} autoRotate={props.autoRotate} autoRotateSpeed={0.55} />
          <CameraRig view={props.cameraView} dentition={props.dentition} focus={!props.upperVisible ? 'lower' : !props.lowerVisible ? 'upper' : 'both'} />
        </Canvas>
        <div className="pointer-events-none absolute bottom-3 left-3 rounded-lg bg-white/80 px-2.5 py-1 text-[10px] text-slate-500 shadow-sm backdrop-blur" dir={props.lang === 'ar' ? 'rtl' : 'ltr'}>
          {t.rotateHint}
        </div>
        <div className="pointer-events-none absolute bottom-3 right-3 rounded-lg bg-white/80 px-2.5 py-1 text-[10px] text-slate-400 shadow-sm backdrop-blur" dir="ltr">
          {t.modelCredit}
        </div>
      </div>
    </SceneErrorBoundary>
  );
}

export { toothLabel };
