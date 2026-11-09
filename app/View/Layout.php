<?php

declare(strict_types=1);

namespace TallerApp\View;

use TallerApp\Auth\Session;
use TallerApp\Settings\Settings;

final class Layout
{
    private const NAV = [
        'index.php' => ['⌂', 'Inicio'],
        'clients.php' => ['👥', 'Clientes'],
        'vehicles.php' => ['🚗', 'Vehículos'],
        'appointments.php' => ['📅', 'Citas'],
        'work-orders.php' => ['🔧', 'Órdenes de trabajo'],
        'inventory.php' => ['📦', 'Inventario'],
        'quotes.php' => ['📋', 'Presupuestos'],
        'invoices.php' => ['💶', 'Facturación'],
        'reports.php' => ['📊', 'Informes'],
        'settings.php' => ['⚙', 'Configuración'],
    ];

    public static function start(string $title, array $user, string $active): void
    {
        $name = e($user['name']);
        $isAdmin = in_array('administrator', $user['roles'], true);
        $role = $isAdmin ? 'Administrador' : 'Empleado';
        $brand = e(Settings::get('workshop_name', 'Taller App'));

        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . e($title) . ' | ' . $brand . '</title><link rel="stylesheet" href="' . e(url('assets/app.css')) . '?v=3"></head><body>'
            . '<input id="nav-toggle" type="checkbox"><aside><a class="brand" href="' . e(url('private/index.php')) . '">' . $brand . '</a><nav>';
        foreach (self::NAV as $file => [$icon, $label]) {
            $class = $file === $active ? ' class="active"' : '';
            echo '<a' . $class . ' href="' . e(url('private/' . $file)) . '"><span class="nav-icon" aria-hidden="true">' . $icon . '</span>' . e($label) . '</a>';
        }
        echo '</nav></aside><main><header><label for="nav-toggle" class="menu" aria-label="Abrir menú">☰</label>'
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
        echo '<nav class="chips" style="margin-bottom:16px" aria-label="Secciones">';
        foreach ($tabs as $file => $label) {
            echo '<a class="chip' . ($file === $active ? ' active' : '') . '" href="' . e(url('private/' . $file)) . '">' . e($label) . '</a>';
        }
        echo '</nav>';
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
