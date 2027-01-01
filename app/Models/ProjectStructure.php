<?php
declare(strict_types=1);

namespace App\Models;

use App\Services\AreaService;
use PDO;

final class ProjectStructure
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> buildings with floors and rooms (area derived) */
    public function tree(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM buildings WHERE project_id = :id ORDER BY id');
        $stmt->execute(['id' => $projectId]);
        $buildings = $stmt->fetchAll() ?: [];
        foreach ($buildings as &$building) {
            $f = $this->pdo->prepare('SELECT * FROM floors WHERE building_id = :id ORDER BY floor_number, id');
            $f->execute(['id' => (int) $building['id']]);
            $building['floors'] = $f->fetchAll() ?: [];
            foreach ($building['floors'] as &$floor) {
                $r = $this->pdo->prepare('SELECT * FROM rooms WHERE floor_id = :id ORDER BY id');
                $r->execute(['id' => (int) $floor['id']]);
                $floor['rooms'] = $r->fetchAll() ?: [];
                $roomsArea = 0.0;
                foreach ($floor['rooms'] as &$room) {
                    $room['area'] = AreaService::roomArea((float) $room['length_m'], (float) $room['width_m']);
                    $roomsArea += $room['area'];
                }
                unset($room);
                $floor['rooms_area'] = round($roomsArea, 2);
            }
            unset($floor);
        }
        unset($building);
        return $buildings;
    }

    public function createBuilding(int $projectId, string $name, ?string $description): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO buildings (project_id, name, description) VALUES (:p, :n, :d)');
        $stmt->execute(['p' => $projectId, 'n' => trim($name), 'd' => $description ?: null]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateBuilding(int $id, string $name, ?string $description): void
    {
        $stmt = $this->pdo->prepare('UPDATE buildings SET name = :n, description = :d WHERE id = :id');
        $stmt->execute(['n' => trim($name), 'd' => $description ?: null, 'id' => $id]);
    }

    public function deleteBuilding(int $id): void
    {
        $this->pdo->prepare('DELETE FROM buildings WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return array<string,mixed>|null */
    public function buildingProject(int $buildingId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT project_id FROM buildings WHERE id = :id');
        $stmt->execute(['id' => $buildingId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function createFloor(int $buildingId, string $name, int $number, float $height, ?float $area): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO floors (building_id, name, floor_number, height, area) VALUES (:b, :n, :num, :h, :a)');
        $stmt->execute(['b' => $buildingId, 'n' => trim($name), 'num' => $number, 'h' => $height, 'a' => $area]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateFloor(int $id, string $name, int $number, float $height, ?float $area): void
    {
        $stmt = $this->pdo->prepare('UPDATE floors SET name = :n, floor_number = :num, height = :h, area = :a WHERE id = :id');
        $stmt->execute(['n' => trim($name), 'num' => $number, 'h' => $height, 'a' => $area, 'id' => $id]);
    }

    public function deleteFloor(int $id): void
    {
        $this->pdo->prepare('DELETE FROM floors WHERE id = :id')->execute(['id' => $id]);
    }

    public function floorProjectId(int $floorId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT b.project_id FROM floors f JOIN buildings b ON b.id = f.building_id WHERE f.id = :id');
        $stmt->execute(['id' => $floorId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    public function createRoom(int $floorId, string $name, float $length, float $width, float $height): int
    {
        AreaService::roomArea($length, $width);
        AreaService::assertDimension($height, 'ارتفاع الغرفة');
        $stmt = $this->pdo->prepare('INSERT INTO rooms (floor_id, name, length_m, width_m, height_m) VALUES (:f, :n, :l, :w, :h)');
        $stmt->execute(['f' => $floorId, 'n' => trim($name), 'l' => $length, 'w' => $width, 'h' => $height]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateRoom(int $id, string $name, float $length, float $width, float $height): void
    {
        AreaService::roomArea($length, $width);
        AreaService::assertDimension($height, 'ارتفاع الغرفة');
        $stmt = $this->pdo->prepare('UPDATE rooms SET name = :n, length_m = :l, width_m = :w, height_m = :h WHERE id = :id');
        $stmt->execute(['n' => trim($name), 'l' => $length, 'w' => $width, 'h' => $height, 'id' => $id]);
    }

    public function deleteRoom(int $id): void
    {
        $this->pdo->prepare('DELETE FROM rooms WHERE id = :id')->execute(['id' => $id]);
    }

    public function roomProjectId(int $roomId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT b.project_id FROM rooms r JOIN floors f ON f.id = r.floor_id JOIN buildings b ON b.id = f.building_id WHERE r.id = :id');
        $stmt->execute(['id' => $roomId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int) $v;
    }
}
