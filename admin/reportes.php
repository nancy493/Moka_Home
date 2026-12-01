<?php
// admin/reportes.php
// Reportes básicos (RF-09: ventas por periodo, ingresos, más vendidos, stock)
// y reportes avanzados (RF-17: entregados/cancelados/reembolsados, incidencias y horas pico).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Reportes — MokaHome';

$periodo = $_GET['periodo'] ?? 'dia';
if (!in_array($periodo, ['dia', 'semana', 'mes'], true)) {
    $periodo = 'dia';
}

$condicionFecha = match ($periodo) {
    'semana' => 'DATE(p.fecha) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)',
    'mes'    => 'YEAR(p.fecha) = YEAR(CURDATE()) AND MONTH(p.fecha) = MONTH(CURDATE())',
    default  => 'DATE(p.fecha) = CURDATE()',
};

// Ingresos de pedidos entregados (ventas registradas)
$stmtIngresos = $pdo->query(
    "SELECT COUNT(*) AS num_ventas, COALESCE(SUM(p.total), 0) AS total_ingresos
     FROM pedidos p
     WHERE p.estado = 'Entregado' AND $condicionFecha"
);
$resumenVentas = $stmtIngresos->fetch();

// Productos más vendidos en el periodo
$masVendidos = $pdo->query(
    "SELECT pr.nombre, SUM(dp.cantidad) AS unidades, SUM(dp.cantidad * dp.precio_unitario) AS monto
     FROM detalle_pedido dp
     JOIN pedidos p ON p.id = dp.pedido_id
     JOIN productos pr ON pr.id = dp.producto_id
     WHERE p.estado = 'Entregado' AND $condicionFecha
     GROUP BY pr.id, pr.nombre
     ORDER BY unidades DESC
     LIMIT 10"
)->fetchAll();

// Conteo por estado en el periodo
$estadosPedidos = $pdo->query(
    "SELECT p.estado, COUNT(*) AS cantidad
     FROM pedidos p
     WHERE $condicionFecha
     GROUP BY p.estado
     ORDER BY cantidad DESC"
)->fetchAll();

// Productos agotados o con stock bajo
$alertasStock = $pdo->query(
    "SELECT nombre, stock, stock_minimo
     FROM productos
     WHERE stock <= stock_minimo
     ORDER BY stock ASC, nombre ASC"
)->fetchAll();

// Horas pico (RF-17: horas con mayor demanda de pedidos pagados/entregados)
$horasPico = $pdo->query(
    "SELECT HOUR(p.fecha) AS hora, COUNT(*) AS total_pedidos, COALESCE(SUM(p.total), 0) AS ingresos
     FROM pedidos p
     WHERE p.estado NOT IN ('Pago pendiente', 'Cancelado') AND $condicionFecha
     GROUP BY HOUR(p.fecha)
     ORDER BY total_pedidos DESC, hora ASC"
)->fetchAll();

// Incidencias de entrega a domicilio
$totalIncidencias = (int)$pdo->query(
    "SELECT COUNT(*) FROM entregas WHERE estado = 'Fallida' OR decision_admin IS NOT NULL"
)->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Reportes de Operación y Ventas</h1>
            <p style="color:var(--texto-secundario); margin:0;">Indicadores comerciales, inventario y horas pico (RF-09 y RF-17).</p>
        </div>
        <div class="acciones-fila">
            <a href="?periodo=dia" class="btn <?= $periodo === 'dia' ? 'btn-primario' : 'btn-secundario' ?>">Hoy</a>
            <a href="?periodo=semana" class="btn <?= $periodo === 'semana' ? 'btn-primario' : 'btn-secundario' ?>">Últimos 7 días</a>
            <a href="?periodo=mes" class="btn <?= $periodo === 'mes' ? 'btn-primario' : 'btn-secundario' ?>">Este mes</a>
            <a href="panel.php" class="btn btn-secundario">Volver</a>
        </div>
    </div>
</div>

<div class="rejilla-3">
    <div class="tarjeta">
        <p style="margin:0; color:var(--texto-secundario);">Ventas completadas (Entregado)</p>
        <p style="font-size:1.8rem; font-weight:700; margin:6px 0 0;"><?= (int)$resumenVentas['num_ventas'] ?></p>
    </div>
    <div class="tarjeta">
        <p style="margin:0; color:var(--texto-secundario);">Ingresos registrados</p>
        <p style="font-size:1.8rem; font-weight:700; color:var(--exito-texto); margin:6px 0 0;">
            $<?= number_format((float)$resumenVentas['total_ingresos'], 2) ?> MXN
        </p>
    </div>
    <div class="tarjeta">
        <p style="margin:0; color:var(--texto-secundario);">Incidencias de entrega acumuladas</p>
        <p style="font-size:1.8rem; font-weight:700; color:var(--alerta-texto); margin:6px 0 0;"><?= $totalIncidencias ?></p>
    </div>
</div>

<div class="rejilla-2">
    <section class="tarjeta">
        <h2>Productos más vendidos</h2>
        <?php if (empty($masVendidos)): ?>
            <p style="color:var(--texto-secundario);">Sin ventas entregadas en el periodo seleccionado.</p>
        <?php else: ?>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>Producto</th>
                    <th>Unidades</th>
                    <th>Ingresos</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($masVendidos as $mv): ?>
                    <tr>
                        <td data-label="Producto"><?= e($mv['nombre']) ?></td>
                        <td data-label="Unidades"><?= (int)$mv['unidades'] ?></td>
                        <td data-label="Ingresos">$<?= number_format((float)$mv['monto'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="tarjeta">
        <h2>Pedidos por estado</h2>
        <?php if (empty($estadosPedidos)): ?>
            <p style="color:var(--texto-secundario);">Sin pedidos registrados en este periodo.</p>
        <?php else: ?>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>Estado</th>
                    <th>Cantidad</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($estadosPedidos as $ep): ?>
                    <tr>
                        <td data-label="Estado"><?= e($ep['estado']) ?></td>
                        <td data-label="Cantidad"><strong><?= (int)$ep['cantidad'] ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<div class="rejilla-2">
    <section class="tarjeta">
        <h2>Horas pico (mayor demanda)</h2>
        <?php if (empty($horasPico)): ?>
            <p style="color:var(--texto-secundario);">Sin datos suficientes en el periodo.</p>
        <?php else: ?>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>Franja horaria</th>
                    <th>Pedidos</th>
                    <th>Ingresos</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($horasPico as $hp): ?>
                    <?php $h = str_pad((string)$hp['hora'], 2, '0', STR_PAD_LEFT); ?>
                    <tr>
                        <td data-label="Horario"><?= $h ?>:00 - <?= $h ?>:59</td>
                        <td data-label="Pedidos"><strong><?= (int)$hp['total_pedidos'] ?></strong></td>
                        <td data-label="Ingresos">$<?= number_format((float)$hp['ingresos'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="tarjeta">
        <h2>Productos agotados o con stock bajo</h2>
        <?php if (empty($alertasStock)): ?>
            <p style="color:var(--texto-secundario);">Todos los productos tienen existencias por encima del mínimo.</p>
        <?php else: ?>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>Producto</th>
                    <th>Stock</th>
                    <th>Mínimo</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($alertasStock as $as): ?>
                    <tr>
                        <td data-label="Producto"><?= e($as['nombre']) ?></td>
                        <td data-label="Stock">
                            <span class="etiqueta <?= (int)$as['stock'] <= 0 ? 'etiqueta-agotado' : 'etiqueta-dorada' ?>">
                                <?= (int)$as['stock'] ?>
                            </span>
                        </td>
                        <td data-label="Mínimo"><?= (int)$as['stock_minimo'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>