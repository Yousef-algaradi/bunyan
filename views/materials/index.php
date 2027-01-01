<?php /** @var string $basePath @var array $materials @var array $categories @var array $suppliers @var array $recentPrices @var array $history @var ?array $historyMaterial @var string $search @var int $categoryId @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */
use App\Services\CurrencyService; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div><h2>المواد والموردون والأسعار</h2><p>كل تحديث سعر يُحفظ في سجل تاريخي، فلا يضيع السعر القديم عند إدخال سعر جديد.</p></div>
</section>

<nav class="anchor-nav" aria-label="أقسام المواد">
  <a href="#materials">المواد</a><a href="#prices">تسجيل سعر</a><a href="#categories">التصنيفات</a><a href="#suppliers">الموردون</a><a href="#history">سجل الأسعار</a>
</nav>

<section class="panel" id="materials">
  <h3>مواد البناء</h3>
  <form class="toolbar mb-3" method="get" action="<?= e($basePath) ?>/materials" role="search">
    <div><label class="form-label" for="q">بحث</label><input class="form-control" id="q" name="q" type="search" autocomplete="off" value="<?= e($search) ?>" placeholder="اسم المادة أو الوحدة"></div>
    <div><label class="form-label" for="category_id">التصنيف</label>
      <select class="form-select" id="category_id" name="category_id"><option value="">كل التصنيفات</option>
      <?php foreach ($categories as $category): ?><option value="<?= e($category['id']) ?>" <?= $categoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline-primary py-2 px-4" type="submit">تصفية</button>
  </form>

  <?php if ($canManage): ?>
  <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة مادة</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/materials/store">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="material_create">
      <div class="form-grid">
        <div><label class="form-label field-label"><span>اسم المادة *</span><input class="form-control" name="name" required placeholder="أسمنت بورتلاندي"></label></div>
        <div><label class="form-label field-label"><span>وحدة القياس *</span><input class="form-control" name="unit" required placeholder="كيس / طن / متر مكعب"></label></div>
        <div><label class="form-label field-label"><span>التصنيف</span><select class="form-select" name="category_id"><option value="">بدون تصنيف</option>
          <?php foreach ($categories as $category): ?><option value="<?= e($category['id']) ?>"><?= e($category['name']) ?></option><?php endforeach; ?></select></label></div>
        <div class="span-3"><label class="form-label field-label"><span>الوصف</span><input class="form-control" name="description"></label></div>
      </div>
      <button class="btn btn-primary mt-3 px-4" type="submit">إضافة المادة</button>
    </form>
  </details>
  <?php endif; ?>

  <?php if ($materials === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-bricks" aria-hidden="true"></i></span><h3>لا مواد مطابقة</h3><p>أضف أول مادة بناء مع وحدة قياسها، ثم سجّل سعرها من قسم الأسعار.</p></div>
  <?php else: ?>
    <div class="table-wrap mt-3"><table class="bunyan-table">
      <thead><tr><th scope="col">المادة</th><th scope="col">التصنيف</th><th scope="col">الوحدة</th><th scope="col">أحدث سعر</th><th scope="col">تاريخ السعر</th><th scope="col">الحالة</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead>
      <tbody>
      <?php foreach ($materials as $material): ?>
        <tr>
          <td><strong><?= e($material['name']) ?></strong><?php if (!empty($material['description'])): ?><small class="d-block text-muted"><?= e($material['description']) ?></small><?php endif; ?></td>
          <td><?= e($material['category_name'] ?: '—') ?></td>
          <td><?= e($material['unit']) ?></td>
          <td class="money-strong num"><?= $material['latest_price'] === null ? 'لا سعر بعد' : e(money($material['latest_price'], (string) $material['latest_currency'])) ?></td>
          <td class="num"><?= e($material['latest_price_date'] ?: '—') ?></td>
          <td><span class="badge-status <?= (int) $material['is_active'] === 1 ? 'completed' : 'archived' ?>"><?= (int) $material['is_active'] === 1 ? 'نشطة' : 'معطلة' ?></span></td>
          <td class="text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= e($basePath) ?>/materials?material_id=<?= e($material['id']) ?>#history">سجل الأسعار</a>
            <?php if ($canManage): ?>
              <details class="inline-edit d-inline-block"><summary>تعديل</summary>
                <form class="edit-box" method="post" action="<?= e($basePath) ?>/materials/store">
                  <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="material_update"><input type="hidden" name="id" value="<?= e($material['id']) ?>">
                  <div class="form-grid">
                    <div><label class="form-label field-label"><span>الاسم</span><input class="form-control" name="name" required value="<?= e($material['name']) ?>"></label></div>
                    <div><label class="form-label field-label"><span>الوحدة</span><input class="form-control" name="unit" required value="<?= e($material['unit']) ?>"></label></div>
                    <div><label class="form-label field-label"><span>التصنيف</span><select class="form-select" name="category_id"><option value="">بدون تصنيف</option>
                      <?php foreach ($categories as $category): ?><option value="<?= e($category['id']) ?>" <?= (int) ($material['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></label></div>
                    <div><label class="form-label field-label"><span>الحالة</span><select class="form-select" name="is_active"><option value="1" <?= (int) $material['is_active'] === 1 ? 'selected' : '' ?>>نشطة</option><option value="0" <?= (int) $material['is_active'] === 0 ? 'selected' : '' ?>>معطلة</option></select></label></div>
                    <div class="span-2"><label class="form-label field-label"><span>الوصف</span><input class="form-control" name="description" value="<?= e($material['description']) ?>"></label></div>
                  </div>
                  <button class="btn btn-primary mt-3 px-4" type="submit">حفظ المادة</button>
                </form>
              </details>
              <form class="d-inline" method="post" action="<?= e($basePath) ?>/materials/store" onsubmit="return confirm('حذف المادة وأسعارها؟ إذا كانت مرتبطة بمشتريات سيُرفض الحذف.')">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="material_delete"><input type="hidden" name="id" value="<?= e($material['id']) ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<?php if ($canManage): ?>
<section class="panel section-gap" id="prices">
  <h3>تسجيل سعر جديد</h3>
  <p class="panel-sub">يُضاف كسجل جديد بتاريخه ومورده وعملته، ويبقى السعر السابق في التاريخ.</p>
  <form method="post" action="<?= e($basePath) ?>/materials/store">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="price_create">
    <div class="form-grid">
      <div><label class="form-label field-label"><span>المادة *</span><select class="form-select" name="material_id" required><option value="">اختر المادة</option>
        <?php foreach ($materials as $material): ?><option value="<?= e($material['id']) ?>"><?= e($material['name']) ?> (<?= e($material['unit']) ?>)</option><?php endforeach; ?></select></label></div>
      <div><label class="form-label field-label"><span>السعر *</span><input class="form-control num" name="price" type="number" autocomplete="off" inputmode="decimal" step="0.0001" min="0" required></label></div>
      <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency">
        <?php foreach (CurrencyService::CURRENCIES as $code => $label): ?><option value="<?= e($code) ?>"><?= e($code) ?> — <?= e($label) ?></option><?php endforeach; ?></select></label></div>
      <div><label class="form-label field-label"><span>المورد</span><select class="form-select" name="supplier_id"><option value="">بدون مورد محدد</option>
        <?php foreach ($suppliers as $supplier): ?><option value="<?= e($supplier['id']) ?>"><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label></div>
      <div><label class="form-label field-label"><span>تاريخ تحديث السعر</span><input class="form-control num" name="price_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
      <div><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes"></label></div>
    </div>
    <button class="btn btn-primary mt-3 px-4" type="submit">تسجيل السعر</button>
  </form>
</section>
<?php endif; ?>

<section class="panel section-gap" id="history">
  <h3><?= $historyMaterial !== null ? 'سجل أسعار: ' . e($historyMaterial['name']) : 'أحدث الأسعار المسجلة' ?></h3>
  <?php $rows = $historyMaterial !== null ? $history : $recentPrices; ?>
  <?php if ($rows === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-tags" aria-hidden="true"></i></span><h3>لا أسعار مسجلة بعد</h3><p>سجّل أول سعر لمادة وسيظهر هنا مع تاريخه ومورده.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="bunyan-table">
      <thead><tr><th scope="col">المادة</th><th scope="col">السعر</th><th scope="col">المورد</th><th scope="col">تاريخ السعر</th><th scope="col">ملاحظات</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr><td><strong><?= e($row['material_name'] ?? $historyMaterial['name']) ?></strong> <span class="text-muted">(<?= e($row['unit'] ?? $historyMaterial['unit']) ?>)</span></td>
        <td class="money-strong num"><?= e(money($row['price'], (string) $row['currency'])) ?></td>
        <td><?= e($row['supplier_name'] ?: '—') ?></td><td class="num"><?= e($row['price_date']) ?></td><td><?= e($row['notes'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>

<div class="dashboard-grid section-gap">
  <section class="panel" id="categories">
    <h3>تصنيفات المواد</h3>
    <?php if ($canManage): ?>
      <form method="post" action="<?= e($basePath) ?>/materials/store" class="mb-3">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="category_create">
        <div class="d-flex gap-2 flex-wrap"><input class="form-control" style="max-width:260px" name="name" required placeholder="اسم التصنيف">
        <input class="form-control" style="max-width:260px" name="description" placeholder="وصف اختياري">
        <button class="btn btn-primary px-3" type="submit">إضافة</button></div>
      </form>
    <?php endif; ?>
    <?php if ($categories === []): ?><p class="text-muted">لا تصنيفات بعد. مثال: أسمنت، حديد، بلوك، أخشاب، كهرباء.</p><?php endif; ?>
    <ul class="list-group list-group-flush">
    <?php foreach ($categories as $category): ?>
      <li class="list-group-item d-flex justify-content-between align-items-center gap-2 px-0">
        <span><strong><?= e($category['name']) ?></strong><?php if (!empty($category['description'])): ?> <span class="text-muted">— <?= e($category['description']) ?></span><?php endif; ?></span>
        <?php if ($canManage): ?>
          <span class="text-nowrap">
            <details class="inline-edit d-inline-block"><summary>تعديل</summary>
              <form class="edit-box" method="post" action="<?= e($basePath) ?>/materials/store">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="category_update"><input type="hidden" name="id" value="<?= e($category['id']) ?>">
                <input class="form-control mb-2" name="name" required value="<?= e($category['name']) ?>">
                <input class="form-control mb-2" name="description" value="<?= e($category['description']) ?>">
                <button class="btn btn-primary px-3" type="submit">حفظ</button>
              </form>
            </details>
            <form class="d-inline" method="post" action="<?= e($basePath) ?>/materials/store" onsubmit="return confirm('حذف التصنيف؟ ستبقى المواد دون تصنيف.')">
              <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="category_delete"><input type="hidden" name="id" value="<?= e($category['id']) ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button>
            </form>
          </span>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
    </ul>
  </section>

  <section class="panel" id="suppliers">
    <h3>الموردون</h3>
    <?php if ($canManage): ?>
      <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة مورد</summary>
        <form class="edit-box" method="post" action="<?= e($basePath) ?>/materials/store">
          <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="supplier_create">
          <div class="form-grid">
            <div><label class="form-label field-label"><span>الاسم *</span><input class="form-control" name="name" required></label></div>
            <div><label class="form-label field-label"><span>الهاتف</span><input class="form-control num" name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr"></label></div>
            <div><label class="form-label field-label"><span>البريد</span><input class="form-control" name="email" type="email" spellcheck="false" dir="ltr"></label></div>
            <div class="span-3"><label class="form-label field-label"><span>العنوان</span><input class="form-control" name="address"></label></div>
            <div class="span-3"><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes"></label></div>
          </div>
          <button class="btn btn-primary mt-3 px-4" type="submit">إضافة المورد</button>
        </form>
      </details>
    <?php endif; ?>
    <?php if ($suppliers === []): ?><p class="text-muted mt-2">لا موردون بعد.</p><?php endif; ?>
    <ul class="list-group list-group-flush mt-2">
    <?php foreach ($suppliers as $supplier): ?>
      <li class="list-group-item px-0">
        <div class="d-flex justify-content-between gap-2 flex-wrap">
          <span><strong><?= e($supplier['name']) ?></strong>
          <?php if (!empty($supplier['phone'])): ?> <span class="text-muted num" dir="ltr"><?= e($supplier['phone']) ?></span><?php endif; ?>
          <?php if (!empty($supplier['address'])): ?><small class="d-block text-muted"><?= e($supplier['address']) ?></small><?php endif; ?></span>
          <?php if ($canManage): ?>
            <span class="text-nowrap">
              <details class="inline-edit d-inline-block"><summary>تعديل</summary>
                <form class="edit-box" method="post" action="<?= e($basePath) ?>/materials/store">
                  <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="supplier_update"><input type="hidden" name="id" value="<?= e($supplier['id']) ?>">
                  <div class="form-grid">
                    <div><label class="form-label field-label"><span>الاسم</span><input class="form-control" name="name" required value="<?= e($supplier['name']) ?>"></label></div>
                    <div><label class="form-label field-label"><span>الهاتف</span><input class="form-control num" name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" value="<?= e($supplier['phone']) ?>"></label></div>
                    <div><label class="form-label field-label"><span>البريد</span><input class="form-control" name="email" type="email" spellcheck="false" dir="ltr" value="<?= e($supplier['email']) ?>"></label></div>
                    <div class="span-3"><label class="form-label field-label"><span>العنوان</span><input class="form-control" name="address" value="<?= e($supplier['address']) ?>"></label></div>
                    <div class="span-3"><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes" value="<?= e($supplier['notes']) ?>"></label></div>
                  </div>
                  <button class="btn btn-primary mt-3 px-4" type="submit">حفظ المورد</button>
                </form>
              </details>
              <form class="d-inline" method="post" action="<?= e($basePath) ?>/materials/store" onsubmit="return confirm('حذف المورد؟')">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="supplier_delete"><input type="hidden" name="id" value="<?= e($supplier['id']) ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button>
              </form>
            </span>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
    </ul>
  </section>
</div>
