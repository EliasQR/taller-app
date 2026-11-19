<?php

declare(strict_types=1);

namespace TallerApp\WorkOrders;

use PDO;

/** Consultas de órdenes de trabajo (las operaciones que modifican datos están en WorkOrderService). */
final class WorkOrderRepository
{
    private const SELECT = "SELECT w.*, s.code AS status_code, s.name AS status_name, s.is_terminal,
            v.registration_plate, CONCAT_WS(' ', v.make, v.model) AS vehicle_name,
            CONCAT_WS(' ', c.first_name, c.last_name) AS client_name, c.phone AS client_phone,
            u.name AS assigned_name,
            (SELECT COALESCE(SUM(t.labor_amount), 0) FROM work_order_tasks t WHERE t.work_order_id = w.id) AS labor_total,
            (SELECT COALESCE(SUM(p.line_amount), 0) FROM work_order_parts p WHERE p.work_order_id = w.id) AS parts_total
        FROM work_orders w
        JOIN work_order_statuses s ON s.id = w.status_id
        JOIN vehicles v ON v.id = w.vehicle_id
        JOIN clients c ON c.id = w.client_id
        LEFT JOIN users u ON u.id = w.assigned_user_id";

    /**
     * @param array{status?:string, q?:string, client_id?:int, vehicle_id?:int, open?:bool} $filters
     */
    public static function search(PDO $db, array $filters = [], int $limit = 200): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['open'])) {
            $where[] = 's.is_terminal = 0';
        }
        if (!empty($filters['status'])) {
            $where[] = 's.code = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['client_id'])) {
            $where[] = 'w.client_id = :client_id';
            $params['client_id'] = $filters['client_id'];
        }
        if (!empty($filters['vehicle_id'])) {
            $where[] = 'w.vehicle_id = :vehicle_id';
            $params['vehicle_id'] = $filters['vehicle_id'];
        }
        if (!empty($filters['q'])) {
            // Con prepares nativos cada marcador solo puede aparecer una vez.
            $where[] = "(REPLACE(v.registration_plate, '-', '') LIKE :plate
                         OR CONCAT_WS(' ', w.work_order_number, c.first_name, c.last_name, c.phone, v.make, v.model, w.customer_reason) LIKE :q)";
            $params['q'] = '%' . $filters['q'] . '%';
            $params['plate'] = '%' . str_replace(['-', ' '], '', $filters['q']) . '%';
        }
        $sql = self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY s.is_terminal, w.received_at DESC LIMIT ' . (int) $limit;
        $statement = $db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(self::SELECT . ' WHERE w.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    public static function tasks(PDO $db, int $workOrderId): array
    {
        $statement = $db->prepare('SELECT * FROM work_order_tasks WHERE work_order_id = ? ORDER BY id');
        $statement->execute([$workOrderId]);

        return $statement->fetchAll();
    }

    public static function parts(PDO $db, int $workOrderId): array
    {
        $statement = $db->prepare(
            'SELECT wp.*, p.reference_code FROM work_order_parts wp JOIN parts p ON p.id = wp.part_id
             WHERE wp.work_order_id = ? ORDER BY wp.id'
        );
        $statement->execute([$workOrderId]);

        return $statement->fetchAll();
    }

    /** @return array<string,array{id:int,code:string,name:string,is_terminal:int}> por código */
    public static function statuses(PDO $db): array
    {
        $statuses = [];
        foreach ($db->query('SELECT id, code, name, is_terminal FROM work_order_statuses ORDER BY display_order') as $row) {
            $statuses[$row['code']] = $row;
        }

        return $statuses;
    }

    /** Estados a los que se puede pasar desde el estado indicado. */
    /**
     * Flujo corto (Administración › Funcionamiento): Recibido → En reparación → Terminado → Entregado,
     * con «Esperando piezas» si hace falta. Las órdenes que ya estén en otro estado pueden seguir adelante.
     */
    public const SHORT_FLOW = [
        'received' => ['in_repair'],
        'diagnosis' => ['in_repair'],
        'quotation' => ['in_repair'],
        'awaiting_approval' => ['in_repair'],
        'awaiting_parts' => ['in_repair'],
        'in_repair' => ['awaiting_parts', 'finished'],
        'testing' => ['finished'],
        'finished' => ['delivered'],
    ];

    public static function shortFlow(): bool
    {
        return \TallerApp\Settings\Settings::get('status_flow', 'full') === 'short';
    }

    public static function nextStatuses(PDO $db, int $statusId): array
    {
        if (self::shortFlow()) {
            $current = $db->prepare('SELECT code FROM work_order_statuses WHERE id = ?');
            $current->execute([$statusId]);
            $targets = self::SHORT_FLOW[(string) $current->fetchColumn()] ?? null;
            if ($targets === null) {
                return []; // estado final (entregado o cancelado)
            }
            $targets[] = 'cancelled';
            $statement = $db->prepare(
                'SELECT id, code, name FROM work_order_statuses WHERE code IN (' . implode(',', array_fill(0, count($targets), '?')) . ') ORDER BY display_order'
            );
            $statement->execute($targets);

            return array_map(static fn (array $s) => $s + [
                'requires_confirmation' => in_array($s['code'], ['delivered', 'cancelled'], true) ? 1 : 0,
                'required_action_code' => match ($s['code']) {
                    'delivered' => 'vehicle_handover',
                    'cancelled' => 'cancellation_reason',
                    default => null,
                },
            ], $statement->fetchAll());
        }

        $statement = $db->prepare(
            'SELECT s.id, s.code, s.name, t.requires_confirmation, t.required_action_code
             FROM work_order_status_transitions t JOIN work_order_statuses s ON s.id = t.to_status_id
             WHERE t.from_status_id = ? ORDER BY s.display_order'
        );
        $statement->execute([$statusId]);

        return $statement->fetchAll();
    }

    public static function total(array $order): float
    {
        return (float) $order['labor_total'] + (float) $order['parts_total'];
    }

    private function __construct()
    {
    }
}
