<?php

declare(strict_types=1);

namespace TallerApp\Inventory;

use PDO;
use PDOException;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\{Input, ValidationException};

final class SupplierRepository
{
    public static function search(PDO $db, string $q = ''): array
    {
        $sql = 'SELECT s.*, (SELECT COUNT(*) FROM parts p WHERE p.primary_supplier_id = s.id) AS part_count FROM suppliers s';
        $params = [];
        if ($q !== '') {
            $sql .= " WHERE CONCAT_WS(' ', s.name, s.tax_id, s.contact_name, s.phone, s.email) LIKE ?";
            $params[] = '%' . $q . '%';
        }
        $statement = $db->prepare($sql . ' ORDER BY s.name');
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT * FROM suppliers WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    /** @return array<int,string> */
    public static function options(PDO $db): array
    {
        return array_map('strval', $db->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public static function fromInput(Input $in): array
    {
        $data = [
            'name' => $in->str('name', 'El nombre', true, 150),
            'tax_id' => $in->str('tax_id', 'El CIF', false, 30),
            'contact_name' => $in->str('contact_name', 'El contacto', false, 150),
            'phone' => $in->str('phone', 'El teléfono', false, 30),
            'email' => $in->email('email'),
            'address' => $in->str('address', 'La dirección', false, 255),
            'notes' => $in->str('notes', 'Las notas', false, 5000),
        ];
        if ($data['tax_id'] !== null) {
            $data['tax_id'] = mb_strtoupper(str_replace([' ', '-'], '', $data['tax_id']));
        }
        $in->check();

        return $data;
    }

    public static function save(PDO $db, ?int $id, array $data, int $userId): int
    {
        try {
            if ($id === null) {
                $db->prepare(
                    'INSERT INTO suppliers (name, tax_id, contact_name, phone, email, address, notes)
                     VALUES (:name, :tax_id, :contact_name, :phone, :email, :address, :notes)'
                )->execute($data);
                $id = (int) $db->lastInsertId();
                ActivityLogger::log($db, $userId, 'supplier_created', 'supplier', $id);
            } else {
                $db->prepare(
                    'UPDATE suppliers SET name = :name, tax_id = :tax_id, contact_name = :contact_name, phone = :phone,
                     email = :email, address = :address, notes = :notes WHERE id = :id'
                )->execute($data + ['id' => $id]);
                ActivityLogger::log($db, $userId, 'supplier_updated', 'supplier', $id);
            }
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::single('Ya existe otro proveedor con ese CIF.', 'tax_id');
            }
            throw $e;
        }

        return $id;
    }

    public static function delete(PDO $db, int $id, int $userId): void
    {
        foreach (['parts' => ['primary_supplier_id', 'tiene piezas asignadas'], 'purchase_orders' => ['supplier_id', 'tiene pedidos']] as $table => [$column, $reason]) {
            $statement = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?");
            $statement->execute([$id]);
            if ((int) $statement->fetchColumn() > 0) {
                throw ValidationException::single("No se puede eliminar: el proveedor {$reason}.");
            }
        }
        $db->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]);
        ActivityLogger::log($db, $userId, 'supplier_deleted', 'supplier', $id);
    }

    private function __construct()
    {
    }
}
