<?php /** @var string $basePath @var ?string $debugMessage */ ?>
<div class="text-center py-4">
  <div class="brand-mark mx-auto mb-3"><i class="bi bi-tools" aria-hidden="true"></i></div>
  <h2>حدث خطأ غير متوقع</h2>
  <p class="lead-text">تم تسجيل الخطأ محلياً. أعد المحاولة، وإذا استمر فراجع تشغيل Apache وMySQL وإعدادات ملف <code>.env</code>.</p>
  <?php if (!empty($debugMessage)): ?>
    <div class="alert alert-danger text-start" role="alert" dir="ltr" style="overflow-wrap:anywhere"><?= e($debugMessage) ?></div>
  <?php endif; ?>
  <a class="btn btn-primary px-4 py-2" href="<?= e($basePath) ?>/dashboard">إعادة المحاولة</a>
</div>
