<?php /** @var string $basePath @var array $accessibleProjects @var ?array $project @var array $charts @var ?string $success @var ?string $error */
$pid = $project !== null ? (int) $project['id'] : 0;
$json = json_encode($charts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div><h2>لوحة التحليلات</h2><p>رسوم Chart.js محلية من بياناتك الفعلية فقط. كل عملة منفصلة عن غيرها، والمبالغ محولة بسعر صرف محفوظ مع كل عملية — لا تُجمع عملات مختلفة أبداً.</p></div>
  <form class="toolbar" method="get" action="<?= e($basePath) ?>/analytics">
    <div><label class="form-label" for="analytics-project">النطاق</label>
      <select class="form-select" id="analytics-project" name="project_id" onchange="this.form.submit()">
        <option value="0" <?= $pid === 0 ? 'selected' : '' ?>>كل مشاريعي المرئية</option>
        <?php foreach ($accessibleProjects as $candidate): ?>
          <option value="<?= e($candidate['id']) ?>" <?= $pid === (int) $candidate['id'] ? 'selected' : '' ?>><?= e($candidate['name']) ?> (<?= e($candidate['base_currency']) ?>)</option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline-primary py-2 px-3" type="submit">عرض</button>
  </form>
</section>

<?php if (!$charts['has_projects']): ?>
  <section class="panel"><div class="empty-state"><span class="empty-icon"><i class="bi bi-bar-chart" aria-hidden="true"></i></span>
    <h3>لا بيانات للتحليل بعد</h3><p>أنشئ مشروعاً وسجّل ميزانيته ومصروفاته ومراحله، وستظهر الرسوم هنا من بياناتك الحقيقية.</p>
    <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a></div></section>
<?php else: ?>

<p class="panel-sub"><i class="bi bi-hand-index-thumb ms-1" aria-hidden="true"></i>انقر على أي عمود أو شريحة أو نقطة في الرسوم لعرض تفاصيلها (الاسم والقيمة والنسبة والعملة) في لوحة أسفل الرسم.</p>

<div class="chart-grid">
  <section class="panel">
    <h3>الميزانية مقابل المصروفات</h3>
    <p class="panel-sub">لكل عملة أساسية على حدة، بالمبالغ المحولة المحفوظة.</p>
    <?php if (!$charts['has_money_data']): ?><div class="empty-state compact"><h3>لا أرقام مالية بعد</h3><p>سجّل ميزانية أو مصروفاً لتظهر المقارنة.</p></div>
    <?php else: ?><div class="chart-box"><canvas id="chart-budget" role="img" aria-label="رسم الميزانية مقابل المصروفات"></canvas></div><?php endif; ?>
  </section>

  <section class="panel">
    <h3>توزيع التكلفة حسب مراحل البناء</h3>
    <p class="panel-sub">التكلفة الفعلية من المصروفات المرتبطة بكل مرحلة.</p>
    <?php if ($charts['stage_costs'] === []): ?><div class="empty-state compact"><h3>لا تكاليف مراحل بعد</h3><p>اربط المصروفات بمراحل البناء في الإدارة المالية.</p></div>
    <?php else: ?><div class="chart-box"><canvas id="chart-stages" role="img" aria-label="رسم توزيع التكلفة حسب المراحل"></canvas></div><?php endif; ?>
  </section>

  <section class="panel">
    <h3>تطور الإنفاق الشهري</h3>
    <p class="panel-sub">مجموع المصروفات المحولة في كل شهر، لكل عملة خط مستقل.</p>
    <?php if ($charts['monthly_spending'] === []): ?><div class="empty-state compact"><h3>لا مصروفات مؤرخة بعد</h3><p>سجّل مصروفات بتواريخها ليظهر تطور الإنفاق.</p></div>
    <?php else: ?><div class="chart-box"><canvas id="chart-monthly" role="img" aria-label="رسم تطور الإنفاق الشهري"></canvas></div><?php endif; ?>
  </section>

  <section class="panel">
    <h3>أكثر المواد تكلفة</h3>
    <p class="panel-sub">من عمليات الشراء المسجلة، بالمبالغ المحولة وعملتها موضحة.</p>
    <?php if ($charts['top_materials'] === []): ?><div class="empty-state compact"><h3>لا مشتريات مواد بعد</h3><p>سجّل عمليات شراء مرتبطة بمواد لتظهر الأعلى تكلفة.</p></div>
    <?php else: ?><div class="chart-box"><canvas id="chart-materials" role="img" aria-label="رسم أكثر المواد تكلفة"></canvas></div><?php endif; ?>
  </section>

  <section class="panel">
    <h3>نسبة إنجاز البناء</h3>
    <p class="panel-sub">متوسط نسب إنجاز مراحل كل مشروع.</p>
    <?php if ($charts['progress'] === []): ?><div class="empty-state compact"><h3>لا مراحل بعد</h3><p>أضف مراحل بناء وحدّث نسب إنجازها.</p></div>
    <?php else: ?><div class="chart-box"><canvas id="chart-progress" role="img" aria-label="رسم نسبة إنجاز البناء"></canvas></div><?php endif; ?>
  </section>

  <section class="panel">
    <h3>المشاريع حسب الحالة</h3>
    <p class="panel-sub">عدد المشاريع المرئية في كل حالة.</p>
    <div class="chart-box"><canvas id="chart-status" role="img" aria-label="رسم المشاريع حسب الحالة"></canvas></div>
  </section>
</div>

<script type="application/json" id="analytics-data"><?= $json ?></script>
<script src="<?= e($basePath) ?>/assets/vendor/chart/chart.umd.min.js"></script>
<script src="<?= e($basePath) ?>/assets/js/analytics.js"></script>
<?php endif; ?>
