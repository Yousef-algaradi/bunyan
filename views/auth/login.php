<?php /** @var string $basePath @var ?string $error @var ?string $success @var string $csrfToken */ ?>
<div class="stage-pill mb-3"><i class="bi bi-shield-lock" aria-hidden="true"></i> دخول آمن</div>
<h2>أهلاً بعودتك</h2>
<p class="lead-text">سجّل دخولك لمتابعة مشاريع البناء والمخططات والكميات من مكان واحد.</p>

<?php if (!empty($error)): ?>
  <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div>
<?php endif; ?>
<?php if (!empty($success)): ?>
  <div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div>
<?php endif; ?>

<form method="post" action="<?= e($basePath) ?>/login" novalidate>
  <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
  <div class="mb-3">
    <label class="form-label" for="email">البريد الإلكتروني</label>
    <input class="form-control" id="email" name="email" type="email" spellcheck="false" autocomplete="email" required dir="ltr" placeholder="name@example.com" value="<?= e($old['email'] ?? '') ?>">
  </div>
  <div class="mb-4">
    <label class="form-label" for="password">كلمة المرور</label>
    <div class="password-wrap">
      <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="password-toggle" type="button" data-password-toggle="password" aria-label="إظهار كلمة المرور"><i class="bi bi-eye" aria-hidden="true"></i></button>
    </div>
  </div>
  <button class="btn btn-primary w-100 py-2" type="submit">
    تسجيل الدخول <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
  </button>
</form>
<?php if (!empty($allowRegistration)): ?><p class="text-muted text-center mt-4 mb-2">ليس عندك حساب؟ <a href="<?= e($basePath) ?>/register">أنشئ حساباً جديداً</a></p><?php endif; ?>
<p class="text-muted text-center mb-0" style="line-height:1.8">
  نسيت كلمة المرور؟ اطلب من مدير النظام إعادة تعيينها محلياً من إدارة المستخدمين، دون بريد خارجي.
</p>
