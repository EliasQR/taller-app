<?php

declare(strict_types=1);

namespace TallerApp\Settings;

use PDO;
use TallerApp\Database\Connection;

/** Configuración del taller guardada en la tabla settings. */
final class Settings
{
    public const KEYS = [
        'workshop_name' => 'Nombre del taller',
        'workshop_tax_id' => 'NIF / CIF',
        'workshop_address' => 'Dirección',
        'workshop_phone' => 'Teléfono',
        'workshop_email' => 'Email',
        'default_vat_rate' => 'IVA por defecto (%)',
        'default_hourly_rate' => 'Precio hora de mano de obra',
        'currency_symbol' => 'Símbolo de moneda',
        'quote_valid_days' => 'Validez de presupuestos (días)',
        'invoice_footer' => 'Texto al pie de facturas',
        'allow_multiple_sessions' => 'Permitir varias sesiones a la vez',
        'status_flow' => 'Flujo de estados de las órdenes',
        'number_prefix_work_order' => 'Prefijo de las órdenes',
        'number_prefix_invoice' => 'Prefijo de las facturas',
        'number_start_work_order' => 'Primer número de orden del año',
        'number_start_invoice' => 'Primer número de factura del año',
        'wa_ready' => 'Mensaje: vehículo listo',
        'wa_quote' => 'Mensaje: presupuesto',
        'wa_parts' => 'Mensaje: esperando piezas',
        'wa_order' => 'Mensaje: otros estados',
        'wa_client' => 'Mensaje: ficha del cliente',
    ];

    /** @var array<string,string>|null */
    private static ?array $cache = null;

    public static function get(string $key, string $default = ''): string
    {
        self::load();
        $value = self::$cache[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public static function float(string $key, float $default): float
    {
        return (float) str_replace(',', '.', self::get($key, (string) $default));
    }

    /** @return array<string,string> */
    public static function all(): array
    {
        self::load();

        return self::$cache;
    }

    /** @param array<string,string> $values */
    public static function save(PDO $db, array $values): void
    {
        $statement = $db->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::KEYS)) {
                $statement->execute(['k' => $key, 'v' => trim($value)]);
            }
        }
        self::$cache = null;
    }

    private static function load(): void
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = [];
        try {
            $db = Connection::get(databaseConfig());
            foreach ($db->query('SELECT setting_key, setting_value FROM settings') as $row) {
                self::$cache[$row['setting_key']] = (string) $row['setting_value'];
            }
        } catch (\Throwable) {
            // Sin tabla de configuración todavía: se usan los valores por defecto.
        }
    }

    private function __construct()
    {
    }
}
