<?php /** @var string $basePath @var array $project @var array $plan @var ?array $design @var ?string $success @var ?string $error */
$planJson = json_encode(json_decode((string) $plan['plan_data'], true), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$designJson = json_encode($design ?? null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>العرض ثلاثي الأبعاد — <?= e($plan['name']) ?></h2>
    <p><?= e($project['name']) ?> · إصدار المخطط <span class="num" id="plan-3d-version"><?= e($plan['current_version']) ?></span>.
    النموذج مبني من بيانات JSON المخطط المحفوظة نفسها التي يحررها محرر 2D: نفس أبعاد الجدران ومواقعها وسماكاتها وارتفاعات الطوابق ومواقع الفتحات، بالمتر.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary px-3 py-2" href="<?= e($basePath) ?>/plans/tour?id=<?= e($plan['id']) ?>"><i class="bi bi-play-circle ms-1" aria-hidden="true"></i> شاهد منزلك الآن</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans/editor?id=<?= e($plan['id']) ?>"><i class="bi bi-rulers ms-1" aria-hidden="true"></i> محرر 2D</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/calculations?project_id=<?= e($project['id']) ?>&plan_id=<?= e($plan['id']) ?>"><i class="bi bi-calculator ms-1" aria-hidden="true"></i> الحسابات وBOQ</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans?project_id=<?= e($project['id']) ?>">المخططات</a>
  </div>
</section>

<div class="alert alert-warning" role="note">
  <i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i>
  <strong>تنبيه مسؤولية هندسية:</strong> هذا العرض والحسابات المرتبطة به تقديرية للمساعدة في التخطيط فقط،
  وليست تصاميم تنفيذية للأساسات أو الأعمدة أو الكمرات أو التسليح. اعتماد التصميم الإنشائي النهائي يتطلب مراجعة مهندس مدني مختص.
</div>

<section class="panel plan-3d-panel" id="plan-3d" data-data-url="<?= e($basePath) ?>/plans/data?id=<?= e($plan['id']) ?>">
  <div class="plan-3d-toolbar">
    <div class="d-flex gap-3 flex-wrap align-items-center">
      <label class="plan-check"><input type="checkbox" data-toggle-group="walls" checked> الجدران</label>
      <label class="plan-check"><input type="checkbox" data-toggle-group="floors" checked> الأرضيات</label>
      <label class="plan-check"><input type="checkbox" data-toggle-group="openings" checked> الأبواب والنوافذ</label>
      <label class="plan-check"><input type="checkbox" data-toggle-group="furniture" checked> الأثاث</label>
      <label class="plan-check"><input type="checkbox" data-toggle-group="roofs"> السقف</label>
      <label class="plan-check"><input type="checkbox" data-toggle-group="grid" checked> الشبكة</label>
      <label class="plan-check">الطابق
        <select id="plan-3d-floor" class="form-select form-select-sm" style="width:auto" aria-label="اختيار الطابق المعروض">
          <option value="all">كل الطوابق</option>
        </select>
      </label>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <button type="button" class="btn btn-sm btn-outline-primary px-3" id="plan-3d-interior">
        <i class="bi bi-door-open ms-1" aria-hidden="true"></i> كاميرا داخلية
      </button>
      <button type="button" class="btn btn-sm btn-outline-primary px-3" id="plan-3d-exterior">
        <i class="bi bi-building ms-1" aria-hidden="true"></i> عرض خارجي
      </button>
      <button type="button" class="btn btn-sm btn-primary px-3" id="plan-3d-rebuild">
        <i class="bi bi-arrow-repeat ms-1" aria-hidden="true"></i> إعادة البناء من أحدث إصدار محفوظ
      </button>
    </div>
  </div>
  <div id="plan-3d-canvas" class="plan-3d-canvas" role="img" aria-label="نموذج ثلاثي الأبعاد للمخطط"></div>
  <p class="plan-3d-status" id="plan-3d-status" role="status">اسحب للتدوير، وعجلة الفأرة أو القرص للتكبير، والسحب بالزر الأيمن لتحريك العرض.</p>
  <p class="text-muted mb-0" id="plan-3d-stats"></p>
  <p class="text-muted mb-0">
    مطابقة 2D و3D: محور x في المخطط يقابل x في النموذج، ومحور y في المخطط (للأسفل) يقابل العمق z،
    ومنسوب الطابق وارتفاع الجدار يرتفعان رأسياً. سماكة البلاطة والسقف في العرض بصرية فقط (0.15 م) ولا تدخل في أي حساب كميات.
  </p>
</section>

<script type="application/json" id="plan-3d-data"><?= $planJson ?></script>
<script>window.BUNYAN_DESIGN = <?= $designJson ?>;</script>
<script src="<?= e($basePath) ?>/assets/vendor/gsap/gsap.min.js"></script>
<script type="importmap">
{"imports": {"three": "<?= e($basePath) ?>/assets/vendor/three/three.module.js"}}
</script>
<script type="module" src="<?= e($basePath) ?>/assets/js/plan-3d.js"></script>
