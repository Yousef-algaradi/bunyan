<?php /** @var string $basePath @var array $project @var array $plans @var array $floors @var int $preselectedFloor @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */
$pid = (int) $project['id']; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>المخططات 2D — <?= e($project['name']) ?></h2>
    <p>محرر مخططات هندسية بالمتر: جدران وغرف وأبواب ونوافذ، محفوظة كبيانات JSON موثقة مع سجل إصدارات. كل حفظ ينشئ إصداراً جديداً ويمكن استرجاع أي إصدار سابق.</p>
  </div>
  <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/projects/show?id=<?= e($pid) ?>"><i class="bi bi-arrow-right ms-1" aria-hidden="true"></i> رجوع للمشروع</a>
</section>

<?php if ($canManage): ?>
<section class="panel">
  <h3>مخطط جديد</h3>
  <p class="panel-sub">اربط المخطط بطابق موجود في المشروع ليأخذ اسمه وارتفاعه، أو أنشئه دون ربط.</p>
  <form method="post" action="<?= e($basePath) ?>/plans/store">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="project_id" value="<?= e($pid) ?>">
    <div class="form-grid">
      <div class="span-2"><label class="form-label" for="plan-name">اسم المخطط *</label>
        <input class="form-control" id="plan-name" name="name" required placeholder="مخطط الطابق الأرضي"></div>
      <div><label class="form-label" for="plan-floor">الطابق المرتبط</label>
        <select class="form-select" id="plan-floor" name="floor_id">
          <option value="0">دون ربط بطابق</option>
          <?php foreach ($floors as $floor): ?>
            <option value="<?= e($floor['id']) ?>" <?= $preselectedFloor === (int) $floor['id'] ? 'selected' : '' ?>>
              <?= e($floor['building_name']) ?> — <?= e($floor['name']) ?> (ارتفاع <?= e(num($floor['height'])) ?> م)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php if ($floors === []): ?><p class="text-muted mt-2 mb-0">لا طوابق في المشروع بعد؛ يمكنك إضافة مبنى وطابق من صفحة المشروع، أو إنشاء المخطط الآن دون ربط.</p><?php endif; ?>
    <button class="btn btn-primary mt-3 px-4" type="submit"><i class="bi bi-plus-lg ms-1" aria-hidden="true"></i> إنشاء وفتح المحرر</button>
  </form>
</section>
<?php endif; ?>

<section class="panel section-gap">
  <h3>مخططات المشروع</h3>
  <?php if ($plans === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-rulers" aria-hidden="true"></i></span>
      <h3>لا مخططات بعد</h3><p>أنشئ أول مخطط لهذا المشروع وابدأ رسم الجدران والغرف بالمتر.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="bunyan-table">
      <thead><tr><th scope="col">المخطط</th><th scope="col">الطابق</th><th scope="col">الإصدار الحالي</th><th scope="col">أنشأه</th><th scope="col">آخر تحديث</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead>
      <tbody>
      <?php foreach ($plans as $plan): ?>
        <tr>
          <td><strong><?= e($plan['name']) ?></strong></td>
          <td><?= $plan['floor_name'] ? e($plan['building_name'] . ' — ' . $plan['floor_name']) : 'غير مرتبط' ?></td>
          <td class="num"><?= e($plan['current_version']) ?></td>
          <td><?= e($plan['creator_name'] ?: '—') ?></td>
          <td class="num"><?= e($plan['updated_at']) ?></td>
          <td class="text-nowrap">
            <a class="btn btn-sm btn-primary" href="<?= e($basePath) ?>/plans/editor?id=<?= e($plan['id']) ?>"><i class="bi bi-pencil-square ms-1" aria-hidden="true"></i> فتح المحرر</a>
            <a class="btn btn-sm btn-outline-primary" href="<?= e($basePath) ?>/plans/3d?id=<?= e($plan['id']) ?>"><i class="bi bi-box ms-1" aria-hidden="true"></i> 3D</a>
            <a class="btn btn-sm btn-outline-primary" href="<?= e($basePath) ?>/calculations?project_id=<?= e($pid) ?>&plan_id=<?= e($plan['id']) ?>"><i class="bi bi-calculator ms-1" aria-hidden="true"></i> الحسابات وBOQ</a>
            <a class="btn btn-sm btn-outline-primary" href="<?= e($basePath) ?>/plans/versions?id=<?= e($plan['id']) ?>">الإصدارات</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
