<?php
// api/stripe_webhook.php
// Webhook de Stripe para checkout.session.completed y checkout.session.expired (RN-01, RN-11).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/estados.php';

$payload = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

/**
 * Verifica firma HMAC-SHA256 de Stripe si STRIPE_WEBHOOK_SECRET está configurado.
 */
function verificarFirmaStripe(string $payload, string $sigHeader, string $secret): bool
{
    if ($secret === '' || str_starts_with($secret, 'whsec_REEMPLAZAR')) {
        return true; // Permite pruebas locales si aún no se pega el secreto de Stripe CLI
    }
    $partes = [];
    foreach (explode(',', $sigHeader) as $item) {
        $kv = explode('=', trim($item), 2);
        if (count($kv) === 2) {
            $partes[$kv[0]] = $kv[1];
        }
    }
    if (empty($partes['t']) || empty($partes['v1'])) {
        return false;
    }
    $signedPayload = $partes['t'] . '.' . $payload;
    $esperada = hash_hmac('sha256', $signedPayload, $secret);
    return hash_equals($esperada, $partes['v1']);
}

if (!verificarFirmaStripe($payload, $sigHeader, STRIPE_WEBHOOK_SECRET)) {
    http_response_code(400);
    exit('Firma de webhook inválida.');
}

$evento = json_decode($payload, true);
if (!is_array($evento) || empty($evento['type'])) {
    http_response_code(400);
    exit('Payload inválido.');
}

$tipo = $evento['type'];
$objeto = $evento['data']['object'] ?? [];
$pedidoId = (int)($objeto['metadata']['pedido_id'] ?? 0);

if ($pedidoId > 0) {
    try {
        $pdo->beginTransaction();

        $stmtPed = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
        $stmtPed->execute([$pedidoId]);
        $pedido = $stmtPed->fetch();

        if ($pedido && $pedido['estado'] === 'Pago pendiente') {
            if ($tipo === 'checkout.session.completed' && ($objeto['payment_status'] ?? '') === 'paid') {
                $ref = $objeto['payment_intent'] ?? ($objeto['id'] ?? null);
                $updPago = $pdo->prepare(
                    "UPDATE pagos SET estado = 'Aprobado', referencia_stripe = ?, fecha = NOW()
                     WHERE pedido_id = ? ORDER BY id DESC LIMIT 1"
                );
                $updPago->execute([$ref, $pedidoId]);
                cambiarEstadoPedido($pdo, $pedidoId, 'Recibido');
            } elseif ($tipo === 'checkout.session.expired') {
                // RN-11: Si la sesión de pago expira, el pedido pasa a Cancelado
                $updPago = $pdo->prepare(
                    "UPDATE pagos SET estado = 'Rechazado' WHERE pedido_id = ? ORDER BY id DESC LIMIT 1"
                );
                $updPago->execute([$pedidoId]);
                cambiarEstadoPedido($pdo, $pedidoId, 'Cancelado');
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        exit('Error procesando webhook: ' . $e->getMessage());
    }
}

http_response_code(200);
echo 'OK';