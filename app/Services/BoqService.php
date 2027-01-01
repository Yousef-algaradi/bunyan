<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Boq;
use InvalidArgumentException;
use PDO;

/**
 * BOQ generation and manual item management.
 * Generated lines come from a calculation run and are priced from registered
 * material prices when the user selected a material; without a price the
 * line stays explicitly incomplete (quantity known, price missing) instead
 * of inventing a price. Currency conversion uses the manual exchange-rate
 * snapshot mechanism from phase 2; a missing rate leaves converted_amount
 * null with a warning, never a fabricated rate.
 * Regeneration replaces only generated unmodified lines for the same plan;
 * manual and manually-modified lines are preserved and marked as such.
 */
final class BoqService
{
    public function __construct(
        private PDO $pdo,
        private Boq $boq,
        private CurrencyService $currency
    ) {
    }

    /**
     * Prices one line. Returns total/conversion fields plus a warning when
     * price or exchange rate is missing.
     *
     * @return array{total_amount:?float,exchange_rate_id:?int,exchange_rate_snapshot:?float,converted_amount:?float,warning:?string}
     */
    public function priceLine(array $project, ?float $quantity, ?float $unitPrice, string $currency, ?string $date = null): array
    {
        $currency = CurrencyService::assertCurrency($currency);
        if ($quantity === null || $unitPrice === null) {
            return ['total_amount' => null, 'exchange_rate_id' => null, 'exchange_rate_snapshot' => null,
                'converted_amount' => null, 'warning' => 'سعر الوحدة أو الكمية ناقص؛ البند غير مكتمل ولا يدخل في الإجمالي.'];
        }
        $total = CostCalculator::lineTotal($quantity, $unitPrice);
        try {
            $conversion = $this->currency->convert($total, $currency, (string) $project['base_currency'], $date ?? date('Y-m-d'));
        } catch (MissingExchangeRateException $e) {
            return ['total_amount' => $total, 'exchange_rate_id' => null, 'exchange_rate_snapshot' => null,
                'converted_amount' => null, 'warning' => $e->getMessage()];
        }
        return ['total_amount' => $total, 'exchange_rate_id' => $conversion['exchange_rate_id'],
            'exchange_rate_snapshot' => $conversion['snapshot'], 'converted_amount' => $conversion['converted'], 'warning' => null];
    }

    /**
     * Generates BOQ lines from calculation results.
     *
     * @param array<string,mixed> $project
     * @param array<string,mixed>|null $plan
     * @param array<string,mixed> $results PlanCalculationService output
     * @return array{created:int,warnings:string[]}
     */
    public function generate(array $project, ?array $plan, int $runId, array $results, int $userId): array
    {
        $assumptions = $results['assumptions'];
        $lines = [];
        $warnings = [];

        $blocks = $results['blocks'];
        if ($blocks['complete'] && (int) $blocks['count'] > 0) {
            $lines[] = $this->line($project, $plan, $runId, [
                'name' => 'بلوك جدران',
                'description' => 'عدد البلوك التقديري من مساحة الجدران الصافية بعد خصم الفتحات',
                'unit' => 'حبة',
                'quantity' => (float) $blocks['count'],
                'material_id' => $assumptions['block']['material_id'],
                'stage_id' => $assumptions['block']['stage_id'],
                'calculation_method' => $blocks['formula'],
                'assumptions' => $blocks['assumptions']
                    . ' أبعاد البلوك: ' . $assumptions['block']['length'] . '×' . $assumptions['block']['height']
                    . ' م، الفاصل: ' . $assumptions['block']['joint'] . ' م، الهدر: ' . $assumptions['block']['waste_percent'] . '%.',
            ], $userId, $warnings);
        } elseif (!$blocks['complete']) {
            $warnings[] = 'لم يُولّد بند البلوك لأن مدخلاته ناقصة: ' . implode('، ', $blocks['missing']) . '.';
        }

        $concrete = $results['concrete'];
        if ($concrete['complete'] && (float) $concrete['total_volume'] > 0) {
            $names = implode('، ', array_map(static fn (array $e): string => $e['name'], $concrete['elements']));
            $lines[] = $this->line($project, $plan, $runId, [
                'name' => 'خرسانة عناصر مدخلة الأبعاد',
                'description' => 'حجم تقديري للعناصر: ' . $names,
                'unit' => 'م³',
                'quantity' => (float) $concrete['total_volume'],
                'material_id' => $assumptions['concrete']['material_id'],
                'stage_id' => $assumptions['concrete']['stage_id'],
                'calculation_method' => $concrete['formula'],
                'assumptions' => $concrete['assumptions'] . ' الهدر: ' . $concrete['waste_percent'] . '%.',
            ], $userId, $warnings);
        } elseif (!$concrete['complete'] && $assumptions['concrete']['elements'] !== []) {
            $warnings[] = 'لم يُولّد بند الخرسانة لأن مدخلاته ناقصة: ' . implode('، ', $concrete['missing']) . '.';
        }

        foreach ($results['materials'] as $material) {
            if (!$material['complete']) {
                $warnings[] = 'لم يُولّد بند «' . $material['name'] . '» لأن مدخلاته ناقصة: ' . implode('، ', $material['missing']) . '.';
                continue;
            }
            $lines[] = $this->line($project, $plan, $runId, [
                'name' => $material['name'],
                'description' => 'كمية تقديرية من ' . $material['basis_label'],
                'unit' => $material['unit'],
                'quantity' => (float) $material['quantity'],
                'material_id' => $material['material_id'],
                'stage_id' => $material['stage_id'],
                'calculation_method' => $material['formula'],
                'assumptions' => 'الأساس: ' . $material['basis_label'] . ' = ' . $material['base_quantity']
                    . '، معامل الاستهلاك المدخل من المستخدم: ' . $material['coefficient']
                    . '، الهدر: ' . $material['waste_percent'] . '%.'
                    . ($material['notes'] !== '' ? ' ملاحظة المستخدم: ' . $material['notes'] : ''),
            ], $userId, $warnings);
        }

        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->boq->deleteGeneratedUnmodified((int) $project['id'], $plan !== null ? (int) $plan['id'] : null);
            foreach ($lines as $i => $line) {
                $line['sort_order'] = $i + 1;
                $this->boq->createItem($line);
            }
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['created' => count($lines), 'warnings' => $warnings];
    }

    /**
     * Creates or updates a manual/documented BOQ item from form input.
     *
     * @param array<string,mixed> $project
     * @param array<string,mixed> $input
     */
    public function saveManual(array $project, array $input, int $userId, ?array $existing = null): int
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 190) {
            throw new InvalidArgumentException('اسم بند BOQ مطلوب (190 حرفاً كحد أقصى).');
        }
        $quantity = self::numOrNull($input['quantity'] ?? null, 'الكمية');
        $unitPrice = self::numOrNull($input['unit_price'] ?? null, 'سعر الوحدة');
        if ($quantity !== null) {
            AreaCalculator::nonNegative($quantity, 'الكمية');
        }
        if ($unitPrice !== null) {
            AreaCalculator::nonNegative($unitPrice, 'سعر الوحدة');
        }
        $currency = CurrencyService::assertCurrency((string) ($input['currency'] ?? $project['base_currency']));
        $stageId = self::idOrNull($input['stage_id'] ?? null);
        $this->assertStageInProject((int) $project['id'], $stageId);
        $materialId = self::idOrNull($input['material_id'] ?? null);
        $priced = $this->priceLine($project, $quantity, $unitPrice, $currency);
        $data = [
            'stage_id' => $stageId,
            'material_id' => $materialId,
            'category' => CostCalculator::assertCategory((string) ($input['category'] ?? 'materials')),
            'name' => $name,
            'description' => mb_substr(trim((string) ($input['description'] ?? '')), 0, 500) ?: null,
            'unit' => mb_substr(trim((string) ($input['unit'] ?? '')), 0, 40),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'currency' => $currency,
            'total_amount' => $priced['total_amount'],
            'exchange_rate_id' => $priced['exchange_rate_id'],
            'exchange_rate_snapshot' => $priced['exchange_rate_snapshot'],
            'converted_amount' => $priced['converted_amount'],
            'base_currency' => (string) $project['base_currency'],
            'calculation_method' => mb_substr(trim((string) ($input['calculation_method'] ?? 'إدخال يدوي موثق')), 0, 500) ?: null,
            'assumptions' => mb_substr(trim((string) ($input['assumptions'] ?? '')), 0, 1000) ?: null,
            // Editing a generated line marks it modified so regeneration preserves it.
            'is_modified' => $existing !== null && ($existing['source'] ?? '') === 'generated' ? 1 : (int) ($existing['is_modified'] ?? 0),
        ];
        if ($existing !== null) {
            $this->boq->updateItem((int) $existing['id'], $data);
            return (int) $existing['id'];
        }
        return $this->boq->createItem(array_merge($data, [
            'project_id' => (int) $project['id'],
            'plan_id' => self::idOrNull($input['plan_id'] ?? null),
            'calculation_run_id' => null,
            'source' => 'manual',
            'sort_order' => 1000,
            'created_by' => $userId,
        ]));
    }

    /**
     * Builds one generated line row, pricing it from the selected material's
     * latest registered price when available.
     *
     * @param array<string,mixed> $spec
     * @param string[] $warnings
     * @return array<string,mixed>
     */
    private function line(array $project, ?array $plan, int $runId, array $spec, int $userId, array &$warnings): array
    {
        $materialId = $spec['material_id'] ?? null;
        $stageId = $spec['stage_id'] ?? null;
        $this->assertStageInProject((int) $project['id'], $stageId);
        $unitPrice = null;
        $currency = (string) $project['base_currency'];
        $priceNote = 'لم تُربط مادة مسعّرة؛ أدخل سعر الوحدة يدوياً أو اربط مادة لها سعر مسجل.';
        if ($materialId !== null) {
            $price = $this->latestPrice((int) $materialId);
            if ($price !== null) {
                $unitPrice = (float) $price['price'];
                $currency = (string) $price['currency'];
                $priceNote = 'السعر من مادة «' . $price['material_name'] . '» المسجل بتاريخ ' . $price['price_date'] . '.';
            } else {
                $priceNote = 'المادة المرتبطة لا سعر مسجلاً لها بعد؛ سجّل سعرها في المواد والأسعار أو أدخل سعر الوحدة يدوياً.';
            }
        }
        $priced = $this->priceLine($project, (float) $spec['quantity'], $unitPrice, $currency);
        if ($priced['warning'] !== null) {
            $warnings[] = 'بند «' . $spec['name'] . '»: ' . $priced['warning'];
        }
        return [
            'project_id' => (int) $project['id'],
            'plan_id' => $plan !== null ? (int) $plan['id'] : null,
            'calculation_run_id' => $runId,
            'stage_id' => $stageId,
            'material_id' => $materialId,
            'category' => 'materials',
            'name' => $spec['name'],
            'description' => $spec['description'],
            'unit' => $spec['unit'],
            'quantity' => $spec['quantity'],
            'unit_price' => $unitPrice,
            'currency' => $currency,
            'total_amount' => $priced['total_amount'],
            'exchange_rate_id' => $priced['exchange_rate_id'],
            'exchange_rate_snapshot' => $priced['exchange_rate_snapshot'],
            'converted_amount' => $priced['converted_amount'],
            'base_currency' => (string) $project['base_currency'],
            'calculation_method' => $spec['calculation_method'],
            'assumptions' => $spec['assumptions'] . ' ' . $priceNote,
            'source' => 'generated',
            'is_modified' => 0,
            'sort_order' => 0,
            'created_by' => $userId,
        ];
    }

    /** @return array<string,mixed>|null */
    private function latestPrice(int $materialId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT mp.price, mp.currency, mp.price_date, m.name AS material_name
             FROM material_prices mp JOIN materials m ON m.id = mp.material_id
             WHERE mp.material_id = :id ORDER BY mp.price_date DESC, mp.id DESC LIMIT 1'
        );
        $stmt->execute(['id' => $materialId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private function assertStageInProject(int $projectId, ?int $stageId): void
    {
        if ($stageId === null) {
            return;
        }
        $stmt = $this->pdo->prepare('SELECT project_id FROM project_stages WHERE id = :id');
        $stmt->execute(['id' => $stageId]);
        if ((int) $stmt->fetchColumn() !== $projectId) {
            throw new InvalidArgumentException('مرحلة البناء المختارة لا تنتمي إلى هذا المشروع.');
        }
    }

    private static function numOrNull(mixed $value, string $label): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . ' يجب أن تكون رقماً.');
        }
        return (float) $value;
    }

    private static function idOrNull(mixed $value): ?int
    {
        $id = (int) ($value ?? 0);
        return $id > 0 ? $id : null;
    }
}
