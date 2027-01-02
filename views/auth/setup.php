<?php /** @var string $basePath @var string $state @var ?string $error @var ?string $success @var string $csrfToken @var string $databaseName */ ?>
<div class="stage-pill mb-3"><i class="bi bi-gear" aria-hidden="true"></i> التهيئة الأولى</div>
<h2>تهيئة نظام بُنيان</h2>
<p class="lead-text">خطوتان فقط قبل أول دخول: تجهيز قاعدة البيانات، ثم إنشاء حساب المدير. بعد ذلك تُغلق صفحة التهيئة تلقائياً.</p>

<?php if (!empty($error)): ?>
  <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-triangle ms-1" aria-hidden="true"></i><?= e($error) ?></div>
<?php endif; ?>
<?php if (!empty($success)): ?>
  <div class="alert alert-success" role="alert"><i class="bi bi-check-circle ms-1" aria-hidden="true"></i><?= e($success) ?></div>
<?php endif; ?>

<?php if ($state === 'database_unavailable'): ?>
  <div class="step-list">
    <div class="step-item">
      <span class="step-num">!</span>
      <div>
        <strong>قاعدة البيانات غير متاحة</strong>
        <div class="text-muted mt-1" style="line-height:1.8">
          شغّل <strong>Apache</strong> و<strong>MySQL</strong> من XAMPP، وتأكد من إعدادات ملف <code>.env</code>.
          اسم القاعدة الحالي: <code dir="ltr"><?= e($databaseName) ?></code>
        </div>
      </div>
    </div>
  </div>
  <a class="btn btn-primary w-100 py-2" href="<?= e($basePath) ?>/setup"><i class="bi bi-arrow-clockwise ms-1" aria-hidden="true"></i> إعادة المحاولة</a>

<?php elseif ($state === 'needs_migration'): ?>
  <div class="step-list">
    <div class="step-item">
      <span class="step-num">1</span>
      <div>
        <strong>إنشاء قاعدة البيانات والجداول</strong>
        <div class="text-muted mt-1" style="line-height:1.8">
          سيتم إنشاء قاعدة <code dir="ltr"><?= e($databaseName) ?></code> وجداول المستخدمين والمشاريع وسجل التدقيق بترميز utf8mb4.
        </div>
      </div>
    </div>
    <div class="step-item">
      <span class="step-num">2</span>
      <div>
        <strong>إنشاء حساب المدير</strong>
        <div class="text-muted mt-1">بعد تجهيز الجداول ستظهر نموذج الحساب الأول.</div>
      </div>
    </div>
  </div>
  <form method="post" action="<?= e($basePath) ?>/setup">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="action" value="migrate">
    <button class="btn btn-primary w-100 py-2" type="submit">
      <i class="bi bi-database-add ms-1" aria-hidden="true"></i> تجهيز قاعدة البيانات
    </button>
  </form>

<?php elseif ($state === 'needs_admin'): ?>
  <form method="post" action="<?= e($basePath) ?>/setup" novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="action" value="create_admin">
    <div class="mb-3">
      <label class="form-label" for="name">الاسم الكامل</label>
      <input class="form-control" id="name" name="name" type="text" autocomplete="name" required maxlength="120" placeholder="مثال: يوسف" value="<?= e($old['name'] ?? '') ?>">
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
    <button class="btn btn-primary w-100 py-2" type="submit">
      <i class="bi bi-person-check ms-1" aria-hidden="true"></i> إنشاء حساب المدير والدخول
    </button>
  </form>
<?php elseif ($state === 'ready'): ?>
  <div class="step-list">
    <div class="step-item">
      <span class="step-num"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
      <div>
        <strong>النظام مهيأ ومقفل</strong>
        <div class="text-muted mt-1" style="line-height:1.8">أنت مسجل كمدير. زر التجهيز التالي يطبّق أي تحديثات قاعدة بيانات معلّقة فقط، ولا يمس بياناتك.</div>
      </div>
    </div>
  </div>
  <form method="post" action="<?= e($basePath) ?>/setup">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <input type="hidden" name="action" value="migrate">
    <button class="btn btn-primary w-100 py-2" type="submit">
      <i class="bi bi-database-gear ms-1" aria-hidden="true"></i> تطبيق تحديثات قاعدة البيانات
    </button>
  </form>
<?php endif; ?>
