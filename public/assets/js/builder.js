/* بُنيان — «ابنِ بيتك» Builder v3
   وحدة ES: معالج الإنشاء (index) + باني ثلاثي الأبعاد/مخطط 2D (show).
   Three.js وGSAP محليان عبر importmap ووسم script — لا CDN ولا طلبات خارجية. */

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
const snap = (v, step = 0.25) => Math.round(v / step) * step;
const round2 = (v) => Math.round(v * 100) / 100;
const fmtNum = (v) => new Intl.NumberFormat('ar-EG-u-nu-latn', { maximumFractionDigits: 0 }).format(Number(v) || 0);
const fmtDim = (v) => {
  const n = Math.round((Number(v) || 0) * 100) / 100;
  return Number.isInteger(n) ? String(n) : String(n).replace(/0$/, '');
};
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const uid = (prefix) => `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`;

/* ---------- أيقونات SVG محلية بسيطة ---------- */
const ICON_PATHS = {
  majlis: '<path d="M4 18v-6a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v6M2 18h20M5 9V6a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v3"/>',
  living: '<path d="M5 11V8a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v3M3 13a2 2 0 0 1 4 0v1h10v-1a2 2 0 0 1 4 0v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/>',
  bedroom: '<path d="M3 18v-8M3 13h18v5M3 16h18M6 13v-1.5A1.5 1.5 0 0 1 7.5 10H11a2 2 0 0 1 2 2v1"/>',
  kids: '<circle cx="8" cy="14" r="4"/><path d="M15 5l1.2 2.6L19 8l-2 2 .5 2.8L15 11.4 12.5 12.8 13 10 11 8l2.8-.4Z"/>',
  kitchen: '<path d="M6 3v7M3.5 3v4a2.5 2.5 0 0 0 5 0V3M6 10v11M17 3c-1.8 1.6-2.5 4-2.5 6.5 0 2 .8 3 2.5 3V21"/>',
  bathroom: '<path d="M4 12h16v2a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5ZM6 12V6a2 2 0 0 1 4 0M7 21l-1 1M17 21l1 1"/>',
  office: '<rect x="3" y="8" width="18" height="4"/><path d="M5 12v8M19 12v8M9 8V5h6v3"/>',
  storage: '<path d="M4 4h16v16H4ZM4 9h16M4 14h16M10 6.5h4M10 11.5h4M10 16.5h4"/>',
  balcony: '<path d="M4 21V10M20 21V10M4 10h16M8 10v11M12 10v11M16 10v11M7 6a5 5 0 0 1 10 0"/>',
  laundry: '<rect x="5" y="3" width="14" height="18" rx="2"/><circle cx="12" cy="13" r="4.5"/><path d="M8 6h.01M11 6h4"/>',
  dining: '<circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2.5"/><path d="M4 4v5M4 6.5h3M20 4v16"/>',
  stairs: '<path d="M3 21h5v-5h5v-5h5V6h3"/>',
  room: '<rect x="4" y="5" width="16" height="14"/><path d="M4 12h7v7"/>',
  sofa: '<path d="M5 11V8a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v3M3 13a2 2 0 0 1 4 0v1h10v-1a2 2 0 0 1 4 0v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM6 20v1M18 20v1"/>',
  bed: '<path d="M3 18v-8M3 13h18v5M3 16h18M6 13v-1.5A1.5 1.5 0 0 1 7.5 10H11a2 2 0 0 1 2 2v1"/>',
  chair: '<path d="M7 4v9M7 13h10v-2M7 13v7M17 13v7M7 8h7"/>',
  table: '<path d="M3 8h18M5 8v12M19 8v12M5 14h14"/>',
  wardrobe: '<rect x="5" y="3" width="14" height="18"/><path d="M12 3v18M10 12h.01M14 12h.01"/>',
  desk: '<path d="M3 9h18M5 9v11M19 9v11M13 9v5h6"/>',
  tv: '<rect x="3" y="5" width="18" height="12" rx="1"/><path d="M9 21h6M12 17v4"/>',
  fridge: '<rect x="6" y="3" width="12" height="18" rx="1"/><path d="M6 10h12M9 6.5v1.5M9 13v2"/>',
  stove: '<rect x="4" y="5" width="16" height="16"/><circle cx="9" cy="10" r="2"/><circle cx="15" cy="10" r="2"/><path d="M7 17h10"/>',
  sink: '<path d="M4 13h16l-1.5 6h-13ZM12 13V8a3 3 0 0 1 6 0"/>',
  counter: '<path d="M3 10h18M5 10v10M19 10v10M5 15h14M9 10V6h6v4"/>',
  toilet: '<path d="M7 4h6v6H7ZM7 10c4 0 8 1.5 8 5a4 4 0 0 1-4 4H8l-1-9"/>',
  shower: '<path d="M6 21V7a4 4 0 0 1 8 0M10 7h8l-1 3h-6ZM8 14v.01M12 14v.01M16 14v.01M8 18v.01M12 18v.01M16 18v.01"/>',
  rug: '<rect x="3" y="7" width="18" height="11" rx="1"/><rect x="6.5" y="10" width="11" height="5"/>',
  plant: '<path d="M12 21v-8M12 13c0-4-3-6-7-6 0 4 3 6 7 6ZM12 11c0-4 3-6 7-6 0 4-3 6-7 6ZM8 21h8"/>',
  washer: '<rect x="5" y="3" width="14" height="18" rx="2"/><circle cx="12" cy="13" r="4.5"/>',
  shelf: '<path d="M4 5v15M20 5v15M4 10h16M4 15h16M8 10V7M12 15v-3M16 10V7"/>',
  lamp: '<path d="M9 3h6l3 8H6ZM12 11v7M8 21h8"/>',
  generic: '<rect x="4" y="8" width="16" height="10" rx="1"/><path d="M4 13h16"/>',
};
const icon = (name) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${ICON_PATHS[name] || ICON_PATHS.generic}</svg>`;

const ROOM_ICONS = {
  majlis: 'majlis', living: 'living', bedroom: 'bedroom', kids: 'kids', children: 'kids',
  kitchen: 'kitchen', bathroom: 'bathroom', bath: 'bathroom', wc: 'bathroom', office: 'office',
  storage: 'storage', balcony: 'balcony', laundry: 'laundry', dining: 'dining', stairs: 'stairs',
};
const roomIcon = (type) => icon(ROOM_ICONS[type] || 'room');

function furnitureIconName(item) {
  const key = `${item.type || ''} ${item.catalog_key || ''} ${item.key || ''}`.toLowerCase();
  const label = item.title || item.label || '';
  const rules = [
    [/sofa|couch|كنبة|أريكة|مجلس/, 'sofa'], [/bed|سرير/, 'bed'], [/chair|كرسي/, 'chair'],
    [/dining|طاولة طعام/, 'dining'], [/table|طاولة/, 'table'], [/wardrobe|closet|خزانة ملابس|دولاب/, 'wardrobe'],
    [/desk|مكتب/, 'desk'], [/tv|تلفاز|شاشة/, 'tv'], [/fridge|refrigerator|ثلاجة/, 'fridge'],
    [/stove|oven|فرن|موقد/, 'stove'], [/sink|مغسلة|حوض/, 'sink'], [/counter|cabinet|خزائن مطبخ|كاونتر/, 'counter'],
    [/toilet|مرحاض|كرسي حمام/, 'toilet'], [/shower|bath|دش|بانيو/, 'shower'], [/rug|carpet|سجادة/, 'rug'],
    [/plant|نبتة|زرع/, 'plant'], [/washer|غسالة/, 'washer'], [/shelf|book|رف|مكتبة/, 'shelf'],
    [/lamp|light|مصباح|إضاءة/, 'lamp'],
  ];
  for (const [re, name] of rules) if (re.test(key) || re.test(label)) return name;
  return 'generic';
}

/* ================= معالج الإنشاء (صفحة البداية) ================= */
function initWizard() {
  const form = $('[data-wizard-form]');
  if (!form) return;
  const steps = $$('.b-step', form);
  const total = steps.length;
  let current = 1;
  const state = { land_width: 12, land_length: 15, floors_count: 2, family: 'small', finish_level: 'medium', setback: 1.5 };
  const familyLabels = { couple: 'أنا وزوجتي', small: 'عائلة صغيرة', large: 'عائلة كبيرة', parents: 'مع الوالدين' };
  const finishLabels = { economic: 'اقتصادي', medium: 'متوسط', luxury: 'فاخر' };

  const setField = (name, value) => {
    state[name] = value;
    const input = form.querySelector(`[data-field="${name}"]`);
    if (input) input.value = value;
  };
  const press = (selector, btn) => $$(selector, form).forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));

  function refreshNotes() {
    const area = state.land_width * state.land_length;
    const landNote = $('[data-land-note]');
    if (landNote) landNote.textContent = `أرضك ${fmtDim(state.land_width)} × ${fmtDim(state.land_length)} م — ${fmtNum(area)} م²`;
    const bw = Math.max(4, state.land_width - state.setback * 2);
    const bd = Math.max(4, state.land_length - state.setback * 2);
    const foot = $('[data-footprint-note]');
    if (foot) foot.textContent = `بصمة البناء ستكون تقريباً ${fmtDim(bw)} × ${fmtDim(bd)} م (${fmtNum(bw * bd)} م² للدور) مع ترك ${fmtDim(state.setback)} م حول البيت.`;
    const summary = $('[data-summary]');
    if (summary) {
      summary.innerHTML = [
        ['الأرض', `${fmtDim(state.land_width)} × ${fmtDim(state.land_length)} م — ${fmtNum(area)} م²`],
        ['الأدوار', state.floors_count === 1 ? 'دور واحد' : state.floors_count === 2 ? 'دوران' : 'ثلاثة أدوار'],
        ['من سيسكن', familyLabels[state.family] || state.family],
        ['التشطيب', finishLabels[state.finish_level] || state.finish_level],
        ['بصمة البناء', `${fmtDim(bw)} × ${fmtDim(bd)} م`],
      ].map(([k, v]) => `<div class="b-summary-row"><span>${esc(k)}</span><strong>${esc(v)}</strong></div>`).join('');
    }
  }

  function showStep(n) {
    current = clamp(n, 1, total);
    steps.forEach((s) => { s.hidden = Number(s.dataset.step) !== current; });
    const bar = $('[data-progress-bar]');
    if (bar) bar.style.width = `${(current / total) * 100}%`;
    const count = $('[data-step-count]');
    if (count) count.textContent = `الخطوة ${current} من ${total}`;
    const legend = steps[current - 1]?.querySelector('legend');
    if (legend && !reducedMotion && window.gsap) {
      window.gsap.fromTo(steps[current - 1], { opacity: 0, y: 14 }, { opacity: 1, y: 0, duration: 0.35, ease: 'power2.out' });
    }
    refreshNotes();
  }

  $$('[data-land]', form).forEach((btn) => btn.addEventListener('click', () => {
    press('[data-land]', btn);
    const sliders = $('[data-land-sliders]');
    if (btn.dataset.land === 'custom') {
      if (sliders) sliders.hidden = false;
    } else {
      if (sliders) sliders.hidden = true;
      const [w, l] = btn.dataset.land.split('x').map(Number);
      setField('land_width', w); setField('land_length', l);
      syncSlider('land_width', w); syncSlider('land_length', l);
    }
    refreshNotes();
  }));
  $$('[data-floors]', form).forEach((btn) => btn.addEventListener('click', () => {
    press('[data-floors]', btn); setField('floors_count', Number(btn.dataset.floors)); refreshNotes();
  }));
  $$('[data-family]', form).forEach((btn) => btn.addEventListener('click', () => {
    press('[data-family]', btn); setField('family', btn.dataset.family); refreshNotes();
  }));
  $$('[data-finish]', form).forEach((btn) => btn.addEventListener('click', () => {
    press('[data-finish]', btn); setField('finish_level', btn.dataset.finish); refreshNotes();
  }));

  function syncSlider(name, value) {
    const slider = form.querySelector(`[data-slider="${name}"]`);
    if (slider) slider.value = value;
    const out = form.querySelector(`[data-out="${name}"]`);
    if (out) out.textContent = `${fmtDim(value)} م`;
  }
  $$('[data-slider]', form).forEach((slider) => slider.addEventListener('input', () => {
    const name = slider.dataset.slider;
    setField(name, Number(slider.value));
    syncSlider(name, Number(slider.value));
    refreshNotes();
  }));

  $$('[data-next]', form).forEach((btn) => btn.addEventListener('click', () => showStep(current + 1)));
  $$('[data-back]', form).forEach((btn) => btn.addEventListener('click', () => showStep(current - 1)));
  form.addEventListener('submit', () => {
    const btn = $('[data-submit]', form);
    if (btn) { btn.disabled = true; btn.textContent = 'جارٍ بناء توزيع بيتك…'; }
  });
  const scrollBtn = $('[data-scroll-wizard]');
  if (scrollBtn) scrollBtn.addEventListener('click', (e) => {
    e.preventDefault();
    $('#builder-wizard')?.scrollIntoView({ behavior: reducedMotion ? 'auto' : 'smooth', block: 'start' });
  });
  showStep(1);
}

/* ================= الباني (صفحة show) ================= */
const ROOM_TINTS = {
  majlis: '#EFE3CB', living: '#EAF0E4', bedroom: '#E7EDF2', kids: '#F6EBD9', children: '#F6EBD9',
  kitchen: '#F3E4D3', bathroom: '#DDEBEA', bath: '#DDEBEA', office: '#ECE7DA', storage: '#EDEBE4',
  balcony: '#E2EFE2', laundry: '#E4EBEF', dining: '#F1E7D2', stairs: '#E8E2D2',
};

async function initBuilder() {
  const root = $('#builder-app');
  const data = window.BUNYAN_BUILDER;
  if (!root || !data) return;

  const basePath = data.basePath || '';
  const csrf = data.csrf || '';
  const project = data.project || {};
  const projectId = project.id;
  const plan = typeof data.plan === 'string' ? JSON.parse(data.plan) : (data.plan || { floors: [] });
  plan.floors = Array.isArray(plan.floors) ? plan.floors : [];
  plan.floors.forEach((f, i) => {
    f.id = f.id ?? `floor-${i + 1}`;
    f.name = f.name || (i === 0 ? 'الدور الأول' : i === 1 ? 'الدور الثاني' : `الدور ${i + 1}`);
    f.elevation = Number(f.elevation ?? i * 3.2);
    f.height = Number(f.height ?? 3.2);
    f.rooms = Array.isArray(f.rooms) ? f.rooms : [];
    f.furniture = Array.isArray(f.furniture) ? f.furniture : [];
    f.walls = Array.isArray(f.walls) ? f.walls : [];
    f.rooms.forEach((r, j) => { r.id = r.id ?? uid('room'); r.name = r.name || `غرفة ${j + 1}`; });
    f.furniture.forEach((it) => { it.id = it.id ?? uid('furn'); it.rotation = Number(it.rotation || 0); });
  });
  if (!plan.floors.length) plan.floors.push({ id: 'floor-1', name: 'الدور الأول', elevation: 0, height: 3.2, rooms: [], furniture: [], walls: [] });

  // بصمة البناء: العرض على محور x والطول على محور العمق، وتتسع لتشمل الغرف إن لزم
  let footW = Number(project.building_length || project.land_length || 0);
  let footD = Number(project.building_width || project.land_width || 0);
  plan.floors.forEach((f) => f.rooms.forEach((r) => {
    footW = Math.max(footW, Number(r.x) + Number(r.width));
    footD = Math.max(footD, Number(r.y) + Number(r.depth));
  }));
  if (!(footW > 0)) footW = 10;
  if (!(footD > 0)) footD = 12;

  const design = data.design || {};
  const palettes = Array.isArray(data.palettes) ? data.palettes : [];
  const catalog = Array.isArray(data.furnitureCatalog) ? data.furnitureCatalog : [];
  const roomTypes = Array.isArray(data.roomTypes) ? data.roomTypes : [];
  let price = data.price || {};
  let finishLevel = project.finish_level || 'medium';

  const state = {
    floorIndex: 0, selectedRoomId: null, selectedFurnitureId: null,
    view: '3d', night: false, exploded: false, dirty: false, saving: false,
  };
  const floor = () => plan.floors[state.floorIndex];
  const selectedRoom = () => floor().rooms.find((r) => r.id === state.selectedRoomId) || null;
  const selectedFurniture = () => floor().furniture.find((f) => f.id === state.selectedFurnitureId) || null;
  const roomTypeInfo = (type) => roomTypes.find((t) => t.key === type) || { key: type, title: type, min_w: 2, min_d: 2 };

  /* ---------- هندسة: تداخل وحدود ---------- */
  const rectsOverlap = (a, b, pad = 0.001) =>
    a.x < b.x + b.width - pad && a.x + a.width > b.x + pad &&
    a.y < b.y + b.depth - pad && a.y + a.depth > b.y + pad;
  const roomValid = (candidate, ignoreId) =>
    candidate.x >= -0.001 && candidate.y >= -0.001 &&
    candidate.x + candidate.width <= footW + 0.001 &&
    candidate.y + candidate.depth <= footD + 0.001 &&
    !floor().rooms.some((r) => r.id !== ignoreId && rectsOverlap(candidate, r));
  const furnDims = (item) => {
    const rot = ((Number(item.rotation) || 0) % 180 + 180) % 180;
    return rot === 90 ? { width: item.depth, depth: item.width } : { width: item.width, depth: item.depth };
  };
  const furnRect = (item) => ({ x: item.x, y: item.y, ...furnDims(item) });
  const furnValid = (candidate, ignoreId) => {
    const rect = furnRect(candidate);
    return rect.x >= -0.001 && rect.y >= -0.001 &&
      rect.x + rect.width <= footW + 0.001 && rect.y + rect.depth <= footD + 0.001 &&
      !floor().furniture.some((f) => f.id !== ignoreId && rectsOverlap(rect, furnRect(f), 0.02));
  };
  function findFreeSpot(width, depth, within) {
    const x0 = within ? within.x : 0, y0 = within ? within.y : 0;
    const x1 = (within ? within.x + within.width : footW) - width;
    const y1 = (within ? within.y + within.depth : footD) - depth;
    // جرّب ملاصقة الجدران أولاً (مكان ذكي) ثم شبكة عامة
    const candidates = [];
    for (let y = y0; y <= y1 + 0.001; y += 0.25) candidates.push({ x: x0, y }, { x: x1, y });
    for (let x = x0; x <= x1 + 0.001; x += 0.25) candidates.push({ x, y: y0 }, { x, y: y1 });
    for (let y = y0; y <= y1 + 0.001; y += 0.25)
      for (let x = x0; x <= x1 + 0.001; x += 0.25) candidates.push({ x, y });
    return candidates.find((c) => roomValid({ ...c, width, depth }, '__none__')) || null;
  }
  function findFurnitureSpot(item, room) {
    const dims = furnDims(item);
    const area = room || { x: 0, y: 0, width: footW, depth: footD };
    const tries = [];
    for (let y = area.y; y <= area.y + area.depth - dims.depth + 0.001; y += 0.25)
      tries.push({ x: area.x + 0.1, y }, { x: area.x + area.width - dims.width - 0.1, y });
    for (let x = area.x; x <= area.x + area.width - dims.width + 0.001; x += 0.25)
      tries.push({ x, y: area.y + 0.1 }, { x, y: area.y + area.depth - dims.depth - 0.1 });
    for (let y = area.y; y <= area.y + area.depth - dims.depth + 0.001; y += 0.25)
      for (let x = area.x; x <= area.x + area.width - dims.width + 0.001; x += 0.25) tries.push({ x, y });
    return tries.find((c) => furnValid({ ...item, x: round2(c.x), y: round2(c.y) }, '__none__')) || null;
  }

  /* ---------- عناصر الواجهة ---------- */
  const els = {
    canvas: $('#builder-canvas'), plan2d: $('#builder-plan2d'), plan2dScroll: $('[data-plan2d-scroll]'),
    floorTabs: $('[data-floor-tabs]'), measure: $('[data-measure]'), status: $('[data-stage-status]'),
    saveState: $('[data-save-state]'), priceValue: $('[data-price-value]'), priceDelta: $('[data-price-delta]'),
    roomEditor: $('[data-room-editor]'), roomTypes: $('[data-room-types]'),
    furnEditor: $('[data-furniture-editor]'), furnList: $('[data-furniture-list]'),
    furnTitle: $('[data-furniture-title]'), furnHint: $('[data-furniture-hint]'),
    palettes: $('[data-palettes]'), priceDetail: $('[data-price-detail]'),
    priceSource: $('[data-price-source]'), toast: $('[data-toast]'), stage: $('.b-stage'),
  };
  let toastTimer = null;
  function toast(message) {
    if (!els.toast) return;
    els.toast.textContent = message;
    els.toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { els.toast.hidden = true; }, 3400);
  }
  function showMeasure(text) {
    if (!els.measure) return;
    if (!text) { els.measure.hidden = true; return; }
    els.measure.textContent = text;
    els.measure.hidden = false;
  }

  /* ---------- الاتصال بالخادم ---------- */
  async function post(path, fields) {
    const body = new URLSearchParams({ _csrf_token: csrf, project_id: projectId, ...fields });
    const res = await fetch(`${basePath}${path}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
      body,
    });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return res.json();
  }
  const planJson = () => JSON.stringify(plan);

  let saveTimer = null;
  function scheduleSave() {
    state.dirty = true;
    setSaveState('saving', 'جارٍ الحفظ…');
    clearTimeout(saveTimer);
    saveTimer = setTimeout(saveNow, 1100);
  }
  function setSaveState(mode, text) {
    if (!els.saveState) return;
    els.saveState.dataset.state = mode;
    els.saveState.textContent = text;
  }
  async function saveNow() {
    if (state.saving) { scheduleSave(); return; }
    state.saving = true;
    try {
      const res = await post('/builder/save', { plan_id: data.planId, plan_json: planJson() });
      if (res.ok) {
        state.dirty = false;
        setSaveState('saved', 'حُفظ ✓');
        if (res.price) applyPrice(res.price);
        if (res.version) els.status.textContent = `إصدار المخطط ${res.version}`;
      } else {
        setSaveState('error', 'تعذّر الحفظ');
        toast(res.message || 'تعذّر الحفظ — تحقق من الاتصال وحاول مجدداً.');
      }
    } catch {
      setSaveState('error', 'تعذّر الحفظ');
      toast('تعذّر الحفظ — تحقق من الاتصال، وسيُعاد المحاولة عند أي تعديل.');
    } finally {
      state.saving = false;
    }
  }
  window.addEventListener('beforeunload', (e) => {
    if (state.dirty) { e.preventDefault(); e.returnValue = ''; }
  });

  /* ---------- السعر ---------- */
  let displayedTotal = 0;
  function applyPrice(next) {
    if (!next) return;
    const previous = Number(price.total || 0);
    price = { ...price, ...next };
    const total = Number(price.total || 0);
    renderPriceDetail();
    if (!els.priceValue) return;
    const from = displayedTotal || previous || total;
    displayedTotal = total;
    if (reducedMotion || !window.gsap || from === total) {
      els.priceValue.textContent = fmtNum(total);
    } else {
      const obj = { v: from };
      window.gsap.to(obj, {
        v: total, duration: 0.7, ease: 'power2.out',
        onUpdate: () => { els.priceValue.textContent = fmtNum(obj.v); },
      });
    }
    const delta = total - (previous || total);
    if (delta !== 0 && previous && els.priceDelta) {
      els.priceDelta.textContent = `${delta > 0 ? '+' : '−'}${fmtNum(Math.abs(delta))}`;
      els.priceDelta.hidden = false;
      clearTimeout(els.priceDelta._t);
      els.priceDelta._t = setTimeout(() => { els.priceDelta.hidden = true; }, 2600);
    }
  }
  function renderPriceDetail() {
    if (!els.priceDetail) return;
    const lines = [
      ['الهيكل والبناء', price.structure], ['التشطيب', price.finishing], ['الأثاث', price.furniture],
    ].filter(([, v]) => v !== undefined && v !== null);
    const detail = Array.isArray(price.lines) ? price.lines : [];
    els.priceDetail.innerHTML = `
      <div class="b-price-total"><small>السعر النهائي التقديري</small>
        <strong><span class="num">${fmtNum(price.total)}</span> ر.ي</strong></div>
      <div class="b-price-lines">
        ${lines.map(([label, v]) => `<div class="b-price-line"><span>${esc(label)}</span><strong>${fmtNum(v)} ر.ي</strong></div>`).join('')}
      </div>
      ${detail.length ? `<ul class="b-price-detail-list">${detail.map((l) => {
        const label = l.label || l.title || l.name || '';
        const amount = l.amount ?? l.total ?? l.price ?? '';
        const qty = l.quantity ? ` — ${esc(l.quantity)} ${esc(l.unit || '')}` : '';
        return `<li><span>${esc(label)}${qty}</span><strong>${fmtNum(amount)} ر.ي</strong></li>`;
      }).join('')}</ul>` : ''}`;
    if (els.priceSource) {
      const source = price.source_summary || 'بأسعار سوق صنعاء الموثقة';
      const updated = price.updated_at ? ` • آخر تحديث موثق: ${price.updated_at}` : '';
      els.priceSource.textContent = `${source}${updated}. العميل لا يكتب سعراً — الأسعار من السوق وتُحدَّث من هنا.`;
    }
    $$('[data-finish-level]').forEach((b) =>
      b.setAttribute('aria-pressed', String(b.dataset.finishLevel === finishLevel)));
  }

  /* ---------- لوحة الغرف ---------- */
  function renderRoomTypes() {
    if (!els.roomTypes) return;
    els.roomTypes.innerHTML = roomTypes.map((t) => `
      <button type="button" class="b-chip" data-add-room="${esc(t.key)}" aria-label="أضف ${esc(t.title)}">
        ${roomIcon(t.key)}<strong>${esc(t.title)}</strong>
        <small>من ${fmtDim(t.min_w)}×${fmtDim(t.min_d)} م</small>
      </button>`).join('') || '<p class="b-empty">لا أنواع غرف متاحة حالياً.</p>';
    $$('[data-add-room]', els.roomTypes).forEach((btn) =>
      btn.addEventListener('click', () => addRoom(btn.dataset.addRoom)));
  }
  function addRoom(type) {
    const info = roomTypeInfo(type);
    const width = round2(Math.max(Number(info.min_w) || 2, 3));
    const depth = round2(Math.max(Number(info.min_d) || 2, 3));
    let spot = findFreeSpot(width, depth);
    let w = width, d = depth;
    if (!spot) { // جرّب الحد الأدنى
      w = Number(info.min_w) || 2; d = Number(info.min_d) || 2;
      spot = findFreeSpot(w, d);
    }
    if (!spot) {
      toast('لا يوجد فراغ كافٍ في هذا الدور — صغّر غرفة أو احذف واحدة أولاً.');
      return;
    }
    const same = floor().rooms.filter((r) => r.type === type).length;
    const room = {
      id: uid('room'), type, name: same ? `${info.title} ${same + 1}` : info.title,
      x: round2(spot.x), y: round2(spot.y), width: w, depth: d,
    };
    floor().rooms.push(room);
    selectRoom(room.id);
    afterEdit(`أُضيفت «${room.name}» — اسحبها من المخطط 2D أو عدّل مقاسها بالمنزلقين.`);
  }
  function renderRoomEditor() {
    if (!els.roomEditor) return;
    const room = selectedRoom();
    if (!room) {
      els.roomEditor.innerHTML = `<p class="b-panel-hint">المس غرفة في المخطط 2D لتحديدها وتعديل اسمها ومقاسها، أو أضف غرفة جديدة من الأسفل.</p>`;
      return;
    }
    const info = roomTypeInfo(room.type);
    const minW = Number(info.min_w) || 1.5, minD = Number(info.min_d) || 1.5;
    els.roomEditor.innerHTML = `
      <div class="b-editor">
        <div class="b-editor-head">${roomIcon(room.type)}<strong>${esc(room.name)}</strong></div>
        <label class="visually-hidden" for="b-room-name">اسم الغرفة</label>
        <input class="b-editor-name" id="b-room-name" type="text" maxlength="60" value="${esc(room.name)}" autocomplete="off">
        <div class="b-room-sliders">
          <label>العرض <input type="range" min="${minW}" max="${footW}" step="0.25" value="${room.width}" data-room-size="width" aria-label="عرض الغرفة بالمتر">
            <output data-room-out="width">${fmtDim(room.width)} م</output></label>
          <label>العمق <input type="range" min="${minD}" max="${footD}" step="0.25" value="${room.depth}" data-room-size="depth" aria-label="عمق الغرفة بالمتر">
            <output data-room-out="depth">${fmtDim(room.depth)} م</output></label>
        </div>
        <p class="b-editor-area">المساحة <span class="num">${fmtDim(room.width * room.depth)}</span> م² — أصغر مقاس مريح ${fmtDim(minW)}×${fmtDim(minD)} م</p>
        <div class="b-editor-actions">
          <button type="button" class="b-mini-btn" data-room-duplicate><i class="bi bi-copy" aria-hidden="true"></i> تكرار</button>
          <button type="button" class="b-mini-btn" data-room-furnish><i class="bi bi-lamp" aria-hidden="true"></i> افرشها</button>
          <button type="button" class="b-mini-btn danger" data-room-delete><i class="bi bi-trash" aria-hidden="true"></i> حذف</button>
        </div>
      </div>`;
    const nameInput = $('#b-room-name', els.roomEditor);
    nameInput.addEventListener('change', () => {
      room.name = nameInput.value.trim() || info.title;
      afterEdit();
    });
    $$('[data-room-size]', els.roomEditor).forEach((slider) => {
      slider.addEventListener('input', () => {
        const key = slider.dataset.roomSize;
        const wanted = Number(slider.value);
        const candidate = { ...room, [key]: wanted };
        // لا تتجاوز البصمة ولا تتداخل: قرّب الغرفة للداخل إن لزم
        if (key === 'width') candidate.x = Math.min(candidate.x, footW - wanted);
        if (key === 'depth') candidate.y = Math.min(candidate.y, footD - wanted);
        if (candidate.x < 0 || candidate.y < 0 || !roomValid(candidate, room.id)) {
          slider.value = room[key];
          showMeasure('هذا أكبر مقاس متاح دون تداخل مع جيرانها');
          return;
        }
        room[key] = wanted; room.x = round2(candidate.x); room.y = round2(candidate.y);
        const out = els.roomEditor.querySelector(`[data-room-out="${key}"]`);
        if (out) out.textContent = `${fmtDim(wanted)} م`;
        showMeasure(`${room.name}: ${fmtDim(room.width)} × ${fmtDim(room.depth)} م — ${fmtDim(room.width * room.depth)} م²`);
        rebuildScene(); renderPlan2D();
      });
      slider.addEventListener('change', () => { showMeasure(''); renderRoomEditor(); scheduleSave(); });
    });
    $('[data-room-delete]', els.roomEditor).addEventListener('click', () => {
      floor().rooms = floor().rooms.filter((r) => r.id !== room.id);
      state.selectedRoomId = null;
      afterEdit(`حُذفت «${room.name}».`);
    });
    $('[data-room-duplicate]', els.roomEditor).addEventListener('click', () => {
      const spot = findFreeSpot(room.width, room.depth);
      if (!spot) { toast('لا فراغ كافٍ لنسخة أخرى من هذه الغرفة في الدور.'); return; }
      const copy = { ...room, id: uid('room'), name: `${room.name} (نسخة)`, x: round2(spot.x), y: round2(spot.y) };
      floor().rooms.push(copy);
      selectRoom(copy.id);
      afterEdit(`نُسخت «${room.name}».`);
    });
    $('[data-room-furnish]', els.roomEditor).addEventListener('click', () => switchTab('furniture'));
  }

  /* ---------- لوحة الأثاث ---------- */
  function catalogForRoom(room) {
    if (!room) return catalog;
    const filtered = catalog.filter((item) =>
      !Array.isArray(item.rooms) || !item.rooms.length || item.rooms.includes(room.type));
    return filtered.length ? filtered : catalog;
  }
  function renderFurniture() {
    const room = selectedRoom();
    if (els.furnTitle) els.furnTitle.textContent = room ? `أثاث «${room.name}»` : 'مكتبة الأثاث';
    if (els.furnHint) {
      els.furnHint.textContent = room
        ? 'قطع مناسبة لهذه الغرفة بأسعارها — لمسة تضيفها في مكان ذكي، ثم اسحبها من المخطط.'
        : 'اختر غرفة من تبويب الغرف أو المخطط لتصفية القطع المناسبة لها، أو أضف أي قطعة الآن.';
    }
    if (els.furnList) {
      const items = catalogForRoom(room);
      els.furnList.innerHTML = items.map((item) => `
        <button type="button" class="b-furn-card" data-add-furn="${esc(item.key)}"
                aria-label="أضف ${esc(item.title)} بسعر ${fmtNum(item.price)} ريال">
          ${icon(furnitureIconName(item))}
          <strong>${esc(item.title)}</strong>
          <small>${fmtDim(item.width)} × ${fmtDim(item.depth)} م</small>
          <span class="b-furn-price">${fmtNum(item.price)} ر.ي</span>
        </button>`).join('') || '<p class="b-empty">لا قطع أثاث متاحة حالياً.</p>';
      $$('[data-add-furn]', els.furnList).forEach((btn) =>
        btn.addEventListener('click', () => addFurniture(btn.dataset.addFurn)));
    }
    renderFurnitureEditor();
  }
  function addFurniture(catalogKey) {
    const item = catalog.find((c) => c.key === catalogKey);
    if (!item) return;
    const room = selectedRoom();
    const piece = {
      id: uid('furn'), type: item.type || catalogKey, catalog_key: catalogKey,
      label: item.title, x: 0, y: 0,
      width: Number(item.width) || 1, depth: Number(item.depth) || 1, rotation: 0,
    };
    let spot = findFurnitureSpot(piece, room);
    if (!spot && room) spot = findFurnitureSpot(piece, null);
    if (!spot) {
      toast(room ? `لا مكان فارغ لـ«${item.title}» في «${room.name}» — حرّك قطعة أو كبّر الغرفة.` : 'لا مكان فارغ لهذه القطعة في الدور.');
      return;
    }
    piece.x = round2(spot.x); piece.y = round2(spot.y);
    floor().furniture.push(piece);
    state.selectedFurnitureId = piece.id;
    afterEdit(`أُضيفت «${item.title}» — اسحبها من المخطط 2D أو دوّرها من لوحتها.`);
  }
  function renderFurnitureEditor() {
    if (!els.furnEditor) return;
    const piece = selectedFurniture();
    if (!piece) { els.furnEditor.innerHTML = ''; return; }
    const cat = catalog.find((c) => c.key === piece.catalog_key);
    els.furnEditor.innerHTML = `
      <div class="b-editor">
        <div class="b-editor-head">${icon(furnitureIconName(piece))}
          <strong>${esc(piece.label || cat?.title || 'قطعة أثاث')}</strong>
          ${cat ? `<span class="b-furn-price">${fmtNum(cat.price)} ر.ي</span>` : ''}</div>
        <p class="b-editor-area">${fmtDim(piece.width)} × ${fmtDim(piece.depth)} م — اسحبها من المخطط 2D لنقلها.</p>
        <div class="b-editor-actions">
          <button type="button" class="b-mini-btn" data-furn-rotate><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> تدوير 90°</button>
          <button type="button" class="b-mini-btn" data-furn-duplicate><i class="bi bi-copy" aria-hidden="true"></i> تكرار</button>
          <button type="button" class="b-mini-btn danger" data-furn-delete><i class="bi bi-trash" aria-hidden="true"></i> حذف</button>
        </div>
      </div>`;
    $('[data-furn-rotate]', els.furnEditor).addEventListener('click', () => {
      const rotated = { ...piece, rotation: ((Number(piece.rotation) || 0) + 90) % 360 };
      if (!furnValid(rotated, piece.id)) { toast('لا مساحة كافية لتدويرها هنا — انقلها أولاً.'); return; }
      piece.rotation = rotated.rotation;
      afterEdit();
    });
    $('[data-furn-delete]', els.furnEditor).addEventListener('click', () => {
      floor().furniture = floor().furniture.filter((f) => f.id !== piece.id);
      state.selectedFurnitureId = null;
      afterEdit('حُذفت القطعة.');
    });
    $('[data-furn-duplicate]', els.furnEditor).addEventListener('click', () => {
      const copy = { ...piece, id: uid('furn') };
      const spot = findFurnitureSpot(copy, selectedRoom());
      if (!spot) { toast('لا مكان فارغ لنسخة أخرى.'); return; }
      copy.x = round2(spot.x); copy.y = round2(spot.y);
      floor().furniture.push(copy);
      state.selectedFurnitureId = copy.id;
      afterEdit('نُسخت القطعة.');
    });
  }

  /* ---------- لوحة الألوان ---------- */
  function paletteColors(p) {
    return {
      interior: p.interior || p.interior_wall_color || design.interior_wall_color || '#F3EAD8',
      exterior: p.exterior || p.exterior_wall_color || design.exterior_wall_color || '#E9DFC9',
      floor: p.floor || p.floor_color || p.floor_material_color || '#D8C3A0',
      accent: p.accent || p.accent_color || '#C99B52',
    };
  }
  function renderPalettes() {
    if (!els.palettes) return;
    els.palettes.innerHTML = palettes.map((p) => {
      const c = paletteColors(p);
      const active = design.palette_key === p.key;
      return `<button type="button" class="b-palette" data-palette="${esc(p.key)}" aria-pressed="${active}"
                aria-label="طبّق لوحة ${esc(p.title || p.key)}">
        <span class="b-swatches" aria-hidden="true">
          <i style="background:${esc(c.exterior)}"></i><i style="background:${esc(c.interior)}"></i>
          <i style="background:${esc(c.floor)}"></i><i style="background:${esc(c.accent)}"></i>
        </span>
        <span><strong>${esc(p.title || p.key)}</strong>
        ${p.description ? `<small>${esc(p.description)}</small>` : ''}</span>
        ${active ? '<span class="b-palette-check">مطبّقة ✓</span>' : ''}
      </button>`;
    }).join('') || '<p class="b-empty">لا لوحات ألوان متاحة حالياً.</p>';
    $$('[data-palette]', els.palettes).forEach((btn) =>
      btn.addEventListener('click', () => applyPalette(btn.dataset.palette)));
  }
  async function applyPalette(key) {
    const palette = palettes.find((p) => p.key === key);
    if (!palette) return;
    const c = paletteColors(palette);
    design.palette_key = key;
    design.interior_wall_color = c.interior;
    design.exterior_wall_color = c.exterior;
    design.floor_color = c.floor;
    design.accent_color = c.accent;
    renderPalettes();
    rebuildScene();
    toast(`طُبّقت لوحة «${palette.title || key}» على بيتك.`);
    try {
      const res = await post('/builder/customize', { palette_key: key });
      if (res.ok && res.design) Object.assign(design, res.design);
      else if (!res.ok) toast(res.message || 'طُبّقت الألوان هنا لكن تعذّر حفظها — حاول مجدداً.');
    } catch {
      toast('طُبّقت الألوان هنا لكن تعذّر حفظها — تحقق من الاتصال.');
    }
  }

  /* ---------- التبويبات والأدوار والتحديد ---------- */
  function switchTab(name) {
    $$('[data-tab]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
    $$('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== name; });
  }
  $$('[data-tab]').forEach((btn) => btn.addEventListener('click', () => switchTab(btn.dataset.tab)));
  $('[data-open-price]')?.addEventListener('click', () => switchTab('price'));

  function renderFloorTabs() {
    if (!els.floorTabs) return;
    els.floorTabs.innerHTML = plan.floors.map((f, i) => `
      <button type="button" role="tab" data-floor="${i}" aria-selected="${i === state.floorIndex}"
              aria-label="اعرض ${esc(f.name)}">${esc(f.name.replace('الدور ', ''))}</button>`).join('');
    $$('[data-floor]', els.floorTabs).forEach((btn) => btn.addEventListener('click', () => {
      const next = Number(btn.dataset.floor);
      if (next === state.floorIndex) return;
      state.floorIndex = next;
      state.selectedRoomId = null;
      state.selectedFurnitureId = null;
      renderFloorTabs(); renderRoomEditor(); renderFurniture(); renderPlan2D();
      rebuildScene(true);
      toast(`أنت الآن في ${floor().name}.`);
    }));
  }
  function selectRoom(id) {
    state.selectedRoomId = id;
    renderRoomEditor(); renderFurniture(); renderPlan2D(); rebuildScene();
  }
  function afterEdit(message) {
    rebuildScene(); renderPlan2D(); renderRoomEditor(); renderFurniture();
    if (message) toast(message);
    scheduleSave();
  }

  /* ---------- مخطط 2D (SVG بالمتر، نفس البيانات) ---------- */
  function renderPlan2D() {
    if (!els.plan2dScroll) return;
    const f = floor();
    const pad = 1.4;
    const roomsSvg = f.rooms.map((r) => {
      const selected = r.id === state.selectedRoomId;
      const font = clamp(Math.min(r.width, r.depth) / 5.5, 0.3, 0.48);
      return `<g data-room="${esc(r.id)}" style="cursor:grab">
        <rect x="${r.x}" y="${r.y}" width="${r.width}" height="${r.depth}"
              fill="${ROOM_TINTS[r.type] || '#F1EDE2'}" stroke="${selected ? '#C99B52' : '#183D32'}"
              stroke-width="${selected ? 0.09 : 0.05}"/>
        <text x="${r.x + r.width / 2}" y="${r.y + r.depth / 2 - 0.06}" text-anchor="middle"
              font-size="${font}" font-weight="700" fill="#183D32" pointer-events="none">${esc(r.name)}</text>
        <text x="${r.x + r.width / 2}" y="${r.y + r.depth / 2 + font + 0.04}" text-anchor="middle"
              font-size="${font * 0.78}" fill="#5C645E" pointer-events="none">${fmtDim(r.width)}×${fmtDim(r.depth)}م • ${fmtDim(r.width * r.depth)}م²</text>
        ${selected ? `<circle data-resize="${esc(r.id)}" cx="${r.x + r.width}" cy="${r.y + r.depth}" r="0.34"
              fill="#C99B52" stroke="#fff" stroke-width="0.07" style="cursor:nwse-resize"/>` : ''}
      </g>`;
    }).join('');
    const furnSvg = f.furniture.map((item) => {
      const dims = furnDims(item);
      const selected = item.id === state.selectedFurnitureId;
      return `<g data-furn="${esc(item.id)}" style="cursor:grab">
        <rect x="${item.x}" y="${item.y}" width="${dims.width}" height="${dims.depth}" rx="0.07"
              fill="${selected ? '#F6E3BC' : '#FFFFFF'}" fill-opacity="0.92"
              stroke="${selected ? '#8A6420' : '#C99B52'}" stroke-width="${selected ? 0.07 : 0.045}"/>
        ${dims.width >= 0.9 && dims.depth >= 0.45 ? `<text x="${item.x + dims.width / 2}" y="${item.y + dims.depth / 2 + 0.11}"
              text-anchor="middle" font-size="0.3" fill="#8A6420" pointer-events="none">${esc(item.label || '')}</text>` : ''}
      </g>`;
    }).join('');
    els.plan2dScroll.innerHTML = `
      <svg viewBox="${-pad} ${-pad} ${footW + pad * 2} ${footD + pad * 2}" role="img"
           aria-label="مخطط ${esc(f.name)} — اسحب الغرف والأثاث لتحريكها" data-plan-svg>
        <defs><pattern id="b-grid" width="1" height="1" patternUnits="userSpaceOnUse">
          <path d="M1 0H0V1" fill="none" stroke="#E3DED0" stroke-width="0.03"/></pattern></defs>
        <rect x="0" y="0" width="${footW}" height="${footD}" fill="url(#b-grid)" stroke="#183D32" stroke-width="0.09"/>
        ${roomsSvg}${furnSvg}
        <g stroke="#8A6420" stroke-width="0.035">
          <path d="M0 -0.7 H${footW}"/><path d="M0 -0.9 V-0.5 M${footW} -0.9 V-0.5"/>
          <path d="M-0.7 0 V${footD}"/><path d="M-0.9 0 H-0.5 M-0.9 ${footD} H-0.5"/>
        </g>
        <text x="${footW / 2}" y="-0.88" text-anchor="middle" font-size="0.42" font-weight="700" fill="#8A6420">${fmtDim(footW)} م</text>
        <text x="-0.92" y="${footD / 2}" text-anchor="middle" font-size="0.42" font-weight="700" fill="#8A6420"
              transform="rotate(-90 -0.92 ${footD / 2})">${fmtDim(footD)} م</text>
      </svg>`;
    bindPlanDrag(els.plan2dScroll.querySelector('[data-plan-svg]'));
  }

  function bindPlanDrag(svg) {
    if (!svg) return;
    let drag = null;
    const toMeters = (event) => {
      const current = els.plan2dScroll.querySelector('[data-plan-svg]') || svg;
      const rect = current.getBoundingClientRect();
      const vb = svg.viewBox.baseVal;
      return {
        x: vb.x + ((event.clientX - rect.left) / rect.width) * vb.width,
        y: vb.y + ((event.clientY - rect.top) / rect.height) * vb.height,
      };
    };
    svg.addEventListener('pointerdown', (event) => {
      const resizeEl = event.target.closest('[data-resize]');
      const furnEl = event.target.closest('[data-furn]');
      const roomEl = event.target.closest('[data-room]');
      const point = toMeters(event);
      if (resizeEl) {
        const room = floor().rooms.find((r) => r.id === resizeEl.dataset.resize);
        if (!room) return;
        drag = { kind: 'resize', room, start: point, orig: { ...room } };
      } else if (furnEl) {
        const piece = floor().furniture.find((x) => x.id === furnEl.dataset.furn);
        if (!piece) return;
        state.selectedFurnitureId = piece.id;
        renderFurnitureEditor(); renderPlan2D();
        drag = { kind: 'furn', piece, start: point, orig: { x: piece.x, y: piece.y }, moved: false };
        svg = els.plan2dScroll.querySelector('[data-plan-svg]');
      } else if (roomEl) {
        const room = floor().rooms.find((r) => r.id === roomEl.dataset.room);
        if (!room) return;
        if (state.selectedRoomId !== room.id) {
          state.selectedRoomId = room.id;
          renderRoomEditor(); renderFurniture(); renderPlan2D(); rebuildScene();
          svg = els.plan2dScroll.querySelector('[data-plan-svg]');
        }
        drag = { kind: 'room', room, start: point, orig: { x: room.x, y: room.y }, moved: false };
      } else {
        return;
      }
      event.preventDefault();
      const activeSvg = els.plan2dScroll.querySelector('[data-plan-svg]');
      activeSvg.setPointerCapture?.(event.pointerId);
      activeSvg.addEventListener('pointermove', onMove);
      activeSvg.addEventListener('pointerup', onUp, { once: true });
      activeSvg.addEventListener('pointercancel', onUp, { once: true });

      function onMove(ev) {
        if (!drag) return;
        const p = toMeters(ev);
        const dx = snap(p.x - drag.start.x), dy = snap(p.y - drag.start.y);
        if (drag.kind === 'room') {
          const room = drag.room;
          const tries = [
            { x: round2(drag.orig.x + dx), y: round2(drag.orig.y + dy) },
            { x: round2(drag.orig.x + dx), y: room.y },
            { x: room.x, y: round2(drag.orig.y + dy) },
          ];
          const ok = tries.find((t) => roomValid({ ...room, ...t }, room.id));
          if (ok && (ok.x !== room.x || ok.y !== room.y)) {
            room.x = ok.x; room.y = ok.y; drag.moved = true;
            renderPlan2D(); rebuildScene();
            showMeasure(`${room.name}: ${fmtDim(room.width)} × ${fmtDim(room.depth)} م — ${fmtDim(room.width * room.depth)} م²`);
          }
        } else if (drag.kind === 'resize') {
          const room = drag.room;
          const info = roomTypeInfo(room.type);
          const width = clamp(snap(drag.orig.width + dx), Number(info.min_w) || 1.5, footW - room.x);
          const depth = clamp(snap(drag.orig.depth + dy), Number(info.min_d) || 1.5, footD - room.y);
          const tries = [{ width, depth }, { width, depth: room.depth }, { width: room.width, depth }];
          const ok = tries.find((t) => roomValid({ ...room, ...t }, room.id));
          if (ok && (ok.width !== room.width || ok.depth !== room.depth)) {
            room.width = round2(ok.width); room.depth = round2(ok.depth); drag.moved = true;
            renderPlan2D(); rebuildScene();
            const atMin = room.width <= (Number(info.min_w) || 1.5) || room.depth <= (Number(info.min_d) || 1.5);
            showMeasure(`${room.name}: ${fmtDim(room.width)} × ${fmtDim(room.depth)} م — ${fmtDim(room.width * room.depth)} م²${atMin ? ' (أصغر مقاس مريح)' : ''}`);
          }
        } else if (drag.kind === 'furn') {
          const piece = drag.piece;
          const tries = [
            { x: round2(drag.orig.x + dx), y: round2(drag.orig.y + dy) },
            { x: round2(drag.orig.x + dx), y: piece.y },
            { x: piece.x, y: round2(drag.orig.y + dy) },
          ];
          const ok = tries.find((t) => furnValid({ ...piece, ...t }, piece.id));
          if (ok && (ok.x !== piece.x || ok.y !== piece.y)) {
            piece.x = ok.x; piece.y = ok.y; drag.moved = true;
            renderPlan2D(); rebuildScene();
            showMeasure(`${piece.label || 'قطعة'}: ${fmtDim(piece.width)} × ${fmtDim(piece.depth)} م`);
          }
        }
      }
      function onUp() {
        activeSvg.removeEventListener('pointermove', onMove);
        showMeasure('');
        if (drag?.moved) {
          renderRoomEditor(); renderFurniture();
          scheduleSave();
        }
        drag = null;
      }
    });
  }

  /* ---------- مشهد ثلاثي الأبعاد ---------- */
  let THREE = null, renderer = null, scene = null, camera = null, controls = null;
  let houseGroup = null, floorGroups = [], needsRender = true, sceneReady = false;
  let explodeProxy = { t: 0 }, buildProxy = { t: 1 };
  const matCache = new Map();
  let glassMat = null, sunLight = null, hemiLight = null, nightLight = null;

  const designColors = () => ({
    interior: design.interior_wall_color || '#F3EAD8',
    exterior: design.exterior_wall_color || '#E9DFC9',
    floor: design.floor_color || ({ wood: '#C8A87E', marble: '#EDE8DC', ceramic: '#DCD2BE', parquet: '#C8A87E' })[design.floor_material] || '#D8C3A0',
    accent: design.accent_color || '#C99B52',
  });
  function mat(color, opts = {}) {
    const key = `${color}|${opts.rough ?? 0.9}|${opts.emissive || ''}`;
    if (!matCache.has(key)) {
      matCache.set(key, new THREE.MeshStandardMaterial({
        color, roughness: opts.rough ?? 0.9, metalness: 0.02,
        ...(opts.emissive ? { emissive: opts.emissive, emissiveIntensity: 0 } : {}),
      }));
    }
    return matCache.get(key);
  }
  function box(w, h, d, material, x = 0, y = 0, z = 0, cast = true) {
    const mesh = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), material);
    mesh.position.set(x, y, z);
    mesh.castShadow = cast;
    mesh.receiveShadow = true;
    return mesh;
  }
  function cyl(rTop, rBottom, h, material, x = 0, y = 0, z = 0) {
    const mesh = new THREE.Mesh(new THREE.CylinderGeometry(rTop, rBottom, h, 20), material);
    mesh.position.set(x, y, z);
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    return mesh;
  }

  const WOOD = '#A97C50', WOOD_DARK = '#7C5A38', FABRIC = '#E8DFC9', GREEN_FABRIC = '#31594A', WHITE = '#FBF8F1';
  function buildFurnitureMesh(item) {
    const kind = furnitureIconName(item);
    const w = Number(item.width) || 1, d = Number(item.depth) || 1;
    const g = new THREE.Group();
    const add = (mesh) => g.add(mesh);
    switch (kind) {
      case 'sofa': {
        add(box(w, 0.42, d, mat(GREEN_FABRIC), 0, 0.32, 0));
        add(box(w, 0.55, 0.22, mat(GREEN_FABRIC), 0, 0.72, -d / 2 + 0.11));
        add(box(0.22, 0.3, d, mat(GREEN_FABRIC), -w / 2 + 0.11, 0.62, 0));
        add(box(0.22, 0.3, d, mat(GREEN_FABRIC), w / 2 - 0.11, 0.62, 0));
        const cushions = Math.max(1, Math.round(w / 0.75));
        for (let i = 0; i < cushions; i++) {
          const cx = cushions === 1 ? 0 : -w / 2 + (w / cushions) * (i + 0.5);
          add(box(w / cushions - 0.08, 0.14, d - 0.34, mat(FABRIC), cx, 0.58, 0.05));
        }
        add(box(0.34, 0.34, 0.12, mat('#C99B52'), -w / 2 + 0.42, 0.72, -d / 2 + 0.3));
        break;
      }
      case 'bed': {
        add(box(w, 0.32, d, mat(WOOD), 0, 0.22, 0));
        add(box(w, 0.85, 0.1, mat(WOOD_DARK), 0, 0.55, -d / 2 + 0.05));
        add(box(w - 0.12, 0.2, d - 0.14, mat(WHITE), 0, 0.47, 0.02));
        add(box(w - 0.12, 0.09, d * 0.58, mat('#7FA98C'), 0, 0.58, d * 0.18));
        add(box(w * 0.36, 0.13, 0.42, mat(WHITE), -w * 0.22, 0.6, -d / 2 + 0.36));
        if (w > 1.2) add(box(w * 0.36, 0.13, 0.42, mat(WHITE), w * 0.22, 0.6, -d / 2 + 0.36));
        break;
      }
      case 'chair': {
        add(box(w, 0.08, d, mat(WOOD), 0, 0.46, 0));
        add(box(w, 0.55, 0.07, mat(WOOD), 0, 0.78, -d / 2 + 0.04));
        [[-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(([sx, sz]) =>
          add(box(0.06, 0.46, 0.06, mat(WOOD_DARK), sx * (w / 2 - 0.06), 0.23, sz * (d / 2 - 0.06))));
        break;
      }
      case 'table': case 'dining': case 'desk': {
        add(box(w, 0.07, d, mat(WOOD), 0, 0.74, 0));
        [[-1, -1], [1, -1], [-1, 1], [1, 1]].forEach(([sx, sz]) =>
          add(box(0.08, 0.72, 0.08, mat(WOOD_DARK), sx * (w / 2 - 0.09), 0.37, sz * (d / 2 - 0.09))));
        if (kind === 'desk') add(box(w * 0.34, 0.5, d - 0.12, mat(WOOD_DARK), w / 2 - w * 0.2, 0.42, 0));
        if (kind === 'dining') add(cyl(0.16, 0.2, 0.1, mat('#C99B52'), 0, 0.83, 0));
        break;
      }
      case 'wardrobe': case 'shelf': {
        add(box(w, 2.05, d, mat(WOOD), 0, 1.03, 0));
        add(box(0.04, 1.85, 0.03, mat(WOOD_DARK), 0, 1.03, d / 2 + 0.01));
        add(box(0.05, 0.3, 0.05, mat('#C99B52'), -0.09, 1.05, d / 2 + 0.04));
        add(box(0.05, 0.3, 0.05, mat('#C99B52'), 0.09, 1.05, d / 2 + 0.04));
        if (kind === 'shelf') for (let i = 0; i < 3; i++)
          add(box(w - 0.15, 0.05, 0.04, mat(FABRIC), 0, 0.55 + i * 0.5, d / 2 + 0.02));
        break;
      }
      case 'tv': {
        add(box(w, 0.42, d, mat(WOOD_DARK), 0, 0.24, 0));
        add(box(w * 0.86, 0.62, 0.05, mat('#1E2A26', { rough: 0.35, emissive: '#2E4A3E' }), 0, 0.95, -d / 2 + 0.1));
        break;
      }
      case 'fridge': {
        add(box(w, 1.85, d, mat('#E4E7E2', { rough: 0.45 }), 0, 0.93, 0));
        add(box(w - 0.06, 0.03, 0.02, mat('#B9BFB8'), 0, 1.32, d / 2 + 0.01));
        add(box(0.04, 0.4, 0.04, mat('#9AA39B'), w / 2 - 0.1, 1.05, d / 2 + 0.03));
        break;
      }
      case 'counter': case 'stove': case 'sink': {
        add(box(w, 0.88, d, mat('#EFE7D6'), 0, 0.44, 0));
        add(box(w + 0.04, 0.06, d + 0.04, mat('#8A7A5E', { rough: 0.5 }), 0, 0.91, 0));
        if (kind === 'stove') {
          [[-0.25, -0.25], [0.25, -0.25], [-0.25, 0.25], [0.25, 0.25]].forEach(([ox, oz]) =>
            add(cyl(0.11, 0.11, 0.025, mat('#2A2E2B'), ox * w, 0.95, oz * d)));
          add(box(w * 0.7, 0.42, 0.03, mat('#2A2E2B', { rough: 0.4 }), 0, 0.42, d / 2 + 0.01));
        }
        if (kind === 'sink') {
          add(box(w * 0.55, 0.05, d * 0.6, mat('#B9C2BC', { rough: 0.35 }), 0, 0.93, 0));
          add(cyl(0.03, 0.03, 0.3, mat('#9AA39B', { rough: 0.35 }), 0, 1.08, -d / 2 + 0.12));
        }
        break;
      }
      case 'toilet': {
        add(box(w * 0.75, 0.55, 0.18, mat(WHITE, { rough: 0.4 }), 0, 0.62, -d / 2 + 0.09));
        add(cyl(w * 0.36, w * 0.28, 0.42, mat(WHITE, { rough: 0.4 }), 0, 0.24, d * 0.08));
        add(cyl(w * 0.4, w * 0.4, 0.06, mat('#E9E2D2'), 0, 0.48, d * 0.08));
        break;
      }
      case 'shower': {
        add(box(w, 0.08, d, mat('#DDEBEA', { rough: 0.4 }), 0, 0.04, 0));
        const glass = box(w, 1.9, 0.04, mat('#BFD4C6', { rough: 0.2 }), 0, 1.0, d / 2 - 0.02, false);
        glass.material = glass.material.clone(); glass.material.transparent = true; glass.material.opacity = 0.45;
        add(glass);
        add(cyl(0.14, 0.14, 0.04, mat('#9AA39B'), 0, 2.0, -d / 2 + 0.25));
        break;
      }
      case 'rug': {
        add(box(w, 0.025, d, mat('#D9C29A'), 0, 0.015, 0, false));
        add(box(w - 0.3, 0.03, d - 0.3, mat('#C8A87E'), 0, 0.018, 0, false));
        break;
      }
      case 'plant': {
        add(cyl(0.2, 0.15, 0.34, mat('#B4764A'), 0, 0.17, 0));
        const leaf = new THREE.Mesh(new THREE.SphereGeometry(0.34, 14, 12), mat('#4E7D5F'));
        leaf.position.y = 0.72; leaf.castShadow = true; add(leaf);
        const leaf2 = new THREE.Mesh(new THREE.SphereGeometry(0.24, 12, 10), mat('#7FA98C'));
        leaf2.position.set(0.18, 0.95, 0.1); leaf2.castShadow = true; add(leaf2);
        break;
      }
      case 'washer': {
        add(box(w, 0.88, d, mat(WHITE, { rough: 0.45 }), 0, 0.44, 0));
        const door = cyl(0.26, 0.26, 0.04, mat('#31594A', { rough: 0.3 }), 0, 0.46, d / 2 + 0.01);
        door.rotation.x = Math.PI / 2; add(door);
        break;
      }
      case 'lamp': {
        add(cyl(0.16, 0.2, 0.05, mat('#8A6420'), 0, 0.03, 0));
        add(cyl(0.025, 0.025, 1.35, mat('#8A6420'), 0, 0.72, 0));
        add(cyl(0.17, 0.24, 0.3, mat('#F3E3BC', { emissive: '#E8B45A' }), 0, 1.52, 0));
        break;
      }
      default: {
        add(box(w, 0.6, d, mat(FABRIC), 0, 0.3, 0));
        add(box(w, 0.08, d, mat(WOOD), 0, 0.64, 0));
      }
    }
    return g;
  }

  function roomLabelSprite(text) {
    const canvas = document.createElement('canvas');
    canvas.width = 256; canvas.height = 72;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = 'rgba(24,61,50,0.88)';
    ctx.beginPath(); if (ctx.roundRect) ctx.roundRect(6, 10, 244, 52, 16); else ctx.rect(6, 10, 244, 52); ctx.fill();
    ctx.fillStyle = '#FBF6EA';
    ctx.font = '700 30px "IBM Plex Sans Arabic", sans-serif';
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText(text, 128, 38, 230);
    const texture = new THREE.CanvasTexture(canvas);
    texture.colorSpace = THREE.SRGBColorSpace;
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: texture, transparent: true, depthTest: false }));
    sprite.scale.set(1.7, 0.48, 1);
    sprite.renderOrder = 10;
    return sprite;
  }

  const toX = (x) => x - footW / 2;
  const toZ = (y) => y - footD / 2;

  function buildLand(colors) {
    const g = new THREE.Group();
    const landW = Math.max(Number(project.land_width) || footW + 4, footW + 3);
    const landD = Math.max(Number(project.land_length) || footD + 4, footD + 3);
    const ground = box(landW, 0.18, landD, mat('#8FB598'), 0, -0.1, 0, false);
    ground.receiveShadow = true;
    g.add(ground);
    g.add(box(landW + 0.5, 0.1, landD + 0.5, mat('#7FA98C'), 0, -0.22, 0, false));
    // ممر حجري نحو المدخل
    g.add(box(1.4, 0.05, Math.max(1, (landD - footD) / 2), mat('#E4DCC8'), toX(footW * 0.3), 0.01, footD / 2 + (landD - footD) / 4, false));
    // أشجار وسياج خفيف
    const treeAt = (x, z, s) => {
      const t = new THREE.Group();
      t.add(cyl(0.09 * s, 0.12 * s, 0.9 * s, mat(WOOD_DARK), 0, 0.45 * s, 0));
      const crown = new THREE.Mesh(new THREE.SphereGeometry(0.62 * s, 16, 12), mat('#4E7D5F'));
      crown.position.y = 1.35 * s; crown.castShadow = true; t.add(crown);
      const crown2 = new THREE.Mesh(new THREE.SphereGeometry(0.42 * s, 14, 10), mat('#7FA98C'));
      crown2.position.set(0.35 * s, 1.7 * s, 0.15 * s); crown2.castShadow = true; t.add(crown2);
      t.position.set(x, 0, z);
      return t;
    };
    g.add(treeAt(-landW / 2 + 1.1, -landD / 2 + 1.2, 1.15));
    g.add(treeAt(landW / 2 - 1.0, -landD / 2 + 1.4, 0.95));
    g.add(treeAt(landW / 2 - 1.2, landD / 2 - 1.1, 1.05));
    g.add(treeAt(-landW / 2 + 1.0, landD / 2 - 1.3, 0.85));
    return g;
  }

  function wallSegment(x1, y1, x2, y2, height, material, thickness = 0.14) {
    const length = Math.hypot(x2 - x1, y2 - y1);
    if (length < 0.05) return null;
    const mesh = box(length, height, thickness, material,
      toX((x1 + x2) / 2), height / 2, toZ((y1 + y2) / 2));
    mesh.rotation.y = -Math.atan2(y2 - y1, x2 - x1);
    return mesh;
  }

  function buildFloor(f, index, colors) {
    const isCurrent = index === state.floorIndex;
    const group = new THREE.Group();
    group.position.y = Number(f.elevation) || index * 3.2;
    const slabG = new THREE.Group(), wallsG = new THREE.Group(), furnG = new THREE.Group();
    group.add(slabG, wallsG, furnG);
    group.userData = { slabG, wallsG, furnG, index };

    // البلاطة + أرضيات الغرف
    slabG.add(box(footW + 0.24, 0.22, footD + 0.24, mat('#E9DFC9'), 0, -0.11, 0));
    slabG.add(box(footW, 0.06, footD, mat(colors.floor, { rough: 0.65 }), 0, 0.03, 0, false));
    if (isCurrent) {
      f.rooms.forEach((r) => {
        const tint = box(r.width - 0.06, 0.025, r.depth - 0.06, mat(ROOM_TINTS[r.type] || '#F1EDE2', { rough: 0.8 }),
          toX(r.x + r.width / 2), 0.075, toZ(r.y + r.depth / 2), false);
        slabG.add(tint);
        if (r.id === state.selectedRoomId) {
          const frame = new THREE.LineSegments(
            new THREE.EdgesGeometry(new THREE.BoxGeometry(r.width, 0.06, r.depth)),
            new THREE.LineBasicMaterial({ color: '#C99B52' }));
          frame.position.set(toX(r.x + r.width / 2), 0.1, toZ(r.y + r.depth / 2));
          slabG.add(frame);
        }
        const label = roomLabelSprite(r.name);
        label.position.set(toX(r.x + r.width / 2), 0.42, toZ(r.y + r.depth / 2));
        slabG.add(label);
      });
    }

    const height = Number(f.height) || 3.2;
    const lowH = height * 0.34, innerH = 1.12;
    if (!isCurrent && index > state.floorIndex && !state.exploded) {
      // الأدوار فوق الحالي لا تحجب المقطوع المفروش: بلاطة شبحية فقط
      // حتى يرى العميل الدور الذي يبنيه الآن، ويظهر العلوي عند اختياره
      // أو عند «فكّك البناء».
      slabG.children.forEach((mesh) => {
        if (mesh.material) { mesh.material = mesh.material.clone(); mesh.material.transparent = true; mesh.material.opacity = 0.16; }
        mesh.castShadow = false;
      });
      return group;
    }
    if (!isCurrent) {
      // هيكل خارجي هادئ للأدوار غير الحالية
      const shell = mat(colors.exterior);
      [[0, 0, footW, 0], [footW, 0, footW, footD], [footW, footD, 0, footD], [0, footD, 0, 0]]
        .forEach(([x1, y1, x2, y2]) => {
          const w = wallSegment(x1, y1, x2, y2, height, shell, 0.18);
          if (w) wallsG.add(w);
        });
      // نوافذ خارجية بسيطة
      const winCount = Math.max(2, Math.round(footW / 3));
      for (let i = 0; i < winCount; i++) {
        const wx = (footW / (winCount + 1)) * (i + 1);
        wallsG.add(box(1.0, 1.2, 0.06, glassMat, toX(wx), 1.7, toZ(footD) + 0.08, false));
        wallsG.add(box(1.0, 1.2, 0.06, glassMat, toX(wx), 1.7, toZ(0) - 0.08, false));
      }
      return group;
    }

    // جدران مشتقة من مستطيلات الغرف: خلفية كاملة، أمامية منخفضة بحافة ذهبية، داخلية منخفضة
    const seen = new Set();
    const addWall = (x1, y1, x2, y2, h, material, cap) => {
      const key = [x1, y1, x2, y2].map((v) => round2(v)).join(',');
      const rev = [x2, y2, x1, y1].map((v) => round2(v)).join(',');
      if (seen.has(key) || seen.has(rev)) return;
      seen.add(key);
      const w = wallSegment(x1, y1, x2, y2, h, material);
      if (w) wallsG.add(w);
      if (cap && w) {
        const length = Math.hypot(x2 - x1, y2 - y1);
        const capMesh = box(length, 0.07, 0.2, mat(colors.accent, { rough: 0.5 }),
          toX((x1 + x2) / 2), h + 0.035, toZ((y1 + y2) / 2));
        capMesh.rotation.y = -Math.atan2(y2 - y1, x2 - x1);
        wallsG.add(capMesh);
      }
    };
    f.rooms.forEach((r) => {
      const x1 = r.x, y1 = r.y, x2 = r.x + r.width, y2 = r.y + r.depth;
      const edges = [
        { seg: [x1, y1, x2, y1], side: 'back' },   // شمالي (بعيد عن الكاميرا)
        { seg: [x2, y1, x2, y2], side: 'front' },  // شرقي
        { seg: [x2, y2, x1, y2], side: 'front' },  // جنوبي (أمامي)
        { seg: [x1, y2, x1, y1], side: 'back' },   // غربي
      ];
      edges.forEach(({ seg, side }) => {
        const [ax, ay, bx, by] = seg;
        const onBoundary = (Math.abs(ay) < 0.02 && Math.abs(by) < 0.02) ||
          (Math.abs(ay - footD) < 0.02 && Math.abs(by - footD) < 0.02) ||
          (Math.abs(ax) < 0.02 && Math.abs(bx) < 0.02) ||
          (Math.abs(ax - footW) < 0.02 && Math.abs(bx - footW) < 0.02);
        if (onBoundary && side === 'back') addWall(ax, ay, bx, by, height, mat(colors.exterior), false);
        else if (onBoundary) addWall(ax, ay, bx, by, lowH, mat(colors.exterior), true);
        else addWall(ax, ay, bx, by, innerH, mat(colors.interior), true);
      });
    });
    // محيط البصمة إن وُجدت فراغات بلا غرف
    [[0, 0, footW, 0, height], [0, 0, 0, footD, height], [footW, 0, footW, footD, lowH], [0, footD, footW, footD, lowH]]
      .forEach(([x1, y1, x2, y2, h]) => addWall(x1, y1, x2, y2, h, mat(colors.exterior), h === lowH));

    // فتحات: من بيانات walls إن وُجدت، وإلا نوافذ مقترحة على الجدران الخلفية + باب مدخل
    const openings = [];
    (f.walls || []).forEach((wall) => {
      const start = wall.start || { x: wall.x1, y: wall.y1 };
      const end = wall.end || { x: wall.x2, y: wall.y2 };
      (wall.openings || []).forEach((o) => openings.push({ start, end, ...o }));
    });
    if (openings.length) {
      openings.forEach((o) => {
        const sx = Number(o.start.x), sy = Number(o.start.y), ex = Number(o.end.x), ey = Number(o.end.y);
        if ([sx, sy, ex, ey].some(Number.isNaN)) return;
        const len = Math.hypot(ex - sx, ey - sy) || 1;
        const t = clamp((Number(o.offset) || len / 2) / len, 0, 1);
        const cx = sx + (ex - sx) * t, cy = sy + (ey - sy) * t;
        const isDoor = o.type === 'door';
        const ow = Number(o.width) || (isDoor ? 0.95 : 1.2);
        const oh = Number(o.height) || (isDoor ? 2.1 : 1.25);
        const sill = isDoor ? 0 : (Number(o.sill ?? o.sill_height) || 0.9);
        const panel = box(ow, oh, 0.07,
          isDoor ? mat(WOOD_DARK) : glassMat, toX(cx), sill + oh / 2, toZ(cy), false);
        panel.rotation.y = -Math.atan2(ey - sy, ex - sx);
        wallsG.add(panel);
        if (!isDoor) {
          const frame = box(ow + 0.12, 0.08, 0.1, mat(colors.accent), toX(cx), sill + oh + 0.04, toZ(cy), false);
          frame.rotation.y = panel.rotation.y;
          wallsG.add(frame);
        }
      });
    } else {
      f.rooms.forEach((r) => {
        if (Math.abs(r.y) < 0.02 && r.width >= 2.2 && !['bathroom', 'storage', 'stairs'].includes(r.type)) {
          wallsG.add(box(Math.min(1.5, r.width * 0.45), 1.3, 0.07, glassMat,
            toX(r.x + r.width / 2), 1.75, toZ(0) - 0.02, false));
          wallsG.add(box(Math.min(1.5, r.width * 0.45) + 0.14, 0.09, 0.11, mat(colors.accent),
            toX(r.x + r.width / 2), 2.45, toZ(0) - 0.02, false));
        }
        if (Math.abs(r.x) < 0.02 && r.depth >= 2.2 && ['bedroom', 'living', 'majlis'].includes(r.type)) {
          const win = box(1.3, 1.3, 0.07, glassMat, toX(0) - 0.02, 1.75, toZ(r.y + r.depth / 2), false);
          win.rotation.y = Math.PI / 2;
          wallsG.add(win);
        }
      });
      const entrance = f.rooms.find((r) => ['majlis', 'living'].includes(r.type) && Math.abs(r.y + r.depth - footD) < 0.02)
        || f.rooms.find((r) => Math.abs(r.y + r.depth - footD) < 0.02);
      if (entrance) {
        wallsG.add(box(1.05, lowH + 0.55, 0.09, mat(WOOD_DARK),
          toX(entrance.x + entrance.width / 2), (lowH + 0.55) / 2, toZ(footD) + 0.03, false));
      }
    }

    // الأثاث
    f.furniture.forEach((item) => {
      const mesh = buildFurnitureMesh(item);
      const dims = furnDims(item);
      mesh.position.set(toX(item.x + dims.width / 2), 0.09, toZ(item.y + dims.depth / 2));
      mesh.rotation.y = -((Number(item.rotation) || 0) * Math.PI) / 180;
      mesh.userData.baseY = 0.09;
      if (item.id === state.selectedFurnitureId) {
        const frame = new THREE.LineSegments(
          new THREE.EdgesGeometry(new THREE.BoxGeometry(dims.width + 0.12, 0.5, dims.depth + 0.12)),
          new THREE.LineBasicMaterial({ color: '#C99B52' }));
        frame.position.y = 0.28;
        mesh.add(frame);
      }
      furnG.add(mesh);
    });
    return group;
  }

  function applyTransforms() {
    floorGroups.forEach((group) => {
      const i = group.userData.index;
      const base = Number(plan.floors[i].elevation) || i * 3.2;
      group.position.y = base + explodeProxy.t * i * 2.6;
      const { slabG, wallsG, furnG } = group.userData;
      slabG.position.y = 0;
      wallsG.position.y = explodeProxy.t * 1.05;
      furnG.position.y = explodeProxy.t * 2.1;
      if (i === state.floorIndex) {
        const t = buildProxy.t;
        slabG.position.y = (1 - t) * 0.9;
        wallsG.scale.y = Math.max(0.04, t);
        furnG.position.y += (1 - t) * 1.5;
      } else {
        wallsG.scale.y = 1;
      }
    });
    needsRender = true;
  }

  function disposeGroup(group) {
    group.traverse((obj) => {
      if (obj.geometry) obj.geometry.dispose();
      if (obj.material && obj.material.map) { obj.material.map.dispose(); obj.material.dispose(); }
      else if (obj.material && obj.isLineSegments) obj.material.dispose();
    });
  }

  function rebuildScene(animateBuild = false) {
    if (!sceneReady) return;
    const colors = designColors();
    if (houseGroup) {
      scene.remove(houseGroup);
      disposeGroup(houseGroup);
    }
    houseGroup = new THREE.Group();
    houseGroup.add(buildLand(colors));
    floorGroups = plan.floors.map((f, i) => buildFloor(f, i, colors));
    floorGroups.forEach((g) => houseGroup.add(g));
    scene.add(houseGroup);
    if (animateBuild && !reducedMotion && window.gsap) {
      buildProxy.t = 0;
      window.gsap.to(buildProxy, {
        t: 1, duration: 1.5, ease: 'power2.out',
        onUpdate: applyTransforms,
        onComplete: applyTransforms,
      });
    } else {
      buildProxy.t = 1;
    }
    applyTransforms();
    needsRender = true;
  }

  function defaultCameraPos() {
    const span = Math.max(footW, footD);
    return new THREE.Vector3(span * 0.95, span * 0.85, span * 1.05);
  }
  function resetView(animate = true) {
    if (!camera || !controls) return;
    const pos = defaultCameraPos();
    const target = new THREE.Vector3(0, 0.7 + state.floorIndex * 1.4, 0);
    if (animate && !reducedMotion && window.gsap) {
      window.gsap.to(camera.position, { x: pos.x, y: pos.y, z: pos.z, duration: 0.9, ease: 'power2.inOut', onUpdate: () => { needsRender = true; } });
      window.gsap.to(controls.target, { x: target.x, y: target.y, z: target.z, duration: 0.9, ease: 'power2.inOut', onUpdate: () => { needsRender = true; } });
    } else {
      camera.position.copy(pos);
      controls.target.copy(target);
    }
    controls.update();
    needsRender = true;
  }

  async function initScene() {
    try {
      THREE = await import('three');
      const { OrbitControls } = await import('three/addons/OrbitControls.js');
      renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
      renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));
      renderer.shadowMap.enabled = true;
      renderer.shadowMap.type = THREE.PCFSoftShadowMap;
      renderer.outputColorSpace = THREE.SRGBColorSpace;
      renderer.toneMapping = THREE.ACESFilmicToneMapping;
      renderer.toneMappingExposure = 1.06;
      els.canvas.appendChild(renderer.domElement);

      scene = new THREE.Scene();
      scene.background = new THREE.Color('#F3EFE2');
      scene.fog = new THREE.Fog('#F3EFE2', 55, 120);
      camera = new THREE.PerspectiveCamera(42, 1, 0.1, 300);
      camera.position.copy(defaultCameraPos());

      hemiLight = new THREE.HemisphereLight('#FFF4DE', '#8FA98F', 0.95);
      scene.add(hemiLight);
      sunLight = new THREE.DirectionalLight('#FFE3B3', 2.1);
      sunLight.position.set(18, 26, 12);
      sunLight.castShadow = true;
      sunLight.shadow.mapSize.set(1024, 1024);
      const span = Math.max(footW, footD) * 1.1;
      Object.assign(sunLight.shadow.camera, { left: -span, right: span, top: span, bottom: -span, far: 80 });
      sunLight.shadow.bias = -0.0004;
      scene.add(sunLight);
      nightLight = new THREE.PointLight('#FFC978', 0, 30, 1.6);
      nightLight.position.set(0, 2.6, 0);
      scene.add(nightLight);

      glassMat = new THREE.MeshStandardMaterial({
        color: '#BFD4C6', roughness: 0.18, metalness: 0.05,
        emissive: '#FFB85C', emissiveIntensity: 0,
      });

      controls = new OrbitControls(camera, renderer.domElement);
      controls.enableDamping = true;
      controls.dampingFactor = 0.08;
      controls.enablePan = false;
      controls.minDistance = Math.max(footW, footD) * 0.55;
      controls.maxDistance = Math.max(footW, footD) * 3.2;
      controls.minPolarAngle = 0.18;
      controls.maxPolarAngle = 1.32;
      controls.target.set(0, 0.7, 0);
      controls.addEventListener('change', () => { needsRender = true; });

      const resize = () => {
        const w = els.canvas.clientWidth || 1, h = els.canvas.clientHeight || 1;
        renderer.setSize(w, h);
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        needsRender = true;
      };
      new ResizeObserver(resize).observe(els.canvas);
      resize();

      sceneReady = true;
      rebuildScene(true);
      resetView(false);

      // رسم عند الطلب فقط
      const loop = () => {
        if (controls.enableDamping) controls.update();
        if (needsRender) {
          renderer.render(scene, camera);
          needsRender = false;
        }
        requestAnimationFrame(loop);
      };
      requestAnimationFrame(loop);
    } catch (error) {
      console.warn('Builder 3D unavailable, falling back to 2D', error);
      setView('2d');
      toast('تعذّر تشغيل العرض ثلاثي الأبعاد على هذا الجهاز — المخطط 2D يعمل بكامل الأدوات.');
    }
  }

  /* ---------- أدوات العرض ---------- */
  function setView(view) {
    state.view = view;
    const is2d = view === '2d';
    els.plan2d.hidden = !is2d;
    els.canvas.style.visibility = is2d ? 'hidden' : 'visible';
    const btn = $('[data-view-toggle]');
    if (btn) btn.setAttribute('aria-pressed', String(is2d));
    const label = $('[data-view-toggle-label]');
    if (label) label.textContent = is2d ? 'المنظور 3D' : 'المخطط 2D';
    if (is2d) renderPlan2D();
    needsRender = true;
  }
  $('[data-view-toggle]')?.addEventListener('click', () => setView(state.view === '2d' ? '3d' : '2d'));

  $('[data-explode]')?.addEventListener('click', (event) => {
    state.exploded = !state.exploded;
    event.currentTarget.setAttribute('aria-pressed', String(state.exploded));
    rebuildScene(false);
    const target = state.exploded ? 1 : 0;
    if (!reducedMotion && window.gsap) {
      window.gsap.to(explodeProxy, { t: target, duration: 1.1, ease: 'power2.inOut', onUpdate: applyTransforms });
    } else {
      explodeProxy.t = target;
      applyTransforms();
    }
    els.status.textContent = state.exploded
      ? 'الطبقات منفصلة: الأرضية، ثم الجدران، ثم الأثاث — هكذا يتكوّن سعر بيتك.'
      : '';
    if (state.view === '2d') setView('3d');
  });

  $('[data-night]')?.addEventListener('click', (event) => {
    state.night = !state.night;
    event.currentTarget.setAttribute('aria-pressed', String(state.night));
    const label = $('[data-night-label]');
    if (label) label.textContent = state.night ? 'نهار' : 'ليل';
    if (els.stage) els.stage.dataset.night = String(state.night);
    if (!sceneReady) return;
    const night = state.night;
    const tween = (obj, vars) => {
      if (!reducedMotion && window.gsap) window.gsap.to(obj, { ...vars, duration: 1.0, ease: 'power2.inOut', onUpdate: () => { needsRender = true; } });
      else Object.assign(obj, vars);
    };
    const bg = new THREE.Color(night ? '#102B23' : '#F3EFE2');
    tween(scene.background, { r: bg.r, g: bg.g, b: bg.b });
    tween(scene.fog.color, { r: bg.r, g: bg.g, b: bg.b });
    tween(hemiLight, { intensity: night ? 0.32 : 0.95 });
    tween(sunLight, { intensity: night ? 0.35 : 2.1 });
    tween(nightLight, { intensity: night ? 55 : 0 });
    if (glassMat) tween(glassMat, { emissiveIntensity: night ? 1.5 : 0 });
    matCache.forEach((m) => {
      if (m.emissive && m !== glassMat) tween(m, { emissiveIntensity: night ? 0.85 : 0 });
    });
    needsRender = true;
  });

  $('[data-reset-view]')?.addEventListener('click', () => {
    if (state.view === '2d') setView('3d');
    resetView(true);
  });

  /* ---------- التشطيب وتحديث الأسعار ---------- */
  $$('[data-finish-level]').forEach((btn) => btn.addEventListener('click', async () => {
    const level = btn.dataset.finishLevel;
    if (level === finishLevel) return;
    finishLevel = level;
    renderPriceDetail();
    try {
      const res = await post('/builder/finish', { finish_level: level });
      if (res.ok && res.price) applyPrice(res.price);
      else if (!res.ok) toast(res.message || 'تعذّر تغيير مستوى التشطيب.');
    } catch {
      toast('تعذّر تغيير مستوى التشطيب — تحقق من الاتصال.');
    }
  }));

  $('[data-update-prices]')?.addEventListener('click', async (event) => {
    const btn = event.currentTarget;
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    const original = btn.innerHTML;
    btn.innerHTML = 'جارٍ تحديث أسعار السوق…';
    try {
      const res = await post('/builder/prices/update', {});
      if (res.price) applyPrice(res.price);
      toast(res.message || (res.ok ? 'حُدّثت أسعار السوق.' : 'تعذّر التحديث — تبقى آخر أسعار موثقة.'));
    } catch {
      toast('تعذّر الاتصال بمصادر الأسعار — تبقى آخر أسعار موثقة بتاريخها.');
    } finally {
      btn.disabled = false;
      btn.removeAttribute('aria-busy');
      btn.innerHTML = original;
    }
  });

  /* ---------- إقلاع ---------- */
  renderFloorTabs();
  renderRoomTypes();
  renderRoomEditor();
  renderFurniture();
  renderPalettes();
  renderPriceDetail();
  applyPrice(price);
  renderPlan2D();
  setSaveState('saved', 'حُفظ ✓');
  initScene();
}

initWizard();
initBuilder();
