<?php

declare(strict_types=1);

namespace TallerApp\Billing;

use PDO;
use TallerApp\Activity\ActivityLogger;
use TallerApp\Support\ValidationException;
use TallerApp\WorkOrders\WorkOrderService;

/** Facturas (una por orden de trabajo) y sus cobros. */
final class InvoiceService
{
    public const PAYMENT_METHODS = [
        'efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'bizum' => 'Bizum', 'otro' => 'Otro',
    ];

    private const SELECT = "SELECT i.*, s.code AS status_code, s.name AS status_name,
            CONCAT_WS(' ', c.first_name, c.last_name) AS client_name, c.phone AS client_phone,
            w.work_order_number, v.registration_plate, CONCAT_WS(' ', v.make, v.model) AS vehicle_name,
            (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.invoice_id = i.id) AS paid
        FROM invoices i JOIN invoice_statuses s ON s.id = i.status_id
        JOIN clients c ON c.id = i.client_id
        LEFT JOIN work_orders w ON w.id = i.work_order_id
        LEFT JOIN vehicles v ON v.id = w.vehicle_id";

    public static function createFromWorkOrder(PDO $db, int $workOrderId, int $userId): int
    {
        $existing = $db->prepare('SELECT id FROM invoices WHERE work_order_id = ? LIMIT 1');
        $existing->execute([$workOrderId]);
        if ($existing->fetchColumn()) {
            throw ValidationException::single('Esta orden ya tiene factura.');
        }
        $order = $db->prepare('SELECT client_id FROM work_orders WHERE id = ?');
        $order->execute([$workOrderId]);
        $clientId = $order->fetchColumn();
        if (!$clientId) {
            throw ValidationException::single('La orden no existe.');
        }
        $lines = BillingDocument::linesFromWorkOrder($db, $workOrderId);
        $totals = BillingDocument::totals($lines);
        $quote = $db->prepare("SELECT q.id FROM quotes q JOIN quote_statuses s ON s.id = q.status_id WHERE q.work_order_id = ? AND s.code = 'accepted' ORDER BY q.version DESC LIMIT 1");
        $quote->execute([$workOrderId]);
        $quoteId = $quote->fetchColumn() ?: null;

        $db->beginTransaction();
        try {
            // Bloqueo de la orden: dos peticiones a la vez (doble clic) no pueden crear dos facturas.
            $db->prepare('SELECT id FROM work_orders WHERE id = ? FOR UPDATE')->execute([$workOrderId]);
            $again = $db->prepare('SELECT id FROM invoices WHERE work_order_id = ? LIMIT 1');
            $again->execute([$workOrderId]);
            if ($again->fetchColumn()) {
                throw ValidationException::single('Esta orden ya tiene factura.');
            }
            $number = WorkOrderService::nextNumber($db, \TallerApp\Settings\Settings::get('number_prefix_invoice', 'F'), 'invoices', 'invoice_number',
                (int) \TallerApp\Settings\Settings::get('number_start_invoice', '1'));
            $db->prepare(
                "INSERT INTO invoices (invoice_number, work_order_id, quote_id, client_id, status_id, issued_on, subtotal, vat_rate, vat_amount, total, created_by_user_id)
                 SELECT ?, ?, ?, ?, id, CURDATE(), ?, ?, ?, ?, ? FROM invoice_statuses WHERE code = 'pending'"
            )->execute([$number, $workOrderId, $quoteId, $clientId, $totals['subtotal'], $totals['vat_rate'], $totals['vat_amount'], $totals['total'], $userId]);
            $id = (int) $db->lastInsertId();
            $insert = $db->prepare('INSERT INTO invoice_items (invoice_id, item_type, description, quantity, unit_amount) VALUES (?, ?, ?, ?, ?)');
            foreach ($lines as $line) {
                $insert->execute([$id, $line['item_type'], $line['description'], $line['quantity'], $line['unit_amount']]);
            }
            ActivityLogger::log($db, $userId, 'invoice_created', 'invoice', $id);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    /** @param array{status?:string, q?:string, from?:string, to?:string} $filters */
    public static function search(PDO $db, array $filters = []): array
    {
        $where = [];
        $params = [];
        if (($filters['status'] ?? '') === 'unpaid') {
            $where[] = "s.code <> 'paid'";
        } elseif (!empty($filters['status'])) {
            $where[] = 's.code = :status';
            $params['status'] = $filters['status'];
        }
        if (!empty($filters['q'])) {
            $where[] = "CONCAT_WS(' ', i.invoice_number, c.first_name, c.last_name, c.document_number, v.registration_plate, w.work_order_number) LIKE :q";
            $params['q'] = '%' . $filters['q'] . '%';
        }
        if (!empty($filters['from'])) {
            $where[] = 'i.issued_on >= :from';
            $params['from'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where[] = 'i.issued_on <= :to';
            $params['to'] = $filters['to'];
        }
        $statement = $db->prepare(self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY i.issued_on DESC, i.id DESC LIMIT 300');
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public static function find(PDO $db, int $id): ?array
    {
        $statement = $db->prepare(self::SELECT . ' WHERE i.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return $row ?: null;
    }

    public static function items(PDO $db, int $invoiceId): array
    {
        $statement = $db->prepare('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY FIELD(item_type, \'labor\', \'part\', \'other\'), id');
        $statement->execute([$invoiceId]);

        return $statement->fetchAll();
    }

    public static function payments(PDO $db, int $invoiceId): array
    {
        $statement = $db->prepare('SELECT p.*, u.name AS user_name FROM payments p JOIN users u ON u.id = p.registered_by_user_id WHERE p.invoice_id = ? ORDER BY p.paid_at, p.id');
        $statement->execute([$invoiceId]);

        return $statement->fetchAll();
    }

    public static function addPayment(PDO $db, array $invoice, float $amount, string $paidAt, string $method, ?string $reference, ?string $notes, int $userId): void
    {
        $pending = round((float) $invoice['total'] - (float) $invoice['paid'], 2);
        if ($amount <= 0) {
            throw ValidationException::single('El importe debe ser mayor que cero.', 'amount');
        }
        if ($amount - $pending > 0.004) {
            throw ValidationException::single('El importe supera lo pendiente (' . money($pending) . ').', 'amount');
        }
        if (!isset(self::PAYMENT_METHODS[$method])) {
            throw ValidationException::single('Elige una forma de pago.', 'payment_method');
        }
        $db->beginTransaction();
        try {
            // Bloqueo de la factura y pendiente recalculado: dos cobros a la vez no pueden pasarse del total.
            $lock = $db->prepare('SELECT total, (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE invoice_id = invoices.id) AS paid FROM invoices WHERE id = ? FOR UPDATE');
            $lock->execute([$invoice['id']]);
            $current = $lock->fetch();
            if (!$current || $amount - round((float) $current['total'] - (float) $current['paid'], 2) > 0.004) {
                throw ValidationException::single('El importe supera lo pendiente. Recarga la página: puede que alguien haya registrado otro cobro.', 'amount');
            }
            $db->prepare(
                'INSERT INTO payments (invoice_id, amount, paid_at, payment_method, reference, notes, registered_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$invoice['id'], $amount, $paidAt, $method, $reference, $notes, $userId]);
            self::refreshStatus($db, (int) $invoice['id']);
            ActivityLogger::log($db, $userId, 'payment_registered', 'invoice', (int) $invoice['id']);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public static function deletePayment(PDO $db, int $invoiceId, int $paymentId, int $userId): void
    {
        $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM payments WHERE id = ? AND invoice_id = ?')->execute([$paymentId, $invoiceId]);
            self::refreshStatus($db, $invoiceId);
            ActivityLogger::log($db, $userId, 'payment_deleted', 'invoice', $invoiceId);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /** Pendiente / Pago parcial / Pagado según lo cobrado. */
    private static function refreshStatus(PDO $db, int $invoiceId): void
    {
        $db->prepare(
            "UPDATE invoices i SET status_id = (SELECT id FROM invoice_statuses WHERE code = (
                SELECT CASE WHEN paid >= i.total - 0.004 THEN 'paid' WHEN paid > 0 THEN 'partial_payment' ELSE 'pending' END
                FROM (SELECT COALESCE(SUM(amount), 0) AS paid FROM payments WHERE invoice_id = ?) x))
             WHERE i.id = ?"
        )->execute([$invoiceId, $invoiceId]);
    }

    public static function updateNotes(PDO $db, int $invoiceId, ?string $notes, int $userId): void
    {
        $db->prepare('UPDATE invoices SET notes = ? WHERE id = ?')->execute([$notes, $invoiceId]);
        ActivityLogger::log($db, $userId, 'invoice_updated', 'invoice', $invoiceId);
    }

    private function __construct()
    {
    }
}
