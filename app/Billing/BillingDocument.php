<?php

declare(strict_types=1);

namespace TallerApp\Billing;

use PDO;
use TallerApp\Settings\Settings;
use TallerApp\Support\ValidationException;
use TallerApp\WorkOrders\WorkOrderRepository;

/** Utilidades comunes a presupuestos y facturas. */
final class BillingDocument
{
    public const ITEM_TYPES = ['labor' => 'Mano de obra', 'part' => 'Pieza', 'other' => 'Otro'];

    /**
     * Copia de las líneas actuales de una orden (mano de obra y piezas).
     * @return list<array{item_type:string, description:string, quantity:float, unit_amount:float, task_id:?int, part_line_id:?int}>
     */
    public static function linesFromWorkOrder(PDO $db, int $workOrderId): array
    {
        $lines = [];
        foreach (WorkOrderRepository::tasks($db, $workOrderId) as $t) {
            $lines[] = [
                'item_type' => 'labor', 'description' => $t['description'], 'quantity' => (float) $t['labor_hours'],
                'unit_amount' => (float) $t['hourly_rate'], 'task_id' => (int) $t['id'], 'part_line_id' => null,
            ];
        }
        foreach (WorkOrderRepository::parts($db, $workOrderId) as $p) {
            $lines[] = [
                'item_type' => 'part', 'description' => $p['description'], 'quantity' => (float) $p['quantity'],
                'unit_amount' => (float) $p['unit_sale_price'], 'task_id' => null, 'part_line_id' => (int) $p['id'],
            ];
        }
        // Las líneas con cantidad 0 (p. ej. 0 horas) no se pueden guardar: se omiten.
        $lines = array_values(array_filter($lines, static fn ($l) => $l['quantity'] > 0));
        if (!$lines) {
            throw ValidationException::single('La orden no tiene mano de obra ni piezas. Añádelas antes de generar el documento.');
        }

        return $lines;
    }

    /** @return array{subtotal:float, vat_rate:float, vat_amount:float, total:float} */
    public static function totals(array $lines, ?float $vatRate = null): array
    {
        $vatRate ??= Settings::float('default_vat_rate', 21);
        $subtotal = 0.0;
        foreach ($lines as $line) {
            $subtotal += round($line['quantity'] * $line['unit_amount'], 2);
        }
        $subtotal = round($subtotal, 2);
        $vat = round($subtotal * $vatRate / 100, 2);

        return ['subtotal' => $subtotal, 'vat_rate' => $vatRate, 'vat_amount' => $vat, 'total' => round($subtotal + $vat, 2)];
    }

    /** Cabecera con los datos del taller y del cliente. */
    public static function renderParties(array $client): string
    {
        $w = Settings::all();
        $workshop = '<strong>' . e($w['workshop_name'] ?? 'Taller') . '</strong>';
        foreach (['workshop_tax_id' => 'NIF: ', 'workshop_address' => '', 'workshop_phone' => 'Tel. ', 'workshop_email' => ''] as $key => $prefix) {
            if (!empty($w[$key])) {
                $workshop .= '<br>' . e($prefix . $w[$key]);
            }
        }
        $customer = '<strong>' . e(trim($client['first_name'] . ' ' . $client['last_name'])) . '</strong>';
        if (!empty($client['document_number'])) {
            $customer .= '<br>NIF: ' . e($client['document_number']);
        }
        if (!empty($client['address'])) {
            $customer .= '<br>' . e(trim($client['address'] . ' ' . ($client['postal_code'] ?? '')));
        }
        $customer .= '<br>Tel. ' . e($client['phone']);

        return '<div class="doc-parties"><div><h3>Taller</h3>' . $workshop . '</div><div><h3>Cliente</h3>' . $customer . '</div></div>';
    }

    public static function renderItems(array $items, array $totals): string
    {
        $html = '<div class="table-wrap" style="border:0"><table><thead><tr><th>Concepto</th><th>Tipo</th><th class="num">Cantidad</th>'
            . '<th class="num">Precio</th><th class="num">Importe</th></tr></thead><tbody>';
        foreach ($items as $item) {
            $html .= '<tr><td>' . e($item['description']) . '</td><td class="muted">' . e(self::ITEM_TYPES[$item['item_type']] ?? $item['item_type']) . '</td>'
                . '<td class="num">' . qty($item['quantity']) . ($item['item_type'] === 'labor' ? ' h' : '') . '</td>'
                . '<td class="num">' . money($item['unit_amount']) . '</td><td class="num">' . money($item['line_amount']) . '</td></tr>';
        }
        $html .= '</tbody></table></div><div class="totals">'
            . '<div><span>Base imponible</span><span>' . money($totals['subtotal']) . '</span></div>'
            . '<div><span>IVA ' . qty($totals['vat_rate']) . ' %</span><span>' . money($totals['vat_amount']) . '</span></div>'
            . '<div class="grand"><span>Total</span><span>' . money($totals['total']) . '</span></div></div>';

        return $html;
    }

    private function __construct()
    {
    }
}
