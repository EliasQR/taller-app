<?php

declare(strict_types=1);

namespace TallerApp\Inventory;

use PDO;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\ValidationException;

/** Pedidos a proveedor: borrador → pedido → recibido (o cancelado). Al recibir entra el stock. */
final class PurchaseOrderService
{
    public static function search(PDO $db, string $status = ''): array
    {
        $sql = 'SELECT po.*, s.name AS supplier_name, st.code AS status_code, st.name AS status_name,
                       (SELECT COALESCE(SUM(i.quantity * i.unit_purchase_price), 0) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS total,
                       (SELECT COUNT(*) FROM purchase_order_items i WHERE i.purchase_order_id = po.id) AS item_count
                FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
                JOIN purchase_order_statuses st ON st.id = po.status_id';
        $params = [];
        if ($status !== '') {
            $sql .= ' WHERE st.code = ?';
            $params[] = $status;
        }
        $statement = $db->prepare($sql . ' ORDER BY po.ordered_at DESC, po.id DESC LIMIT 200');
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(
            'SELECT po.*, s.name AS supplier_name, s.phone AS supplier_phone, s.email AS supplier_email,
                    st.code AS status_code, st.name AS status_name, u.name AS created_by
             FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id
             JOIN purchase_order_statuses st ON st.id = po.status_id
             JOIN users u ON u.id = po.created_by_user_id WHERE po.id = ?'
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    public static function items(PDO $db, int $orderId): array
    {
        $statement = $db->prepare(
            'SELECT i.*, p.name, p.reference_code, p.current_stock, (i.quantity * i.unit_purchase_price) AS line_total
             FROM purchase_order_items i JOIN parts p ON p.id = i.part_id WHERE i.purchase_order_id = ? ORDER BY p.name'
        );
        $statement->execute([$orderId]);

        return $statement->fetchAll();
    }

    /**
     * @param list<array{part_id:int, quantity:float, unit_purchase_price:float}> $items
     */
    public static function create(PDO $db, int $supplierId, ?string $expectedOn, ?string $notes, array $items, int $userId): int
    {
        if (!$items) {
            throw ValidationException::single('Añade al menos una pieza al pedido.');
        }
        $merged = [];
        foreach ($items as $item) {
            $key = $item['part_id'];
            if (isset($merged[$key])) {
                $merged[$key]['quantity'] += $item['quantity'];
            } else {
                $merged[$key] = $item;
            }
        }

        $db->beginTransaction();
        try {
            $db->prepare(
                "INSERT INTO purchase_orders (supplier_id, status_id, ordered_at, expected_arrival_on, notes, created_by_user_id)
                 SELECT ?, id, NOW(), ?, ?, ? FROM purchase_order_statuses WHERE code = 'draft'"
            )->execute([$supplierId, $expectedOn, $notes, $userId]);
            $id = (int) $db->lastInsertId();
            $insert = $db->prepare('INSERT INTO purchase_order_items (purchase_order_id, part_id, quantity, unit_purchase_price) VALUES (?, ?, ?, ?)');
            foreach ($merged as $item) {
                $insert->execute([$id, $item['part_id'], $item['quantity'], $item['unit_purchase_price']]);
            }
            ActivityLogger::log($db, $userId, 'purchase_order_created', 'purchase_order', $id);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    public static function setStatus(PDO $db, int $id, string $code, int $userId): void
    {
        $order = self::find($db, $id);
        $allowed = ['draft' => ['ordered', 'cancelled'], 'ordered' => ['cancelled'], 'partial' => []];
        if (!$order || !in_array($code, $allowed[$order['status_code']] ?? [], true)) {
            throw ValidationException::single('Ese cambio de estado no está permitido para este pedido.');
        }
        $db->prepare('UPDATE purchase_orders SET status_id = (SELECT id FROM purchase_order_statuses WHERE code = ?), ordered_at = IF(? = \'ordered\', NOW(), ordered_at) WHERE id = ?')
            ->execute([$code, $code, $id]);
        ActivityLogger::log($db, $userId, 'purchase_order_' . $code, 'purchase_order', $id);
    }

    /** Recibe todo lo pendiente: entra en stock y actualiza el precio de compra de cada pieza. */
    public static function receiveAll(PDO $db, int $id, int $userId): void
    {
        $order = self::find($db, $id);
        if (!$order || !in_array($order['status_code'], ['ordered', 'partial', 'draft'], true)) {
            throw ValidationException::single('Este pedido no se puede recibir.');
        }
        $db->beginTransaction();
        try {
            // Bloqueo del pedido: si se pulsa dos veces «recibido», la segunda ya no suma stock.
            $lock = $db->prepare('SELECT st.code FROM purchase_orders po JOIN purchase_order_statuses st ON st.id = po.status_id WHERE po.id = ? FOR UPDATE');
            $lock->execute([$id]);
            if (!in_array($lock->fetchColumn(), ['ordered', 'partial', 'draft'], true)) {
                throw ValidationException::single('Este pedido ya se recibió o está cancelado.');
            }
            foreach (self::items($db, $id) as $item) {
                $pending = round((float) $item['quantity'] - (float) $item['received_quantity'], 3);
                if ($pending <= 0) {
                    continue;
                }
                InventoryService::move($db, (int) $item['part_id'], 'purchase_receipt', $pending, $userId, [
                    'purchase_order_id' => $id, 'purchase_order_item_id' => (int) $item['id'],
                ], 'Pedido a ' . $order['supplier_name']);
                $db->prepare('UPDATE purchase_order_items SET received_quantity = quantity WHERE id = ?')->execute([$item['id']]);
                $db->prepare('UPDATE parts SET purchase_price = ? WHERE id = ?')->execute([$item['unit_purchase_price'], $item['part_id']]);
            }
            $db->prepare("UPDATE purchase_orders SET status_id = (SELECT id FROM purchase_order_statuses WHERE code = 'received'), received_at = NOW() WHERE id = ?")
                ->execute([$id]);
            ActivityLogger::log($db, $userId, 'purchase_order_received', 'purchase_order', $id);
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
