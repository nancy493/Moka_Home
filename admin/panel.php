<?php
// admin/panel.php
// Panel principal del Administrador (secciones 5.2, 5.4 y 8.3).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Panel de Administración — MokaHome';

$totalProductos = (int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
$totalAgotados  = (int)$pdo->query('SELECT COUNT(*) FROM productos WHERE stock <= 0')->fetchColumn();
$totalStockBajo = (int)$pdo->query('SELECT COUNT(*) FROM productos WHERE stock > 0 AND stock <= stock_minimo')->fetchColumn();
$totalUsuarios  = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="tarjeta">
    <h1>Panel del Administrador</h1>
    <p style="color:var(--texto-secundario);">
        Bienvenido, <strong><?= e($usuario['nombre']) ?></strong>. Gestiona el catálogo generado desde el modelo, inventario, horarios, usuarios y operación.
    </p>

    <div class="rejilla-4" style="margin-top:16px;">
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">Productos en catálogo</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700;"><?= $totalProductos ?></p>
        </div>
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">Productos agotados</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700; color:var(--peligro-texto);"><?= $totalAgotados ?></p>
        </div>
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">Stock bajo (alerta)</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700; color:var(--alerta-texto);"><?= $totalStockBajo ?></p>
        </div>
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">Usuarios registrados</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700;"><?= $totalUsuarios ?></p>
        </div>
    </div>
</section>

<section class="tarjeta">
    <h2>Menú y productos (CRUD generado por T4)</h2>
    <div class="acciones-fila">
        <a href="categorias_lista.php" class="btn btn-primario">Categorías</a>
        <a href="productos_lista.php" class="btn btn-primario">Productos</a>
        <a href="opciones_lista.php" class="btn btn-primario">Opciones de personalización</a>
    </div>
</section>

<section class="tarjeta">
    <h2>Operación, configuración y seguimiento</h2>
    <div class="acciones-fila">
        <a href="inventario.php" class="btn btn-dorado">Inventario y tarifa de envío</a>
        <a href="horario.php" class="btn btn-dorado">Horario y anuncios</a>
        <a href="usuarios.php" class="btn btn-secundario">Usuarios y roles</a>
        <a href="entregas_fallidas.php" class="btn btn-secundario">Incidencias</a>
        <a href="reportes.php" class="btn btn-secundario">Reportes</a>
        <a href="corte_caja.php" class="btn btn-secundario">Corte de caja</a>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>