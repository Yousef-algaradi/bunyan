<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Material
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function categories(): array
    {
        return $this->pdo->query('SELECT * FROM material_categories ORDER BY name')->fetchAll() ?: [];
    }

    public function createCategory(string $name, ?string $description): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO material_categories (name, description) VALUES (:n, :d)');
        $stmt->execute(['n' => trim($name), 'd' => $description ?: null]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateCategory(int $id, string $name, ?string $description): void
    {
        $this->pdo->prepare('UPDATE material_categories SET name = :n, description = :d WHERE id = :id')
            ->execute(['n' => trim($name), 'd' => $description ?: null, 'id' => $id]);
    }

    public function deleteCategory(int $id): void
    {
        $this->pdo->prepare('DELETE FROM material_categories WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function suppliers(): array
    {
        return $this->pdo->query('SELECT * FROM suppliers ORDER BY name')->fetchAll() ?: [];
    }

    /** @param array<string,mixed> $d */
    public function createSupplier(array $d): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO suppliers (name, phone, email, address, notes) VALUES (:name, :phone, :email, :address, :notes)');
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $d */
    public function updateSupplier(int $id, array $d): void
    {
        $d['id'] = $id;
        $this->pdo->prepare('UPDATE suppliers SET name = :name, phone = :phone, email = :email, address = :address, notes = :notes WHERE id = :id')->execute($d);
    }

    public function supplierUsage(int $id): int
    {
        $total = 0;
        foreach (['material_prices', 'purchases'] as $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE supplier_id = :id");
            $stmt->execute(['id' => $id]);
            $total += (int) $stmt->fetchColumn();
        }
        return $total;
    }

    public function deleteSupplier(int $id): void
    {
        $this->pdo->prepare('DELETE FROM suppliers WHERE id = :id')->execute(['id' => $id]);
    }

    /** Materials with latest price per material. @return array<int,array<string,mixed>> */
    public function listMaterials(string $search = '', ?int $categoryId = null): array
    {
        $sql = 'SELECT m.*, c.name AS category_name,
                (SELECT price FROM material_prices mp WHERE mp.material_id = m.id ORDER BY mp.price_date DESC, mp.id DESC LIMIT 1) AS latest_price,
                (SELECT currency FROM material_prices mp WHERE mp.material_id = m.id ORDER BY mp.price_date DESC, mp.id DESC LIMIT 1) AS latest_currency,
                (SELECT price_date FROM material_prices mp WHERE mp.material_id = m.id ORDER BY mp.price_date DESC, mp.id DESC LIMIT 1) AS latest_price_date
                FROM materials m LEFT JOIN material_categories c ON c.id = m.category_id WHERE 1=1';
        $params = [];
        if (trim($search) !== '') {
            $sql .= ' AND (m.name LIKE :search ESCAPE CHAR(92) OR m.unit LIKE :search ESCAPE CHAR(92) OR c.name LIKE :search ESCAPE CHAR(92))';
            $params['search'] = '%' . like_escape(trim($search)) . '%';
        }
        if ($categoryId !== null && $categoryId > 0) {
            $sql .= ' AND m.category_id = :category_id';
            $params['category_id'] = $categoryId;
        }
        $sql .= ' ORDER BY m.is_active DESC, m.name';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findMaterial(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM materials WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function createMaterial(?int $categoryId, string $name, string $unit, ?string $description): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO materials (category_id, name, unit, description) VALUES (:c, :n, :u, :d)');
        $stmt->execute(['c' => $categoryId, 'n' => trim($name), 'u' => trim($unit), 'd' => $description ?: null]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateMaterial(int $id, ?int $categoryId, string $name, string $unit, ?string $description, bool $active): void
    {
        $this->pdo->prepare('UPDATE materials SET category_id = :c, name = :n, unit = :u, description = :d, is_active = :a WHERE id = :id')
            ->execute(['c' => $categoryId, 'n' => trim($name), 'u' => trim($unit), 'd' => $description ?: null, 'a' => $active ? 1 : 0, 'id' => $id]);
    }

    public function materialUsage(int $id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM purchases WHERE material_id = :id');
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn();
    }

    public function deleteMaterial(int $id): void
    {
        $this->pdo->prepare('DELETE FROM materials WHERE id = :id')->execute(['id' => $id]);
    }

    public function addPrice(int $materialId, ?int $supplierId, float $price, string $currency, string $date, ?string $notes, ?int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO material_prices (material_id, supplier_id, price, currency, price_date, notes, created_by) VALUES (:m, :s, :p, :c, :d, :n, :u)'
        );
        $stmt->execute(['m' => $materialId, 's' => $supplierId, 'p' => $price, 'c' => $currency, 'd' => $date, 'n' => $notes ?: null, 'u' => $userId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Full price history, newest first. @return array<int,array<string,mixed>> */
    public function priceHistory(int $materialId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT mp.*, s.name AS supplier_name FROM material_prices mp LEFT JOIN suppliers s ON s.id = mp.supplier_id WHERE mp.material_id = :id ORDER BY mp.price_date DESC, mp.id DESC'
        );
        $stmt->execute(['id' => $materialId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<int,array<string,mixed>> recent prices across materials */
    public function recentPrices(int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT mp.*, m.name AS material_name, m.unit, s.name AS supplier_name FROM material_prices mp
             JOIN materials m ON m.id = mp.material_id LEFT JOIN suppliers s ON s.id = mp.supplier_id
             ORDER BY mp.price_date DESC, mp.id DESC LIMIT ' . max(1, min(100, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll() ?: [];
    }
}
