<?php

declare(strict_types=1);

namespace TallerApp\Inventory;

use PDO;
use PDOException;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\{Input, ValidationException};

final class PartRepository
{
    public static function search(PDO $db, string $q = '', bool $lowOnly = false, int $limit = 300): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = 'CONCAT_WS(\' \', p.name, p.reference_code, p.description, s.name) LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        if ($lowOnly) {
            $where[] = 'p.current_stock <= p.minimum_stock';
        }
        $statement = $db->prepare(
            "SELECT p.*, s.name AS supplier_name,
                    (SELECT f.id FROM files f WHERE f.entity_type = 'part' AND f.entity_id = p.id AND f.kind = 'photo'
                     ORDER BY f.uploaded_at DESC LIMIT 1) AS photo_id
             FROM parts p LEFT JOIN suppliers s ON s.id = p.primary_supplier_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY p.name LIMIT ' . (int) $limit
        );
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT p.*, s.name AS supplier_name FROM parts p LEFT JOIN suppliers s ON s.id = p.primary_supplier_id WHERE p.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    /** @return array<int,string> para listas desplegables, con el stock disponible */
    public static function options(PDO $db): array
    {
        $options = [];
        foreach ($db->query('SELECT id, name, reference_code, current_stock, sale_price FROM parts ORDER BY name') as $row) {
            $options[(int) $row['id']] = $row['name'] . ' · ' . $row['reference_code'] . ' · stock ' . qty($row['current_stock'])
                . ' · ' . money($row['sale_price']);
        }

        return $options;
    }

    public static function fromInput(Input $in, bool $isNew): array
    {
        $data = [
            'name' => $in->str('name', 'El nombre', true, 200),
            'reference_code' => $in->str('reference_code', 'La referencia', true, 100),
            'description' => $in->str('description', 'La descripción', false, 5000),
            'primary_supplier_id' => $in->int('primary_supplier_id', 'El proveedor', false, 1),
            'purchase_price' => $in->decimal('purchase_price', 'El precio de compra') ?? 0.0,
            'sale_price' => $in->decimal('sale_price', 'El precio de venta') ?? 0.0,
            'minimum_stock' => $in->decimal('minimum_stock', 'El stock mínimo') ?? 0.0,
            'notes' => $in->str('notes', 'Las notas', false, 5000),
        ];
        if ($isNew) {
            $data['initial_stock'] = $in->decimal('initial_stock', 'El stock inicial') ?? 0.0;
        }
        if ($data['reference_code'] !== null) {
            $data['reference_code'] = mb_strtoupper($data['reference_code']);
        }
        $in->check();

        return $data;
    }

    public static function save(PDO $db, ?int $id, array $data, int $userId): int
    {
        $initial = (float) ($data['initial_stock'] ?? 0);
        unset($data['initial_stock']);
        $db->beginTransaction();
        try {
            if ($id === null) {
                $db->prepare(
                    'INSERT INTO parts (name, reference_code, description, primary_supplier_id, purchase_price, sale_price, minimum_stock, notes)
                     VALUES (:name, :reference_code, :description, :primary_supplier_id, :purchase_price, :sale_price, :minimum_stock, :notes)'
                )->execute($data);
                $id = (int) $db->lastInsertId();
                if ($initial > 0) {
                    InventoryService::move($db, $id, 'manual_adjustment', $initial, $userId, [], 'Stock inicial');
                }
                ActivityLogger::log($db, $userId, 'part_created', 'part', $id);
            } else {
                $db->prepare(
                    'UPDATE parts SET name = :name, reference_code = :reference_code, description = :description,
                     primary_supplier_id = :primary_supplier_id, purchase_price = :purchase_price, sale_price = :sale_price,
                     minimum_stock = :minimum_stock, notes = :notes WHERE id = :id'
                )->execute($data + ['id' => $id]);
                ActivityLogger::log($db, $userId, 'part_updated', 'part', $id);
            }
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::single('Ya existe otra pieza con esa referencia.', 'reference_code');
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return $id;
    }

    public static function delete(PDO $db, int $id, int $userId): void
    {
        foreach ([
            'work_order_parts' => 'se ha usado en órdenes de trabajo',
            'purchase_order_items' => 'aparece en pedidos a proveedor',
        ] as $table => $reason) {
            $statement = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE part_id = ?");
            $statement->execute([$id]);
            if ((int) $statement->fetchColumn() > 0) {
                throw ValidationException::single("No se puede eliminar: la pieza {$reason}.");
            }
        }
        $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM inventory_movements WHERE part_id = ?')->execute([$id]);
            \TallerApp\Files\FileService::deleteForEntity($db, 'part', $id);
            $db->prepare('DELETE FROM parts WHERE id = ?')->execute([$id]);
            ActivityLogger::log($db, $userId, 'part_deleted', 'part', $id);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function __construct()
    {
    }
}
