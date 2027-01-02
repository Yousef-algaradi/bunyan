<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Finance;
use InvalidArgumentException;
use PDO;

final class FinanceService
{
    public function __construct(private PDO $pdo, private Finance $finance, private CurrencyService $currency)
    {
    }

    /**
     * Parse a user-entered amount that may contain thousands separators
     * ("1,200,000", "1 200 000", Arabic-Indic digits) into a float.
     * Anything that is not a plain decimal number after removing valid
     * separators is rejected instead of being silently coerced.
     */
    public static function parseAmount(mixed $value, string $label = 'المبلغ'): float
    {
        if (is_int($value) || is_float($value)) {
            if (!is_finite((float) $value)) {
                throw new InvalidArgumentException($label . ' غير صالح.');
            }
            return (float) $value;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException($label . ' غير صالح.');
        }
        $text = trim($value);
        // Arabic-Indic digits and separators -> ASCII equivalents.
        $text = strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '٬' => ',',
        ]);
        // Separators (comma / space / NBSP / narrow NBSP) are only allowed
        // between digits of the integer part, never doubled or trailing.
        if (!preg_match('/^[+-]?(?:\d+(?:[,\x{00A0}\x{202F} ]\d+)*)?(?:\.\d+)?$/u', $text)
            || !preg_match('/\d/', $text)) {
            throw new InvalidArgumentException($label . ' غير صالح. أدخل رقماً مثل 1,200,000.');
        }
        $clean = str_replace([',', ' ', "\u{00A0}", "\u{202F}"], '', $text);
        if (!is_numeric($clean)) {
            throw new InvalidArgumentException($label . ' غير صالح.');
        }
        return (float) $clean;
    }

    /**
     * Budget distribution templates: percentage shares per standard build
     * stage (Finance::DEFAULT_STAGES). Percentages only — no market prices.
     *
     * @return array<string,array{key:string,label:string,description:string,items:list<array{stage:string,percent:float}>}>
     */
    public static function budgetTemplates(): array
    {
        $definitions = [
            'economy' => [
                'label' => 'اقتصادية',
                'description' => 'تركيز أكبر على الهيكل والأساسات مع تشطيبات بسيطة.',
                'percents' => [3, 4, 16, 24, 10, 9, 10, 24],
            ],
            'standard' => [
                'label' => 'متوسطة',
                'description' => 'توزيع متوازن بين الهيكل والخدمات والتشطيبات.',
                'percents' => [3, 5, 15, 23, 10, 9, 12, 23],
            ],
            'premium' => [
                'label' => 'مرتفعة',
                'description' => 'حصة أكبر للكهرباء والسباكة والتشطيبات عالية الجودة.',
                'percents' => [2, 4, 13, 20, 9, 8, 14, 30],
            ],
        ];
        $templates = [];
        foreach ($definitions as $key => $definition) {
            $items = [];
            foreach (Finance::DEFAULT_STAGES as $i => $stage) {
                $items[] = ['stage' => $stage, 'percent' => (float) $definition['percents'][$i]];
            }
            $templates[$key] = [
                'key' => $key,
                'label' => $definition['label'],
                'description' => $definition['description'],
                'items' => $items,
            ];
        }
        return $templates;
    }

    /**
     * Apply a budget template: create one editable budget per standard stage,
     * matched to the project's existing stages by name first, then by order.
     * The matched stage's own budget_amount is set to the same share so the
     * stage table and the budgets agree. Refuses when budgets already exist —
     * never deletes or silently replaces them.
     *
     * @return array{template:string,label:string,total:float,currency:string,budgets:list<array{id:int,stage_id:?int,stage_name:string,percent:float,amount:float}>}
     */
    public function applyBudgetTemplate(int $projectId, string $templateKey, mixed $totalAmount, string $currency, ?int $userId = null): array
    {
        $templates = self::budgetTemplates();
        if (!isset($templates[$templateKey])) {
            throw new InvalidArgumentException('قالب الميزانية غير معروف.');
        }
        $template = $templates[$templateKey];
        $total = round(self::parseAmount($totalAmount, 'إجمالي الميزانية'), 2);
        if ($total <= 0) {
            throw new InvalidArgumentException('إجمالي الميزانية يجب أن يكون أكبر من صفر.');
        }
        $currency = CurrencyService::assertCurrency($currency);

        $stmt = $this->pdo->prepare('SELECT base_currency FROM projects WHERE id = :id');
        $stmt->execute(['id' => $projectId]);
        $baseCurrency = $stmt->fetchColumn();
        if ($baseCurrency === false) {
            throw new InvalidArgumentException('المشروع غير موجود.');
        }
        $baseCurrency = (string) $baseCurrency;

        if ($this->finance->budgets($projectId) !== []) {
            throw new InvalidArgumentException('توجد ميزانيات مسجلة لهذا المشروع أصلاً، فلم يُطبق القالب حتى لا تتكرر الميزانيات. احذف الميزانيات الحالية يدوياً أولاً إن أردت البدء من قالب.');
        }

        $stages = $this->finance->stages($projectId);
        $stagesByName = [];
        foreach ($stages as $stage) {
            $stagesByName[(string) $stage['name']] = $stage;
        }

        // Shares rounded to 2 decimals; the last share absorbs the remainder
        // so the created budgets always sum exactly to the requested total.
        $amounts = [];
        $allocated = 0.0;
        $last = count($template['items']) - 1;
        foreach ($template['items'] as $i => $item) {
            $amount = $i === $last
                ? round($total - $allocated, 2)
                : round($total * $item['percent'] / 100, 2);
            $amounts[] = $amount;
            $allocated = round($allocated + $amount, 2);
        }

        // Convert up front so a missing exchange rate fails before any insert.
        $date = date('Y-m-d');
        $conversions = array_map(
            fn (float $amount): array => $this->currency->convert($amount, $currency, $baseCurrency, $date),
            $amounts
        );

        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            // Re-check inside the transaction to avoid blind duplicates.
            if ($this->finance->budgets($projectId) !== []) {
                throw new InvalidArgumentException('توجد ميزانيات مسجلة لهذا المشروع أصلاً، فلم يُطبق القالب.');
            }
            $created = [];
            foreach ($template['items'] as $i => $item) {
                $stage = $stagesByName[$item['stage']] ?? ($stages[$i] ?? null);
                $stageName = $stage !== null ? (string) $stage['name'] : $item['stage'];
                $conversion = $conversions[$i];
                $id = $this->finance->createBudget([
                    'project_id' => $projectId,
                    'name' => 'ميزانية مرحلة: ' . $stageName,
                    'amount' => $amounts[$i],
                    'currency' => $currency,
                    'exchange_rate_id' => $conversion['exchange_rate_id'],
                    'exchange_rate_snapshot' => $conversion['snapshot'],
                    'converted_amount' => $conversion['converted'],
                    'base_currency' => $baseCurrency,
                    'notes' => 'من قالب الميزانية «' . $template['label'] . '» — ' . rtrim(rtrim(number_format($item['percent'], 2, '.', ''), '0'), '.') . '% من الإجمالي، لمرحلة «' . $item['stage'] . '». قابلة للتعديل والحذف كأي ميزانية.',
                    'created_by' => $userId,
                ]);
                if ($stage !== null) {
                    $this->finance->updateStage((int) $stage['id'], [
                        'name' => (string) $stage['name'],
                        'sort_order' => (int) $stage['sort_order'],
                        'status' => (string) $stage['status'],
                        'budget_amount' => $amounts[$i],
                        'currency' => $currency,
                        'exchange_rate_id' => $conversion['exchange_rate_id'],
                        'exchange_rate_snapshot' => $conversion['snapshot'],
                        'converted_budget_amount' => $conversion['converted'],
                        'progress_percent' => (float) $stage['progress_percent'],
                        'start_date' => $stage['start_date'] ?: null,
                        'end_date' => $stage['end_date'] ?: null,
                    ]);
                }
                $created[] = [
                    'id' => $id,
                    'stage_id' => $stage !== null ? (int) $stage['id'] : null,
                    'stage_name' => $stageName,
                    'percent' => $item['percent'],
                    'amount' => $amounts[$i],
                ];
            }
            if ($own) {
                $this->pdo->commit();
            }
            return [
                'template' => $templateKey,
                'label' => $template['label'],
                'total' => $total,
                'currency' => $currency,
                'budgets' => $created,
            ];
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Effective stage status for display only; stored data is never changed.
     * 'delayed' when the end date has passed, progress is below 100 and the
     * stage is not completed; 'completed' at 100% progress; 'in_progress'
     * once any progress is recorded; otherwise the stored status.
     *
     * @param array<string,mixed> $stage row with status/progress_percent/end_date
     */
    public static function stageEffectiveStatus(array $stage, ?string $today = null): string
    {
        $stored = (string) ($stage['status'] ?? 'not_started');
        if (!isset(Finance::STAGE_STATUSES[$stored])) {
            $stored = 'not_started';
        }
        $progress = (float) ($stage['progress_percent'] ?? 0);
        $today = $today !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $today) ? $today : date('Y-m-d');
        $endDate = isset($stage['end_date']) && $stage['end_date'] !== null && $stage['end_date'] !== ''
            ? substr((string) $stage['end_date'], 0, 10)
            : null;
        if ($endDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)
            && $endDate < $today && $progress < 100 && $stored !== 'completed') {
            return 'delayed';
        }
        if ($progress >= 100) {
            return 'completed';
        }
        if ($progress > 0) {
            return 'in_progress';
        }
        return $stored;
    }

    /**
     * Planned vs actual in the project base currency.
     * Only stored converted_amount snapshots are summed, never raw mixed currencies.
     *
     * @return array{planned:float, actual:float, remaining:float, spent_percent:?float, by_currency:array<string,array{budgets:float,expenses:float}>, stage_costs:array<int,array<string,mixed>>, progress:float}
     */
    public function summary(array $project): array
    {
        $projectId = (int) $project['id'];
        $planned = 0.0;
        $byCurrency = [];
        foreach ($this->finance->budgets($projectId) as $budget) {
            $planned += (float) ($budget['converted_amount'] ?? 0);
            $byCurrency[(string) $budget['currency']]['budgets'] = ($byCurrency[(string) $budget['currency']]['budgets'] ?? 0) + (float) $budget['amount'];
            $byCurrency[(string) $budget['currency']]['expenses'] = $byCurrency[(string) $budget['currency']]['expenses'] ?? 0.0;
        }
        // Project headline budget counts as planned only when no budget rows exist,
        // to avoid double counting the same money.
        if ($planned <= 0 && (float) ($project['budget_amount'] ?? 0) > 0) {
            $planned = (float) $project['budget_amount'];
        }
        $actual = 0.0;
        foreach ($this->finance->expenses($projectId) as $expense) {
            $actual += (float) ($expense['converted_amount'] ?? 0);
            $byCurrency[(string) $expense['currency']]['expenses'] = ($byCurrency[(string) $expense['currency']]['expenses'] ?? 0) + (float) $expense['amount'];
            $byCurrency[(string) $expense['currency']]['budgets'] = $byCurrency[(string) $expense['currency']]['budgets'] ?? 0.0;
        }
        $stages = $this->finance->stages($projectId);
        $progress = 0.0;
        if ($stages !== []) {
            $progress = round(array_sum(array_map(static fn (array $s): float => (float) $s['progress_percent'], $stages)) / count($stages), 2);
        }
        return [
            'planned' => round($planned, 2),
            'actual' => round($actual, 2),
            'remaining' => round($planned - $actual, 2),
            'spent_percent' => $planned > 0 ? round($actual / $planned * 100, 2) : null,
            'by_currency' => $byCurrency,
            'stage_costs' => $stages,
            'progress' => $progress,
        ];
    }

    /** Create a purchase and its linked expense atomically. Returns purchase id. */
    public function createPurchaseWithExpense(array $project, array $input, int $userId): int
    {
        $quantity = self::parseAmount($input['quantity'] ?? 0, 'الكمية');
        $unitPrice = self::parseAmount($input['unit_price'] ?? 0, 'سعر الوحدة');
        if ($quantity <= 0 || $unitPrice < 0) {
            throw new InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر وسعر الوحدة لا يكون سالباً.');
        }
        $total = round($quantity * $unitPrice, 2);
        if ($total <= 0) {
            throw new InvalidArgumentException('إجمالي الشراء يجب أن يكون أكبر من صفر.');
        }
        $currency = CurrencyService::assertCurrency((string) $input['currency']);
        $date = CurrencyService::assertDate((string) $input['purchase_date'], 'تاريخ الشراء');
        $budgetId = !empty($input['budget_id']) ? (int) $input['budget_id'] : null;
        if ($budgetId !== null && $this->finance->budgetProjectId($budgetId) !== (int) $project['id']) {
            throw new InvalidArgumentException('الميزانية المختارة لا تخص هذا المشروع.');
        }
        $conversion = $this->currency->convert($total, $currency, (string) $project['base_currency'], $date);

        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $purchaseId = $this->finance->createPurchase([
                'project_id' => (int) $project['id'],
                'stage_id' => $input['stage_id'] ?: null,
                'supplier_id' => $input['supplier_id'] ?: null,
                'material_id' => $input['material_id'] ?: null,
                'title' => trim((string) $input['title']),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_amount' => $total,
                'currency' => $currency,
                'purchase_date' => $date,
                'exchange_rate_id' => $conversion['exchange_rate_id'],
                'exchange_rate_snapshot' => $conversion['snapshot'],
                'converted_amount' => $conversion['converted'],
                'base_currency' => (string) $project['base_currency'],
                'notes' => ($input['notes'] ?? '') ?: null,
                'created_by' => $userId,
            ]);
            $this->finance->createExpense([
                'project_id' => (int) $project['id'],
                'stage_id' => $input['stage_id'] ?: null,
                'budget_id' => $budgetId,
                'purchase_id' => $purchaseId,
                'title' => 'شراء: ' . trim((string) $input['title']),
                'category' => 'مشتريات',
                'amount' => $total,
                'currency' => $currency,
                'expense_date' => $date,
                'exchange_rate_id' => $conversion['exchange_rate_id'],
                'exchange_rate_snapshot' => $conversion['snapshot'],
                'converted_amount' => $conversion['converted'],
                'base_currency' => (string) $project['base_currency'],
                'notes' => ($input['notes'] ?? '') ?: null,
                'created_by' => $userId,
            ]);
            if ($own) {
                $this->pdo->commit();
            }
            return $purchaseId;
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
