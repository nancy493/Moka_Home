<?php
// confirmacion.php
// Consulta la Checkout Session directamente en la API de Stripe antes de aprobar el pago (RF-12, RN-01).
// Determina forma_pago_sat ('04' crédito, '28' débito), marca Pago Aprobado, pasa el pedido a Recibido
// y asigna numero_pedido.

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/estados.php';

$sessionId = trim((string)($_GET['session_id'] ?? ''));
$error = '';
$pedido = null;

if ($sessionId === '') {
    $error = 'No se recibió el identificador de la sesión de pago.';
} else {
    // Consultar Session en Stripe expandiendo payment_intent.payment_method para saber crédito vs débito
    $url = 'https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($sessionId) . '?expand[]=payment_intent.payment_method';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . STRIPE_SECRET_KEY,
        ],
    ]);
    $respuesta = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $sesionStripe = json_decode((string)$respuesta, true);

    if ($httpCode < 200 || $httpCode >= 300 || empty($sesionStripe['id'])) {
        $error = 'No fue posible verificar la sesión de pago con Stripe.';
    } else {
        $pedidoId = (int)($sesionStripe['metadata']['pedido_id'] ?? 0);
        $paymentStatus = $sesionStripe['payment_status'] ?? '';

        if ($pedidoId <= 0) {
            $error = 'La sesión de Stripe no contiene referencia válida al pedido.';
        } elseif ($paymentStatus !== 'paid') {
            $error = 'El pago aún no aparece como aprobado en Stripe (estado: ' . $paymentStatus . '). Puedes reintentarlo.';
        } else {
            // Determinar forma_pago_sat: 04 tarjeta de crédito, 28 tarjeta de débito
            $funding = $sesionStripe['payment_intent']['payment_method']['card']['funding'] ?? 'credit';
            $formaPagoSat = ($funding === 'debit') ? '28' : '04';
            $referenciaStripe = $sesionStripe['payment_intent']['id'] ?? $sesionStripe['id'];

            try {
                $pdo->beginTransaction();

                $stmtPed = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
                $stmtPed->execute([$pedidoId]);
                $pedido = $stmtPed->fetch();

                if (!$pedido) {
                    throw new RuntimeException('Pedido no encontrado.');
                }

                if ($pedido['estado'] === 'Pago pendiente') {
                    $updPago = $pdo->prepare(
                        "UPDATE pagos
                         SET estado = 'Aprobado', forma_pago_sat = ?, referencia_stripe = ?, fecha = NOW()
                         WHERE pedido_id = ?
                         ORDER BY id DESC LIMIT 1"
                    );
                    $updPago->execute([$formaPagoSat, $referenciaStripe, $pedidoId]);

                    $res = cambiarEstadoPedido($pdo, $pedidoId, 'Recibido');
                    $pedido = $res['pedido'];
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}

$tituloPagina = 'Confirmación de Pedido — MokaHome';
require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta" style="max-width:620px; margin:20px auto;">
    <?php if ($error !== ''): ?>
        <h1>Verificación de pago</h1>
        <div class="alerta alerta-peligro" role="alert"><?= e($error) ?></div>
        <a href="<?= BASE_URL ?>/index.php" class="btn btn-secundario">Volver al inicio</a>
    <?php else: ?>
        <span class="etiqueta etiqueta-disponible">Pago confirmado</span>
        <h1 style="margin-top:8px;">¡Gracias por tu pedido!</h1>
        <p>Tu pago fue verificado con Stripe y tu pedido ya entró a la cola de preparación.</p>

        <div class="tarjeta" style="background:var(--crema-fondo); text-align:center;">
            <p style="margin:0; color:var(--texto-secundario);">Número de pedido (folio)</p>
            <p style="font-family:var(--fuente-titulo); font-size:2.3rem; font-weight:700; margin:6px 0; color:var(--cafe-espresso);">
                <?= e((string)$pedido['numero_pedido']) ?>
            </p>
            <p style="margin:0; font-size:0.9rem; color:var(--texto-secundario);">
                Total pagado: <strong>$<?= number_format((float)$pedido['total'], 2) ?> MXN</strong> · Modalidad: <strong><?= e($pedido['modalidad']) ?></strong>
            </p>
        </div>

        <p style="font-size:0.9rem; color:var(--texto-secundario);">
            Guarda tu número de pedido y el total de tu ticket por si deseas solicitar tu factura electrónica una vez entregado.
        </p>

        <div class="acciones-fila">
            <a href="<?= BASE_URL ?>/seguimiento.php?folio=<?= urlencode((string)$pedido['numero_pedido']) ?>&token=<?= urlencode($pedido['token_seguimiento']) ?>" class="btn btn-primario">
                Dar seguimiento a mi pedido
            </a>
            <a href="<?= BASE_URL ?>/index.php" class="btn btn-secundario">Volver al menú</a>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>