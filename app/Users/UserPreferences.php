<?php

declare(strict_types=1);

namespace TallerApp\Users;

use PDO;
use TallerApp\Database\Connection;
use TallerApp\Notifications\SoundCatalog;

/** Preferencias personales de cada usuario, con valores por defecto. */
final class UserPreferences
{
    public const THEMES = ['light' => 'Claro', 'dark' => 'Oscuro', 'auto' => 'Automático (como el sistema)'];

    /** código => [nombre, color] */
    public const ACCENTS = [
        'orange' => ['Naranja seguridad', '#C2410C'],
        'blue' => ['Azul', '#2D5FD8'],
        'green' => ['Verde', '#1f8a4c'],
        'purple' => ['Morado', '#6b3fc8'],
        'red' => ['Rojo', '#c0362c'],
        'teal' => ['Turquesa', '#0f8a8a'],
        'slate' => ['Grafito', '#46546e'],
    ];

    public const DENSITIES = ['normal' => 'Normal', 'compact' => 'Compacta (más datos en pantalla)'];
    public const TEXT_SIZES = ['normal' => 'Normal', 'large' => 'Grande'];

    public const START_PAGES = [
        'index.php' => 'Inicio',
        'work-orders.php' => 'Órdenes de trabajo',
        'appointments.php' => 'Citas',
        'clients.php' => 'Clientes',
        'vehicles.php' => 'Vehículos',
        'inventory.php' => 'Piezas',
        'invoices.php' => 'Facturas',
    ];

    /** Avisos que puede mostrar la campana. */
    public const NOTIFY_TYPES = [
        'appointments_soon' => 'Citas en los próximos 30 minutos',
        'appointments_today' => 'Citas de hoy pendientes',
        'ready' => 'Vehículos terminados pendientes de entrega',
        'low_stock' => 'Piezas por debajo del stock mínimo',
        'unpaid' => 'Facturas pendientes de cobro',
        'quotes_sent' => 'Presupuestos enviados sin respuesta',
    ];

    /**
     * Niveles de aviso: cada uno tiene su sonido y su volumen.
     * Cuando llegan varios avisos a la vez suena el del nivel más alto.
     */
    public const LEVELS = [
        'urgent' => ['label' => 'Urgente', 'hint' => 'Cita en menos de 30 minutos', 'types' => ['appointments_soon']],
        'important' => ['label' => 'Importante', 'hint' => 'Vehículo listo para entregar, citas de hoy', 'types' => ['ready', 'appointments_today']],
        'info' => ['label' => 'Informativo', 'hint' => 'Stock bajo, facturas por cobrar, presupuestos sin respuesta', 'types' => ['low_stock', 'unpaid', 'quotes_sent']],
    ];

    /** Valores de versiones anteriores (sonidos sintetizados) y su equivalente actual. */
    private const LEGACY_SOUNDS = ['soft' => 'suaves/tono', 'bell' => 'campanas/campanilla', 'double' => 'pitidos/doble'];

    public const DEFAULTS = [
        'theme' => 'light',
        'accent' => 'orange',
        'density' => 'normal',
        'text_size' => 'normal',
        'reduce_motion' => '0',
        'start_page' => 'index.php',
        'auto_hide_alerts' => '1',
        'hidden_menu' => '',
        'notify_types' => 'appointments_soon,appointments_today,ready,low_stock,unpaid,quotes_sent',
        'sound_urgent' => 'alarmas/clasica',
        'volume_urgent' => '100',
        'sound_important' => SoundCatalog::DEFAULT,
        'volume_important' => '85',
        'sound_info' => 'suaves/gota',
        'volume_info' => '60',
        'notify_desktop' => '0',
        'notify_interval' => '2',
    ];

    /** @var array<int,array<string,string>> */
    private static array $cache = [];

    /** @return array<string,string> */
    public static function forUser(int $userId): array
    {
        if (!isset(self::$cache[$userId])) {
            $values = self::DEFAULTS;
            try {
                $statement = Connection::get(databaseConfig())->prepare('SELECT pref_key, pref_value FROM user_preferences WHERE user_id = ?');
                $statement->execute([$userId]);
                $stored = $statement->fetchAll(PDO::FETCH_KEY_PAIR);
                // Antes había un único sonido y volumen: pasan a ser los del nivel «Importante».
                $stored += array_filter([
                    'sound_important' => $stored['notify_sound'] ?? null,
                    'volume_important' => $stored['notify_volume'] ?? null,
                ], static fn ($v) => $v !== null);
                foreach ($stored as $key => $value) {
                    if (array_key_exists($key, self::DEFAULTS)) {
                        $values[$key] = (string) $value;
                    }
                }
            } catch (\Throwable) {
                // Sin tabla todavía (falta la migración 004): se usan los valores por defecto.
            }
            self::$cache[$userId] = self::sanitize($values);
        }

        return self::$cache[$userId];
    }

    /** @param array<string,string> $values */
    public static function save(PDO $db, int $userId, array $values): void
    {
        $values = self::sanitize(array_intersect_key($values, self::DEFAULTS) + self::forUser($userId));
        $statement = $db->prepare(
            'INSERT INTO user_preferences (user_id, pref_key, pref_value) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE pref_value = VALUES(pref_value)'
        );
        foreach ($values as $key => $value) {
            $statement->execute([$userId, $key, $value]);
        }
        unset(self::$cache[$userId]);
    }

    public static function reset(PDO $db, int $userId): void
    {
        $db->prepare('DELETE FROM user_preferences WHERE user_id = ?')->execute([$userId]);
        unset(self::$cache[$userId]);
    }

    /** URL de la página que el usuario eligió para abrir al iniciar sesión. */
    public static function startUrl(int $userId): string
    {
        return url('private/' . self::forUser($userId)['start_page']);
    }

    /** Nivel (urgent / important / info) de un tipo de aviso. */
    public static function levelOf(string $type): string
    {
        foreach (self::LEVELS as $level => $info) {
            if (in_array($type, $info['types'], true)) {
                return $level;
            }
        }

        return 'info';
    }

    /** Sonido y volumen de cada nivel, listos para la página: nivel => [url, volume]. */
    public static function soundsForJs(array $prefs): array
    {
        $out = [];
        foreach (array_keys(self::LEVELS) as $level) {
            $out[$level] = ['url' => SoundCatalog::url($prefs["sound_{$level}"]), 'volume' => (int) $prefs["volume_{$level}"]];
        }

        return $out;
    }

    /** @return list<string> */
    public static function list(array $prefs, string $key): array
    {
        return array_values(array_filter(explode(',', $prefs[$key] ?? '')));
    }

    /** Descarta valores que no estén en las listas permitidas. */
    private static function sanitize(array $v): array
    {
        $pick = static fn (string $value, array $allowed, string $default) => array_key_exists($value, $allowed) ? $value : $default;
        $v['theme'] = $pick($v['theme'], self::THEMES, 'light');
        $v['accent'] = $pick($v['accent'], self::ACCENTS, 'orange');
        $v['density'] = $pick($v['density'], self::DENSITIES, 'normal');
        $v['text_size'] = $pick($v['text_size'], self::TEXT_SIZES, 'normal');
        $v['start_page'] = $pick($v['start_page'], self::START_PAGES, 'index.php');
        foreach (array_keys(self::LEVELS) as $level) {
            $sound = self::LEGACY_SOUNDS[$v["sound_{$level}"]] ?? $v["sound_{$level}"];
            $v["sound_{$level}"] = SoundCatalog::isValid($sound) ? $sound : self::DEFAULTS["sound_{$level}"];
            $v["volume_{$level}"] = (string) max(0, min(100, (int) $v["volume_{$level}"]));
        }
        foreach (['reduce_motion', 'auto_hide_alerts', 'notify_desktop'] as $flag) {
            $v[$flag] = $v[$flag] === '1' ? '1' : '0';
        }
        $v['notify_interval'] = (string) max(1, min(30, (int) $v['notify_interval']));
        $v['notify_types'] = implode(',', array_intersect(explode(',', $v['notify_types']), array_keys(self::NOTIFY_TYPES)));
        $v['hidden_menu'] = implode(',', array_filter(explode(',', $v['hidden_menu']), static fn ($f) => preg_match('/^[a-z-]+\.php$/', $f)));

        return $v;
    }

    private function __construct()
    {
    }
}
