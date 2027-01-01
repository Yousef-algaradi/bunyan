<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class ActivityLog
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string,mixed> $metadata */
    public function record(?int $userId, string $action, ?string $subjectType = null, ?int $subjectId = null, array $metadata = []): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO activity_logs (user_id, action, subject_type, subject_id, metadata, ip_address, user_agent)
                 VALUES (:user_id, :action, :subject_type, :subject_id, :metadata, :ip_address, :user_agent)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'action' => $action,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'ip_address' => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\PDOException) {
            // Activity logging must never break the main operation (e.g. before migration 002).
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function recent(int $limit = 8, ?int $userId = null): array
    {
        $sql = 'SELECT a.id, a.action, a.subject_type, a.subject_id, a.metadata, a.created_at, u.name AS user_name
                FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id';
        $params = [];
        if ($userId !== null) {
            $sql .= ' WHERE a.user_id = :user_id';
            $params['user_id'] = $userId;
        }
        $sql .= ' ORDER BY a.id DESC LIMIT ' . max(1, min(50, $limit));
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /** Arabic labels for known actions (phase 5 activity page). */
    public const LABELS = [
        'auth.login' => 'تسجيل دخول',
        'auth.logout' => 'تسجيل خروج',
        'auth.registered' => 'إنشاء حساب',
        'auth.setup_admin_created' => 'إنشاء حساب المدير الأول',
        'profile.updated' => 'تعديل الملف الشخصي',
        'profile.password_changed' => 'تغيير كلمة المرور',
        'admin.password_reset' => 'إعادة تعيين كلمة مرور',
        'admin.role_changed' => 'تغيير دور مستخدم',
        'admin.user_activated' => 'تفعيل مستخدم',
        'admin.user_deactivated' => 'تعطيل مستخدم',
        'project.created' => 'إنشاء مشروع',
        'project.updated' => 'تعديل مشروع',
        'project.archived' => 'أرشفة مشروع',
        'project.deleted' => 'حذف مشروع',
        'building.created' => 'إضافة مبنى',
        'building.updated' => 'تعديل مبنى',
        'building.deleted' => 'حذف مبنى',
        'floor.created' => 'إضافة طابق',
        'floor.updated' => 'تعديل طابق',
        'floor.deleted' => 'حذف طابق',
        'room.created' => 'إضافة غرفة',
        'room.updated' => 'تعديل غرفة',
        'room.deleted' => 'حذف غرفة',
        'material_category.created' => 'إضافة تصنيف مواد',
        'material_category.updated' => 'تعديل تصنيف مواد',
        'material_category.deleted' => 'حذف تصنيف مواد',
        'supplier.created' => 'إضافة مورد',
        'supplier.updated' => 'تعديل مورد',
        'supplier.deleted' => 'حذف مورد',
        'material.created' => 'إضافة مادة',
        'material.updated' => 'تعديل مادة',
        'material.deleted' => 'حذف مادة',
        'material_price.created' => 'تحديث سعر مادة',
        'exchange_rate.created' => 'إدخال سعر صرف',
        'budget.created' => 'إضافة ميزانية',
        'budget.deleted' => 'حذف ميزانية',
        'expense.created' => 'تسجيل مصروف',
        'expense.deleted' => 'حذف مصروف',
        'purchase.created' => 'تسجيل عملية شراء',
        'purchase.deleted' => 'حذف عملية شراء',
        'project_stage.created' => 'إضافة مرحلة بناء',
        'project_stage.updated' => 'تعديل مرحلة بناء',
        'project_stage.deleted' => 'حذف مرحلة بناء',
        'plan.created' => 'إنشاء مخطط 2D',
        'plan.saved' => 'حفظ مخطط 2D',
        'plan.restored' => 'استعادة إصدار مخطط',
        'calculation.run' => 'تشغيل حساب كميات',
        'boq.generated' => 'توليد جدول كميات BOQ',
        'boq.created' => 'إضافة بند BOQ',
        'boq.updated' => 'تعديل بند BOQ',
        'boq.deleted' => 'حذف بند BOQ',
        'report.pdf' => 'إنشاء تقرير PDF',
        'report.excel' => 'تصدير تقرير Excel',
        'document.uploaded' => 'رفع مستند',
        'document.downloaded' => 'تنزيل مستند',
        'document.deleted' => 'حذف مستند',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    /**
     * Paged activity list for the admin page, optionally filtered by action
     * prefix (e.g. "project.") or exact action.
     *
     * @return array{rows:array<int,array<string,mixed>>,total:int}
     */
    public function listPaged(int $limit = 50, int $offset = 0, string $actionFilter = ''): array
    {
        $where = '';
        $params = [];
        if ($actionFilter !== '') {
            if (str_ends_with($actionFilter, '.')) {
                $where = ' WHERE a.action LIKE :action';
                $params['action'] = $actionFilter . '%';
            } else {
                $where = ' WHERE a.action = :action';
                $params['action'] = $actionFilter;
            }
        }
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM activity_logs a' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.action, a.subject_type, a.subject_id, a.metadata, a.ip_address, a.created_at, u.name AS user_name, u.email AS user_email
             FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id'
            . $where . " ORDER BY a.id DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $stmt->execute($params);
        return ['rows' => $stmt->fetchAll() ?: [], 'total' => $total];
    }

    public function countForAction(string $action, ?int $userId = null): int
    {
        $sql = 'SELECT COUNT(*) FROM activity_logs WHERE action = :action';
        $params = ['action' => $action];
        if ($userId !== null) {
            $sql .= ' AND user_id = :user_id';
            $params['user_id'] = $userId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}
