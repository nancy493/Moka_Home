<?php
// admin/entregas_fallidas.php
// Resolución de entregas fallidas por el Administrador (RF-22, RN-07, RN-10):
// permite Reintentar (Entrega fallida -> Listo) o Cancelar con reembolso automático en Stripe
// (Entrega fallida -> Cancelado -> Reembolsado).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';
exigirRol(['Administrador']);

/**
 * Ejecuta reembolso en la API de Stripe dado un payment_intent (pi_...) o checkout session (cs_...).
 */
function reembolsarEnStripe(string $referencia): array
{
    $paymentIntentId = $referencia;

    if (str_starts_with($referencia, 'cs_')) {
        $chSes = curl_init('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($referencia));
        curl_setopt_array($chSes, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . STRIPE_SECRET_KEY],
        ]);
        $respSes = json_decode((string)curl_exec($chSes), true);
        curl_close($chSes);
        $paymentIntentId = $respSes['payment_intent'] ?? '';
    }

    if ($paymentIntentId === '' || !str_starts_with($paymentIntentId, 'pi_')) {
        return ['ok' => false, 'error' => 'No se encontró un PaymentIntent válido para reembolsar.'];
    }

    $ch = curl_init('https://api.stripe.com/v1/refunds');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['payment_intent' => $paymentIntentId]),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . STRIPE_SECRET_KEY,
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode((string)$resp, true);
    if ($code >= 200 && $code < 300 && !empty($data['id'])) {
        return ['ok' => true, 'refund_id' => $data['id']];
    }
    return ['ok' => false, 'error' => $data['error']['message'] ?? 'Error al procesar reembolso en Stripe.'];
}

$tituloPagina = 'Entregas Fallidas — MokaHome';
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $pedidoId = (int)($_POST['pedido_id'] ?? 0);
        $decision = $_POST['decision'] ?? '';

        try {
            $pdo->beginTransaction();

            $stmtPed = $pdo->prepare("SELECT * FROM pedidos WHERE id = ? AND estado = 'Entrega fallida' FOR UPDATE");
            $stmtPed->execute([$pedidoId]);
            $pedido = $stmtPed->fetch();

            if (!$pedido) {
                throw new RuntimeException('El pedido no se encuentra en estado Entrega fallida.');
            }

            if ($decision === 'reintentar') {
                // RN-10: Entrega fallida -> Listo
                $res = cambiarEstadoPedido($pdo, $pedidoId, 'Listo');
                $pdo->commit();
                $mensajeOk = 'Pedido ' . e((string)$res['pedido']['numero_pedido']) . ' devuelto a estado Listo para reintento de entrega.';
            } elseif ($decision === 'cancelar_reembolsar') {
                // RN-07 y RN-10: Solo se reembolsa si fue pagado con tarjeta aprobada y no está facturado
                if ((int)$pedido['facturado'] === 1) {
                    throw new RuntimeException('RN-07: Un pedido facturado no puede reembolsarse.');
                }

                $stmtPago = $pdo->prepare("SELECT * FROM pagos WHERE pedido_id = ? AND metodo = 'Tarjeta' AND estado = 'Aprobado' ORDER BY id DESC LIMIT 1");
                $stmtPago->execute([$pedidoId]);
                $pago = $stmtPago->fetch();

                if (!$pago) {
                    throw new RuntimeException('RN-07: No existe un pago con tarjeta aprobado para reembolsar.');
                }

                cambiarEstadoPedido($pdo, $pedidoId, 'Cancelado');

                $resStripe = reembolsarEnStripe((string)$pago['referencia_stripe']);
                if (!$resStripe['ok']) {
                    throw new RuntimeException('Error al reembolsar en Stripe: ' . $resStripe['error']);
                }

                cambiarEstadoPedido($pdo, $pedidoId, 'Reembolsado');

                $pdo->commit();
                $mensajeOk = 'Pedido ' . e((string)$pedido['numero_pedido']) . ' cancelado y reembolsado automáticamente en Stripe.';
            } else {
                throw new RuntimeException('Decisión no válida.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensajeError = $e->getMessage();
        }
    }
}

$fallidas = $pdo->query(
    "SELECT p.id, p.numero_pedido, p.total, p.fecha,
            COALESCE(u.nombre, p.nombre_invitado, 'Cliente') AS nombre_cliente,
            rep.nombre AS repartidor_nombre,
            e.direccion, e.telefono, e.motivo
     FROM pedidos p
     JOIN entregas e ON e.pedido_id = p.id
     LEFT JOIN usuarios u ON u.id = p.cliente_id
     LEFT JOIN usuarios rep ON rep.id = e.repartidor_id
     WHERE p.estado = 'Entrega fallida'
     ORDER BY p.id ASC"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Entregas Fallidas</h1>
            <p style="color:var(--texto-secundario); margin:0;">Resuelve incidencias de reparto: reintenta la entrega o cancela con reembolso (RN-10).</p>
        </div>
        <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
    </div>
</div>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= $mensajeOk ?></div>
<?php endif; ?>
<?php if ($mensajeError !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($mensajeError) ?></div>
<?php endif; ?>

<section class="tarjeta">
    <?php if (empty($fallidas)): ?>
        <p style="color:var(--texto-secundario); margin:0;">No hay entregas fallidas pendientes de resolución.</p>
    <?php else: ?>
        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Folio</th>
                <th>Cliente / Dirección</th>
                <th>Repartidor</th>
                <th>Motivo reportado</th>
                <th>Total</th>
                <th>Resolución</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($fallidas as $f): ?>
                <tr>
                    <td data-label="Folio"><strong><?= e((string)$f['numero_pedido']) ?></strong></td>
                    <td data-label="Cliente / Dirección">
                        <strong><?= e((string)$f['nombre_cliente']) ?></strong><br>
                        <small><?= e((string)$f['direccion']) ?> · Tel: <?= e((string)$f['telefono']) ?></small>
                    </td>
                    <td data-label="Repartidor"><?= e((string)($f['repartidor_nombre'] ?? 'No asignado')) ?></td>
                    <td data-label="Motivo"><span class="etiqueta etiqueta-agotado"><?= e((string)$f['motivo']) ?></span></td>
                    <td data-label="Total">$<?= number_format((float)$f['total'], 2) ?></td>
                    <td>
                        <div class="acciones-fila">
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                                <input type="hidden" name="pedido_id" value="<?= (int)$f['id'] ?>">
                                <input type="hidden" name="decision" value="reintentar">
                                <button type="submit" class="btn btn-primario">Reintentar entrega</button>
                            </form>
                            <form method="post" onsubmit="return confirm('¿Cancelar el pedido y ejecutar reembolso automático en Stripe?');">
                                <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                                <input type="hidden" name="pedido_id" value="<?= (int)$f['id'] ?>">
                                <input type="hidden" name="decision" value="cancelar_reembolsar">
                                <button type="submit" class="btn btn-peligro">Cancelar y reembolsar</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>