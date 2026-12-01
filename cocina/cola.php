<?php
// cocina/cola.php
// Cola de cocina (RF-05, RN-01): muestra únicamente pedidos con pago confirmado
// en estado "Recibido" o "En preparación". Permite tomar, marcar Listo y reportar producto agotado.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';
exigirRol(['Cocinero']);

$tituloPagina = 'Cola de Cocina — MokaHome';
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $accion = $_POST['accion'] ?? '';
        try {
            if ($accion === 'tomar') {
                $pedidoId = (int)($_POST['pedido_id'] ?? 0);
                $res = cambiarEstadoPedido($pdo, $pedidoId, 'En preparación');
                $mensajeOk = 'Pedido ' . ($res['pedido']['numero_pedido'] ?? '') . ' tomado en preparación (cancelación bloqueada - RN-04).';
            } elseif ($accion === 'listo') {
                $pedidoId = (int)($_POST['pedido_id'] ?? 0);
                $res = cambiarEstadoPedido($pdo, $pedidoId, 'Listo');
                $mensajeOk = 'Pedido ' . ($res['pedido']['numero_pedido'] ?? '') . ' marcado como LISTO.';
            } elseif ($accion === 'reportar_agotado') {
                $productoId = trim((string)($_POST['producto_id'] ?? ''));
                $stmt = $pdo->prepare('UPDATE productos SET stock = 0 WHERE id = ?');
                $stmt->execute([$productoId]);
                $mensajeOk = 'Producto marcado como agotado (stock = 0) en el menú.';
            }
        } catch (Throwable $e) {
            $mensajeError = $e->getMessage();
        }
    }
}

// RN-01: Solo pedidos con pago Aprobado en estado Recibido o En preparación
$pedidosCola = $pdo->query(
    "SELECT DISTINCT p.id, p.numero_pedido, p.canal, p.modalidad, p.estado, p.fecha
     FROM pedidos p
     JOIN pagos pg ON pg.pedido_id = p.id AND pg.estado = 'Aprobado'
     WHERE p.estado IN ('Recibido', 'En preparación')
     ORDER BY p.id ASC"
)->fetchAll();

$stmtDetalles = $pdo->prepare(
    'SELECT dp.cantidad, dp.opciones_elegidas, dp.notas, pr.nombre
     FROM detalle_pedido dp
     JOIN productos pr ON pr.id = dp.producto_id
     WHERE dp.pedido_id = ?'
);

$productosActivos = $pdo->query(
    'SELECT id, nombre, stock FROM productos WHERE activo = 1 ORDER BY nombre ASC'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Cola de Cocina</h1>
            <p style="color:var(--texto-secundario); margin:0;">Solo pedidos con pago confirmado (RN-01). Toma el pedido para iniciar preparación.</p>
        </div>
        <a href="cola.php" class="btn btn-secundario">Actualizar cola</a>
    </div>
</div>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= e($mensajeOk) ?></div>
<?php endif; ?>
<?php if ($mensajeError !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($mensajeError) ?></div>
<?php endif; ?>

<div class="rejilla-2">
    <section>
        <?php if (empty($pedidosCola)): ?>
            <div class="tarjeta">
                <p style="color:var(--texto-secundario); margin:0;">No hay pedidos pagados pendientes en cocina.</p>
            </div>
        <?php else: ?>
            <?php foreach ($pedidosCola as $ped): ?>
                <?php
                $stmtDetalles->execute([$ped['id']]);
                $detalles = $stmtDetalles->fetchAll();
                ?>
                <article class="tarjeta">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                        <div>
                            <h2 style="margin:0;"><?= e((string)$ped['numero_pedido']) ?></h2>
                            <small style="color:var(--texto-secundario);">
                                <?= e($ped['canal']) ?> · <?= e($ped['modalidad']) ?> · <?= e(substr((string)$ped['fecha'], 11, 5)) ?>
                            </small>
                        </div>
                        <span class="etiqueta <?= $ped['estado'] === 'Recibido' ? 'etiqueta-dorada' : 'etiqueta-disponible' ?>">
                            <?= e($ped['estado']) ?>
                        </span>
                    </div>

                    <ul style="padding-left:18px; margin:10px 0 16px;">
                        <?php foreach ($detalles as $d): ?>
                            <?php $ops = json_decode((string)$d['opciones_elegidas'], true) ?: []; ?>
                            <li style="margin-bottom:6px;">
                                <strong><?= (int)$d['cantidad'] ?>x <?= e($d['nombre']) ?></strong>
                                <?php if (!empty($ops)): ?>
                                    <br><small style="color:var(--texto-secundario);">
                                        Opciones: <?= e(implode(', ', array_column($ops, 'nombre'))) ?>
                                    </small>
                                <?php endif; ?>
                                <?php if (!empty($d['notas'])): ?>
                                    <br><small style="color:var(--peligro-texto);">Nota: <?= e($d['notas']) ?></small>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                        <input type="hidden" name="pedido_id" value="<?= (int)$ped['id'] ?>">
                        <?php if ($ped['estado'] === 'Recibido'): ?>
                            <input type="hidden" name="accion" value="tomar">
                            <button type="submit" class="btn btn-primario">Tomar y preparar</button>
                        <?php elseif ($ped['estado'] === 'En preparación'): ?>
                            <input type="hidden" name="accion" value="listo">
                            <button type="submit" class="btn btn-dorado">Marcar como Listo</button>
                        <?php endif; ?>
                    </form>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <aside class="tarjeta">
        <h2>Reportar producto agotado</h2>
        <p style="font-size:0.9rem; color:var(--texto-secundario);">
            Si un insumo se termina en barra, repórtalo para bloquear nuevos pedidos de inmediato (RF-05, RN-09).
        </p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
            <input type="hidden" name="accion" value="reportar_agotado">
            <div class="campo-grupo">
                <label for="producto_agotado">Producto</label>
                <select id="producto_agotado" name="producto_id" required>
                    <?php foreach ($productosActivos as $pa): ?>
                        <option value="<?= e($pa['id']) ?>">
                            <?= e($pa['nombre']) ?> (stock actual: <?= (int)$pa['stock'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-peligro">Marcar agotado (stock 0)</button>
        </form>
    </aside>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>