<?php
// reparto/pedidos.php
// Panel del Repartidor (RF-15, RN-05, RN-10, RU-8):
// muestra pedidos a domicilio en estado "Listo" (por tomar) o "En camino" (asignados al repartidor).
// Incluye enlace a Google Maps, enlace tel: para llamar, confirmación de entrega y reporte de incidencia.
// No muestra ventas, caja ni reportes.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';
$usuario = exigirRol(['Repartidor']);

$tituloPagina = 'Entregas a Domicilio — MokaHome';
$mensajeOk = '';
$mensajeError = '';
$alertasStock = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $accion = $_POST['accion'] ?? '';
        $pedidoId = (int)($_POST['pedido_id'] ?? 0);

        try {
            if ($accion === 'tomar_camino') {
                // Transición Listo -> En camino asignando al repartidor actual
                $res = cambiarEstadoPedido($pdo, $pedidoId, 'En camino', [
                    'repartidor_id' => (int)$usuario['id'],
                ]);
                $mensajeOk = 'Tomaste el pedido ' . e((string)$res['pedido']['numero_pedido']) . ' y lo marcaste En camino.';
            } elseif ($accion === 'marcar_entregado') {
                // Verifica que el pedido pertenezca a este repartidor y esté En camino
                $stmtCheck = $pdo->prepare(
                    "SELECT e.repartidor_id, p.estado
                     FROM entregas e
                     JOIN pedidos p ON p.id = e.pedido_id
                     WHERE e.pedido_id = ? LIMIT 1"
                );
                $stmtCheck->execute([$pedidoId]);
                $entActual = $stmtCheck->fetch();
                if (!$entActual || (int)$entActual['repartidor_id'] !== (int)$usuario['id'] || $entActual['estado'] !== 'En camino') {
                    throw new RuntimeException('Solo puedes confirmar entregas que tengas asignadas En camino.');
                }

                $res = cambiarEstadoPedido($pdo, $pedidoId, 'Entregado');
                $alertasStock = $res['alertas_stock'];
                $mensajeOk = 'Entrega confirmada para el pedido ' . e((string)$res['pedido']['numero_pedido']) . '. Venta registrada e inventario actualizado.';
            } elseif ($accion === 'reportar_incidencia') {
                $motivo = trim((string)($_POST['motivo'] ?? ''));
                $stmtCheck = $pdo->prepare(
                    "SELECT e.repartidor_id, p.estado
                     FROM entregas e
                     JOIN pedidos p ON p.id = e.pedido_id
                     WHERE e.pedido_id = ? LIMIT 1"
                );
                $stmtCheck->execute([$pedidoId]);
                $entActual = $stmtCheck->fetch();
                if (!$entActual || (int)$entActual['repartidor_id'] !== (int)$usuario['id'] || $entActual['estado'] !== 'En camino') {
                    throw new RuntimeException('Solo puedes reportar incidencia en pedidos que tengas En camino.');
                }

                // RN-10: En camino -> Entrega fallida con motivo obligatorio
                $res = cambiarEstadoPedido($pdo, $pedidoId, 'Entrega fallida', [
                    'motivo' => $motivo,
                ]);
                $mensajeOk = 'Incidencia reportada en el pedido ' . e((string)$res['pedido']['numero_pedido']) . '. Pasó a revisión del administrador.';
            }
        } catch (Throwable $e) {
            $mensajeError = $e->getMessage();
        }
    }
}

// Pedidos a domicilio Listos (sin repartidor) o En camino asignados a este repartidor
$stmtPedidos = $pdo->prepare(
    "SELECT p.id, p.numero_pedido, p.estado, p.total, p.fecha,
            COALESCE(u.nombre, p.nombre_invitado, 'Cliente') AS nombre_cliente,
            e.direccion, e.telefono, e.notas, e.repartidor_id, e.decision_admin
     FROM pedidos p
     JOIN entregas e ON e.pedido_id = p.id
     LEFT JOIN usuarios u ON u.id = p.cliente_id
     WHERE p.modalidad = 'Domicilio'
       AND (
           (p.estado = 'Listo' AND e.repartidor_id IS NULL)
           OR (p.estado = 'En camino' AND e.repartidor_id = ?)
       )
     ORDER BY FIELD(p.estado, 'En camino', 'Listo'), p.id ASC"
);
$stmtPedidos->execute([(int)$usuario['id']]);
$entregasActivas = $stmtPedidos->fetchAll();

$stmtDetalles = $pdo->prepare(
    'SELECT dp.cantidad, dp.opciones_elegidas, dp.notas, pr.nombre
     FROM detalle_pedido dp
     JOIN productos pr ON pr.id = dp.producto_id
     WHERE dp.pedido_id = ?'
);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Entregas a Domicilio</h1>
            <p style="color:var(--texto-secundario); margin:0;">
                Repartidor: <strong><?= e($usuario['nombre']) ?></strong> · Cobro en línea previo (sin cobro contra entrega - RN-05).
            </p>
        </div>
        <a href="<?= BASE_URL ?>/reparto/pedidos.php" class="btn btn-secundario">Actualizar lista</a>
    </div>
</div>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= $mensajeOk ?></div>
<?php endif; ?>
<?php if (!empty($alertasStock)): ?>
    <div class="alerta alerta-aviso" role="alert">
        <strong>Alertas de inventario (RF-07):</strong>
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

<?php if (empty($entregasActivas)): ?>
    <div class="tarjeta">
        <p style="color:var(--texto-secundario); margin:0;">No hay pedidos a domicilio listos o en camino en este momento.</p>
    </div>
<?php else: ?>
    <div class="rejilla-2">
        <?php foreach ($entregasActivas as $ent): ?>
            <?php
            $stmtDetalles->execute([$ent['id']]);
            $items = $stmtDetalles->fetchAll();
            $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . urlencode((string)$ent['direccion']);
            $telLimpio = preg_replace('/[^0-9+]/', '', (string)$ent['telefono']);
            ?>
            <article class="tarjeta">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
                    <div>
                        <h2 style="margin:0;"><?= e((string)$ent['numero_pedido']) ?></h2>
                        <small style="color:var(--texto-secundario);">Cliente: <strong><?= e((string)$ent['nombre_cliente']) ?></strong></small>
                    </div>
                    <span class="etiqueta <?= $ent['estado'] === 'En camino' ? 'etiqueta-dorada' : 'etiqueta-disponible' ?>">
                        <?= e($ent['estado']) ?>
                    </span>
                </div>

                <?php if (!empty($ent['decision_admin'])): ?>
                    <div class="alerta alerta-aviso" style="padding:8px 12px; font-size:0.88rem;">
                        Reintento autorizado por administración.
                    </div>
                <?php endif; ?>

                <!-- RU-8: Dirección, teléfono con enlace para llamar, notas y botón Google Maps -->
                <p style="margin:6px 0;"><strong>Dirección:</strong> <?= e((string)$ent['direccion']) ?></p>
                <p style="margin:6px 0;">
                    <strong>Teléfono:</strong>
                    <a href="tel:<?= e($telLimpio) ?>"><?= e((string)$ent['telefono']) ?></a>
                </p>
                <?php if (!empty($ent['notas'])): ?>
                    <p style="margin:6px 0;"><strong>Notas:</strong> <?= e((string)$ent['notas']) ?></p>
                <?php endif; ?>

                <div class="acciones-fila" style="margin:12px 0;">
                    <a href="<?= e($mapsUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secundario">
                        Abrir en Google Maps
                    </a>
                    <a href="tel:<?= e($telLimpio) ?>" class="btn btn-secundario">
                        Llamar al cliente
                    </a>
                </div>

                <h3 style="margin-top:14px;">Productos</h3>
                <ul style="padding-left:18px; margin:6px 0 14px;">
                    <?php foreach ($items as $it): ?>
                        <?php $ops = json_decode((string)$it['opciones_elegidas'], true) ?: []; ?>
                        <li>
                            <?= (int)$it['cantidad'] ?>x <?= e($it['nombre']) ?>
                            <?php if (!empty($ops)): ?>
                                <small style="color:var(--texto-secundario);">(<?= e(implode(', ', array_column($ops, 'nombre'))) ?>)</small>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($ent['estado'] === 'Listo'): ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                        <input type="hidden" name="accion" value="tomar_camino">
                        <input type="hidden" name="pedido_id" value="<?= (int)$ent['id'] ?>">
                        <button type="submit" class="btn btn-primario">Tomar pedido y marcar En camino</button>
                    </form>
                <?php elseif ($ent['estado'] === 'En camino'): ?>
                    <form method="post" style="margin-bottom:12px;">
                        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                        <input type="hidden" name="accion" value="marcar_entregado">
                        <input type="hidden" name="pedido_id" value="<?= (int)$ent['id'] ?>">
                        <button type="submit" class="btn btn-primario">Confirmar entrega (Entregado)</button>
                    </form>

                    <form method="post" class="tarjeta" style="background:var(--crema-fondo); margin-bottom:0; padding:12px;">
                        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                        <input type="hidden" name="accion" value="reportar_incidencia">
                        <input type="hidden" name="pedido_id" value="<?= (int)$ent['id'] ?>">
                        <div class="campo-grupo">
                            <label for="motivo_<?= (int)$ent['id'] ?>">Reportar incidencia (motivo obligatorio - RN-10)</label>
                            <input type="text" id="motivo_<?= (int)$ent['id'] ?>" name="motivo" placeholder="Ej. No salió nadie, dirección incompleta" required>
                        </div>
                        <button type="submit" class="btn btn-peligro">Reportar entrega fallida</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>