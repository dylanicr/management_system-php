# MANAGEMENT SYSTEM

## Descripción y objetivo
Sistema web de ventas e inventario para una tienda: vender, controlar stock, fiados y reportes desde una sola aplicación.

## Tecnologías
PHP 8.1+, MySQL/MariaDB, PDO, HTML, CSS y JavaScript.

## Requisitos
XAMPP con PHP 8.1 o superior y un navegador moderno.

## Módulos
- **Punto de venta:** búsqueda, carrito, precio unitario, subtotales, vuelto y recibo.
- **Productos** (Administrador): alta, edición, eliminación y búsqueda con marca y presentación.
- **Inventario** (Administrador): agregar, quitar y ajustar stock; stock bajo y agotados.
- **Reportes** (Administrador): ventas entre Desde y Hasta (incluye todo el último día), operaciones, reembolsos y estado del stock.
- **Fiados:** registro, abonos, pago total, saldos e historial de pagos.
- **Proveedores:** alta, edición, búsqueda y eliminación.
- **Configuración** (Administrador): nombre, eslogan, dirección, imágenes y diseño del recibo.

## Instalación en XAMPP
1. Copia la carpeta a `C:\xampp\htdocs\management_system`.
2. Inicia Apache y MySQL.
3. Abre http://localhost/phpmyadmin.

## Base de datos (en este orden)
1. Importa `database/estructura.sql` (crea `tienda_minorista`, tablas y usuarios).
2. Importa `database/productos.sql` 
3. Abre http://localhost/management_system/

## Credenciales iniciales
Usuario , Contraseña , Rol 

admin  123  Administrador 
member  123  Miembro 





