<?php
/** @var array $project @var array $plan @var array $price @var array $roomsTable @var array|null $design */
$basePath = (string) ($basePath ?? '');
$projectId = (int) ($project['id'] ?? 0);
$fmt = static fn ($v): string => number_format((float) $v);
$dim = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
$floors = is_array($plan['floors'] ?? null) ? $plan['floors'] : [];
$footW = (float) ($project['building_length'] ?? $project['land_length'] ?? 0);
$footD = (float) ($project['building_width'] ?? $project['land_width'] ?? 0);
foreach ($floors as $floor) {
    foreach (($floor['rooms'] ?? []) as $room) {
        $footW = max($footW, (float) ($room['x'] ?? 0) + (float) ($room['width'] ?? 0));
        $footD = max($footD, (float) ($room['y'] ?? 0) + (float) ($room['depth'] ?? 0));
    }
}
$footW = $footW > 0 ? $footW : 10;
$footD = $footD > 0 ? $footD : 12;
$roomTints = [
    'majlis' => '#EFE3CB', 'living' => '#EAF0E4', 'bedroom' => '#E7EDF2', 'kids' => '#F6EBD9',
    'kitchen' => '#F3E4D3', 'bathroom' => '#DDEBEA', 'office' => '#ECE7DA', 'storage' => '#EDEBE4',
    'balcony' => '#E2EFE2', 'laundry' => '#E4EBEF', 'dining' => '#F1E7D2', 'stairs' => '#E8E2D2',
];
$finishLabels = ['economic' => 'اقتصادي', 'medium' => 'متوسط', 'luxury' => 'فاخر'];
$totalArea = 0.0;
foreach ($floors as $floor) {
    foreach (($floor['rooms'] ?? []) as $room) {
        $totalArea += (float) ($room['width'] ?? 0) * (float) ($room['depth'] ?? 0);
    }
}
// تطبيع جدول الغرف: يقبل [اسم الدور => صفوف] أو [{floor, rooms:[...]}]
$normalizedTable = [];
foreach ($roomsTable as $key => $value) {
    if (is_array($value) && isset($value['rooms']) && is_array($value['rooms'])) {
        $normalizedTable[] = ['floor' => (string) ($value['floor'] ?? $value['name'] ?? $key), 'rooms' => $value['rooms']];
    } elseif (is_array($value)) {
        $normalizedTable[] = ['floor' => is_string($key) ? $key : 'الدور ' . ((int) $key + 1), 'rooms' => $value];
    }
}
$priceLines = [];
foreach ([['structure', 'الهيكل والبناء'], ['finishing', 'التشطيب'], ['furniture', 'الأثاث']] as [$k, $label]) {
    if (isset($price[$k])) {
        $priceLines[] = [$label, (float) $price[$k]];
    }
}
?>
<div class="b-print">
  <div class="b-print-actions no-print">
    <a class="b-btn b-btn-outline" href="<?= e($basePath) ?>/builder/show?project_id=<?= e($projectId) ?>">→ عودة إلى الباني</a>
    <button type="button" class="b-btn b-btn-primary" onclick="window.print()">
      <i class="bi bi-printer" aria-hidden="true"></i> اطبع / احفظ PDF
    </button>
    <a class="b-btn b-btn-outline" href="<?= e($basePath) ?>/builder/plan-pdf?project_id=<?= e($projectId) ?>">
      <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> ملف PDF
    </a>
  </div>

  <article class="b-sheet">
    <header class="b-sheet-head">
      <span class="b-brand">
        <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><path d="M25 105 V58 a35 35 0 0 1 70 0 V105" fill="none" stroke="#183D32" stroke-width="10"/><path d="M43 42 L60 62 L77 42 M60 62 V82" fill="none" stroke="#183D32" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/><circle cx="51.5" cy="95" r="5.5" fill="#C99B52"/><circle cx="68.5" cy="95" r="5.5" fill="#C99B52"/></svg>
        <span><strong>بُنيان</strong><small translate="no">BUNYAN — ابنِ بيتك</small></span>
      </span>
      <div class="b-sheet-title">
        <h1><?= e($project['name'] ?? 'بيتي') ?></h1>
        <p>
          <?php if (!empty($project['land_width']) && !empty($project['land_length'])): ?>
            أرض <span class="num"><?= e($dim($project['land_width'])) ?> × <?= e($dim($project['land_length'])) ?> م</span> •
          <?php endif; ?>
          بصمة البناء <span class="num"><?= e($dim($footW)) ?> × <?= e($dim($footD)) ?> م</span> •
          <?= e($project['floors_count'] ?? count($floors)) ?> <?= ((int) ($project['floors_count'] ?? 1)) === 1 ? 'دور' : 'أدوار' ?> •
          مساحة الغرف <span class="num"><?= e($dim($totalArea)) ?> م²</span>
          <?php if (!empty($project['finish_level'])): ?> • تشطيب <?= e($finishLabels[$project['finish_level']] ?? $project['finish_level']) ?><?php endif; ?>
        </p>
      </div>
      <p class="b-sheet-date"><?= e(date('Y/m/d')) ?></p>
    </header>

    <?php foreach ($floors as $floor): ?>
      <?php
        $pad = 1.6;
        $gid = 'grid-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($floor['id'] ?? uniqid()));
        $vbW = $footW + $pad * 2;
        $vbH = $footD + $pad * 2;
      ?>
      <section class="b-sheet-floor">
        <h2><?= e($floor['name'] ?? 'الدور') ?></h2>
        <svg class="b-plan-svg" viewBox="<?= e(-$pad) ?> <?= e(-$pad) ?> <?= e($vbW) ?> <?= e($vbH) ?>" role="img"
             aria-label="مخطط <?= e($floor['name'] ?? 'الدور') ?> بالأبعاد">
          <defs>
            <pattern id="<?= e($gid) ?>" width="1" height="1" patternUnits="userSpaceOnUse">
              <path d="M1 0H0V1" fill="none" stroke="#E8E5DC" stroke-width="0.03"/>
            </pattern>
          </defs>
          <rect x="0" y="0" width="<?= e($footW) ?>" height="<?= e($footD) ?>" fill="url(#<?= e($gid) ?>)" stroke="#183D32" stroke-width="0.09"/>
          <?php foreach (($floor['rooms'] ?? []) as $room): ?>
            <?php
              $rx = (float) ($room['x'] ?? 0); $ry = (float) ($room['y'] ?? 0);
              $rw = (float) ($room['width'] ?? 0); $rd = (float) ($room['depth'] ?? 0);
              $tint = $roomTints[$room['type'] ?? ''] ?? '#F1EDE2';
              $font = max(0.32, min(0.5, $rw / 6));
            ?>
            <rect x="<?= e($rx) ?>" y="<?= e($ry) ?>" width="<?= e($rw) ?>" height="<?= e($rd) ?>"
                  fill="<?= e($tint) ?>" stroke="#183D32" stroke-width="0.055"/>
            <text x="<?= e($rx + $rw / 2) ?>" y="<?= e($ry + $rd / 2 - 0.08) ?>" text-anchor="middle"
                  font-size="<?= e($font) ?>" font-weight="700" fill="#183D32"><?= e($room['name'] ?? '') ?></text>
            <text x="<?= e($rx + $rw / 2) ?>" y="<?= e($ry + $rd / 2 + $font + 0.05) ?>" text-anchor="middle"
                  font-size="<?= e($font * 0.78) ?>" fill="#5C645E"><?= e($dim($rw)) ?> × <?= e($dim($rd)) ?> م • <?= e($dim($rw * $rd)) ?> م²</text>
          <?php endforeach; ?>
          <?php foreach (($floor['furniture'] ?? []) as $item): ?>
            <?php
              $fx = (float) ($item['x'] ?? 0); $fy = (float) ($item['y'] ?? 0);
              $fw = (float) ($item['width'] ?? 0); $fd = (float) ($item['depth'] ?? 0);
              $rot = (float) ($item['rotation'] ?? 0);
            ?>
            <rect x="<?= e($fx) ?>" y="<?= e($fy) ?>" width="<?= e($fw) ?>" height="<?= e($fd) ?>" rx="0.06"
                  fill="#FFFFFF" fill-opacity="0.75" stroke="#C99B52" stroke-width="0.04"
                  transform="rotate(<?= e($rot) ?> <?= e($fx + $fw / 2) ?> <?= e($fy + $fd / 2) ?>)"/>
          <?php endforeach; ?>
          <!-- أبعاد خارجية -->
          <g stroke="#8A6420" stroke-width="0.035">
            <path d="M0 <?= e(-0.75) ?> H<?= e($footW) ?>"/>
            <path d="M0 <?= e(-0.95) ?> V<?= e(-0.55) ?> M<?= e($footW) ?> <?= e(-0.95) ?> V<?= e(-0.55) ?>"/>
            <path d="M<?= e(-0.75) ?> 0 V<?= e($footD) ?>"/>
            <path d="M<?= e(-0.95) ?> 0 H<?= e(-0.55) ?> M<?= e(-0.95) ?> <?= e($footD) ?> H<?= e(-0.55) ?>"/>
          </g>
          <text x="<?= e($footW / 2) ?>" y="<?= e(-0.92) ?>" text-anchor="middle" font-size="0.42" font-weight="700" fill="#8A6420"><?= e($dim($footW)) ?> م</text>
          <text x="<?= e(-0.95) ?>" y="<?= e($footD / 2) ?>" text-anchor="middle" font-size="0.42" font-weight="700" fill="#8A6420"
                transform="rotate(-90 <?= e(-0.95) ?> <?= e($footD / 2) ?>)"><?= e($dim($footD)) ?> م</text>
        </svg>
      </section>
    <?php endforeach; ?>

    <?php if ($normalizedTable): ?>
    <section class="b-sheet-table">
      <h2>الغرف والمساحات</h2>
      <?php foreach ($normalizedTable as $group): ?>
        <h3><?= e($group['floor']) ?></h3>
        <table>
          <thead><tr><th scope="col">الغرفة</th><th scope="col">الأبعاد (م)</th><th scope="col">المساحة (م²)</th></tr></thead>
          <tbody>
          <?php foreach ($group['rooms'] as $row): ?>
            <?php
              $rw = (float) ($row['width'] ?? 0); $rd = (float) ($row['depth'] ?? 0);
              $area = isset($row['area']) ? (float) $row['area'] : $rw * $rd;
            ?>
            <tr>
              <td><?= e($row['name'] ?? $row['title'] ?? '') ?></td>
              <td class="num"><?= $rw && $rd ? e($dim($rw)) . ' × ' . e($dim($rd)) : '—' ?></td>
              <td class="num"><?= e($dim($area)) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <section class="b-sheet-price">
      <h2>السعر النهائي التقديري</h2>
      <table>
        <tbody>
        <?php foreach ($priceLines as [$label, $amount]): ?>
          <tr><td><?= e($label) ?></td><td class="num"><?= e($fmt($amount)) ?> ر.ي</td></tr>
        <?php endforeach; ?>
        <tr class="b-sheet-total"><td>المجموع التقديري</td><td class="num"><?= e($fmt($price['total'] ?? 0)) ?> ر.ي</td></tr>
        </tbody>
      </table>
      <?php if (!empty($price['source_summary']) || !empty($price['updated_at'])): ?>
        <p class="b-sheet-source">
          <?= e($price['source_summary'] ?? 'بأسعار سوق صنعاء') ?>
          <?php if (!empty($price['updated_at'])): ?> • آخر تحديث موثق: <?= e($price['updated_at']) ?><?php endif; ?>
        </p>
      <?php endif; ?>
      <?php if (!empty($design['palette_title']) || !empty($design['palette_key'])): ?>
        <p class="b-sheet-source">لوحة الألوان: <?= e($design['palette_title'] ?? $design['palette_key']) ?></p>
      <?php endif; ?>
    </section>

    <footer class="b-sheet-foot">
      <p><strong>تنبيه حدود:</strong> هذا المخطط تصوّري مبدئي يساعدك على تخيّل بيتك وتقدير كلفته، وليس مخططاً تنفيذياً معتمداً.
      قبل التنفيذ والترخيص يجب عرضه على مهندس معماري وإنشائي لاعتماد الأساسات والأعمدة والتسليح والمخططات التنفيذية.
      السعر تقديري بأسعار السوق الموثقة بتاريخها وقد يتغير بتغير الأسعار.</p>
      <p class="b-sheet-brand">
        <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><path d="M25 105 V58 a35 35 0 0 1 70 0 V105" fill="none" stroke="#183D32" stroke-width="10"/><path d="M43 42 L60 62 L77 42 M60 62 V82" fill="none" stroke="#183D32" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/><circle cx="51.5" cy="95" r="5.5" fill="#C99B52"/><circle cx="68.5" cy="95" r="5.5" fill="#C99B52"/></svg>
        من منتجات يوسف — بُنيان <span translate="no">BUNYAN</span>
      </p>
    </footer>
  </article>
</div>
