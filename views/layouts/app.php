<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#F7F5EF">
  <meta name="color-scheme" content="light">
  <title><?= e($title ?? 'BUNYAN | بُنيان') ?></title>
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/bootstrap/bootstrap.rtl.min.css">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/app.css">
</head>
<body>
<a class="skip-link" href="#main-content">تخطَّ إلى المحتوى الرئيسي</a>
<div class="app-shell">
  <aside class="sidebar" id="app-sidebar" data-sidebar aria-label="التنقل الرئيسي">
    <div class="auth-brand">
      <span class="brand-mark"><i class="bi bi-buildings" aria-hidden="true"></i></span>
      <span>
        <span class="brand-name d-block">بُنيان</span>
        <span class="brand-sub" translate="no">BUNYAN</span>
      </span>
    </div>

    <button class="sidebar-close" type="button" data-sidebar-close aria-label="إغلاق القائمة"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    <nav aria-label="أقسام النظام">
      <p class="nav-section">ابنِ بيتك</p>
      <div class="side-nav">
        <a class="side-link <?= ($currentPath ?? '') === '/builder' ? 'active' : '' ?>" href="<?= e($basePath) ?>/builder" <?= ($currentPath ?? '') === '/builder' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-house-heart" aria-hidden="true"></i> ابنِ بيتك
        </a>
      </div>
      <p class="nav-section">أدوات متقدمة</p>
      <div class="side-nav">
        <a class="side-link <?= ($currentPath ?? '') === '/dashboard' ? 'active' : '' ?>" href="<?= e($basePath) ?>/dashboard" <?= ($currentPath ?? '') === '/dashboard' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-grid-1x2" aria-hidden="true"></i> لوحة التحكم
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/projects' ? 'active' : '' ?>" href="<?= e($basePath) ?>/projects" <?= ($currentPath ?? '') === '/projects' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-folder2-open" aria-hidden="true"></i> المشاريع
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/journey' ? 'active' : '' ?>" href="<?= e($basePath) ?>/journey">
          <i class="bi bi-signpost-2" aria-hidden="true"></i> رحلة بناء المنزل
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/materials' ? 'active' : '' ?>" href="<?= e($basePath) ?>/materials" <?= ($currentPath ?? '') === '/materials' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-bricks" aria-hidden="true"></i> المواد والموردون
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/finance' ? 'active' : '' ?>" href="<?= e($basePath) ?>/finance" <?= ($currentPath ?? '') === '/finance' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-wallet2" aria-hidden="true"></i> الإدارة المالية
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/plans' ? 'active' : '' ?>" href="<?= e($basePath) ?>/plans" <?= ($currentPath ?? '') === '/plans' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-rulers" aria-hidden="true"></i> المخططات 2D
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/calculations' ? 'active' : '' ?>" href="<?= e($basePath) ?>/calculations" <?= ($currentPath ?? '') === '/calculations' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-calculator" aria-hidden="true"></i> الحسابات وBOQ و3D
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/analytics' ? 'active' : '' ?>" href="<?= e($basePath) ?>/analytics" <?= ($currentPath ?? '') === '/analytics' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-bar-chart" aria-hidden="true"></i> التحليلات
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/reports' ? 'active' : '' ?>" href="<?= e($basePath) ?>/reports" <?= ($currentPath ?? '') === '/reports' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i> التقارير PDF وExcel
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/documents' ? 'active' : '' ?>" href="<?= e($basePath) ?>/documents" <?= ($currentPath ?? '') === '/documents' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-folder2-open" aria-hidden="true"></i> المستندات
        </a>
        <a class="side-link <?= ($currentPath ?? '') === '/profile' ? 'active' : '' ?>" href="<?= e($basePath) ?>/profile" <?= ($currentPath ?? '') === '/profile' ? 'aria-current="page"' : '' ?>>
          <i class="bi bi-person-circle" aria-hidden="true"></i> الملف الشخصي
        </a>
        <?php if (!empty($user) && in_array('users.view', $user['permissions'] ?? [], true)): ?>
          <a class="side-link <?= ($currentPath ?? '') === '/admin/users' ? 'active' : '' ?>" href="<?= e($basePath) ?>/admin/users" <?= ($currentPath ?? '') === '/admin/users' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-people" aria-hidden="true"></i> إدارة المستخدمين
          </a>
        <?php endif; ?>
        <?php if (!empty($user) && in_array('activity.view', $user['permissions'] ?? [], true)): ?>
          <a class="side-link <?= ($currentPath ?? '') === '/activity' ? 'active' : '' ?>" href="<?= e($basePath) ?>/activity" <?= ($currentPath ?? '') === '/activity' ? 'aria-current="page"' : '' ?>>
            <i class="bi bi-journal-text" aria-hidden="true"></i> سجل العمليات
          </a>
        <?php endif; ?>
      </div>
    </nav>

    <?php if (!empty($user)): ?>
      <div class="sidebar-user">
        <div class="user-chip">
          <span class="avatar" aria-hidden="true"><?= e(mb_substr((string) $user['name'], 0, 1)) ?></span>
          <span class="min-w-0">
            <strong class="d-block text-truncate"><?= e($user['name']) ?></strong>
            <small class="text-white-50 text-truncate d-block"><?= e($user['role_name'] ?? $user['role']) ?> · <span dir="ltr"><?= e($user['email']) ?></span></small>
          </span>
        </div>
        <form method="post" action="<?= e($basePath) ?>/logout">
          <input type="hidden" name="_csrf_token" value="<?= e($csrfToken ?? '') ?>">
          <button class="btn btn-logout" type="submit"><i class="bi bi-box-arrow-left ms-1" aria-hidden="true"></i> تسجيل الخروج</button>
        </form>
      </div>
    <?php endif; ?>
  </aside>

  <div class="sidebar-scrim" data-sidebar-scrim hidden></div>
  <div class="main-area">
    <header class="topbar">
      <div class="d-flex align-items-center gap-3">
        <button class="mobile-menu" type="button" data-sidebar-toggle aria-label="فتح القائمة" aria-expanded="false" aria-controls="app-sidebar">
          <i class="bi bi-list" aria-hidden="true"></i>
        </button>
        <h1><?= e($title ?? 'بُنيان') ?></h1>
      </div>
      <span class="stage-pill"><i class="bi bi-check2-circle" aria-hidden="true"></i> رحلة بناء المنزل — توسعة بُنيان</span>
    </header>
    <main class="page" id="main-content" tabindex="-1">
      <?php require $contentView; ?>
    </main>
  </div>
</div>
<script src="<?= e($basePath) ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= e($basePath) ?>/assets/js/app.js"></script>
</body>
</html>
