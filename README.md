<div align="center">

# بُنيان | BUNYAN

**منصة هندسية عربية RTL لإدارة وتخطيط مشاريع بناء المنازل**
مخططات 2D/3D، حصر كميات BOQ، تقدير تكاليف، ميزانيات ومصروفات، وتقارير — تعمل دون اتصال.

![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-PDO-4479A1?logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5%20RTL-7952B3?logo=bootstrap&logoColor=white)
![Three.js](https://img.shields.io/badge/Three.js-3D-000000?logo=threedotjs&logoColor=white)
![Konva](https://img.shields.io/badge/Konva-2D%20Editor-0D83CD)

</div>

## نظرة عامة

بُنيان يقود العميل العادي في رحلة بناء منزله: أسئلة الاحتياجات، مخططات مقترحة قابلة للتعديل في محرر 2D، معاينة ثلاثية الأبعاد مفروشة من نفس بيانات المخطط، ثم حصر كميات وتقدير تكلفة ومتابعة ميزانية ومصروفات وتقارير PDF/Excel. واجهة عربية RTL بهوية خضراء عميقة وذهبية (`#183D32` / `#C99B52` / `#F7F5EF`).

## أبرز المزايا

- رحلة بناء موجهة من 8 مراحل مصممة للعميل غير المهندس
- محرر مخططات 2D بـ Konva ومعاينة 3D بـ Three.js من نفس البيانات، أثاث محلي دون نماذج خارجية
- محرك حسابات PHP لحصر الكميات BOQ وتقدير التكاليف
- ميزانيات ومصروفات وتقارير mPDF وExcel ورسوم Chart.js
- يعمل دون اتصال بعد الإعداد: لا CDN ولا واجهات خارجية
- مستخدمون وأدوار، وكل وظيفة مرتبطة بقاعدة البيانات ومختبرة بسيناريو كامل

## التشغيل محلياً (XAMPP)

1. انسخ المشروع إلى `htdocs/bunyan` وشغّل Apache وMySQL
2. أنشئ قاعدة بيانات `bunyan_v2` في phpMyAdmin
3. انسخ `.env.example` إلى `.env` وعدّل بيانات الاتصال
4. افتح `http://localhost/bunyan/public/` وأكمل معالج الإعداد الأول

## لقطات

| تسجيل الدخول | لوحة التحكم |
|---|---|
| ![Login](docs/screenshots/01-login.png) | ![Dashboard](docs/screenshots/02-dashboard.png) |

| محرر المخطط 2D | المعاينة 3D |
|---|---|
| ![2D](docs/screenshots/04-plan-2d.png) | ![3D](docs/screenshots/05-view-3d.png) |

<div align="center">من منتجات <b>يوسف</b> · Yousef Al-Garadi</div>
