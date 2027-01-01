<?php /** @var string $basePath @var ?array $project @var array $engineers @var string $action @var string $csrfToken @var ?string $success @var ?string $error @var array $old */
use App\Models\Project;
use App\Services\CurrencyService;
$old = $old ?? [];
$v = static fn (string $key, mixed $default = ''): mixed => $old[$key] ?? $project[$key] ?? $default; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2><?= $project === null ? 'مشروع جديد' : 'تعديل المشروع' ?></h2>
    <p>بيانات الأرض والبناء والميزانية والعملة الأساسية. مساحة الأرض تُحسب تلقائياً من الطول × العرض عند إدخالهما.</p>
  </div>
  <a class="btn btn-outline-secondary px-4 py-2" href="<?= e($basePath) ?>/projects">رجوع للمشاريع</a>
</section>

<section class="panel">
  <form method="post" action="<?= e($basePath . $action) ?>" novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <div class="form-grid">
      <div class="span-2">
        <label class="form-label" for="name">اسم المشروع *</label>
        <input class="form-control" id="name" name="name" required maxlength="190" value="<?= e($v('name')) ?>" placeholder="مثال: منزل العائلة — صنعاء">
      </div>
      <div>
        <label class="form-label" for="status">حالة المشروع</label>
        <select class="form-select" id="status" name="status">
          <?php foreach (Project::STATUSES as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $v('status', 'draft') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="span-3">
        <label class="form-label" for="description">وصف المشروع</label>
        <textarea class="form-control" id="description" name="description" rows="2"><?= e($v('description')) ?></textarea>
      </div>
      <div class="span-2">
        <label class="form-label" for="location">موقع البناء</label>
        <input class="form-control" id="location" name="location" maxlength="255" value="<?= e($v('location')) ?>" placeholder="المدينة / الحي / العنوان">
      </div>
      <div>
        <label class="form-label" for="assigned_engineer_id">المهندس المسند</label>
        <select class="form-select" id="assigned_engineer_id" name="assigned_engineer_id">
          <option value="">غير مسند</option>
          <?php foreach ($engineers as $engineer): ?>
            <option value="<?= e($engineer['id']) ?>" <?= (int) $v('assigned_engineer_id', 0) === (int) $engineer['id'] ? 'selected' : '' ?>><?= e($engineer['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="text-muted">المهندس المسند يرى هذا المشروع ويعمل على هيكله وماليته، ولا يحذفه.</small>
      </div>
      <div>
        <label class="form-label" for="land_length">طول الأرض (م)</label>
        <input class="form-control num" id="land_length" name="land_length" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($v('land_length')) ?>">
      </div>
      <div>
        <label class="form-label" for="land_width">عرض الأرض (م)</label>
        <input class="form-control num" id="land_width" name="land_width" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($v('land_width')) ?>">
      </div>
      <div>
        <label class="form-label" for="land_area">مساحة الأرض (م²)</label>
        <input class="form-control num" id="land_area" name="land_area" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($v('land_area')) ?>">
        <small class="text-muted">تُستبدل بناتج الطول × العرض عند إدخالهما.</small>
      </div>
      <div>
        <label class="form-label" for="floors_count">عدد الطوابق</label>
        <input class="form-control num" id="floors_count" name="floors_count" type="number" autocomplete="off" inputmode="numeric" min="1" max="200" value="<?= e($v('floors_count', 1)) ?>">
      </div>
      <div>
        <label class="form-label" for="building_area">مساحة البناء (م²)</label>
        <input class="form-control num" id="building_area" name="building_area" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($v('building_area')) ?>">
      </div>
      <div>
        <label class="form-label" for="base_currency">العملة الأساسية *</label>
        <select class="form-select" id="base_currency" name="base_currency">
          <?php foreach (CurrencyService::CURRENCIES as $code => $label): ?>
            <option value="<?= e($code) ?>" <?= $v('base_currency', 'YER') === $code ? 'selected' : '' ?>><?= e($code) ?> — <?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label" for="budget_amount">الميزانية التقديرية</label>
        <input class="form-control num" id="budget_amount" name="budget_amount" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($v('budget_amount', 0)) ?>">
      </div>
      <div>
        <label class="form-label" for="start_date">تاريخ البداية</label>
        <input class="form-control num" id="start_date" name="start_date" type="date" autocomplete="off" value="<?= e($v('start_date')) ?>">
      </div>
      <div>
        <label class="form-label" for="expected_end_date">تاريخ النهاية المتوقع</label>
        <input class="form-control num" id="expected_end_date" name="expected_end_date" type="date" autocomplete="off" value="<?= e($v('expected_end_date')) ?>">
      </div>
    </div>
    <div class="d-flex gap-2 mt-4">
      <button class="btn btn-primary px-4 py-2" type="submit"><i class="bi bi-check-lg ms-1" aria-hidden="true"></i> <?= $project === null ? 'إنشاء المشروع' : 'حفظ التعديلات' ?></button>
      <a class="btn btn-outline-secondary px-4 py-2" href="<?= e($basePath) ?>/projects">إلغاء</a>
    </div>
  </form>
</section>
