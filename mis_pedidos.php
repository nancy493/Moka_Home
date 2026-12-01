<?php
// mis_pedidos.php
// Historial de compras del cliente registrado (RF-21, sección 5.4: lleva al seguimiento o a la factura).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
$usuario = exigirRol(['Cliente']);

$tituloPagina = 'Mis Pedidos — MokaHome';

$stmt = $pdo->prepare(
    'SELECT id, numero_pedido, token_seguimiento, modalidad, estado, total, fecha, facturado
     FROM pedidos
     WHERE cliente_id = ?
     ORDER BY id DESC'
);
$stmt->execute([(int)$usuario['id']]);
$pedidos = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Mis pedidos</h1>
            <p style="color:var(--texto-secundario); margin:0;">
                Historial de compras de <strong><?= e($usuario['nombre']) ?></strong>. Consulta el estado o solicita tu factura.
            </p>
        </div>
        <a href="<?= BASE_URL ?>/index.php" class="btn btn-primario">Pedir de nuevo</a>
    </div>
</div>

<section class="tarjeta">
    <?php if (empty($pedidos)): ?>
        <p style="color:var(--texto-secundario); margin:0;">Aún no has realizado pedidos con tu cuenta.</p>
    <?php else: ?>
        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Folio</th>
                <th>Fecha</th>
                <th>Modalidad</th>
                <th>Estado</th>
                <th>Total</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pedidos as $p): ?>
                <tr>
                    <td data-label="Folio"><strong><?= e((string)($p['numero_pedido'] ?? 'Pendiente de pago')) ?></strong></td>
                    <td data-label="Fecha"><?= e($p['fecha']) ?></td>
                    <td data-label="Modalidad"><?= e($p['modalidad']) ?></td>
                    <td data-label="Estado"><span class="etiqueta etiqueta-dorada"><?= e($p['estado']) ?></span></td>
                    <td data-label="Total">$<?= number_format((float)$p['total'], 2) ?></td>
                    <td>
                        <div class="acciones-fila">
                            <?php if (!empty($p['numero_pedido'])): ?>
                                <a href="<?= BASE_URL ?>/seguimiento.php?folio=<?= urlencode((string)$p['numero_pedido']) ?>&token=<?= urlencode($p['token_seguimiento']) ?>" class="btn btn-secundario">
                                    Seguimiento
                                </a>
                            <?php endif; ?>
                            <?php if ($p['estado'] === 'Entregado' && !empty($p['numero_pedido'])): ?>
                                <a href="<?= BASE_URL ?>/factura.php?folio=<?= urlencode((string)$p['numero_pedido']) ?>&total=<?= urlencode(number_format((float)$p['total'], 2, '.', '')) ?>" class="btn btn-dorado">
                                    <?= (int)$p['facturado'] === 1 ? 'Ver / descargar factura' : 'Solicitar factura' ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>