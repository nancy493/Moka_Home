<?php
// includes/header.php
// Encabezado común y barra de navegación adaptable (RU-6: barra horizontal en Web, menú hamburguesa < 768px).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';

$usuario = usuarioActual();
$tituloPagina = $tituloPagina ?? 'MokaHome — Cafetería';
$cantidadCarrito = 0;
if (!empty($_SESSION['carrito']) && is_array($_SESSION['carrito'])) {
    foreach ($_SESSION['carrito'] as $item) {
        $cantidadCarrito += (int)($item['cantidad'] ?? 1);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloPagina) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/estilo.css">
</head>
<body>
<header class="encabezado-principal">
    <div class="contenedor barra-navegacion">
        <a href="<?= BASE_URL ?>/index.php" class="marca-logo" aria-label="MokaHome Inicio">
            <img src="<?= BASE_URL ?>/assets/img/logo.svg" alt="Logotipo MokaHome" class="logo-img">
        </a>

        <button type="button" class="boton-hamburguesa" id="btnMenuMovil" aria-expanded="false" aria-controls="menuNavegacion" aria-label="Abrir menú">
            ☰
        </button>

        <nav id="menuNavegacion" class="menu-nav" aria-label="Navegación principal">
            <?php if (!$usuario): ?>
                <a href="<?= BASE_URL ?>/index.php">Menú</a>
                <a href="<?= BASE_URL ?>/pedidos_listos.php">Pedidos listos</a>
                <a href="<?= BASE_URL ?>/carrito.php">Carrito (<?= $cantidadCarrito ?>)</a>
                <a href="<?= BASE_URL ?>/seguimiento.php">Seguimiento</a>
                
                <a href="<?= BASE_URL ?>/login.php" class="nav-destacado">Iniciar sesión</a>
            <?php elseif ($usuario['rol'] === 'Cliente'): ?>
                <a href="<?= BASE_URL ?>/index.php">Menú</a>
                <a href="<?= BASE_URL ?>/pedidos_listos.php">Pedidos listos</a>
                <a href="<?= BASE_URL ?>/carrito.php">Carrito (<?= $cantidadCarrito ?>)</a>
                <a href="<?= BASE_URL ?>/mis_pedidos.php">Mis pedidos</a>
        
                <a href="<?= BASE_URL ?>/logout.php" class="nav-salir">Salir (<?= e($usuario['nombre']) ?>)</a>
            <?php elseif ($usuario['rol'] === 'Administrador'): ?>
                <a href="<?= BASE_URL ?>/admin/panel.php">Panel Admin</a>
                <a href="<?= BASE_URL ?>/admin/productos_lista.php">Menú</a>
                <a href="<?= BASE_URL ?>/admin/inventario.php">Inventario</a>
                <a href="<?= BASE_URL ?>/admin/entregas_fallidas.php">Incidencias</a>
                <a href="<?= BASE_URL ?>/admin/reportes.php">Reportes</a>
                <a href="<?= BASE_URL ?>/admin/corte_caja.php">Corte caja</a>
                <a href="<?= BASE_URL ?>/logout.php" class="nav-salir">Salir</a>
            <?php elseif ($usuario['rol'] === 'Colaborador'): ?>
                <a href="<?= BASE_URL ?>/tienda/panel.php">Panel Tienda</a>
                <a href="<?= BASE_URL ?>/tienda/pedido.php">Nuevo pedido</a>
                <a href="<?= BASE_URL ?>/tienda/cobro.php">Caja</a>
                <a href="<?= BASE_URL ?>/tienda/entregas.php">Entregas</a>
                <a href="<?= BASE_URL ?>/pedidos_listos.php">Pantalla listos</a>
                <a href="<?= BASE_URL ?>/logout.php" class="nav-salir">Salir</a>
            <?php elseif ($usuario['rol'] === 'Cocinero'): ?>
                <a href="<?= BASE_URL ?>/cocina/cola.php">Cola de cocina</a>
                <a href="<?= BASE_URL ?>/pedidos_listos.php">Pantalla listos</a>
                <a href="<?= BASE_URL ?>/logout.php" class="nav-salir">Salir</a>
            <?php elseif ($usuario['rol'] === 'Repartidor'): ?>
                <a href="<?= BASE_URL ?>/reparto/pedidos.php">Entregas a domicilio</a>
                <a href="<?= BASE_URL ?>/logout.php" class="nav-salir">Salir</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="contenedor contenido-principal">