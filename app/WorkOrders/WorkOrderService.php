<?php

declare(strict_types=1);

namespace TallerApp\WorkOrders;

use PDO;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Inventory\InventoryService;
use TallerApp\Support\ValidationException;
use TallerApp\Vehicles\VehicleRepository;

/** Operaciones que modifican órdenes de trabajo. */
final class WorkOrderService
{
    /**
     * @param array{vehicle_id:int, received_at:string, entry_mileage:?int, customer_reason:string, assigned_user_id:?int, appointment_id:?int, notes:?string} $data
     */
    public static function create(PDO $db, array $data, int $userId): int
    {
        $vehicle = VehicleRepository::find($db, $data['vehicle_id']);
        if (!$vehicle) {
            throw ValidationException::single('Elige un vehículo de la lista.', 'vehicle_id');
        }
        if (!$vehicle['client_id']) {
            throw ValidationException::single('El vehículo no tiene propietario. Asígnale un cliente antes de abrir la orden.', 'vehicle_id');
        }

        $db->beginTransaction();
        try {
            $number = self::nextNumber($db, \TallerApp\Settings\Settings::get('number_prefix_work_order', 'OT'), 'work_orders', 'work_order_number',
                (int) \TallerApp\Settings\Settings::get('number_start_work_order', '1'));
            $db->prepare(
                "INSERT INTO work_orders (work_order_number, appointment_id, vehicle_id, client_id, assigned_user_id, status_id, received_at,
                    entry_mileage, customer_reason, notes, created_by_user_id, updated_by_user_id)
                 SELECT :number, :appointment_id, :vehicle_id, :client_id, :assigned, id, :received_at, :mileage, :reason, :notes, :user, :user2
                 FROM work_order_statuses WHERE code = 'received'"
            )->execute([
                'number' => $number, 'appointment_id' => $data['appointment_id'] ?? null, 'vehicle_id' => $data['vehicle_id'],
                'client_id' => $vehicle['client_id'], 'assigned' => $data['assigned_user_id'] ?? null, 'received_at' => $data['received_at'],
                'mileage' => $data['entry_mileage'], 'reason' => $data['customer_reason'], 'notes' => $data['notes'] ?? null,
                'user' => $userId, 'user2' => $userId,
            ]);
            $id = (int) $db->lastInsertId();

            if ($data['entry_mileage'] !== null) {
                VehicleRepository::recordMileage($db, $data['vehicle_id'], $data['entry_mileage'], $userId, 'work_order', $number);
            }
            if (!empty($data['appointment_id'])) {
                $db->prepare("UPDATE appointments SET status_id = (SELECT id FROM appointment_statuses WHERE code = 'arrived'), updated_by_user_id = ? WHERE id = ?")
                    ->execute([$userId, $data['appointment_id']]);
            }
            ActivityLogger::log($db, $userId, 'work_order_created', 'work_order', $id);
            $db->commit();
        } catch (\PDOException $e) {
            $db->rollBack();
            if ((int) ($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'appointment')) {
                throw ValidationException::single('Esa cita ya tiene una orden de trabajo.');
            }
            throw $e;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    /**
     * Número correlativo por año: PREFIJO-2026-0001. $start permite seguir la numeración de un
     * programa anterior (si en el año ya hay números, se continúa desde el último).
     */
    public static function nextNumber(PDO $db, string $prefix, string $table, string $column, int $start = 1): string
    {
        $base = $prefix . '-' . date('Y') . '-';
        // El orden numérico (no alfabético) evita que «10000» quede detrás de «9999».
        $statement = $db->prepare("SELECT {$column} FROM {$table} WHERE {$column} LIKE ? ORDER BY CHAR_LENGTH({$column}) DESC, {$column} DESC LIMIT 1 FOR UPDATE");
        $statement->execute([str_replace(['%', '_'], ['\%', '\_'], $base) . '%']);
        $last = $statement->fetchColumn();
        $next = max($last ? (int) substr((string) $last, strlen($base)) + 1 : 1, max(1, $start));

        return $base . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public static function updateDetails(PDO $db, array $order, array $data, int $userId): void
    {
        self::assertEditable($order);
        $db->prepare(
            'UPDATE work_orders SET customer_reason = :reason, diagnosis = :diagnosis, notes = :notes,
                assigned_user_id = :assigned, updated_by_user_id = :user WHERE id = :id'
        )->execute([
            'reason' => $data['customer_reason'], 'diagnosis' => $data['diagnosis'], 'notes' => $data['notes'],
            'assigned' => $data['assigned_user_id'], 'user' => $userId, 'id' => $order['id'],
        ]);
        ActivityLogger::log($db, $userId, 'work_order_updated', 'work_order', (int) $order['id']);
    }

    /** Cambia el estado respetando las transiciones permitidas en work_order_status_transitions. */
    public static function changeStatus(PDO $db, array $order, string $toCode, bool $confirmed, int $userId): void
    {
        $target = null;
        foreach (WorkOrderRepository::nextStatuses($db, (int) $order['status_id']) as $option) {
            if ($option['code'] === $toCode) {
                $target = $option;
            }
        }
        if ($target === null) {
            throw ValidationException::single('No se puede pasar de «' . $order['status_name'] . '» a ese estado.');
        }
        if ($target['requires_confirmation'] && !$confirmed) {
            throw ValidationException::single(self::confirmationText($target['required_action_code']) . ' Marca la casilla de confirmación.');
        }

        $stamps = match ($toCode) {
            'diagnosis' => ', diagnosis_started_at = COALESCE(diagnosis_started_at, NOW())',
            'finished' => ', completed_at = NOW()',
            'delivered' => ', delivered_at = NOW(), completed_at = COALESCE(completed_at, NOW())',
            default => '',
        };
        $db->prepare("UPDATE work_orders SET status_id = ?, updated_by_user_id = ?{$stamps} WHERE id = ?")
            ->execute([$target['id'], $userId, $order['id']]);
        ActivityLogger::log($db, $userId, 'work_order_status_' . $toCode, 'work_order', (int) $order['id']);
    }

    public static function confirmationText(?string $actionCode): string
    {
        return match ($actionCode) {
            'customer_approval' => 'Confirma que el cliente ha aprobado el presupuesto.',
            'vehicle_handover' => 'Confirma que el vehículo se ha entregado al cliente.',
            'cancellation_reason' => 'Confirma la cancelación y anota el motivo en las notas.',
            default => 'Confirma este cambio.',
        };
    }

    public static function addTask(PDO $db, array $order, string $description, float $hours, float $rate, int $userId): void
    {
        self::assertEditable($order);
        $db->prepare('INSERT INTO work_order_tasks (work_order_id, description, labor_hours, hourly_rate) VALUES (?, ?, ?, ?)')
            ->execute([$order['id'], $description, $hours, $rate]);
        self::touch($db, $order, $userId);
    }

    public static function deleteTask(PDO $db, array $order, int $taskId, int $userId): void
    {
        self::assertEditable($order);
        $db->beginTransaction();
        try {
            // Los presupuestos guardan su propia copia de la línea: solo se quita el vínculo.
            $db->prepare('UPDATE quote_items SET source_work_order_task_id = NULL WHERE source_work_order_task_id = ?')->execute([$taskId]);
            $db->prepare('UPDATE work_order_parts SET work_order_task_id = NULL WHERE work_order_task_id = ?')->execute([$taskId]);
            $db->prepare('DELETE FROM work_order_tasks WHERE id = ? AND work_order_id = ?')->execute([$taskId, $order['id']]);
            self::touch($db, $order, $userId);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Añade una pieza a la orden y la descuenta del stock. */
    public static function addPart(PDO $db, array $order, int $partId, float $quantity, ?float $unitPrice, int $userId): void
    {
        self::assertEditable($order);
        if ($quantity <= 0) {
            throw ValidationException::single('La cantidad debe ser mayor que cero.', 'part_quantity');
        }
        $db->beginTransaction();
        try {
            $statement = $db->prepare('SELECT name, reference_code, sale_price FROM parts WHERE id = ?');
            $statement->execute([$partId]);
            $part = $statement->fetch();
            if (!$part) {
                throw ValidationException::single('Elige una pieza de la lista.', 'part_id');
            }
            $db->prepare(
                'INSERT INTO work_order_parts (work_order_id, part_id, description, quantity, unit_sale_price) VALUES (?, ?, ?, ?, ?)'
            )->execute([$order['id'], $partId, $part['name'] . ' (' . $part['reference_code'] . ')', $quantity, $unitPrice ?? (float) $part['sale_price']]);
            $lineId = (int) $db->lastInsertId();
            InventoryService::move($db, $partId, 'work_order_consumption', -$quantity, $userId, [
                'work_order_id' => (int) $order['id'], 'work_order_part_id' => $lineId,
            ], 'Usada en ' . $order['work_order_number']);
            self::touch($db, $order, $userId);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Quita una pieza de la orden y la devuelve al stock. */
    public static function removePart(PDO $db, array $order, int $lineId, int $userId): void
    {
        self::assertEditable($order);
        $db->beginTransaction();
        try {
            $statement = $db->prepare('SELECT * FROM work_order_parts WHERE id = ? AND work_order_id = ? FOR UPDATE');
            $statement->execute([$lineId, $order['id']]);
            $line = $statement->fetch();
            if (!$line) {
                throw ValidationException::single('Esa pieza ya no está en la orden.');
            }
            // El historial de movimientos conserva la orden; solo se desvincula la línea que se elimina.
            $db->prepare('UPDATE inventory_movements SET work_order_part_id = NULL WHERE work_order_part_id = ?')->execute([$lineId]);
            $db->prepare('UPDATE quote_items SET source_work_order_part_id = NULL WHERE source_work_order_part_id = ?')->execute([$lineId]);
            $db->prepare('DELETE FROM work_order_parts WHERE id = ?')->execute([$lineId]);
            InventoryService::move($db, (int) $line['part_id'], 'return', (float) $line['quantity'], $userId, [
                'work_order_id' => (int) $order['id'],
            ], 'Retirada de ' . $order['work_order_number']);
            self::touch($db, $order, $userId);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private static function assertEditable(array $order): void
    {
        if ((int) $order['is_terminal'] === 1) {
            throw ValidationException::single('La orden está ' . mb_strtolower($order['status_name']) . ' y ya no se puede modificar.');
        }
    }

    private static function touch(PDO $db, array $order, int $userId): void
    {
        $db->prepare('UPDATE work_orders SET updated_by_user_id = ? WHERE id = ?')->execute([$userId, $order['id']]);
    }

    private function __construct()
    {
    }
}
