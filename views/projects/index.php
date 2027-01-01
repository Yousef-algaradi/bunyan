<?php /** @var string $basePath @var array $projects @var string $search @var string $status @var bool $canCreate @var ?string $success @var ?string $error */
use App\Models\Project; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>المشاريع</h2>
    <p>مشاريع البناء التي تملكها أو أُسندت إليك كمهندس. المدير يرى جميع المشاريع.</p>
  </div>
  <?php if ($canCreate): ?>
    <a class="btn btn-primary px-4 py-2" href="<?= e($basePath) ?>/projects/create"><i class="bi bi-plus-lg ms-1" aria-hidden="true"></i> مشروع جديد</a>
  <?php endif; ?>
</section>

<section class="panel">
  <form class="toolbar mb-3" method="get" action="<?= e($basePath) ?>/projects" role="search">
    <div>
      <label class="form-label" for="q">بحث</label>
      <input class="form-control" id="q" name="q" type="search" autocomplete="off" value="<?= e($search) ?>" placeholder="اسم المشروع أو الموقع">
    </div>
    <div>
      <label class="form-label" for="status">الحالة</label>
      <select class="form-select" id="status" name="status">
        <option value="">كل الحالات</option>
        <?php foreach (Project::STATUSES as $value => $label): ?>
          <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-outline-primary py-2 px-4" type="submit"><i class="bi bi-search ms-1" aria-hidden="true"></i> تصفية</button>
    <?php if ($search !== '' || $status !== ''): ?><a class="btn btn-link" href="<?= e($basePath) ?>/projects">مسح التصفية</a><?php endif; ?>
  </form>

  <?php if ($projects === []): ?>
    <div class="empty-state">
      <span class="empty-icon"><i class="bi bi-folder2-open" aria-hidden="true"></i></span>
      <h3>لا توجد مشاريع مطابقة</h3>
      <p><?= $search !== '' || $status !== '' ? 'جرّب تغيير كلمة البحث أو الحالة.' : 'ابدأ بإنشاء أول مشروع بناء، وستُنشأ مراحل البناء الافتراضية تلقائياً.' ?></p>
      <?php if ($canCreate): ?><a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a><?php endif; ?>
    </div>
  <?php else: ?>
    <div class="project-cards">
    <?php foreach ($projects as $project): $tilt = ((int) $project['id'] % 3) - 1; ?>
      <article class="project-card">
        <div class="project-visual">
          <svg viewBox="0 0 320 150" role="presentation" focusable="false" style="transform:rotate(<?= e($tilt) ?>deg)">
            <path d="M40 150 V78 a120 72 0 0 1 240 0 V150 Z" fill="rgba(255,255,255,.10)"/>
            <circle cx="252" cy="42" r="17" fill="#C99B52"/>
            <path d="M84 132 V82 L160 44 L236 82 V132 Z" fill="#F7F5EF"/>
            <path d="M72 86 L160 38 L248 86" fill="none" stroke="#C99B52" stroke-width="6" stroke-linejoin="round"/>
            <rect x="144" y="98" width="32" height="34" rx="3" fill="#183D32"/>
            <rect x="102" y="92" width="28" height="24" rx="3" fill="#183D32"/>
            <rect x="190" y="92" width="28" height="24" rx="3" fill="#183D32"/>
            <g stroke="#E7C987" stroke-width="1.3" stroke-dasharray="4 5"><line x1="70" y1="140" x2="250" y2="140"/></g>
          </svg>
          <span class="badge-status <?= e($project['status']) ?> project-status"><?= e(Project::STATUSES[$project['status']] ?? $project['status']) ?></span>
        </div>
        <div class="project-body">
          <h3><?= e($project['name']) ?></h3>
          <p class="project-location"><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= e($project['location'] ?: 'بدون موقع محدد') ?></p>
          <?php if (!empty($project['description'])): ?><p class="project-desc"><?= e(mb_strimwidth((string) $project['description'], 0, 90, '…')) ?></p><?php endif; ?>
          <ul class="project-meta">
            <li><i class="bi bi-bounding-box" aria-hidden="true"></i> أرض <span class="num"><?= e(num($project['land_area'] ?? null, 0)) ?></span> م²</li>
            <li><i class="bi bi-layers" aria-hidden="true"></i> <span class="num"><?= e($project['floors_count'] ?? '—') ?></span> طابق</li>
            <li><i class="bi bi-house" aria-hidden="true"></i> بناء <span class="num"><?= e(num($project['building_area'] ?? null, 0)) ?></span> م²</li>
          </ul>
          <div class="project-budget">
            <small>الميزانية الأساسية</small>
            <strong class="num"><?= e(money($project['budget_amount'], (string) $project['base_currency'])) ?></strong>
          </div>
          <p class="project-people">المالك: <?= e($project['owner_name']) ?> · المهندس: <?= e($project['engineer_name'] ?: 'غير مسند') ?></p>
          <div class="project-actions">
            <a class="btn btn-primary flex-fill" href="<?= e($basePath) ?>/projects/show?id=<?= e($project['id']) ?>">فتح المشروع <i class="bi bi-arrow-left" aria-hidden="true"></i></a>
            <a class="btn btn-outline-primary" href="<?= e($basePath) ?>/finance?project_id=<?= e($project['id']) ?>">المالية</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
