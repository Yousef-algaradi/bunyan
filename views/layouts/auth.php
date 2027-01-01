<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#183D32">
  <meta name="color-scheme" content="light">
  <title><?= e($title ?? 'BUNYAN | بُنيان') ?></title>
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/bootstrap/bootstrap.rtl.min.css">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/app.css">
</head>
<body>
<a class="skip-link" href="#auth-main">تخطَّ إلى نموذج الدخول</a>
<div class="auth-shell">
  <section class="auth-visual" aria-label="نبذة عن بُنيان">
    <div class="auth-brand">
      <span class="brand-mark"><i class="bi bi-buildings" aria-hidden="true"></i></span>
      <span>
        <span class="brand-name d-block">بُنيان</span>
        <span class="brand-sub" translate="no">BUNYAN</span>
      </span>
    </div>
    <div class="auth-headline">
      <div class="eyebrow">منصة التخطيط وإدارة البناء</div>
      <h1>خطّط منزلك من أول خط<br>إلى آخر تقرير.</h1>
      <p>مخططات ثنائية وثلاثية الأبعاد، حساب كميات، جداول BOQ، ميزانيات ومتابعة مراحل البناء في نظام محلي واحد يعمل دون إنترنت.</p>
    </div>
    <div class="auth-scene" aria-hidden="true">
      <svg class="auth-house" viewBox="0 0 560 300" role="presentation" focusable="false">
        <defs>
          <linearGradient id="authSky" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#2E6B57"/><stop offset="1" stop-color="#14332A"/>
          </linearGradient>
          <linearGradient id="authWall" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#F7F5EF"/><stop offset="1" stop-color="#E9E2D2"/>
          </linearGradient>
        </defs>
        <path d="M70 300 V150 a210 150 0 0 1 420 0 V300 Z" fill="url(#authSky)" opacity=".55"/>
        <circle cx="438" cy="86" r="34" fill="#C99B52" opacity=".9"/>
        <circle cx="438" cy="86" r="52" fill="none" stroke="#C99B52" stroke-opacity=".35" stroke-dasharray="3 7"/>
        <g stroke="#E7C987" stroke-width="1.4" stroke-dasharray="5 6" opacity=".8">
          <line x1="96" y1="262" x2="464" y2="262"/><line x1="96" y1="252" x2="96" y2="272"/><line x1="464" y1="252" x2="464" y2="272"/>
        </g>
        <g>
          <path d="M150 252 V150 L280 84 L410 150 V252 Z" fill="url(#authWall)"/>
          <path d="M132 156 L280 76 L428 156 L410 172 L280 100 L150 172 Z" fill="#102B23"/>
          <path d="M132 156 L280 76 L428 156" fill="none" stroke="#C99B52" stroke-width="5" stroke-linejoin="round"/>
          <rect x="252" y="188" width="56" height="64" rx="4" fill="#183D32"/>
          <rect x="261" y="197" width="38" height="24" rx="3" fill="#E7C987" opacity=".85"/>
          <g fill="#183D32">
            <rect x="178" y="168" width="46" height="40" rx="4"/><rect x="336" y="168" width="46" height="40" rx="4"/>
          </g>
          <g stroke="#F7F5EF" stroke-width="3"><line x1="201" y1="168" x2="201" y2="208"/><line x1="178" y1="188" x2="224" y2="188"/><line x1="359" y1="168" x2="359" y2="208"/><line x1="336" y1="188" x2="382" y2="188"/></g>
          <rect x="140" y="252" width="280" height="8" rx="4" fill="#C99B52"/>
          <path d="M112 252 q6-34 26-40 q-2 26 10 40 Z" fill="#2E6B57"/>
          <path d="M448 252 q-6-34-26-40 q2 26-10 40 Z" fill="#2E6B57"/>
        </g>
      </svg>
      <div class="auth-plan-card">
        <span class="auth-plan-room a">مجلس</span><span class="auth-plan-room b">صالة</span>
        <span class="auth-plan-room c">مطبخ</span><span class="auth-plan-room d">نوم</span>
        <small>مخطط 2D بالمتر</small>
      </div>
      <span class="auth-chip chip-a"><i class="bi bi-calculator" aria-hidden="true"></i> كميات وBOQ</span>
      <span class="auth-chip chip-b"><i class="bi bi-box" aria-hidden="true"></i> نموذج 3D</span>
    </div>
    <div class="auth-points" aria-label="مزايا النظام">
      <span><i class="bi bi-diagram-3 ms-1" aria-hidden="true"></i> تخطيط معماري</span>
      <span><i class="bi bi-calculator ms-1" aria-hidden="true"></i> حساب كميات</span>
      <span><i class="bi bi-box ms-1" aria-hidden="true"></i> عرض ثلاثي الأبعاد</span>
      <span><i class="bi bi-wifi-off ms-1" aria-hidden="true"></i> يعمل محلياً</span>
    </div>
  </section>
  <main class="auth-main" id="auth-main" tabindex="-1">
    <div class="auth-panel">
      <?php require $contentView; ?>
    </div>
  </main>
</div>
<script src="<?= e($basePath) ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= e($basePath) ?>/assets/js/app.js"></script>
</body>
</html>
