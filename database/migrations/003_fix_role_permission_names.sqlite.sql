-- Repair Arabic role and permission names if an earlier migrator split UTF-8 bytes
UPDATE roles SET name = 'مدير النظام' WHERE slug = 'administrator';
UPDATE roles SET name = 'مالك مشروع' WHERE slug = 'project_owner';
UPDATE roles SET name = 'مهندس' WHERE slug = 'engineer';
UPDATE permissions SET name = 'عرض لوحة التحكم' WHERE slug = 'dashboard.view';
UPDATE permissions SET name = 'إدارة الملف الشخصي' WHERE slug = 'profile.manage';
UPDATE permissions SET name = 'عرض المستخدمين' WHERE slug = 'users.view';
UPDATE permissions SET name = 'إدارة المستخدمين' WHERE slug = 'users.manage';
UPDATE permissions SET name = 'إعادة تعيين كلمات المرور' WHERE slug = 'users.reset_password';
UPDATE permissions SET name = 'عرض المشاريع' WHERE slug = 'projects.view';
UPDATE permissions SET name = 'إنشاء المشاريع' WHERE slug = 'projects.create';
UPDATE permissions SET name = 'تعديل المشاريع' WHERE slug = 'projects.update';
UPDATE permissions SET name = 'حذف المشاريع' WHERE slug = 'projects.delete';
