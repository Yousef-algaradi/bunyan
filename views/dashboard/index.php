<?php /** @var string $basePath @var array $user @var int $userCount @var int $projectCount @var array $recentActivity @var array $dashboardStats */
use App\Models\ActivityLog;
use App\Models\Project;
$moneyByCurrency = $dashboardStats['by_currency'] ?? [];
$stageCosts = $dashboardStats['stage_costs'] ?? [];
$recentProjects = $dashboardStats['recent_projects'] ?? []; ?>

<section class="hero panel">
  <div>
    <p class="eyebrow">لوحة تحكم بُنيان</p>
    <h2>مرحباً <?= e($user['name']) ?> — من المخطط إلى الكميات والتكلفة في مكان واحد</h2>
    <p class="hero-copy">من المخطط 2D إلى العرض 3D وحسابات الكميات وجدول BOQ والميزانية والمصروفات، ثم التحليلات والتقارير PDF وExcel والمستندات — كلها محلية دون إنترنت.</p>
    <div class="hero-actions">
      <a class="btn btn-primary px-4 py-2" href="<?= e($basePath) ?>/projects/create"><i class="bi bi-plus-lg ms-1" aria-hidden="true"></i> مشروع جديد</a>
      <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/projects">كل المشاريع</a>
      <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/finance">الإدارة المالية</a>
      <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/calculations">الحسابات وBOQ و3D</a>
      <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/analytics">التحليلات</a>
      <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/reports">التقارير</a>
      <a class="btn btn-outline-primary px-4 py-2" href="<?= e($basePath) ?>/documents">المستندات</a>
    </div>
    <ul class="trust-row" aria-label="مزايا النظام">
      <li><i class="bi bi-rulers" aria-hidden="true"></i> مخططات بالمتر</li>
      <li><i class="bi bi-cash-stack" aria-hidden="true"></i> عملات دون خلط</li>
      <li><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> تقارير عربية</li>
      <li><i class="bi bi-wifi-off" aria-hidden="true"></i> يعمل دون إنترنت</li>
    </ul>
  </div>
  <div class="blueprint-card" aria-hidden="true">
    <div class="blueprint-grid">
      <span class="room room-a">مجلس</span><span class="room room-b">صالة</span>
      <span class="room room-c">مطبخ</span><span class="room room-d">نوم</span>
    </div>
    <div class="blueprint-meta"><span>مخططات 2D بالمتر</span><span>3D وحسابات وتقارير</span></div>
  </div>
</section>

<section class="stats-grid" aria-label="مؤشرات المشاريع">
  <article class="stat"><div class="stat-label"><i class="bi bi-buildings" aria-hidden="true"></i> مشاريعي المرئية</div><div class="stat-value num"><?= e($projectCount) ?></div><div class="stat-note">مشاريع تملكها أو مسندة إليك؛ المدير يرى الكل.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-activity" aria-hidden="true"></i> مشاريع نشطة</div><div class="stat-value num"><?= e($dashboardStats['active_count'] ?? 0) ?></div><div class="stat-note">غير مؤرشفة وغير مكتملة.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-graph-up" aria-hidden="true"></i> متوسط الإنجاز</div><div class="stat-value num"><?= e(num($dashboardStats['average_progress'] ?? 0)) ?>%</div><div class="stat-note">من نسب إنجاز مراحل البناء المسجلة.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-people" aria-hidden="true"></i> مستخدمو النظام</div><div class="stat-value num"><?= e($userCount ?? '—') ?></div><div class="stat-note">حسابات محلية بأدوار وصلاحيات.</div></article>
</section>

<section class="panel section-gap">
  <h3>الميزانيات والمصروفات والمتبقي حسب العملة الأساسية</h3>
  <p class="panel-sub">كل عملة منفصلة عن غيرها. المبالغ محولة إلى عملة كل مشروع الأساسية بسعر صرف محفوظ وقت التسجيل، فلا تتغير النتائج التاريخية بتغير الأسعار لاحقاً.</p>
  <?php if ($moneyByCurrency === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-wallet2" aria-hidden="true"></i></span><h3>لا أرقام مالية بعد</h3><p>أنشئ مشروعاً وحدد عملته الأساسية وميزانيته، ثم سجّل المصروفات والمشتريات.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="bunyan-table"><thead><tr><th scope="col">العملة الأساسية</th><th scope="col">إجمالي المخطط</th><th scope="col">إجمالي المصروفات</th><th scope="col">المتبقي</th></tr></thead><tbody>
    <?php foreach ($moneyByCurrency as $currency => $totals): ?>
      <tr><td><strong><?= e($currency) ?></strong></td>
      <td class="num"><?= e(money($totals['planned'], $currency)) ?></td>
      <td class="num"><?= e(money($totals['actual'], $currency)) ?></td>
      <td class="money-strong num"><?= e(money($totals['remaining'], $currency)) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<div class="dashboard-grid section-gap">
  <section class="panel">
    <h3>توزيع التكاليف على مراحل البناء</h3>
    <p class="panel-sub">الأرقام نفسها مرسومة بيانياً في لوحة التحليلات.</p>
    <?php if ($stageCosts === []): ?><p class="text-muted">لا تكاليف مراحل مسجلة بعد.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="bunyan-table"><thead><tr><th scope="col">المرحلة</th><th scope="col">العملة</th><th scope="col">الميزانية</th><th scope="col">الفعلي</th></tr></thead><tbody>
      <?php foreach ($stageCosts as $stage): ?>
        <tr><td><strong><?= e($stage['stage']) ?></strong></td><td><?= e($stage['currency']) ?></td>
        <td class="num"><?= e(money($stage['budget'])) ?></td><td class="money-strong num"><?= e(money($stage['actual'])) ?></td>
        <td class="num"><?= e(num($stage['progress'])) ?>%</td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h3>أحدث المشاريع</h3>
    <?php if ($recentProjects === []): ?>
      <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-building" aria-hidden="true"></i></span><h3>لا مشاريع بعد</h3>
      <p>ابدأ بمشروعك الأول: الاسم والموقع والأرض وعدد الطوابق والميزانية والعملة.</p>
      <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a></div>
    <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($recentProjects as $project): ?>
        <li class="list-group-item d-flex justify-content-between align-items-center gap-2 px-0">
          <span><a href="<?= e($basePath) ?>/projects/show?id=<?= e($project['id']) ?>"><strong><?= e($project['name']) ?></strong></a>
          <small class="d-block text-muted"><?= e($project['location'] ?: 'بدون موقع') ?> — <?= e($project['base_currency']) ?></small></span>
          <span class="badge-status <?= e($project['status']) ?>"><?= e(Project::STATUSES[$project['status']] ?? $project['status']) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>

<div class="dashboard-grid section-gap">
  <section class="panel">
    <h3>خارطة مراحل بُنيان</h3>
    <ol class="roadmap">
      <li class="done"><span>1</span><div><strong>الأساس والمستخدمون والصلاحيات</strong><small>مكتملة ومختبرة.</small></div><i class="bi bi-check-circle-fill" aria-hidden="true"></i></li>
      <li class="done"><span>2</span><div><strong>المشاريع والمواد والإدارة المالية</strong><small>مكتملة ومختبرة.</small></div><i class="bi bi-check-circle-fill" aria-hidden="true"></i></li>
      <li class="done"><span>3</span><div><strong>محرر المخططات 2D</strong><small>Konva وجدران وغرف وفتحات وJSON محفوظ بإصدارات.</small></div><i class="bi bi-check-circle-fill" aria-hidden="true"></i></li>
      <li class="done"><span>4</span><div><strong>الحسابات وBOQ والنموذج 3D</strong><small>Three.js من نفس بيانات المخطط، وكميات بافتراضات موثقة.</small></div><i class="bi bi-check-circle-fill" aria-hidden="true"></i></li>
      <li class="done"><span>5</span><div><strong>التقارير والرسوم والإصدار النهائي</strong><small>PDF وExcel وChart.js ومستندات ومراجعة أمنية — الإصدار النهائي جاهز.</small></div><i class="bi bi-check-circle-fill" aria-hidden="true"></i></li>
    </ol>
  </section>

  <section class="panel">
    <h3>أحدث النشاطات</h3>
    <?php if ($recentActivity === []): ?>
      <p class="text-muted">لا نشاطات مسجلة بعد.</p>
    <?php else: ?>
      <ul class="activity-list">
        <?php foreach ($recentActivity as $item): ?>
          <li><span class="activity-dot"></span><div><strong><?= e(ActivityLog::label((string) $item['action'])) ?></strong>
          <small><?= e($item['user_name'] ?? 'النظام') ?> — <span class="num"><?= e($item['created_at']) ?></span></small></div></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <div class="system-check">
      <i class="bi bi-shield-check" aria-hidden="true"></i>
      <div><strong>تشغيل محلي دون إنترنت</strong><small>Bootstrap RTL والخط والأيقونات وKonva وThree.js وChart.js محفوظة داخل المشروع، والتقارير تولّد محلياً.</small></div>
    </div>
  </section>
</div>
