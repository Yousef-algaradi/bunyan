<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Cost aggregation for BOQ lines.
 * Line total = quantity × unit price (in the line currency).
 * Mixed currencies are NEVER summed raw: totals in the project base
 * currency use each line's stored converted_amount snapshot (manual
 * exchange rate saved with the line, phase 2 mechanism). Lines without
 * a price or without a conversion snapshot are reported as incomplete
 * and excluded from converted totals with an explicit warning count.
 */
final class CostCalculator
{
    public const CATEGORIES = [
        'materials' => 'مواد',
        'labor' => 'عمالة',
        'transport' => 'نقل',
        'extra' => 'مصاريف إضافية',
        'other' => 'أخرى',
    ];

    public static function lineTotal(float $quantity, float $unitPrice): float
    {
        AreaCalculator::nonNegative($quantity, 'الكمية');
        AreaCalculator::nonNegative($unitPrice, 'سعر الوحدة');
        return round($quantity * $unitPrice, 2);
    }

    /**
     * @param array<int,array<string,mixed>> $items BOQ rows
     * @return array{base_currency:string,complete:bool,incomplete_count:int,total_converted:float,by_category:array<string,float>,by_stage:array<string,float>,by_currency:array<string,float>,budget_planned:?float,budget_difference:?float,formula:string}
     */
    public static function summarize(array $items, string $baseCurrency, ?float $budgetPlanned = null): array
    {
        $baseCurrency = CurrencyService::assertCurrency($baseCurrency);
        $byCategory = array_fill_keys(array_keys(self::CATEGORIES), 0.0);
        $byStage = [];
        $byCurrency = [];
        $total = 0.0;
        $incomplete = 0;
        foreach ($items as $item) {
            $currency = strtoupper((string) ($item['currency'] ?? $baseCurrency));
            $lineTotal = $item['total_amount'] ?? null;
            if ($lineTotal !== null) {
                $byCurrency[$currency] = round(($byCurrency[$currency] ?? 0.0) + (float) $lineTotal, 2);
            }
            $converted = $item['converted_amount'] ?? null;
            if ($lineTotal === null || $converted === null) {
                $incomplete++;
                continue;
            }
            $total += (float) $converted;
            $category = (string) ($item['category'] ?? 'other');
            if (!isset($byCategory[$category])) {
                $category = 'other';
            }
            $byCategory[$category] = round($byCategory[$category] + (float) $converted, 2);
            $stageName = trim((string) ($item['stage_name'] ?? '')) ?: 'دون مرحلة';
            $byStage[$stageName] = round(($byStage[$stageName] ?? 0.0) + (float) $converted, 2);
        }
        $total = round($total, 2);
        return [
            'base_currency' => $baseCurrency,
            'complete' => $incomplete === 0,
            'incomplete_count' => $incomplete,
            'total_converted' => $total,
            'by_category' => $byCategory,
            'by_stage' => $byStage,
            'by_currency' => $byCurrency,
            'budget_planned' => $budgetPlanned,
            'budget_difference' => $budgetPlanned === null ? null : round($budgetPlanned - $total, 2),
            'formula' => 'إجمالي البند = الكمية × سعر الوحدة؛ الإجمالي بالعملة الأساسية = مجموع المبالغ المحولة المحفوظة مع كل بند بسعر صرفه اليدوي، دون جمع عملات مختلفة مباشرة.',
        ];
    }

    public static function assertCategory(string $category): string
    {
        if (!isset(self::CATEGORIES[$category])) {
            throw new InvalidArgumentException('تصنيف تكلفة غير صالح.');
        }
        return $category;
    }
}
