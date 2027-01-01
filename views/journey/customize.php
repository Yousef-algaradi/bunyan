<?php /** @var string $basePath @var array $project @var ?array $design @var array $palettes @var array $options @var ?int $latestPlanId @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */
$pid = (int) $project['id'];
$d = $design ?? [];
$val = static fn (string $key, string $default = ''): string => (string) ($d[$key] ?? $default);
$select = static function (string $name, string $label, array $choices, string $current): void {
    echo '<div><label class="form-label field-label"><span>' . e($label) . '</span><select class="form-select" name="' . e($name) . '">';
    foreach ($choices as $key => $text) {
        echo '<option value="' . e($key) . '"' . ($current === (string) $key ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    echo '</select></label></div>';
};
?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>تخصيص تصميم المنزل</h2>
    <p>اختر لوحة متناسقة جاهزة أو عدّل الألوان والخامات بنفسك. يُحفظ التخصيص مع المشروع وينعكس فوراً على العرض ثلاثي الأبعاد والجولة السينمائية.</p>
  </div>
  <a class="btn btn-outline-secondary px-4 py-2" href="<?= e($basePath) ?>/journey?project_id=<?= e($pid) ?>">رجوع للرحلة</a>
</section>

<form method="post" action="<?= e($basePath) ?>/journey/customize" id="design-form" novalidate>
  <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
  <input type="hidden" name="project_id" value="<?= e($pid) ?>">
  <input type="hidden" name="palette_key" id="palette_key" value="<?= e($val('palette_key', 'bunyan')) ?>">

  <section class="panel">
    <h3>لوحات متناسقة مقترحة</h3>
    <p class="panel-sub">نقرة واحدة تطبق اللوحة على الحقول بالأسفل، ويمكنك تعديل أي عنصر بعدها قبل الحفظ.</p>
    <div class="palette-grid">
      <?php foreach ($palettes as $palette): ?>
        <button type="button" class="palette-card <?= $val('palette_key', 'bunyan') === $palette['key'] ? 'active' : '' ?>"
          data-palette='<?= e(json_encode($palette, JSON_UNESCAPED_UNICODE)) ?>' aria-pressed="<?= $val('palette_key', 'bunyan') === $palette['key'] ? 'true' : 'false' ?>">
          <strong><?= e($palette['title']) ?></strong>
          <span class="palette-swatches" aria-hidden="true">
            <span style="background:<?= e($palette['interior']) ?>"></span>
            <span style="background:<?= e($palette['exterior']) ?>"></span>
            <span style="background:#183D32"></span>
            <span style="background:#C99B52"></span>
          </span>
          <span class="text-muted d-block"><?= e($palette['description']) ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="panel section-gap">
    <h3>الألوان والخامات</h3>
    <div class="form-grid">
      <div><label class="form-label field-label"><span>لون الجدران الداخلية</span><input class="form-control" type="color" name="interior_wall_color" id="interior_wall_color" value="<?= e($val('interior_wall_color', '#F3EFE6')) ?>"></label></div>
      <div><label class="form-label field-label"><span>لون الجدران الخارجية</span><input class="form-control" type="color" name="exterior_wall_color" id="exterior_wall_color" value="<?= e($val('exterior_wall_color', '#E8DFCE')) ?>"></label></div>
      <?php $select('floor_material', 'خامة الأرضيات', $options['floor_materials'] ?? [], $val('floor_material', 'wood_light')); ?>
      <?php $select('finish_style', 'أسلوب التشطيب', $options['finish_styles'] ?? [], $val('finish_style', 'modern')); ?>
      <?php $select('furniture_style', 'أسلوب الأثاث', $options['furniture_styles'] ?? [], $val('furniture_style', 'modern')); ?>
      <?php $select('door_style', 'أسلوب الأبواب', $options['door_styles'] ?? [], $val('door_style', 'wood')); ?>
      <?php $select('window_style', 'أسلوب النوافذ', $options['window_styles'] ?? [], $val('window_style', 'dark_frame')); ?>
    </div>
    <?php if ($canManage): ?>
      <button class="btn btn-primary px-4 py-2 mt-3" type="submit"><i class="bi bi-palette ms-1" aria-hidden="true"></i> احفظ التخصيص واعرضه في 3D</button>
    <?php endif; ?>
    <?php if ($latestPlanId !== null): ?>
      <a class="btn btn-outline-primary px-4 py-2 mt-3" href="<?= e($basePath) ?>/plans/tour?id=<?= e($latestPlanId) ?>"><i class="bi bi-play-circle ms-1" aria-hidden="true"></i> شاهد منزلك الآن</a>
    <?php endif; ?>
  </section>
</form>

<script>
(function () {
  var form = document.getElementById('design-form');
  if (!form) return;
  form.querySelectorAll('[data-palette]').forEach(function (card) {
    card.addEventListener('click', function () {
      var p = JSON.parse(card.getAttribute('data-palette'));
      document.getElementById('palette_key').value = p.key;
      document.getElementById('interior_wall_color').value = p.interior;
      document.getElementById('exterior_wall_color').value = p.exterior;
      ['floor_material', 'finish_style', 'furniture_style', 'door_style', 'window_style'].forEach(function (name) {
        var field = form.querySelector('[name="' + name + '"]');
        if (field && p[name]) field.value = p[name];
      });
      form.querySelectorAll('[data-palette]').forEach(function (other) {
        other.classList.toggle('active', other === card);
        other.setAttribute('aria-pressed', other === card ? 'true' : 'false');
      });
    });
  });
})();
</script>
