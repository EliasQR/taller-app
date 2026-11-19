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
        'shield' => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.3 7.5 9.5 4.3-1.2 7.5-4.9 7.5-9.5V6z"/><path d="m9 12 2 2 4-4"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/>',
        'store' => '<path d="M4 9.5V20h16V9.5M3 9.5 5 4h14l2 5.5c0 1.4-1.1 2.5-2.5 2.5S16 10.9 16 9.5c0 1.4-1.1 2.5-2.5 2.5h-3C9.1 12 8 10.9 8 9.5 8 10.9 6.9 12 5.5 12S3 10.9 3 9.5M10 20v-5h4v5"/>',
        'history' => '<path d="M3.5 12a8.5 8.5 0 1 0 2.5-6M3.5 4v4h4M12 7.5V12l3 2"/>',
        'database' => '<ellipse cx="12" cy="5.5" rx="7.5" ry="2.5"/><path d="M4.5 5.5v13c0 1.4 3.4 2.5 7.5 2.5s7.5-1.1 7.5-2.5v-13M4.5 12c0 1.4 3.4 2.5 7.5 2.5s7.5-1.1 7.5-2.5"/>',
        'sliders' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c1-4 3.9-6 7.5-6s6.5 2 7.5 6"/>',
        'logout' => '<path d="M14 4h4.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H14M10 16l-4-4 4-4M6 12h10"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'down' => '<path d="m6 9 6 6 6-6"/>',
    ];

    /** Menú del modo administración (solo administradores, tras confirmar la contraseña). */
    private const ADMIN_NAV = [
        ['file' => 'admin.php', 'label' => 'Resumen', 'icon' => 'shield'],
        ['file' => 'admin-users.php', 'label' => 'Usuarios', 'icon' => 'users'],
        ['file' => 'admin-workshop.php', 'label' => 'Datos del taller', 'icon' => 'store'],
        ['file' => 'admin-security.php', 'label' => 'Seguridad y sesiones', 'icon' => 'lock'],
        ['file' => 'admin-activity.php', 'label' => 'Historial de actividad', 'icon' => 'history'],
        ['file' => 'admin-backup.php', 'label' => 'Copias de seguridad', 'icon' => 'database'],
        ['file' => 'admin-operations.php', 'label' => 'Funcionamiento', 'icon' => 'sliders'],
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
        $adminMode = $isAdmin && !empty($user['admin_mode']);
        $role = $adminMode ? 'Modo administración' : ($isAdmin ? 'Administrador' : 'Empleado');
        $brand = e(Settings::get('workshop_name', 'Taller App'));
        $prefs = UserPreferences::forUser((int) $user['id']);
        $items = NotificationService::forUser(Connection::get(databaseConfig()), $prefs);

        $htmlAttrs = ' data-theme="' . e($prefs['theme']) . '" data-accent="' . e($prefs['accent']) . '" data-density="' . e($prefs['density'])
            . '" data-text="' . e($prefs['text_size']) . '"' . ($prefs['reduce_motion'] === '1' ? ' data-motion="reduce"' : '')
            . ($adminMode ? ' data-mode="admin"' : '');
        $bodyAttrs = ' data-user="' . (int) $user['id'] . '" data-notify-sounds="' . e(json_encode(UserPreferences::soundsForJs($prefs)))
            . '" data-notify-desktop="'
            . e($prefs['notify_desktop']) . '" data-notify-interval="' . e($prefs['notify_interval']) . '" data-notify-endpoint="'
            . e(url('private/notifications.php')) . '" data-auto-hide="' . e($prefs['auto_hide_alerts']) . '"';

        $initials = mb_strtoupper(mb_substr($user['name'], 0, 1) . mb_substr((string) ($user['surname'] ?? ''), 0, 1));
        $userMenu = self::renderUserMenu($user, $initials, $role, $isAdmin, $adminMode);

        echo '<!doctype html><html lang="es"' . $htmlAttrs . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
            . '<meta name="theme-color" content="#15171A">'
            . '<title>' . e($title) . ' | ' . $brand . '</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Barlow:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap"><link rel="stylesheet" href="' . e(url('assets/app.css')) . '?v=12"><link rel="stylesheet" href="' . e(url('assets/files.css')) . '?v=2"><link rel="stylesheet" href="' . e(url('assets/ui.css')) . '?v=9"></head><body' . $bodyAttrs . '>'
            . '<input id="nav-toggle" type="checkbox"><label for="nav-toggle" class="nav-backdrop" aria-hidden="true"></label>'
            . '<aside><div class="aside-top"><a class="brand" href="' . e(url($adminMode ? 'private/admin.php' : 'private/index.php')) . '">' . $brand
            . '</a>'
            . '<label for="nav-toggle" class="aside-close" aria-label="Cerrar menú">✕</label></div>'
            . self::renderNav($active, UserPreferences::list($prefs, 'hidden_menu'), $adminMode)
            . self::renderAsideUser($name, $initials, $role, $isAdmin, $adminMode)
            . '</aside><main><header><label for="nav-toggle" class="menu" aria-label="Abrir menú">☰</label>'
            . '<span class="header-title">' . e($title) . '</span>'
            . '<form class="header-search" method="get" action="' . e(url('private/search.php')) . '" role="search">'
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>'
            . '<input type="search" name="q" placeholder="Buscar matrícula, cliente, orden…" aria-label="Buscar en todo el taller" value="' . e(basename($_SERVER['SCRIPT_NAME'] ?? '') === 'search.php' ? (string) ($_GET['q'] ?? '') : '') . '"></form>'
            . self::renderBell($items)
            . $userMenu . '</header><section class="content">';

        if ($adminMode) {
            echo '<div class="mode-banner" role="note"><svg viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS['shield'] . '</svg>'
                . '<span><strong>Modo administración.</strong> Los cambios de aquí afectan a todo el taller.</span>'
                . self::leaveAdminForm('Volver al modo taller', 'btn btn-sm mode-banner-btn') . '</div>';
        }

        // Enlace «volver» en las fichas y formularios (no en los listados).
        $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $back = $current === 'user-form.php' ? ['admin-users.php', 'Usuarios', []]
            : ($current !== $active && $active !== 'index.php' ? [$active, self::labelFor($active), []] : null);
        if ($back) {
            echo '<a class="back-link" href="' . e(url('private/' . $back[0], $back[2])) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>' . e($back[1]) . '</a>';
        }
        self::$active = $active;
        self::$adminMode = $adminMode;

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

    /**
     * Menú de la cuenta (arriba a la derecha): modo de trabajo, perfil y cerrar sesión.
     * Los empleados solo ven perfil y cerrar sesión.
     */
    private static function renderUserMenu(array $user, string $initials, string $role, bool $isAdmin, bool $adminMode): string
    {
        $item = static fn (string $icon, string $title, string $hint, bool $on, string $extra = '') =>
            self::icon($icon) . '<span><strong>' . e($title) . '</strong>' . ($hint !== '' ? '<small>' . e($hint) . '</small>' : '') . '</span>'
            . ($on ? '<svg class="um-check" viewBox="0 0 24 24" aria-label="Activo">' . self::ICONS['check'] . '</svg>' : $extra);

        $modes = '';
        if ($isAdmin) {
            $workshop = $item('wrench', 'Modo taller', 'Órdenes, citas, clientes y almacén', !$adminMode);
            $admin = $item('shield', 'Modo administración', 'Usuarios, seguridad y ajustes del taller', $adminMode,
                '<svg class="um-lock" viewBox="0 0 24 24" aria-label="Pide la contraseña">' . self::ICONS['lock'] . '</svg>');
            $modes = '<div class="um-label">Modo</div>'
                . ($adminMode
                    ? self::leaveAdminForm($workshop, 'um-item', true)
                    : '<span class="um-item on" aria-current="true">' . $workshop . '</span>')
                . ($adminMode
                    ? '<span class="um-item on" aria-current="true">' . $admin . '</span>'
                    : '<a class="um-item" href="' . e(url('private/admin-mode.php')) . '">' . $admin . '</a>')
                . '<hr>';
        }

        return '<details class="user-menu" id="user-menu"><summary aria-label="Tu cuenta: ' . e($user['name']) . '">'
            . '<span class="avatar" aria-hidden="true">' . e($initials) . '</span>'
            . '<span class="um-name"><strong>' . e($user['name']) . '</strong><small>' . e($role) . '</small></span>'
            . '<svg class="um-down" viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS['down'] . '</svg></summary>'
            . '<div class="user-panel"><div class="um-head"><span class="avatar" aria-hidden="true">' . e($initials) . '</span><span><strong>'
            . e(trim($user['name'] . ' ' . ($user['surname'] ?? ''))) . '</strong><small>' . e($user['email'] ?? '') . '</small></span></div>'
            . $modes
            . '<a class="um-item" href="' . e(url('private/settings.php')) . '">' . $item('user', 'Mi perfil y preferencias', '', false) . '</a>'
            . self::logoutForm(self::icon('logout') . '<span><strong>Cerrar sesión</strong></span>', 'um-item')
            . '</div></details>';
    }

    /** Bloque de la cuenta al pie del menú lateral (móvil). */
    private static function renderAsideUser(string $name, string $initials, string $role, bool $isAdmin, bool $adminMode): string
    {
        $mode = '';
        if ($isAdmin) {
            $mode = $adminMode
                ? self::leaveAdminForm(self::icon('wrench') . '<span>Modo taller</span>', 'aside-btn', true)
                : '<a class="aside-btn" href="' . e(url('private/admin-mode.php')) . '">' . self::icon('shield') . '<span>Administración</span></a>';
        }

        return '<div class="aside-user"><div class="aside-who"><span class="avatar" aria-hidden="true">' . e($initials) . '</span>'
            . '<span><strong>' . $name . '</strong><small>' . e($role) . '</small></span></div>'
            . '<div class="aside-actions">' . $mode
            . '<a class="aside-btn" href="' . e(url('private/settings.php')) . '">' . self::icon('user') . '<span>Mi perfil</span></a>'
            . self::logoutForm(self::icon('logout') . '<span>Salir</span>', 'aside-btn') . '</div></div>';
    }

    private static function logoutForm(string $label, string $class): string
    {
        return '<form method="post" action="' . e(url('logout.php')) . '" class="logout-form"><input type="hidden" name="csrf_token" value="' . e(Session::csrfToken()) . '">'
            . '<button class="' . e($class) . '">' . $label . '</button></form>';
    }

    /** Botón para volver al modo taller. $html indica que $label ya es HTML. */
    private static function leaveAdminForm(string $label, string $class, bool $html = false): string
    {
        return '<form method="post" action="' . e(url('private/admin-mode.php')) . '" class="mode-form"><input type="hidden" name="csrf_token" value="' . e(Session::csrfToken()) . '">'
            . '<input type="hidden" name="action" value="leave"><button class="' . e($class) . '">' . ($html ? $label : e($label)) . '</button></form>';
    }

    /** @param list<string> $hidden páginas que el usuario ha ocultado del menú */
    private static function renderNav(string $active, array $hidden = [], bool $adminMode = false): string
    {
        $link = static function (string $file, string $label, ?string $icon) use ($active): string {
            $current = $file === $active ? ' class="active" aria-current="page"' : '';

            return '<a' . $current . ' href="' . e(url('private/' . $file)) . '">'
                . ($icon ? self::icon($icon) : '') . '<span>' . e($label) . '</span></a>';
        };

        if ($adminMode) {
            $html = '<div class="nav-caption">Administración</div><nav class="side-nav" aria-label="Menú de administración">';
            foreach (self::ADMIN_NAV as $entry) {
                $html .= $link($entry['file'], $entry['label'], $entry['icon']);
            }

            return $html . '</nav><nav class="side-nav side-bottom" aria-label="Volver">'
                . self::leaveAdminForm(self::icon('wrench') . '<span>Volver al modo taller</span>', 'nav-leave', true) . '</nav>';
        }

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

    /** Icono del menú para usarlo en las páginas. */
    public static function iconSvg(string $name): string
    {
        return self::icon($name);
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
        echo '</section></main>' . self::renderBottomNav(self::$active)
            . '<script src="' . e(url('assets/app.js')) . '?v=3"></script><script src="' . e(url('assets/files.js')) . '?v=1"></script>'
            . '<script src="' . e(url('assets/ui.js')) . '?v=2"></script></body></html>';
    }

    private static string $active = 'index.php';
    private static bool $adminMode = false;

    /** Nombre visible de una página del menú. */
    private static function labelFor(string $file): string
    {
        foreach ([...self::NAV, ...self::ADMIN_NAV] as $entry) {
            if (($entry['file'] ?? null) === $file) {
                return $entry['label'];
            }
            if (isset($entry['items'][$file])) {
                return $entry['items'][$file];
            }
        }

        return $file === 'settings.php' ? 'Configuración' : 'Volver';
    }

    /** Barra inferior para el móvil: accesos principales y botón «+» con acciones rápidas. */
    private static function renderBottomNav(string $active): string
    {
        $item = static function (string $file, string $label, string $path) use ($active): string {
            $on = $file === $active ? ' class="on" aria-current="page"' : '';

            return '<a href="' . e(url('private/' . $file)) . '"' . $on . '><svg viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg><span>' . e($label) . '</span></a>';
        };
        if (self::$adminMode) {
            return '<nav class="bottom-nav bottom-admin" aria-label="Administración">'
                . $item('admin.php', 'Resumen', self::ICONS['shield'])
                . $item('admin-users.php', 'Usuarios', self::ICONS['users'])
                . self::leaveAdminForm('<svg viewBox="0 0 24 24" aria-hidden="true">' . self::ICONS['wrench'] . '</svg><span>Taller</span>', 'bottom-leave', true)
                . $item('admin-security.php', 'Seguridad', self::ICONS['lock'])
                . $item('admin-activity.php', 'Historial', self::ICONS['history'])
                . '</nav>';
        }
        $quick = [
            ['work-order-new.php', 'Nueva orden de trabajo', 'Recibir un vehículo en el taller', self::ICONS['wrench']],
            ['appointment-form.php', 'Nueva cita', 'Reservar día y hora', '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>'],
            ['client-form.php', 'Nuevo cliente', 'Con su vehículo a continuación', self::ICONS['users']],
            ['vehicle-form.php', 'Nuevo vehículo', 'Matrícula, marca y propietario', '<path d="M5 16h14M6 16l1.5-5h9L18 16M7 19.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3zM17 19.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z"/>'],
            ['part-form.php', 'Nueva pieza', 'Añadir al almacén', self::ICONS['box']],
        ];
        $sheet = '';
        foreach ($quick as [$file, $label, $hint, $path]) {
            $sheet .= '<a href="' . e(url('private/' . $file)) . '"><span class="qa-icon"><svg viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg></span>'
                . '<span><strong>' . e($label) . '</strong><small>' . e($hint) . '</small></span></a>';
        }

        return '<nav class="bottom-nav" aria-label="Accesos rápidos">'
            . $item('index.php', 'Inicio', self::ICONS['home'])
            . $item('work-orders.php', 'Órdenes', self::ICONS['wrench'])
            . '<button type="button" class="bottom-plus js-quick" aria-label="Crear algo nuevo" aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>'
            . $item('appointments.php', 'Citas', '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>')
            . $item('search.php', 'Buscar', '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>')
            . '</nav>'
            . '<dialog class="quick-sheet js-quick-sheet" aria-label="Crear"><div class="sheet-handle" aria-hidden="true"></div>'
            . '<h2>¿Qué quieres crear?</h2><div class="quick-list">' . $sheet . '</div>'
            . '<button type="button" class="btn btn-secondary js-quick-close">Cerrar</button></dialog>';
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

    /**
     * Botones «Llamar» y «WhatsApp» para un teléfono (en el móvil abren la llamada o el chat).
     * Los números de 9 cifras se consideran españoles (+34).
     */
    public static function contactButtons(?string $phone, string $message = ''): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) < 6) {
            return '';
        }
        $international = str_starts_with(trim((string) $phone), '+') || strlen($digits) > 9 ? $digits : '34' . $digits;
        $wa = 'https://wa.me/' . $international . ($message !== '' ? '?text=' . rawurlencode($message) : '');

        return '<a class="btn btn-secondary btn-contact" href="tel:+' . e($international) . '">'
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg>Llamar</a>'
            . '<a class="btn btn-secondary btn-contact btn-wa" href="' . e($wa) . '" target="_blank" rel="noopener">'
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 20.5l1.3-4.2A8.5 8.5 0 1 1 8 19.4z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1.2-1.4-2-1-1 1a4 4 0 0 1-2.3-2.3l1-1-1-2z"/></svg>WhatsApp</a>';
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
