# IESTP Santa Lucía

**Programa de estudios:** Arquitectura de Plataformas y Servicios de Tecnologías de  Información

| Curso | Semestre | Docente | Estudiante |
|:---:|:---:|:---:|:---:|
| Análisis y Diseño de Sistemas | IV | Ing. Rene Choqquetinco Mamani | Dylan Imanol Coaquira Ruelas |


---

# MANAGEMENT SYSTEM

## Descripción y objetivo

Sistema web de ventas e inventario para una tienda: permite vender, controlar el stock, gestionar fiados y consultar reportes desde una sola aplicación.

## Tabla de contenidos

- [Tecnologías](#tecnologías)
- [Requisitos](#requisitos)
- [Módulos](#módulos)
- [Instalación en XAMPP](#instalación-en-xampp)
- [Base de datos](#base-de-datos)
- [Credenciales iniciales](#credenciales-iniciales)

## Tecnologías

- PHP 8.1+
- MySQL / MariaDB
- PDO
- HTML, CSS y JavaScript

## Requisitos

- XAMPP con PHP 8.1 o superior

## Módulos

| Módulo | Funciones | Acceso |
|---|---|---|
| **Punto de venta** | Búsqueda, carrito, precio unitario, subtotales, vuelto y recibo | General |
| **Productos** | Alta, edición, eliminación y búsqueda con marca y presentación | Administrador |
| **Inventario** | Agregar, quitar y ajustar stock; stock bajo y agotados | Administrador |
| **Reportes** | Ventas entre *Desde* y *Hasta* (incluye todo el último día), operaciones, reembolsos y estado del stock | Administrador |
| **Fiados** | Registro, abonos, pago total, saldos e historial de pagos | General |
| **Proveedores** | Alta, edición, búsqueda y eliminación | General |
| **Configuración** | Nombre, eslogan, dirección, imágenes y diseño del recibo | Administrador |

## Instalación en XAMPP

1. Copia la carpeta del proyecto en:

   ```
   C:\xampp\htdocs\management_system
   ```

2. Inicia **Apache** y **MySQL** desde el panel de XAMPP.
3. Abre <http://localhost/phpmyadmin>.

## Base de datos

Importa los archivos **en este orden**:

1. `database/estructura.sql`: crea la base de datos `tienda_minorista`, las tablas y los usuarios.
2. `database/producto.sql`

Luego abre el sistema en <http://localhost/management_system/>.

## Credenciales iniciales

| Usuario | Contraseña | Rol |
|---|---|---|
| `admin` | `123` | Administrador |
| `member` | `123` | Miembro |

> [!WARNING]
> Estas credenciales son solo para pruebas locales. Cámbialas antes de usar el sistema en un entorno real.
