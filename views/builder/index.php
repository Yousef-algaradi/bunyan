<?php
/** @var array $user @var array $projects @var string $csrfToken @var string $basePath @var string|null $success @var string|null $error */
$finishLabels = ['economic' => 'اقتصادي', 'medium' => 'متوسط', 'luxury' => 'فاخر'];
$houseSvg = static function (int $floors): string {
    $rows = '';
    for ($i = 0; $i < $floors; $i++) {
        $y = 62 - $i * 17;
        $rows .= '<rect x="26" y="' . $y . '" width="68" height="15" rx="2" fill="#F3EAD8" stroke="#183D32" stroke-width="2"/>'
            . '<rect x="34" y="' . ($y + 4) . '" width="10" height="7" fill="#C99B52"/>'
            . '<rect x="54" y="' . ($y + 4) . '" width="10" height="7" fill="#9DB8A6"/>'
            . '<rect x="74" y="' . ($y + 4) . '" width="10" height="7" fill="#C99B52"/>';
    }
    $roofY = 62 - $floors * 17;
    return '<svg viewBox="0 0 120 92" aria-hidden="true" focusable="false">'
        . '<path d="M16 ' . ($roofY + 4) . ' L60 ' . ($roofY - 14) . ' L104 ' . ($roofY + 4) . '" fill="none" stroke="#183D32" stroke-width="4" stroke-linecap="round"/>'
        . $rows
        . '<rect x="8" y="79" width="104" height="5" rx="2.5" fill="#7FA98C"/></svg>';
};
$personSvg = static function (array $heights): string {
    $x = 60 - (count($heights) - 1) * 15;
    $out = '';
    foreach ($heights as $h) {
        $headY = 78 - $h;
        $out .= '<circle cx="' . $x . '" cy="' . $headY . '" r="6" fill="#C99B52"/>'
            . '<path d="M' . $x . ' ' . ($headY + 8) . ' v' . ($h - 16) . '" stroke="#183D32" stroke-width="5" stroke-linecap="round"/>'
            . '<path d="M' . ($x - 7) . ' ' . ($headY + 16) . ' h14" stroke="#183D32" stroke-width="4" stroke-linecap="round"/>';
        $x += 30;
    }
    return '<svg viewBox="0 0 120 92" aria-hidden="true" focusable="false">' . $out
        . '<rect x="8" y="80" width="104" height="5" rx="2.5" fill="#E4DCC8"/></svg>';
};
?>
<div class="b-home">
  <header class="b-home-top">
    <span class="b-brand">
      <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><path d="M25 105 V58 a35 35 0 0 1 70 0 V105" fill="none" stroke="#183D32" stroke-width="10"/><path d="M43 42 L60 62 L77 42 M60 62 V82" fill="none" stroke="#183D32" stroke-width="9" stroke-linecap="round" stroke-linejoin="round"/><circle cx="51.5" cy="95" r="5.5" fill="#C99B52"/><circle cx="68.5" cy="95" r="5.5" fill="#C99B52"/></svg>
      <span><strong>بُنيان</strong><small translate="no">BUNYAN</small></span>
    </span>
    <span class="b-home-user"><?= e($user['name'] ?? '') ?></span>
  </header>

  <?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><?= e($success) ?></div><?php endif; ?>
  <?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

  <section class="b-hero">
    <div class="b-hero-text">
      <h1>ابنِ بيتك بنفسك</h1>
      <p>صمّم دوراً دوراً، حرّك الغرف بإصبعك، افرشها، واعرف السعر النهائي التقديري لحظة بلحظة — دون مهندس ودون تعقيد.</p>
      <a class="b-btn b-btn-gold" href="#builder-wizard" data-scroll-wizard>ابدأ بناء بيتي</a>
      <small>يعمل على جوالك • مخطط بالأبعاد قابل للطباعة في النهاية</small>
    </div>
    <div class="b-hero-art" aria-hidden="true">
      <svg viewBox="0 0 420 300" focusable="false">
        <circle cx="338" cy="58" r="30" fill="#E7C987"/>
        <ellipse cx="210" cy="268" rx="190" ry="20" fill="#DCE8DC"/>
        <path d="M60 262 L150 214 L330 214 L392 262 Z" fill="#8FB598"/>
        <path d="M150 214 L330 214 L330 196 L150 196 Z" fill="#E9DFC9"/>
        <path d="M150 214 L118 262 L60 262 Z" fill="#7FA98C"/>
        <g stroke="#183D32" stroke-width="3">
          <path d="M150 196 V104 L330 104 V196" fill="#FBF6EA"/>
          <path d="M150 196 L118 240 L118 150 L150 104" fill="#F1E7D2"/>
          <path d="M118 150 L298 150 L330 104 L150 104 Z" fill="#EFE3CB"/>
        </g>
        <path d="M150 150 H330 M240 104 V196" stroke="#C9B98F" stroke-width="2"/>
        <rect x="168" y="118" width="52" height="34" fill="#BFD4C6" stroke="#183D32" stroke-width="2.5"/>
        <rect x="258" y="118" width="52" height="34" fill="#BFD4C6" stroke="#183D32" stroke-width="2.5"/>
        <rect x="168" y="164" width="52" height="26" rx="4" fill="#31594A"/>
        <rect x="262" y="158" width="44" height="38" fill="#C99B52"/>
        <path d="M118 240 H330" stroke="#C99B52" stroke-width="5" stroke-linecap="round"/>
        <circle cx="92" cy="222" r="17" fill="#4E7D5F"/><rect x="89" y="234" width="6" height="22" fill="#8A6420"/>
        <circle cx="362" cy="228" r="13" fill="#4E7D5F"/><rect x="359" y="237" width="6" height="19" fill="#8A6420"/>
      </svg>
    </div>
  </section>

  <?php if (!empty($projects)): ?>
  <section class="b-saved" aria-labelledby="b-saved-title">
    <h2 id="b-saved-title">بيوتك المحفوظة</h2>
    <div class="b-saved-grid">
      <?php foreach ($projects as $project): ?>
        <a class="b-house-card" href="<?= e($basePath) ?>/builder/show?project_id=<?= e($project['id']) ?>">
          <span class="b-house-art"><?= $houseSvg(max(1, min(3, (int) ($project['floors_count'] ?? 1)))) ?></span>
          <span class="b-house-meta">
            <strong><?= e($project['name'] ?? 'بيتي') ?></strong>
            <small>
              <?php if (!empty($project['land_length']) && !empty($project['land_width'])): ?>
                أرض <span class="num"><?= e(rtrim(rtrim(number_format((float) $project['land_width'], 1), '0'), '.')) ?>×<?= e(rtrim(rtrim(number_format((float) $project['land_length'], 1), '0'), '.')) ?>م</span> •
              <?php endif; ?>
              <?= e($project['floors_count'] ?? 1) ?> <?= ((int) ($project['floors_count'] ?? 1)) === 1 ? 'دور' : 'أدوار' ?>
              <?php if (!empty($project['finish_level'])): ?> • تشطيب <?= e($finishLabels[$project['finish_level']] ?? $project['finish_level']) ?><?php endif; ?>
            </small>
            <span class="b-house-open">أكمل من حيث توقفت ←</span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="b-wizard" id="builder-wizard" aria-labelledby="b-wizard-title">
    <h2 id="b-wizard-title" class="visually-hidden">أسئلة إنشاء البيت</h2>
    <div class="b-progress" aria-hidden="true"><span data-progress-bar style="width:20%"></span></div>
    <p class="b-step-count" data-step-count aria-live="polite">الخطوة 1 من 5</p>

    <form method="post" action="<?= e($basePath) ?>/builder/create" data-wizard-form>
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="land_length" value="15" data-field="land_length">
      <input type="hidden" name="land_width" value="12" data-field="land_width">
      <input type="hidden" name="floors_count" value="2" data-field="floors_count">
      <input type="hidden" name="family" value="small" data-field="family">
      <input type="hidden" name="finish_level" value="medium" data-field="finish_level">
      <input type="hidden" name="setback" value="1.5" data-field="setback">

      <!-- 1: الأرض -->
      <fieldset class="b-step" data-step="1">
        <legend>كم مساحة أرضك؟</legend>
        <p class="b-step-hint">اختر الأقرب لأرضك، وكل شيء قابل للتعديل لاحقاً.</p>
        <div class="b-options b-options-2">
          <?php foreach ([[10, 12], [12, 15], [15, 20]] as [$w, $l]): ?>
          <button type="button" class="b-option" data-land="<?= $w ?>x<?= $l ?>" aria-pressed="<?= ($w === 12 && $l === 15) ? 'true' : 'false' ?>">
            <svg viewBox="0 0 120 92" aria-hidden="true" focusable="false">
              <rect x="<?= 60 - $w * 2 ?>" y="<?= 46 - $l * 1.6 ?>" width="<?= $w * 4 ?>" height="<?= $l * 3.2 ?>" rx="3" fill="#DCE8DC" stroke="#4E7D5F" stroke-width="2.5"/>
              <rect x="<?= 60 - $w * 1.3 ?>" y="<?= 46 - $l * 1.05 ?>" width="<?= $w * 2.6 ?>" height="<?= $l * 2.1 ?>" fill="#FBF6EA" stroke="#C99B52" stroke-width="2"/>
            </svg>
            <strong><span class="num"><?= $w ?> × <?= $l ?></span> متر</strong>
            <small><span class="num"><?= $w * $l ?></span> م²</small>
          </button>
          <?php endforeach; ?>
          <button type="button" class="b-option" data-land="custom" aria-pressed="false">
            <svg viewBox="0 0 120 92" aria-hidden="true" focusable="false">
              <rect x="22" y="16" width="76" height="60" rx="3" fill="none" stroke="#4E7D5F" stroke-width="2.5" stroke-dasharray="6 5"/>
              <path d="M22 86 h76 M14 16 v60" stroke="#C99B52" stroke-width="2.5"/>
              <path d="M92 82 l6 4 -6 4 M10 22 l4 -6 4 6" fill="none" stroke="#C99B52" stroke-width="2.5"/>
            </svg>
            <strong>مقاس آخر</strong>
            <small>حرّك المنزلقين</small>
          </button>
        </div>
        <div class="b-sliders" data-land-sliders hidden>
          <label>عرض الأرض <output data-out="land_width">12 م</output>
            <input type="range" min="8" max="30" step="0.5" value="12" data-slider="land_width" aria-label="عرض الأرض بالمتر">
          </label>
          <label>طول الأرض <output data-out="land_length">15 م</output>
            <input type="range" min="8" max="40" step="0.5" value="15" data-slider="land_length" aria-label="طول الأرض بالمتر">
          </label>
        </div>
        <p class="b-live-note" data-land-note aria-live="polite">أرضك 12 × 15 م — 180 م²</p>
        <button type="button" class="b-btn b-btn-primary b-step-next" data-next>التالي: كم دوراً؟ ←</button>
      </fieldset>

      <!-- 2: الأدوار -->
      <fieldset class="b-step" data-step="2" hidden>
        <legend>كم دوراً تريد؟</legend>
        <p class="b-step-hint">يمكنك الاكتفاء بدور واحد الآن وإضافة دور لاحقاً.</p>
        <div class="b-options b-options-3">
          <?php foreach ([1 => 'دور واحد', 2 => 'دوران', 3 => 'ثلاثة أدوار'] as $n => $label): ?>
          <button type="button" class="b-option" data-floors="<?= $n ?>" aria-pressed="<?= $n === 2 ? 'true' : 'false' ?>">
            <?= $houseSvg($n) ?>
            <strong><?= e($label) ?></strong>
          </button>
          <?php endforeach; ?>
        </div>
        <div class="b-sliders">
          <label>كم تترك حول البيت؟ (ارتداد) <output data-out="setback">1.5 م</output>
            <input type="range" min="0" max="4" step="0.5" value="1.5" data-slider="setback" aria-label="الارتداد حول البيت بالمتر">
          </label>
        </div>
        <p class="b-live-note" data-footprint-note aria-live="polite"></p>
        <div class="b-step-nav">
          <button type="button" class="b-btn b-btn-ghost" data-back>→ رجوع</button>
          <button type="button" class="b-btn b-btn-primary b-step-next" data-next>التالي: من سيسكن؟ ←</button>
        </div>
      </fieldset>

      <!-- 3: العائلة -->
      <fieldset class="b-step" data-step="3" hidden>
        <legend>من سيسكن البيت؟</legend>
        <p class="b-step-hint">على جوابك نقترح عدد غرف النوم والحمامات والمجلس.</p>
        <div class="b-options b-options-2">
          <button type="button" class="b-option" data-family="couple" aria-pressed="false"><?= $personSvg([46, 42]) ?><strong>أنا وزوجتي</strong><small>بيت هادئ مدمج</small></button>
          <button type="button" class="b-option" data-family="small" aria-pressed="true"><?= $personSvg([46, 42, 28]) ?><strong>عائلة صغيرة</strong><small>غرفتا نوم وأطفال</small></button>
          <button type="button" class="b-option" data-family="large" aria-pressed="false"><?= $personSvg([46, 42, 32, 26, 20]) ?><strong>عائلة كبيرة</strong><small>غرف أكثر ومجلس واسع</small></button>
          <button type="button" class="b-option" data-family="parents" aria-pressed="false"><?= $personSvg([40, 36, 46, 42]) ?><strong>مع الوالدين</strong><small>جناح مستقل بالدور الأول</small></button>
        </div>
        <div class="b-step-nav">
          <button type="button" class="b-btn b-btn-ghost" data-back>→ رجوع</button>
          <button type="button" class="b-btn b-btn-primary b-step-next" data-next>التالي: مستوى التشطيب ←</button>
        </div>
      </fieldset>

      <!-- 4: التشطيب -->
      <fieldset class="b-step" data-step="4" hidden>
        <legend>ما مستوى التشطيب؟</legend>
        <p class="b-step-hint">يؤثر في السعر التقديري، وتغيّره في أي وقت داخل الباني.</p>
        <div class="b-options b-options-3">
          <button type="button" class="b-option" data-finish="economic" aria-pressed="false">
            <svg viewBox="0 0 120 92" aria-hidden="true" focusable="false"><rect x="18" y="58" width="84" height="10" rx="2" fill="#D8CFBB"/><rect x="28" y="42" width="64" height="10" rx="2" fill="#CFC2A6"/><rect x="40" y="26" width="40" height="10" rx="2" fill="#C2B28E"/></svg>
            <strong>اقتصادي</strong><small>عملي ومتين بأقل كلفة</small>
          </button>
          <button type="button" class="b-option" data-finish="medium" aria-pressed="true">
            <svg viewBox="0 0 120 92" aria-hidden="true" focusable="false"><rect x="14" y="58" width="92" height="10" rx="2" fill="#9DB8A6"/><rect x="24" y="42" width="72" height="10" rx="2" fill="#7FA98C"/><rect x="36" y="26" width="48" height="10" rx="2" fill="#4E7D5F"/><circle cx="60" cy="14" r="5" fill="#C99B52"/></svg>
            <strong>متوسط</strong><small>توازن الجودة والسعر</small>
          </button>
          <button type="button" class="b-option" data-finish="luxury" aria-pressed="false">
            <svg viewBox="0 0 120 92" aria-hidden="true" focusable="false"><rect x="14" y="58" width="92" height="10" rx="2" fill="#E7C987"/><rect x="24" y="42" width="72" height="10" rx="2" fill="#D9B26A"/><rect x="36" y="26" width="48" height="10" rx="2" fill="#C99B52"/><path d="M60 4 l3 7 7 1 -5 5 1 7 -6 -3 -6 3 1 -7 -5 -5 7 -1 Z" fill="#183D32"/></svg>
            <strong>فاخر</strong><small>خامات راقية وتفاصيل أدق</small>
          </button>
        </div>
        <div class="b-step-nav">
          <button type="button" class="b-btn b-btn-ghost" data-back>→ رجوع</button>
          <button type="button" class="b-btn b-btn-primary b-step-next" data-next>التالي: سمِّ بيتك ←</button>
        </div>
      </fieldset>

      <!-- 5: الاسم والملخص -->
      <fieldset class="b-step" data-step="5" hidden>
        <legend>سمِّ بيتك</legend>
        <p class="b-step-hint">اختياري — يظهر الاسم على مخططك المطبوع.</p>
        <label class="b-name-label" for="b-house-name">اسم البيت</label>
        <input class="form-control b-name-input" id="b-house-name" type="text" name="name" maxlength="80"
               placeholder="مثال: بيت العائلة" autocomplete="off">
        <div class="b-summary" data-summary aria-live="polite"></div>
        <div class="b-step-nav">
          <button type="button" class="b-btn b-btn-ghost" data-back>→ رجوع</button>
          <button type="submit" class="b-btn b-btn-gold b-step-next" data-submit>ابنِ لي التوزيع</button>
        </div>
      </fieldset>
    </form>
    <noscript><style>.b-step[hidden]{display:block}.b-progress,.b-step-count,[data-next],[data-back]{display:none}</style>
      <p class="b-live-note">فعّل الجافاسكربت لتجربة كاملة، أو املأ الخيارات أعلاه واضغط «ابنِ لي التوزيع».</p></noscript>
  </section>

  <footer class="b-home-foot">
    <span>المخطط تصوّري مبدئي وتقدير الكلفة بأسعار السوق الموثقة — قبل التنفيذ يُعرض على مهندس مختص.</span>
    <strong>من منتجات يوسف</strong>
  </footer>
</div>
