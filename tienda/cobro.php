<?php
// tienda/cobro.php
// Cobro en efectivo en caja (RN-01, RN-05): registra Pago (metodo='Efectivo', forma_pago_sat='01', estado='Aprobado')
// y transiciona el pedido de "Pago pendiente" a "Recibido" asignando su número de pedido para cocina.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';
exigirRol(['Colaborador']);

$tituloPagina = 'Cobro en Caja — MokaHome';
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $pedidoId = (int)($_POST['pedido_id'] ?? 0);
        $efectivoRecibido = (float)($_POST['efectivo_recibido'] ?? 0);

        try {
            $pdo->beginTransaction();

            $stmtPed = $pdo->prepare("SELECT * FROM pedidos WHERE id = ? AND canal = 'Tienda' FOR UPDATE");
            $stmtPed->execute([$pedidoId]);
            $pedido = $stmtPed->fetch();

            if (!$pedido || $pedido['estado'] !== 'Pago pendiente') {
                throw new RuntimeException('El pedido no está pendiente de cobro en tienda.');
            }

            $total = (float)$pedido['total'];
            if ($efectivoRecibido < $total) {
                throw new RuntimeException('El efectivo recibido es menor al total del pedido ($' . number_format($total, 2) . ').');
            }

            // RN-05: Efectivo en tienda con clave SAT 01
            $insPago = $pdo->prepare(
                "INSERT INTO pagos (pedido_id, metodo, forma_pago_sat, monto, estado, referencia_stripe, corte_caja_id)
                 VALUES (?, 'Efectivo', '01', ?, 'Aprobado', NULL, NULL)"
            );
            $insPago->execute([$pedidoId, $total]);

            // Transición centralizada: Pago pendiente -> Recibido (asigna numero_pedido y habilita cocina)
            $res = cambiarEstadoPedido($pdo, $pedidoId, 'Recibido');
            $folio = $res['pedido']['numero_pedido'];
            $cambio = $efectivoRecibido - $total;

            $pdo->commit();
            $mensajeOk = "Pago en efectivo registrado. Pedido {$folio} enviado a cocina. Cambio a entregar: $" . number_format($cambio, 2) . " MXN.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensajeError = $e->getMessage();
        }
    }
}

$pendientes = $pdo->query(
    "SELECT id, nombre_invitado, subtotal, total, fecha
     FROM pedidos
     WHERE canal = 'Tienda' AND estado = 'Pago pendiente'
     ORDER BY id ASC"
)->fetchAll();

$pedidoSeleccionado = (int)($_GET['pedido_id'] ?? 0);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Cobro en Efectivo (Caja)</h1>
            <p style="color:var(--texto-secundario); margin:0;">RN-01 y RN-05: Solo al confirmar el cobro en efectivo el pedido pasa a cocina.</p>
        </div>
        <div class="acciones-fila">
            <a href="pedido.php" class="btn btn-secundario">+ Nuevo pedido</a>
            <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
        </div>
    </div>
</div>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= e($mensajeOk) ?></div>
<?php endif; ?>
<?php if ($mensajeError !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($mensajeError) ?></div>
<?php endif; ?>

<section class="tarjeta">
    <h2>Pedidos en tienda pendientes de pago</h2>
    <?php if (empty($pendientes)): ?>
        <p style="color:var(--texto-secundario);">No hay pedidos pendientes de cobro en caja.</p>
    <?php else: ?>
        <table class="tabla-datos">
            <thead>
            <tr>
                <th>ID interno</th>
                <th>Cliente</th>
                <th>Hora</th>
                <th>Total a cobrar</th>
                <th>Registrar pago en efectivo</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($pendientes as $p): ?>
                <tr <?= ($pedidoSeleccionado === (int)$p['id']) ? 'style="background:#FDF8EE;"' : '' ?>>
                    <td data-label="ID">#<?= (int)$p['id'] ?></td>
                    <td data-label="Cliente"><?= e((string)$p['nombre_invitado']) ?></td>
                    <td data-label="Hora"><?= e(substr((string)$p['fecha'], 11, 5)) ?></td>
                    <td data-label="Total"><strong>$<?= number_format((float)$p['total'], 2) ?> MXN</strong></td>
                    <td>
                        <form method="post" class="acciones-fila" style="align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                            <input type="hidden" name="pedido_id" value="<?= (int)$p['id'] ?>">
                            <input type="number" name="efectivo_recibido" min="<?= e(number_format((float)$p['total'], 2, '.', '')) ?>" step="0.01"
                                   value="<?= e(number_format((float)$p['total'], 2, '.', '')) ?>" aria-label="Efectivo recibido" required style="width:120px;">
                            <button type="submit" class="btn btn-primario">Cobrar y enviar a cocina</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>