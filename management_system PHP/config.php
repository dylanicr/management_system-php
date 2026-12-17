<?php
// Configuración — misma base de datos que usa el programa de Visual Studio (XAMPP por defecto).
const DB_DSN  = 'mysql:host=localhost;dbname=tienda_minorista;charset=utf8mb4';
const DB_USER = 'root';
const DB_PASS = '';

// Datos que salen en el recibo
const STORE_NAME    = 'MANAGEMENT SYSTEM';
const STORE_SLOGAN  = '¡Tu tienda para todo!';
const STORE_ADDRESS = 'Escribe aquí la dirección de tu bodega';
const CURRENCY      = 'S/';

// Stock igual o menor a este número se marca como "Stock bajo"
const LOW_STOCK = 5;
