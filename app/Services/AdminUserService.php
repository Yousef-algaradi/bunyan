<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use InvalidArgumentException;

final class AdminUserService
{
    public function __construct(private User $users, private ?ActivityLog $activity = null)
    {
    }

    public function resetPassword(int $adminId, int $targetUserId, string $newPassword, string $confirmation, ?string $adminCurrentPassword = null): void
    {
        // Step-up: a hijacked admin session alone must not reset passwords.
        $adminHash = $this->users->passwordHashFor($adminId);
        if ($adminCurrentPassword === null || $adminHash === null || !password_verify($adminCurrentPassword, $adminHash)) {
            throw new InvalidArgumentException('أدخل كلمة مرورك الحالية كمدير لتأكيد إعادة التعيين.');
        }
        $target = $this->target($targetUserId);
        if (mb_strlen($newPassword) < 10) {
            throw new InvalidArgumentException('كلمة المرور الجديدة يجب ألا تقل عن 10 أحرف.');
        }
        if (mb_strlen($newPassword) > 128) {
            throw new InvalidArgumentException('كلمة المرور طويلة جداً (الحد الأقصى 128 حرفاً).');
        }
        if (!hash_equals($newPassword, $confirmation)) {
            throw new InvalidArgumentException('تأكيد كلمة المرور غير مطابق.');
        }
        $this->users->updatePassword($targetUserId, password_hash($newPassword, PASSWORD_DEFAULT));
        // Invalidate the target's sessions and force a change at next login,
        // since the administrator knows this temporary password.
        $this->users->bumpSessionVersion($targetUserId, true);
        $this->activity?->record($adminId, 'admin.password_reset', 'user', $targetUserId, [
            'target_email' => (string) $target['email'],
        ]);
    }

    public function changeRole(int $adminId, int $targetUserId, string $roleSlug): void
    {
        $target = $this->target($targetUserId);
        $roleSlug = User::normalizeRole($roleSlug);
        if (!array_key_exists($roleSlug, User::LEGACY_ROLE)) {
            throw new InvalidArgumentException('الدور المحدد غير صالح.');
        }
        $currentRole = User::normalizeRole((string) ($target['role_slug'] ?? $target['role']));
        if ($currentRole === $roleSlug) {
            return;
        }
        if ($currentRole === 'administrator' && (int) $target['is_active'] === 1 && $this->users->countActiveAdministrators() <= 1) {
            throw new InvalidArgumentException('لا يمكن تغيير دور آخر مدير نشط في النظام.');
        }
        $this->users->assignRole($targetUserId, $roleSlug);
        $this->activity?->record($adminId, 'admin.role_changed', 'user', $targetUserId, [
            'from' => $currentRole,
            'to' => $roleSlug,
            'target_email' => (string) $target['email'],
        ]);
    }

    public function setActive(int $adminId, int $targetUserId, bool $active): void
    {
        $target = $this->target($targetUserId);
        if (!$active && $adminId === $targetUserId) {
            throw new InvalidArgumentException('لا يمكنك تعطيل حسابك الحالي.');
        }
        $currentRole = User::normalizeRole((string) ($target['role_slug'] ?? $target['role']));
        if (!$active && $currentRole === 'administrator' && (int) $target['is_active'] === 1 && $this->users->countActiveAdministrators() <= 1) {
            throw new InvalidArgumentException('لا يمكن تعطيل آخر مدير نشط في النظام.');
        }
        $this->users->setActive($targetUserId, $active);
        $this->activity?->record($adminId, $active ? 'admin.user_activated' : 'admin.user_deactivated', 'user', $targetUserId, [
            'target_email' => (string) $target['email'],
        ]);
    }

    /** @return array<string,mixed> */
    private function target(int $targetUserId): array
    {
        $target = $this->users->findById($targetUserId);
        if ($target === null) {
            throw new InvalidArgumentException('المستخدم غير موجود.');
        }
        return $target;
    }
}
