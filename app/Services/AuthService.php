<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use InvalidArgumentException;
use PDOException;

final class AuthService
{
    private const DUMMY_HASH = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function __construct(private User $users, private ?ActivityLog $activity = null)
    {
    }

    /** @return array<string,mixed> */
    public function createFirstAdmin(string $name, string $email, string $password, string $confirmation): array
    {
        if ($this->users->countAll() > 0) {
            throw new InvalidArgumentException('تم إنشاء الحساب الأول بالفعل.');
        }
        $this->validateAccount($name, $email, $password, $confirmation);
        if (!$this->users->claimFirstAdminSlot()) {
            throw new InvalidArgumentException('تم إنشاء الحساب الأول بالفعل.');
        }
        try {
            $user = $this->createAccount($name, $email, $password, $confirmation, 'administrator');
        } catch (\Throwable $e) {
            $this->users->releaseFirstAdminSlot();
            throw $e;
        }
        $this->activity?->record((int) $user['id'], 'auth.setup_admin_created', 'user', (int) $user['id']);
        return $user;
    }

    /** @return array<string,mixed> */
    public function register(string $name, string $email, string $password, string $confirmation): array
    {
        $user = $this->createAccount($name, $email, $password, $confirmation, 'project_owner');
        $this->activity?->record((int) $user['id'], 'auth.registered', 'user', (int) $user['id']);
        return $user;
    }

    /** @return array<string,mixed> */
    private function createAccount(string $name, string $email, string $password, string $confirmation, string $role): array
    {
        $this->validateAccount($name, $email, $password, $confirmation);
        if ($this->users->emailExists($email)) {
            throw new InvalidArgumentException('هذا البريد الإلكتروني مسجل بالفعل. سجّل الدخول أو استخدم بريداً آخر.');
        }
        try {
            $id = $this->users->create($name, $email, password_hash($password, PASSWORD_DEFAULT), $role);
        } catch (PDOException) {
            throw new InvalidArgumentException('تعذر إنشاء الحساب. قد يكون البريد مسجلاً بالفعل.');
        }
        $user = $this->users->findById($id);
        if ($user === null) {
            throw new InvalidArgumentException('تعذر إنشاء الحساب.');
        }
        return $user;
    }

    /** @return array<string,mixed>|null */
    public function attempt(string $email, string $password): ?array
    {
        $user = $this->users->findByEmail($email);
        $hash = is_array($user) ? (string) $user['password_hash'] : self::DUMMY_HASH;
        $valid = password_verify($password, $hash);
        if (!$valid || !is_array($user) || (int) $user['is_active'] !== 1) {
            return null;
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->users->updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }
        $this->users->touchLogin((int) $user['id']);
        unset($user['password_hash']);
        $this->activity?->record((int) $user['id'], 'auth.login', 'user', (int) $user['id']);
        return $user;
    }

    /** @return array<string,mixed> */
    public function updateProfile(int $userId, string $name, string $email, ?string $currentPassword = null): array
    {
        $this->validateNameEmail($name, $email);
        $current = $this->users->findById($userId);
        if (is_array($current) && mb_strtolower(trim($email)) !== mb_strtolower((string) $current['email'])) {
            $hash = $this->users->passwordHashFor($userId);
            if ($currentPassword === null || $hash === null || !password_verify($currentPassword, $hash)) {
                throw new InvalidArgumentException('لتغيير البريد الإلكتروني أدخل كلمة مرورك الحالية.');
            }
        }
        if ($this->users->emailExists($email, $userId)) {
            throw new InvalidArgumentException('هذا البريد الإلكتروني مستخدم من حساب آخر.');
        }
        try {
            $this->users->updateProfile($userId, $name, $email);
        } catch (PDOException) {
            throw new InvalidArgumentException('تعذر حفظ الملف الشخصي. قد يكون البريد مستخدماً بالفعل.');
        }
        $this->activity?->record($userId, 'profile.updated', 'user', $userId);
        $user = $this->users->findById($userId);
        if ($user === null) {
            throw new InvalidArgumentException('تعذر تحميل الملف الشخصي.');
        }
        return $user;
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword, string $confirmation): void
    {
        $hash = $this->users->passwordHashFor($userId);
        if ($hash === null || !password_verify($currentPassword, $hash)) {
            throw new InvalidArgumentException('كلمة المرور الحالية غير صحيحة.');
        }
        $this->validatePassword($newPassword, $confirmation);
        if (password_verify($newPassword, $hash)) {
            throw new InvalidArgumentException('اختر كلمة مرور جديدة مختلفة عن الحالية.');
        }
        $this->users->updatePassword($userId, password_hash($newPassword, PASSWORD_DEFAULT));
        // Kill every other session; the current one refreshes its version.
        $this->users->bumpSessionVersion($userId, false);
        $this->activity?->record($userId, 'profile.password_changed', 'user', $userId);
    }

    private function validateAccount(string $name, string $email, string $password, string $confirmation): void
    {
        $this->validateNameEmail($name, $email);
        $this->validatePassword($password, $confirmation);
    }

    private function validateNameEmail(string $name, string $email): void
    {
        if (mb_strlen(trim($name)) < 2 || mb_strlen(trim($name)) > 120) {
            throw new InvalidArgumentException('أدخل اسماً صحيحاً بين حرفين و120 حرفاً.');
        }
        if (!filter_var(trim($email), FILTER_VALIDATE_EMAIL) || mb_strlen(trim($email)) > 190) {
            throw new InvalidArgumentException('أدخل بريداً إلكترونياً صحيحاً.');
        }
    }

    private function validatePassword(string $password, string $confirmation): void
    {
        if (mb_strlen($password) < 10) {
            throw new InvalidArgumentException('كلمة المرور يجب ألا تقل عن 10 أحرف.');
        }
        if (mb_strlen($password) > 128) {
            throw new InvalidArgumentException('كلمة المرور طويلة جداً (الحد الأقصى 128 حرفاً).');
        }
        if (!hash_equals($password, $confirmation)) {
            throw new InvalidArgumentException('تأكيد كلمة المرور غير مطابق.');
        }
    }
}
