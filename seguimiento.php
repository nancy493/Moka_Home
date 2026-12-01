<?php
// seguimiento.php
// Consulta en tiempo real del estado del pedido con número de pedido y token,
// ventana de cancelación de 2 minutos (RN-03, RN-04) y enlace a factura cuando está Entregado (RF-14, RF-16).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$tituloPagina = 'Seguimiento de Pedido — MokaHome';

$folio = trim((string)($_GET['folio'] ?? ''));
$token = trim((string)($_GET['token'] ?? ''));
$pedido = null;
$pago = null;
$entrega = null;
$detalles = [];
$segundosRestantes = 0;
$puedeCancelar = false;

if ($folio !== '' && $token !== '') {
    $stmt = $pdo->prepare('SELECT * FROM pedidos WHERE numero_pedido = ? AND token_seguimiento = ? LIMIT 1');
    $stmt->execute([$folio, $token]);
    $pedido = $stmt->fetch();

    if ($pedido) {
        $stmtPago = $pdo->prepare('SELECT * FROM pagos WHERE pedido_id = ? ORDER BY id DESC LIMIT 1');
        $stmtPago->execute([$pedido['id']]);
        $pago = $stmtPago->fetch();

        if ($pedido['modalidad'] === 'Domicilio') {
            $stmtEnt = $pdo->prepare('SELECT * FROM entregas WHERE pedido_id = ? LIMIT 1');
            $stmtEnt->execute([$pedido['id']]);
            $entrega = $stmtEnt->fetch();
        }

        $stmtDet = $pdo->prepare(
            'SELECT dp.cantidad, dp.precio_unitario, dp.opciones_elegidas, dp.notas, pr.nombre
             FROM detalle_pedido dp
             JOIN productos pr ON pr.id = dp.producto_id
             WHERE dp.pedido_id = ?'
        );
        $stmtDet->execute([$pedido['id']]);
        $detalles = $stmtDet->fetchAll();

        // RN-03 y RN-04: Cancelación permitida solo si canal Web, estado Recibido y <= 120s desde el pago
        if ($pedido['canal'] === 'Web' && $pedido['estado'] === 'Recibido' && $pago && $pago['estado'] === 'Aprobado') {
            $fechaPago = new DateTime($pago['fecha'], new DateTimeZone('America/Mexico_City'));
            $ahora = new DateTime('now', new DateTimeZone('America/Mexico_City'));
            $transcurridos = $ahora->getTimestamp() - $fechaPago->getTimestamp();
            if ($transcurridos <= 120) {
                $puedeCancelar = true;
                $segundosRestantes = max(0, 120 - $transcurridos);
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta" style="max-width:720px; margin:0 auto;">
    <h1>Seguimiento de pedido</h1>

    <?php if (!empty($_GET['ok'])): ?>
        <div class="alerta alerta-exito" role="alert"><?= e($_GET['ok']) ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['error'])): ?>
        <div class="alerta alerta-peligro" role="alert"><?= e($_GET['error']) ?></div>
    <?php endif; ?>

    <form method="get" class="rejilla-2" style="margin-bottom:18px;">
        <div class="campo-grupo" style="margin-bottom:0;">
            <label for="folio">Número de pedido (folio)</label>
            <input type="text" id="folio" name="folio" value="<?= e($folio) ?>" placeholder="Ej. MK-20261130-001" required>
        </div>
        <div class="campo-grupo" style="margin-bottom:0;">
            <label for="token">Token de seguimiento</label>
            <input type="text" id="token" name="token" value="<?= e($token) ?>" required>
        </div>
        <div style="grid-column: 1 / -1;">
            <button type="submit" class="btn btn-primario">Consultar estado</button>
        </div>
    </form>

    <?php if ($folio !== '' && !$pedido): ?>
        <div class="alerta alerta-peligro">No se encontró ningún pedido con ese número y token de seguimiento.</div>
    <?php elseif ($pedido): ?>
        <hr style="border:none; border-top:1px solid var(--crema-borde); margin:18px 0;">

        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <div>
                <h2 style="margin:0;">Pedido <?= e((string)$pedido['numero_pedido']) ?></h2>
                <small style="color:var(--texto-secundario);">
                    <?= e($pedido['canal']) ?> · <?= e($pedido['modalidad']) ?> · <?= e($pedido['fecha']) ?>
                </small>
            </div>
            <span class="etiqueta etiqueta-dorada" style="font-size:1rem; padding:6px 14px;">
                Estado: <?= e($pedido['estado']) ?>
            </span>
        </div>

        <?php if ($entrega): ?>
            <div class="tarjeta" style="background:var(--crema-fondo); margin-top:14px;">
                <strong>Entrega a domicilio:</strong> <?= e($entrega['direccion']) ?><br>
                <small>Estado de reparto: <strong><?= e($entrega['estado']) ?></strong></small>
                <?php if (!empty($entrega['motivo'])): ?>
                    <br><small style="color:var(--peligro-texto);">Incidencia reportada: <?= e($entrega['motivo']) ?></small>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h3 style="margin-top:18px;">Detalle del consumo</h3>
        <ul style="padding-left:18px;">
            <?php foreach ($detalles as $d): ?>
                <?php $ops = json_decode((string)$d['opciones_elegidas'], true) ?: []; ?>
                <li>
                    <?= (int)$d['cantidad'] ?>x <strong><?= e($d['nombre']) ?></strong> — $<?= number_format((float)$d['precio_unitario'] * (int)$d['cantidad'], 2) ?>
                    <?php if (!empty($ops)): ?>
                        <small style="color:var(--texto-secundario);">(<?= e(implode(', ', array_column($ops, 'nombre'))) ?>)</small>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p><strong>Total: $<?= number_format((float)$pedido['total'], 2) ?> MXN</strong></p>

        <div class="acciones-fila" style="margin-top:18px;">
            <?php if ($puedeCancelar): ?>
                <form method="post" action="<?= BASE_URL ?>/api/cancelar.php" onsubmit="return confirm('¿Deseas cancelar tu pedido y recibir reembolso automático?');">
                    <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                    <input type="hidden" name="folio" value="<?= e((string)$pedido['numero_pedido']) ?>">
                    <input type="hidden" name="token" value="<?= e($pedido['token_seguimiento']) ?>">
                    <button type="submit" class="btn btn-peligro">
                        Cancelar pedido y reembolsar (<?= $segundosRestantes ?>s restantes)
                    </button>
                </form>
            <?php elseif ($pedido['estado'] === 'En preparación'): ?>
                <span class="alerta alerta-aviso" style="margin:0;">Preparación iniciada: la cancelación ya no está disponible (RN-04).</span>
            <?php endif; ?>

            <?php if ($pedido['estado'] === 'Entregado'): ?>
                <a href="<?= BASE_URL ?>/factura.php?folio=<?= urlencode((string)$pedido['numero_pedido']) ?>&total=<?= urlencode(number_format((float)$pedido['total'], 2, '.', '')) ?>" class="btn btn-dorado">
                    Solicitar / descargar factura (CFDI)
                </a>
            <?php endif; ?>

            <a href="<?= BASE_URL ?>/seguimiento.php?folio=<?= urlencode($folio) ?>&token=<?= urlencode($token) ?>" class="btn btn-secundario">
                Actualizar estado
            </a>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>