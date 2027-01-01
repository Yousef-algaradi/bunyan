<?php /** @var string $basePath @var array $rows @var int $total @var int $page @var int $perPage @var string $filter @var ?string $success @var ?string $error */
use App\Models\ActivityLog;
$pages = max(1, (int) ceil($total / $perPage));
$filters = [
    '' => 'كل العمليات', 'auth.' => 'الدخول والحسابات', 'project.' => 'المشاريع',
    'material' => 'المواد والأسعار', 'expense.' => 'المصروفات', 'purchase.' => 'المشتريات',
    'budget.' => 'الميزانيات', 'plan.' => 'المخططات', 'calculation.' => 'الحسابات',
    'boq.' => 'جدول الكميات', 'report.' => 'التقارير', 'document.' => 'المستندات', 'admin.' => 'الإدارة',
]; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div><h2>سجل العمليات</h2><p>كل عملية مهمة مسجلة بالمستخدم والتاريخ ونوع العملية: إنشاء مشروع، تعديل بيانات، تحديث أسعار، مصروف، تعديل مخطط، إنشاء تقرير، رفع مستند وغيرها.</p></div>
  <form class="toolbar" method="get" action="<?= e($basePath) ?>/activity">
    <div><label class="form-label" for="activity-filter">نوع العملية</label>
      <select class="form-select" id="activity-filter" name="action" onchange="this.form.submit()">
        <?php foreach ($filters as $value => $label): ?>
          <option value="<?= e($value) ?>" <?= $filter === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline-primary py-2 px-3" type="submit">تصفية</button>
  </form>
</section>

<section class="panel">
  <h3>العمليات المسجلة (<?= e($total) ?>)</h3>
  <?php if ($rows === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-journal-text" aria-hidden="true"></i></span>
      <h3>لا عمليات مطابقة</h3><p>غيّر التصفية أو نفّذ عملية في النظام وستُسجل هنا تلقائياً.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="bunyan-table"><thead><tr>
    <th scope="col">العملية</th><th scope="col">المستخدم</th><th scope="col">العنصر</th><th scope="col">التفاصيل</th><th scope="col">التاريخ</th>
  </tr></thead><tbody>
    <?php foreach ($rows as $row): $meta = json_decode((string) ($row['metadata'] ?? ''), true); ?>
      <tr>
        <td><strong><?= e(ActivityLog::label((string) $row['action'])) ?></strong><div class="doc-meta" dir="ltr"><?= e($row['action']) ?></div></td>
        <td><?= e($row['user_name'] ?? 'النظام') ?><?php if (!empty($row['user_email'])): ?><div class="doc-meta" dir="ltr"><?= e($row['user_email']) ?></div><?php endif; ?></td>
        <td><?= e($row['subject_type'] ?? '—') ?><?= $row['subject_id'] !== null ? ' #' . e($row['subject_id']) : '' ?></td>
        <td class="doc-meta"><?php
          if (is_array($meta)) {
              $parts = [];
              foreach ($meta as $key => $value) {
                  if (is_scalar($value)) $parts[] = $key . ': ' . $value;
              }
              echo e(implode(' · ', $parts));
          }
        ?></td>
        <td class="num"><?= e($row['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?>
  <nav class="d-flex gap-2 mt-3" aria-label="صفحات السجل">
    <?php if ($page > 1): ?><a class="btn btn-outline-primary px-3" href="<?= e($basePath) ?>/activity?action=<?= e(urlencode($filter)) ?>&amp;page=<?= e($page - 1) ?>">السابق</a><?php endif; ?>
    <span class="align-self-center">صفحة <?= e($page) ?> من <?= e($pages) ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-outline-primary px-3" href="<?= e($basePath) ?>/activity?action=<?= e(urlencode($filter)) ?>&amp;page=<?= e($page + 1) ?>">التالي</a><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</section>
