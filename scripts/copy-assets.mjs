import { cpSync, mkdirSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const nm = join(root, 'node_modules');
const vendor = join(root, 'public', 'assets', 'vendor');

const copies = [
  ['bootstrap/dist/css/bootstrap.rtl.min.css', 'bootstrap/bootstrap.rtl.min.css'],
  ['bootstrap/dist/js/bootstrap.bundle.min.js', 'bootstrap/bootstrap.bundle.min.js'],
  ['bootstrap-icons/font/bootstrap-icons.css', 'bootstrap-icons/bootstrap-icons.css'],
  ['bootstrap-icons/font/fonts/bootstrap-icons.woff', 'bootstrap-icons/fonts/bootstrap-icons.woff'],
  ['bootstrap-icons/font/fonts/bootstrap-icons.woff2', 'bootstrap-icons/fonts/bootstrap-icons.woff2'],
  ['konva/konva.min.js', 'konva/konva.min.js'],
  ['three/build/three.module.js', 'three/three.module.js'],
  // three.module.js (r188) imports './three.core.js' at runtime; without
  // this copy the 3D page loads blank with a 404.
  ['three/build/three.core.js', 'three/three.core.js'],
  ['three/examples/jsm/controls/OrbitControls.js', 'three/OrbitControls.js'],
  ['chart.js/dist/chart.umd.min.js', 'chart/chart.umd.min.js'],
  // GSAP UMD build: self-contained (no relative imports), exposes
  // window.gsap. Used by the cinematic plan tour; no CDN at runtime.
  ['gsap/dist/gsap.min.js', 'gsap/gsap.min.js'],
  ['bootstrap/LICENSE', 'licenses/bootstrap-LICENSE.txt'],
  ['bootstrap-icons/LICENSE', 'licenses/bootstrap-icons-LICENSE.txt'],
  ['konva/LICENSE', 'licenses/konva-LICENSE.txt'],
  ['three/LICENSE', 'licenses/three-LICENSE.txt'],
  ['chart.js/LICENSE.md', 'licenses/chartjs-LICENSE.txt'],
  // The gsap npm package ships no LICENSE file; its README carries the
  // license section and the UMD file header carries the copyright terms.
  ['gsap/README.md', 'licenses/gsap-LICENSE.txt'],
  ['@fontsource/ibm-plex-sans-arabic/LICENSE', 'licenses/ibm-plex-sans-arabic-LICENSE.txt'],
];

for (const weight of [400, 500, 600, 700]) {
  for (const subset of ['arabic', 'latin']) {
    const name = `ibm-plex-sans-arabic-${subset}-${weight}-normal.woff2`;
    copies.push([`@fontsource/ibm-plex-sans-arabic/files/${name}`, `fonts/${name}`]);
  }
}

let missing = 0;
for (const [from, to] of copies) {
  const src = join(nm, from);
  const dest = join(vendor, to);
  if (!existsSync(src)) {
    console.error('Missing:', from);
    missing++;
    continue;
  }
  mkdirSync(dirname(dest), { recursive: true });
  cpSync(src, dest);
  console.log('Copied', to);
}
if (missing > 0) process.exit(1);
console.log('Local assets ready. Runtime needs no CDN or external API.');
