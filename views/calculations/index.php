<?php /** @var string $basePath @var array $accessibleProjects @var ?array $project @var array $plans @var ?array $plan @var ?array $run @var ?array $results @var array $assumptions @var array $items @var ?array $costSummary @var ?array $financeSummary @var array $stages @var array $materialsList @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */
use App\Services\CostCalculator;
use App\Services\CurrencyService;
use App\Services\PlanCalculationService;

$materialOptions = static function (?int $selected) use ($materialsList): string {
    $html = '<option value="0">دون ربط مادة (سعر يدوي لاحقاً)</option>';
    foreach ($materialsList as $material) {
        $price = $material['latest_price'] !== null
            ? ' — آخر سعر ' . money($material['latest_price']) . ' ' . $material['latest_currency'] . '/' . $material['unit']
            : ' — لا سعر مسجل';
        $html .= '<option value="' . e($material['id']) . '"' . ($selected === (int) $material['id'] ? ' selected' : '') . '>'
            . e($material['name'] . $price) . '</option>';
    }
    return $html;
};
$stageOptions = static function (?int $selected) use ($stages): string {
    $html = '<option value="0">دون مرحلة</option>';
    foreach ($stages as $stage) {
        $html .= '<option value="' . e($stage['id']) . '"' . ($selected === (int) $stage['id'] ? ' selected' : '') . '>'
            . e($stage['name']) . '</option>';
    }
    return $html;
};
$val = static fn ($v): string => $v === null ? '' : e($v);
?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>الحسابات الهندسية وجدول الكميات BOQ</h2>
    <p>كميات تقديرية مشتقة من JSON المخطط المحفوظ نفسه، بافتراضات تدخلها أنت وتُحفظ مع كل حساب. لا معاملات استهلاك مخترعة: أي مدخل ناقص يظهر «غير مكتمل» بدل رقم مضلل.</p>
  </div>
  <?php if ($project !== null && $plan !== null): ?>
    <div class="d-flex gap-2 flex-wrap">
      <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans/3d?id=<?= e($plan['id']) ?>"><i class="bi bi-box ms-1" aria-hidden="true"></i> العرض 3D</a>
      <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans/editor?id=<?= e($plan['id']) ?>"><i class="bi bi-rulers ms-1" aria-hidden="true"></i> محرر 2D</a>
      <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/projects/show?id=<?= e($project['id']) ?>">المشروع</a>
    </div>
  <?php endif; ?>
</section>

<div class="alert alert-warning" role="note">
  <i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i>
  <strong>تنبيه مسؤولية هندسية:</strong> كل النتائج هنا تقديرية للمساعدة في التخطيط فقط، وليست تصاميم تنفيذية
  للأساسات أو الأعمدة أو الكمرات أو التسليح، ولا توصيات إنشائية معتمدة. اعتماد التصميم الإنشائي النهائي يتطلب مراجعة مهندس مدني مختص.
</div>

<?php if ($accessibleProjects === []): ?>
  <section class="panel"><div class="empty-state compact"><span class="empty-icon"><i class="bi bi-folder2-open" aria-hidden="true"></i></span>
    <h3>لا مشاريع بعد</h3><p>أنشئ مشروعاً ومخططاً 2D أولاً، ثم احسب الكميات من المخطط المحفوظ.</p>
    <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/projects/create">إنشاء مشروع</a></div></section>
<?php else: ?>
<section class="panel">
  <form method="get" action="<?= e($basePath) ?>/calculations" class="form-grid align-items-end">
    <div><label class="form-label" for="calc-project">المشروع</label>
      <select class="form-select" id="calc-project" name="project_id" onchange="this.form.submit()">
        <?php foreach ($accessibleProjects as $candidate): ?>
          <option value="<?= e($candidate['id']) ?>" <?= $project !== null && (int) $candidate['id'] === (int) $project['id'] ? 'selected' : '' ?>><?= e($candidate['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div><label class="form-label" for="calc-plan">المخطط المحفوظ</label>
      <select class="form-select" id="calc-plan" name="plan_id" onchange="this.form.submit()" <?= $plans === [] ? 'disabled' : '' ?>>
        <?php foreach ($plans as $candidate): ?>
          <option value="<?= e($candidate['id']) ?>" <?= $plan !== null && (int) $candidate['id'] === (int) $plan['id'] ? 'selected' : '' ?>>
            <?= e($candidate['name']) ?> (إصدار <?= e($candidate['current_version']) ?>)
          </option>
        <?php endforeach; ?>
      </select></div>
    <div><noscript><button class="btn btn-primary px-4" type="submit">عرض</button></noscript></div>
  </form>
  <?php if ($project !== null): ?>
    <p class="text-muted mt-2 mb-0">العملة الأساسية للمشروع: <strong><?= e($project['base_currency']) ?></strong>
    (<?= e(CurrencyService::CURRENCIES[$project['base_currency']] ?? '') ?>). أسعار الصرف يدوية ومحفوظة مع كل بند؛ لا تُجمع عملات مختلفة مباشرة.</p>
  <?php endif; ?>
</section>

<?php if ($project !== null && $plan === null): ?>
  <section class="panel section-gap"><div class="empty-state compact"><span class="empty-icon"><i class="bi bi-rulers" aria-hidden="true"></i></span>
    <h3>لا مخطط محفوظ في هذا المشروع</h3><p>أنشئ مخططاً وارسم الجدران والغرف والفتحات واحفظه، ثم عد هنا لحساب الكميات وتوليد BOQ.</p>
    <a class="btn btn-primary px-4" href="<?= e($basePath) ?>/plans?project_id=<?= e($project['id']) ?>">إنشاء مخطط 2D</a></div></section>
<?php endif; ?>

<?php if ($project !== null && $plan !== null && $canManage): ?>
<section class="panel section-gap" id="assumptions">
  <h3>افتراضات الحساب — مخطط «<?= e($plan['name']) ?>» إصدار <span class="num"><?= e($plan['current_version']) ?></span></h3>
  <p class="panel-sub">اترك أي حقل فارغاً إذا لم تتوفر بياناته؛ ستظهر النتيجة «غير مكتملة» مع ذكر المدخل الناقص، ولن يُخترع رقم. تُحفظ الافتراضات والنتائج مع كل تشغيل حساب.</p>
  <form method="post" action="<?= e($basePath) ?>/calculations/run">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="project_id" value="<?= e($project['id']) ?>">
    <input type="hidden" name="plan_id" value="<?= e($plan['id']) ?>">

    <h4 class="calc-subtitle"><i class="bi bi-bricks ms-1" aria-hidden="true"></i> البلوك</h4>
    <div class="form-grid">
      <div><label class="form-label field-label"><span>طول البلوك (م)</span><input class="form-control num" name="block[length]" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" value="<?= $val($assumptions['block']['length']) ?>" placeholder="مثال: 0.40"></label></div>
      <div><label class="form-label field-label"><span>ارتفاع البلوك (م)</span><input class="form-control num" name="block[height]" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" value="<?= $val($assumptions['block']['height']) ?>" placeholder="مثال: 0.20"></label></div>
      <div><label class="form-label field-label"><span>سماكة فواصل المونة (م)</span><input class="form-control num" name="block[joint]" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" max="0.2" value="<?= $val($assumptions['block']['joint']) ?>" placeholder="مثال: 0.01"></label></div>
      <div><label class="form-label field-label"><span>نسبة الهدر % (اختيارية)</span><input class="form-control num" name="block[waste_percent]" type="number" autocomplete="off" inputmode="decimal" step="0.1" min="0" max="100" value="<?= $val($assumptions['block']['waste_percent']) ?>"></label></div>
      <div><label class="form-label field-label"><span>مادة البلوك المسعّرة</span><select class="form-select" name="block[material_id]"><?= $materialOptions($assumptions['block']['material_id']) ?></select></label></div>
      <div><label class="form-label field-label"><span>مرحلة البناء</span><select class="form-select" name="block[stage_id]"><?= $stageOptions($assumptions['block']['stage_id']) ?></select></label></div>
    </div>

    <h4 class="calc-subtitle"><i class="bi bi-box-seam ms-1" aria-hidden="true"></i> عناصر خرسانية بأبعاد مدخلة (حجم فقط، لا تصميم إنشائي)</h4>
    <div id="concrete-rows">
      <?php $elements = $assumptions['concrete']['elements'] !== [] ? $assumptions['concrete']['elements'] : [['name' => '', 'length' => null, 'width' => null, 'height' => null, 'count' => null]]; ?>
      <?php foreach ($elements as $i => $element): ?>
      <div class="form-grid calc-row">
        <div><label class="form-label field-label"><span>اسم العنصر</span><input class="form-control" name="concrete_elements[<?= e($i) ?>][name]" value="<?= e($element['name']) ?>" placeholder="قاعدة / عمود / كمرة…"></label></div>
        <div><label class="form-label field-label"><span>الطول (م)</span><input class="form-control num" name="concrete_elements[<?= e($i) ?>][length]" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" value="<?= $val($element['length']) ?>"></label></div>
        <div><label class="form-label field-label"><span>العرض (م)</span><input class="form-control num" name="concrete_elements[<?= e($i) ?>][width]" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" value="<?= $val($element['width']) ?>"></label></div>
        <div><label class="form-label field-label"><span>الارتفاع (م)</span><input class="form-control num" name="concrete_elements[<?= e($i) ?>][height]" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" value="<?= $val($element['height']) ?>"></label></div>
        <div><label class="form-label field-label"><span>العدد</span><input class="form-control num" name="concrete_elements[<?= e($i) ?>][count]" type="number" autocomplete="off" inputmode="numeric" step="1" min="1" value="<?= $val($element['count']) ?>"></label></div>
      </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-add-row="concrete"><i class="bi bi-plus-lg ms-1" aria-hidden="true"></i> عنصر آخر</button>
    <div class="form-grid mt-3">
      <div><label class="form-label field-label"><span>هدر الخرسانة %</span><input class="form-control num" name="concrete_waste_percent" type="number" autocomplete="off" inputmode="decimal" step="0.1" min="0" max="100" value="<?= $val($assumptions['concrete']['waste_percent']) ?>"></label></div>
      <div><label class="form-label field-label"><span>مادة الخرسانة المسعّرة</span><select class="form-select" name="concrete_material_id"><?= $materialOptions($assumptions['concrete']['material_id']) ?></select></label></div>
      <div><label class="form-label field-label"><span>مرحلة البناء</span><select class="form-select" name="concrete_stage_id"><?= $stageOptions($assumptions['concrete']['stage_id']) ?></select></label></div>
    </div>

    <h4 class="calc-subtitle"><i class="bi bi-clipboard-data ms-1" aria-hidden="true"></i> كميات مواد بمعاملات استهلاك تدخلها وتوثقها</h4>
    <p class="text-muted">الكمية = الأساس من المخطط × معاملك × (1 + الهدر%). مثال توثيقي فقط: مونة لكل م² جدار — القيمة مسؤوليتك ولا توجد قيمة افتراضية.</p>
    <div id="material-rows">
      <?php $rows = $assumptions['materials'] !== [] ? $assumptions['materials'] : [['name' => '', 'basis' => 'net_wall_area', 'coefficient' => null, 'unit' => '', 'waste_percent' => 0, 'material_id' => null, 'stage_id' => null, 'notes' => '']]; ?>
      <?php foreach ($rows as $i => $row): ?>
      <div class="calc-material-row">
        <div class="form-grid">
          <div><label class="form-label field-label"><span>اسم الكمية/المادة</span><input class="form-control" name="material_rows[<?= e($i) ?>][name]" value="<?= e($row['name']) ?>" placeholder="مونة بناء / لياسة / دهان…"></label></div>
          <div><label class="form-label field-label"><span>الأساس من المخطط</span><select class="form-select" name="material_rows[<?= e($i) ?>][basis]">
              <?php foreach (PlanCalculationService::BASES as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $row['basis'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select></label></div>
          <div><label class="form-label field-label"><span>معامل الاستهلاك (لكل وحدة أساس)</span><input class="form-control num" name="material_rows[<?= e($i) ?>][coefficient]" type="number" autocomplete="off" inputmode="decimal" step="0.0001" min="0" value="<?= $val($row['coefficient']) ?>"></label></div>
          <div><label class="form-label field-label"><span>وحدة الناتج</span><input class="form-control" name="material_rows[<?= e($i) ?>][unit]" value="<?= e($row['unit']) ?>" placeholder="كجم / م³ / كيس…"></label></div>
          <div><label class="form-label field-label"><span>الهدر %</span><input class="form-control num" name="material_rows[<?= e($i) ?>][waste_percent]" type="number" autocomplete="off" inputmode="decimal" step="0.1" min="0" max="100" value="<?= $val($row['waste_percent']) ?>"></label></div>
          <div><label class="form-label field-label"><span>المادة المسعّرة</span><select class="form-select" name="material_rows[<?= e($i) ?>][material_id]"><?= $materialOptions($row['material_id']) ?></select></label></div>
          <div><label class="form-label field-label"><span>مرحلة البناء</span><select class="form-select" name="material_rows[<?= e($i) ?>][stage_id]"><?= $stageOptions($row['stage_id']) ?></select></label></div>
          <div class="span-2"><label class="form-label field-label"><span>توثيق المعامل/ملاحظة</span><input class="form-control" name="material_rows[<?= e($i) ?>][notes]" value="<?= e($row['notes']) ?>" placeholder="مصدر المعامل أو مرجعه"></label></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-add-row="material"><i class="bi bi-plus-lg ms-1" aria-hidden="true"></i> كمية مادة أخرى</button>

    <div class="form-check mt-4">
      <input class="form-check-input" type="checkbox" id="generate-boq" name="generate_boq" value="1" checked>
      <label class="form-check-label" for="generate-boq">توليد/تحديث بنود BOQ من هذه الحسابات بأسعار المواد المسجلة (البنود اليدوية والمعدّلة يدوياً لا تُستبدل)</label>
    </div>
    <button class="btn btn-primary mt-3 px-4 py-2" type="submit"><i class="bi bi-calculator ms-1" aria-hidden="true"></i> حساب الكميات من المخطط المحفوظ</button>
  </form>
</section>
<?php endif; ?>

<?php if ($project !== null && $results !== null): ?>
<section class="section-gap" id="results">
  <div class="page-head"><div>
    <h2>نتائج آخر حساب</h2>
    <p>من إصدار المخطط <span class="num"><?= e($run['plan_version'] ?? '—') ?></span> بتاريخ <span class="num"><?= e($run['created_at'] ?? '') ?></span>.
    <?php if ($plan !== null && (int) ($run['plan_version'] ?? 0) !== (int) $plan['current_version']): ?>
      <strong>المخطط حُدّث بعد هذا الحساب؛ أعد الحساب لتطابق النتائج أحدث إصدار.</strong>
    <?php endif; ?></p>
  </div></div>

  <?php if ($results['incomplete'] !== []): ?>
    <div class="alert alert-warning" role="alert"><strong>نتائج غير مكتملة — مدخلات ناقصة:</strong>
      <ul class="mb-0"><?php foreach ($results['incomplete'] as $note): ?><li><?= e($note) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <?php $t = $results['totals']; ?>
  <div class="stats-grid">
    <article class="stat"><div class="stat-label"><i class="bi bi-door-open" aria-hidden="true"></i> مساحة الغرف</div><div class="stat-value num"><?= e(num($t['rooms_area'], 2)) ?> م²</div><div class="stat-note"><?= e($t['rooms_count']) ?> غرفة · العرض × العمق لكل غرفة</div></article>
    <article class="stat"><div class="stat-label"><i class="bi bi-bricks" aria-hidden="true"></i> مساحة الجدران الصافية</div><div class="stat-value num"><?= e(num($t['net_wall_area'], 2)) ?> م²</div><div class="stat-note">الإجمالية <?= e(num($t['gross_wall_area'], 2)) ?> م² − الفتحات <?= e(num($t['openings_area'], 2)) ?> م² (<?= e($t['openings_count']) ?> فتحة)</div></article>
    <article class="stat"><div class="stat-label"><i class="bi bi-box" aria-hidden="true"></i> حجم الجدران</div><div class="stat-value num"><?= e(num($t['wall_volume'], 3)) ?> م³</div><div class="stat-note"><?= e($t['walls_count']) ?> جدار · مجموع الأطوال <?= e(num($t['walls_length'], 2)) ?> م · الصافي × السماكة</div></article>
    <article class="stat"><div class="stat-label"><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i> عدد البلوك التقديري</div>
      <div class="stat-value num"><?= $results['blocks']['complete'] ? e(number_format((int) $results['blocks']['count'])) . ' حبة' : 'غير مكتمل' ?></div>
      <div class="stat-note"><?= $results['blocks']['complete'] ? e($results['blocks']['formula']) : 'مدخلات ناقصة: ' . e(implode('، ', $results['blocks']['missing'])) ?></div></article>
    <article class="stat"><div class="stat-label"><i class="bi bi-box-seam" aria-hidden="true"></i> حجم الخرسانة التقديري</div>
      <div class="stat-value num"><?= $results['concrete']['complete'] ? e(num($results['concrete']['total_volume'], 3)) . ' م³' : 'غير مكتمل' ?></div>
      <div class="stat-note"><?= $results['concrete']['complete'] ? 'الصافي ' . e(num($results['concrete']['net_volume'], 3)) . ' م³ + هدر ' . e(num($results['concrete']['waste_percent'], 1)) . '%' : 'مدخلات ناقصة: ' . e(implode('، ', $results['concrete']['missing'])) ?></div></article>
  </div>

  <?php foreach ($results['floors'] as $floor): ?>
  <section class="panel section-gap">
    <h3><?= e($floor['name']) ?> <span class="text-muted">· منسوب <span class="num"><?= e(num($floor['elevation'], 2)) ?></span> م · ارتفاع <span class="num"><?= e(num($floor['height'], 2)) ?></span> م</span></h3>
    <?php if ($floor['rooms'] !== []): ?>
    <div class="table-wrap"><table class="bunyan-table">
      <thead><tr><th scope="col">الغرفة</th><th scope="col">العرض (م)</th><th scope="col">العمق (م)</th><th scope="col">المساحة (م²)</th><th scope="col">طريقة الحساب</th></tr></thead>
      <tbody><?php foreach ($floor['rooms'] as $room): ?>
        <tr><td><strong><?= e($room['name']) ?></strong></td><td class="num"><?= e(num($room['width'], 2)) ?></td><td class="num"><?= e(num($room['depth'], 2)) ?></td>
        <td class="money-strong num"><?= e(num($room['area'], 2)) ?></td><td><?= e($room['formula']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($floor['walls'] !== []): ?>
    <div class="table-wrap mt-3"><table class="bunyan-table">
      <thead><tr><th scope="col">الجدار</th><th scope="col">الطول (م)</th><th scope="col">الارتفاع (م)</th><th scope="col">السماكة (م)</th><th scope="col">إجمالي (م²)</th><th scope="col">فتحات (م²)</th><th scope="col">صافي (م²)</th><th scope="col">الحجم (م³)</th></tr></thead>
      <tbody><?php foreach ($floor['walls'] as $wall): ?>
        <tr><td><span dir="ltr"><?= e($wall['id']) ?></span></td><td class="num"><?= e(num($wall['length'], 2)) ?></td><td class="num"><?= e(num($wall['height'], 2)) ?></td>
        <td class="num"><?= e(num($wall['thickness'], 2)) ?></td><td class="num"><?= e(num($wall['gross_area'], 2)) ?></td><td class="num"><?= e(num($wall['openings_area'], 2)) ?></td>
        <td class="money-strong num"><?= e(num($wall['net_area'], 2)) ?></td><td class="num"><?= e(num($wall['volume'], 3)) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <p class="text-muted mt-2 mb-0">الصافي = (الطول × الارتفاع) − مجموع مساحات الفتحات؛ الحجم = الصافي × السماكة.</p>
    <?php endif; ?>
    <?php if ($floor['rooms'] === [] && $floor['walls'] === []): ?>
      <p class="text-muted mb-0">هذا الطابق فارغ في المخطط المحفوظ.</p>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>

  <?php if ($results['materials'] !== []): ?>
  <section class="panel section-gap">
    <h3>كميات المواد بمعاملاتك الموثقة</h3>
    <div class="table-wrap"><table class="bunyan-table">
      <thead><tr><th scope="col">المادة/الكمية</th><th scope="col">الأساس</th><th scope="col">قيمة الأساس</th><th scope="col">المعامل</th><th scope="col">الهدر %</th><th scope="col">الكمية</th><th scope="col">الوحدة</th></tr></thead>
      <tbody><?php foreach ($results['materials'] as $material): ?>
        <tr><td><strong><?= e($material['name']) ?></strong></td><td><?= e($material['basis_label']) ?></td>
        <td class="num"><?= e(num($material['base_quantity'], 3)) ?></td><td class="num"><?= e(num($material['coefficient'], 4)) ?></td>
        <td class="num"><?= e(num($material['waste_percent'], 1)) ?></td>
        <td class="money-strong num"><?= $material['complete'] ? e(num($material['quantity'], 3)) : 'غير مكتمل' ?></td><td><?= e($material['unit']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <p class="text-muted mt-2 mb-0">الكمية = الأساس × معامل الاستهلاك المدخل منك × (1 + الهدر%).</p>
  </section>
  <?php endif; ?>
</section>
<?php elseif ($project !== null && $plan !== null): ?>
  <section class="panel section-gap"><div class="empty-state compact"><span class="empty-icon"><i class="bi bi-calculator" aria-hidden="true"></i></span>
    <h3>لا حساب محفوظ بعد لهذا المخطط</h3><p>أدخل افتراضاتك أعلاه واضغط «حساب الكميات»؛ ستظهر المساحات والأحجام والبلوك والخرسانة وكميات المواد بوحداتها وطريقة حسابها.</p></div></section>
<?php endif; ?>

<?php if ($project !== null): ?>
<section class="panel section-gap" id="boq">
  <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div><h3>جدول الكميات BOQ — <?= e($project['name']) ?></h3>
    <p class="panel-sub">بنود مولّدة من الحسابات بأسعار مواد مسجلة، وبنود يدوية موثقة للعمالة والنقل والمصاريف الإضافية. التعديل اليدوي على بند مولّد يميّزه ويحميه من إعادة التوليد ويُسجل في سجل النشاط.</p></div>
  </div>

  <?php if ($items === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-table" aria-hidden="true"></i></span>
      <h3>لا بنود BOQ بعد</h3><p>شغّل الحساب مع تفعيل التوليد، أو أضف بنداً يدوياً موثقاً بالأسفل.</p></div>
  <?php else: ?>
    <div class="table-wrap"><table class="bunyan-table">
      <thead><tr><th scope="col">البند</th><th scope="col">المرحلة</th><th scope="col">التصنيف</th><th scope="col">الوحدة</th><th scope="col">الكمية</th><th scope="col">سعر الوحدة</th><th scope="col">الإجمالي</th><th scope="col">المحول (<?= e($project['base_currency']) ?>)</th><th scope="col">المصدر</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead>
      <tbody>
      <?php foreach ($items as $item): ?>
        <tr>
          <td><strong><?= e($item['name']) ?></strong>
            <?php if (!empty($item['description'])): ?><small class="d-block text-muted"><?= e($item['description']) ?></small><?php endif; ?>
            <?php if (!empty($item['calculation_method'])): ?><small class="d-block text-muted">الطريقة: <?= e($item['calculation_method']) ?></small><?php endif; ?>
            <?php if (!empty($item['assumptions'])): ?><small class="d-block text-muted">الافتراضات: <?= e($item['assumptions']) ?></small><?php endif; ?>
            <?php if ($item['total_amount'] === null || $item['converted_amount'] === null): ?>
              <span class="badge-status on_hold">غير مكتمل: <?= $item['total_amount'] === null ? 'سعر/كمية ناقصة' : 'لا سعر صرف محفوظ للتحويل' ?></span>
            <?php endif; ?>
          </td>
          <td><?= e($item['stage_name'] ?: '—') ?></td>
          <td><?= e(CostCalculator::CATEGORIES[$item['category']] ?? $item['category']) ?></td>
          <td><?= e($item['unit']) ?></td>
          <td class="num"><?= e(num($item['quantity'], 3)) ?></td>
          <td class="num"><?= $item['unit_price'] === null ? '—' : e(money($item['unit_price'])) . ' ' . e($item['currency']) ?></td>
          <td class="num"><?= $item['total_amount'] === null ? '—' : e(money($item['total_amount'])) . ' ' . e($item['currency']) ?></td>
          <td class="money-strong num"><?= $item['converted_amount'] === null ? '—' : e(money($item['converted_amount'])) ?></td>
          <td><?= $item['source'] === 'generated' ? ($item['is_modified'] ? 'مولّد — معدّل يدوياً' : 'مولّد من الحساب') : 'يدوي موثق' ?></td>
          <td class="text-nowrap">
            <?php if ($canManage): ?>
            <details class="inline-edit d-inline-block"><summary>تعديل</summary>
              <form class="edit-box" method="post" action="<?= e($basePath) ?>/calculations/boq">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="project_id" value="<?= e($project['id']) ?>">
                <input type="hidden" name="plan_id" value="<?= e($plan['id'] ?? 0) ?>">
                <input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= e($item['id']) ?>">
                <div class="form-grid">
                  <div><label class="form-label field-label"><span>اسم البند</span><input class="form-control" name="name" required value="<?= e($item['name']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>الوصف</span><input class="form-control" name="description" value="<?= e($item['description']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>التصنيف</span><select class="form-select" name="category">
                    <?php foreach (CostCalculator::CATEGORIES as $key => $label): ?><option value="<?= e($key) ?>" <?= $item['category'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                  </select></label></div>
                  <div><label class="form-label field-label"><span>المرحلة</span><select class="form-select" name="stage_id"><?= $stageOptions($item['stage_id'] !== null ? (int) $item['stage_id'] : null) ?></select></label></div>
                  <div><label class="form-label field-label"><span>الوحدة</span><input class="form-control" name="unit" value="<?= e($item['unit']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>الكمية</span><input class="form-control num" name="quantity" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0" value="<?= $val($item['quantity']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>سعر الوحدة</span><input class="form-control num" name="unit_price" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= $val($item['unit_price']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency">
                    <?php foreach (CurrencyService::CURRENCIES as $code => $label): ?><option value="<?= e($code) ?>" <?= $item['currency'] === $code ? 'selected' : '' ?>><?= e($code) ?> — <?= e($label) ?></option><?php endforeach; ?>
                  </select></label></div>
                  <div class="span-2"><label class="form-label field-label"><span>طريقة الحساب</span><input class="form-control" name="calculation_method" value="<?= e($item['calculation_method']) ?>"></label></div>
                  <div class="span-2"><label class="form-label field-label"><span>الافتراضات والملاحظات</span><input class="form-control" name="assumptions" value="<?= e($item['assumptions']) ?>"></label></div>
                </div>
                <button class="btn btn-primary mt-3 px-4" type="submit">حفظ التعديل الموثق</button>
              </form>
            </details>
            <form class="d-inline" method="post" action="<?= e($basePath) ?>/calculations/boq" onsubmit="return confirm('حذف بند BOQ هذا؟')">
              <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
              <input type="hidden" name="project_id" value="<?= e($project['id']) ?>">
              <input type="hidden" name="plan_id" value="<?= e($plan['id'] ?? 0) ?>">
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($item['id']) ?>">
              <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>

  <?php if ($canManage): ?>
  <details class="inline-edit mt-3"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة بند يدوي موثق (عمالة / نقل / مصاريف إضافية / مادة)</summary>
    <form class="edit-box" method="post" action="<?= e($basePath) ?>/calculations/boq">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="project_id" value="<?= e($project['id']) ?>">
      <input type="hidden" name="plan_id" value="<?= e($plan['id'] ?? 0) ?>">
      <input type="hidden" name="action" value="create">
      <div class="form-grid">
        <div><label class="form-label field-label"><span>اسم البند *</span><input class="form-control" name="name" required placeholder="أجور عمالة الجدران"></label></div>
        <div><label class="form-label field-label"><span>الوصف</span><input class="form-control" name="description"></label></div>
        <div><label class="form-label field-label"><span>التصنيف</span><select class="form-select" name="category">
          <?php foreach (CostCalculator::CATEGORIES as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select></label></div>
        <div><label class="form-label field-label"><span>مرحلة البناء</span><select class="form-select" name="stage_id"><?= $stageOptions(null) ?></select></label></div>
        <div><label class="form-label field-label"><span>الوحدة</span><input class="form-control" name="unit" placeholder="يوم / رحلة / مقطوعية"></label></div>
        <div><label class="form-label field-label"><span>الكمية</span><input class="form-control num" name="quantity" type="number" autocomplete="off" inputmode="decimal" step="0.001" min="0"></label></div>
        <div><label class="form-label field-label"><span>سعر الوحدة</span><input class="form-control num" name="unit_price" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0"></label></div>
        <div><label class="form-label field-label"><span>العملة</span><select class="form-select" name="currency">
          <?php foreach (CurrencyService::CURRENCIES as $code => $label): ?><option value="<?= e($code) ?>" <?= $project['base_currency'] === $code ? 'selected' : '' ?>><?= e($code) ?> — <?= e($label) ?></option><?php endforeach; ?>
        </select></label></div>
        <div class="span-2"><label class="form-label field-label"><span>طريقة الحساب</span><input class="form-control" name="calculation_method" placeholder="إدخال يدوي: الكمية × سعر الوحدة"></label></div>
        <div class="span-2"><label class="form-label field-label"><span>الافتراضات والملاحظات</span><input class="form-control" name="assumptions" placeholder="مصدر السعر أو الاتفاق"></label></div>
      </div>
      <button class="btn btn-primary mt-3 px-4" type="submit">إضافة البند</button>
    </form>
  </details>
  <?php endif; ?>
</section>

<?php if ($costSummary !== null): ?>
<section class="panel section-gap" id="cost-summary">
  <h3>محرك التكاليف — ملخص BOQ بالعملة الأساسية (<?= e($costSummary['base_currency']) ?>)</h3>
  <p class="panel-sub"><?= e($costSummary['formula']) ?></p>
  <?php if (!$costSummary['complete']): ?>
    <div class="alert alert-warning" role="alert">يوجد <span class="num"><?= e($costSummary['incomplete_count']) ?></span> بند غير مكتمل
    (سعر ناقص أو لا سعر صرف يدوي محفوظ للتحويل)؛ لم يدخل في الإجمالي المحول. أكمل سعره أو أدخل سعر الصرف من الإدارة المالية ثم عدّل البند ليُحفظ التحويل معه.</div>
  <?php endif; ?>
  <div class="stats-grid">
    <article class="stat"><div class="stat-label"><i class="bi bi-cash-stack" aria-hidden="true"></i> إجمالي BOQ المحول</div>
      <div class="stat-value num"><?= e(money($costSummary['total_converted'])) ?> <?= e($costSummary['base_currency']) ?></div>
      <div class="stat-note">من بنود مكتملة التحويل فقط</div></article>
    <article class="stat"><div class="stat-label"><i class="bi bi-piggy-bank" aria-hidden="true"></i> الميزانية المخططة</div>
      <div class="stat-value num"><?= $costSummary['budget_planned'] === null ? 'لا ميزانية بعد' : e(money($costSummary['budget_planned'])) . ' ' . e($costSummary['base_currency']) ?></div>
      <div class="stat-note">من ميزانيات المشروع المسجلة في الإدارة المالية</div></article>
    <article class="stat"><div class="stat-label"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i> الفرق عن الميزانية</div>
      <div class="stat-value num"><?= $costSummary['budget_difference'] === null ? '—' : e(money($costSummary['budget_difference'])) . ' ' . e($costSummary['base_currency']) ?></div>
      <div class="stat-note"><?= $costSummary['budget_difference'] === null ? 'أدخل ميزانية لحساب الفرق' : ($costSummary['budget_difference'] >= 0 ? 'ضمن الميزانية المخططة' : 'تجاوز للميزانية المخططة') ?></div></article>
  </div>
  <div class="detail-grid mt-3">
    <div class="detail-item"><small>حسب التصنيف (محول)</small>
      <?php foreach ($costSummary['by_category'] as $key => $amount): ?>
        <span class="d-block"><?= e(CostCalculator::CATEGORIES[$key]) ?>: <strong class="num"><?= e(money($amount)) ?></strong></span>
      <?php endforeach; ?></div>
    <div class="detail-item"><small>حسب مرحلة البناء (محول)</small>
      <?php if ($costSummary['by_stage'] === []): ?><span class="d-block">لا بنود مكتملة بعد</span><?php endif; ?>
      <?php foreach ($costSummary['by_stage'] as $stageName => $amount): ?>
        <span class="d-block"><?= e($stageName) ?>: <strong class="num"><?= e(money($amount)) ?></strong></span>
      <?php endforeach; ?></div>
    <div class="detail-item"><small>إجماليات بعملات البنود (دون جمع بينها)</small>
      <?php if ($costSummary['by_currency'] === []): ?><span class="d-block">لا بنود مسعّرة بعد</span><?php endif; ?>
      <?php foreach ($costSummary['by_currency'] as $code => $amount): ?>
        <span class="d-block"><strong class="num"><?= e(money($amount)) ?> <?= e($code) ?></strong></span>
      <?php endforeach; ?></div>
  </div>
</section>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>

<script>
document.querySelectorAll('[data-add-row]').forEach(function (button) {
  button.addEventListener('click', function () {
    var kind = button.getAttribute('data-add-row');
    var container = document.getElementById(kind === 'concrete' ? 'concrete-rows' : 'material-rows');
    var rows = container.children;
    var clone = rows[rows.length - 1].cloneNode(true);
    var index = rows.length;
    clone.querySelectorAll('input, select').forEach(function (field) {
      field.name = field.name.replace(/\[\d+\]/, '[' + index + ']');
      if (field.tagName === 'INPUT') field.value = '';
    });
    container.appendChild(clone);
  });
});
</script>
