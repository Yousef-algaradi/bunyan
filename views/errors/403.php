<?php /** @var string $basePath */ ?>
<section class="panel empty-state" aria-labelledby="forbidden-title">
  <span class="empty-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
  <h2 id="forbidden-title">غير مصرح بالدخول هنا</h2>
  <p>دورك الحالي لا يملك الصلاحية اللازمة لهذه الصفحة. إذا كنت تحتاجها، اطلب من مدير النظام مراجعة دورك.</p>
  <a class="btn btn-primary px-4 py-2" href="<?= e($basePath) ?>/dashboard">العودة إلى لوحة التحكم</a>
</section>
