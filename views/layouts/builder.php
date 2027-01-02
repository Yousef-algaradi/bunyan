<?php /** @var string $basePath @var string $contentView @var string|null $title */ ?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#183D32">
  <meta name="color-scheme" content="light">
  <title><?= e($title ?? 'ابنِ بيتك | بُنيان') ?></title>
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/bootstrap/bootstrap.rtl.min.css">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/vendor/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="<?= e($basePath) ?>/assets/css/builder.css">
</head>
<body class="builder-body">
<a class="b-skip" href="#builder-main">تخطَّ إلى المحتوى الرئيسي</a>
<main id="builder-main">
  <?php require $contentView; ?>
</main>
<script src="<?= e($basePath) ?>/assets/vendor/gsap/gsap.min.js"></script>
<script type="importmap">
{"imports": {"three": "<?= e($basePath) ?>/assets/vendor/three/three.module.js", "three/addons/": "<?= e($basePath) ?>/assets/vendor/three/"}}
</script>
<script type="module" src="<?= e($basePath) ?>/assets/js/builder.js"></script>
</body>
</html>
