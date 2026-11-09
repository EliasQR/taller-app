<?php

declare(strict_types=1);

namespace TallerApp\Appointments;

use PDO;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\{Input, ValidationException};
use TallerApp\Vehicles\VehicleRepository;

final class AppointmentRepository
{
    private const SELECT = "SELECT a.*, s.code AS status_code, s.name AS status_name,
            CONCAT_WS(' ', c.first_name, c.last_name) AS client_name, c.phone AS client_phone,
            v.registration_plate, CONCAT_WS(' ', v.make, v.model) AS vehicle_name,
            w.id AS work_order_id, w.work_order_number
        FROM appointments a
        JOIN appointment_statuses s ON s.id = a.status_id
        JOIN clients c ON c.id = a.client_id
        JOIN vehicles v ON v.id = a.vehicle_id
        LEFT JOIN work_orders w ON w.appointment_id = a.id";

    /** Citas entre dos fechas (incluidas). */
    public static function between(PDO $db, string $from, string $to, bool $includeCancelled = false): array
    {
        $statement = $db->prepare(
            self::SELECT . ' WHERE a.scheduled_at >= ? AND a.scheduled_at < DATE_ADD(?, INTERVAL 1 DAY)'
            . ($includeCancelled ? '' : " AND s.code NOT IN ('cancelled')") . ' ORDER BY a.scheduled_at'
        );
        $statement->execute([$from . ' 00:00:00', $to]);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(self::SELECT . ' WHERE a.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    /** @return array<string,string> código => nombre */
    public static function statuses(PDO $db): array
    {
        return $db->query('SELECT code, name FROM appointment_statuses ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public static function fromInput(PDO $db, Input $in): array
    {
        $data = [
            'vehicle_id' => $in->int('vehicle_id', 'El vehículo', true, 1),
            'scheduled_at' => $in->dateTime('scheduled_at', 'La fecha y hora', true),
            'expected_duration_minutes' => $in->int('expected_duration_minutes', 'La duración', true, 5, 1440),
            'reason' => $in->str('reason', 'El motivo', true, 500),
            'notes' => $in->str('notes', 'Las notas', false, 5000),
            'status' => $in->str('status', 'El estado', true),
        ];
        if ($data['status'] !== null && !isset(self::statuses($db)[$data['status']])) {
            $in->error('status', 'Elige un estado de la lista.');
        }
        if ($data['vehicle_id'] !== null) {
            $vehicle = VehicleRepository::find($db, $data['vehicle_id']);
            if (!$vehicle) {
                $in->error('vehicle_id', 'Elige un vehículo de la lista.');
            } elseif (!$vehicle['client_id']) {
                $in->error('vehicle_id', 'El vehículo no tiene propietario. Asígnale un cliente primero.');
            } else {
                $data['client_id'] = (int) $vehicle['client_id'];
            }
        }
        $in->check();

        return $data;
    }

    public static function save(PDO $db, ?int $id, array $data, int $userId): int
    {
        // Un mismo vehículo no puede tener dos citas activas que se solapen.
        $overlap = $db->prepare(
            'SELECT COUNT(*) FROM appointments a JOIN appointment_statuses s ON s.id = a.status_id
             WHERE a.vehicle_id = :vehicle AND s.is_conflict_blocking = 1 AND a.id <> :id
               AND a.scheduled_at < DATE_ADD(:start, INTERVAL :duration MINUTE)
               AND DATE_ADD(a.scheduled_at, INTERVAL a.expected_duration_minutes MINUTE) > :start2'
        );
        $overlap->execute([
            'vehicle' => $data['vehicle_id'], 'id' => $id ?? 0, 'start' => $data['scheduled_at'],
            'duration' => $data['expected_duration_minutes'], 'start2' => $data['scheduled_at'],
        ]);
        if ((int) $overlap->fetchColumn() > 0 && in_array($data['status'], ['pending', 'confirmed', 'arrived'], true)) {
            throw ValidationException::single('Este vehículo ya tiene otra cita a esa hora.', 'scheduled_at');
        }

        $params = [
            'client_id' => $data['client_id'], 'vehicle_id' => $data['vehicle_id'], 'status' => $data['status'],
            'scheduled_at' => $data['scheduled_at'], 'duration' => $data['expected_duration_minutes'],
            'reason' => $data['reason'], 'notes' => $data['notes'], 'user' => $userId,
        ];
        if ($id === null) {
            $db->prepare(
                'INSERT INTO appointments (client_id, vehicle_id, status_id, scheduled_at, expected_duration_minutes, reason, notes, created_by_user_id, updated_by_user_id)
                 SELECT :client_id, :vehicle_id, id, :scheduled_at, :duration, :reason, :notes, :user, :user2 FROM appointment_statuses WHERE code = :status'
            )->execute($params + ['user2' => $userId]);
            $id = (int) $db->lastInsertId();
            ActivityLogger::log($db, $userId, 'appointment_created', 'appointment', $id);
        } else {
            $db->prepare(
                'UPDATE appointments SET client_id = :client_id, vehicle_id = :vehicle_id,
                    status_id = (SELECT id FROM appointment_statuses WHERE code = :status), scheduled_at = :scheduled_at,
                    expected_duration_minutes = :duration, reason = :reason, notes = :notes, updated_by_user_id = :user
                 WHERE id = :id'
            )->execute($params + ['id' => $id]);
            ActivityLogger::log($db, $userId, 'appointment_updated', 'appointment', $id);
        }

        return $id;
    }

    public static function setStatus(PDO $db, int $id, string $code, int $userId): void
    {
        if (!isset(self::statuses($db)[$code])) {
            throw ValidationException::single('Estado no válido.');
        }
        $db->prepare('UPDATE appointments SET status_id = (SELECT id FROM appointment_statuses WHERE code = ?), updated_by_user_id = ? WHERE id = ?')
            ->execute([$code, $userId, $id]);
        ActivityLogger::log($db, $userId, 'appointment_' . $code, 'appointment', $id);
    }

    public static function delete(PDO $db, int $id, int $userId): void
    {
        $statement = $db->prepare('SELECT COUNT(*) FROM work_orders WHERE appointment_id = ?');
        $statement->execute([$id]);
        if ((int) $statement->fetchColumn() > 0) {
            throw ValidationException::single('No se puede eliminar: la cita ya tiene una orden de trabajo. Puedes cancelarla.');
        }
        $db->prepare('DELETE FROM appointment_reminders WHERE appointment_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM appointments WHERE id = ?')->execute([$id]);
        ActivityLogger::log($db, $userId, 'appointment_deleted', 'appointment', $id);
    }

    private function __construct()
    {
    }
}
