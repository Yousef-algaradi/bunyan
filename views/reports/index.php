<?php /** @var string $basePath @var array $accessibleProjects @var ?array $project @var ?array $report @var array $excelTypes @var ?string $success @var ?string $error */
$pid = $project !== null ? (int) $project['id'] : 0;
$base = $project !== null ? (string) $project['base_currency'] : 'YER'; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div><h2>التقارير</h2><p>تقرير PDF عربي شامل وملفات Excel منظمة من بيانات المشروع الفعلية: مخططات وكميات وBOQ وميزانية ومصروفات وتقدم مراحل. كل شيء يولّد محلياً دون إنترنت.</p></div>
  <form class="toolbar" method="get" action="<?= e($basePath) ?>/reports">
    <div><label class="form-label" for="report-project">المشروع</label>
      <select class="form-select" id="report-project" name="project_id" onchange="this.form.submit()">
        <?php if ($accessibleProjects === []): ?><option value="">لا مشاريع</option><?php endif; ?>
        <?php foreach ($accessibleProjects as $candidate): ?>
          <option value="<?= e($candidate['id']) ?>" <?= $pid === (int) $candidate['id'] ? 'selected' : '' ?>><?= e($candidate['name']) ?> (<?= e($candidate['base_currency']) ?>)</option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline-primary py-2 px-3" type="submit">عرض</button>
  </form>
</section>

<?php if ($project === null || $report === null): ?>
  <section class="panel"><div class="empty-state"><span class="empty-icon"><i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i></span>
    <h3>لا مشروع لاستخراج تقاريره</h3><p>أنشئ مشروعاً وسجّل بياناته أولاً، ثم عد هنا لتوليد تقرير PDF وExcel.</p>
    <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a></div></section>
<?php else: ?>
<section class="stats-grid" aria-label="ملخص التقرير">
  <article class="stat"><div class="stat-label"><i class="bi bi-piggy-bank" aria-hidden="true"></i> الميزانية المخططة (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($report['finance']['planned'])) ?></div><div class="stat-note">من بنود الميزانية المحولة بسعر محفوظ.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-receipt" aria-hidden="true"></i> المصروفات الفعلية (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($report['finance']['actual'])) ?></div><div class="stat-note">المتبقي: <span class="num"><?= e(money($report['finance']['remaining'])) ?></span></div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-calculator" aria-hidden="true"></i> التكلفة التقديرية BOQ (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($report['cost']['total_converted'])) ?></div><div class="stat-note"><?= e(count($report['boq_items'])) ?> بنداً<?= $report['cost']['incomplete_count'] > 0 ? '، منها ' . e($report['cost']['incomplete_count']) . ' غير مكتمل التسعير' : '' ?>.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-graph-up" aria-hidden="true"></i> نسبة الإنجاز</div><div class="stat-value num"><?= e(num($report['finance']['progress'], 1)) ?>%</div><div class="stat-note"><?= e(count($report['plans'])) ?> مخططاً · <?= e($report['documents_count']) ?> مستنداً مرفقاً.</div></article>
</section>

<section class="panel section-gap">
  <h3>تقرير PDF الشامل</h3>
  <p class="panel-sub">بيانات المشروع والأرض، المبنى والطوابق والغرف، ملخص المخططات 2D، آخر حساب كميات، جدول BOQ، تقدم المراحل، الميزانية والمصروفات — عربي RTL بخط IBM Plex Sans Arabic المحلي وقابل للطباعة، مع تنبيه المسؤولية الهندسية.</p>
  <a class="btn btn-primary px-4 py-2" href="<?= e($basePath) ?>/reports/pdf?project_id=<?= e($pid) ?>"><i class="bi bi-file-earmark-pdf ms-1" aria-hidden="true"></i> تنزيل تقرير PDF</a>
  <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/analytics?project_id=<?= e($pid) ?>"><i class="bi bi-bar-chart ms-1" aria-hidden="true"></i> تحليلات المشروع</a>
  <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/documents?project_id=<?= e($pid) ?>"><i class="bi bi-folder2-open ms-1" aria-hidden="true"></i> مستندات المشروع</a>
</section>

<section class="panel section-gap">
  <h3>تصدير Excel</h3>
  <p class="panel-sub">ملفات xlsx بأوراق عربية RTL وعناوين منسقة وأرقام حقيقية قابلة للجمع. مبالغ كل عملة منفصلة، والمحول للعملة الأساسية بسعر الصرف المحفوظ مع كل عملية.</p>
  <div class="report-actions">
    <?php foreach ($excelTypes as $type => $label): ?>
      <div class="report-card">
        <h3><i class="bi bi-file-earmark-excel ms-1" aria-hidden="true"></i><?= e($label) ?></h3>
        <p><?= e(match ($type) {
            'summary' => 'ملخص المشروع مع BOQ والميزانية والمصروفات والمواد في ملف واحد متعدد الأوراق.',
            'boq' => 'بنود الكميات بكمياتها وأسعارها وطريقة حسابها وافتراضاتها وإجماليها المحول.',
            'materials' => 'المواد وآخر أسعارها وسجل الأسعار التاريخي بالموردين والتواريخ.',
            'expenses' => 'المصروفات والمشتريات بعملاتها وأسعار صرفها المحفوظة والمبالغ المحولة.',
            'budget' => 'ملخص الميزانية وبنودها ومراحل البناء بتقدمها وتكاليفها.',
            default => '',
        }) ?></p>
        <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/reports/excel?project_id=<?= e($pid) ?>&amp;type=<?= e($type) ?>">تنزيل Excel</a>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<div class="alert alert-warning section-gap" role="note">
  <i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i>
  <strong>تنبيه مسؤولية هندسية:</strong> <?= e($report['disclaimer']) ?>
</div>
<?php endif; ?>
