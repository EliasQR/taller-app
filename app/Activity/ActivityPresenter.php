<?php

declare(strict_types=1);

namespace TallerApp\Activity;

use PDO;

/**
 * Convierte las filas de activity_log en frases legibles («Creó la factura F-2026-0003»)
 * con enlace a la ficha cuando todavía existe.
 */
final class ActivityPresenter
{
    /** Tipos de acción para el filtro: código => [nombre, prefijos de acción] */
    public const CATEGORIES = [
        'orders' => ['Órdenes de trabajo', ['work_order_']],
        'billing' => ['Presupuestos, facturas y cobros', ['quote_', 'invoice_', 'payment_']],
        'clients' => ['Clientes y vehículos', ['client_', 'vehicle_']],
        'stock' => ['Almacén y proveedores', ['part_', 'supplier_', 'purchase_order_']],
        'appointments' => ['Citas', ['appointment_']],
        'files' => ['Fotos y documentos', ['file_']],
        'access' => ['Accesos y seguridad', ['login_', 'logout', 'password_', 'admin_mode_', 'session', 'sessions_']],
        'admin' => ['Usuarios, ajustes y copias', ['user_', 'profile_', 'settings_', 'first_administrator', 'backup_']],
    ];

    private const LABELS = [
        'login_success' => 'Inició sesión',
        'login_failed' => 'Intento de acceso fallido',
        'logout' => 'Cerró sesión',
        'login_unblocked' => 'Desbloqueó un acceso bloqueado',
        'password_reset_requested' => 'Pidió recuperar su contraseña',
        'password_reset_completed' => 'Recuperó su contraseña',
        'password_changed' => 'Cambió su contraseña',
        'profile_updated' => 'Actualizó su perfil',
        'admin_mode_on' => 'Entró en el modo administración',
        'admin_mode_off' => 'Volvió al modo taller',
        'admin_mode_failed' => 'Contraseña incorrecta al entrar en el modo administración',
        'session_closed' => 'Cerró la sesión de',
        'sessions_closed_all' => 'Cerró todas las sesiones abiertas (menos la suya)',
        'settings_updated' => 'Cambió los ajustes del taller',
        'backup_downloaded' => 'Descargó una copia de seguridad',
        'first_administrator_created' => 'Creó el primer administrador',
        'user_created' => 'Creó el usuario',
        'user_updated' => 'Modificó el usuario',
        'work_order_created' => 'Abrió la orden',
        'work_order_updated' => 'Modificó la orden',
        'quote_created' => 'Creó un presupuesto de la orden',
        'invoice_created' => 'Emitió la factura',
        'invoice_updated' => 'Modificó las notas de la factura',
        'payment_registered' => 'Registró un cobro en la factura',
        'payment_deleted' => 'Eliminó un cobro de la factura',
        'client_created' => 'Dio de alta al cliente',
        'client_updated' => 'Modificó el cliente',
        'client_deleted' => 'Eliminó un cliente',
        'vehicle_created' => 'Dio de alta el vehículo',
        'vehicle_updated' => 'Modificó el vehículo',
        'vehicle_deleted' => 'Eliminó un vehículo',
        'part_created' => 'Dio de alta la pieza',
        'part_updated' => 'Modificó la pieza',
        'part_deleted' => 'Eliminó una pieza',
        'supplier_created' => 'Dio de alta el proveedor',
        'supplier_updated' => 'Modificó el proveedor',
        'supplier_deleted' => 'Eliminó un proveedor',
        'purchase_order_created' => 'Creó el pedido a proveedor',
        'purchase_order_ordered' => 'Marcó como pedido el pedido a proveedor',
        'purchase_order_received' => 'Recibió el pedido a proveedor',
        'purchase_order_cancelled' => 'Canceló el pedido a proveedor',
        'appointment_created' => 'Creó la cita',
        'appointment_updated' => 'Modificó la cita',
        'appointment_deleted' => 'Eliminó una cita',
        'file_uploaded' => 'Subió un archivo a',
        'file_deleted' => 'Eliminó un archivo de',
    ];

    /** Dónde se ve cada tipo de registro y cómo se nombra. */
    private const ENTITIES = [
        'work_order' => ['work_orders', "work_order_number", 'private/work-order.php', 'la orden'],
        'invoice' => ['invoices', 'invoice_number', 'private/invoice.php', 'la factura'],
        'quote' => ['quotes q JOIN work_orders w ON w.id = q.work_order_id', "CONCAT(w.work_order_number, ' v', q.version)", 'private/quote.php', 'el presupuesto'],
        'client' => ['clients', "CONCAT(first_name, ' ', last_name)", 'private/client.php', 'el cliente'],
        'vehicle' => ['vehicles', 'registration_plate', 'private/vehicle.php', 'el vehículo'],
        'part' => ['parts', 'name', 'private/part.php', 'la pieza'],
        'supplier' => ['suppliers', 'name', 'private/supplier-form.php', 'el proveedor'],
        'purchase_order' => ['purchase_orders', "CONCAT('Pedido nº ', id)", 'private/purchase-order.php', 'el pedido'],
        'appointment' => ['appointments', "DATE_FORMAT(scheduled_at, '%d/%m/%Y %H:%i')", 'private/appointment-form.php', 'la cita'],
        'user' => ['users', "TRIM(CONCAT(name, ' ', COALESCE(surname, '')))", 'private/user-form.php', 'el usuario'],
    ];

    /** Frase de la acción. $statusNames traduce los códigos de estado (órdenes, citas, presupuestos…). */
    public static function label(string $action, array $statusNames = []): string
    {
        if (isset(self::LABELS[$action])) {
            return self::LABELS[$action];
        }
        foreach (['work_order_status_' => 'Pasó la orden a «%s»:', 'appointment_' => 'Cambió la cita a «%s»:', 'quote_' => 'Marcó el presupuesto como «%s»:', 'purchase_order_' => 'Cambió el pedido a «%s»:'] as $prefix => $text) {
            if (str_starts_with($action, $prefix)) {
                $code = substr($action, strlen($prefix));

                return sprintf($text, $statusNames[$prefix][$code] ?? $code);
            }
        }

        return ucfirst(str_replace('_', ' ', $action));
    }

    /** Condición SQL (y parámetros) para filtrar por tipo de acción. @return array{0:string,1:list<string>} */
    public static function categoryWhere(string $category): array
    {
        $prefixes = self::CATEGORIES[$category][1] ?? [];
        if (!$prefixes) {
            return ['1 = 1', []];
        }

        return ['(' . implode(' OR ', array_fill(0, count($prefixes), 'a.action LIKE ?')) . ')', array_map(static fn ($p) => $p . '%', $prefixes)];
    }

    /**
     * Añade a cada fila 'text' (frase), 'target' (nombre del registro) y 'href' (enlace, si existe).
     */
    public static function describe(PDO $db, array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (isset(self::ENTITIES[$row['entity_type']]) && (int) $row['entity_id'] > 0) {
                $ids[$row['entity_type']][(int) $row['entity_id']] = true;
            }
        }
        $names = [];
        foreach ($ids as $type => $set) {
            [$table, $nameSql] = self::ENTITIES[$type];
            $alias = str_contains($table, ' q ') ? 'q.id' : 'id';
            $list = array_keys($set);
            $statement = $db->prepare("SELECT {$alias} AS id, {$nameSql} AS name FROM {$table} WHERE {$alias} IN (" . implode(',', array_fill(0, count($list), '?')) . ')');
            $statement->execute($list);
            foreach ($statement as $r) {
                $names[$type][(int) $r['id']] = (string) $r['name'];
            }
        }
        $statusNames = self::statusNames($db);

        foreach ($rows as &$row) {
            $type = $row['entity_type'];
            $id = (int) $row['entity_id'];
            $row['text'] = self::label((string) $row['action'], $statusNames);
            $row['target'] = null;
            $row['href'] = null;
            if (!isset(self::ENTITIES[$type]) || $id < 1) {
                continue;
            }
            $self = $type === 'user' && (int) $row['user_id'] === $id;
            if ($self && !in_array($row['action'], ['user_created', 'user_updated'], true)) {
                continue; // «Inició sesión», «Cambió su contraseña»…: el registro es la propia persona
            }
            if (isset($names[$type][$id])) {
                $row['target'] = $names[$type][$id];
                $row['href'] = url(self::ENTITIES[$type][2], ['id' => $id]);
            } elseif (!str_ends_with((string) $row['action'], '_deleted')) {
                $row['target'] = self::ENTITIES[$type][3] . ' nº ' . $id . ' (ya no existe)';
            }
            if (str_starts_with((string) $row['action'], 'file_') && $row['target'] !== null) {
                $row['target'] = self::ENTITIES[$type][3] . ' ' . $row['target'];
            }
        }

        return $rows;
    }

    /** @return array<string, array<string,string>> */
    private static function statusNames(PDO $db): array
    {
        $map = ['work_order_status_' => 'work_order_statuses', 'appointment_' => 'appointment_statuses', 'quote_' => 'quote_statuses', 'purchase_order_' => 'purchase_order_statuses'];
        $out = [];
        foreach ($map as $prefix => $table) {
            try {
                $out[$prefix] = $db->query("SELECT code, name FROM {$table}")->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (\Throwable) {
                $out[$prefix] = [];
            }
        }

        return $out;
    }

    private function __construct()
    {
    }
}
