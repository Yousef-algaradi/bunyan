<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;

final class MissingExchangeRateException extends InvalidArgumentException
{
}

final class CurrencyService
{
    public const CURRENCIES = ['YER' => 'ريال يمني', 'SAR' => 'ريال سعودي', 'USD' => 'دولار أمريكي'];

    public function __construct(private PDO $pdo)
    {
    }

    public static function assertCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        if (!isset(self::CURRENCIES[$currency])) {
            throw new InvalidArgumentException('عملة غير مدعومة. العملات المتاحة: YER وSAR وUSD.');
        }
        return $currency;
    }

    /**
     * Convert using a manually entered rate effective on or before $date.
     * Direct rate means: 1 unit of $from = rate units of $to.
     * If only the inverse pair exists, its reciprocal is used.
     * The returned snapshot is the exact multiplier applied, so callers can
     * store it with the transaction and later rate changes never rewrite history.
     *
     * @return array{converted:float, snapshot:float, exchange_rate_id:?int, source:string}
     */
    public function convert(float $amount, string $from, string $to, string $date): array
    {
        $from = self::assertCurrency($from);
        $to = self::assertCurrency($to);
        if ($amount < 0) {
            throw new InvalidArgumentException('المبلغ لا يمكن أن يكون سالباً.');
        }
        if ($from === $to) {
            return ['converted' => round($amount, 2), 'snapshot' => 1.0, 'exchange_rate_id' => null, 'source' => 'same_currency'];
        }
        $direct = $this->findRate($from, $to, $date);
        if ($direct !== null) {
            $snapshot = (float) $direct['rate'];
            return ['converted' => round($amount * $snapshot, 2), 'snapshot' => $snapshot, 'exchange_rate_id' => (int) $direct['id'], 'source' => 'direct'];
        }
        $inverse = $this->findRate($to, $from, $date);
        if ($inverse !== null && (float) $inverse['rate'] > 0) {
            $snapshot = 1.0 / (float) $inverse['rate'];
            return ['converted' => round($amount * $snapshot, 2), 'snapshot' => $snapshot, 'exchange_rate_id' => (int) $inverse['id'], 'source' => 'inverse'];
        }
        throw new MissingExchangeRateException(
            "لا يوجد سعر صرف مسجل من {$from} إلى {$to} بتاريخ {$date} أو قبله. أدخل سعر الصرف يدوياً أولاً، ولن يتم اختراع سعر."
        );
    }

    /** @return array<string,mixed>|null */
    public function findRate(string $from, string $to, string $date): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM exchange_rates WHERE from_currency = :from_currency AND to_currency = :to_currency AND effective_date <= :effective_date ORDER BY effective_date DESC, id DESC LIMIT 1'
        );
        $stmt->execute(['from_currency' => $from, 'to_currency' => $to, 'effective_date' => $date]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function createRate(string $from, string $to, float $rate, string $effectiveDate, ?string $notes, ?int $userId): int
    {
        $from = self::assertCurrency($from);
        $to = self::assertCurrency($to);
        if ($from === $to) {
            throw new InvalidArgumentException('عملة المصدر والهدف يجب أن تختلفا.');
        }
        if ($rate <= 0) {
            throw new InvalidArgumentException('سعر الصرف يجب أن يكون أكبر من صفر.');
        }
        self::assertDate($effectiveDate, 'تاريخ سريان سعر الصرف');
        $stmt = $this->pdo->prepare(
            'INSERT INTO exchange_rates (from_currency, to_currency, rate, effective_date, notes, created_by) VALUES (:from_currency, :to_currency, :rate, :effective_date, :notes, :created_by)'
        );
        $stmt->execute([
            'from_currency' => $from, 'to_currency' => $to, 'rate' => $rate,
            'effective_date' => $effectiveDate, 'notes' => $notes ?: null, 'created_by' => $userId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function listRates(): array
    {
        return $this->pdo->query('SELECT * FROM exchange_rates ORDER BY effective_date DESC, id DESC')->fetchAll() ?: [];
    }

    public static function assertDate(string $date, string $label = 'التاريخ'): string
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($dt === false || $dt->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException($label . ' غير صالح. استخدم صيغة YYYY-MM-DD.');
        }
        return $date;
    }
}
