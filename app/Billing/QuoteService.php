<?php

declare(strict_types=1);

namespace TallerApp\Billing;

use PDO;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Settings\Settings;
use TallerApp\Support\ValidationException;

/** Presupuestos: copia fija de las líneas de una orden en un momento dado (versión 1, 2, …). */
final class QuoteService
{
    public const STATUS_FLOW = [
        'draft' => ['sent' => 'Marcar como enviado', 'accepted' => 'Aceptado por el cliente', 'rejected' => 'Rechazado'],
        'sent' => ['accepted' => 'Aceptado por el cliente', 'rejected' => 'Rechazado'],
        'accepted' => [],
        'rejected' => [],
    ];

    private const SELECT = "SELECT q.*, s.code AS status_code, s.name AS status_name, w.work_order_number, w.client_id,
            CONCAT_WS(' ', c.first_name, c.last_name) AS client_name, v.registration_plate, CONCAT_WS(' ', v.make, v.model) AS vehicle_name
        FROM quotes q JOIN quote_statuses s ON s.id = q.status_id
        JOIN work_orders w ON w.id = q.work_order_id
        JOIN clients c ON c.id = w.client_id
        JOIN vehicles v ON v.id = w.vehicle_id";

    public static function createFromWorkOrder(PDO $db, int $workOrderId, int $userId): int
    {
        $lines = BillingDocument::linesFromWorkOrder($db, $workOrderId);
        $totals = BillingDocument::totals($lines);
        $validDays = max(1, (int) Settings::get('quote_valid_days', '15'));

        $db->beginTransaction();
        try {
            $version = $db->prepare('SELECT COALESCE(MAX(version), 0) + 1 FROM quotes WHERE work_order_id = ? FOR UPDATE');
            $version->execute([$workOrderId]);
            $version = (int) $version->fetchColumn();

            $db->prepare(
                "INSERT INTO quotes (work_order_id, version, status_id, issued_at, valid_until, subtotal, vat_rate, vat_amount, total, created_by_user_id)
                 SELECT ?, ?, id, NOW(), DATE_ADD(CURDATE(), INTERVAL ? DAY), ?, ?, ?, ?, ? FROM quote_statuses WHERE code = 'draft'"
            )->execute([$workOrderId, $version, $validDays, $totals['subtotal'], $totals['vat_rate'], $totals['vat_amount'], $totals['total'], $userId]);
            $id = (int) $db->lastInsertId();

            $insert = $db->prepare(
                'INSERT INTO quote_items (quote_id, item_type, description, quantity, unit_amount, source_work_order_task_id, source_work_order_part_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $insert->execute([$id, $line['item_type'], $line['description'], $line['quantity'], $line['unit_amount'], $line['task_id'], $line['part_line_id']]);
            }
            ActivityLogger::log($db, $userId, 'quote_created', 'quote', $id);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    public static function search(PDO $db, string $status = ''): array
    {
        $statement = $db->prepare(self::SELECT . ($status !== '' ? ' WHERE s.code = ?' : '') . ' ORDER BY q.created_at DESC LIMIT 200');
        $statement->execute($status !== '' ? [$status] : []);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(self::SELECT . ' WHERE q.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    public static function items(PDO $db, int $quoteId): array
    {
        $statement = $db->prepare('SELECT * FROM quote_items WHERE quote_id = ? ORDER BY FIELD(item_type, \'labor\', \'part\', \'other\'), id');
        $statement->execute([$quoteId]);

        return $statement->fetchAll();
    }

    public static function setStatus(PDO $db, array $quote, string $code, int $userId): void
    {
        if (!isset(self::STATUS_FLOW[$quote['status_code']][$code])) {
            throw ValidationException::single('Ese cambio de estado no está permitido.');
        }
        $db->prepare('UPDATE quotes SET status_id = (SELECT id FROM quote_statuses WHERE code = ?) WHERE id = ?')->execute([$code, $quote['id']]);
        ActivityLogger::log($db, $userId, 'quote_' . $code, 'quote', (int) $quote['id']);
    }

    private function __construct()
    {
    }
}
