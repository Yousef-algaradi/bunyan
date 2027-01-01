<?php /** @var string $basePath @var array $project @var array $needs @var array $options @var bool $canManage @var string $csrfToken @var ?string $success @var ?string $error */
$pid = (int) $project['id'];
/** Render a plan's rooms as a simple local SVG preview (meters -> viewBox). */
$preview = static function (array $plan): string {
    $floor = $plan['floors'][0] ?? ['rooms' => []];
    $rooms = $floor['rooms'] ?? [];
    $maxX = 1.0; $maxY = 1.0;
    foreach ($rooms as $room) {
        $maxX = max($maxX, (float) $room['x'] + (float) $room['width']);
        $maxY = max($maxY, (float) $room['y'] + (float) $room['depth']);
    }
    $fills = ['#EFE9DA', '#E3EBE4', '#F3E4C8', '#E8DFCE', '#DCE8DF', '#F7F1E3'];
    $svg = '<svg viewBox="0 0 ' . round($maxX, 2) . ' ' . round($maxY, 2) . '" role="img" aria-label="معاينة توزيع الغرف">';
    foreach ($rooms as $i => $room) {
        $fill = $fills[$i % count($fills)];
        $svg .= '<rect x="' . (float) $room['x'] . '" y="' . (float) $room['y'] . '" width="' . (float) $room['width']
            . '" height="' . (float) $room['depth'] . '" fill="' . $fill . '" stroke="#183D32" stroke-width="0.06"/>';
        $cx = (float) $room['x'] + (float) $room['width'] / 2;
        $cy = (float) $room['y'] + (float) $room['depth'] / 2;
        $svg .= '<text x="' . round($cx, 2) . '" y="' . round($cy, 2) . '" text-anchor="middle" font-size="0.42" fill="#183D32" font-weight="700">'
            . htmlspecialchars((string) $room['name'], ENT_QUOTES, 'UTF-8') . '</text>';
        $svg .= '<text x="' . round($cx, 2) . '" y="' . round($cy + 0.55, 2) . '" text-anchor="middle" font-size="0.34" fill="#5C645E">'
            . round((float) $room['width'], 1) . '×' . round((float) $room['depth'], 1) . ' م</text>';
    }
    return $svg . '</svg>';
};
?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><?= e($success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

<section class="page-head">
  <div>
    <h2>مخططات مقترحة لمنزلك</h2>
    <p>ثلاثة توزيعات حقيقية مولّدة من احتياجاتك (<?= e($needs['bedrooms']) ?> غرف نوم، <?= e($needs['majlis']) ?> مجلس، <?= e($needs['living_rooms']) ?> صالة، <?= e($needs['bathrooms']) ?> حمام) وأبعاد مشروعك. اختر واحداً ليُحفظ كمخطط فعلي قابل للتعديل في المحرر.</p>
  </div>
  <a class="btn btn-outline-secondary px-4 py-2" href="<?= e($basePath) ?>/journey?project_id=<?= e($pid) ?>">رجوع للرحلة</a>
</section>

<section class="suggestion-cards">
  <?php foreach ($options as $option): ?>
    <article class="suggestion-card">
      <h3 class="mb-0"><?= e($option['title']) ?></h3>
      <p class="text-muted mb-0"><?= e($option['description']) ?></p>
      <?= $preview($option['plan']) ?>
      <div class="d-flex gap-2 flex-wrap">
        <span class="badge-status in_progress">المساحة الإجمالية <span class="num"><?= e(num($option['total_area'])) ?></span> م²</span>
        <span class="badge-status draft"><span class="num"><?= e(count($option['rooms_summary'])) ?></span> غرفة وفراغ</span>
      </div>
      <div class="table-wrap"><table class="bunyan-table">
        <thead><tr><th scope="col">الغرفة</th><th scope="col">الأبعاد (م)</th><th scope="col">المساحة (م²)</th></tr></thead>
        <tbody>
        <?php foreach ($option['rooms_summary'] as $room): ?>
          <tr><td><strong><?= e($room['name']) ?></strong></td>
          <td class="num" dir="ltr"><?= e(num($room['width'])) ?> × <?= e(num($room['depth'])) ?></td>
          <td class="num"><?= e(num($room['area'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php if (!empty($option['features'])): ?>
        <div><strong>المميزات</strong><ul class="journey-req">
          <?php foreach ($option['features'] as $feature): ?><li><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span><?= e($feature) ?></span></li><?php endforeach; ?>
        </ul></div>
      <?php endif; ?>
      <?php if (!empty($option['notes'])): ?>
        <div><strong>ملاحظات</strong><ul class="journey-req">
          <?php foreach ($option['notes'] as $note): ?><li><i class="bi bi-info-circle" aria-hidden="true"></i><span><?= e($note) ?></span></li><?php endforeach; ?>
        </ul></div>
      <?php endif; ?>
      <?php if ($canManage): ?>
        <form method="post" action="<?= e($basePath) ?>/journey/adopt" class="mt-auto">
          <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
          <input type="hidden" name="project_id" value="<?= e($pid) ?>">
          <input type="hidden" name="option_key" value="<?= e($option['key']) ?>">
          <button class="btn btn-primary w-100 py-2" type="submit"><i class="bi bi-check2-circle ms-1" aria-hidden="true"></i> اختيار هذا المخطط وتعديله</button>
        </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>

<p class="text-muted mt-4" style="line-height:1.9"><i class="bi bi-shield-exclamation ms-1" aria-hidden="true"></i> هذه مخططات تصورية مقترحة بقواعد توزيع واضحة، وليست اعتماداً تنفيذياً. راجعها مع مهندس معماري/مدني مختص قبل التنفيذ.</p>
