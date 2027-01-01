<?php /** @var string $basePath @var array $project @var array $plan @var ?array $design @var string $csrfToken @var ?string $success @var ?string $error */
$planJson = json_encode(json_decode((string) $plan['plan_data'], true), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$designJson = json_encode($design ?? null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$tourMeta = [
    'projectName' => $project['name'] ?? '',
    'planName' => $plan['name'] ?? '',
    'location' => $project['location'] ?? null,
    'landLength' => isset($project['land_length']) && $project['land_length'] !== null ? (float) $project['land_length'] : null,
    'landWidth' => isset($project['land_width']) && $project['land_width'] !== null ? (float) $project['land_width'] : null,
    'landArea' => isset($project['land_area']) && $project['land_area'] !== null ? (float) $project['land_area'] : null,
    'buildingArea' => isset($project['building_area']) && $project['building_area'] !== null ? (float) $project['building_area'] : null,
    'floorsCount' => isset($project['floors_count']) && $project['floors_count'] !== null ? (int) $project['floors_count'] : null,
];
$tourMetaJson = json_encode($tourMeta, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>شاهد منزلك الآن <span class="text-muted" lang="en" dir="ltr">| Watch My Home</span></h2>
    <p><?= e($project['name']) ?> · <?= e($plan['name']) ?> · إصدار المخطط <span class="num"><?= e($plan['current_version']) ?></span>.
    جولة سينمائية تفاعلية داخل المتصفح مبنية من بيانات مخططك المحفوظة نفسها: الأرض، الجدران، الفتحات، التشطيبات، الأثاث، ثم الغرف غرفةً غرفة.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans/3d?id=<?= e($plan['id']) ?>"><i class="bi bi-box ms-1" aria-hidden="true"></i> العرض ثلاثي الأبعاد</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans/editor?id=<?= e($plan['id']) ?>"><i class="bi bi-rulers ms-1" aria-hidden="true"></i> محرر 2D</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans?project_id=<?= e($project['id']) ?>">المخططات</a>
  </div>
</section>

<style>
.plan-tour-stage{position:relative;border:1px solid var(--bunyan-border,#e3dccb);border-radius:14px;overflow:hidden;background:#F7F5EF}
.plan-tour-stage:fullscreen{border-radius:0}
.plan-tour-canvas{height:min(72vh,680px);min-height:420px}
.plan-tour-stage:fullscreen .plan-tour-canvas{height:100vh}
.plan-tour-canvas canvas{display:block;width:100%}
.plan-tour-caption{position:absolute;top:1rem;inset-inline-start:1rem;max-width:min(430px,calc(100% - 2rem));background:rgba(24,61,50,.88);color:#F7F5EF;border:1px solid rgba(201,155,82,.55);border-radius:12px;padding:.85rem 1.05rem;pointer-events:none;box-shadow:0 10px 30px rgba(24,61,50,.28)}
.plan-tour-caption h3{margin:0 0 .3rem;font-size:1.28rem;font-weight:700;color:#fff}
.plan-tour-caption p{margin:0;font-size:.95rem;line-height:1.75;color:#EDE6D6}
.plan-tour-caption .plan-tour-kicker{color:#C99B52;font-weight:700;font-size:.8rem;letter-spacing:.02em}
.plan-tour-summary{position:absolute;inset-inline:1rem;bottom:5.4rem;margin-inline:auto;max-width:560px;background:rgba(247,245,239,.96);color:#183D32;border:1px solid #C99B52;border-radius:14px;padding:1rem 1.2rem;text-align:center;box-shadow:0 14px 36px rgba(24,61,50,.25)}
.plan-tour-summary h3{margin:0 0 .4rem;font-weight:800}
.plan-tour-summary p{margin:0;line-height:1.9}
.plan-tour-controls{position:absolute;inset-inline:0;bottom:0;display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:center;padding:.65rem .8rem;background:linear-gradient(transparent,rgba(24,61,50,.82) 38%)}
.plan-tour-controls .btn{min-height:42px}
.plan-tour-progress{position:absolute;inset-inline:0;bottom:0;height:4px;background:rgba(247,245,239,.35)}
.plan-tour-progress-fill{height:100%;width:0;background:#C99B52;transition:width .25s linear}
.plan-tour-scenes{display:flex;flex-wrap:wrap;gap:.45rem;margin:.8rem 0 .2rem}
.plan-tour-chip{border:1px solid var(--bunyan-border,#e3dccb);background:#fff;color:#183D32;border-radius:999px;padding:.42rem .85rem;font-weight:600;font-size:.9rem;cursor:pointer;min-height:40px}
.plan-tour-chip:hover{border-color:#C99B52}
.plan-tour-chip.active{background:#183D32;color:#F7F5EF;border-color:#183D32}
.plan-tour-chip.done{background:#EFE6D2}
.plan-tour-speed{display:inline-flex;align-items:center;gap:.45rem;color:#F7F5EF;font-weight:600;font-size:.9rem}
.plan-tour-speed input[type=range]{width:110px;accent-color:#C99B52}
@media (max-width:640px){.plan-tour-canvas{min-height:340px;height:62vh}.plan-tour-caption{top:.6rem;inset-inline-start:.6rem;padding:.65rem .8rem}.plan-tour-caption h3{font-size:1.05rem}}
</style>

<section class="panel plan-3d-panel" id="plan-tour" data-csrf="<?= e($csrfToken) ?>">
  <div class="plan-tour-stage" id="plan-tour-stage">
    <div id="plan-tour-canvas" class="plan-tour-canvas" role="img" aria-label="جولة سينمائية ثلاثية الأبعاد في المنزل"></div>
    <div class="plan-tour-caption" aria-live="polite">
      <div class="plan-tour-kicker" id="plan-tour-scene-kicker">جولة منزلك</div>
      <h3 id="plan-tour-scene-title">شاهد منزلك الآن</h3>
      <p id="plan-tour-scene-text">اضغط تشغيل لبدء الجولة من الأرض حتى آخر غرفة.</p>
    </div>
    <div class="plan-tour-summary" id="plan-tour-summary" hidden>
      <h3 id="plan-tour-summary-title"></h3>
      <p id="plan-tour-summary-text"></p>
    </div>
    <div class="plan-tour-controls">
      <button type="button" class="btn btn-sm btn-primary px-3" id="plan-tour-play">
        <i class="bi bi-play-fill ms-1" aria-hidden="true"></i><span>تشغيل الجولة</span>
      </button>
      <button type="button" class="btn btn-sm btn-light px-3" id="plan-tour-prev">
        <i class="bi bi-skip-forward-fill ms-1" aria-hidden="true"></i> السابق
      </button>
      <button type="button" class="btn btn-sm btn-light px-3" id="plan-tour-next">
        التالي <i class="bi bi-skip-backward-fill me-1" aria-hidden="true"></i>
      </button>
      <button type="button" class="btn btn-sm btn-light px-3" id="plan-tour-restart">
        <i class="bi bi-arrow-counterclockwise ms-1" aria-hidden="true"></i> إعادة
      </button>
      <label class="plan-tour-speed">السرعة
        <input type="range" id="plan-tour-speed" min="0.5" max="2" step="0.25" value="1" aria-label="سرعة الجولة">
        <span id="plan-tour-speed-label" class="num">1×</span>
      </label>
      <button type="button" class="btn btn-sm btn-light px-3" id="plan-tour-fullscreen">
        <i class="bi bi-fullscreen ms-1" aria-hidden="true"></i> ملء الشاشة
      </button>
    </div>
    <div class="plan-tour-progress" aria-hidden="true"><div class="plan-tour-progress-fill" id="plan-tour-progress-fill"></div></div>
  </div>
  <nav class="plan-tour-scenes" id="plan-tour-scenes" aria-label="مشاهد الجولة"></nav>
  <p class="plan-3d-status" id="plan-tour-status" role="status">الجولة تعمل داخل متصفحك من بيانات المخطط الحقيقية — ليست ملف فيديو. يمكنك إيقافها مؤقتاً أو القفز لأي مشهد، وسحب النموذج للنظر حولك في أي لحظة.</p>
  <p class="text-muted mb-0">
    تنبيه: عرض تقديري للمساعدة في التخطيط والتصور فقط، وليس تصميماً تنفيذياً. اعتماد التصميم النهائي يتطلب مراجعة مهندس مدني مختص.
  </p>
</section>

<script type="application/json" id="plan-tour-data"><?= $planJson ?></script>
<script type="application/json" id="plan-tour-meta"><?= $tourMetaJson ?></script>
<script>window.BUNYAN_DESIGN = <?= $designJson ?>;</script>
<script src="<?= e($basePath) ?>/assets/vendor/gsap/gsap.min.js"></script>
<script type="importmap">
{"imports": {"three": "<?= e($basePath) ?>/assets/vendor/three/three.module.js"}}
</script>
<script type="module" src="<?= e($basePath) ?>/assets/js/plan-tour.js"></script>
