<?php

declare(strict_types=1);

namespace TallerApp\Notifications;

use PDO;
use TallerApp\Users\UserPreferences;

/** Avisos de la campana: cuenta de cosas pendientes según las preferencias del usuario. */
final class NotificationService
{
    /**
     * @return list<array{type:string, level:string, label:string, count:int, url:string}>
     */
    public static function forUser(PDO $db, array $prefs): array
    {
        $enabled = UserPreferences::list($prefs, 'notify_types');
        $queries = [
            'appointments_soon' => [
                "SELECT COUNT(*) FROM appointments a JOIN appointment_statuses s ON s.id = a.status_id
                 WHERE s.code IN ('pending','confirmed') AND a.scheduled_at BETWEEN NOW() AND NOW() + INTERVAL 30 MINUTE",
                'cita en menos de 30 min', 'citas en menos de 30 min', 'private/appointments.php',
            ],
            'appointments_today' => [
                "SELECT COUNT(*) FROM appointments a JOIN appointment_statuses s ON s.id = a.status_id
                 WHERE s.code IN ('pending','confirmed') AND DATE(a.scheduled_at) = CURDATE() AND a.scheduled_at >= NOW()",
                'cita pendiente hoy', 'citas pendientes hoy', 'private/appointments.php',
            ],
            'ready' => [
                "SELECT COUNT(*) FROM work_orders w JOIN work_order_statuses s ON s.id = w.status_id WHERE s.code = 'finished'",
                'vehículo listo para entregar', 'vehículos listos para entregar', 'private/work-orders.php?status=finished',
            ],
            'low_stock' => [
                'SELECT COUNT(*) FROM parts WHERE current_stock <= minimum_stock',
                'pieza por reponer', 'piezas por reponer', 'private/inventory.php?low=1',
            ],
            'unpaid' => [
                "SELECT COUNT(*) FROM invoices i JOIN invoice_statuses s ON s.id = i.status_id WHERE s.code <> 'paid'",
                'factura por cobrar', 'facturas por cobrar', 'private/invoices.php?status=unpaid',
            ],
            'quotes_sent' => [
                "SELECT COUNT(*) FROM quotes q JOIN quote_statuses s ON s.id = q.status_id WHERE s.code = 'sent'",
                'presupuesto sin respuesta', 'presupuestos sin respuesta', 'private/quotes.php?status=sent',
            ],
        ];

        $items = [];
        foreach ($queries as $type => [$sql, $one, $many, $path]) {
            if (!in_array($type, $enabled, true)) {
                continue;
            }
            $count = (int) $db->query($sql)->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'type' => $type, 'level' => UserPreferences::levelOf($type),
                    'label' => $count . ' ' . ($count === 1 ? $one : $many), 'count' => $count, 'url' => url($path),
                ];
            }
        }

        return $items;
    }

    private function __construct()
    {
    }
}
