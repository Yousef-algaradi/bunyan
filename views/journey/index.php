<?php /** @var string $basePath @var array $project @var array $journey @var ?array $needs @var ?int $latestPlanId @var array $assistant @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error @var array $old */
$pid = (int) $project['id'];
$stages = $journey['stages'] ?? [];
$percent = (float) ($journey['percent'] ?? 0);
$currentKey = (string) ($journey['current_key'] ?? '');
$old = $old ?? [];
$nv = static fn (string $key, mixed $default = ''): mixed => $old[$key] ?? $needs[$key] ?? $default;
$nextStage = null;
foreach ($stages as $stage) {
    if (empty($stage['complete'])) { $nextStage = $stage; break; }
}
?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>

<section class="journey-hero">
  <p class="mb-1" style="color:#E7C987;font-weight:700"><i class="bi bi-signpost-2 ms-1" aria-hidden="true"></i> رحلة بناء المنزل</p>
  <h2><?= e($project['name']) ?></h2>
  <p class="mb-3" style="max-width:62ch">من احتياجاتك إلى مخطط مقترح، ثم التخصيص والعرض ثلاثي الأبعاد والكميات والميزانية والمتابعة، وانتهاءً بالتقرير والجولة السينمائية لمنزلك. تقدمك محفوظ، ويمكنك العودة لأي مرحلة سابقة دون فقد بياناتك.</p>
  <div class="d-flex align-items-center gap-3 flex-wrap">
    <div class="journey-progress flex-grow-1" role="progressbar" aria-label="تقدم الرحلة" aria-valuenow="<?= e(round($percent)) ?>" aria-valuemin="0" aria-valuemax="100"><div style="width:<?= e(min(100, $percent)) ?>%"></div></div>
    <strong class="num"><?= e(num($percent)) ?>%</strong>
  </div>
  <div class="d-flex gap-2 flex-wrap mt-3">
    <?php if ($nextStage !== null): ?>
      <a class="btn btn-primary px-4 py-2" href="<?= e($basePath . $nextStage['link']) ?>">الخطوة التالية: <?= e($nextStage['title']) ?> <i class="bi bi-arrow-left me-1" aria-hidden="true"></i></a>
    <?php else: ?>
      <span class="btn btn-primary px-4 py-2 disabled" aria-disabled="true"><i class="bi bi-trophy ms-1" aria-hidden="true"></i> أكملت مراحل الرحلة كلها</span>
    <?php endif; ?>
    <?php if ($latestPlanId !== null): ?>
      <a class="btn btn-outline-light px-4 py-2" href="<?= e($basePath) ?>/plans/tour?id=<?= e($latestPlanId) ?>"><i class="bi bi-play-circle ms-1" aria-hidden="true"></i> شاهد منزلك الآن</a>
    <?php endif; ?>
    <a class="btn btn-outline-light px-4 py-2" href="<?= e($basePath) ?>/projects/show?id=<?= e($pid) ?>">صفحة المشروع</a>
  </div>
</section>

<section class="journey-map" aria-label="مراحل رحلة بناء المنزل">
  <?php foreach ($stages as $i => $stage): ?>
    <?php $done = !empty($stage['complete']); $isCurrent = ($stage['key'] ?? '') === $currentKey; ?>
    <article class="journey-stage <?= $done ? 'done' : '' ?> <?= $isCurrent ? 'current' : '' ?>">
      <div class="d-flex align-items-center gap-2">
        <span class="stage-num" aria-hidden="true"><?= $done ? '<i class="bi bi-check-lg" aria-hidden="true"></i>' : e($i + 1) ?></span>
        <h3><?= e($stage['title']) ?></h3>
        <?php if ($done): ?><span class="badge-status completed">مكتملة</span><?php elseif ($isCurrent): ?><span class="badge-status in_progress">المرحلة الحالية</span><?php endif; ?>
      </div>
      <p><?= e($stage['description']) ?></p>
      <?php if (!empty($stage['requirements'])): ?>
        <ul class="journey-req">
          <?php foreach ($stage['requirements'] as $req): ?>
            <li><i class="bi <?= !empty($req['done']) ? 'bi-check-circle-fill' : 'bi-circle' ?>" aria-hidden="true"></i><span><?= e($req['label']) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <div class="mt-auto pt-2">
        <a class="btn <?= $isCurrent ? 'btn-primary' : 'btn-outline-primary' ?> px-3 py-2" href="<?= e($basePath . $stage['link']) ?>"><?= $done ? 'مراجعة / تعديل' : 'افتح المرحلة' ?></a>
      </div>
    </article>
  <?php endforeach; ?>
</section>

<section class="panel section-gap" id="needs">
  <h3><i class="bi bi-house-heart ms-1" aria-hidden="true"></i> احتياجات منزلك</h3>
  <p class="panel-sub">أخبرنا بما تحتاجه، وسيقترح النظام مخططات مبنية على هذه الاحتياجات وأبعاد أرضك. لن نطلب منك المعلومة نفسها مرتين.</p>
  <form method="post" action="<?= e($basePath) ?>/journey/needs" novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="project_id" value="<?= e($pid) ?>">
    <div class="form-grid">
      <div><label class="form-label field-label"><span>غرف النوم</span><input class="form-control num" name="bedrooms" type="number" inputmode="numeric" min="0" max="12" required value="<?= e($nv('bedrooms', 3)) ?>"></label></div>
      <div><label class="form-label field-label"><span>المجالس</span><input class="form-control num" name="majlis" type="number" inputmode="numeric" min="0" max="4" required value="<?= e($nv('majlis', 1)) ?>"></label></div>
      <div><label class="form-label field-label"><span>الصالات</span><input class="form-control num" name="living_rooms" type="number" inputmode="numeric" min="0" max="4" required value="<?= e($nv('living_rooms', 1)) ?>"></label></div>
      <div><label class="form-label field-label"><span>المطابخ</span><input class="form-control num" name="kitchens" type="number" inputmode="numeric" min="0" max="3" required value="<?= e($nv('kitchens', 1)) ?>"></label></div>
      <div><label class="form-label field-label"><span>الحمامات</span><input class="form-control num" name="bathrooms" type="number" inputmode="numeric" min="0" max="8" required value="<?= e($nv('bathrooms', 2)) ?>"></label></div>
      <div class="d-flex align-items-end pb-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="parking" name="parking" value="1" <?= (int) $nv('parking', 0) === 1 ? 'checked' : '' ?>>
          <label class="form-check-label" for="parking">أحتاج موقف سيارة</label>
        </div>
      </div>
      <div class="span-3"><label class="form-label field-label"><span>تفضيلات إضافية</span><textarea class="form-control" name="preferences" rows="2" maxlength="1000" placeholder="مثال: مجلس منفصل بمدخل خاص، مطبخ واسع، إضاءة طبيعية قوية"><?= e($nv('preferences')) ?></textarea></label></div>
    </div>
    <?php if ($canManage): ?>
      <button class="btn btn-primary px-4 py-2 mt-3" type="submit"><i class="bi bi-magic ms-1" aria-hidden="true"></i> احفظ واقترح لي مخططات</button>
    <?php endif; ?>
  </form>
</section>

<?php if ($assistant !== []): ?>
<section class="assistant-panel section-gap" aria-label="مساعد بُنيان">
  <h3><i class="bi bi-stars ms-1" aria-hidden="true"></i> مساعد بُنيان</h3>
  <p class="panel-sub">اقتراحات محلية مبنية على بيانات مشروعك الفعلية فقط. اقبلها أو تجاهلها، ولن تظهر المتجاهلة مجدداً.</p>
  <?php foreach ($assistant as $item): ?>
    <div class="assistant-item">
      <span class="stage-num" style="width:36px;height:36px;border-radius:50%;display:grid;place-items:center;background:#EFE9DA;color:#8A6420;flex:none" aria-hidden="true"><i class="bi bi-lightbulb" aria-hidden="true"></i></span>
      <div class="flex-grow-1">
        <strong><?= e($item['title']) ?></strong>
        <p class="mb-2" style="color:var(--bunyan-muted,#5C645E)"><?= e($item['body']) ?></p>
        <div class="d-flex gap-2 flex-wrap">
          <?php if (!empty($item['action_link'])): ?>
            <a class="btn btn-sm btn-primary px-3" href="<?= e($basePath . $item['action_link']) ?>"><?= e($item['action_label'] ?? 'تنفيذ الاقتراح') ?></a>
          <?php endif; ?>
          <form method="post" action="<?= e($basePath) ?>/journey/assistant" class="d-inline">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="project_id" value="<?= e($pid) ?>">
            <input type="hidden" name="suggestion_key" value="<?= e($item['key']) ?>">
            <button class="btn btn-sm btn-outline-secondary px-3" type="submit" name="action" value="accepted">قبول</button>
            <button class="btn btn-sm btn-outline-secondary px-3" type="submit" name="action" value="dismissed">تجاهل</button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<p class="text-muted mt-4" style="line-height:1.9"><i class="bi bi-shield-exclamation ms-1" aria-hidden="true"></i> المخططات المقترحة تصورية للتخطيط والمساعدة على القرار، وليست مخططات تنفيذية معتمدة. اعتماد التصميم المعماري والإنشائي النهائي يتطلب مراجعة مهندس مختص.</p>
