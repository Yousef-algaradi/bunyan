<?php /** @var string $basePath @var array $project @var array $plan @var array $versions @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */ ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>إصدارات «<?= e($plan['name']) ?>»</h2>
    <p>كل حفظ في المحرر ينشئ إصداراً محفوظاً بمن حفظه ومتى. الاسترجاع لا يحذف التاريخ: ينسخ الإصدار المختار كإصدار حالي جديد.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary px-3 py-2" href="<?= e($basePath) ?>/plans/editor?id=<?= e($plan['id']) ?>"><i class="bi bi-pencil-square ms-1" aria-hidden="true"></i> فتح المحرر</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans?project_id=<?= e($project['id']) ?>">كل المخططات</a>
  </div>
</section>

<section class="panel">
  <?php if ($versions === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
      <h3>لا إصدارات بعد</h3><p>احفظ المخطط من المحرر وسيظهر إصداره هنا.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="bunyan-table">
      <thead><tr><th scope="col">الإصدار</th><th scope="col">ملاحظة</th><th scope="col">حفظه</th><th scope="col">التاريخ</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead>
      <tbody>
      <?php foreach ($versions as $version): $isCurrent = (int) $version['version_number'] === (int) $plan['current_version']; ?>
        <tr>
          <td><strong class="num"><?= e($version['version_number']) ?></strong>
            <?php if ($isCurrent): ?><span class="badge-status completed">الحالي</span><?php endif; ?></td>
          <td><?= e($version['note'] ?: '—') ?></td>
          <td><?= e($version['creator_name'] ?: '—') ?></td>
          <td class="num"><?= e($version['created_at']) ?></td>
          <td>
            <?php if ($canManage && !$isCurrent): ?>
              <form method="post" action="<?= e($basePath) ?>/plans/restore" onsubmit="return confirm('استرجاع هذا الإصدار كنسخة حالية جديدة؟ لن يُحذف أي إصدار.')">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="plan_id" value="<?= e($plan['id']) ?>">
                <input type="hidden" name="version_number" value="<?= e($version['version_number']) ?>">
                <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-arrow-counterclockwise ms-1" aria-hidden="true"></i> استرجاع</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
