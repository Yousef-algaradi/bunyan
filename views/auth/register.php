<?php /** @var string $basePath @var ?string $error @var ?string $success @var string $csrfToken */ ?>
<div class="stage-pill mb-3"><i class="bi bi-person-plus" aria-hidden="true"></i> حساب جديد</div>
<h2>أنشئ حسابك في بُنيان</h2>
<p class="lead-text">سيبدأ حسابك بدور <strong>مالك مشروع</strong>. يستطيع مدير النظام تغيير دورك لاحقاً من إدارة المستخدمين.</p>

<?php if (!empty($error)): ?>
  <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div>
<?php endif; ?>
<?php if (!empty($success)): ?>
  <div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/register" novalidate>
  <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
  <div class="mb-3">
    <label class="form-label" for="name">الاسم الكامل</label>
    <input class="form-control" id="name" name="name" type="text" autocomplete="name" required maxlength="120" value="<?= e($old['name'] ?? '') ?>">
  </div>
  <div class="mb-3">
    <label class="form-label" for="email">البريد الإلكتروني</label>
    <input class="form-control" id="email" name="email" type="email" spellcheck="false" autocomplete="email" required dir="ltr" placeholder="name@example.com" value="<?= e($old['email'] ?? '') ?>">
  </div>
  <div class="mb-3">
    <label class="form-label" for="password">كلمة المرور</label>
    <div class="password-wrap">
      <input class="form-control" id="password" name="password" type="password" autocomplete="new-password" required minlength="10" placeholder="10 أحرف على الأقل">
      <button class="password-toggle" type="button" data-password-toggle="password" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
    </div>
  </div>
  <div class="mb-4">
    <label class="form-label" for="password_confirmation">تأكيد كلمة المرور</label>
    <div class="password-wrap">
      <input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="10">
      <button class="password-toggle" type="button" data-password-toggle="password_confirmation" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
    </div>
  </div>
  <button class="btn btn-primary w-100 py-2" type="submit">إنشاء الحساب والدخول <i class="bi bi-arrow-left me-1" aria-hidden="true"></i></button>
</form>
<p class="text-muted text-center mt-4 mb-0">عندك حساب؟ <a href="<?= e($basePath) ?>/login">سجّل الدخول</a></p>
