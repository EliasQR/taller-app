<?php

declare(strict_types=1);

namespace TallerApp\View;

use TallerApp\Auth\Session;
use TallerApp\Settings\Settings;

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

        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . e($title) . ' | ' . $brand . '</title><link rel="stylesheet" href="' . e(url('assets/app.css')) . '?v=4"></head><body>'
            . '<input id="nav-toggle" type="checkbox"><label for="nav-toggle" class="nav-backdrop" aria-hidden="true"></label>'
            . '<aside><a class="brand" href="' . e(url('private/index.php')) . '">' . $brand . '</a>'
            . self::renderNav($active)
            . '</aside><main><header><label for="nav-toggle" class="menu" aria-label="Abrir menú">☰</label>'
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

    private static function renderNav(string $active): string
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
        echo '</section></main></body></html>';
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
