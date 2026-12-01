<?php
// tienda/entregas.php
// Entrega de pedidos en tienda (modalidad Recoger, estado Listo -> Entregado).
// Al marcar Entregado, registrar la venta y descontar inventario automáticamente (RF-06, RF-07).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';
exigirRol(['Colaborador']);

$tituloPagina = 'Entregas en Tienda — MokaHome';
$mensajeOk = '';
$mensajeError = '';
$alertasStock = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $pedidoId = (int)($_POST['pedido_id'] ?? 0);
        try {
            $res = cambiarEstadoPedido($pdo, $pedidoId, 'Entregado');
            $folio = $res['pedido']['numero_pedido'] ?? ('#' . $pedidoId);
            $alertasStock = $res['alertas_stock'];
            $mensajeOk = "Pedido {$folio} entregado al cliente. Venta registrada e inventario actualizado.";
        } catch (Throwable $e) {
            $mensajeError = $e->getMessage();
        }
    }
}

$listos = $pdo->query(
    "SELECT p.id, p.numero_pedido, p.canal, p.nombre_invitado, u.nombre AS cliente_nombre, p.total, p.fecha
     FROM pedidos p
     LEFT JOIN usuarios u ON u.id = p.cliente_id
     WHERE p.estado = 'Listo' AND p.modalidad = 'Recoger'
     ORDER BY p.id ASC"
)->fetchAll();

$stmtDetalles = $pdo->prepare(
    'SELECT dp.cantidad, dp.opciones_elegidas, pr.nombre
     FROM detalle_pedido dp
     JOIN productos pr ON pr.id = dp.producto_id
     WHERE dp.pedido_id = ?'
);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Entregas en Tienda (Recoger)</h1>
            <p style="color:var(--texto-secundario); margin:0;">Al confirmar entrega, se descuenta el inventario automáticamente (RF-06).</p>
        </div>
        <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
    </div>
</div>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= e($mensajeOk) ?></div>
<?php endif; ?>
<?php if (!empty($alertasStock)): ?>
    <div class="alerta alerta-aviso" role="alert">
        <strong>Alertas de inventario generadas (RF-07):</strong>
        <ul style="margin:6px 0 0; padding-left:20px;">
            <?php foreach ($alertasStock as $a): ?>
                <li><?= e($a) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php if ($mensajeError !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($mensajeError) ?></div>
<?php endif; ?>

<section class="tarjeta">
    <h2>Pedidos listos para entregar</h2>
    <?php if (empty($listos)): ?>
        <p style="color:var(--texto-secundario);">No hay pedidos listos para recoger en mostrador.</p>
    <?php else: ?>
        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Folio</th>
                <th>Canal</th>
                <th>Cliente</th>
                <th>Productos</th>
                <th>Total</th>
                <th>Acción</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($listos as $p): ?>
                <?php
                $stmtDetalles->execute([$p['id']]);
                $items = $stmtDetalles->fetchAll();
                $nombreDest = $p['cliente_nombre'] ?: $p['nombre_invitado'];
                ?>
                <tr>
                    <td data-label="Folio"><strong><?= e((string)$p['numero_pedido']) ?></strong></td>
                    <td data-label="Canal"><?= e($p['canal']) ?></td>
                    <td data-label="Cliente"><?= e((string)$nombreDest) ?></td>
                    <td data-label="Productos">
                        <?php foreach ($items as $it): ?>
                            <div><?= (int)$it['cantidad'] ?>x <?= e($it['nombre']) ?></div>
                        <?php endforeach; ?>
                    </td>
                    <td data-label="Total">$<?= number_format((float)$p['total'], 2) ?></td>
                    <td>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                            <input type="hidden" name="pedido_id" value="<?= (int)$p['id'] ?>">
                            <button type="submit" class="btn btn-primario">Confirmar entrega</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>