// BUNYAN cinematic tour — «شاهد منزلك الآن | Watch My Home».
//
// A GSAP timeline built from the real saved plan JSON + project land data
// + design customization, reusing the shared model builder from
// plan-3d.js. It runs live in the browser (not a video file): land ->
// walls/floors form -> doors/windows -> finishes/colors -> furniture ->
// exterior orbit -> room by room -> summary. Scenes are labelled on the
// timeline so chips/prev/next can seek; every state change (visibility,
// scale, color, camera) is a timeline tween/set, which keeps seeking
// consistent in both directions. prefers-reduced-motion compresses
// camera moves into calm near-jumps and disables the orbit sweep.
import * as THREE from 'three';
import {
  buildPlanModel, addEnvironment, createViewer, exteriorCameraPose, resolveDesign,
} from './plan-3d.js';

if (document.getElementById('plan-tour')) initTour();

function initTour() {
  const root = document.getElementById('plan-tour');
  const container = document.getElementById('plan-tour-canvas');
  const stage = document.getElementById('plan-tour-stage');
  const status = document.getElementById('plan-tour-status');
  const titleEl = document.getElementById('plan-tour-scene-title');
  const textEl = document.getElementById('plan-tour-scene-text');
  const kickerEl = document.getElementById('plan-tour-scene-kicker');
  const summaryEl = document.getElementById('plan-tour-summary');
  const summaryTitle = document.getElementById('plan-tour-summary-title');
  const summaryText = document.getElementById('plan-tour-summary-text');
  const chipsEl = document.getElementById('plan-tour-scenes');
  const progressFill = document.getElementById('plan-tour-progress-fill');
  const playBtn = document.getElementById('plan-tour-play');

  const plan = JSON.parse(document.getElementById('plan-tour-data').textContent);
  const meta = JSON.parse(document.getElementById('plan-tour-meta').textContent);
  const design = resolveDesign(window.BUNYAN_DESIGN || null);

  const landOpts = meta.landLength > 0 && meta.landWidth > 0
    ? { width: meta.landLength, depth: meta.landWidth, area: meta.landArea || null, source: 'project' }
    : null;

  const viewer = createViewer(container);
  const model = buildPlanModel(plan, design, { land: landOpts });
  viewer.scene.add(model.group);
  const environment = addEnvironment(viewer.scene, model.bounds);
  environment.grid.visible = false;

  const { stats, bounds, rooms, floorMeta } = model;
  const floorName = new Map(floorMeta.map((f) => [f.id, f.name]));
  const center = new THREE.Vector3(
    (bounds.minX + bounds.maxX) / 2, 0, (bounds.minY + bounds.maxY) / 2);
  const span = Math.max(bounds.width, bounds.depth, 6);

  let doorCount = 0;
  let windowCount = 0;
  for (const floor of plan.floors || []) {
    for (const wall of floor.walls || []) {
      for (const opening of wall.openings || []) {
        if (opening.type === 'door') doorCount += 1;
        else if (opening.type === 'window') windowCount += 1;
      }
    }
  }
  const roomsArea = rooms.reduce((sum, room) => sum + room.area, 0);
  const fmt = (n, digits = 1) => Number(n).toFixed(digits);

  const FLOOR_LABELS = {
    wood_light: 'خشب فاتح', wood_dark: 'خشب داكن', marble: 'رخام',
    tile: 'بلاط مزخرف', stone: 'حجر طبيعي',
  };
  const STYLE_LABELS = {
    classic: 'كلاسيكي', modern: 'عصري', minimal: 'بسيط', rustic: 'ريفي',
    luxury: 'فاخر', mediterranean: 'متوسطي', wood: 'خشبي', glass: 'زجاجي',
    standard: 'قياسي', grid: 'شبكي', panoramic: 'بانورامي',
  };
  const styleLabel = (value) => STYLE_LABELS[value] || value;

  // ---------------------------------------------------------- camera poses
  const pose = (position, target) => ({ position, target });
  const exterior = exteriorCameraPose(bounds, model.totalHeight, 0.72);
  const landPose = pose(
    new THREE.Vector3(center.x + span * 0.55, span * 1.15, center.z + span * 1.05),
    new THREE.Vector3(center.x, 0, center.z));
  const structurePose = pose(
    new THREE.Vector3(center.x - span * 0.95, span * 0.8, center.z + span * 1.05),
    new THREE.Vector3(center.x, model.totalHeight * 0.32, center.z));
  const openingsPose = pose(
    new THREE.Vector3(center.x + span * 0.85, Math.max(2.2, model.totalHeight * 0.55), center.z + span * 0.95),
    new THREE.Vector3(center.x, model.totalHeight * 0.4, center.z));
  const finishesPose = pose(
    new THREE.Vector3(center.x - span * 0.7, Math.max(2.6, model.totalHeight * 0.7), center.z + span * 0.9),
    new THREE.Vector3(center.x, model.totalHeight * 0.38, center.z));
  const furniturePose = pose(
    new THREE.Vector3(center.x + span * 0.35, span * 1.05, center.z + span * 0.75),
    new THREE.Vector3(center.x, 0.4, center.z));
  const finalPose = exteriorCameraPose(bounds, model.totalHeight, -0.55);

  function roomPose(room) {
    const eye = room.elevation + 1.6;
    const insetX = Math.max(0.45, room.width * 0.16);
    const insetZ = Math.max(0.45, room.depth * 0.16);
    return pose(
      new THREE.Vector3(
        room.center[0] - room.width / 2 + insetX, eye,
        room.center[1] - room.depth / 2 + insetZ),
      new THREE.Vector3(
        room.center[0] + room.width / 2 - insetX * 0.4, eye - 0.18,
        room.center[1] + room.depth / 2 - insetZ * 0.4));
  }

  // ------------------------------------------------------------- scene list
  const tourRooms = [...rooms].sort((a, b) => b.area - a.area).slice(0, 10)
    .sort((a, b) => (a.elevation - b.elevation) || (b.area - a.area));
  const landText = model.land.source === 'project'
    ? `أرض المشروع ${fmt(meta.landLength, 2)} × ${fmt(meta.landWidth, 2)} م — مساحة ${fmt(model.land.area)} م²`
      + (meta.location ? ` في ${meta.location}` : '')
      + `. بصمة المخطط ${fmt(bounds.width, 2)} × ${fmt(bounds.depth, 2)} م.`
    : `لم تُدخل أبعاد أرض المشروع بعد، لذا تظهر حدود بصمة المخطط نفسه: `
      + `${fmt(bounds.width, 2)} × ${fmt(bounds.depth, 2)} م (${fmt(bounds.width * bounds.depth)} م²).`;

  const scenes = [
    {
      id: 'land', chip: 'الأرض', title: 'الأرض وحدودها', text: landText,
      duration: 4.2, pose: landPose,
    },
    {
      id: 'structure', chip: 'الجدران والطوابق', title: 'تشكّل الجدران والطوابق',
      text: stats.walls === 0
        ? 'المخطط فارغ بعد — ارسم الجدران والغرف في محرر 2D واحفظ لتظهر هنا.'
        : `${stats.floors} طابق · ${stats.walls} جداراً بارتفاع إجمالي ${fmt(model.totalHeight, 2)} م، `
          + 'ترتفع من بلاطة الأرضية كما رسمتها تماماً.',
      duration: 5.2, pose: structurePose,
    },
    {
      id: 'openings', chip: 'الأبواب والنوافذ', title: 'الأبواب والنوافذ',
      text: `${doorCount} باباً و${windowCount} نافذة في مواقعها وأبعادها من المخطط، `
        + `بأسلوب أبواب ${styleLabel(design.door_style)} ونوافذ ${styleLabel(design.window_style)}.`,
      duration: 4.2, pose: openingsPose,
    },
    {
      id: 'finishes', chip: 'التشطيبات', title: 'التشطيبات والألوان',
      text: `جدران داخلية ${design.interior_wall_color} وخارجية ${design.exterior_wall_color}، `
        + `أرضيات ${FLOOR_LABELS[design.floor_material] || design.floor_material}، `
        + `تشطيب ${styleLabel(design.finish_style)} وأثاث ${styleLabel(design.furniture_style)}.`,
      duration: 4.4, pose: finishesPose,
    },
    {
      id: 'furniture', chip: 'الأثاث', title: 'الأثاث يأخذ مكانه',
      text: stats.furniture === 0
        ? 'لا أثاث في المخطط بعد — أضف الكنب والأسرة والطاولات من محرر 2D وستظهر هنا بمواضعها.'
        : `${stats.furniture} قطعة أثاث بمواضعها وأبعادها وتدويرها من المخطط، `
          + `بأسلوب ${styleLabel(design.furniture_style)}.`,
      duration: 4.4, pose: furniturePose,
    },
    {
      id: 'exterior', chip: 'من الخارج', title: 'المنزل من الخارج',
      text: `جولة حول المبنى كاملاً: ${stats.floors} طابق و${rooms.length} غرفة `
        + `بمساحة غرف إجمالية ${fmt(roomsArea)} م².`,
      duration: 6, pose: exterior, orbit: true,
    },
    ...tourRooms.map((room, index) => ({
      id: `room-${index}`,
      chip: room.name,
      title: room.name,
      text: `${floorName.get(room.floorId) || ''} · ${fmt(room.width, 2)} × ${fmt(room.depth, 2)} م `
        + `· المساحة ${fmt(room.area)} م². كاميرا بارتفاع عين 1.6 م داخل الغرفة.`,
      duration: 3.6,
      pose: roomPose(room),
      room,
    })),
    {
      id: 'summary', chip: 'الملخص', title: 'منزلك جاهز للتصور',
      text: `${meta.projectName} — ${rooms.length} غرفة، ${fmt(roomsArea)} م² مساحة غرف، `
        + `${stats.floors} طابق. عدّل المخطط أو التخصيص وأعد الجولة لترى النتيجة فوراً.`,
      duration: 5, pose: finalPose,
    },
  ];

  summaryTitle.textContent = meta.projectName || 'مشروعك';
  summaryText.textContent =
    `${meta.planName} · ${rooms.length} غرفة · مساحة الغرف ${fmt(roomsArea)} م² · `
    + `${stats.floors} طابق · بصمة ${fmt(bounds.width, 2)} × ${fmt(bounds.depth, 2)} م`
    + (model.land.source === 'project' ? ` · أرض ${fmt(model.land.area)} م²` : '')
    + (rooms.length > tourRooms.length ? ` · عُرضت أكبر ${tourRooms.length} غرف في الجولة` : '');
  summaryEl.hidden = false;

  // ------------------------------------------------- initial (scene 1) state
  const kindGroups = (kind) => [...model.floorGroups.values()].map(({ kinds }) => kinds[kind]);
  const floorRoots = [...model.floorGroups.entries()].map(([id, { root: floorRoot }]) => ({ id, root: floorRoot }));
  const openingGroups = kindGroups('openings').flatMap((g) => g.children);
  const furnitureItems = kindGroups('furniture').flatMap((g) => g.children);
  const roofGroups = kindGroups('roofs').flatMap((g) => g.children);
  const wallMeshes = model.meshesByKind.walls.map((mesh) => ({
    mesh, baseY: mesh.position.y, baseScaleY: 1,
    elevation: floorMeta.reduce((best, f) => (mesh.position.y >= f.elevation ? f.elevation : best), 0),
  }));

  const neutral = new THREE.Color(0xe6dfd0);
  const finishMaterials = [
    model.materials.wallInterior, model.materials.wallExterior,
    model.materials.roof, model.materials.doorPanel, model.materials.doorFrame,
    model.materials.windowFrame, model.materials.trim,
  ];
  const floorMaterials = [...new Set(model.meshesByKind.floors.map((mesh) => (
    Array.isArray(mesh.material) ? mesh.material[2] : mesh.material)))];
  const finishTargets = finishMaterials.map((material) => ({
    material, target: new THREE.Color(material.userData.designColor),
  }));

  function applyInitialState() {
    model.landGroup.visible = true;
    for (const kind of ['walls', 'floors', 'openings', 'roofs', 'furniture']) {
      model.setKindVisible(kind, false);
    }
    model.setFloorVisible('all');
    for (const { mesh, baseY, elevation } of wallMeshes) {
      mesh.scale.y = 0.02;
      mesh.position.y = elevation + (baseY - elevation) * 0.02;
    }
    for (const item of furnitureItems) item.position.y = item.userData.placed.center[1] + 0.55;
    for (const material of finishMaterials) material.color.copy(neutral);
    for (const material of floorMaterials) material.color.set(0xb9b2a4);
    summaryEl.style.opacity = '0';
    summaryEl.style.visibility = 'hidden';
    viewer.camera.position.copy(landPose.position);
    viewer.controls.target.copy(landPose.target);
    viewer.controls.update();
  }
  applyInitialState();
  viewer.start();

  if (!window.gsap) {
    status.textContent = 'تعذر تحميل مكتبة الحركة المحلية GSAP — يعرض النموذج ثابتاً بدلاً من الجولة.';
    model.setKindVisible('walls', true);
    model.setKindVisible('floors', true);
    model.setKindVisible('openings', true);
    model.setKindVisible('furniture', true);
    for (const { mesh, baseY } of wallMeshes) { mesh.scale.y = 1; mesh.position.y = baseY; }
    for (const { material, target } of finishTargets) material.color.copy(target);
    for (const material of floorMaterials) material.color.set(0xffffff);
    viewer.camera.position.copy(exterior.position);
    viewer.controls.target.copy(exterior.target);
    viewer.controls.update();
    return;
  }

  // ------------------------------------------------------------- timeline
  const gsap = window.gsap;
  const reduced = viewer.reducedMotion;
  const motionScale = reduced ? 0.12 : 1; // calm jumps instead of sweeps
  const cameraProxy = {
    px: landPose.position.x, py: landPose.position.y, pz: landPose.position.z,
    tx: landPose.target.x, ty: landPose.target.y, tz: landPose.target.z,
  };
  const applyCamera = () => {
    viewer.camera.position.set(cameraProxy.px, cameraProxy.py, cameraProxy.pz);
    viewer.controls.target.set(cameraProxy.tx, cameraProxy.ty, cameraProxy.tz);
    viewer.controls.update();
  };
  const poseVars = (p) => ({
    px: p.position.x, py: p.position.y, pz: p.position.z,
    tx: p.target.x, ty: p.target.y, tz: p.target.z,
  });

  const tl = gsap.timeline({
    paused: true,
    defaults: { ease: 'power2.inOut' },
    onUpdate: updateProgress,
    onComplete: () => setPlayLabel('ended'),
  });

  let previousPose = landPose;
  scenes.forEach((scene, index) => {
    const start = tl.duration();
    scene.start = start;
    tl.addLabel(scene.id, start);

    // visibility state at scene entry (seek-safe sets)
    if (scene.id === 'structure') {
      for (const g of [...kindGroups('floors'), ...kindGroups('walls')]) tl.set(g, { visible: true }, start);
    }
    if (scene.id === 'openings') for (const g of kindGroups('openings')) tl.set(g, { visible: true }, start);
    if (scene.id === 'furniture') for (const g of kindGroups('furniture')) tl.set(g, { visible: true }, start);
    if (scene.id === 'exterior') for (const g of kindGroups('roofs')) tl.set(g, { visible: true }, start);
    if (scene.room) {
      if (index === scenes.findIndex((s) => s.room)) {
        for (const g of kindGroups('roofs')) tl.set(g, { visible: false }, start);
      }
      for (const { id, root: floorRoot } of floorRoots) {
        tl.set(floorRoot, { visible: id === scene.room.floorId }, start);
      }
    }
    if (scene.id === 'summary') {
      for (const { root: floorRoot } of floorRoots) tl.set(floorRoot, { visible: true }, start);
      for (const g of kindGroups('roofs')) tl.set(g, { visible: true }, start);
      tl.to(summaryEl, { autoAlpha: 1, duration: 0.8 * motionScale + 0.2 }, start + 0.4);
    } else {
      tl.set(summaryEl, { autoAlpha: 0 }, start);
    }

    // camera move into the scene pose (orbit sweep for the exterior)
    const moveDuration = Math.min(scene.duration * 0.62, 2.6) * motionScale;
    if (scene.orbit && !reduced) {
      const orbit = { angle: 0.72 };
      const radius = span * 1.45;
      const height = Math.max(model.totalHeight, span * 0.72);
      tl.fromTo(cameraProxy, poseVars(previousPose), {
        ...poseVars(scene.pose), duration: moveDuration, immediateRender: false, onUpdate: applyCamera,
      }, start);
      tl.to(orbit, {
        angle: 0.72 + Math.PI * 0.85,
        duration: scene.duration - moveDuration,
        ease: 'power1.inOut',
        onUpdate() {
          viewer.camera.position.set(
            center.x + Math.sin(orbit.angle) * radius, height,
            center.z + Math.cos(orbit.angle) * radius);
          viewer.controls.target.set(center.x, Math.min(1.6, model.totalHeight / 2), center.z);
          viewer.controls.update();
          cameraProxy.px = viewer.camera.position.x;
          cameraProxy.py = viewer.camera.position.y;
          cameraProxy.pz = viewer.camera.position.z;
          cameraProxy.tx = viewer.controls.target.x;
          cameraProxy.ty = viewer.controls.target.y;
          cameraProxy.tz = viewer.controls.target.z;
        },
      }, start + moveDuration);
      previousPose = pose(
        new THREE.Vector3(
          center.x + Math.sin(0.72 + Math.PI * 0.85) * radius, height,
          center.z + Math.cos(0.72 + Math.PI * 0.85) * radius),
        new THREE.Vector3(center.x, Math.min(1.6, model.totalHeight / 2), center.z));
    } else if (scene.room && (!scenes[index - 1]?.room
      || scenes[index - 1].room.floorId !== scene.room.floorId) && !reduced) {
      // enter from above (roof is hidden) instead of flying through walls
      const above = pose(
        new THREE.Vector3(scene.pose.position.x, model.totalHeight + span * 0.45, scene.pose.position.z),
        scene.pose.target);
      tl.fromTo(cameraProxy, poseVars(previousPose), {
        ...poseVars(above), duration: moveDuration * 0.55, immediateRender: false, onUpdate: applyCamera,
      }, start);
      tl.to(cameraProxy, {
        ...poseVars(scene.pose), duration: moveDuration * 0.45, onUpdate: applyCamera,
      }, start + moveDuration * 0.55);
      const dolly = scene.pose.position.clone().lerp(scene.pose.target, 0.16);
      tl.to(cameraProxy, {
        px: dolly.x, py: dolly.y, pz: dolly.z,
        duration: scene.duration - moveDuration, ease: 'power1.inOut', onUpdate: applyCamera,
      }, start + moveDuration);
      previousPose = pose(dolly, scene.pose.target);
    } else {
      tl.fromTo(cameraProxy, poseVars(previousPose), {
        ...poseVars(scene.pose), duration: Math.max(moveDuration, 0.01), immediateRender: false, onUpdate: applyCamera,
      }, start);
      // gentle dolly-in during room scenes
      if (scene.room && !reduced) {
        const dolly = scene.pose.position.clone().lerp(scene.pose.target, 0.16);
        tl.to(cameraProxy, {
          px: dolly.x, py: dolly.y, pz: dolly.z,
          duration: scene.duration - moveDuration, ease: 'power1.inOut', onUpdate: applyCamera,
        }, start + moveDuration);
        previousPose = pose(dolly, scene.pose.target);
      } else {
        previousPose = scene.pose;
      }
    }

    // scene-specific build animations
    if (scene.id === 'land') {
      const dims = model.landGroup.children.find((child) => child.name === 'land-dimensions');
      if (dims) {
        tl.fromTo(dims.material, { opacity: 0 }, { opacity: 0.95, duration: 1.2 * motionScale + 0.2, immediateRender: false }, start + 0.3);
      }
      tl.fromTo(model.landGroup.scale, { x: 0.94, z: 0.94 }, { x: 1, z: 1, duration: 1.6 * motionScale + 0.2, immediateRender: false }, start);
    }
    if (scene.id === 'structure') {
      const proxy = { t: 0 };
      tl.to(proxy, {
        t: 1,
        duration: (scene.duration - 1.1) * motionScale + 0.3,
        ease: 'power2.out',
        onUpdate() {
          for (const { mesh, baseY, elevation } of wallMeshes) {
            const local = THREE.MathUtils.clamp(proxy.t * 1.25 - (elevation / Math.max(model.totalHeight, 1)) * 0.25, 0.02, 1);
            mesh.scale.y = local;
            mesh.position.y = elevation + (baseY - elevation) * local;
          }
        },
      }, start + 0.5);
    }
    if (scene.id === 'openings' && openingGroups.length) {
      tl.fromTo(openingGroups.map((g) => g.scale), { x: 0.55, y: 0.55, z: 0.55 },
        { x: 1, y: 1, z: 1, duration: 0.9 * motionScale + 0.2, stagger: { amount: 1.1 }, ease: 'back.out(1.6)', immediateRender: false },
        start + 0.4);
    }
    if (scene.id === 'finishes') {
      for (const { material, target } of finishTargets) {
        tl.fromTo(material.color, { r: neutral.r, g: neutral.g, b: neutral.b },
          { r: target.r, g: target.g, b: target.b, duration: 2.2 * motionScale + 0.3, immediateRender: false }, start + 0.4);
      }
      for (const material of floorMaterials) {
        const grey = new THREE.Color(0xb9b2a4);
        tl.fromTo(material.color, { r: grey.r, g: grey.g, b: grey.b },
          { r: 1, g: 1, b: 1, duration: 2.2 * motionScale + 0.3, immediateRender: false }, start + 0.4);
      }
    }
    if (scene.id === 'furniture' && furnitureItems.length) {
      tl.to(furnitureItems.map((item) => item.position), {
        y: (i) => furnitureItems[i].userData.placed.center[1],
        duration: 1 * motionScale + 0.25, stagger: { amount: 1.4 }, ease: 'power2.out',
      }, start + 0.4);
      tl.fromTo(furnitureItems.map((item) => item.scale), { x: 0.9, y: 0.9, z: 0.9 },
        { x: 1, y: 1, z: 1, duration: 1 * motionScale + 0.25, stagger: { amount: 1.4 }, ease: 'power2.out', immediateRender: false },
        start + 0.4);
    }
    if (scene.id === 'exterior' && roofGroups.length) {
      tl.fromTo(roofGroups.map((g) => g.position),
        { y: (i) => roofGroups[i].position.y + 1.4 },
        { y: (i) => roofGroups[i].position.y, duration: 1.1 * motionScale + 0.25, stagger: { amount: 0.6 }, ease: 'power2.out', immediateRender: false },
        start + 0.3);
    }

    // hold until the scene duration elapses
    tl.to({}, { duration: scene.duration }, start);
    scene.end = start + scene.duration;
  });

  // ------------------------------------------------------------------- UI
  const chips = scenes.map((scene, index) => {
    const chip = document.createElement('button');
    chip.type = 'button';
    chip.className = 'plan-tour-chip';
    chip.textContent = `${index + 1}. ${scene.chip}`;
    chip.addEventListener('click', () => goToScene(index));
    chipsEl.appendChild(chip);
    return chip;
  });

  let currentIndex = -1;
  function setSceneUI(index) {
    if (index === currentIndex) return;
    currentIndex = index;
    const scene = scenes[index];
    kickerEl.textContent = `المشهد ${index + 1} من ${scenes.length}`;
    titleEl.textContent = scene.title;
    textEl.textContent = scene.text;
    chips.forEach((chip, i) => {
      chip.classList.toggle('active', i === index);
      chip.classList.toggle('done', i < index);
    });
  }

  function updateProgress() {
    const time = tl.time();
    progressFill.style.width = `${tl.duration() ? (time / tl.duration()) * 100 : 0}%`;
    let index = scenes.findIndex((scene) => time < scene.end - 0.001);
    if (index === -1) index = scenes.length - 1;
    setSceneUI(index);
  }

  function setPlayLabel(state) {
    const label = playBtn.querySelector('span');
    const icon = playBtn.querySelector('i');
    if (state === 'playing') {
      label.textContent = 'إيقاف مؤقت';
      icon.className = 'bi bi-pause-fill ms-1';
    } else if (state === 'ended') {
      label.textContent = 'إعادة المشاهدة';
      icon.className = 'bi bi-arrow-counterclockwise ms-1';
    } else {
      label.textContent = tl.time() > 0 ? 'متابعة الجولة' : 'تشغيل الجولة';
      icon.className = 'bi bi-play-fill ms-1';
    }
  }

  function goToScene(index) {
    const wasPlaying = tl.isActive() && !tl.paused();
    tl.seek(scenes[index].start + 0.001, false);
    updateProgress();
    if (wasPlaying) tl.play();
    else {
      tl.pause();
      setPlayLabel('paused');
    }
  }

  playBtn.addEventListener('click', () => {
    if (tl.isActive() && !tl.paused()) {
      tl.pause();
      setPlayLabel('paused');
      status.textContent = 'توقفت الجولة مؤقتاً — اسحب النموذج للنظر حولك، ثم تابع متى شئت.';
    } else if (tl.progress() >= 1) {
      tl.restart();
      setPlayLabel('playing');
    } else {
      tl.play();
      setPlayLabel('playing');
      status.textContent = 'الجولة تعمل — يمكنك الإيقاف المؤقت أو القفز لأي مشهد من الشريط أسفل النموذج.';
    }
  });
  document.getElementById('plan-tour-restart').addEventListener('click', () => {
    tl.restart();
    setPlayLabel('playing');
  });
  document.getElementById('plan-tour-next').addEventListener('click', () => {
    goToScene(Math.min(scenes.length - 1, currentIndex + 1));
  });
  document.getElementById('plan-tour-prev').addEventListener('click', () => {
    const scene = scenes[currentIndex];
    // restart current scene if well into it, else step back
    goToScene(tl.time() - scene.start > 1.2 ? currentIndex : Math.max(0, currentIndex - 1));
  });

  const speedInput = document.getElementById('plan-tour-speed');
  const speedLabel = document.getElementById('plan-tour-speed-label');
  speedInput.addEventListener('input', () => {
    const speed = Number(speedInput.value);
    tl.timeScale(speed);
    speedLabel.textContent = `${speed}×`;
  });

  document.getElementById('plan-tour-fullscreen').addEventListener('click', async () => {
    try {
      if (document.fullscreenElement) await document.exitFullscreen();
      else await stage.requestFullscreen();
    } catch {
      status.textContent = 'ملء الشاشة غير متاح في هذا المتصفح.';
    }
  });

  // grabbing the model pauses the cinematic camera so the user can look
  viewer.controls.addEventListener('start', () => {
    if (tl.isActive() && !tl.paused()) {
      tl.pause();
      setPlayLabel('paused');
      status.textContent = 'أوقفت الجولة لأنك تحرك النموذج — اضغط متابعة لاستئنافها.';
    }
  });

  setSceneUI(0);
  updateProgress();
  setPlayLabel('paused');
  if (reduced) {
    status.textContent = 'فعّلنا وضع الحركة الهادئة احتراماً لإعداد تقليل الحركة في جهازك: انتقالات قصيرة بلا دوران واسع.';
  }
}
