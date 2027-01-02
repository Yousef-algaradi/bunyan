<?php
/** @var array $project @var int $planId @var array $builderData */
$builderData['planId'] ??= $planId;
$builderData['basePath'] ??= ($basePath ?? '');
$builderJson = json_encode($builderData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$basePath = (string) ($builderData['basePath'] ?? '');
$projectId = (int) ($project['id'] ?? ($builderData['project']['id'] ?? 0));
?>
<div class="b-app" id="builder-app">
  <header class="b-topbar">
    <a class="b-icon-btn" href="<?= e($basePath) ?>/builder" aria-label="عودة إلى بيوتك">
      <i class="bi bi-arrow-right" aria-hidden="true"></i>
    </a>
    <div class="b-topbar-title">
      <strong><?= e($project['name'] ?? 'بيتي') ?></strong>
      <small class="b-save-state" data-save-state role="status" aria-live="polite">محفوظ ✓</small>
    </div>
    <button type="button" class="b-price-pill" data-open-price aria-label="السعر النهائي التقديري — اضغط للتفصيل">
      <span class="b-price-pill-label">السعر النهائي التقديري</span>
      <span class="b-price-pill-value"><span class="num" data-price-value>—</span> <small>ر.ي</small></span>
      <span class="b-price-delta" data-price-delta hidden></span>
    </button>
  </header>

  <div class="b-stage-wrap">
    <section class="b-stage" aria-label="مشهد البيت">
      <div class="b-canvas" id="builder-canvas" role="img" aria-label="نموذج ثلاثي الأبعاد مقطوع لبيتك — اسحب للتدوير"></div>
      <div class="b-plan2d" id="builder-plan2d" hidden>
        <div class="b-plan2d-scroll" data-plan2d-scroll></div>
        <p class="b-plan2d-hint">اسحب الغرفة أو القطعة لنقلها، واسحب المقبض الذهبي لتكبير الغرفة.</p>
      </div>

      <div class="b-floor-tabs" data-floor-tabs role="tablist" aria-label="الأدوار"></div>

      <div class="b-stage-tools" role="group" aria-label="أدوات العرض">
        <button type="button" class="b-tool" data-view-toggle aria-pressed="false" aria-label="تبديل بين المنظور ثلاثي الأبعاد والمخطط">
          <i class="bi bi-layout-split" aria-hidden="true"></i><span data-view-toggle-label>المخطط 2D</span>
        </button>
        <button type="button" class="b-tool" data-explode aria-pressed="false" aria-label="فكّك البناء إلى طبقات">
          <i class="bi bi-layers" aria-hidden="true"></i><span>فكّك البناء</span>
        </button>
        <button type="button" class="b-tool" data-night aria-pressed="false" aria-label="تبديل الليل والنهار">
          <i class="bi bi-moon-stars" aria-hidden="true"></i><span data-night-label>ليل</span>
        </button>
        <button type="button" class="b-tool" data-reset-view aria-label="إعادة العرض إلى الزاوية الافتراضية">
          <i class="bi bi-crosshair" aria-hidden="true"></i><span>إعادة العرض</span>
        </button>
      </div>

      <p class="b-measure" data-measure role="status" aria-live="polite" hidden></p>
      <p class="b-stage-status" data-stage-status role="status" aria-live="polite"></p>
    </section>

    <aside class="b-panel" aria-label="لوحة البناء">
      <nav class="b-tabs" role="tablist" aria-label="أقسام اللوحة">
        <button type="button" role="tab" data-tab="rooms" aria-selected="true"><i class="bi bi-door-open" aria-hidden="true"></i> الغرف</button>
        <button type="button" role="tab" data-tab="furniture" aria-selected="false"><i class="bi bi-lamp" aria-hidden="true"></i> الأثاث</button>
        <button type="button" role="tab" data-tab="colors" aria-selected="false"><i class="bi bi-palette" aria-hidden="true"></i> الألوان</button>
        <button type="button" role="tab" data-tab="price" aria-selected="false"><i class="bi bi-cash-stack" aria-hidden="true"></i> السعر</button>
      </nav>

      <div class="b-tab-panels">
        <section data-panel="rooms" role="tabpanel" aria-label="الغرف">
          <div data-room-editor></div>
          <h3 class="b-panel-h">أضف غرفة</h3>
          <p class="b-panel-hint">لمسة واحدة وتظهر في أكبر فراغ متاح، ثم حرّكها من المخطط.</p>
          <div class="b-chip-grid" data-room-types></div>
        </section>

        <section data-panel="furniture" role="tabpanel" aria-label="الأثاث" hidden>
          <div data-furniture-editor></div>
          <h3 class="b-panel-h" data-furniture-title>أثاث الغرفة</h3>
          <p class="b-panel-hint" data-furniture-hint>اختر غرفة أولاً، أو أضف أي قطعة وسنضعها في مكان ذكي.</p>
          <div class="b-furniture-grid" data-furniture-list></div>
        </section>

        <section data-panel="colors" role="tabpanel" aria-label="الألوان والخامات" hidden>
          <h3 class="b-panel-h">لوحات متناسقة جاهزة</h3>
          <p class="b-panel-hint">لمسة تطبّق اللوحة على بيتك فوراً وتحفظها.</p>
          <div class="b-palette-list" data-palettes></div>
        </section>

        <section data-panel="price" role="tabpanel" aria-label="السعر النهائي التقديري" hidden>
          <div data-price-detail></div>
          <h3 class="b-panel-h">مستوى التشطيب</h3>
          <div class="b-segmented" data-finish-levels role="group" aria-label="مستوى التشطيب">
            <button type="button" data-finish-level="economic" aria-pressed="false">اقتصادي</button>
            <button type="button" data-finish-level="medium" aria-pressed="false">متوسط</button>
            <button type="button" data-finish-level="luxury" aria-pressed="false">فاخر</button>
          </div>
          <button type="button" class="b-btn b-btn-outline b-w-full" data-update-prices>
            <i class="bi bi-arrow-repeat" aria-hidden="true"></i> حدّث أسعار السوق
          </button>
          <p class="b-panel-hint" data-price-source></p>
          <div class="b-price-actions">
            <a class="b-btn b-btn-primary" href="<?= e($basePath) ?>/builder/plan?project_id=<?= e($projectId) ?>">
              <i class="bi bi-printer" aria-hidden="true"></i> اطبع المخطط
            </a>
            <a class="b-btn b-btn-outline" href="<?= e($basePath) ?>/builder/plan-pdf?project_id=<?= e($projectId) ?>">
              <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ملف PDF
            </a>
          </div>
          <p class="b-disclaimer">المخطط تصوّري مبدئي والسعر تقديري بأسعار السوق الموثقة بتاريخها. قبل التنفيذ والترخيص يُعرض على مهندس معماري وإنشائي لاعتماد الأساسات والأعمدة والتسليح.</p>
        </section>
      </div>
    </aside>
  </div>

  <div class="b-toast" data-toast role="status" aria-live="polite" hidden></div>
</div>
<script>window.BUNYAN_BUILDER = <?= $builderJson ?>;</script>
