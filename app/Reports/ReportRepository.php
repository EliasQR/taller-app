<?php

declare(strict_types=1);

namespace TallerApp\Reports;

use PDO;

/** Cifras para la página de informes. Fechas en formato Y-m-d, ambas incluidas. */
final class ReportRepository
{
    public static function summary(PDO $db, string $from, string $to): array
    {
        $one = static function (string $sql, array $params) use ($db): float {
            $statement = $db->prepare($sql);
            $statement->execute($params);

            return (float) $statement->fetchColumn();
        };
        $range = [$from, $to];
        $rangeDt = [$from . ' 00:00:00', $to];

        $invoiced = $one('SELECT COALESCE(SUM(subtotal), 0) FROM invoices WHERE issued_on BETWEEN ? AND ?', $range);
        $invoiceCount = $one('SELECT COUNT(*) FROM invoices WHERE issued_on BETWEEN ? AND ?', $range);

        return [
            'invoiced' => $invoiced,
            'invoiced_with_vat' => $one('SELECT COALESCE(SUM(total), 0) FROM invoices WHERE issued_on BETWEEN ? AND ?', $range),
            'invoice_count' => $invoiceCount,
            'average_ticket' => $invoiceCount > 0 ? $invoiced / $invoiceCount : 0,
            'collected' => $one('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= ? AND paid_at < DATE_ADD(?, INTERVAL 1 DAY)', $rangeDt),
            'orders_received' => $one('SELECT COUNT(*) FROM work_orders WHERE received_at >= ? AND received_at < DATE_ADD(?, INTERVAL 1 DAY)', $rangeDt),
            'orders_delivered' => $one('SELECT COUNT(*) FROM work_orders WHERE delivered_at >= ? AND delivered_at < DATE_ADD(?, INTERVAL 1 DAY)', $rangeDt),
            'outstanding' => (float) $db->query('SELECT COALESCE(SUM(total), 0) - COALESCE((SELECT SUM(amount) FROM payments), 0) FROM invoices')->fetchColumn(),
        ];
    }

    /** Facturación (base imponible) de los últimos 12 meses, incluido el actual. @return array<string,float> 'Y-m' => importe */
    public static function monthly(PDO $db): array
    {
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -{$i} month"))] = 0.0;
        }
        $statement = $db->prepare(
            "SELECT DATE_FORMAT(issued_on, '%Y-%m') AS m, SUM(subtotal) AS total FROM invoices
             WHERE issued_on >= ? GROUP BY m"
        );
        $statement->execute([array_key_first($months) . '-01']);
        foreach ($statement as $row) {
            if (isset($months[$row['m']])) {
                $months[$row['m']] = (float) $row['total'];
            }
        }

        return $months;
    }

    public static function topParts(PDO $db, string $from, string $to, int $limit = 10): array
    {
        $statement = $db->prepare(
            'SELECT p.id, p.name, p.reference_code, SUM(wp.quantity) AS quantity, SUM(wp.line_amount) AS amount
             FROM work_order_parts wp JOIN parts p ON p.id = wp.part_id
             WHERE wp.created_at >= ? AND wp.created_at < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY p.id, p.name, p.reference_code ORDER BY amount DESC LIMIT ' . (int) $limit
        );
        $statement->execute([$from . ' 00:00:00', $to]);

        return $statement->fetchAll();
    }

    public static function topClients(PDO $db, string $from, string $to, int $limit = 10): array
    {
        $statement = $db->prepare(
            "SELECT c.id, CONCAT_WS(' ', c.first_name, c.last_name) AS name, COUNT(i.id) AS invoices, SUM(i.subtotal) AS amount
             FROM invoices i JOIN clients c ON c.id = i.client_id
             WHERE i.issued_on BETWEEN ? AND ?
             GROUP BY c.id, c.first_name, c.last_name ORDER BY amount DESC LIMIT " . (int) $limit
        );
        $statement->execute([$from, $to]);

        return $statement->fetchAll();
    }

    public static function laborByMechanic(PDO $db, string $from, string $to): array
    {
        $statement = $db->prepare(
            "SELECT COALESCE(u.name, 'Sin asignar') AS name, SUM(t.labor_hours) AS hours, SUM(t.labor_amount) AS amount
             FROM work_order_tasks t JOIN work_orders w ON w.id = t.work_order_id LEFT JOIN users u ON u.id = w.assigned_user_id
             WHERE t.created_at >= ? AND t.created_at < DATE_ADD(?, INTERVAL 1 DAY)
             GROUP BY u.id, u.name ORDER BY hours DESC"
        );
        $statement->execute([$from . ' 00:00:00', $to]);

        return $statement->fetchAll();
    }

    public static function paymentsByMethod(PDO $db, string $from, string $to): array
    {
        $statement = $db->prepare(
            'SELECT payment_method, COUNT(*) AS count, SUM(amount) AS amount FROM payments
             WHERE paid_at >= ? AND paid_at < DATE_ADD(?, INTERVAL 1 DAY) GROUP BY payment_method ORDER BY amount DESC'
        );
        $statement->execute([$from . ' 00:00:00', $to]);

        return $statement->fetchAll();
    }

    private function __construct()
    {
    }
}
