<?php
declare(strict_types=1);
namespace TallerApp\View;
use TallerApp\Auth\Session;
final class Layout {
 private const NAV=['index.php'=>'⌂ Inicio','clients.php'=>'👥 Clientes','vehicles.php'=>'🚗 Vehículos','appointments.php'=>'📅 Citas','work-orders.php'=>'🔧 Órdenes de trabajo','inventory.php'=>'📦 Inventario','quotes.php'=>'📋 Presupuestos','invoices.php'=>'💶 Facturación','reports.php'=>'📊 Informes','settings.php'=>'⚙ Configuración'];
 public static function start(string $title,array $user,string $active): void { $name=e($user['name']); $role=in_array('administrator',$user['roles'],true)?'Administrador':'Usuario'; echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' | Taller App</title><link rel="stylesheet" href="/taller-app/public/assets/app.css"></head><body><input id="nav-toggle" type="checkbox"><aside><a class="brand" href="/taller-app/public/private/index.php">Taller App</a><nav>'; foreach(self::NAV as $file=>$label){$class=$file===$active?'active':'';echo '<a class="'.$class.'" href="/taller-app/public/private/'.$file.'">'.$label.'</a>';} echo '</nav></aside><main><header><label for="nav-toggle" class="menu">☰</label><span class="bell">🔔</span><span class="user">'.$name.' · '.e($role).'</span><form method="post" action="/taller-app/public/logout.php"><input type="hidden" name="csrf_token" value="'.e(Session::csrfToken()).'"><button>Salir</button></form></header><section class="content">'; }
 public static function end(): void { echo '</section></main></body></html>'; }
 public static function badge(string $text,string $code=''): string { return '<span class="badge '.e($code).'">'.e($text).'</span>'; }
}
