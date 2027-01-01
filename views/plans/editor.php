<?php /** @var string $basePath @var array $project @var array $plan @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */
$planJson = json_encode(json_decode((string) $plan['plan_data'], true), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<style>
/* Plan editor element library (scoped; identity #183D32/#C99B52/#F7F5EF) */
.plan-library{background:#F7F5EF;border:1px solid #E3DFD2;border-radius:12px;padding:.7rem .8rem;margin-bottom:.6rem}
.plan-library h3{font-size:.95rem;font-weight:700;color:#183D32;margin:0 0 .5rem}
.plan-library-group{display:flex;flex-wrap:wrap;gap:.45rem;align-items:center;margin-bottom:.45rem}
.plan-library-group:last-child{margin-bottom:0}
.plan-library-label{font-weight:700;color:#183D32;font-size:.85rem;min-width:6.5rem}
.plan-lib-btn{display:inline-flex;align-items:center;gap:.4rem;min-height:44px;padding:.45rem .8rem;border:1px solid #C99B52;border-radius:10px;background:#fff;color:#183D32;font-weight:600;font-size:.9rem;cursor:pointer}
.plan-lib-btn small{color:#8A7A52;font-weight:500;font-variant-numeric:tabular-nums}
.plan-lib-btn:hover:not(:disabled){background:#183D32;color:#F7F5EF}
.plan-lib-btn:hover:not(:disabled) small{color:#C99B52}
.plan-lib-btn:focus-visible{outline:2px solid #C99B52;outline-offset:2px}
.plan-lib-btn:disabled{opacity:.45;cursor:not-allowed}
.plan-lib-action{border-color:#183D32}
.plan-props .plan-action-row{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.6rem}
.plan-props .plan-action-row .btn{min-height:44px;flex:1 1 auto}
.plan-field input[type="checkbox"]{width:22px;height:22px;accent-color:#183D32}
#btn-save[aria-busy="true"]{opacity:.75;pointer-events:none}
@media (max-width:640px){.plan-library-label{min-width:100%}.plan-lib-btn{flex:1 1 42%;justify-content:center}}
</style>

<h2 class="visually-hidden">محرر المخطط ثنائي الأبعاد</h2>
<div class="plan-editor" id="plan-editor"
     data-plan-id="<?= e($plan['id']) ?>"
     data-save-url="<?= e($basePath) ?>/plans/save"
     data-csrf="<?= e($csrfToken) ?>"
     data-can-manage="<?= $canManage ? '1' : '0' ?>">
  <div class="plan-topbar">
    <div class="plan-title">
      <strong><?= e($plan['name']) ?></strong>
      <small><?= e($project['name']) ?><?= $plan['floor_name'] ? ' · ' . e($plan['building_name'] . ' — ' . $plan['floor_name']) : '' ?>
        · الإصدار <span class="num" id="plan-version"><?= e($plan['current_version']) ?></span></small>
    </div>
    <div class="plan-actions">
      <button type="button" class="btn btn-sm btn-outline-primary" id="btn-undo" title="تراجع (Ctrl+Z)" aria-label="تراجع"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btn-redo" title="إعادة (Ctrl+Y)" aria-label="إعادة"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
      <span class="plan-sep" aria-hidden="true"></span>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btn-zoom-out" title="تصغير" aria-label="تصغير العرض"><i class="bi bi-zoom-out" aria-hidden="true"></i></button>
      <span class="num plan-zoom" id="zoom-label">100%</span>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btn-zoom-in" title="تكبير" aria-label="تكبير العرض"><i class="bi bi-zoom-in" aria-hidden="true"></i></button>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btn-fit" title="ملاءمة العرض" aria-label="ملاءمة العرض"><i class="bi bi-fullscreen" aria-hidden="true"></i></button>
      <span class="plan-sep" aria-hidden="true"></span>
      <label class="plan-check"><input type="checkbox" id="toggle-grid" checked> الشبكة</label>
      <label class="plan-check"><input type="checkbox" id="toggle-dims" checked> الأبعاد</label>
      <label class="plan-snap">التقاط
        <select id="snap-select" class="form-select form-select-sm">
          <option value="0">بدون</option>
          <option value="0.1" selected>0.1 م</option>
          <option value="0.5">0.5 م</option>
        </select>
      </label>
      <a class="btn btn-sm btn-outline-primary" href="<?= e($basePath) ?>/plans/versions?id=<?= e($plan['id']) ?>"><i class="bi bi-clock-history ms-1" aria-hidden="true"></i>الإصدارات</a>
      <a class="btn btn-sm btn-outline-primary" href="<?= e($basePath) ?>/plans?project_id=<?= e($project['id']) ?>">المخططات</a>
      <?php if ($canManage): ?>
        <button type="button" class="btn btn-sm btn-primary px-3" id="btn-save" aria-label="حفظ المخطط دون إعادة تحميل الصفحة"><i class="bi bi-save ms-1" aria-hidden="true"></i>حفظ</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="plan-status" id="plan-status" role="status">الوحدة: المتر · الأصل أعلى اليسار · x لليمين وy للأسفل. اختر أداة وابدأ الرسم.</div>


  <section class="plan-library" aria-label="مكتبة العناصر الجاهزة">
    <h3><i class="bi bi-grid-1x2 ms-1" aria-hidden="true"></i>مكتبة العناصر الجاهزة — انقر لإضافة العنصر في وسط العرض الحالي وتحديده فوراً</h3>
    <div class="plan-library-group" role="group" aria-label="غرف جاهزة">
      <span class="plan-library-label">غرف جاهزة:</span>
      <?php foreach ([
          ['bedroom', 'غرفة نوم', '4×3.5 م', 'bi-door-closed'],
          ['majlis', 'مجلس', '5×4 م', 'bi-people'],
          ['living', 'صالة', '5×4.5 م', 'bi-tv'],
          ['kitchen', 'مطبخ', '3.5×3 م', 'bi-cup-hot'],
          ['bathroom', 'حمام', '2.5×2 م', 'bi-droplet'],
      ] as [$key, $label, $dims, $icon]): ?>
        <button type="button" class="plan-lib-btn" data-add-room="<?= e($key) ?>" <?= $canManage ? '' : 'disabled' ?>
                aria-label="إضافة <?= e($label) ?> بأبعاد <?= e($dims) ?>"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i><?= e($label) ?> <small><?= e($dims) ?></small></button>
      <?php endforeach; ?>
    </div>
    <div class="plan-library-group" role="group" aria-label="أثاث وعناصر جاهزة">
      <span class="plan-library-label">أثاث وعناصر:</span>
      <?php foreach ([
          ['stair', 'سلم', '1×3.5 م', 'bi-ladder'],
          ['sofa', 'كنبة', '2.2×0.95 م', 'bi-lamp'],
          ['armchair', 'كرسي مفرد', '0.85×0.85 م', 'bi-lamp'],
          ['chair', 'كرسي', '0.5×0.5 م', 'bi-person'],
          ['bed', 'سرير', '1.6×2.1 م', 'bi-moon'],
          ['dining_table', 'طاولة طعام', '1.6×0.9 م', 'bi-table'],
          ['table', 'طاولة', '1.2×0.7 م', 'bi-table'],
          ['wardrobe', 'خزانة', '1.8×0.6 م', 'bi-archive'],
          ['desk', 'مكتب', '1.4×0.7 م', 'bi-laptop'],
          ['kitchen_counter', 'وحدة مطبخ', '2.4×0.65 م', 'bi-cup-hot'],
          ['bathroom_fixture', 'تجهيزة حمام', '1.7×0.75 م', 'bi-droplet'],
          ['tv_unit', 'وحدة تلفاز', '1.8×0.45 م', 'bi-tv'],
          ['rug', 'سجادة', '2.4×1.7 م', 'bi-square'],
      ] as [$key, $label, $dims, $icon]): ?>
        <button type="button" class="plan-lib-btn" data-add-furniture="<?= e($key) ?>" <?= $canManage ? '' : 'disabled' ?>
                aria-label="إضافة <?= e($label) ?> بأبعاد <?= e($dims) ?>"><i class="bi <?= e($icon) ?>" aria-hidden="true"></i><?= e($label) ?> <small><?= e($dims) ?></small></button>
      <?php endforeach; ?>
    </div>
    <div class="plan-library-group" role="group" aria-label="إجراءات العنصر المحدد">
      <span class="plan-library-label">العنصر المحدد:</span>
      <button type="button" class="plan-lib-btn plan-lib-action" id="btn-duplicate" <?= $canManage ? '' : 'disabled' ?> aria-label="تكرار العنصر المحدد"><i class="bi bi-files" aria-hidden="true"></i>تكرار</button>
      <button type="button" class="plan-lib-btn plan-lib-action" id="btn-copy" <?= $canManage ? '' : 'disabled' ?> aria-label="نسخ العنصر المحدد (Ctrl+C)"><i class="bi bi-clipboard" aria-hidden="true"></i>نسخ</button>
      <button type="button" class="plan-lib-btn plan-lib-action" id="btn-paste" <?= $canManage ? '' : 'disabled' ?> aria-label="لصق العنصر المنسوخ (Ctrl+V)"><i class="bi bi-clipboard-plus" aria-hidden="true"></i>لصق</button>
      <button type="button" class="plan-lib-btn plan-lib-action" id="btn-rotate45" <?= $canManage ? '' : 'disabled' ?> aria-label="تدوير العنصر المحدد 45 درجة"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>تدوير 45°</button>
      <button type="button" class="plan-lib-btn plan-lib-action" id="btn-lock-toggle" <?= $canManage ? '' : 'disabled' ?> aria-label="قفل العنصر المحدد أو فتح قفله"><i class="bi bi-lock" aria-hidden="true"></i>قفل / فتح</button>
    </div>
    <?php if (!$canManage): ?><p class="mb-0 mt-1"><small>وضع العرض فقط: المكتبة معطلة لأنك لا تملك صلاحية تعديل المخططات.</small></p><?php endif; ?>
  </section>

  <div class="plan-workspace">
    <nav class="plan-tools" aria-label="أدوات الرسم">
      <button type="button" class="plan-tool active" data-tool="select" aria-pressed="true"><i class="bi bi-cursor" aria-hidden="true"></i><span>تحديد</span></button>
      <button type="button" class="plan-tool" data-tool="wall" aria-pressed="false"><i class="bi bi-slash-lg" aria-hidden="true"></i><span>جدار</span></button>
      <button type="button" class="plan-tool" data-tool="room" aria-pressed="false"><i class="bi bi-square" aria-hidden="true"></i><span>غرفة</span></button>
      <button type="button" class="plan-tool" data-tool="door" aria-pressed="false"><i class="bi bi-door-open" aria-hidden="true"></i><span>باب</span></button>
      <button type="button" class="plan-tool" data-tool="window" aria-pressed="false"><i class="bi bi-window" aria-hidden="true"></i><span>نافذة</span></button>
      <button type="button" class="plan-tool" data-tool="dimension" aria-pressed="false"><i class="bi bi-rulers" aria-hidden="true"></i><span>الأبعاد</span></button>
      <button type="button" class="plan-tool" data-tool="pan" aria-pressed="false"><i class="bi bi-arrows-move" aria-hidden="true"></i><span>تحريك العرض</span></button>
      <button type="button" class="plan-tool danger" data-tool="delete" aria-pressed="false"><i class="bi bi-trash" aria-hidden="true"></i><span>حذف</span></button>
    </nav>

    <div class="plan-canvas-wrap">
      <div id="plan-canvas" role="img" aria-label="مساحة رسم المخطط بالمتر. استخدم الأدوات لرسم الجدران والغرف، أو أضف غرفاً وأثاثاً جاهزاً من المكتبة، وعدّل أبعاد العنصر المحدد من لوحة الخصائص."></div>
      <div class="plan-hint" id="plan-hint">أداة التحديد: اسحب العناصر لتحريكها، واسحب أطراف الجدار لتعديله.</div>
    </div>

    <aside class="plan-props" aria-label="خصائص العنصر المحدد">
      <h3>الخصائص</h3>
      <div id="props-body">
        <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-cursor" aria-hidden="true"></i></span>
          <p>لم يُحدد عنصر بعد. انقر جداراً أو غرفة أو فتحة أو قطعة أثاث لتعديل أبعادها بالمتر هنا، أو أضف عنصراً جاهزاً من المكتبة أعلاه.</p></div>
      </div>
      <div class="plan-summary" id="plan-summary"></div>
    </aside>
  </div>
</div>

<script type="application/json" id="plan-data"><?= $planJson ?></script>
<script src="<?= e($basePath) ?>/assets/vendor/konva/konva.min.js"></script>
<script src="<?= e($basePath) ?>/assets/js/plan-editor.js"></script>
