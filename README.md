# Taller App

Sistema de gestión para taller mecánico: clientes, vehículos, citas, órdenes de trabajo,
inventario, presupuestos, facturación e informes.

## Tecnologías

- PHP 8.2 (sin frameworks ni dependencias externas)
- MySQL 8.4 (servicio `MySQL84Taller`, puerto 3307)
- HTML, CSS y JavaScript
- XAMPP (Apache)

## Puesta en marcha

1. Arranca **Apache** desde el panel de XAMPP y el servicio **MySQL84Taller**
   (Servicios de Windows, o `Start-Service MySQL84Taller` como administrador).
2. Copia `config/local.php.example` como `config/local.php` y rellena los datos de la base de datos.
3. Aplica las migraciones (crea o actualiza las tablas):

   ```
   C:\xampp\php\php.exe bin\migrate.php
   ```

4. Si es una instalación nueva, crea el primer administrador desde el propio PC en
   `http://localhost/taller-app/public/install/create-admin.php`.
5. Entra en `http://localhost/taller-app/public/`.

¿Contraseña olvidada? Usa «¿Olvidaste tu contraseña?» en el login (el enlace solo se muestra
en el propio PC) o ejecuta `C:\xampp\php\php.exe bin\reset-password.php tu@email.com`.

## Estructura

```
app/                    Lógica (no accesible desde el navegador en un hosting)
  Auth/                 Sesión, login, recuperación de contraseña
  Clients/ Vehicles/    Clientes y vehículos
  Appointments/         Citas
  WorkOrders/           Órdenes de trabajo (Repository = consultas, Service = cambios)
  Inventory/            Piezas, proveedores, pedidos y movimientos de stock
  Billing/              Presupuestos, facturas y cobros
  Reports/              Informes
  Settings/ Users/      Configuración del taller y usuarios
  Http/ Support/ View/  Utilidades comunes (páginas, validación, formularios, diseño)
bin/                    Scripts de terminal (migraciones, contraseña)
config/                 Configuración local (local.php no se sube a git)
database/migrations/    Cambios de la base de datos, numerados y en orden
public/                 Lo único que debe servir el navegador
  private/              Páginas de la aplicación (requieren sesión)
```

## Reglas del negocio

- **Stock**: solo cambia mediante movimientos (`inventory_movements`): pedidos recibidos,
  piezas usadas en órdenes (se descuentan al añadirlas y vuelven al quitarlas) y ajustes manuales.
- **Órdenes**: los cambios de estado siguen `work_order_status_transitions`; aprobar, entregar o
  cancelar piden confirmación. En estado Entregado o Cancelado no se pueden modificar.
- **Presupuestos y facturas** copian las líneas de la orden en ese momento. Una factura por orden;
  su estado (pendiente, parcial, pagada) se calcula con los cobros.
- **Roles**: Administrador (todo) y Empleado (todo el trabajo diario, sin el panel de administración).
- **Modo administración**: desde el menú de tu nombre (arriba a la derecha) un administrador pasa del modo taller al modo administración confirmando su contraseña una vez. Ahí están usuarios, datos del taller, seguridad y sesiones (quién está conectado, cerrar sesiones, intentos fallidos), historial de actividad (filtros y CSV), copias de seguridad (.sql o .zip con fotos y documentos, sin programas externos) y funcionamiento (flujo de estados completo o corto, prefijos y primer número de órdenes y facturas, plantillas de WhatsApp). Las páginas `admin-*.php` exigen ese modo.
- **Sesiones**: cada dispositivo conectado es una fila de `user_sessions` (solo se guarda el hash del testigo). Por defecto, una sola sesión por cuenta.

## Hosting

En `config/local.php` se puede añadir `'base_url' => ''` si el dominio apunta directamente a `public/`.
