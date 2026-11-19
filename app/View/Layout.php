<?php

declare(strict_types=1);

namespace TallerApp\View;

use TallerApp\Auth\Session;
use TallerApp\Database\Connection;
use TallerApp\Notifications\NotificationService;
use TallerApp\Settings\Settings;
use TallerApp\Users\UserPreferences;

final class Layout
{
    /** Iconos de línea (24×24) para el menú lateral. */
    private const ICONS = [
        'home' => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
        'wrench' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.2L3 17.8V21h3.2l6.3-6.3a4 4 0 0 0 5.2-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.7 3.1 2.4 3.5 5.2"/>',
        'box' => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5zM3 7.5 12 12l9-4.5M12 12v9"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
        'chevron' => '<path d="m9 6 6 6-6 6"/>',
    ];

    /**
     * Menú lateral: enlaces sueltos y grupos desplegables.
     * Cada página indica su entrada activa con el nombre de archivo de la lista.
     */
    private const NAV = [
        ['file' => 'index.php', 'label' => 'Inicio', 'icon' => 'home'],
        ['group' => 'taller', 'label' => 'Taller', 'icon' => 'wrench', 'items' => [
            'work-orders.php' => 'Órdenes de trabajo',
            'appointments.php' => 'Citas',
        ]],
        ['group' => 'clientes', 'label' => 'Clientes', 'icon' => 'users', 'items' => [
            'clients.php' => 'Clientes',
            'vehicles.php' => 'Vehículos',
        ]],
        ['group' => 'almacen', 'label' => 'Almacén', 'icon' => 'box', 'items' => [
            'inventory.php' => 'Piezas',
            'suppliers.php' => 'Proveedores',
            'purchase-orders.php' => 'Pedidos a proveedor',
        ]],
        ['group' => 'facturacion', 'label' => 'Facturación', 'icon' => 'receipt', 'items' => [
            'quotes.php' => 'Presupuestos',
            'invoices.php' => 'Facturas',
            'reports.php' => 'Informes',
        ]],
    ];

    public static function start(string $title, array $user, string $active): void
    {
        $name = e($user['name']);
        $isAdmin = in_array('administrator', $user['roles'], true);
        $role = $isAdmin ? 'Administrador' : 'Empleado';
        $brand = e(Settings::get('workshop_name', 'Taller App'));
        $prefs = UserPreferences::forUser((int) $user['id']);
        $items = NotificationService::forUser(Connection::get(databaseConfig()), $prefs);

        $htmlAttrs = ' data-theme="' . e($prefs['theme']) . '" data-accent="' . e($prefs['accent']) . '" data-density="' . e($prefs['density'])
            . '" data-text="' . e($prefs['text_size']) . '"' . ($prefs['reduce_motion'] === '1' ? ' data-motion="reduce"' : '');
        $bodyAttrs = ' data-user="' . (int) $user['id'] . '" data-notify-sounds="' . e(json_encode(UserPreferences::soundsForJs($prefs)))
            . '" data-notify-desktop="'
            . e($prefs['notify_desktop']) . '" data-notify-interval="' . e($prefs['notify_interval']) . '" data-notify-endpoint="'
            . e(url('private/notifications.php')) . '" data-auto-hide="' . e($prefs['auto_hide_alerts']) . '"';

        echo '<!doctype html><html lang="es"' . $htmlAttrs . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . e($title) . ' | ' . $brand . '</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Barlow:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap"><link rel="stylesheet" href="' . e(url('assets/app.css')) . '?v=12"><link rel="stylesheet" href="' . e(url('assets/files.css')) . '?v=2"></head><body' . $bodyAttrs . '>'
            . '<input id="nav-toggle" type="checkbox"><label for="nav-toggle" class="nav-backdrop" aria-hidden="true"></label>'
            . '<aside><a class="brand" href="' . e(url('private/index.php')) . '">' . $brand . '</a>'
            . self::renderNav($active, UserPreferences::list($prefs, 'hidden_menu'))
            . '</aside><main><header><label for="nav-toggle" class="menu" aria-label="Abrir menú">☰</label>'
            . self::renderBell($items)
            . '<span class="user">' . $name . ' · ' . e($role) . '</span>'
            . '<form method="post" action="' . e(url('logout.php')) . '"><input type="hidden" name="csrf_token" value="' . e(Session::csrfToken()) . '">'
            . '<button class="btn btn-ghost">Salir</button></form></header><section class="content">';

        foreach (['notice' => 'alert-ok', 'error' => 'alert-error'] as $key => $class) {
            $message = Session::flash($key);
            if ($message !== null) {
                echo '<div class="alert ' . $class . '" role="status">' . e($message) . '</div>';
            }
        }
    }

    private static function renderBell(array $items): string
    {
        return '<details class="bell" id="bell" data-items="' . e(json_encode($items, JSON_UNESCAPED_UNICODE)) . '">'
            . '<summary aria-label="Avisos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a6 6 0 1 1 12 0c0 6 2.5 7.5 2.5 7.5h-17S6 15 6 9M10 20a2 2 0 0 0 4 0"/></svg>'
            . '<span class="bell-count" hidden>0</span></summary>'
            . '<div class="bell-panel"><h4>Avisos</h4><div id="bell-items"></div>'
            . '<div class="bell-foot"><a href="' . e(url('private/settings.php', ['tab' => 'avisos'])) . '">Configurar avisos</a></div></div></details>';
    }

    /** @param list<string> $hidden páginas que el usuario ha ocultado del menú */
    private static function renderNav(string $active, array $hidden = []): string
    {
        $link = static function (string $file, string $label, ?string $icon) use ($active): string {
            $current = $file === $active ? ' class="active" aria-current="page"' : '';

            return '<a' . $current . ' href="' . e(url('private/' . $file)) . '">'
                . ($icon ? self::icon($icon) : '') . '<span>' . e($label) . '</span></a>';
        };

        $html = '<nav class="side-nav" aria-label="Menú principal">';
        foreach (self::NAV as $entry) {
            if (isset($entry['file'])) {
                $html .= $link($entry['file'], $entry['label'], $entry['icon']);
                continue;
            }
            // La página en la que estás se muestra siempre, aunque esté oculta.
            $visible = array_filter($entry['items'], static fn ($file) => !in_array($file, $hidden, true) || $file === $active, ARRAY_FILTER_USE_KEY);
            if (!$visible) {
                continue;
            }
            $entry['items'] = $visible;
            $isActive = isset($entry['items'][$active]);
            $html .= '<details class="nav-group" data-group="' . e($entry['group']) . '"' . ($isActive ? ' open data-active' : '') . '>'
                . '<summary>' . self::icon($entry['icon']) . '<span>' . e($entry['label']) . '</span>'
                . '<svg class="chevron" viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS['chevron'] . '</svg></summary><div class="nav-items">';
            foreach ($entry['items'] as $file => $label) {
                $html .= $link($file, $label, null);
            }
            $html .= '</div></details>';
        }
        $html .= '</nav><nav class="side-nav side-bottom" aria-label="Ajustes">' . $link('settings.php', 'Configuración', 'gear') . '</nav>';

        // Recuerda qué grupos dejó abiertos cada usuario (el grupo de la página actual siempre se abre).
        $html .= '<script>(()=>{const k="taller_nav";let s={};try{s=JSON.parse(localStorage.getItem(k)||"{}")}catch(e){}'
            . 'document.querySelectorAll("aside details[data-group]").forEach(d=>{const g=d.dataset.group;'
            . 'if(!d.hasAttribute("data-active")&&g in s)d.open=s[g];'
            . 'd.addEventListener("toggle",()=>{s[g]=d.open;try{localStorage.setItem(k,JSON.stringify(s))}catch(e){}})})})()</script>';

        return $html;
    }

    private static function icon(string $name): string
    {
        return '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS[$name] . '</svg>';
    }

    /** Título de la página con botones de acción a la derecha. */
    public static function heading(string $title, string $actionsHtml = '', ?string $subtitle = null): void
    {
        echo '<div class="page-head"><div><h1>' . e($title) . '</h1>'
            . ($subtitle ? '<p class="muted">' . e($subtitle) . '</p>' : '')
            . '</div><div class="actions">' . $actionsHtml . '</div></div>';
    }

    public static function end(): void
    {
        echo '</section></main><script src="' . e(url('assets/app.js')) . '?v=3"></script><script src="' . e(url('assets/files.js')) . '?v=1"></script></body></html>';
    }

    /** Todas las entradas que se pueden ocultar del menú: archivo => "Grupo › Página". */
    public static function hideableMenuItems(): array
    {
        $items = [];
        foreach (self::NAV as $entry) {
            foreach ($entry['items'] ?? [] as $file => $label) {
                $items[$file] = $entry['label'] . ' › ' . $label;
            }
        }

        return $items;
    }

    public static function badge(string $text, string $code = ''): string
    {
        return '<span class="badge ' . e($code) . '">' . e($text) . '</span>';
    }

    /** Pestañas de sección: [ 'archivo.php' => 'Etiqueta' ] */
    public static function tabs(array $tabs, string $active): void
    {
        echo '<div class="chips" style="margin-bottom:16px" role="navigation" aria-label="Secciones">';
        foreach ($tabs as $file => $label) {
            echo '<a class="chip' . ($file === $active ? ' active' : '') . '" href="' . e(url('private/' . $file)) . '">' . e($label) . '</a>';
        }
        echo '</div>';
    }

    /** Enlace con aspecto de botón. */
    public static function button(string $label, string $href, string $variant = 'primary'): string
    {
        return '<a class="btn btn-' . e($variant) . '" href="' . e($href) . '">' . e($label) . '</a>';
    }

    private function __construct()
    {
    }
}
