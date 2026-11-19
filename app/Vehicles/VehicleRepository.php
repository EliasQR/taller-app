<?php

declare(strict_types=1);

namespace TallerApp\Vehicles;

use PDO;
use PDOException;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\{Input, ValidationException};

final class VehicleRepository
{
    public const FUEL_TYPES = [
        'gasolina' => 'Gasolina', 'diesel' => 'Diésel', 'hibrido' => 'Híbrido',
        'electrico' => 'Eléctrico', 'glp' => 'GLP', 'otro' => 'Otro',
    ];

    private const CURRENT_OWNER_JOIN = "LEFT JOIN vehicle_owners vo ON vo.vehicle_id = v.id AND vo.ends_on IS NULL
                                        LEFT JOIN clients c ON c.id = vo.client_id";

    public static function search(PDO $db, string $q = '', int $limit = 200): array
    {
        $sql = "SELECT v.*, c.id AS client_id, CONCAT_WS(' ', c.first_name, c.last_name) AS owner_name, c.phone AS owner_phone
                FROM vehicles v " . self::CURRENT_OWNER_JOIN;
        $params = [];
        if ($q !== '') {
            $sql .= " WHERE REPLACE(v.registration_plate, '-', '') LIKE :plate
                      OR CONCAT_WS(' ', v.make, v.model, v.vin, c.first_name, c.last_name, c.phone) LIKE :q";
            $params = ['plate' => '%' . str_replace(['-', ' '], '', $q) . '%', 'q' => '%' . $q . '%'];
        }
        $sql .= ' ORDER BY v.registration_plate LIMIT ' . (int) $limit;
        $statement = $db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(
            "SELECT v.*, c.id AS client_id, CONCAT_WS(' ', c.first_name, c.last_name) AS owner_name, c.phone AS owner_phone
             FROM vehicles v " . self::CURRENT_OWNER_JOIN . ' WHERE v.id = ?'
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    /** @return array<int,string> id => "1234-ABC · Marca Modelo · Propietario" */
    public static function options(PDO $db, ?int $clientId = null): array
    {
        $sql = "SELECT v.id, v.registration_plate, v.make, v.model, CONCAT_WS(' ', c.first_name, c.last_name) AS owner
                FROM vehicles v " . self::CURRENT_OWNER_JOIN;
        $params = [];
        if ($clientId) {
            $sql .= ' WHERE vo.client_id = ?';
            $params[] = $clientId;
        }
        $statement = $db->prepare($sql . ' ORDER BY v.registration_plate');
        $statement->execute($params);
        $options = [];
        foreach ($statement as $row) {
            $options[(int) $row['id']] = $row['registration_plate'] . ' · ' . trim($row['make'] . ' ' . $row['model'])
                . ($row['owner'] ? ' · ' . $row['owner'] : '');
        }

        return $options;
    }

    public static function fromInput(Input $in): array
    {
        $data = [
            'registration_plate' => $in->str('registration_plate', 'La matrícula', true, 20),
            'make' => $in->str('make', 'La marca', false, 100),
            'model' => $in->str('model', 'El modelo', false, 100),
            'vin' => $in->str('vin', 'El bastidor', false, 17),
            'current_mileage' => $in->int('current_mileage', 'El kilometraje', false, 0, 9999999),
            'fuel_type' => $in->str('fuel_type', 'El combustible', false, 50),
            'engine_displacement_cc' => $in->int('engine_displacement_cc', 'La cilindrada', false, 0, 20000),
            'power_kw' => $in->decimal('power_kw', 'La potencia', false, 0.0, 99999.0),
            'engine_code' => $in->str('engine_code', 'El código de motor', false, 100),
            'color' => $in->str('color', 'El color', false, 50),
            'notes' => $in->str('notes', 'Las notas', false, 5000),
        ];
        if ($data['registration_plate'] !== null) {
            $data['registration_plate'] = mb_strtoupper(preg_replace('/\s+/', '', $data['registration_plate']));
        }
        if ($data['vin'] !== null) {
            $data['vin'] = mb_strtoupper($data['vin']);
        }
        if ($data['fuel_type'] !== null && !isset(self::FUEL_TYPES[$data['fuel_type']])) {
            $in->error('fuel_type', 'Elige un combustible de la lista.');
        }
        $in->check();

        return $data;
    }

    /** Crea o actualiza el vehículo y, si cambia, su propietario actual. */
    public static function save(PDO $db, ?int $id, array $data, ?int $ownerClientId, int $userId): int
    {
        $db->beginTransaction();
        try {
            $previousMileage = null;
            if ($id === null) {
                $db->prepare(
                    'INSERT INTO vehicles (registration_plate, make, model, vin, current_mileage, fuel_type, engine_displacement_cc,
                     power_kw, engine_code, color, notes) VALUES (:registration_plate, :make, :model, :vin, :current_mileage,
                     :fuel_type, :engine_displacement_cc, :power_kw, :engine_code, :color, :notes)'
                )->execute($data);
                $id = (int) $db->lastInsertId();
                ActivityLogger::log($db, $userId, 'vehicle_created', 'vehicle', $id);
            } else {
                $previousMileage = $db->query('SELECT current_mileage FROM vehicles WHERE id = ' . $id)->fetchColumn();
                $db->prepare(
                    'UPDATE vehicles SET registration_plate = :registration_plate, make = :make, model = :model, vin = :vin,
                     current_mileage = :current_mileage, fuel_type = :fuel_type, engine_displacement_cc = :engine_displacement_cc,
                     power_kw = :power_kw, engine_code = :engine_code, color = :color, notes = :notes WHERE id = :id'
                )->execute($data + ['id' => $id]);
                ActivityLogger::log($db, $userId, 'vehicle_updated', 'vehicle', $id);
            }

            if ($data['current_mileage'] !== null && (string) $data['current_mileage'] !== (string) $previousMileage) {
                $db->prepare(
                    "INSERT INTO vehicle_mileage_readings (vehicle_id, mileage, recorded_by_user_id, source) VALUES (?, ?, ?, 'manual')"
                )->execute([$id, $data['current_mileage'], $userId]);
            }

            self::setOwner($db, $id, $ownerClientId);
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $field = str_contains($e->getMessage(), 'vin') ? 'vin' : 'registration_plate';
                throw ValidationException::single(
                    $field === 'vin' ? 'Ya existe otro vehículo con ese bastidor.' : 'Ya existe otro vehículo con esa matrícula.',
                    $field
                );
            }
            throw $e;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    /** Cierra la titularidad actual y abre una nueva si el propietario cambia. */
    private static function setOwner(PDO $db, int $vehicleId, ?int $clientId): void
    {
        $statement = $db->prepare('SELECT id, client_id, starts_on FROM vehicle_owners WHERE vehicle_id = ? AND ends_on IS NULL');
        $statement->execute([$vehicleId]);
        $current = $statement->fetch();

        if ($current && (int) $current['client_id'] === $clientId) {
            return;
        }
        $today = date('Y-m-d');
        if ($current) {
            // Una titularidad abierta hoy y cambiada el mismo día se elimina en lugar de cerrarse.
            if ($current['starts_on'] === $today) {
                $db->prepare('DELETE FROM vehicle_owners WHERE id = ?')->execute([$current['id']]);
            } else {
                $db->prepare('UPDATE vehicle_owners SET ends_on = ? WHERE id = ?')->execute([$today, $current['id']]);
            }
        }
        if ($clientId) {
            $db->prepare('INSERT INTO vehicle_owners (vehicle_id, client_id, starts_on) VALUES (?, ?, ?)')
                ->execute([$vehicleId, $clientId, $today]);
        }
    }

    /** Registra una lectura y actualiza el kilometraje actual si es mayor. */
    public static function recordMileage(PDO $db, int $vehicleId, int $mileage, int $userId, string $source, ?string $notes = null): void
    {
        $db->prepare(
            'INSERT INTO vehicle_mileage_readings (vehicle_id, mileage, recorded_by_user_id, source, notes) VALUES (?, ?, ?, ?, ?)'
        )->execute([$vehicleId, $mileage, $userId, $source, $notes]);
        $db->prepare('UPDATE vehicles SET current_mileage = ? WHERE id = ? AND (current_mileage IS NULL OR current_mileage < ?)')
            ->execute([$mileage, $vehicleId, $mileage]);
    }

    public static function owners(PDO $db, int $vehicleId): array
    {
        $statement = $db->prepare(
            "SELECT vo.*, CONCAT_WS(' ', c.first_name, c.last_name) AS name FROM vehicle_owners vo
             JOIN clients c ON c.id = vo.client_id WHERE vo.vehicle_id = ? ORDER BY vo.starts_on DESC, vo.id DESC"
        );
        $statement->execute([$vehicleId]);

        return $statement->fetchAll();
    }

    public static function mileage(PDO $db, int $vehicleId): array
    {
        $statement = $db->prepare('SELECT * FROM vehicle_mileage_readings WHERE vehicle_id = ? ORDER BY recorded_at DESC LIMIT 20');
        $statement->execute([$vehicleId]);

        return $statement->fetchAll();
    }

    public static function delete(PDO $db, int $id, int $userId): void
    {
        foreach (['work_orders' => 'tiene órdenes de trabajo', 'appointments' => 'tiene citas'] as $table => $reason) {
            $statement = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE vehicle_id = ?");
            $statement->execute([$id]);
            if ((int) $statement->fetchColumn() > 0) {
                throw ValidationException::single("No se puede eliminar: el vehículo {$reason}.");
            }
        }
        $db->beginTransaction();
        try {
            foreach (['vehicle_owners', 'vehicle_mileage_readings', 'vehicle_maintenance_plans', 'vehicle_maintenances'] as $table) {
                $db->prepare("DELETE FROM {$table} WHERE vehicle_id = ?")->execute([$id]);
            }
            \TallerApp\Files\FileService::deleteForEntity($db, 'vehicle', $id);
            $db->prepare('DELETE FROM vehicles WHERE id = ?')->execute([$id]);
            ActivityLogger::log($db, $userId, 'vehicle_deleted', 'vehicle', $id);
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
