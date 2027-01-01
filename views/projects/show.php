<?php /** @var string $basePath @var array $project @var array $buildings @var array $summary @var array $stages @var bool $canManage @var bool $canUpdate @var string $csrfToken @var ?string $success @var ?string $error */
use App\Models\Finance;
use App\Models\Project;
$pid = (int) $project['id'];
$base = (string) $project['base_currency']; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2><?= e($project['name']) ?> <span class="badge-status <?= e($project['status']) ?>"><?= e(Project::STATUSES[$project['status']] ?? $project['status']) ?></span></h2>
    <p><?= e($project['description'] ?: 'مشروع بناء قيد الإدارة في بُنيان.') ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary px-3 py-2" href="<?= e($basePath) ?>/journey?project_id=<?= e($pid) ?>"><i class="bi bi-signpost-2 ms-1" aria-hidden="true"></i> رحلة بناء المنزل</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/plans?project_id=<?= e($pid) ?>"><i class="bi bi-rulers ms-1" aria-hidden="true"></i> المخططات 2D</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/finance?project_id=<?= e($pid) ?>"><i class="bi bi-wallet2 ms-1" aria-hidden="true"></i> المالية</a>
    <a class="btn btn-outline-primary px-3 py-2" href="<?= e($basePath) ?>/calculations?project_id=<?= e($pid) ?>"><i class="bi bi-calculator ms-1" aria-hidden="true"></i> الحسابات وBOQ و3D</a>
    <?php if ($canManage): ?>
      <a class="btn btn-primary px-3 py-2" href="<?= e($basePath) ?>/projects/edit?id=<?= e($pid) ?>"><i class="bi bi-pencil ms-1" aria-hidden="true"></i> تعديل</a>
      <form method="post" action="<?= e($basePath) ?>/projects/archive" onsubmit="return confirm('أرشفة المشروع؟ ستبقى بياناته محفوظة.')">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= e($pid) ?>">
        <button class="btn btn-outline-secondary px-3 py-2" type="submit"><i class="bi bi-archive ms-1" aria-hidden="true"></i> أرشفة</button>
      </form>
      <button class="btn btn-outline-danger px-3 py-2" type="button" data-bs-toggle="modal" data-bs-target="#deleteProjectModal"><i class="bi bi-trash ms-1" aria-hidden="true"></i> حذف</button>
    <?php endif; ?>
  </div>
</section>

<section class="panel">
  <div class="detail-grid">
    <div class="detail-item"><small>موقع البناء</small><strong><?= e($project['location'] ?: '—') ?></strong></div>
    <div class="detail-item"><small>المالك / المهندس</small><strong><?= e($project['owner_name']) ?> / <?= e($project['engineer_name'] ?: 'غير مسند') ?></strong></div>
    <div class="detail-item"><small>مساحة الأرض</small><strong class="num"><?= e(num($project['land_area'])) ?> م²</strong></div>
    <div class="detail-item"><small>أبعاد الأرض</small><strong class="num"><?= e(num($project['land_length'])) ?> × <?= e(num($project['land_width'])) ?> م</strong></div>
    <div class="detail-item"><small>عدد الطوابق</small><strong class="num"><?= e($project['floors_count']) ?></strong></div>
    <div class="detail-item"><small>مساحة البناء</small><strong class="num"><?= e(num($project['building_area'])) ?> م²</strong></div>
    <div class="detail-item"><small>البداية / النهاية المتوقعة</small><strong class="num"><?= e($project['start_date'] ?: '—') ?> ← <?= e($project['expected_end_date'] ?: '—') ?></strong></div>
    <div class="detail-item"><small>العملة الأساسية</small><strong><?= e($base) ?></strong></div>
  </div>
</section>

<section class="stats-grid section-gap" aria-label="ملخص مالي">
  <article class="stat"><div class="stat-label"><i class="bi bi-piggy-bank" aria-hidden="true"></i> المخطط (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($summary['planned'])) ?></div><div class="stat-note">من الميزانيات المسجلة محولة بسعر محفوظ وقت التسجيل.</div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-receipt" aria-hidden="true"></i> المصروف الفعلي (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($summary['actual'])) ?></div><div class="stat-note"><?= $summary['spent_percent'] === null ? 'لا ميزانية مخططة بعد لحساب النسبة.' : 'نسبة الصرف: <span class="num">' . e(num($summary['spent_percent'])) . '%</span>' ?></div></article>
  <article class="stat"><div class="stat-label"><i class="bi bi-wallet2" aria-hidden="true"></i> المتبقي (<?= e($base) ?>)</div><div class="stat-value num"><?= e(money($summary['remaining'])) ?></div><div class="stat-note">متوسط إنجاز المراحل: <span class="num"><?= e(num($summary['progress'])) ?>%</span></div></article>
</section>

<section class="panel section-gap">
  <h3>مراحل البناء</h3>
  <p class="panel-sub">التكلفة الفعلية مشتقة من المصروفات المرتبطة بكل مرحلة. إدارة المراحل وتعديلها من صفحة المالية.</p>
  <div class="table-wrap"><table class="bunyan-table">
    <thead><tr><th scope="col">المرحلة</th><th scope="col">الحالة</th><th scope="col">الإنجاز</th><th scope="col">ميزانية المرحلة (<?= e($base) ?>)</th><th scope="col">الفعلي (<?= e($base) ?>)</th><th scope="col">التواريخ</th></tr></thead>
    <tbody>
    <?php foreach ($stages as $stage): ?>
      <tr>
        <td><strong><?= e($stage['name']) ?></strong></td>
        <td><span class="badge-status <?= e($stage['status']) ?>"><?= e(Finance::STAGE_STATUSES[$stage['status']] ?? $stage['status']) ?></span></td>
        <td style="min-width:150px"><div class="progress" role="progressbar" aria-label="نسبة الإنجاز" aria-valuenow="<?= e($stage['progress_percent']) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?= e(min(100, (float) $stage['progress_percent'])) ?>%"></div></div><small class="num"><?= e(num($stage['progress_percent'])) ?>%</small></td>
        <td class="num"><?= e(money($stage['converted_budget_amount'] ?? 0)) ?></td>
        <td class="money-strong num"><?= e(money($stage['actual_amount'])) ?></td>
        <td class="num"><?= e($stage['start_date'] ?: '—') ?> ← <?= e($stage['end_date'] ?: '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="panel section-gap" id="structure">
  <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div><h3>المباني والطوابق والغرف</h3><p class="panel-sub">مساحة كل غرفة محسوبة دائماً: الطول × العرض، وتتحدث فور تغيير الأبعاد.</p></div>
  </div>

  <?php if ($canUpdate): ?>
    <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة مبنى</summary>
      <form class="edit-box" method="post" action="<?= e($basePath) ?>/projects/structure">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>"><input type="hidden" name="action" value="building_create">
        <div class="form-grid">
          <div><label class="form-label field-label"><span>اسم المبنى *</span><input class="form-control" name="name" required placeholder="المبنى الرئيسي"></label></div>
          <div class="span-2"><label class="form-label field-label"><span>الوصف</span><input class="form-control" name="description"></label></div>
        </div>
        <button class="btn btn-primary mt-3 px-4" type="submit">إضافة المبنى</button>
      </form>
    </details>
  <?php endif; ?>

  <?php if ($buildings === []): ?>
    <div class="empty-state compact"><span class="empty-icon"><i class="bi bi-building" aria-hidden="true"></i></span><h3>لا مباني بعد</h3><p>أضف مبنى ثم طوابقه وغرفه بأبعادها بالمتر.</p></div>
  <?php endif; ?>

  <?php foreach ($buildings as $building): ?>
    <div class="border rounded-3 p-3 mt-3" style="border-color:var(--bunyan-border)!important">
      <div class="d-flex justify-content-between flex-wrap gap-2">
        <strong><i class="bi bi-building ms-1" aria-hidden="true"></i><?= e($building['name']) ?></strong>
        <?php if ($canUpdate): ?>
          <form method="post" action="<?= e($basePath) ?>/projects/structure" onsubmit="return confirm('حذف المبنى وطوابقه وغرفه؟')">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
            <input type="hidden" name="action" value="building_delete"><input type="hidden" name="id" value="<?= e($building['id']) ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit">حذف المبنى</button>
          </form>
        <?php endif; ?>
      </div>
      <?php if (!empty($building['description'])): ?><p class="text-muted mb-2"><?= e($building['description']) ?></p><?php endif; ?>

      <?php if ($canUpdate): ?>
        <details class="inline-edit"><summary>تعديل المبنى</summary>
          <form class="edit-box" method="post" action="<?= e($basePath) ?>/projects/structure">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
            <input type="hidden" name="action" value="building_update"><input type="hidden" name="id" value="<?= e($building['id']) ?>">
            <div class="form-grid"><div><label class="form-label field-label"><span>الاسم</span><input class="form-control" name="name" required value="<?= e($building['name']) ?>"></label></div>
            <div class="span-2"><label class="form-label field-label"><span>الوصف</span><input class="form-control" name="description" value="<?= e($building['description']) ?>"></label></div></div>
            <button class="btn btn-primary mt-3 px-4" type="submit">حفظ</button>
          </form>
        </details>
        <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة طابق</summary>
          <form class="edit-box" method="post" action="<?= e($basePath) ?>/projects/structure">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
            <input type="hidden" name="action" value="floor_create"><input type="hidden" name="building_id" value="<?= e($building['id']) ?>">
            <div class="form-grid">
              <div><label class="form-label field-label"><span>اسم الطابق *</span><input class="form-control" name="name" required placeholder="الطابق الأرضي"></label></div>
              <div><label class="form-label field-label"><span>رقم الطابق</span><input class="form-control num" name="floor_number" type="number" autocomplete="off" inputmode="numeric" value="0"></label></div>
              <div><label class="form-label field-label"><span>الارتفاع (م)</span><input class="form-control num" name="height" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="3.20"></label></div>
              <div><label class="form-label field-label"><span>مساحة الطابق (م²)</span><input class="form-control num" name="area" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0"></label></div>
            </div>
            <button class="btn btn-primary mt-3 px-4" type="submit">إضافة الطابق</button>
          </form>
        </details>
      <?php endif; ?>

      <?php foreach ($building['floors'] as $floor): ?>
        <div class="mt-3">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <strong><?= e($floor['name']) ?> <span class="text-muted">(رقم <span class="num"><?= e($floor['floor_number']) ?></span> · ارتفاع <span class="num"><?= e(num($floor['height'])) ?></span> م · مساحة <span class="num"><?= e(num($floor['area'])) ?></span> م² · مجموع الغرف <span class="num"><?= e(num($floor['rooms_area'])) ?></span> م²)</span></strong>
            <?php if ($canUpdate): ?>
              <form method="post" action="<?= e($basePath) ?>/projects/structure" onsubmit="return confirm('حذف الطابق وغرفه؟')">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
                <input type="hidden" name="action" value="floor_delete"><input type="hidden" name="id" value="<?= e($floor['id']) ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">حذف الطابق</button>
              </form>
            <?php endif; ?>
          </div>

          <?php if ($floor['rooms'] === []): ?>
            <p class="text-muted mt-2">لا غرف في هذا الطابق بعد.</p>
          <?php else: ?>
            <div class="table-wrap mt-2"><table class="bunyan-table">
              <thead><tr><th scope="col">الغرفة</th><th scope="col">الطول (م)</th><th scope="col">العرض (م)</th><th scope="col">الارتفاع (م)</th><th scope="col">المساحة المحسوبة (م²)</th><th scope="col"><span class="visually-hidden">إجراءات</span></th></tr></thead>
              <tbody>
              <?php foreach ($floor['rooms'] as $room): ?>
                <tr>
                  <td><strong><?= e($room['name']) ?></strong></td>
                  <td class="num"><?= e(num($room['length_m'])) ?></td><td class="num"><?= e(num($room['width_m'])) ?></td><td class="num"><?= e(num($room['height_m'])) ?></td>
                  <td class="money-strong num"><?= e(num($room['area'])) ?></td>
                  <td class="text-nowrap">
                    <?php if ($canUpdate): ?>
                      <details class="inline-edit d-inline-block"><summary>تعديل</summary>
                        <form class="edit-box" method="post" action="<?= e($basePath) ?>/projects/structure">
                          <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
                          <input type="hidden" name="action" value="room_update"><input type="hidden" name="id" value="<?= e($room['id']) ?>">
                          <div class="form-grid">
                            <div><label class="form-label field-label"><span>الاسم</span><input class="form-control" name="name" required value="<?= e($room['name']) ?>"></label></div>
                            <div><label class="form-label field-label"><span>الطول (م)</span><input class="form-control num" name="length_m" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required value="<?= e($room['length_m']) ?>"></label></div>
                            <div><label class="form-label field-label"><span>العرض (م)</span><input class="form-control num" name="width_m" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required value="<?= e($room['width_m']) ?>"></label></div>
                            <div><label class="form-label field-label"><span>الارتفاع (م)</span><input class="form-control num" name="height_m" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required value="<?= e($room['height_m']) ?>"></label></div>
                          </div>
                          <button class="btn btn-primary mt-3 px-4" type="submit">حفظ وإعادة حساب المساحة</button>
                        </form>
                      </details>
                      <form class="d-inline" method="post" action="<?= e($basePath) ?>/projects/structure" onsubmit="return confirm('حذف الغرفة؟')">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
                        <input type="hidden" name="action" value="room_delete"><input type="hidden" name="id" value="<?= e($room['id']) ?>">
                        <button class="btn btn-sm btn-outline-danger" type="submit">حذف</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>

          <?php if ($canUpdate): ?>
            <details class="inline-edit"><summary>تعديل الطابق</summary>
              <form class="edit-box" method="post" action="<?= e($basePath) ?>/projects/structure">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
                <input type="hidden" name="action" value="floor_update"><input type="hidden" name="id" value="<?= e($floor['id']) ?>">
                <div class="form-grid">
                  <div><label class="form-label field-label"><span>الاسم</span><input class="form-control" name="name" required value="<?= e($floor['name']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>رقم الطابق</span><input class="form-control num" name="floor_number" type="number" autocomplete="off" inputmode="numeric" value="<?= e($floor['floor_number']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>الارتفاع (م)</span><input class="form-control num" name="height" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($floor['height']) ?>"></label></div>
                  <div><label class="form-label field-label"><span>المساحة (م²)</span><input class="form-control num" name="area" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="<?= e($floor['area']) ?>"></label></div>
                </div>
                <button class="btn btn-primary mt-3 px-4" type="submit">حفظ الطابق</button>
              </form>
            </details>
            <details class="inline-edit"><summary><i class="bi bi-plus-lg" aria-hidden="true"></i> إضافة غرفة</summary>
              <form class="edit-box" method="post" action="<?= e($basePath) ?>/projects/structure">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="project_id" value="<?= e($pid) ?>">
                <input type="hidden" name="action" value="room_create"><input type="hidden" name="floor_id" value="<?= e($floor['id']) ?>">
                <div class="form-grid">
                  <div><label class="form-label field-label"><span>اسم الغرفة *</span><input class="form-control" name="name" required placeholder="مجلس"></label></div>
                  <div><label class="form-label field-label"><span>الطول (م) *</span><input class="form-control num" name="length_m" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required></label></div>
                  <div><label class="form-label field-label"><span>العرض (م) *</span><input class="form-control num" name="width_m" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" required></label></div>
                  <div><label class="form-label field-label"><span>الارتفاع (م)</span><input class="form-control num" name="height_m" type="number" autocomplete="off" inputmode="decimal" step="0.01" min="0" value="3.20"></label></div>
                </div>
                <button class="btn btn-primary mt-3 px-4" type="submit">إضافة الغرفة</button>
              </form>
            </details>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</section>

<?php if ($canManage): ?>
<div class="modal fade" id="deleteProjectModal" tabindex="-1" aria-labelledby="deleteProjectTitle" aria-hidden="true">
  <div class="modal-dialog"><div class="modal-content bunyan-modal">
    <form method="post" action="<?= e($basePath) ?>/projects/delete">
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= e($pid) ?>">
      <div class="modal-header"><h2 class="modal-title fs-5" id="deleteProjectTitle">حذف المشروع نهائياً</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button></div>
      <div class="modal-body">
        <p>الحذف نهائي ولا يمكن التراجع عنه. إذا كان للمشروع مبانٍ أو ميزانيات أو مصروفات أو مشتريات فسيُرفض الحذف، وستكون الأرشفة هي البديل الآمن.</p>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="confirm_delete" name="confirm_delete" value="1" required>
          <label class="form-check-label" for="confirm_delete">أؤكد حذف مشروع «<?= e($project['name']) ?>» نهائياً</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">إلغاء</button>
        <button type="submit" class="btn btn-danger">حذف نهائي</button>
      </div>
    </form>
  </div></div>
</div>
<?php endif; ?>
