<?php

declare(strict_types=1);

namespace TallerApp\Clients;

use PDO;
use PDOException;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\{Input, ValidationException};

final class ClientRepository
{
    public static function search(PDO $db, string $q = '', int $limit = 200): array
    {
        $sql = "SELECT c.*,
                       (SELECT COUNT(*) FROM vehicle_owners vo WHERE vo.client_id = c.id AND vo.ends_on IS NULL) AS vehicle_count,
                       (SELECT MAX(w.received_at) FROM work_orders w WHERE w.client_id = c.id) AS last_visit
                FROM clients c";
        $params = [];
        if ($q !== '') {
            $sql .= " WHERE CONCAT_WS(' ', c.first_name, c.last_name, c.phone, c.email, c.document_number) LIKE :q
                      OR c.id IN (SELECT vo.client_id FROM vehicle_owners vo JOIN vehicles v ON v.id = vo.vehicle_id
                                  WHERE REPLACE(v.registration_plate, '-', '') LIKE :plate)";
            $params = ['q' => '%' . $q . '%', 'plate' => '%' . str_replace(['-', ' '], '', $q) . '%'];
        }
        $sql .= ' ORDER BY c.last_name, c.first_name LIMIT ' . (int) $limit;
        $statement = $db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare('SELECT * FROM clients WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    /** @return array<int,string> id => "Apellidos, Nombre · teléfono" */
    public static function options(PDO $db): array
    {
        $options = [];
        foreach ($db->query('SELECT id, first_name, last_name, phone FROM clients ORDER BY last_name, first_name') as $row) {
            $options[(int) $row['id']] = $row['last_name'] . ', ' . $row['first_name'] . ' · ' . $row['phone'];
        }

        return $options;
    }

    /** Vehículos que el cliente tiene ahora. */
    public static function vehicles(PDO $db, int $clientId): array
    {
        $statement = $db->prepare(
            'SELECT v.* FROM vehicles v JOIN vehicle_owners vo ON vo.vehicle_id = v.id
             WHERE vo.client_id = ? AND vo.ends_on IS NULL ORDER BY v.registration_plate'
        );
        $statement->execute([$clientId]);

        return $statement->fetchAll();
    }

    /** Lee y valida el formulario. @return array<string,?string> */
    public static function fromInput(Input $in): array
    {
        $data = [
            'first_name' => $in->str('first_name', 'El nombre', true, 100),
            'last_name' => $in->str('last_name', 'Los apellidos', true, 150),
            'document_number' => $in->str('document_number', 'El DNI/NIF', false, 20),
            'phone' => $in->str('phone', 'El teléfono', true, 30),
            'email' => $in->email('email'),
            'address' => $in->str('address', 'La dirección', false, 255),
            'postal_code' => $in->str('postal_code', 'El código postal', false, 15),
        ];
        if ($data['document_number'] !== null) {
            $data['document_number'] = mb_strtoupper(str_replace([' ', '-'], '', $data['document_number']));
        }
        $in->check();

        return $data;
    }

    public static function save(PDO $db, ?int $id, array $data, int $userId): int
    {
        try {
            if ($id === null) {
                $db->prepare(
                    'INSERT INTO clients (first_name, last_name, document_number, phone, email, address, postal_code)
                     VALUES (:first_name, :last_name, :document_number, :phone, :email, :address, :postal_code)'
                )->execute($data);
                $id = (int) $db->lastInsertId();
                ActivityLogger::log($db, $userId, 'client_created', 'client', $id);
            } else {
                $db->prepare(
                    'UPDATE clients SET first_name = :first_name, last_name = :last_name, document_number = :document_number,
                     phone = :phone, email = :email, address = :address, postal_code = :postal_code WHERE id = :id'
                )->execute($data + ['id' => $id]);
                ActivityLogger::log($db, $userId, 'client_updated', 'client', $id);
            }
        } catch (PDOException $e) {
            if ($e->errorInfo[1] ?? null) {
                if ((int) $e->errorInfo[1] === 1062) {
                    throw ValidationException::single('Ya existe otro cliente con ese DNI/NIF.', 'document_number');
                }
            }
            throw $e;
        }

        return $id;
    }

    /** Solo se puede borrar un cliente sin historial. */
    public static function delete(PDO $db, int $id, int $userId): void
    {
        foreach ([
            'vehicle_owners' => 'tiene vehículos registrados',
            'work_orders' => 'tiene órdenes de trabajo',
            'appointments' => 'tiene citas',
            'invoices' => 'tiene facturas',
        ] as $table => $reason) {
            $statement = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE client_id = ?");
            $statement->execute([$id]);
            if ((int) $statement->fetchColumn() > 0) {
                throw ValidationException::single("No se puede eliminar: el cliente {$reason}.");
            }
        }
        $db->prepare('DELETE FROM clients WHERE id = ?')->execute([$id]);
        ActivityLogger::log($db, $userId, 'client_deleted', 'client', $id);
    }

    public static function fullName(array $client): string
    {
        return trim($client['first_name'] . ' ' . $client['last_name']);
    }

    private function __construct()
    {
    }
}
