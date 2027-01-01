// BUNYAN 3D view + shared model builder (schema v2).
//
// The exported builder is reused by the cinematic tour (plan-tour.js):
// buildPlanModel() turns the saved plan JSON + design customization into
// a Three.js group (walls, floors, openings, roofs, procedural furniture,
// land plot). Everything is local/offline: floor textures are generated
// on a canvas, furniture is Box/Cylinder geometry, no external assets.
//
// Design customization arrives as window.BUNYAN_DESIGN (may be absent):
// {interior_wall_color, exterior_wall_color, floor_material,
//  finish_style, furniture_style, door_style, window_style}
import * as THREE from 'three';
import { OrbitControls } from '../vendor/three/OrbitControls.js';
import { planToGeometry } from './plan-3d-transform.js';

export const DEFAULT_DESIGN = {
  interior_wall_color: '#F3EAD8',
  exterior_wall_color: '#EADFC6',
  floor_material: 'wood_light',
  finish_style: 'classic',
  furniture_style: 'classic',
  door_style: 'classic',
  window_style: 'standard',
};

const FLOOR_MATERIALS = ['wood_light', 'wood_dark', 'marble', 'tile', 'stone'];

export function resolveDesign(raw) {
  const design = { ...DEFAULT_DESIGN };
  if (raw && typeof raw === 'object') {
    for (const key of Object.keys(DEFAULT_DESIGN)) {
      if (typeof raw[key] === 'string' && raw[key].trim() !== '') design[key] = raw[key].trim();
    }
  }
  for (const key of ['interior_wall_color', 'exterior_wall_color']) {
    if (!/^#[0-9a-fA-F]{6}$/.test(design[key])) design[key] = DEFAULT_DESIGN[key];
  }
  if (!FLOOR_MATERIALS.includes(design.floor_material)) design.floor_material = DEFAULT_DESIGN.floor_material;
  return design;
}

// ---------------------------------------------------------------- textures
// Deterministic pseudo-random so textures are stable between rebuilds.
function seededRandom(seed) {
  let state = seed >>> 0;
  return () => {
    state = (state * 1664525 + 1013904223) >>> 0;
    return state / 4294967296;
  };
}

function makeCanvas(size) {
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  return [canvas, canvas.getContext('2d')];
}

function floorTexture(kind) {
  const S = 256;
  const [canvas, ctx] = makeCanvas(S);
  const rand = seededRandom(kind.length * 7919 + 13);
  if (kind === 'wood_light' || kind === 'wood_dark') {
    const base = kind === 'wood_light' ? '#C8A87E' : '#6E4A2F';
    const dark = kind === 'wood_light' ? '#A9825A' : '#54371F';
    const light = kind === 'wood_light' ? '#DDBE96' : '#85603C';
    ctx.fillStyle = base;
    ctx.fillRect(0, 0, S, S);
    const plankH = S / 4;
    for (let row = 0; row < 4; row++) {
      ctx.fillStyle = row % 2 ? light : base;
      ctx.globalAlpha = 0.55;
      ctx.fillRect(0, row * plankH, S, plankH);
      ctx.globalAlpha = 1;
      // grain streaks
      ctx.strokeStyle = dark;
      for (let i = 0; i < 14; i++) {
        ctx.globalAlpha = 0.12 + rand() * 0.2;
        ctx.lineWidth = 1 + rand() * 1.6;
        const y = row * plankH + rand() * plankH;
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.bezierCurveTo(S * 0.3, y + (rand() - 0.5) * 6, S * 0.7, y + (rand() - 0.5) * 6, S, y);
        ctx.stroke();
      }
      ctx.globalAlpha = 1;
      ctx.fillStyle = dark;
      ctx.fillRect(0, row * plankH, S, 2);
      const jointX = ((row * 97) % S);
      ctx.fillRect(jointX, row * plankH, 2, plankH);
    }
  } else if (kind === 'marble') {
    ctx.fillStyle = '#F2EFE9';
    ctx.fillRect(0, 0, S, S);
    for (let i = 0; i < 26; i++) {
      ctx.strokeStyle = i % 5 === 0 ? '#C99B52' : '#B9BDC2';
      ctx.globalAlpha = 0.16 + rand() * 0.3;
      ctx.lineWidth = 0.6 + rand() * 1.8;
      let x = rand() * S;
      let y = 0;
      ctx.beginPath();
      ctx.moveTo(x, y);
      while (y < S) {
        y += 18 + rand() * 30;
        x += (rand() - 0.5) * 46;
        ctx.lineTo(x, y);
      }
      ctx.stroke();
    }
    ctx.globalAlpha = 1;
    ctx.strokeStyle = '#D8D2C4';
    ctx.lineWidth = 3;
    ctx.strokeRect(0, 0, S, S);
  } else if (kind === 'tile') {
    ctx.fillStyle = '#DAD4C6';
    ctx.fillRect(0, 0, S, S);
    const cell = S / 4;
    for (let i = 0; i < 4; i++) {
      for (let j = 0; j < 4; j++) {
        ctx.fillStyle = (i + j) % 2 ? '#EFE9DB' : '#E3DCCB';
        ctx.fillRect(i * cell + 2, j * cell + 2, cell - 4, cell - 4);
        ctx.fillStyle = 'rgba(24,61,50,0.10)';
        ctx.beginPath();
        ctx.arc(i * cell + cell / 2, j * cell + cell / 2, 5, 0, Math.PI * 2);
        ctx.fill();
      }
    }
  } else { // stone
    ctx.fillStyle = '#B7AC97';
    ctx.fillRect(0, 0, S, S);
    const rows = 4;
    const rowH = S / rows;
    for (let row = 0; row < rows; row++) {
      const offset = row % 2 ? -S / 4 : 0;
      for (let col = 0; col < 3; col++) {
        const shade = 0.88 + rand() * 0.24;
        ctx.fillStyle = `rgb(${Math.round(196 * shade)},${Math.round(184 * shade)},${Math.round(160 * shade)})`;
        ctx.fillRect(offset + col * (S / 2) + 3, row * rowH + 3, S / 2 - 6, rowH - 6);
        for (let i = 0; i < 40; i++) {
          ctx.fillStyle = `rgba(90,80,60,${0.05 + rand() * 0.12})`;
          ctx.fillRect(offset + col * (S / 2) + rand() * S / 2, row * rowH + rand() * rowH, 2, 2);
        }
      }
    }
  }
  const texture = new THREE.CanvasTexture(canvas);
  texture.wrapS = THREE.RepeatWrapping;
  texture.wrapT = THREE.RepeatWrapping;
  texture.colorSpace = THREE.SRGBColorSpace;
  texture.anisotropy = 4;
  return texture;
}

function landTexture() {
  const S = 256;
  const [canvas, ctx] = makeCanvas(S);
  const rand = seededRandom(4242);
  ctx.fillStyle = '#D9CCA8';
  ctx.fillRect(0, 0, S, S);
  for (let i = 0; i < 2600; i++) {
    ctx.fillStyle = rand() > 0.5 ? 'rgba(160,140,95,0.25)' : 'rgba(120,140,90,0.20)';
    ctx.fillRect(rand() * S, rand() * S, 2.4, 2.4);
  }
  const texture = new THREE.CanvasTexture(canvas);
  texture.wrapS = THREE.RepeatWrapping;
  texture.wrapT = THREE.RepeatWrapping;
  texture.colorSpace = THREE.SRGBColorSpace;
  return texture;
}

// ---------------------------------------------------------------- materials
const FURNITURE_PALETTES = {
  classic: { fabric: 0x2f5d50, fabricAlt: 0xc99b52, wood: 0x8a5a33, woodDark: 0x5e3d22, cushion: 0xf3ead8, metal: 0x9a8f76 },
  modern: { fabric: 0x7a8b99, fabricAlt: 0xd9dee2, wood: 0xb08968, woodDark: 0x3a3f44, cushion: 0xeef1f3, metal: 0xb8bec4 },
  minimal: { fabric: 0xe4ddd0, fabricAlt: 0xcbbfa5, wood: 0xc8a87e, woodDark: 0xa9825a, cushion: 0xf7f5ef, metal: 0xcac2b2 },
  rustic: { fabric: 0xa9714b, fabricAlt: 0x7c8a5a, wood: 0x7a4e2a, woodDark: 0x4e3018, cushion: 0xefe3cc, metal: 0x8a7a5f },
  luxury: { fabric: 0x183d32, fabricAlt: 0xc99b52, wood: 0x4a3421, woodDark: 0x2e2013, cushion: 0xf7f5ef, metal: 0xc99b52 },
};

const ROOF_COLORS = {
  classic: 0x183d32, modern: 0x2e3438, minimal: 0x9aa0a3,
  mediterranean: 0xa85b3c, luxury: 0x122e26,
};

function std(color, roughness = 0.85, extra = {}) {
  const material = new THREE.MeshStandardMaterial({ color, roughness, ...extra });
  material.userData.designColor = '#' + new THREE.Color(color).getHexString();
  return material;
}

export function createMaterials(design) {
  const palette = FURNITURE_PALETTES[design.furniture_style] || FURNITURE_PALETTES.classic;
  const floorTex = floorTexture(design.floor_material);
  const materials = {
    wallInterior: std(design.interior_wall_color, 0.92),
    wallExterior: std(design.exterior_wall_color, 0.92),
    slabSide: std(0xcabfa5, 1),
    roof: std(ROOF_COLORS[design.finish_style] ?? ROOF_COLORS.classic, 0.85),
    trim: std(0xc99b52, 0.6),
    land: new THREE.MeshStandardMaterial({ map: landTexture(), roughness: 1 }),
    fabric: std(palette.fabric, 0.95),
    fabricAlt: std(palette.fabricAlt, 0.9),
    cushion: std(palette.cushion, 0.95),
    wood: std(palette.wood, 0.75),
    woodDark: std(palette.woodDark, 0.75),
    metal: std(palette.metal, 0.35, { metalness: 0.65 }),
    white: std(0xf7f5ef, 0.6),
    porcelain: std(0xffffff, 0.25),
    dark: std(0x23282c, 0.4),
    screen: std(0x10181f, 0.2, { emissive: 0x1d3a4a, emissiveIntensity: 0.55 }),
    water: std(0x7fb3c8, 0.15, { transparent: true, opacity: 0.75 }),
    blanket: std(palette.fabric, 0.95),
    rug: std(palette.fabric, 1),
    rugInner: std(palette.cushion, 1),
    glass: std(0x9fc6d8, 0.12, { transparent: true, opacity: 0.38, metalness: 0.1 }),
    doorPanel: std(design.door_style === 'modern' ? 0x2e3438 : palette.wood, 0.7),
    doorFrame: std(design.door_style === 'modern' ? 0x183d32 : palette.woodDark, 0.7),
    windowFrame: std(
      design.window_style === 'panoramic' || design.window_style === 'modern' ? 0x2e3438
        : design.window_style === 'classic' ? palette.wood : 0xf3ead8, 0.6),
    edge: new THREE.LineBasicMaterial({ color: 0x9a8f76, transparent: true, opacity: 0.35 }),
    dimension: new THREE.LineBasicMaterial({ color: 0xc99b52, transparent: true, opacity: 0.95 }),
  };
  materials.land.userData.designColor = '#D9CCA8';
  // Floor material clones share the generated texture image but repeat per
  // surface size; cache by repeat bucket to bound material count.
  const floorCache = new Map();
  materials.floorFor = (width, depth) => {
    const rx = Math.max(1, Math.round(width / 2));
    const ry = Math.max(1, Math.round(depth / 2));
    const key = `${rx}x${ry}`;
    if (!floorCache.has(key)) {
      const tex = floorTex.clone();
      tex.repeat.set(rx, ry);
      tex.needsUpdate = true;
      const mat = new THREE.MeshStandardMaterial({ map: tex, roughness: 0.7 });
      mat.userData.designColor = '#E8DFC9';
      floorCache.set(key, mat);
    }
    return floorCache.get(key);
  };
  materials.dispose = () => {
    for (const value of Object.values(materials)) {
      if (value && value.isMaterial) {
        if (value.map) value.map.dispose();
        value.dispose();
      }
    }
    for (const mat of floorCache.values()) {
      if (mat.map) mat.map.dispose();
      mat.dispose();
    }
    floorTex.dispose();
  };
  return materials;
}

// ------------------------------------------------------- geometry primitives
// Shared geometry cache: identical boxes/cylinders reuse one BufferGeometry.
function createGeometryCache() {
  const cache = new Map();
  const round = (n) => Math.round(n * 1000) / 1000;
  return {
    box(w, h, d) {
      const key = `b:${round(w)},${round(h)},${round(d)}`;
      if (!cache.has(key)) cache.set(key, new THREE.BoxGeometry(w, h, d));
      return cache.get(key);
    },
    cylinder(rTop, rBottom, h, segments = 14) {
      const key = `c:${round(rTop)},${round(rBottom)},${round(h)},${segments}`;
      if (!cache.has(key)) cache.set(key, new THREE.CylinderGeometry(rTop, rBottom, h, segments));
      return cache.get(key);
    },
    dispose() {
      for (const geometry of cache.values()) geometry.dispose();
      cache.clear();
    },
  };
}

function addBox(parent, geo, material, w, h, d, x, y, z, opts = {}) {
  const mesh = new THREE.Mesh(geo.box(Math.max(w, 0.01), Math.max(h, 0.01), Math.max(d, 0.01)), material);
  mesh.position.set(x, y, z);
  if (opts.rx) mesh.rotation.x = opts.rx;
  if (opts.ry) mesh.rotation.y = opts.ry;
  if (opts.rz) mesh.rotation.z = opts.rz;
  mesh.castShadow = opts.cast !== false;
  mesh.receiveShadow = opts.receive !== false;
  parent.add(mesh);
  return mesh;
}

function addCylinder(parent, geo, material, rTop, rBottom, h, x, y, z, opts = {}) {
  const mesh = new THREE.Mesh(geo.cylinder(rTop, rBottom, h, opts.segments || 14), material);
  mesh.position.set(x, y, z);
  if (opts.rx) mesh.rotation.x = opts.rx;
  if (opts.rz) mesh.rotation.z = opts.rz;
  mesh.castShadow = opts.cast !== false;
  mesh.receiveShadow = true;
  parent.add(mesh);
  return mesh;
}

function addLegs(parent, geo, material, w, d, height, inset = 0.06, r = 0.025) {
  for (const sx of [-1, 1]) {
    for (const sz of [-1, 1]) {
      addCylinder(parent, geo, material, r, r * 0.8, height,
        sx * (w / 2 - inset), height / 2, sz * (d / 2 - inset));
    }
  }
}

// --------------------------------------------------- procedural furniture
// Local space: origin at floor centre of the item footprint, width along
// x, depth along z, front facing +z (plan "down"). Heights are typical
// real-world values in metres; footprint always matches the plan item.
function buildSofa(geo, m, w, d, cushions) {
  const g = new THREE.Group();
  const seatH = 0.42;
  const armW = Math.min(0.22, w * 0.14);
  addLegs(g, geo, m.woodDark, w, d, 0.1, 0.08, 0.03);
  addBox(g, geo, m.fabric, w, seatH - 0.1, d, 0, 0.1 + (seatH - 0.1) / 2, 0); // base
  addBox(g, geo, m.fabric, w, 0.48, 0.2, 0, seatH + 0.24, -d / 2 + 0.1); // back
  for (const sx of [-1, 1]) {
    addBox(g, geo, m.fabric, armW, 0.3, d, sx * (w / 2 - armW / 2), seatH + 0.15, 0); // arms
  }
  const innerW = w - armW * 2;
  const cushionW = innerW / cushions;
  for (let i = 0; i < cushions; i++) {
    const x = -innerW / 2 + cushionW * (i + 0.5);
    addBox(g, geo, m.cushion, cushionW - 0.04, 0.14, d - 0.34, x, seatH + 0.07, 0.06);
    addBox(g, geo, i % 2 ? m.fabricAlt : m.cushion, cushionW - 0.1, 0.34, 0.13,
      x, seatH + 0.32, -d / 2 + 0.27, { rx: -0.12 });
  }
  return g;
}

const FURNITURE_BUILDERS = {
  sofa: (geo, m, w, d) => buildSofa(geo, m, w, d, Math.max(2, Math.round(w / 0.85))),
  armchair: (geo, m, w, d) => buildSofa(geo, m, w, d, 1),
  bed(geo, m, w, d) {
    const g = new THREE.Group();
    addBox(g, geo, m.woodDark, w, 0.32, d, 0, 0.16, 0); // frame
    addBox(g, geo, m.wood, w, 1.05, 0.09, 0, 0.52, -d / 2 + 0.045); // headboard
    addBox(g, geo, m.white, w - 0.08, 0.22, d - 0.1, 0, 0.43, 0.02); // mattress
    const pillows = w >= 1.25 ? 2 : 1;
    for (let i = 0; i < pillows; i++) {
      const x = pillows === 1 ? 0 : (i === 0 ? -w / 4 : w / 4);
      addBox(g, geo, m.cushion, w / pillows - 0.18, 0.13, 0.42, x, 0.6, -d / 2 + 0.36, { rx: -0.18 });
    }
    addBox(g, geo, m.blanket, w - 0.04, 0.09, d * 0.58, 0, 0.55, d * 0.18); // blanket
    addBox(g, geo, m.fabricAlt, w - 0.04, 0.05, 0.34, 0, 0.58, d / 2 - 0.24); // throw
    return g;
  },
  table(geo, m, w, d) {
    const g = new THREE.Group();
    addLegs(g, geo, m.woodDark, w, d, 0.72, 0.07, 0.03);
    addBox(g, geo, m.wood, w, 0.05, d, 0, 0.745, 0);
    return g;
  },
  dining_table(geo, m, w, d) {
    const g = new THREE.Group();
    addLegs(g, geo, m.woodDark, w, d, 0.7, 0.09, 0.04);
    addBox(g, geo, m.woodDark, w - 0.16, 0.09, d - 0.16, 0, 0.66, 0); // apron
    addBox(g, geo, m.wood, w, 0.06, d, 0, 0.75, 0);
    addBox(g, geo, m.fabricAlt, w * 0.86, 0.012, Math.min(0.34, d * 0.4), 0, 0.786, 0, { cast: false });
    return g;
  },
  chair(geo, m, w, d) {
    const g = new THREE.Group();
    addLegs(g, geo, m.woodDark, w, d, 0.45, 0.045, 0.02);
    addBox(g, geo, m.wood, w, 0.05, d, 0, 0.475, 0);
    addBox(g, geo, m.fabric, w - 0.06, 0.05, d - 0.06, 0, 0.525, 0);
    for (const sx of [-1, 1]) {
      addBox(g, geo, m.woodDark, 0.04, 0.48, 0.04, sx * (w / 2 - 0.04), 0.72, -d / 2 + 0.04);
    }
    addBox(g, geo, m.wood, w - 0.04, 0.3, 0.035, 0, 0.82, -d / 2 + 0.04);
    return g;
  },
  wardrobe(geo, m, w, d, ctx) {
    const g = new THREE.Group();
    const h = Math.min(2.25, Math.max(1.6, (ctx.floorHeight || 3.2) - 0.45));
    addBox(g, geo, m.woodDark, w, 0.09, d, 0, 0.045, 0); // plinth
    addBox(g, geo, m.wood, w, h, d, 0, 0.09 + h / 2, 0);
    addBox(g, geo, m.woodDark, w + 0.04, 0.07, d + 0.04, 0, 0.09 + h + 0.035, 0); // cornice
    const doors = Math.max(1, Math.round(w / 0.55));
    const doorW = w / doors;
    for (let i = 0; i < doors; i++) {
      const x = -w / 2 + doorW * (i + 0.5);
      addBox(g, geo, m.wood, doorW - 0.035, h - 0.12, 0.025, x, 0.09 + h / 2, d / 2 + 0.012);
      const handleX = x + (i % 2 === 0 ? doorW / 2 - 0.07 : -doorW / 2 + 0.07);
      addCylinder(g, geo, m.metal, 0.012, 0.012, 0.22, handleX, 1.05, d / 2 + 0.045);
    }
    return g;
  },
  desk(geo, m, w, d) {
    const g = new THREE.Group();
    addBox(g, geo, m.wood, w, 0.05, d, 0, 0.745, 0);
    const blockW = Math.min(0.45, w * 0.34);
    addBox(g, geo, m.woodDark, blockW, 0.68, d - 0.06, w / 2 - blockW / 2 - 0.02, 0.36, 0);
    for (let i = 0; i < 3; i++) {
      addBox(g, geo, m.wood, blockW - 0.05, 0.17, 0.02, w / 2 - blockW / 2 - 0.02, 0.17 + i * 0.21, d / 2 - 0.02);
      addBox(g, geo, m.metal, 0.14, 0.018, 0.018, w / 2 - blockW / 2 - 0.02, 0.17 + i * 0.21, d / 2 + 0.005);
    }
    addBox(g, geo, m.woodDark, 0.04, 0.7, d - 0.08, -w / 2 + 0.04, 0.36, 0);
    addBox(g, geo, m.woodDark, w - blockW - 0.1, 0.34, 0.03, -blockW / 2, 0.52, -d / 2 + 0.05);
    return g;
  },
  kitchen_counter(geo, m, w, d) {
    const g = new THREE.Group();
    addBox(g, geo, m.fabric, w, 0.82, d, 0, 0.43, 0); // cabinets
    addBox(g, geo, m.woodDark, w, 0.08, d - 0.04, 0, 0.04, -0.01); // plinth
    const doors = Math.max(1, Math.round(w / 0.6));
    for (let i = 0; i < doors; i++) {
      const x = -w / 2 + (w / doors) * (i + 0.5);
      addBox(g, geo, m.fabric, w / doors - 0.04, 0.66, 0.02, x, 0.46, d / 2 + 0.008);
      addBox(g, geo, m.metal, 0.16, 0.018, 0.018, x, 0.76, d / 2 + 0.03);
    }
    addBox(g, geo, m.white, w + 0.03, 0.05, d + 0.03, 0, 0.885, 0); // countertop
    addBox(g, geo, m.white, w, 0.42, 0.03, 0, 1.12, -d / 2 + 0.015); // backsplash
    // sink + faucet on one side, hob rings on the other
    const sinkX = -w * 0.26;
    addBox(g, geo, m.metal, Math.min(0.56, w * 0.34), 0.03, d * 0.62, sinkX, 0.905, 0.02);
    addCylinder(g, geo, m.metal, 0.018, 0.018, 0.3, sinkX, 1.05, -d / 2 + 0.1);
    addCylinder(g, geo, m.metal, 0.014, 0.014, 0.24, sinkX, 1.19, -d / 2 + 0.21, { rx: Math.PI / 2 });
    const hobX = w * 0.27;
    for (const [dx, dz, r] of [[-0.14, -0.13, 0.1], [0.14, -0.13, 0.075], [-0.14, 0.14, 0.075], [0.14, 0.14, 0.11]]) {
      if (Math.abs(hobX + dx) < w / 2 - 0.05) {
        addCylinder(g, geo, m.dark, r, r, 0.015, hobX + dx, 0.918, dz, { segments: 20 });
      }
    }
    return g;
  },
  bathroom_fixture(geo, m, w, d) {
    const g = new THREE.Group();
    if (w >= 1.35 && d >= 0.65) { // bathtub
      addBox(g, geo, m.porcelain, w, 0.56, d, 0, 0.28, 0);
      addBox(g, geo, m.porcelain, w + 0.04, 0.05, d + 0.04, 0, 0.585, 0);
      addBox(g, geo, m.water, w - 0.16, 0.03, d - 0.16, 0, 0.55, 0, { cast: false });
      addCylinder(g, geo, m.metal, 0.016, 0.016, 0.24, -w / 2 + 0.12, 0.72, 0);
      addCylinder(g, geo, m.metal, 0.013, 0.013, 0.2, -w / 2 + 0.21, 0.83, 0, { rz: Math.PI / 2 });
    } else { // vanity unit with basin + mirror
      addBox(g, geo, m.wood, w, 0.78, d, 0, 0.41, 0);
      addBox(g, geo, m.porcelain, w + 0.02, 0.06, d + 0.02, 0, 0.83, 0);
      addCylinder(g, geo, m.porcelain, Math.min(w, d) * 0.3, Math.min(w, d) * 0.2, 0.13, 0, 0.92, 0.02, { segments: 20 });
      addCylinder(g, geo, m.metal, 0.014, 0.014, 0.22, 0, 0.97, -d / 2 + 0.09);
      addBox(g, geo, m.glass, w * 0.8, 0.75, 0.02, 0, 1.45, -d / 2 + 0.02, { cast: false });
      addBox(g, geo, m.trim, w * 0.84, 0.04, 0.015, 0, 1.845, -d / 2 + 0.02);
    }
    return g;
  },
  stair(geo, m, w, d, ctx) {
    const g = new THREE.Group();
    const totalH = ctx.floorHeight || 3.2;
    const steps = Math.max(3, Math.min(24, Math.round(d / 0.27)));
    const rise = totalH / steps;
    const run = d / steps;
    for (let i = 0; i < steps; i++) {
      const h = rise * (i + 1);
      // ascends toward the back (-z); solid stacked treads
      addBox(g, geo, i % 2 ? m.wood : m.woodDark, w, h, run + 0.01, 0, h / 2, d / 2 - run * (i + 0.5));
    }
    // handrail posts + sloped rail on one side
    const railX = w / 2 - 0.04;
    for (const t of [0.08, 0.5, 0.92]) {
      const z = d / 2 - d * t;
      const baseY = totalH * t;
      addCylinder(g, geo, m.metal, 0.018, 0.018, 0.9, railX, baseY + 0.45, z);
    }
    const railLength = Math.hypot(d, totalH);
    addCylinder(g, geo, m.woodDark, 0.028, 0.028, railLength, railX, totalH / 2 + 0.9, 0,
      { rx: Math.PI / 2 - Math.atan2(totalH, d) });
    return g;
  },
  tv_unit(geo, m, w, d) {
    const g = new THREE.Group();
    addLegs(g, geo, m.woodDark, w, d, 0.09, 0.06, 0.022);
    addBox(g, geo, m.wood, w, 0.4, d, 0, 0.29, 0);
    const doors = Math.max(2, Math.round(w / 0.6));
    for (let i = 0; i < doors; i++) {
      const x = -w / 2 + (w / doors) * (i + 0.5);
      addBox(g, geo, m.woodDark, w / doors - 0.04, 0.3, 0.02, x, 0.29, d / 2 + 0.008);
    }
    const tvW = Math.min(w * 0.84, 1.7);
    const tvH = tvW * 0.56;
    addBox(g, geo, m.dark, 0.3, 0.05, 0.2, 0, 0.515, -d / 4);
    addBox(g, geo, m.dark, tvW, tvH, 0.045, 0, 0.54 + tvH / 2, -d / 4);
    addBox(g, geo, m.screen, tvW - 0.05, tvH - 0.05, 0.012, 0, 0.54 + tvH / 2, -d / 4 + 0.028, { cast: false });
    return g;
  },
  rug(geo, m, w, d) {
    const g = new THREE.Group();
    addBox(g, geo, m.rug, w, 0.018, d, 0, 0.009, 0, { cast: false });
    addBox(g, geo, m.rugInner, Math.max(0.05, w - 0.24), 0.02, Math.max(0.05, d - 0.24), 0, 0.01, 0, { cast: false });
    addBox(g, geo, m.fabricAlt, Math.max(0.05, w - 0.5), 0.021, Math.max(0.05, d - 0.5), 0, 0.0105, 0, { cast: false });
    return g;
  },
  block(geo, m, w, d) {
    const g = new THREE.Group();
    addBox(g, geo, m.wood, w, 0.6, d, 0, 0.3, 0);
    return g;
  },
};

export function buildFurnitureItem(geo, materials, placed) {
  const builder = FURNITURE_BUILDERS[placed.type] || FURNITURE_BUILDERS.block;
  const item = builder(geo, materials, placed.size[0], placed.size[1],
    { floorHeight: placed.floorHeight });
  item.position.set(placed.center[0], placed.center[1], placed.center[2]);
  item.rotation.y = placed.rotationY;
  item.name = `furniture:${placed.type}`;
  item.userData.placed = placed;
  return item;
}

// ------------------------------------------------------------- openings
function buildDoor(geo, m, design, w, h) {
  const g = new THREE.Group();
  const frameT = 0.07;
  for (const sx of [-1, 1]) {
    addBox(g, geo, m.doorFrame, frameT, h, 0.12, sx * (w / 2 - frameT / 2), 0, 0);
  }
  addBox(g, geo, m.doorFrame, w, frameT, 0.12, 0, h / 2 - frameT / 2, 0);
  const panelW = w - frameT * 2;
  const panelH = h - frameT;
  const panelY = -frameT / 2;
  if (design.door_style === 'glass') {
    addBox(g, geo, m.doorPanel, panelW, panelH, 0.04, 0, panelY, 0);
    addBox(g, geo, m.glass, panelW - 0.24, panelH - 0.5, 0.05, 0, panelY + 0.08, 0, { cast: false });
  } else {
    addBox(g, geo, m.doorPanel, panelW, panelH, 0.045, 0, panelY, 0);
    if (design.door_style === 'classic') {
      for (const fy of [0.26, -0.3]) {
        addBox(g, geo, m.doorFrame, panelW - 0.22, panelH * 0.36, 0.02, 0, panelY + panelH * fy, 0.03);
        addBox(g, geo, m.doorPanel, panelW - 0.3, panelH * 0.36 - 0.08, 0.025, 0, panelY + panelH * fy, 0.032);
      }
    } else if (design.door_style === 'wood') {
      for (let i = 1; i < 4; i++) {
        addBox(g, geo, m.doorFrame, 0.015, panelH - 0.06, 0.012,
          -panelW / 2 + (panelW / 4) * i, panelY, 0.028);
      }
    }
  }
  // lever handle both sides
  for (const sz of [-1, 1]) {
    addCylinder(g, geo, m.metal, 0.014, 0.014, 0.05, panelW / 2 - 0.09, -h / 2 + 1.02, sz * 0.045,
      { rx: Math.PI / 2 });
    addBox(g, geo, m.metal, 0.13, 0.02, 0.02, panelW / 2 - 0.15, -h / 2 + 1.02, sz * 0.075);
  }
  return g;
}

function buildWindow(geo, m, design, w, h) {
  const g = new THREE.Group();
  const panoramic = design.window_style === 'panoramic' || design.window_style === 'modern';
  const frameT = panoramic ? 0.045 : 0.075;
  for (const sx of [-1, 1]) {
    addBox(g, geo, m.windowFrame, frameT, h, 0.1, sx * (w / 2 - frameT / 2), 0, 0);
  }
  for (const sy of [-1, 1]) {
    addBox(g, geo, m.windowFrame, w, frameT, 0.1, 0, sy * (h / 2 - frameT / 2), 0);
  }
  const glassMat = panoramic
    ? std(0xb9d9e6, 0.08, { transparent: true, opacity: 0.24 })
    : m.glass;
  if (panoramic) g.userData.ownMaterials = [glassMat];
  addBox(g, geo, glassMat, w - frameT, h - frameT, 0.02, 0, 0, 0, { cast: false });
  if (!panoramic) {
    const cols = design.window_style === 'grid' ? Math.max(2, Math.round(w / 0.45)) : (w > 1.1 ? 2 : 1);
    for (let i = 1; i < cols; i++) {
      addBox(g, geo, m.windowFrame, 0.04, h - frameT * 2, 0.06, -w / 2 + (w / cols) * i, 0, 0);
    }
    const rows = design.window_style === 'grid' ? Math.max(2, Math.round(h / 0.45)) : 1;
    for (let i = 1; i < rows; i++) {
      addBox(g, geo, m.windowFrame, w - frameT * 2, 0.04, 0.06, 0, -h / 2 + (h / rows) * i, 0);
    }
    if (design.window_style !== 'grid' && h > 0.9) {
      addBox(g, geo, m.windowFrame, w - frameT * 2, 0.04, 0.06, 0, h * 0.18, 0);
    }
  }
  addBox(g, geo, m.windowFrame, w + 0.08, 0.045, 0.18, 0, -h / 2 - 0.01, 0.02); // sill ledge
  return g;
}

// ------------------------------------------------------------ model builder
/**
 * Builds the full model from plan JSON + design.
 * opts.land: {width, depth, area?, source} in metres (project land dims);
 * when absent the plot is the plan bounds plus a margin.
 * Returns groups per floor/kind plus stats/rooms for camera work and the
 * tour timeline; call dispose() before discarding.
 */
export function buildPlanModel(plan, designRaw, opts = {}) {
  const design = resolveDesign(designRaw);
  const materials = createMaterials(design);
  const geo = createGeometryCache();
  const { groups, stats, rooms, floorMeta } = planToGeometry(plan);
  const bounds = stats.bounds || { minX: 0, minY: 0, maxX: 10, maxY: 8, width: 10, depth: 8 };

  const group = new THREE.Group();
  group.name = 'bunyan-plan-model';
  const floorGroups = new Map(); // floorId -> {root, kinds:{walls,...}}
  const meshesByKind = { walls: [], floors: [], openings: [], roofs: [], furniture: [] };

  const floorGroupFor = (floorId) => {
    const key = floorId ?? 'floor-default';
    if (!floorGroups.has(key)) {
      const root = new THREE.Group();
      root.name = `floor:${key}`;
      const kinds = {};
      for (const kind of Object.keys(meshesByKind)) {
        kinds[kind] = new THREE.Group();
        kinds[kind].name = kind;
        root.add(kinds[kind]);
      }
      floorGroups.set(key, { root, kinds });
      group.add(root);
    }
    return floorGroups.get(key);
  };
  for (const meta of floorMeta) floorGroupFor(meta.id);

  const collect = (kind, object) => {
    object.traverse((child) => {
      if (child.isMesh) meshesByKind[kind].push(child);
    });
  };

  // walls (solid segments around openings)
  for (const box of groups.walls) {
    const material = box.exterior ? materials.wallExterior : materials.wallInterior;
    const mesh = new THREE.Mesh(geo.box(box.size[0], box.size[1], box.size[2]), material);
    mesh.position.set(...box.center);
    mesh.rotation.y = box.rotationY || 0;
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    floorGroupFor(box.floorId).kinds.walls.add(mesh);
    meshesByKind.walls.push(mesh);
    // Edges ride as a child so tour wall-growth scaling carries them along.
    const edges = new THREE.LineSegments(new THREE.EdgesGeometry(mesh.geometry), materials.edge);
    mesh.add(edges);
  }

  // slabs + room floors
  for (const box of groups.floors) {
    let mesh;
    if (box.kind === 'slab') {
      const top = materials.floorFor(box.size[0], box.size[2]);
      mesh = new THREE.Mesh(geo.box(box.size[0], box.size[1], box.size[2]),
        [materials.slabSide, materials.slabSide, top, materials.slabSide, materials.slabSide, materials.slabSide]);
    } else {
      mesh = new THREE.Mesh(geo.box(box.size[0], box.size[1], box.size[2]),
        materials.floorFor(box.size[0], box.size[2]));
    }
    mesh.position.set(...box.center);
    mesh.receiveShadow = true;
    mesh.castShadow = box.kind === 'slab';
    floorGroupFor(box.floorId).kinds.floors.add(mesh);
    meshesByKind.floors.push(mesh);
  }

  // doors / windows with frames, panels and glass
  for (const box of groups.openings) {
    const opening = box.kind === 'door'
      ? buildDoor(geo, materials, design, box.size[0], box.size[1])
      : buildWindow(geo, materials, design, box.size[0], box.size[1]);
    opening.position.set(...box.center);
    opening.rotation.y = box.rotationY || 0;
    opening.name = `opening:${box.kind}`;
    floorGroupFor(box.floorId).kinds.openings.add(opening);
    collect('openings', opening);
  }

  // roofs with a gold trim line (finish_style picks the roof colour)
  for (const box of groups.roofs) {
    const roofGroup = new THREE.Group();
    const mesh = new THREE.Mesh(geo.box(box.size[0] + 0.3, box.size[1], box.size[2] + 0.3), materials.roof);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    roofGroup.add(mesh);
    addBox(roofGroup, geo, materials.trim, box.size[0] + 0.34, 0.045, box.size[2] + 0.34,
      0, -box.size[1] / 2 - 0.01, 0);
    roofGroup.position.set(...box.center);
    floorGroupFor(box.floorId).kinds.roofs.add(roofGroup);
    collect('roofs', roofGroup);
  }

  // procedural furniture from schema v2 items
  for (const placed of groups.furniture) {
    const item = buildFurnitureItem(geo, materials, placed);
    floorGroupFor(placed.floorId).kinds.furniture.add(item);
    collect('furniture', item);
  }

  // land plot: project land dimensions when given, else plan bounds + margin
  const landGroup = new THREE.Group();
  landGroup.name = 'land';
  const land = opts.land && opts.land.width > 0 && opts.land.depth > 0
    ? { width: opts.land.width, depth: opts.land.depth, source: opts.land.source || 'project' }
    : { width: bounds.width + 3, depth: bounds.depth + 3, source: 'plan' };
  land.area = opts.land && opts.land.area > 0 ? opts.land.area : land.width * land.depth;
  const cx = (bounds.minX + bounds.maxX) / 2;
  const cz = (bounds.minY + bounds.maxY) / 2;
  landGroup.position.set(cx, 0, cz); // children local, so scaling is centred
  const landMesh = new THREE.Mesh(geo.box(land.width, 0.14, land.depth), materials.land);
  landMesh.position.set(0, -0.23, 0); // top at -0.16, just under the slab
  landMesh.receiveShadow = true;
  landGroup.add(landMesh);
  // gold dimension lines along the south and east edges, with end ticks
  const dimY = -0.12;
  const x0 = -land.width / 2;
  const x1 = land.width / 2;
  const z0 = -land.depth / 2;
  const z1 = land.depth / 2;
  const dimPoints = [
    x0, dimY, z1 + 0.45, x1, dimY, z1 + 0.45,
    x0, dimY, z1 + 0.25, x0, dimY, z1 + 0.65,
    x1, dimY, z1 + 0.25, x1, dimY, z1 + 0.65,
    x1 + 0.45, dimY, z0, x1 + 0.45, dimY, z1,
    x1 + 0.25, dimY, z0, x1 + 0.65, dimY, z0,
    x1 + 0.25, dimY, z1, x1 + 0.65, dimY, z1,
  ];
  const dimGeometry = new THREE.BufferGeometry();
  dimGeometry.setAttribute('position', new THREE.Float32BufferAttribute(dimPoints, 3));
  const dimLines = new THREE.LineSegments(dimGeometry, materials.dimension);
  dimLines.name = 'land-dimensions';
  landGroup.add(dimLines);
  landGroup.userData.dims = land;
  group.add(landGroup);

  const totalHeight = floorMeta.reduce(
    (max, f) => Math.max(max, f.elevation + f.height), 3.2);

  return {
    group, floorGroups, meshesByKind, materials, design,
    stats, rooms, floorMeta, bounds, landGroup, land, totalHeight,
    /** kind visibility across all floors (walls/floors/openings/roofs/furniture/land) */
    setKindVisible(kind, visible) {
      if (kind === 'land') {
        landGroup.visible = visible;
        return;
      }
      for (const { kinds } of floorGroups.values()) {
        if (kinds[kind]) kinds[kind].visible = visible;
      }
    },
    /** show one floor only ('all' shows every floor) */
    setFloorVisible(floorId) {
      for (const [id, { root }] of floorGroups) {
        root.visible = floorId === 'all' || id === floorId;
      }
    },
    dispose() {
      group.traverse((obj) => {
        if (obj.isLineSegments && obj.geometry && obj.name !== 'land-dimensions') obj.geometry.dispose();
        if (obj.userData.ownMaterials) obj.userData.ownMaterials.forEach((mat) => mat.dispose());
      });
      dimGeometry.dispose();
      geo.dispose();
      materials.dispose();
    },
  };
}

// ------------------------------------------------------------------ viewer
export function addEnvironment(scene, bounds) {
  scene.background = new THREE.Color(0xf7f5ef);
  scene.fog = new THREE.Fog(0xf7f5ef, 90, 220);
  const hemisphere = new THREE.HemisphereLight(0xffffff, 0xd8d2c4, 0.95);
  const ambient = new THREE.AmbientLight(0xfff6e6, 0.28);
  scene.add(hemisphere);
  scene.add(ambient);
  const cx = (bounds.minX + bounds.maxX) / 2;
  const cz = (bounds.minY + bounds.maxY) / 2;
  const span = Math.max(bounds.width, bounds.depth, 8);
  const sun = new THREE.DirectionalLight(0xfff2dd, 2.1);
  sun.position.set(cx + span * 0.9, span * 1.25, cz + span * 0.55);
  sun.target.position.set(cx, 0, cz);
  sun.castShadow = true;
  sun.shadow.mapSize.set(2048, 2048);
  sun.shadow.camera.left = -span;
  sun.shadow.camera.right = span;
  sun.shadow.camera.top = span;
  sun.shadow.camera.bottom = -span;
  sun.shadow.camera.near = 1;
  sun.shadow.camera.far = span * 4;
  sun.shadow.bias = -0.0006;
  sun.shadow.radius = 4;
  scene.add(sun);
  scene.add(sun.target);

  const ground = new THREE.Mesh(
    new THREE.CircleGeometry(span * 4.5, 48),
    new THREE.MeshStandardMaterial({ color: 0xe7e0cd, roughness: 1 }));
  ground.rotation.x = -Math.PI / 2;
  ground.position.set(cx, -0.31, cz);
  ground.receiveShadow = true;
  scene.add(ground);

  const grid = new THREE.GridHelper(Math.ceil(span * 3), Math.ceil(span * 3), 0xc99b52, 0xe0dac9);
  grid.position.set(cx, -0.29, cz);
  grid.material.transparent = true;
  grid.material.opacity = 0.5;
  scene.add(grid);
  return { sun, ground, grid, objects: [hemisphere, ambient, sun, sun.target, ground, grid] };
}

export function exteriorCameraPose(bounds, totalHeight = 3.2, azimuth = 0.72) {
  const cx = (bounds.minX + bounds.maxX) / 2;
  const cz = (bounds.minY + bounds.maxY) / 2;
  const span = Math.max(bounds.width, bounds.depth, 6);
  const dist = span * 1.45;
  return {
    position: new THREE.Vector3(
      cx + Math.sin(azimuth) * dist,
      Math.max(totalHeight, span * 0.72),
      cz + Math.cos(azimuth) * dist),
    target: new THREE.Vector3(cx, Math.min(1.6, totalHeight / 2), cz),
  };
}

export function createViewer(container, opts = {}) {
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(45, 1, 0.1, 600);
  const renderer = new THREE.WebGLRenderer({ antialias: true });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.06;
  container.appendChild(renderer.domElement);

  const controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.maxPolarAngle = Math.PI / 2.02;
  controls.minDistance = 0.6;
  controls.maxDistance = 160;
  if (opts.controls === false) controls.enabled = false;

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let flyTween = null;

  function resize() {
    const width = container.clientWidth || 800;
    const height = container.clientHeight || Math.max(420, Math.min(640, width * 0.62));
    renderer.setSize(width, height);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
  }
  const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resize) : null;
  if (observer) observer.observe(container);
  window.addEventListener('resize', resize);
  resize();

  let running = false;
  function start() {
    if (running) return;
    running = true;
    renderer.setAnimationLoop(() => {
      controls.update();
      if (opts.onFrame) opts.onFrame();
      renderer.render(scene, camera);
    });
  }
  function stop() {
    running = false;
    renderer.setAnimationLoop(null);
  }

  /** Smooth camera move via local GSAP when present; instant otherwise. */
  function flyTo(position, target, flyOpts = {}) {
    const duration = flyOpts.duration ?? 1.6;
    if (flyTween) flyTween.kill();
    if (reducedMotion || duration <= 0 || !window.gsap) {
      camera.position.copy(position);
      controls.target.copy(target);
      controls.update();
      return Promise.resolve();
    }
    return new Promise((resolve) => {
      const proxy = {
        px: camera.position.x, py: camera.position.y, pz: camera.position.z,
        tx: controls.target.x, ty: controls.target.y, tz: controls.target.z,
      };
      flyTween = window.gsap.to(proxy, {
        px: position.x, py: position.y, pz: position.z,
        tx: target.x, ty: target.y, tz: target.z,
        duration,
        ease: flyOpts.ease || 'power2.inOut',
        onUpdate() {
          camera.position.set(proxy.px, proxy.py, proxy.pz);
          controls.target.set(proxy.tx, proxy.ty, proxy.tz);
          controls.update();
        },
        onComplete: resolve,
        onInterrupt: resolve,
      });
    });
  }

  return {
    scene, camera, renderer, controls, reducedMotion, resize, start, stop, flyTo,
    dispose() {
      stop();
      if (flyTween) flyTween.kill();
      if (observer) observer.disconnect();
      window.removeEventListener('resize', resize);
      controls.dispose();
      renderer.dispose();
      renderer.domElement.remove();
    },
  };
}

// ------------------------------------------------------------- view3d page
const root = document.getElementById('plan-3d');
if (root) {
  const container = document.getElementById('plan-3d-canvas');
  const status = document.getElementById('plan-3d-status');
  const statsEl = document.getElementById('plan-3d-stats');
  const floorSelect = document.getElementById('plan-3d-floor');
  let plan = JSON.parse(document.getElementById('plan-3d-data').textContent);
  const design = window.BUNYAN_DESIGN || null;

  container.style.height = `${Math.max(420, Math.min(640, (container.clientWidth || 800) * 0.62))}px`;
  const viewer = createViewer(container);
  let model = null;
  let environment = null;

  function applyVisibility() {
    if (!model) return;
    document.querySelectorAll('[data-toggle-group]').forEach((input) => {
      const name = input.getAttribute('data-toggle-group');
      if (name === 'grid') {
        if (environment) environment.grid.visible = input.checked;
      } else {
        model.setKindVisible(name, input.checked);
      }
    });
    model.setFloorVisible(floorSelect ? floorSelect.value : 'all');
  }

  function populateFloors(keepValue) {
    if (!floorSelect) return;
    floorSelect.innerHTML = '';
    const all = document.createElement('option');
    all.value = 'all';
    all.textContent = 'كل الطوابق';
    floorSelect.appendChild(all);
    for (const meta of model.floorMeta) {
      const option = document.createElement('option');
      option.value = meta.id;
      option.textContent = meta.name;
      floorSelect.appendChild(option);
    }
    floorSelect.value = [...floorSelect.options].some((o) => o.value === keepValue) ? keepValue : 'all';
  }

  function build(currentPlan, { keepCamera = false } = {}) {
    const floorValue = floorSelect ? floorSelect.value : 'all';
    if (model) {
      viewer.scene.remove(model.group);
      model.dispose();
    }
    if (environment) {
      for (const obj of environment.objects) {
        viewer.scene.remove(obj);
        if (obj.geometry) obj.geometry.dispose();
        if (obj.material) obj.material.dispose();
      }
    }
    model = buildPlanModel(currentPlan, design);
    viewer.scene.add(model.group);
    environment = addEnvironment(viewer.scene, model.bounds);
    populateFloors(floorValue);
    applyVisibility();
    if (!keepCamera) {
      const pose = exteriorCameraPose(model.bounds, model.totalHeight);
      viewer.camera.position.copy(pose.position);
      viewer.controls.target.copy(pose.target);
      viewer.controls.update();
    }
    const { stats, bounds } = model;
    if (statsEl) {
      statsEl.textContent = stats.walls === 0
        ? 'المخطط فارغ بعد: ارسم جدراناً وغرفاً في محرر 2D واحفظ، ثم أعد البناء هنا.'
        : `الطوابق: ${stats.floors} · الجدران: ${stats.walls} · الفتحات: ${stats.openings} · الغرف: ${stats.rooms} · الأثاث: ${stats.furniture}`
          + ` · امتداد المخطط: ${bounds.width.toFixed(2)} × ${bounds.depth.toFixed(2)} م`
          + ' · كل الأبعاد بالمتر من JSON المخطط نفسه.';
    }
    return model;
  }

  document.querySelectorAll('[data-toggle-group]').forEach((input) => {
    input.addEventListener('change', applyVisibility);
  });
  if (floorSelect) floorSelect.addEventListener('change', applyVisibility);

  const interiorBtn = document.getElementById('plan-3d-interior');
  if (interiorBtn) {
    interiorBtn.addEventListener('click', async () => {
      if (!model || model.rooms.length === 0) {
        status.textContent = 'لا توجد غرف في المخطط بعد للدخول إليها.';
        return;
      }
      const room = [...model.rooms].sort((a, b) => b.area - a.area)[0];
      if (floorSelect) floorSelect.value = room.floorId;
      const roofToggle = document.querySelector('[data-toggle-group="roofs"]');
      if (roofToggle) roofToggle.checked = false;
      applyVisibility();
      const eye = room.elevation + 1.6;
      const insetX = Math.max(0.4, room.width * 0.18);
      const insetZ = Math.max(0.4, room.depth * 0.18);
      const position = new THREE.Vector3(
        room.center[0] - room.width / 2 + insetX, eye, room.center[1] - room.depth / 2 + insetZ);
      const target = new THREE.Vector3(
        room.center[0] + room.width / 2 - insetX * 0.5, eye - 0.15,
        room.center[1] + room.depth / 2 - insetZ * 0.5);
      status.textContent = `داخل «${room.name}» (${room.area.toFixed(1)} م²) بارتفاع عين 1.6 م — اسحب للنظر حولك.`;
      await viewer.flyTo(position, target, { duration: 1.8 });
    });
  }

  const exteriorBtn = document.getElementById('plan-3d-exterior');
  if (exteriorBtn) {
    exteriorBtn.addEventListener('click', async () => {
      if (!model) return;
      if (floorSelect) floorSelect.value = 'all';
      applyVisibility();
      const pose = exteriorCameraPose(model.bounds, model.totalHeight);
      status.textContent = 'عرض خارجي للمبنى كاملاً — اسحب للتدوير وعجلة الفأرة للتكبير.';
      await viewer.flyTo(pose.position, pose.target, { duration: 1.8 });
    });
  }

  const rebuildBtn = document.getElementById('plan-3d-rebuild');
  if (rebuildBtn) {
    rebuildBtn.addEventListener('click', async () => {
      status.textContent = 'جارٍ جلب أحدث إصدار محفوظ من المخطط وإعادة بناء النموذج…';
      try {
        const response = await fetch(root.dataset.dataUrl, { headers: { Accept: 'application/json' } });
        const payload = await response.json();
        if (!response.ok || !payload.ok) throw new Error(payload.message || 'تعذر جلب المخطط.');
        plan = payload.plan;
        build(plan, { keepCamera: true });
        const versionEl = document.getElementById('plan-3d-version');
        if (versionEl) versionEl.textContent = String(payload.version);
        status.textContent = `أُعيد بناء النموذج من إصدار المخطط ${payload.version}. اسحب للتدوير وعجلة الفأرة للتكبير.`;
      } catch (error) {
        status.textContent = 'تعذرت إعادة البناء: ' + error.message;
      }
    });
  }

  build(plan);
  viewer.start();
}
