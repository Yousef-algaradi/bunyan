<?php
declare(strict_types=1);

namespace App\Models;

use InvalidArgumentException;
use PDO;

/**
 * Market price catalog (migration 010): documented Sanaa prices the client
 * sees but never types. Rows are seeded from PHP (MarketPriceService) and
 * updated only through upsertPrice(), which always writes a history row so
 * no price ever changes silently. Driver-aware SQL for MySQL / SQLite.
 */
final class MarketCatalog
{
    public function __construct(private PDO $pdo)
    {
    }

    private function isMysql(): bool
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /**
     * All active items keyed by item_key, price normalized to float.
     *
     * @return array<string,array<string,mixed>>
     */
    public function allActive(): array
    {
        $rows = $this->pdo
            ->query('SELECT * FROM market_catalog_items WHERE is_active = 1 ORDER BY category, item_key')
            ->fetchAll();
        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[(string) $row['item_key']] = $this->normalize($row);
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function find(string $itemKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM market_catalog_items WHERE item_key = :item_key LIMIT 1');
        $stmt->execute(['item_key' => $itemKey]);
        $row = $stmt->fetch();
        return is_array($row) ? $this->normalize($row) : null;
    }

    /**
     * Inserts a seed row only when the key is missing; an existing (possibly
     * internet-updated) price is never overwritten by seeding.
     *
     * @param array<string,mixed> $item item_key, category, title_ar, unit_ar, price,
     *                                  currency, region, source_name, source_url, price_date, note
     * @return bool true when a row was inserted
     */
    public function insertIfMissing(array $item): bool
    {
        $key = $this->validKey((string) ($item['item_key'] ?? ''));
        if ($this->find($key) !== null) {
            return false;
        }
        $verb = $this->isMysql() ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $stmt = $this->pdo->prepare(
            $verb . ' INTO market_catalog_items
                (item_key, category, title_ar, unit_ar, price, currency, region, source_name, source_url, price_date, note, is_active)
             VALUES
                (:item_key, :category, :title_ar, :unit_ar, :price, :currency, :region, :source_name, :source_url, :price_date, :note, 1)'
        );
        $stmt->execute([
            'item_key' => $key,
            'category' => (string) ($item['category'] ?? 'materials'),
            'title_ar' => (string) ($item['title_ar'] ?? $key),
            'unit_ar' => (string) ($item['unit_ar'] ?? ''),
            'price' => $this->validPrice($item['price'] ?? null),
            'currency' => (string) ($item['currency'] ?? 'YER'),
            'region' => (string) ($item['region'] ?? 'صنعاء'),
            'source_name' => $item['source_name'] ?? null,
            'source_url' => $item['source_url'] ?? null,
            'price_date' => $item['price_date'] ?? null,
            'note' => $item['note'] ?? null,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Updates the price of an existing item and records old -> new in
     * market_price_history. Returns false (no write) when the item does not
     * exist or the price is unchanged, so history only holds real changes.
     */
    public function upsertPrice(
        string $itemKey,
        float $newPrice,
        ?string $sourceName,
        ?string $sourceUrl,
        ?string $priceDate
    ): bool {
        $key = $this->validKey($itemKey);
        $price = $this->validPrice($newPrice);
        $current = $this->find($key);
        if ($current === null) {
            return false;
        }
        $oldPrice = (float) $current['price'];
        if (abs($oldPrice - $price) < 0.005) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            'UPDATE market_catalog_items
             SET price = :price, source_name = :source_name, source_url = :source_url,
                 price_date = :price_date, updated_at = :updated_at
             WHERE item_key = :item_key'
        );
        $stmt->execute([
            'price' => $price,
            'source_name' => $sourceName,
            'source_url' => $sourceUrl,
            'price_date' => $priceDate,
            'updated_at' => date('Y-m-d H:i:s'),
            'item_key' => $key,
        ]);
        $history = $this->pdo->prepare(
            'INSERT INTO market_price_history (item_key, old_price, new_price, source_name, source_url, price_date)
             VALUES (:item_key, :old_price, :new_price, :source_name, :source_url, :price_date)'
        );
        $history->execute([
            'item_key' => $key,
            'old_price' => $oldPrice,
            'new_price' => $price,
            'source_name' => $sourceName,
            'source_url' => $sourceUrl,
            'price_date' => $priceDate,
        ]);
        return true;
    }

    /** Audit row for every internet update attempt (success / failure / quarantine). */
    public function recordRun(string $sourceKey, string $status, string $message, int $itemsUpdated): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO price_update_runs (source_key, status, message, items_updated)
             VALUES (:source_key, :status, :message, :items_updated)'
        );
        $stmt->execute([
            'source_key' => mb_substr(trim($sourceKey), 0, 80),
            'status' => mb_substr(trim($status), 0, 20),
            'message' => $message,
            'items_updated' => max(0, $itemsUpdated),
        ]);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['price'] = (float) $row['price'];
        $row['is_active'] = (int) $row['is_active'];
        return $row;
    }

    private function validKey(string $key): string
    {
        $key = trim($key);
        if (preg_match('/^[a-z][a-z0-9_]{1,79}$/', $key) !== 1) {
            throw new InvalidArgumentException('مفتاح صنف السوق غير صالح: ' . $key);
        }
        return $key;
    }

    private function validPrice(mixed $price): float
    {
        if (!is_numeric($price) || !is_finite((float) $price) || (float) $price <= 0) {
            throw new InvalidArgumentException('سعر صنف السوق يجب أن يكون رقماً موجباً.');
        }
        return round((float) $price, 2);
    }
}
