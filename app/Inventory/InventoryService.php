<?php

declare(strict_types=1);

namespace TallerApp\Inventory;

use PDO;
use TallerApp\Support\ValidationException;

/**
 * Único punto que cambia el stock: cada cambio queda registrado en inventory_movements
 * con el stock anterior y el resultante.
 */
final class InventoryService
{
    public const MANUAL_TYPES = [
        'manual_adjustment' => 'Ajuste manual',
        'correction' => 'Corrección de recuento',
        'return' => 'Devolución',
    ];

    /**
     * @param array{work_order_id?:?int, work_order_part_id?:?int, purchase_order_id?:?int, purchase_order_item_id?:?int} $refs
     * @return float stock resultante
     */
    public static function move(PDO $db, int $partId, string $typeCode, float $quantity, int $userId, array $refs = [], ?string $reason = null, ?string $notes = null): float
    {
        if (abs($quantity) < 0.0005) {
            throw ValidationException::single('La cantidad no puede ser cero.', 'quantity');
        }
        $ownTransaction = !$db->inTransaction();
        if ($ownTransaction) {
            $db->beginTransaction();
        }
        try {
            $statement = $db->prepare('SELECT name, current_stock FROM parts WHERE id = ? FOR UPDATE');
            $statement->execute([$partId]);
            $part = $statement->fetch();
            if (!$part) {
                throw ValidationException::single('La pieza no existe.', 'part_id');
            }
            $previous = round((float) $part['current_stock'], 3);
            $result = round($previous + $quantity, 3);
            if ($result < 0) {
                throw ValidationException::single(
                    sprintf('Stock insuficiente de «%s»: hay %s y se necesitan %s.', $part['name'], qty($previous), qty(-$quantity)),
                    'quantity'
                );
            }

            $typeId = $db->prepare('SELECT id FROM inventory_movement_types WHERE code = ?');
            $typeId->execute([$typeCode]);
            $typeId = $typeId->fetchColumn();
            if ($typeId === false) {
                throw new \RuntimeException("Tipo de movimiento desconocido: {$typeCode}");
            }

            $db->prepare(
                'INSERT INTO inventory_movements (part_id, movement_type_id, quantity, previous_stock, resulting_stock,
                    work_order_id, work_order_part_id, purchase_order_id, purchase_order_item_id, performed_by_user_id, reason, notes)
                 VALUES (:part_id, :type_id, :quantity, :previous, :result, :wo, :wop, :po, :poi, :user, :reason, :notes)'
            )->execute([
                'part_id' => $partId, 'type_id' => $typeId, 'quantity' => $quantity, 'previous' => $previous, 'result' => $result,
                'wo' => $refs['work_order_id'] ?? null, 'wop' => $refs['work_order_part_id'] ?? null,
                'po' => $refs['purchase_order_id'] ?? null, 'poi' => $refs['purchase_order_item_id'] ?? null,
                'user' => $userId, 'reason' => $reason, 'notes' => $notes,
            ]);
            $db->prepare('UPDATE parts SET current_stock = ? WHERE id = ?')->execute([$result, $partId]);

            if ($ownTransaction) {
                $db->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($ownTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function movements(PDO $db, int $partId, int $limit = 100): array
    {
        $statement = $db->prepare(
            'SELECT m.*, t.code AS type_code, t.name AS type_name, u.name AS user_name, w.work_order_number
             FROM inventory_movements m
             JOIN inventory_movement_types t ON t.id = m.movement_type_id
             JOIN users u ON u.id = m.performed_by_user_id
             LEFT JOIN work_orders w ON w.id = m.work_order_id
             WHERE m.part_id = ? ORDER BY m.occurred_at DESC, m.id DESC LIMIT ' . (int) $limit
        );
        $statement->execute([$partId]);

        return $statement->fetchAll();
    }

    private function __construct()
    {
    }
}
