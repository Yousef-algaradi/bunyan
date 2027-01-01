# فحص بيئة BUNYAN — المرحلة الأولى

التاريخ: 2026-12-31

## الهدف على جهاز يوسف

- XAMPP في `D:\yousef\lv2\xaf` وليس `C:\xampp`.
- المشروع المقترح: `D:\yousef\lv2\xaf\htdocs\bunyan-v2` دون المساس بالنسخة القديمة `htdocs\bunyan`.
- Apache يعمل على المنفذ **8000** لأن IIS يشغل المنفذ 80.
- رابط التهيئة: `http://localhost:8000/bunyan-v2/public/setup`
- PHP الهدف: **8.2.12**. Composer مضبوط في `composer.json` على `config.platform.php = 8.2.12`، ومتطلب المشروع `php >= 8.2.12`.
- قاعدة البيانات الهدف: MySQL/MariaDB داخل XAMPP، قاعدة `bunyan_v2`، ترميز `utf8mb4` وتصنيف `utf8mb4_unicode_ci` ومحرك InnoDB.

## ما تم فحصه في بيئة التطوير

- PHP اختبار فعلي: **8.2.29** static CLI في `/tmp/php82/php`، مع إضافات PDO وpdo_mysql وpdo_sqlite وmbstring وgd وzip وjson وopenssl.
- Composer: **2.11.4**. أمر `composer validate` ناجح، و`composer check-platform-reqs --lock` ناجح على PHP 8.2.
- Node.js: **v24.22.1**، وnpm: **10.9.4**. Node يستخدم فقط لنسخ الأصول المحلية وقت التجهيز، وليس لتشغيل الموقع.
- المكتبات الأمامية مثبتة بإصدارات محددة في `package.json` وتُنسخ إلى `public/assets/vendor/` بأمر `npm run copy-assets`:
  - Bootstrap 5.3.9 RTL
  - Bootstrap Icons 1.13.2
  - IBM Plex Sans Arabic 6.0.1 عبر Fontsource
  - Konva 9.3.22
  - Three.js 0.188.0 مع OrbitControls
- مكتبات PHP في `composer.lock` متوافقة مع منصة 8.2.12، ومنها mPDF وPhpSpreadsheet وMonolog وphpdotenv وPHPUnit للتطوير.

## حدود الفحص

- لم يُشغّل MySQL داخل XAMPP على جهاز يوسف من طرفنا بعد. مخططات MySQL والترحيل جاهزة، والسيناريو الكامل اختُبر محلياً على PHP 8.2 مع SQLite للاختبار فقط.
- إعداد XAMPP في `.env.example` وحزمة XAMPP الجاهزة هو MySQL (`DB_DATABASE=bunyan_v2`، و`APP_URL=http://localhost:8000/bunyan/public`). SQLite لا يستخدم إلا للاختبار والمعاينة في بيئة التطوير، ويمنع `scripts/build-packages.sh` تسرب `.env` المحلي إلى الحزم ويفحص ZIP النهائي قبل التسليم.
- قبل تثبيت أي مكتبة جديدة لاحقاً يجب إعادة فحص توافقها مع PHP 8.2.12 وعدم رفع منصة Composer فوقها.
