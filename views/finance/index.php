<?php /** @var string $basePath @var array $accessibleProjects @var ?array $project @var ?array $summary @var array $budgets @var array $expenses @var array $purchases @var array $stages @var array $rates @var array $materialsList @var array $suppliers @var bool $canManage @var bool $canRates @var ?array $budgetTemplates @var string $csrfToken @var ?string $success @var ?string $error */
use App\Models\Finance;
use App\Services\CurrencyService;
use App\Services\FinanceService;
$pid = $project !== null ? (int) $project['id'] : 0;
$templates = $budgetTemplates ?? FinanceService::budgetTemplates();
$stageStatusLabels = Finance::STAGE_STATUSES + ['delayed' => 'متأخرة'];
$base = $project !== null ? (string) $project['base_currency'] : 'YER';
$currencyOptions = static function (string $selected) use ($base): string {
    $html = '';
    foreach (CurrencyService::CURRENCIES as $code => $label) {
        $html .= '<option value="' . e($code) . '"' . ($selected === $code ? ' selected' : '') . '>' . e($code) . ' — ' . e($label) . '</option>';
    }
    return $html;
}; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div><h2>الإدارة المالية</h2><p>ميزانيات ومصروفات ومشتريات ومراحل بناء، بتحويل عملات موثق بسعر محفوظ مع كل عملية. لا تُجمع عملات مختلفة مباشرة أبداً.</p></div>
  <form class="toolbar" method="get" action="<?= e($basePath) ?>/finance">
    <div><label class="form-label" for="project_id">المشروع</label>
      <select class="form-select" id="project_id" name="project_id" onchange="this.form.submit()">
        <?php if ($accessibleProjects === []): ?><option value="">لا مشاريع</option><?php endif; ?>
        <?php foreach ($accessibleProjects as $candidate): ?>
          <option value="<?= e($candidate['id']) ?>" <?= $pid === (int) $candidate['id'] ? 'selected' : '' ?>><?= e($candidate['name']) ?> (<?= e($candidate['base_currency']) ?>)</option>
        <?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline-primary py-2 px-3" type="submit">عرض</button>
  </form>
</section>

<?php if ($project === null): ?>
  <section class="panel"><div class="empty-state"><span class="empty-icon"><i class="bi bi-wallet2" aria-hidden="true"></i></span>
    <h3>لا مشروع لعرض ماليته</h3><p>أنشئ مشروعاً أولاً، ثم سجّل ميزانيته ومصروفاته ومراحله هنا.</p>
    <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a></div></section>
<?php else: ?>

<nav class="anchor-nav" aria-label="أقسام المالية">
  <a href="#summary">الملخص</a><a href="#budgets">الميزانيات</a><a href="#expenses">المصروفات</a><a href="#purchases">المشتريات</a><a href="#stages">المراحل</a><a href="#rates">أسعار الصرف</a>
</nav>

<section id="summary" class="stats-grid" aria-label="ملخص مالي">
  <article class="stat"><div class="stat-label"><i class="bi bi-piggy-bank" aria-hidden="true"></i> إجمالي المخطط (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($summary['planned'])) ?></div><div class="stat-note">محول بسعر محفوظ وقت تسجيل كل ميزانية.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-receipt" aria-hidden="true"></i> إجمالي الفعلي (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($summary['actual'])) ?></div><div class="stat-note"><?= $summary['spent_percent'] === null ? 'لا مخطط بعد لحساب نسبة الصرف.' : 'نسبة الصرف من المخطط: <span class="num">' . e(num($summary['spent_percent'])) . '%</span>' ?></div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-wallet2" aria-hidden="true"></i> المتبقي (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($summary['remaining'])) ?></div><div class="stat-note">متوسط إنجاز المراحل: <span class="num"><?= e(num($summary['progress'])) ?>%</span></div></article>
</section>

<section class="panel">
  <h3>المبالغ الأصلية حسب العملة</h3>
  <p class="panel-sub">عرض منفصل لكل عملة دون جمعها معاً. الإجماليات أعلاه بالعملة الأساسية <?= e($base) ?> فقط وبأسعار محفوظة.</p>
  <?php if ($summary['by_currency'] === []): ?><p class="text-muted">لا ميزانيات أو مصروفات مسجلة بعد لهذا المشروع.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="bunyan-table"><thead><tr><th scope="col">العملة</th><th scope="col">ميزانيات أصلية</th><th scope="col">مصروفات أصلية</th></tr></thead><tbody>
    <?php foreach ($summary['by_currency'] as $currency => $totals): ?>
      <tr><td><strong><?= e($currency) ?></strong></td><td class="num"><?= e(money($totals['budgets'] ?? 0, $currency)) ?></td><td class="num"><?= e(money($totals['expenses'] ?? 0, $currency)) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="panel section-gap" id="budgets">
  <h3>الميزانيات</h3>
  <?php if ($canManage): ?>
  <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة ميزانية</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/finance/store">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="budget_create"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
      <div class="form-grid">
        <div><label class="form-label field-label"><span>اسم الميزانية *</span><input class="form-control" name="name" required placeholder="ميزانية الهيكل"></label></div>
        <div><label class="form-label field-label"><span>المبلغ *</span><input class="form-control num money-input" name="amount" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required></label></div>
        <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency"><?= $currencyOptions($base) ?></select></label></div>
        <div><label class="form-label field-label"><span>تاريخ التحويل</span><input class="form-control num" name="budget_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
        <div class="span-2"><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes"></label></div>
      </div>
      <p class="text-muted mt-2 mb-0">إذا اخترت عملة غير <?= e($base) ?> فيجب وجود سعر صرف مسجل بتاريخ التحويل أو قبله، وسيُحفظ السعر المستخدم مع الميزانية.</p>
      <button class="btn btn-primary mt-3 px-4" type="submit">إضافة الميزانية</button>
    </form>
  </details>
  <details class="inline-edit"><summary><i class="bi bi-layout-text-sidebar-reverse" aria-hidden="true"></i> تطبيق قالب ميزانية جاهز</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/finance/store">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="budget_template_apply"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
      <p class="text-muted">يوزع القالب إجمالياً تحدده أنت على مراحل البناء الثماني بنسب مئوية فقط — دون أي أسعار سوق — وينشئ ميزانية لكل مرحلة قابلة للتعديل والحذف بعدها كأي ميزانية. إن وُجدت ميزانيات مسجلة أصلاً يُرفض التطبيق حتى لا تتكرر.</p>
      <?php if ($budgets !== []): ?><div class="alert alert-warning" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i>توجد ميزانيات مسجلة لهذا المشروع، لذا لن يُطبق القالب. احذف الميزانيات الحالية يدوياً أولاً إن أردت البدء من قالب.</div><?php endif; ?>
      <div class="form-grid">
        <div><label class="form-label field-label"><span>قالب التوزيع *</span><select class="form-select" name="template_key" data-template-select required>
          <?php foreach ($templates as $template): ?><option value="<?= e($template['key']) ?>"><?= e($template['label']) ?></option><?php endforeach; ?></select></label></div>
        <div><label class="form-label field-label"><span>إجمالي الميزانية *</span><input class="form-control num money-input" name="total_amount" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required placeholder="مثال: 10,000,000"></label></div>
        <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency"><?= $currencyOptions($base) ?></select></label></div>
      </div>
      <?php $firstTemplate = true; foreach ($templates as $template): ?>
      <div class="mt-3" data-template-preview="<?= e($template['key']) ?>"<?= $firstTemplate ? '' : ' hidden' ?>>
        <p class="panel-sub mb-2"><strong>نسب قالب «<?= e($template['label']) ?>»</strong> — <?= e($template['description']) ?> المجموع <span class="num">100%</span>.</p>
        <div class="table-wrap"><table class="bunyan-table"><thead><tr><th scope="col">المرحلة</th><th scope="col">النسبة من الإجمالي</th></tr></thead><tbody>
          <?php foreach ($template['items'] as $item): ?><tr><td><?= e($item['stage']) ?></td><td class="num"><?= e(num($item['percent'])) ?>%</td></tr><?php endforeach; ?>
        </tbody></table></div>
      </div>
      <?php $firstTemplate = false; endforeach; ?>
      <p class="text-muted mt-2 mb-0">إذا اخترت عملة غير <?= e($base) ?> فيجب وجود سعر صرف مسجل، وسيُحفظ السعر المستخدم مع كل ميزانية منشأة.</p>
      <button class="btn btn-primary mt-3 px-4" type="submit"<?= $budgets !== [] ? ' disabled' : '' ?>>تطبيق القالب وإنشاء ميزانيات المراحل</button>
    </form>
  </details>
  <?php endif; ?>
  <?php if ($budgets === []): ?><p class="text-muted mt-2">لا ميزانيات مسجلة بعد.</p>
  <?php else: ?>
  <div class="table-wrap mt-2"><table class="bunyan-table"><thead><tr><th scope="col">الميزانية</th><th scope="col">المبلغ الأصلي</th><th scope="col">المحول (<?= e($base) ?>)</th><th scope="col">سعر التحويل المحفوظ</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead><tbody>
    <?php foreach ($budgets as $budget): ?>
      <tr><td><strong><?= e($budget['name']) ?></strong><?php if (!empty($budget['notes'])): ?><small class="d-block text-muted"><?= e($budget['notes']) ?></small><?php endif; ?></td>
      <td class="num"><?= e(money($budget['amount'], (string) $budget['currency'])) ?></td>
      <td class="money-strong num"><?= e(money($budget['converted_amount'] ?? 0, $base)) ?></td>
      <td class="num"><?= e($budget['exchange_rate_snapshot'] === null ? '—' : num($budget['exchange_rate_snapshot'], 8)) ?></td>
      <td><?php if ($canManage): ?><form method="post" action="<?= e($basePath) ?>/finance/store" onsubmit="return confirm('حذف الميزانية؟')">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="budget_delete">
        <input type="hidden" name="project_id" value="<?= e($pid) ?>"><input type="hidden" name="id" value="<?= e($budget['id']) ?>">
        <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="panel section-gap" id="expenses">
  <h3>المصروفات وسجل العمليات</h3>
  <?php if ($canManage): ?>
  <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> تسجيل مصروف</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/finance/store">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="expense_create"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
      <div class="form-grid">
        <div><label class="form-label field-label"><span>عنوان المصروف *</span><input class="form-control" name="name" required placeholder="أجور عمال الحفر"></label></div>
        <div><label class="form-label field-label"><span>التصنيف</span><input class="form-control" name="category" placeholder="عمالة / نقل / مواد"></label></div>
        <div><label class="form-label field-label"><span>المبلغ *</span><input class="form-control num money-input" name="amount" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required></label></div>
        <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency"><?= $currencyOptions($base) ?></select></label></div>
        <div><label class="form-label field-label"><span>تاريخ المصروف</span><input class="form-control num" name="expense_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
        <div><label class="form-label field-label"><span>المرحلة المرتبطة</span><select class="form-select" name="stage_id"><option value="">بدون مرحلة</option>
          <?php foreach ($stages as $stage): ?><option value="<?= e($stage['id']) ?>"><?= e($stage['name']) ?></option><?php endforeach; ?></select></label></div>
        <div><label class="form-label field-label"><span>الميزانية المرتبطة</span><select class="form-select" name="budget_id"><option value="">بدون ميزانية</option>
          <?php foreach ($budgets as $budget): ?><option value="<?= e($budget['id']) ?>"><?= e($budget['name']) ?></option><?php endforeach; ?></select></label></div>
        <div class="span-2"><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes"></label></div>
      </div>
      <button class="btn btn-primary mt-3 px-4" type="submit">تسجيل المصروف</button>
    </form>
  </details>
  <?php endif; ?>
  <?php if ($expenses === []): ?><p class="text-muted mt-2">لا مصروفات مسجلة بعد.</p>
  <?php else: ?>
  <div class="table-wrap mt-2"><table class="bunyan-table"><thead><tr><th scope="col">المصروف</th><th scope="col">المرحلة</th><th scope="col">التاريخ</th><th scope="col">الأصلي</th><th scope="col">المحول (<?= e($base) ?>)</th><th scope="col">السعر المحفوظ</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead><tbody>
    <?php foreach ($expenses as $expense): ?>
      <tr><td><strong><?= e($expense['title']) ?></strong><?php if (!empty($expense['category'])): ?><small class="d-block text-muted"><?= e($expense['category']) ?></small><?php endif; ?></td>
      <td><?= e($expense['stage_name'] ?: '—') ?></td><td class="num"><?= e($expense['expense_date']) ?></td>
      <td class="num"><?= e(money($expense['amount'], (string) $expense['currency'])) ?></td>
      <td class="money-strong num"><?= e(money($expense['converted_amount'] ?? 0, $base)) ?></td>
      <td class="num"><?= e($expense['exchange_rate_snapshot'] === null ? '—' : num($expense['exchange_rate_snapshot'], 8)) ?></td>
      <td><?php if ($canManage && empty($expense['purchase_id'])): ?><form method="post" action="<?= e($basePath) ?>/finance/store" onsubmit="return confirm('حذف المصروف؟')">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="expense_delete">
        <input type="hidden" name="project_id" value="<?= e($pid) ?>"><input type="hidden" name="id" value="<?= e($expense['id']) ?>">
        <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button></form>
        <?php elseif (!empty($expense['purchase_id'])): ?><span class="badge-status">من شراء</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="panel section-gap" id="purchases">
  <h3>المشتريات</h3>
  <p class="panel-sub">كل شراء يولّد مصروفاً مرتبطاً به تلقائياً داخل نفس العملية، فلا يتكرر الإدخال ولا تنفصل الأرقام.</p>
  <?php if ($canManage): ?>
  <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> تسجيل شراء</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/finance/store">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="purchase_create"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
      <div class="form-grid">
        <div><label class="form-label field-label"><span>عنوان الشراء *</span><input class="form-control" name="name" required placeholder="أسمنت — 100 كيس"></label></div>
        <div><label class="form-label field-label"><span>المادة</span><select class="form-select" name="material_id"><option value="">بدون مادة محددة</option>
          <?php foreach ($materialsList as $material): ?><option value="<?= e($material['id']) ?>"><?= e($material['name']) ?> (<?= e($material['unit']) ?>)</option><?php endforeach; ?></select></label></div>
        <div><label class="form-label field-label"><span>المورد</span><select class="form-select" name="supplier_id"><option value="">بدون مورد</option>
          <?php foreach ($suppliers as $supplier): ?><option value="<?= e($supplier['id']) ?>"><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label></div>
        <div><label class="form-label field-label"><span>الكمية *</span><input class="form-control num" name="quantity" type="number" autocomplete="off" inputmode="decimal" step="0.0001" min="0" required></label></div>
        <div><label class="form-label field-label"><span>سعر الوحدة *</span><input class="form-control num money-input" name="unit_price" type="number" autocomplete="off" inputmode="decimal" step="0.0001" min="0" required></label></div>
        <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency"><?= $currencyOptions($base) ?></select></label></div>
        <div><label class="form-label field-label"><span>تاريخ الشراء</span><input class="form-control num" name="purchase_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
        <div><label class="form-label field-label"><span>المرحلة</span><select class="form-select" name="stage_id"><option value="">بدون مرحلة</option>
          <?php foreach ($stages as $stage): ?><option value="<?= e($stage['id']) ?>"><?= e($stage['name']) ?></option><?php endforeach; ?></select></label></div>
        <div><label class="form-label field-label"><span>الميزانية</span><select class="form-select" name="budget_id"><option value="">بدون ميزانية</option>
          <?php foreach ($budgets as $budget): ?><option value="<?= e($budget['id']) ?>"><?= e($budget['name']) ?></option><?php endforeach; ?></select></label></div>
        <div class="span-3"><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes"></label></div>
      </div>
      <button class="btn btn-primary mt-3 px-4" type="submit">تسجيل الشراء والمصروف</button>
    </form>
  </details>
  <?php endif; ?>
  <?php if ($purchases === []): ?><p class="text-muted mt-2">لا مشتريات مسجلة بعد.</p>
  <?php else: ?>
  <div class="table-wrap mt-2"><table class="bunyan-table"><thead><tr><th scope="col">الشراء</th><th scope="col">المادة / المورد</th><th scope="col">الكمية × السعر</th><th scope="col">الإجمالي</th><th scope="col">المحول (<?= e($base) ?>)</th><th scope="col">التاريخ</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead><tbody>
    <?php foreach ($purchases as $purchase): ?>
      <tr><td><strong><?= e($purchase['title']) ?></strong><small class="d-block text-muted"><?= e($purchase['stage_name'] ?: 'بدون مرحلة') ?></small></td>
      <td><?= e($purchase['material_name'] ?: '—') ?> / <?= e($purchase['supplier_name'] ?: '—') ?></td>
      <td class="num"><?= e(num($purchase['quantity'], 4)) ?> × <?= e(money($purchase['unit_price'])) ?></td>
      <td class="num"><?= e(money($purchase['total_amount'], (string) $purchase['currency'])) ?></td>
      <td class="money-strong num"><?= e(money($purchase['converted_amount'] ?? 0, $base)) ?></td>
      <td class="num"><?= e($purchase['purchase_date']) ?></td>
      <td><?php if ($canManage): ?><form method="post" action="<?= e($basePath) ?>/finance/store" onsubmit="return confirm('حذف الشراء ومصروفه المرتبط؟')">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="purchase_delete">
        <input type="hidden" name="project_id" value="<?= e($pid) ?>"><input type="hidden" name="id" value="<?= e($purchase['id']) ?>">
        <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<section class="panel section-gap" id="stages">
  <h3>مراحل البناء القابلة للتخصيص</h3>
  <p class="panel-sub">أُنشئ قالب افتراضي من 8 مراحل عند إنشاء المشروع. عدّل الاسم والترتيب والحالة والميزانية ونسبة الإنجاز والتواريخ، أو أضف مراحل جديدة.</p>
  <?php if ($canManage): ?>
  <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة مرحلة</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/finance/store">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="stage_create"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
      <div class="form-grid">
        <div><label class="form-label field-label"><span>اسم المرحلة *</span><input class="form-control" name="name" required></label></div>
        <div><label class="form-label field-label"><span>الترتيب</span><input class="form-control num" name="sort_order" type="number" autocomplete="off" inputmode="numeric" value="<?= e(count($stages) + 1) ?>"></label></div>
        <div><label class="form-label field-label"><span>الحالة</span><select class="form-select" name="status">
          <?php foreach (Finance::STAGE_STATUSES as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label></div>
        <div><label class="form-label field-label"><span>ميزانية المرحلة</span><input class="form-control num money-input" name="budget_amount" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="0"></label></div>
        <div><label class="form-label field-label"><span>عملة الميزانية</span><select class="form-select" name="currency"><?= $currencyOptions($base) ?></select></label></div>
        <div><label class="form-label field-label"><span>نسبة الإنجاز %</span><input class="form-control num" name="progress_percent" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" max="100" value="0"></label></div>
        <div><label class="form-label field-label"><span>تاريخ البداية</span><input class="form-control num" name="start_date" type="date" autocomplete="off"></label></div>
        <div><label class="form-label field-label"><span>تاريخ النهاية</span><input class="form-control num" name="end_date" type="date" autocomplete="off"></label></div>
        <div><label class="form-label field-label"><span>تاريخ تحويل الميزانية</span><input class="form-control num" name="budget_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
      </div>
      <button class="btn btn-primary mt-3 px-4" type="submit">إضافة المرحلة</button>
    </form>
  </details>
  <?php endif; ?>
  <div class="table-wrap mt-2"><table class="bunyan-table">
    <thead><tr><th scope="col">المرحلة</th><th scope="col">الحالة</th><th scope="col">الإنجاز</th><th scope="col">الميزانية (<?= e($base) ?>)</th><th scope="col">الفعلي (<?= e($base) ?>)</th><th scope="col">التواريخ</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead>
    <tbody>
    <?php foreach ($stages as $stage): ?>
      <tr><td><strong><?= e($stage['name']) ?></strong></td>
      <?php $effectiveStatus = FinanceService::stageEffectiveStatus($stage); ?>
      <td><span class="badge-status <?= e($effectiveStatus) ?>"<?= $effectiveStatus === 'delayed' ? ' style="background:#FDECEC;color:#8B1E1E;border:1px solid #E5A3A3" title="تجاوزت تاريخ النهاية ولم تكتمل بعد (الحالة المخزنة: ' . e($stageStatusLabels[$stage['status']] ?? $stage['status']) . ')"' : '' ?>><?php if ($effectiveStatus === 'delayed'): ?><i class="bi bi-alarm" aria-hidden="true"></i> <?php endif; ?><?= e($stageStatusLabels[$effectiveStatus] ?? $effectiveStatus) ?></span></td>
      <td style="min-width:140px"><div class="progress" role="progressbar" aria-label="نسبة الإنجاز" aria-valuenow="<?= e($stage['progress_percent']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?= e(min(100, (float) $stage['progress_percent'])) ?>%"></div></div><small class="num"><?= e(num($stage['progress_percent'])) ?>%</small></td>
      <td class="num"><?= e(money($stage['converted_budget_amount'] ?? 0)) ?></td>
      <td class="money-strong num"><?= e(money($stage['actual_amount'])) ?></td>
      <td class="num"><?= e($stage['start_date'] ?: '—') ?> ← <?= e($stage['end_date'] ?: '—') ?></td>
      <td class="text-nowrap">
        <?php if ($canManage): ?>
          <details class="inline-edit d-inline-block"><summary>تعديل</summary>
            <form class="edit-box" method="post" action="<?= e($basePath) ?>/finance/store">
              <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="stage_update">
              <input type="hidden" name="project_id" value="<?= e($pid) ?>"><input type="hidden" name="id" value="<?= e($stage['id']) ?>">
              <div class="form-grid">
                <div><label class="form-label field-label"><span>الاسم</span><input class="form-control" name="name" required value="<?= e($stage['name']) ?>"></label></div>
                <div><label class="form-label field-label"><span>الترتيب</span><input class="form-control num" name="sort_order" type="number" autocomplete="off" inputmode="numeric" value="<?= e($stage['sort_order']) ?>"></label></div>
                <div><label class="form-label field-label"><span>الحالة</span><select class="form-select" name="status">
                  <?php foreach (Finance::STAGE_STATUSES as $value => $label): ?><option value="<?= e($value) ?>" <?= $stage['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label></div>
                <div><label class="form-label field-label"><span>الميزانية</span><input class="form-control num money-input" name="budget_amount" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($stage['budget_amount']) ?>"></label></div>
                <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency"><?= $currencyOptions((string) $stage['currency']) ?></select></label></div>
                <div><label class="form-label field-label"><span>الإنجاز %</span><input class="form-control num" name="progress_percent" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" max="100" value="<?= e($stage['progress_percent']) ?>"></label></div>
                <div><label class="form-label field-label"><span>البداية</span><input class="form-control num" name="start_date" type="date" autocomplete="off" value="<?= e($stage['start_date']) ?>"></label></div>
                <div><label class="form-label field-label"><span>النهاية</span><input class="form-control num" name="end_date" type="date" autocomplete="off" value="<?= e($stage['end_date']) ?>"></label></div>
                <div><label class="form-label field-label"><span>تاريخ التحويل</span><input class="form-control num" name="budget_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
              </div>
              <button class="btn btn-primary mt-3 px-4" type="submit">حفظ المرحلة</button>
            </form>
          </details>
          <form class="d-inline" method="post" action="<?= e($basePath) ?>/finance/store" onsubmit="return confirm('حذف المرحلة؟ ستبقى مصروفاتها دون مرحلة.')">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="stage_delete">
            <input type="hidden" name="project_id" value="<?= e($pid) ?>"><input type="hidden" name="id" value="<?= e($stage['id']) ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button>
          </form>
        <?php endif; ?>
      </td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>

<section class="panel section-gap" id="rates">
  <h3>أسعار الصرف اليدوية</h3>
  <p class="panel-sub">السعر يعني: وحدة واحدة من عملة المصدر = السعر من عملة الهدف. مثال: من SAR إلى YER بسعر 140 يعني الريال السعودي الواحد يساوي 140 ريالاً يمنياً. عند غياب سعر لازم تتوقف العملية بتنبيه واضح ولا يُخترع سعر.</p>
  <?php if ($canRates): ?>
  <form method="post" action="<?= e($basePath) ?>/finance/store">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="rate_create"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
    <div class="form-grid">
      <div><label class="form-label field-label"><span>من عملة</span><select class="form-select" name="from_currency"><?= $currencyOptions('SAR') ?></select></label></div>
      <div><label class="form-label field-label"><span>إلى عملة</span><select class="form-select" name="to_currency"><?= $currencyOptions('YER') ?></select></label></div>
      <div><label class="form-label field-label"><span>سعر التحويل *</span><input class="form-control num" name="rate" type="number" autocomplete="off" inputmode="decimal" step="0.00000001" min="0" required placeholder="140"></label></div>
      <div><label class="form-label field-label"><span>تاريخ السريان</span><input class="form-control num" name="effective_date" type="date" autocomplete="off" value="<?= e(date('Y-m-d')) ?>"></label></div>
      <div class="span-2"><label class="form-label field-label"><span>ملاحظات</span><input class="form-control" name="notes" placeholder="سعر السوق المحلي"></label></div>
    </div>
    <button class="btn btn-primary mt-3 px-4" type="submit">تسجيل سعر الصرف</button>
  </form>
  <?php endif; ?>
  <?php if ($rates === []): ?>
    <div class="alert alert-warning mt-3" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i>لا أسعار صرف مسجلة بعد. أي عملية بعملة مختلفة عن عملة المشروع الأساسية ستتوقف حتى تُدخل السعر يدوياً هنا.</div>
  <?php else: ?>
  <div class="table-wrap mt-3"><table class="bunyan-table"><thead><tr><th scope="col">من</th><th scope="col">إلى</th><th scope="col">السعر</th><th scope="col">تاريخ السريان</th><th scope="col">تاريخ الإدخال</th><th scope="col">ملاحظات</th></tr></thead><tbody>
    <?php foreach ($rates as $rate): ?>
      <tr><td><strong><?= e($rate['from_currency']) ?></strong></td><td><strong><?= e($rate['to_currency']) ?></strong></td>
      <td class="money-strong num"><?= e(num($rate['rate'], 8)) ?></td><td class="num"><?= e($rate['effective_date']) ?></td>
      <td class="num"><?= e($rate['created_at']) ?></td><td><?= e($rate['notes'] ?: '—') ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
