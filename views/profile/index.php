<?php /** @var string $basePath @var array<string,mixed> $user @var string $csrfToken @var ?string $success @var ?string $error */ ?>
<section class="welcome">
  <div>
    <h2>الملف الشخصي</h2>
    <p>حدّث اسمك وبريدك، وغيّر كلمة المرور من هنا. دورك الحالي: <strong><?= e($user['role_name'] ?? $user['role']) ?></strong>.</p>
  </div>
  <span class="stage-pill"><i class="bi bi-person-badge" aria-hidden="true"></i> <?= e($user['role_name'] ?? $user['role']) ?></span>
</section>

<?php if (!empty($error)): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div><?php endif; ?>

<div class="profile-grid">
  <section class="panel" aria-labelledby="profile-data-title">
    <h3 id="profile-data-title">بيانات الحساب</h3>
    <p class="panel-sub">البريد الإلكتروني هو اسم الدخول، لذلك تأكد منه قبل الحفظ.</p>
    <form method="post" action="<?= e($basePath) ?>/profile" novalidate>
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
      <div class="mb-3">
        <label class="form-label" for="name">الاسم الكامل</label>
        <input class="form-control" id="name" name="name" type="text" autocomplete="name" required maxlength="120" value="<?= e($user['name']) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label" for="email">البريد الإلكتروني</label>
        <input class="form-control" id="email" name="email" type="email" spellcheck="false" autocomplete="email" required dir="ltr" value="<?= e($user['email']) ?>">
      </div>
      <div class="mb-4">
        <label class="form-label" for="profile_current_password">كلمة المرور الحالية (مطلوبة عند تغيير البريد فقط)</label>
        <input class="form-control" id="profile_current_password" name="current_password" type="password" autocomplete="current-password">
      </div>
      <button class="btn btn-primary px-4 py-2" type="submit"><i class="bi bi-check2 ms-1" aria-hidden="true"></i> حفظ التغييرات</button>
    </form>
    <dl class="profile-meta">
      <div><dt>تاريخ إنشاء الحساب</dt><dd class="num"><?= e($user['created_at'] ?? '—') ?></dd></div>
      <div><dt>آخر دخول</dt><dd class="num"><?= e($user['last_login_at'] ?? '—') ?></dd></div>
      <div><dt>حالة الحساب</dt><dd><?= (int) $user['is_active'] === 1 ? 'نشط' : 'معطّل' ?></dd></div>
    </dl>
  </section>

  <section class="panel" aria-labelledby="password-title">
    <h3 id="password-title">تغيير كلمة المرور</h3>
    <p class="panel-sub">إذا نسيت كلمة المرور لاحقاً، يستطيع مدير النظام إعادة تعيينها محلياً دون بريد خارجي.</p>
    <form method="post" action="<?= e($basePath) ?>/profile/password" novalidate>
      <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
      <div class="mb-3">
        <label class="form-label" for="current_password">كلمة المرور الحالية</label>
        <div class="password-wrap">
          <input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
          <button class="password-toggle" type="button" data-password-toggle="current_password" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="new_password">كلمة المرور الجديدة</label>
        <div class="password-wrap">
          <input class="form-control" id="new_password" name="new_password" type="password" autocomplete="new-password" required minlength="10" placeholder="10 أحرف على الأقل">
          <button class="password-toggle" type="button" data-password-toggle="new_password" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
      </div>
      <div class="mb-4">
        <label class="form-label" for="new_password_confirmation">تأكيد كلمة المرور الجديدة</label>
        <div class="password-wrap">
          <input class="form-control" id="new_password_confirmation" name="new_password_confirmation" type="password" autocomplete="new-password" required minlength="10">
          <button class="password-toggle" type="button" data-password-toggle="new_password_confirmation" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
      </div>
      <button class="btn btn-brass px-4 py-2" type="submit"><i class="bi bi-key ms-1" aria-hidden="true"></i> تغيير كلمة المرور</button>
    </form>
  </section>
</div>
