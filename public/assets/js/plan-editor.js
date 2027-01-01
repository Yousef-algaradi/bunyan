/* BUNYAN 2D floor plan editor (Konva, local).
   Data is ALWAYS meters (world coordinates: origin top-left, x right, y down).
   Canvas pixels = originPx + world * scale (px per meter). Pixels are never stored. */
(function () {
  'use strict';
  var root = document.getElementById('plan-editor');
  if (!root || typeof Konva === 'undefined') return;

  var plan = JSON.parse(document.getElementById('plan-data').textContent);
  var floor = plan.floors[0];
  floor.walls = floor.walls || [];
  floor.rooms = floor.rooms || [];
  floor.furniture = floor.furniture || [];
  var canManage = root.dataset.canManage === '1';

  var container = document.getElementById('plan-canvas');
  var statusEl = document.getElementById('plan-status');
  var hintEl = document.getElementById('plan-hint');
  var propsEl = document.getElementById('props-body');
  var summaryEl = document.getElementById('plan-summary');
  var zoomLabel = document.getElementById('zoom-label');

  var stage = new Konva.Stage({ container: 'plan-canvas', width: 800, height: 560 });
  var gridLayer = new Konva.Layer({ listening: false });
  var roomLayer = new Konva.Layer();
  var furnitureLayer = new Konva.Layer();
  var wallLayer = new Konva.Layer();
  var dimLayer = new Konva.Layer({ listening: false });
  var previewLayer = new Konva.Layer({ listening: false });
  stage.add(gridLayer, roomLayer, furnitureLayer, wallLayer, dimLayer, previewLayer);

  var view = { scale: 40, ox: 70, oy: 60 }; // px per meter + origin in px
  var tool = 'select';
  var selected = null; // {kind:'wall'|'room'|'opening'|'furniture', id, wallId?}
  var clipboard = null; // internal copy buffer {kind, data, wallId?} (deep clone)
  var saving = false;
  var showGrid = true;
  var showDims = true;
  var snapStep = 0.1;
  var dirty = false;
  var undoStack = [];
  var redoStack = [];
  var wallStart = null;
  var roomStart = null;
  var panning = null;

  var COLORS = { primary: '#183D32', gold: '#C99B52', grid: '#E3DFD2', axis: '#C9C2AC', room: 'rgba(201,155,82,.16)', roomEdge: '#B98F45', door: '#C99B52', window: '#4A7C9B', danger: '#B42318' };
  var HINTS = {
    select: 'أداة التحديد: اسحب الغرف والأثاث لتحريكها، واسحب أطراف الجدار لتعديله، أو أضف عنصراً جاهزاً من المكتبة. عجلة الفأرة للتكبير.',
    wall: 'رسم جدار: انقر نقطة البداية ثم نقطة النهاية. القياس الحي بالمتر، وEsc للإلغاء.',
    room: 'إنشاء غرفة: اسحب مستطيلاً على مساحة الرسم ثم عدّل اسمها وأبعادها من الخصائص.',
    door: 'إضافة باب: انقر على جدار قائم لوضع باب عرضه 0.90 م، ثم عدّله من الخصائص.',
    window: 'إضافة نافذة: انقر على جدار قائم لوضع نافذة، ثم عدّل عرضها وارتفاع بدايتها من الخصائص.',
    dimension: 'الأبعاد: إظهار أو إخفاء قياسات الجدران والغرف الحقيقية بالمتر.',
    pan: 'تحريك العرض: اسحب مساحة الرسم لتحريك الكاميرا دون تغيير الأبعاد.',
    delete: 'حذف: انقر العنصر المراد حذفه. يمكنك التراجع بـ Ctrl+Z.'
  };

  /* Ready-made library presets (meters). Furniture types mirror PlanValidator v2. */
  var ROOM_PRESETS = {
    bedroom: { name: 'غرفة نوم', width: 4, depth: 3.5 },
    majlis: { name: 'مجلس', width: 5, depth: 4 },
    living: { name: 'صالة', width: 5, depth: 4.5 },
    kitchen: { name: 'مطبخ', width: 3.5, depth: 3 },
    bathroom: { name: 'حمام', width: 2.5, depth: 2 }
  };
  var FURNITURE_TYPES = {
    sofa: { label: 'كنبة', width: 2.2, depth: 0.95, fill: 'rgba(24,61,50,.20)' },
    armchair: { label: 'كرسي مفرد', width: 0.85, depth: 0.85, fill: 'rgba(24,61,50,.16)' },
    bed: { label: 'سرير', width: 1.6, depth: 2.1, fill: 'rgba(201,155,82,.22)' },
    table: { label: 'طاولة', width: 1.2, depth: 0.7, fill: 'rgba(201,155,82,.28)' },
    dining_table: { label: 'طاولة طعام', width: 1.6, depth: 0.9, fill: 'rgba(201,155,82,.28)' },
    chair: { label: 'كرسي', width: 0.5, depth: 0.5, fill: 'rgba(24,61,50,.14)' },
    wardrobe: { label: 'خزانة', width: 1.8, depth: 0.6, fill: 'rgba(24,61,50,.24)' },
    desk: { label: 'مكتب', width: 1.4, depth: 0.7, fill: 'rgba(201,155,82,.24)' },
    kitchen_counter: { label: 'وحدة مطبخ', width: 2.4, depth: 0.65, fill: 'rgba(74,124,155,.20)' },
    bathroom_fixture: { label: 'تجهيزة حمام', width: 1.7, depth: 0.75, fill: 'rgba(74,124,155,.24)' },
    stair: { label: 'سلم', width: 1, depth: 3.5, fill: 'rgba(24,61,50,.10)' },
    tv_unit: { label: 'وحدة تلفاز', width: 1.8, depth: 0.45, fill: 'rgba(24,61,50,.30)' },
    rug: { label: 'سجادة', width: 2.4, depth: 1.7, fill: 'rgba(201,155,82,.12)' }
  };

  function uid(prefix) { return prefix + '_' + Math.random().toString(36).slice(2, 9); }
  function round3(v) { return Math.round(v * 1000) / 1000; }
  function fmt(v) { return (Math.round(v * 100) / 100).toFixed(2); }
  function snap(v) { return snapStep > 0 ? round3(Math.round(v / snapStep) * snapStep) : round3(v); }
  function toPx(x, y) { return { x: view.ox + x * view.scale, y: view.oy + y * view.scale }; }
  function toWorld(px, py) { return { x: (px - view.ox) / view.scale, y: (py - view.oy) / view.scale }; }
  function pointerWorld() {
    var p = stage.getPointerPosition();
    if (!p) return { x: 0, y: 0 };
    var w = toWorld(p.x, p.y);
    return { x: snap(w.x), y: snap(w.y) };
  }
  function wallLength(w) { return Math.hypot(w.x2 - w.x1, w.y2 - w.y1); }
  function findWall(id) { return floor.walls.find(function (w) { return w.id === id; }); }
  function findRoom(id) { return floor.rooms.find(function (r) { return r.id === id; }); }
  function findFurniture(id) { return floor.furniture.find(function (f) { return f.id === id; }); }
  function normalizeRotation(v) { return round3(((v % 360) + 360) % 360); }
  function selectedObject() {
    if (!selected) return null;
    if (selected.kind === 'wall') return findWall(selected.id);
    if (selected.kind === 'room') return findRoom(selected.id);
    if (selected.kind === 'furniture') return findFurniture(selected.id);
    if (selected.kind === 'opening') return findOpening(selected.wallId, selected.id);
    return null;
  }
  function isLockedSelection() {
    var obj = selectedObject();
    return !!(obj && (selected.kind === 'furniture' || selected.kind === 'room') && obj.locked);
  }
  function findOpening(wallId, id) {
    var w = findWall(wallId);
    return w ? (w.openings || []).find(function (o) { return o.id === id; }) : null;
  }
  function setStatus(msg, isError) {
    statusEl.textContent = msg;
    statusEl.classList.toggle('is-error', !!isError);
  }
  function markDirty() {
    dirty = true;
    setStatus('تعديلات غير محفوظة — اضغط «حفظ» لتخزينها كإصدار جديد.');
  }
  function pushHistory() {
    undoStack.push(JSON.stringify(plan));
    if (undoStack.length > 100) undoStack.shift();
    redoStack = [];
    syncHistoryButtons();
  }
  function restoreFrom(json) {
    plan = JSON.parse(json);
    floor = plan.floors[0];
    floor.walls = floor.walls || [];
    floor.rooms = floor.rooms || [];
    floor.furniture = floor.furniture || [];
    selected = null;
    render();
  }
  function syncHistoryButtons() {
    document.getElementById('btn-undo').disabled = undoStack.length === 0;
    document.getElementById('btn-redo').disabled = redoStack.length === 0;
  }

  /* ---------- rendering ---------- */
  function resize() {
    var w = container.clientWidth || 800;
    stage.width(w);
    stage.height(Math.max(420, Math.min(640, Math.round(w * 0.62))));
    render();
  }

  function drawGrid() {
    gridLayer.destroyChildren();
    if (!showGrid) { gridLayer.draw(); return; }
    var w = stage.width(), h = stage.height();
    var tl = toWorld(0, 0), br = toWorld(w, h);
    var step = view.scale >= 25 ? 1 : 2;
    for (var x = Math.floor(tl.x / step) * step; x <= br.x; x += step) {
      var px = toPx(x, 0).x;
      gridLayer.add(new Konva.Line({ points: [px, 0, px, h], stroke: x === 0 ? COLORS.axis : COLORS.grid, strokeWidth: 1 }));
      gridLayer.add(new Konva.Text({ x: px + 3, y: 4, text: String(x), fontSize: 10, fill: '#9A9584' }));
    }
    for (var y = Math.floor(tl.y / step) * step; y <= br.y; y += step) {
      var py = toPx(0, y).y;
      gridLayer.add(new Konva.Line({ points: [0, py, w, py], stroke: y === 0 ? COLORS.axis : COLORS.grid, strokeWidth: 1 }));
      gridLayer.add(new Konva.Text({ x: 4, y: py + 3, text: String(y), fontSize: 10, fill: '#9A9584' }));
    }
    gridLayer.draw();
  }

  function dimLabel(x, y, text) {
    var label = new Konva.Label({ x: x, y: y });
    label.add(new Konva.Tag({ fill: 'rgba(255,255,255,.92)', stroke: COLORS.grid, cornerRadius: 4 }));
    label.add(new Konva.Text({ text: text, fontSize: 11, padding: 3, fill: COLORS.primary, fontStyle: 'bold' }));
    label.offsetX(label.width() / 2);
    label.offsetY(label.height() / 2);
    return label;
  }


  /* ---------- furniture drawing (distinct simple shape per type, identity colors) ---------- */
  function furnRect(group, x, y, w, h, opts) {
    group.add(new Konva.Rect(Object.assign({ x: x, y: y, width: Math.max(1, w), height: Math.max(1, h), listening: false }, opts || {})));
  }
  function furnLine(group, points, opts) {
    group.add(new Konva.Line(Object.assign({ points: points, stroke: COLORS.primary, strokeWidth: 1, listening: false }, opts || {})));
  }
  function drawFurnitureItem(item) {
    var meta = FURNITURE_TYPES[item.type] || { label: item.type, fill: 'rgba(24,61,50,.15)' };
    var w = item.width * view.scale, h = item.depth * view.scale;
    var center = toPx(item.x + item.width / 2, item.y + item.depth / 2);
    var isSel = selected && selected.kind === 'furniture' && selected.id === item.id;
    var group = new Konva.Group({
      x: center.x, y: center.y, offsetX: w / 2, offsetY: h / 2,
      rotation: item.rotation || 0,
      draggable: tool === 'select' && canManage && !item.locked, name: 'furniture'
    });
    furnRect(group, 0, 0, w, h, {
      fill: meta.fill, stroke: isSel ? COLORS.gold : COLORS.primary,
      strokeWidth: isSel ? 3 : 1.6, cornerRadius: Math.min(6, w / 8, h / 8),
      dash: item.type === 'rug' ? [6, 4] : undefined, listening: true
    });
    var thin = { stroke: COLORS.primary, strokeWidth: 1, fill: 'rgba(255,255,255,.35)' };
    switch (item.type) {
      case 'sofa': case 'armchair':
        furnRect(group, 0, 0, w, h * 0.28, thin); // backrest
        furnRect(group, 0, 0, w * 0.12, h, thin); furnRect(group, w * 0.88, 0, w * 0.12, h, thin); // arms
        if (item.type === 'sofa') furnLine(group, [w / 2, h * 0.28, w / 2, h]);
        break;
      case 'bed':
        furnRect(group, w * 0.06, h * 0.04, w * 0.4, h * 0.16, { fill: '#fff', stroke: COLORS.gold, strokeWidth: 1.2 });
        furnRect(group, w * 0.54, h * 0.04, w * 0.4, h * 0.16, { fill: '#fff', stroke: COLORS.gold, strokeWidth: 1.2 });
        furnLine(group, [0, h * 0.38, w, h * 0.38], { stroke: COLORS.gold, strokeWidth: 2 });
        break;
      case 'chair':
        furnRect(group, 0, 0, w, h * 0.22, thin);
        furnRect(group, w * 0.14, h * 0.32, w * 0.72, h * 0.56, { stroke: COLORS.gold, strokeWidth: 1.2 });
        break;
      case 'dining_table': case 'table':
        furnRect(group, w * 0.08, h * 0.12, w * 0.84, h * 0.76, { stroke: COLORS.gold, strokeWidth: 1.2 });
        if (item.type === 'dining_table') {
          [0.22, 0.5, 0.78].forEach(function (fx) {
            furnRect(group, w * fx - 5, -9, 10, 7, thin); furnRect(group, w * fx - 5, h + 2, 10, 7, thin);
          });
        }
        break;
      case 'desk':
        furnRect(group, w * 0.68, h * 0.1, w * 0.26, h * 0.8, thin);
        furnLine(group, [w * 0.68, h * 0.5, w * 0.94, h * 0.5]);
        break;
      case 'wardrobe':
        furnLine(group, [w / 3, 0, w / 3, h]); furnLine(group, [2 * w / 3, 0, 2 * w / 3, h]);
        [w / 3 - 5, 2 * w / 3 - 5, w - 5].forEach(function (hx) { furnLine(group, [hx, h * 0.38, hx, h * 0.62], { stroke: COLORS.gold, strokeWidth: 2.4 }); });
        break;
      case 'kitchen_counter':
        furnRect(group, w * 0.06, h * 0.16, w * 0.3, h * 0.68, { fill: '#fff', stroke: '#4A7C9B', strokeWidth: 1.4 }); // sink
        [[0.58, 0.32], [0.58, 0.68], [0.82, 0.32], [0.82, 0.68]].forEach(function (c) {
          group.add(new Konva.Circle({ x: w * c[0], y: h * c[1], radius: Math.max(3, h * 0.13), stroke: COLORS.primary, strokeWidth: 1.2, listening: false }));
        });
        break;
      case 'bathroom_fixture':
        group.add(new Konva.Ellipse({ x: w / 2, y: h / 2, radiusX: w * 0.42, radiusY: h * 0.34, fill: '#fff', stroke: '#4A7C9B', strokeWidth: 1.6, listening: false }));
        group.add(new Konva.Circle({ x: w * 0.12, y: h / 2, radius: Math.max(2.5, h * 0.09), stroke: '#4A7C9B', strokeWidth: 1.2, listening: false }));
        break;
      case 'stair': {
        var steps = Math.max(3, Math.round(item.depth / 0.28));
        for (var i = 1; i < steps; i++) furnLine(group, [0, h * i / steps, w, h * i / steps]);
        furnLine(group, [w / 2, h * 0.94, w / 2, h * 0.1], { stroke: COLORS.gold, strokeWidth: 2.2 });
        furnLine(group, [w / 2 - 6, h * 0.18, w / 2, h * 0.06, w / 2 + 6, h * 0.18], { stroke: COLORS.gold, strokeWidth: 2.2 });
        break;
      }
      case 'tv_unit':
        furnRect(group, w * 0.06, h * 0.18, w * 0.88, h * 0.64, { fill: COLORS.primary, stroke: COLORS.gold, strokeWidth: 1.4 });
        break;
      case 'rug':
        furnRect(group, w * 0.07, h * 0.1, w * 0.86, h * 0.8, { stroke: COLORS.gold, strokeWidth: 1.4, dash: [5, 4] });
        break;
    }
    if (w >= 44 && h >= 20) {
      group.add(new Konva.Text({
        x: 2, y: h / 2 - 8, width: w - 4, align: 'center', listening: false,
        text: (item.label || meta.label) + (item.locked ? ' · مقفل' : ''),
        fontSize: 11, fill: COLORS.primary, fontStyle: 'bold'
      }));
    } else if (item.locked) {
      group.add(new Konva.Text({ x: 2, y: 2, text: 'مقفل', fontSize: 10, fill: COLORS.danger, fontStyle: 'bold', listening: false }));
    }
    group.on('click tap', function (e) { e.cancelBubble = true; onElementClick('furniture', item.id); });
    group.on('dragend', function () {
      if (item.locked) { render(); return; }
      var c = toWorld(group.x(), group.y());
      pushHistory();
      item.x = snap(c.x - item.width / 2);
      item.y = snap(c.y - item.depth / 2);
      selected = { kind: 'furniture', id: item.id };
      markDirty(); render();
    });
    furnitureLayer.add(group);
    if (isSel && tool === 'select' && canManage && !item.locked) {
      var tr = new Konva.Transformer({
        rotateEnabled: true, enabledAnchors: ['top-left', 'top-right', 'bottom-left', 'bottom-right'],
        anchorStroke: COLORS.gold, borderStroke: COLORS.gold, rotateAnchorOffset: 26
      });
      furnitureLayer.add(tr);
      tr.nodes([group]);
      group.on('transformend', function () {
        pushHistory();
        item.width = Math.max(0.2, Math.min(20, snap(item.width * Math.abs(group.scaleX()))));
        item.depth = Math.max(0.2, Math.min(20, snap(item.depth * Math.abs(group.scaleY()))));
        item.rotation = normalizeRotation(group.rotation());
        var c = toWorld(group.x(), group.y());
        item.x = snap(c.x - item.width / 2);
        item.y = snap(c.y - item.depth / 2);
        group.scaleX(1); group.scaleY(1);
        markDirty(); render();
      });
    }
  }

  function render() {
    drawGrid();
    roomLayer.destroyChildren();
    furnitureLayer.destroyChildren();
    wallLayer.destroyChildren();
    dimLayer.destroyChildren();

    floor.rooms.forEach(function (room) {
      var a = toPx(room.x, room.y);
      var isSel = selected && selected.kind === 'room' && selected.id === room.id;
      var rect = new Konva.Rect({
        x: a.x, y: a.y, width: room.width * view.scale, height: room.depth * view.scale,
        fill: COLORS.room, stroke: isSel ? COLORS.gold : COLORS.roomEdge,
        strokeWidth: isSel ? 3 : 1.5, draggable: tool === 'select' && canManage && !room.locked, name: 'room'
      });
      rect.on('click tap', function (e) { e.cancelBubble = true; onElementClick('room', room.id); });
      rect.on('dragend', function () {
        var wpos = toWorld(rect.x(), rect.y());
        pushHistory();
        room.x = snap(wpos.x); room.y = snap(wpos.y);
        markDirty(); render();
      });
      roomLayer.add(rect);
      var cx = a.x + room.width * view.scale / 2, cy = a.y + room.depth * view.scale / 2;
      roomLayer.add(new Konva.Text({
        x: cx - 70, y: cy - 16, width: 140, align: 'center',
        text: room.name + (room.locked ? ' · مقفل' : '') + '\n' + fmt(room.width * room.depth) + ' م²',
        fontSize: 13, fill: COLORS.primary, fontStyle: 'bold', listening: false
      }));
      if (showDims) {
        dimLayer.add(dimLabel(cx, a.y - 12, fmt(room.width) + ' م'));
        dimLayer.add(dimLabel(a.x - 22, cy, fmt(room.depth) + ' م'));
      }
      if (isSel && tool === 'select' && canManage && !room.locked) {
        var tr = new Konva.Transformer({ rotateEnabled: false, enabledAnchors: ['bottom-right'], anchorStroke: COLORS.gold, borderStroke: COLORS.gold });
        roomLayer.add(tr);
        tr.nodes([rect]);
        rect.on('transformend', function () {
          pushHistory();
          room.width = Math.max(0.5, snap(room.width * rect.scaleX()));
          room.depth = Math.max(0.5, snap(room.depth * rect.scaleY()));
          rect.scaleX(1); rect.scaleY(1);
          markDirty(); render();
        });
      }
    });

    floor.furniture.forEach(drawFurnitureItem);

    floor.walls.forEach(function (wall) {
      var a = toPx(wall.x1, wall.y1), b = toPx(wall.x2, wall.y2);
      var isSel = selected && selected.kind === 'wall' && selected.id === wall.id;
      var line = new Konva.Line({
        points: [a.x, a.y, b.x, b.y], stroke: isSel ? COLORS.gold : COLORS.primary,
        strokeWidth: Math.max(4, wall.thickness * view.scale), lineCap: 'round',
        draggable: tool === 'select' && canManage, name: 'wall', hitStrokeWidth: 18
      });
      line.on('click tap', function (e) { e.cancelBubble = true; onElementClick('wall', wall.id); });
      line.on('dragend', function () {
        var dx = snap(line.x() / view.scale), dy = snap(line.y() / view.scale);
        pushHistory();
        wall.x1 = round3(wall.x1 + dx); wall.x2 = round3(wall.x2 + dx);
        wall.y1 = round3(wall.y1 + dy); wall.y2 = round3(wall.y2 + dy);
        markDirty(); render();
      });
      wallLayer.add(line);

      var len = wallLength(wall);
      var ux = len > 0 ? (wall.x2 - wall.x1) / len : 1;
      var uy = len > 0 ? (wall.y2 - wall.y1) / len : 0;
      (wall.openings || []).forEach(function (op) {
        var p1 = toPx(wall.x1 + ux * op.offset, wall.y1 + uy * op.offset);
        var p2 = toPx(wall.x1 + ux * (op.offset + op.width), wall.y1 + uy * (op.offset + op.width));
        var opSel = selected && selected.kind === 'opening' && selected.id === op.id;
        var seg = new Konva.Line({
          points: [p1.x, p1.y, p2.x, p2.y],
          stroke: opSel ? COLORS.danger : (op.type === 'door' ? COLORS.door : COLORS.window),
          strokeWidth: Math.max(6, wall.thickness * view.scale + 3), lineCap: 'butt',
          draggable: tool === 'select' && canManage, hitStrokeWidth: 20, name: 'opening'
        });
        seg.on('click tap', function (e) { e.cancelBubble = true; onElementClick('opening', op.id, wall.id); });
        seg.on('dragend', function () {
          var wpos = pointerWorld();
          var proj = (wpos.x - wall.x1) * ux + (wpos.y - wall.y1) * uy;
          var next = snap(proj - op.width / 2);
          var err = openingError(wall, op, next, op.width, op.height, op.sill_height);
          if (err) { setStatus(err, true); render(); return; }
          pushHistory();
          op.offset = next;
          markDirty(); render();
        });
        wallLayer.add(seg);
        if (op.type === 'door') {
          wallLayer.add(new Konva.Arc({
            x: p1.x, y: p1.y, innerRadius: 0, outerRadius: op.width * view.scale,
            angle: 80, rotation: Math.atan2(uy, ux) * 180 / Math.PI,
            stroke: COLORS.door, strokeWidth: 1, dash: [4, 4], listening: false
          }));
        }
        if (showDims) {
          dimLayer.add(dimLabel((p1.x + p2.x) / 2, (p1.y + p2.y) / 2 - 14,
            (op.type === 'door' ? 'باب ' : 'نافذة ') + fmt(op.width) + ' م'));
        }
      });

      if (showDims) {
        dimLayer.add(dimLabel((a.x + b.x) / 2, (a.y + b.y) / 2 - 16, fmt(len) + ' م'));
      }
      if (isSel && tool === 'select' && canManage) {
        [['x1', 'y1', a], ['x2', 'y2', b]].forEach(function (end) {
          var handle = new Konva.Circle({
            x: end[2].x, y: end[2].y, radius: 7, fill: '#fff', stroke: COLORS.gold, strokeWidth: 2.5, draggable: true
          });
          handle.on('dragend', function () {
            var wpos = toWorld(handle.x(), handle.y());
            var nx = snap(wpos.x), ny = snap(wpos.y);
            var trial = Object.assign({}, wall);
            trial[end[0]] = nx; trial[end[1]] = ny;
            if (wallLength(trial) < 0.1) { setStatus('طول الجدار يجب ألا يقل عن 0.10 م.', true); render(); return; }
            var bad = (wall.openings || []).some(function (op) { return op.offset + op.width > wallLength(trial) + 0.001; });
            if (bad) { setStatus('تقصير الجدار سيخرج فتحة عن امتداده؛ حرّك الفتحة أولاً.', true); render(); return; }
            pushHistory();
            wall[end[0]] = nx; wall[end[1]] = ny;
            markDirty(); render();
          });
          wallLayer.add(handle);
        });
      }
    });

    roomLayer.draw(); furnitureLayer.draw(); wallLayer.draw(); dimLayer.draw();
    zoomLabel.textContent = Math.round(view.scale / 40 * 100) + '%';
    renderProps();
    renderSummary();
  }

  function renderSummary() {
    var walls = floor.walls.length;
    var rooms = floor.rooms.length;
    var openings = floor.walls.reduce(function (n, w) { return n + (w.openings || []).length; }, 0);
    var furniture = floor.furniture.length;
    var area = floor.rooms.reduce(function (n, r) { return n + r.width * r.depth; }, 0);
    summaryEl.innerHTML = '<strong>' + escapeHtml(floor.name) + '</strong> · ارتفاع <span class="num">' + fmt(floor.height) + ' م</span><br>' +
      'جدران: <span class="num">' + walls + '</span> · غرف: <span class="num">' + rooms + '</span> · فتحات: <span class="num">' + openings + '</span> · أثاث: <span class="num">' + furniture + '</span><br>' +
      'مجموع مساحات الغرف: <span class="num">' + fmt(area) + ' م²</span>';
  }
  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ---------- validation helpers (mirror server rules) ---------- */
  function openingError(wall, self, offset, width, height, sill) {
    var len = wallLength(wall);
    if (!(width >= 0.3)) return 'عرض الفتحة يجب ألا يقل عن 0.30 م.';
    if (offset < 0 || offset + width > len + 0.001) return 'الفتحة خارج امتداد جدارها (طوله ' + fmt(len) + ' م).';
    if (sill + height > wall.height + 0.001) return 'ارتفاع الفتحة مع بدايتها يتجاوز ارتفاع الجدار (' + fmt(wall.height) + ' م).';
    var overlap = (wall.openings || []).some(function (op) {
      return op !== self && offset < op.offset + op.width - 0.001 && offset + width > op.offset + 0.001;
    });
    if (overlap) return 'الفتحة تتداخل مع فتحة أخرى على الجدار نفسه.';
    return null;
  }
  function nearestWall(w) {
    var best = null;
    floor.walls.forEach(function (wall) {
      var dx = wall.x2 - wall.x1, dy = wall.y2 - wall.y1;
      var len2 = dx * dx + dy * dy;
      var t = len2 === 0 ? 0 : Math.max(0, Math.min(1, ((w.x - wall.x1) * dx + (w.y - wall.y1) * dy) / len2));
      var px = wall.x1 + t * dx, py = wall.y1 + t * dy;
      var dist = Math.hypot(w.x - px, w.y - py);
      if (!best || dist < best.dist) best = { wall: wall, dist: dist, along: t * Math.sqrt(len2) };
    });
    return best && best.dist <= 0.5 ? best : null;
  }

  /* ---------- properties panel ---------- */
  function field(label, key, value, step) {
    return '<label class="plan-field"><span>' + label + '</span>' +
      '<input type="number" inputmode="decimal" autocomplete="off" step="' + (step || '0.05') + '" data-prop="' + key + '" value="' + value + '"' + (canManage ? '' : ' disabled') + '></label>';
  }
  function lockField(locked) {
    return '<label class="plan-field"><span>مقفل (لا يتحرك ولا يُحذف)</span>' +
      '<input type="checkbox" data-prop="locked" aria-label="قفل العنصر"' + (locked ? ' checked' : '') + (canManage ? '' : ' disabled') + '></label>';
  }
  function renderProps() {
    if (!selected) {
      propsEl.innerHTML = '<div class="empty-state compact"><span class="empty-icon"><i class="bi bi-cursor" aria-hidden="true"></i></span>' +
        '<p>لم يُحدد عنصر بعد. انقر جداراً أو غرفة أو فتحة أو قطعة أثاث لتعديل أبعادها بالمتر هنا، أو أضف عنصراً من المكتبة.</p></div>';
      return;
    }
    var html = '';
    if (selected.kind === 'wall') {
      var w = findWall(selected.id); if (!w) { selected = null; return renderProps(); }
      html = '<p class="plan-prop-title">جدار — الطول <span class="num">' + fmt(wallLength(w)) + ' م</span></p>' +
        field('البداية x (م)', 'x1', w.x1) + field('البداية y (م)', 'y1', w.y1) +
        field('النهاية x (م)', 'x2', w.x2) + field('النهاية y (م)', 'y2', w.y2) +
        field('السماكة (م)', 'thickness', w.thickness, '0.01') + field('الارتفاع (م)', 'height', w.height);
    } else if (selected.kind === 'room') {
      var r = findRoom(selected.id); if (!r) { selected = null; return renderProps(); }
      html = '<p class="plan-prop-title">غرفة — المساحة <span class="num">' + fmt(r.width * r.depth) + ' م²</span></p>' +
        '<label class="plan-field"><span>الاسم</span><input type="text" data-prop="name" value="' + escapeHtml(r.name) + '"' + (canManage ? '' : ' disabled') + '></label>' +
        field('الموضع x (م)', 'x', r.x) + field('الموضع y (م)', 'y', r.y) +
        field('العرض (م)', 'width', r.width) + field('العمق (م)', 'depth', r.depth) +
        field('الارتفاع (م)', 'height', r.height) + lockField(!!r.locked);
    } else if (selected.kind === 'opening') {
      var wall = findWall(selected.wallId);
      var op = findOpening(selected.wallId, selected.id);
      if (!wall || !op) { selected = null; return renderProps(); }
      html = '<p class="plan-prop-title">' + (op.type === 'door' ? 'باب' : 'نافذة') + ' على جدار طوله <span class="num">' + fmt(wallLength(wall)) + ' م</span></p>' +
        field('الموضع على الجدار (م)', 'offset', op.offset) + field('العرض (م)', 'width', op.width) +
        field('الارتفاع (م)', 'height', op.height) +
        (op.type === 'window' ? field('ارتفاع البداية (م)', 'sill_height', op.sill_height) : '');
    } else if (selected.kind === 'furniture') {
      var f = findFurniture(selected.id); if (!f) { selected = null; return renderProps(); }
      var meta = FURNITURE_TYPES[f.type] || { label: f.type };
      html = '<p class="plan-prop-title">' + escapeHtml(meta.label) + ' — <span class="num">' + fmt(f.width) + ' × ' + fmt(f.depth) + ' م</span></p>' +
        '<label class="plan-field"><span>الاسم</span><input type="text" maxlength="80" data-prop="label" value="' + escapeHtml(f.label || '') + '" placeholder="' + escapeHtml(meta.label) + '"' + (canManage ? '' : ' disabled') + '></label>' +
        field('الموضع x (م)', 'x', f.x) + field('الموضع y (م)', 'y', f.y) +
        field('العرض (م)', 'width', f.width) + field('العمق (م)', 'depth', f.depth) +
        field('التدوير (درجة)', 'rotation', f.rotation || 0, '1') + lockField(!!f.locked);
    }
    if (canManage) {
      var locked = isLockedSelection();
      html += '<div class="plan-action-row">' +
        '<button type="button" class="btn btn-sm btn-outline-primary" id="props-duplicate" aria-label="تكرار العنصر المحدد"><i class="bi bi-files ms-1" aria-hidden="true"></i>تكرار</button>' +
        '<button type="button" class="btn btn-sm btn-outline-primary" id="props-copy" aria-label="نسخ العنصر المحدد"><i class="bi bi-clipboard ms-1" aria-hidden="true"></i>نسخ</button>' +
        (selected.kind === 'furniture'
          ? '<button type="button" class="btn btn-sm btn-outline-primary" id="props-rotate" aria-label="تدوير قطعة الأثاث 45 درجة"' + (locked ? ' disabled' : '') + '><i class="bi bi-arrow-repeat ms-1" aria-hidden="true"></i>تدوير 45°</button>'
          : '') +
        ((selected.kind === 'furniture' || selected.kind === 'room')
          ? '<button type="button" class="btn btn-sm btn-outline-primary" id="props-lock" aria-label="' + (locked ? 'فتح قفل العنصر' : 'قفل العنصر') + '"><i class="bi ' + (locked ? 'bi-unlock' : 'bi-lock') + ' ms-1" aria-hidden="true"></i>' + (locked ? 'فتح القفل' : 'قفل') + '</button>'
          : '') +
        '<button type="button" class="btn btn-sm btn-outline-danger" id="props-delete" aria-label="حذف العنصر المحدد"' + (locked ? ' disabled title="العنصر مقفل؛ افتح قفله أولاً"' : '') + '><i class="bi bi-trash ms-1" aria-hidden="true"></i>حذف</button>' +
        '</div>' +
        (locked ? '<p class="mt-2 mb-0"><small>هذا العنصر مقفل: لا يتحرك ولا يُحذف حتى تفتح قفله.</small></p>' : '');
    }
    propsEl.innerHTML = html;
    propsEl.querySelectorAll('[data-prop]').forEach(function (input) {
      input.addEventListener('change', function () {
        applyProp(input.dataset.prop, input.type === 'checkbox' ? input.checked : input.value);
      });
    });
    var bind = function (id, fn) { var el = document.getElementById(id); if (el) el.addEventListener('click', fn); };
    bind('props-delete', deleteSelected);
    bind('props-duplicate', duplicateSelected);
    bind('props-copy', copySelected);
    bind('props-rotate', function () { rotateSelected(45); });
    bind('props-lock', toggleLockSelected);
  }

  function applyProp(key, raw) {
    if (!selected || !canManage) return;
    var isText = key === 'name' || key === 'label';
    var value = key === 'locked' ? !!raw : (isText ? String(raw).trim() : parseFloat(raw));
    if (!isText && key !== 'locked' && !isFinite(value)) { setStatus('أدخل قيمة رقمية بالمتر.', true); render(); return; }
    if (key !== 'locked' && isLockedSelection()) {
      setStatus('العنصر مقفل؛ افتح قفله قبل تعديله.', true); render(); return;
    }
    if (selected.kind === 'wall') {
      var w = findWall(selected.id);
      var trial = Object.assign({}, w); trial[key] = value;
      if (key === 'thickness' && (value < 0.05 || value > 1)) return fail('سماكة الجدار بين 0.05 و1 م.');
      if (key === 'height' && (value < 0.5 || value > 20)) return fail('ارتفاع الجدار بين 0.5 و20 م.');
      if (wallLength(trial) < 0.1) return fail('طول الجدار يجب ألا يقل عن 0.10 م.');
      var bad = (w.openings || []).some(function (op) {
        return op.offset + op.width > wallLength(trial) + 0.001 || op.sill_height + op.height > trial.height + 0.001;
      });
      if (bad) return fail('التعديل يتعارض مع فتحة على هذا الجدار؛ عدّل الفتحة أولاً.');
      pushHistory(); w[key] = round3(value);
    } else if (selected.kind === 'room') {
      var r = findRoom(selected.id);
      if (key === 'locked') { pushHistory(); if (value) r.locked = true; else delete r.locked; }
      else if (key === 'name') { if (!value) return fail('اسم الغرفة مطلوب.'); pushHistory(); r.name = value; }
      else {
        if ((key === 'width' || key === 'depth') && value < 0.5) return fail('أبعاد الغرفة يجب ألا تقل عن 0.50 م.');
        if (key === 'height' && (value < 0.5 || value > 20)) return fail('ارتفاع الغرفة بين 0.5 و20 م.');
        pushHistory(); r[key] = round3(value);
      }
    } else if (selected.kind === 'opening') {
      var wall = findWall(selected.wallId);
      var op = findOpening(selected.wallId, selected.id);
      var trialOp = Object.assign({}, op); trialOp[key] = value;
      var err = openingError(wall, op, trialOp.offset, trialOp.width, trialOp.height, trialOp.sill_height);
      if (err) return fail(err);
      pushHistory(); op[key] = round3(value);
    } else if (selected.kind === 'furniture') {
      var f = findFurniture(selected.id);
      if (!f) return fail('لم تعد قطعة الأثاث موجودة.');
      if (key === 'locked') { pushHistory(); f.locked = value; }
      else if (key === 'label') {
        if (value.length > 80) return fail('اسم قطعة الأثاث 80 حرفاً كحد أقصى.');
        pushHistory(); f.label = value;
      } else if (key === 'rotation') { pushHistory(); f.rotation = normalizeRotation(value); }
      else {
        if ((key === 'width' || key === 'depth') && (value < 0.2 || value > 20)) return fail('أبعاد قطعة الأثاث بين 0.20 و20 م.');
        if ((key === 'x' || key === 'y') && (value < -500 || value > 500)) return fail('موضع قطعة الأثاث خارج الحدود (±500 م).');
        pushHistory(); f[key] = round3(value);
      }
    }
    markDirty(); render();
    function fail(msg) { setStatus(msg, true); render(); }
  }

  function deleteSelected() {
    if (!selected || !canManage) return;
    if (isLockedSelection()) {
      setStatus('العنصر مقفل؛ افتح قفله قبل حذفه.', true);
      render();
      return;
    }
    pushHistory();
    if (selected.kind === 'wall') floor.walls = floor.walls.filter(function (w) { return w.id !== selected.id; });
    if (selected.kind === 'room') floor.rooms = floor.rooms.filter(function (r) { return r.id !== selected.id; });
    if (selected.kind === 'furniture') floor.furniture = floor.furniture.filter(function (f) { return f.id !== selected.id; });
    if (selected.kind === 'opening') {
      var wall = findWall(selected.wallId);
      if (wall) wall.openings = (wall.openings || []).filter(function (o) { return o.id !== selected.id; });
    }
    selected = null;
    markDirty(); render();
    setStatus('حُذف العنصر. يمكنك التراجع بـ Ctrl+Z، ولا تنسَ الحفظ.');
  }

  /* ---------- duplicate / copy / paste / rotate / lock ---------- */
  function cloneWithNewIds(kind, data, offset) {
    var copy = JSON.parse(JSON.stringify(data));
    if (kind === 'wall') {
      copy.id = uid('wall');
      copy.x1 = round3(copy.x1 + offset); copy.x2 = round3(copy.x2 + offset);
      copy.y1 = round3(copy.y1 + offset); copy.y2 = round3(copy.y2 + offset);
      (copy.openings || []).forEach(function (op) { op.id = uid(op.type); });
    } else if (kind === 'room') {
      copy.id = uid('room'); copy.x = round3(copy.x + offset); copy.y = round3(copy.y + offset);
      delete copy.locked;
    } else if (kind === 'furniture') {
      copy.id = uid(copy.type); copy.x = round3(copy.x + offset); copy.y = round3(copy.y + offset);
      copy.locked = false;
    } else if (kind === 'opening') {
      copy.id = uid(copy.type);
    }
    return copy;
  }
  function insertClone(kind, copy, wallId) {
    if (kind === 'wall') floor.walls.push(copy);
    else if (kind === 'room') floor.rooms.push(copy);
    else if (kind === 'furniture') floor.furniture.push(copy);
    else if (kind === 'opening') {
      var wall = findWall(wallId);
      if (!wall) { setStatus('الجدار الأصلي للفتحة لم يعد موجوداً؛ انسخ فتحة أخرى.', true); return false; }
      var err = openingError(wall, null, copy.offset, copy.width, copy.height, copy.sill_height);
      if (err) { setStatus('لا مكان للفتحة المنسوخة على جدارها: ' + err, true); return false; }
      wall.openings = wall.openings || [];
      wall.openings.push(copy);
    }
    selected = { kind: kind, id: copy.id, wallId: wallId };
    return true;
  }
  function duplicateSelected() {
    if (!canManage) return;
    var obj = selectedObject();
    if (!obj) { setStatus('حدّد عنصراً أولاً لتكراره.', true); return; }
    var copy = cloneWithNewIds(selected.kind, obj, 0.3);
    if (selected.kind === 'opening') copy.offset = round3(copy.offset + copy.width + 0.1);
    pushHistory();
    if (!insertClone(selected.kind, copy, selected.wallId)) { undoStack.pop(); syncHistoryButtons(); render(); return; }
    markDirty(); render();
    setStatus('كُرّر العنصر وحُدّدت النسخة الجديدة (غير مقفلة). لا تنسَ الحفظ.');
  }
  function copySelected() {
    if (!canManage) return;
    var obj = selectedObject();
    if (!obj) { setStatus('حدّد عنصراً أولاً لنسخه.', true); return; }
    clipboard = { kind: selected.kind, wallId: selected.wallId, data: JSON.parse(JSON.stringify(obj)) };
    setStatus('نُسخ العنصر. الصقه بزر «لصق» أو Ctrl+V.');
  }
  function pasteClipboard() {
    if (!canManage) return;
    if (!clipboard) { setStatus('لا شيء منسوخ بعد؛ حدّد عنصراً واضغط «نسخ» أو Ctrl+C.', true); return; }
    var copy = cloneWithNewIds(clipboard.kind, clipboard.data, 0.3);
    if (clipboard.kind === 'opening') copy.offset = round3(copy.offset + copy.width + 0.1);
    pushHistory();
    if (!insertClone(clipboard.kind, copy, clipboard.wallId)) { undoStack.pop(); syncHistoryButtons(); render(); return; }
    markDirty(); render();
    setStatus('لُصق العنصر وحُدّدت النسخة الجديدة. لا تنسَ الحفظ.');
  }
  function rotateSelected(degrees) {
    if (!canManage || !selected || selected.kind !== 'furniture') {
      if (canManage) setStatus('التدوير لقطع الأثاث والسلم؛ حدّد قطعة أثاث أولاً.', true);
      return;
    }
    var f = findFurniture(selected.id);
    if (!f) return;
    if (f.locked) { setStatus('قطعة الأثاث مقفلة؛ افتح قفلها قبل تدويرها.', true); return; }
    pushHistory();
    f.rotation = normalizeRotation((f.rotation || 0) + degrees);
    markDirty(); render();
    setStatus('دُوّرت القطعة إلى ' + fmt(f.rotation) + ' درجة.');
  }
  function toggleLockSelected() {
    if (!canManage || !selected || (selected.kind !== 'furniture' && selected.kind !== 'room')) {
      if (canManage) setStatus('القفل للغرف وقطع الأثاث؛ حدّد غرفة أو قطعة أثاث أولاً.', true);
      return;
    }
    var obj = selectedObject();
    if (!obj) return;
    pushHistory();
    if (obj.locked) { if (selected.kind === 'room') delete obj.locked; else obj.locked = false; }
    else obj.locked = true;
    markDirty(); render();
    setStatus(obj.locked ? 'قُفل العنصر: لن يتحرك ولن يُحذف حتى تفتح قفله.' : 'فُتح قفل العنصر؛ يمكنك تحريكه وحذفه الآن.');
  }

  /* ---------- ready-made library ---------- */
  function visiblePlacement(width, depth) {
    var center = toWorld(stage.width() / 2, stage.height() / 2);
    var cascade = ((floor.rooms.length + floor.furniture.length) % 5) * 0.3;
    return {
      x: snap(center.x - width / 2 + cascade),
      y: snap(center.y - depth / 2 + cascade)
    };
  }
  function addPresetRoom(key) {
    if (!canManage) return;
    var preset = ROOM_PRESETS[key];
    if (!preset) return;
    var pos = visiblePlacement(preset.width, preset.depth);
    pushHistory();
    var room = {
      id: uid('room'), name: preset.name, x: pos.x, y: pos.y,
      width: preset.width, depth: preset.depth, height: floor.height
    };
    floor.rooms.push(room);
    selected = { kind: 'room', id: room.id };
    setTool('select');
    markDirty(); render();
    setStatus('أُضيفت «' + preset.name + '» (' + fmt(preset.width) + ' × ' + fmt(preset.depth) + ' م) في وسط العرض وحُدّدت. اسحبها لمكانها ثم احفظ.');
  }
  function addPresetFurniture(type) {
    if (!canManage) return;
    var meta = FURNITURE_TYPES[type];
    if (!meta) return;
    var pos = visiblePlacement(meta.width, meta.depth);
    pushHistory();
    var item = {
      id: uid(type), type: type, x: pos.x, y: pos.y,
      width: meta.width, depth: meta.depth, rotation: 0, locked: false, label: meta.label
    };
    floor.furniture.push(item);
    selected = { kind: 'furniture', id: item.id };
    plan.schema_version = 2;
    setTool('select');
    markDirty(); render();
    setStatus('أُضيفت «' + meta.label + '» (' + fmt(meta.width) + ' × ' + fmt(meta.depth) + ' م) في وسط العرض وحُدّدت. اسحبها أو دوّرها ثم احفظ.');
  }
  document.querySelectorAll('[data-add-room]').forEach(function (btn) {
    btn.addEventListener('click', function () { addPresetRoom(btn.dataset.addRoom); });
  });
  document.querySelectorAll('[data-add-furniture]').forEach(function (btn) {
    btn.addEventListener('click', function () { addPresetFurniture(btn.dataset.addFurniture); });
  });
  [['btn-duplicate', duplicateSelected], ['btn-copy', copySelected], ['btn-paste', pasteClipboard],
   ['btn-rotate45', function () { rotateSelected(45); }], ['btn-lock-toggle', toggleLockSelected]
  ].forEach(function (pair) {
    var el = document.getElementById(pair[0]);
    if (el) el.addEventListener('click', pair[1]);
  });

  function onElementClick(kind, id, wallId) {
    if (tool === 'delete') {
      selected = { kind: kind, id: id, wallId: wallId };
      deleteSelected();
      return;
    }
    if (tool === 'door' || tool === 'window') return; // handled by stage click on nearest wall
    selected = { kind: kind, id: id, wallId: wallId };
    render();
  }

  /* ---------- tools ---------- */
  function setTool(next) {
    tool = next;
    wallStart = null; roomStart = null;
    previewLayer.destroyChildren(); previewLayer.draw();
    document.querySelectorAll('.plan-tool').forEach(function (btn) {
      btn.classList.toggle('active', btn.dataset.tool === next);
      btn.setAttribute('aria-pressed', btn.dataset.tool === next ? 'true' : 'false');
    });
    hintEl.textContent = HINTS[next] || '';
    if (next === 'dimension') {
      showDims = !showDims;
      document.getElementById('toggle-dims').checked = showDims;
      setStatus(showDims ? 'الأبعاد ظاهرة بالمتر.' : 'أُخفيت الأبعاد.');
      setTool('select');
      return;
    }
    render();
  }
  document.querySelectorAll('.plan-tool').forEach(function (btn) {
    btn.addEventListener('click', function () { setTool(btn.dataset.tool); });
  });

  stage.on('mousedown touchstart', function () {
    var w = pointerWorld();
    if (tool === 'pan') {
      var p = stage.getPointerPosition();
      panning = { px: p.x, py: p.y, ox: view.ox, oy: view.oy };
    } else if (tool === 'room' && canManage) {
      roomStart = w;
    }
  });
  stage.on('mousemove touchmove', function () {
    var w = pointerWorld();
    if (panning) {
      var p = stage.getPointerPosition();
      view.ox = panning.ox + (p.x - panning.px);
      view.oy = panning.oy + (p.y - panning.py);
      render();
      return;
    }
    previewLayer.destroyChildren();
    if (tool === 'wall' && wallStart) {
      var a = toPx(wallStart.x, wallStart.y), b = toPx(w.x, w.y);
      previewLayer.add(new Konva.Line({ points: [a.x, a.y, b.x, b.y], stroke: COLORS.gold, strokeWidth: 3, dash: [6, 4] }));
      previewLayer.add(dimLabel((a.x + b.x) / 2, (a.y + b.y) / 2 - 16,
        fmt(Math.hypot(w.x - wallStart.x, w.y - wallStart.y)) + ' م'));
    } else if (tool === 'room' && roomStart) {
      var x = Math.min(roomStart.x, w.x), y = Math.min(roomStart.y, w.y);
      var width = Math.abs(w.x - roomStart.x), depth = Math.abs(w.y - roomStart.y);
      var tl = toPx(x, y);
      previewLayer.add(new Konva.Rect({
        x: tl.x, y: tl.y, width: width * view.scale, height: depth * view.scale,
        fill: COLORS.room, stroke: COLORS.gold, dash: [6, 4]
      }));
      previewLayer.add(dimLabel(tl.x + width * view.scale / 2, tl.y - 12, fmt(width) + ' × ' + fmt(depth) + ' م'));
    }
    previewLayer.draw();
  });
  stage.on('mouseup touchend', function () {
    panning = null;
    if (tool === 'room' && roomStart && canManage) {
      var w = pointerWorld();
      var x = Math.min(roomStart.x, w.x), y = Math.min(roomStart.y, w.y);
      var width = round3(Math.abs(w.x - roomStart.x)), depth = round3(Math.abs(w.y - roomStart.y));
      roomStart = null;
      previewLayer.destroyChildren(); previewLayer.draw();
      if (width < 0.5 || depth < 0.5) { setStatus('الغرفة صغيرة جداً؛ الحد الأدنى 0.50 × 0.50 م.', true); return; }
      pushHistory();
      var room = {
        id: uid('room'), name: 'غرفة ' + (floor.rooms.length + 1),
        x: round3(x), y: round3(y), width: width, depth: depth, height: floor.height
      };
      floor.rooms.push(room);
      selected = { kind: 'room', id: room.id };
      markDirty(); render();
      setStatus('أُنشئت «' + room.name + '» بمساحة ' + fmt(width * depth) + ' م². عدّل اسمها من الخصائص.');
    }
  });

  stage.on('click tap', function (e) {
    if (e.target !== stage && tool !== 'door' && tool !== 'window') return;
    var w = pointerWorld();
    if (!canManage) { selected = null; render(); return; }
    if (tool === 'select' && e.target === stage) { selected = null; render(); return; }
    if (tool === 'wall') {
      if (!wallStart) {
        wallStart = w;
        setStatus('نقطة بداية الجدار عند (' + fmt(w.x) + '، ' + fmt(w.y) + ') م — انقر نقطة النهاية.');
        return;
      }
      var length = Math.hypot(w.x - wallStart.x, w.y - wallStart.y);
      if (length < 0.1) { setStatus('طول الجدار يجب ألا يقل عن 0.10 م.', true); return; }
      pushHistory();
      var wall = {
        id: uid('wall'), x1: wallStart.x, y1: wallStart.y, x2: w.x, y2: w.y,
        height: floor.height, thickness: 0.2, openings: []
      };
      floor.walls.push(wall);
      wallStart = null;
      previewLayer.destroyChildren(); previewLayer.draw();
      selected = { kind: 'wall', id: wall.id };
      markDirty(); render();
      setStatus('أُنشئ جدار طوله ' + fmt(length) + ' م وسماكته 0.20 م.');
    } else if (tool === 'door' || tool === 'window') {
      var near = nearestWall(w);
      if (!near) { setStatus('انقر على جدار قائم أو قريباً منه لوضع الفتحة.', true); return; }
      var isDoor = tool === 'door';
      var op = {
        id: uid(isDoor ? 'door' : 'window'), type: tool,
        offset: 0, width: isDoor ? 0.9 : 1.2,
        height: isDoor ? 2.1 : 1.2, sill_height: isDoor ? 0 : 0.9
      };
      op.offset = snap(Math.max(0, near.along - op.width / 2));
      var err = openingError(near.wall, null, op.offset, op.width, op.height, op.sill_height);
      if (err) { setStatus(err, true); return; }
      pushHistory();
      near.wall.openings = near.wall.openings || [];
      near.wall.openings.push(op);
      selected = { kind: 'opening', id: op.id, wallId: near.wall.id };
      markDirty(); render();
      setStatus(isDoor ? 'أُضيف باب عرضه 0.90 م على الجدار.' : 'أُضيفت نافذة عرضها 1.20 م وبدايتها 0.90 م.');
    }
  });

  stage.on('wheel', function (e) {
    e.evt.preventDefault();
    var p = stage.getPointerPosition();
    var before = toWorld(p.x, p.y);
    view.scale = Math.max(8, Math.min(160, view.scale * (e.evt.deltaY < 0 ? 1.1 : 0.9)));
    view.ox = p.x - before.x * view.scale;
    view.oy = p.y - before.y * view.scale;
    render();
  });

  /* ---------- toolbar ---------- */
  function zoomBy(factor) {
    var cx = stage.width() / 2, cy = stage.height() / 2;
    var before = toWorld(cx, cy);
    view.scale = Math.max(8, Math.min(160, view.scale * factor));
    view.ox = cx - before.x * view.scale;
    view.oy = cy - before.y * view.scale;
    render();
  }
  document.getElementById('btn-zoom-in').addEventListener('click', function () { zoomBy(1.2); });
  document.getElementById('btn-zoom-out').addEventListener('click', function () { zoomBy(0.85); });
  document.getElementById('btn-fit').addEventListener('click', function () {
    var points = [];
    floor.walls.forEach(function (w) { points.push([w.x1, w.y1], [w.x2, w.y2]); });
    floor.rooms.forEach(function (r) { points.push([r.x, r.y], [r.x + r.width, r.y + r.depth]); });
    floor.furniture.forEach(function (f) { points.push([f.x, f.y], [f.x + f.width, f.y + f.depth]); });
    if (points.length === 0) { view = { scale: 40, ox: 70, oy: 60 }; render(); return; }
    var xs = points.map(function (p) { return p[0]; }), ys = points.map(function (p) { return p[1]; });
    var minX = Math.min.apply(null, xs), maxX = Math.max.apply(null, xs);
    var minY = Math.min.apply(null, ys), maxY = Math.max.apply(null, ys);
    view.scale = Math.max(8, Math.min(120,
      (stage.width() - 100) / Math.max(1, maxX - minX),
      (stage.height() - 100) / Math.max(1, maxY - minY)));
    view.ox = 50 - minX * view.scale;
    view.oy = 50 - minY * view.scale;
    render();
  });
  document.getElementById('toggle-grid').addEventListener('change', function (e) { showGrid = e.target.checked; render(); });
  document.getElementById('toggle-dims').addEventListener('change', function (e) { showDims = e.target.checked; render(); });
  document.getElementById('snap-select').addEventListener('change', function (e) { snapStep = parseFloat(e.target.value); });

  function undo() {
    if (undoStack.length === 0) return;
    redoStack.push(JSON.stringify(plan));
    restoreFrom(undoStack.pop());
    markDirty(); syncHistoryButtons();
  }
  function redo() {
    if (redoStack.length === 0) return;
    undoStack.push(JSON.stringify(plan));
    restoreFrom(redoStack.pop());
    markDirty(); syncHistoryButtons();
  }
  document.getElementById('btn-undo').addEventListener('click', undo);
  document.getElementById('btn-redo').addEventListener('click', redo);

  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'select' || tag === 'textarea') return;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); undo(); }
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); }
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(); }
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'c') { e.preventDefault(); copySelected(); }
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'v') { e.preventDefault(); pasteClipboard(); }
    else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'd') { e.preventDefault(); duplicateSelected(); }
    else if (e.key.toLowerCase() === 'r' && selected && selected.kind === 'furniture') { rotateSelected(45); }
    else if (e.key === 'Delete' || e.key === 'Backspace') { deleteSelected(); }
    else if (e.key === 'Escape') { wallStart = null; roomStart = null; previewLayer.destroyChildren(); previewLayer.draw(); }
  });

  function save() {
    if (!canManage || saving) return; // prevent duplicate submit while in flight
    saving = true;
    var btn = document.getElementById('btn-save');
    var originalBtnHtml = btn ? btn.innerHTML : '';
    var scrollX = window.scrollX, scrollY = window.scrollY;
    var keepSelected = selected ? Object.assign({}, selected) : null;
    var hasFurniture = plan.floors.some(function (fl) { return (fl.furniture || []).length > 0; });
    plan.schema_version = hasFurniture ? 2 : (plan.schema_version === 2 ? 2 : 1);
    if (btn) {
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      btn.innerHTML = '<span class="spinner-border spinner-border-sm ms-1" role="status" aria-hidden="true"></span>جارٍ الحفظ…';
    }
    setStatus('جارٍ حفظ المخطط والتحقق منه في الخادم…');
    var body = new URLSearchParams();
    body.set('_csrf_token', root.dataset.csrf);
    body.set('plan_id', root.dataset.planId);
    body.set('plan_data', JSON.stringify(plan));
    fetch(root.dataset.saveUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString(),
      credentials: 'same-origin'
    }).then(function (res) {
      return res.json().then(function (data) { return { ok: res.ok, data: data }; });
    }).then(function (result) {
      if (result.ok && result.data.ok) {
        dirty = false;
        document.getElementById('plan-version').textContent = result.data.version;
        setStatus(result.data.message + ' الأبعاد محفوظة بالمتر كما هي.');
      } else {
        setStatus(result.data.message || 'تعذر حفظ المخطط.', true);
      }
    }).catch(function () {
      setStatus('تعذر الاتصال بالخادم؛ تعديلاتك ما تزال في المحرر ولم تُحفظ.', true);
    }).finally(function () {
      saving = false;
      if (btn) {
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        btn.innerHTML = originalBtnHtml;
      }
      // AJAX save never reloads the page; restore scroll + selection explicitly
      // in case anything (focus, layout) shifted them while saving.
      selected = keepSelected;
      window.scrollTo(scrollX, scrollY);
    });
  }
  var saveBtn = document.getElementById('btn-save');
  if (saveBtn) saveBtn.addEventListener('click', save);
  window.addEventListener('beforeunload', function (e) {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(resize, 120);
  });

  syncHistoryButtons();
  resize();
  if (!canManage) setStatus('وضع العرض فقط: لا تملك صلاحية تعديل المخططات.', true);
})();
