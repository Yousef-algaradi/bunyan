<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Finance;
use App\Models\Project;
use InvalidArgumentException;
use PDO;

final class ProjectService
{
    public function __construct(private PDO $pdo, private Project $projects, private Finance $finance)
    {
    }

    /**
     * Validate raw form input into a storable project row.
     * Land area is derived from length x width when both sides are given.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function validate(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 190) {
            throw new InvalidArgumentException('اسم المشروع مطلوب وبحد أقصى 190 حرفاً.');
        }
        $status = (string) ($input['status'] ?? 'draft');
        if (!isset(Project::STATUSES[$status])) {
            throw new InvalidArgumentException('حالة مشروع غير صالحة.');
        }
        $currency = CurrencyService::assertCurrency((string) ($input['base_currency'] ?? 'YER'));
        $floors = filter_var($input['floors_count'] ?? 1, FILTER_VALIDATE_INT);
        if ($floors === false || $floors < 1 || $floors > 200) {
            throw new InvalidArgumentException('عدد الطوابق يجب أن يكون بين 1 و200.');
        }
        $landLength = self::optionalPositive($input['land_length'] ?? null, 'طول الأرض');
        $landWidth = self::optionalPositive($input['land_width'] ?? null, 'عرض الأرض');
        $landArea = self::optionalPositive($input['land_area'] ?? null, 'مساحة الأرض');
        $derived = AreaService::landAreaFromSides($landLength, $landWidth);
        if ($derived !== null) {
            $landArea = $derived;
        }
        $start = self::optionalDate($input['start_date'] ?? null, 'تاريخ البداية');
        $end = self::optionalDate($input['expected_end_date'] ?? null, 'تاريخ النهاية المتوقع');
        if ($start !== null && $end !== null && $end < $start) {
            throw new InvalidArgumentException('تاريخ النهاية المتوقع لا يمكن أن يسبق تاريخ البداية.');
        }
        $budget = (float) ($input['budget_amount'] ?? 0);
        if (!is_finite($budget) || $budget < 0) {
            throw new InvalidArgumentException('الميزانية لا يمكن أن تكون سالبة.');
        }
        $engineerId = filter_var($input['assigned_engineer_id'] ?? null, FILTER_VALIDATE_INT);
        $engineerId = $engineerId !== false && $engineerId > 0 ? $engineerId : null;
        if ($engineerId !== null) {
            // Only an active engineer may be assigned; otherwise any account
            // id could be granted access to this project.
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(DISTINCT u.id) FROM users u
                 LEFT JOIN user_roles ur ON ur.user_id = u.id
                 LEFT JOIN roles r ON r.id = ur.role_id
                 WHERE u.id = :id AND u.is_active = 1
                   AND (r.slug = 'engineer' OR (r.slug IS NULL AND u.role = 'engineer'))"
            );
            $stmt->execute(['id' => $engineerId]);
            if ((int) $stmt->fetchColumn() === 0) {
                throw new InvalidArgumentException('المهندس المُسند غير صالح أو غير نشط.');
            }
        }
        return [
            'assigned_engineer_id' => $engineerId,
            'name' => $name,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'location' => trim((string) ($input['location'] ?? '')) ?: null,
            'land_area' => $landArea,
            'land_length' => $landLength,
            'land_width' => $landWidth,
            'floors_count' => $floors,
            'building_area' => self::optionalPositive($input['building_area'] ?? null, 'مساحة البناء'),
            'start_date' => $start,
            'expected_end_date' => $end,
            'status' => $status,
            'budget_amount' => round($budget, 2),
            'base_currency' => $currency,
        ];
    }

    /** Create project plus default construction stages in one transaction. */
    public function create(array $user, array $input): int
    {
        $data = $this->validate($input);
        $data['user_id'] = (int) $user['id'];
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $id = $this->projects->create($data);
            $this->finance->createDefaultStages($id, (string) $data['base_currency']);
            if ($own) {
                $this->pdo->commit();
            }
            return $id;
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(array $project, array $input): void
    {
        $data = $this->validate($input);
        if ((string) $data['base_currency'] !== (string) $project['base_currency'] && $this->projects->hasFinanceRecords((int) $project['id'])) {
            throw new InvalidArgumentException('لا يمكن تغيير العملة الأساسية بعد تسجيل ميزانيات أو مصروفات أو مشتريات، حتى لا تتغير النتائج التاريخية المحولة.');
        }
        $this->projects->update((int) $project['id'], $data);
    }

    /**
     * Hard delete is allowed only when no buildings/budgets/expenses/purchases exist.
     * Default stages alone are removed with the project. Otherwise archive instead.
     */
    public function delete(array $project, bool $confirmed): void
    {
        if (!$confirmed) {
            throw new InvalidArgumentException('يجب تأكيد الحذف صراحة.');
        }
        $counts = $this->projects->relatedCounts((int) $project['id']);
        $blocking = array_filter($counts, static fn (int $c): bool => $c > 0);
        if ($blocking !== []) {
            $labels = ['buildings' => 'مبانٍ', 'budgets' => 'ميزانيات', 'expenses' => 'مصروفات', 'purchases' => 'مشتريات'];
            $parts = [];
            foreach ($blocking as $key => $count) {
                $parts[] = $labels[$key] . ' (' . $count . ')';
            }
            throw new InvalidArgumentException('لا يمكن حذف مشروع له بيانات مرتبطة: ' . implode('، ', $parts) . '. استخدم الأرشفة بدلاً من الحذف.');
        }
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->prepare('DELETE FROM project_stages WHERE project_id = :id')->execute(['id' => (int) $project['id']]);
            $this->projects->delete((int) $project['id']);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function optionalPositive(mixed $value, string $label): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . ' يجب أن يكون رقماً.');
        }
        $number = (float) $value;
        if (!is_finite($number) || $number <= 0) {
            throw new InvalidArgumentException($label . ' يجب أن يكون أكبر من صفر.');
        }
        return round($number, 2);
    }

    private static function optionalDate(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return CurrencyService::assertDate((string) $value, $label);
    }
}
