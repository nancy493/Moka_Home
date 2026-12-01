<?php
// api/cancelar.php
// Cancela un pedido web dentro de los primeros 2 minutos desde el pago y sin preparación iniciada,
// ejecutando el reembolso automático en Stripe vía cURL (RF-13, RN-03, RN-04, RN-07).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verificarCsrf($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('Solicitud inválida.');
}

$folio = trim((string)($_POST['folio'] ?? ''));
$token = trim((string)($_POST['token'] ?? ''));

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

try {
    $pdo->beginTransaction();

    $stmtPed = $pdo->prepare('SELECT * FROM pedidos WHERE numero_pedido = ? AND token_seguimiento = ? FOR UPDATE');
    $stmtPed->execute([$folio, $token]);
    $pedido = $stmtPed->fetch();

    if (!$pedido) {
        throw new RuntimeException('Pedido no encontrado o token inválido.');
    }

    $stmtPago = $pdo->prepare("SELECT * FROM pagos WHERE pedido_id = ? AND estado = 'Aprobado' ORDER BY id DESC LIMIT 1");
    $stmtPago->execute([$pedido['id']]);
    $pago = $stmtPago->fetch();

    if (!$pago || $pago['metodo'] !== 'Tarjeta') {
        throw new RuntimeException('RN-07: Solo se reembolsan pedidos pagados con tarjeta aprobada.');
    }

    // 1. Validar transición Recibido -> Cancelado (valida canal Web y ventana <= 2 min)
    cambiarEstadoPedido($pdo, (int)$pedido['id'], 'Cancelado');

    // 2. Ejecutar reembolso en Stripe
    $resStripe = reembolsarEnStripe((string)$pago['referencia_stripe']);
    if (!$resStripe['ok']) {
        throw new RuntimeException('Error de reembolso Stripe: ' . $resStripe['error']);
    }

    // 3. Transicionar Cancelado -> Reembolsado y marcar Pago como Reembolsado
    cambiarEstadoPedido($pdo, (int)$pedido['id'], 'Reembolsado');

    $pdo->commit();
    header('Location: ' . BASE_URL . '/seguimiento.php?folio=' . urlencode($folio) . '&token=' . urlencode($token) . '&ok=' . urlencode('Pedido cancelado y reembolso procesado automáticamente a tu tarjeta.'));
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    header('Location: ' . BASE_URL . '/seguimiento.php?folio=' . urlencode($folio) . '&token=' . urlencode($token) . '&error=' . urlencode($e->getMessage()));
    exit;
}