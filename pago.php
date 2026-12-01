<?php
// pago.php
// Crea el pedido en estado "Pago pendiente" (o reutiliza el mismo en reintento RN-11)
// y genera la Checkout Session en Stripe vía cURL (RF-12, RN-01, RN-02, RN-05, RN-09, RN-11).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/estados.php';

if (!estaAbiertoAhora($pdo)) {
    header('Location: ' . BASE_URL . '/index.php?tipo_aviso=peligro&aviso=' . urlencode('RN-02: Fuera del horario de atención no se aceptan pedidos ni pagos.'));
    exit;
}

$usuario = usuarioActual();
$pedidoIdReintento = (int)($_GET['reintentar_pedido_id'] ?? 0);
$tokenReintento = trim((string)($_GET['token'] ?? ''));

$error = '';
$pedido = null;

try {
    $pdo->beginTransaction();

    if ($pedidoIdReintento > 0 && $tokenReintento !== '') {
        // RN-11: Reintentar pago rechazado o cancelado en Stripe mientras el pedido siga en Pago pendiente
        $stmtRe = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? AND token_seguimiento = ? FOR UPDATE');
        $stmtRe->execute([$pedidoIdReintento, $tokenReintento]);
        $pedido = $stmtRe->fetch();

        if (!$pedido || $pedido['estado'] !== 'Pago pendiente') {
            throw new RuntimeException('Este pedido ya no está disponible para reintentar pago.');
        }

        // Registrar transición explícita Pago pendiente -> Pago pendiente (sección 5.3)
        cambiarEstadoPedido($pdo, (int)$pedido['id'], 'Pago pendiente');
    } else {
        if (empty($_SESSION['carrito']) || empty($_SESSION['checkout_datos'])) {
            $pdo->rollBack();
            header('Location: ' . BASE_URL . '/carrito.php');
            exit;
        }

        $modalidad = ($_SESSION['modalidad_pedido'] ?? 'Recoger') === 'Domicilio' ? 'Domicilio' : 'Recoger';
        $datosCheckout = $_SESSION['checkout_datos'];
        $config = $pdo->query('SELECT tarifa_envio FROM configuracion WHERE id = 1')->fetch();
        $tarifaEnvio = ($modalidad === 'Domicilio') ? (float)($config['tarifa_envio'] ?? 0) : 0.0;

        $stmtProdLock = $pdo->prepare('SELECT id, nombre, precio, stock, activo FROM productos WHERE id = ? FOR UPDATE');
        $subtotal = 0.0;
        $detallesValidados = [];

        foreach ($_SESSION['carrito'] as $item) {
            $stmtProdLock->execute([$item['producto_id']]);
            $prodDb = $stmtProdLock->fetch();

            if (!$prodDb || (int)$prodDb['activo'] !== 1) {
                throw new RuntimeException("El producto '{$item['nombre']}' ya no está activo.");
            }
            // RN-09: Validar stock al crear DetallePedido
            if ((int)$prodDb['stock'] <= 0 || (int)$item['cantidad'] > (int)$prodDb['stock']) {
                throw new RuntimeException("RN-09: Stock insuficiente para '{$prodDb['nombre']}' (disponible: {$prodDb['stock']}).");
            }

            $precioUnitario = (float)$prodDb['precio'];
            foreach ($item['opciones_elegidas'] ?? [] as $op) {
                $precioUnitario += (float)($op['precio_extra'] ?? 0);
            }

            $subtotal += ($precioUnitario * (int)$item['cantidad']);
            $detallesValidados[] = [
                'producto_id'       => $prodDb['id'],
                'nombre'            => $prodDb['nombre'],
                'cantidad'          => (int)$item['cantidad'],
                'precio_unitario'   => $precioUnitario,
                'opciones_elegidas' => $item['opciones_elegidas'] ?? [],
                'notas'             => $item['notas'] ?? '',
            ];
        }

        $total = $subtotal + $tarifaEnvio;
        $tokenSeguimiento = bin2hex(random_bytes(16));
        $clienteId = $usuario ? (int)$usuario['id'] : null;
        $nombreInv = $usuario ? null : $datosCheckout['nombre_invitado'];
        $contactoInv = $usuario ? null : $datosCheckout['contacto_invitado'];

        // Pedido web nace en "Pago pendiente" con numero_pedido NULL hasta aprobar pago
        $insPedido = $pdo->prepare(
            "INSERT INTO pedidos (numero_pedido, canal, modalidad, cliente_id, nombre_invitado, contacto_invitado, token_seguimiento, estado, subtotal, tarifa_envio, total)
             VALUES (NULL, 'Web', ?, ?, ?, ?, ?, 'Pago pendiente', ?, ?, ?)"
        );
        $insPedido->execute([
            $modalidad,
            $clienteId,
            $nombreInv,
            $contactoInv,
            $tokenSeguimiento,
            $subtotal,
            $tarifaEnvio,
            $total,
        ]);
        $nuevoPedidoId = (int)$pdo->lastInsertId();

        $insDet = $pdo->prepare(
            'INSERT INTO detalle_pedido (pedido_id, producto_id, cantidad, precio_unitario, opciones_elegidas, notas)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($detallesValidados as $d) {
            $insDet->execute([
                $nuevoPedidoId,
                $d['producto_id'],
                $d['cantidad'],
                $d['precio_unitario'],
                json_encode($d['opciones_elegidas'], JSON_UNESCAPED_UNICODE),
                $d['notas'] !== '' ? $d['notas'] : null,
            ]);
        }

        // Restricción del dominio: existe Entrega si y solo si modalidad = Domicilio
        if ($modalidad === 'Domicilio') {
            $insEnt = $pdo->prepare(
                "INSERT INTO entregas (pedido_id, repartidor_id, direccion, telefono, notas, estado)
                 VALUES (?, NULL, ?, ?, ?, 'Pendiente')"
            );
            $insEnt->execute([
                $nuevoPedidoId,
                $datosCheckout['direccion'],
                $datosCheckout['telefono'],
                $datosCheckout['notas_entrega'] !== '' ? $datosCheckout['notas_entrega'] : null,
            ]);
        }

        // Registrar Pago inicial en Pendiente (forma_pago_sat provisional '04', se ajusta a '04' o '28' al confirmar)
        $insPago = $pdo->prepare(
            "INSERT INTO pagos (pedido_id, metodo, forma_pago_sat, monto, estado, referencia_stripe, corte_caja_id)
             VALUES (?, 'Tarjeta', '04', ?, 'Pendiente', NULL, NULL)"
        );
        $insPago->execute([$nuevoPedidoId, $total]);

        $stmtFetchPed = $pdo->prepare('SELECT * FROM pedidos WHERE id = ?');
        $stmtFetchPed->execute([$nuevoPedidoId]);
        $pedido = $stmtFetchPed->fetch();
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $error = $e->getMessage();
}

// Construir Stripe Checkout Session por cURL
if ($error === '' && $pedido) {
    $stmtItems = $pdo->prepare(
        'SELECT dp.cantidad, dp.precio_unitario, dp.opciones_elegidas, pr.nombre
         FROM detalle_pedido dp
         JOIN productos pr ON pr.id = dp.producto_id
         WHERE dp.pedido_id = ?'
    );
    $stmtItems->execute([$pedido['id']]);
    $itemsPedido = $stmtItems->fetchAll();

    $postFields = [
        'mode'                       => 'payment',
        'allowed_payment_method_types[0]'    => 'card',
        'success_url'                => BASE_URL . '/confirmacion.php?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'                 => BASE_URL . '/pago.php?reintentar_pedido_id=' . $pedido['id'] . '&token=' . urlencode($pedido['token_seguimiento']),
        'metadata[pedido_id]'        => (string)$pedido['id'],
        'metadata[token_seguimiento]'=> (string)$pedido['token_seguimiento'],
    ];

    $idx = 0;
    foreach ($itemsPedido as $it) {
        $ops = json_decode((string)$it['opciones_elegidas'], true) ?: [];
        $nombreLinea = $it['nombre'];
        if (!empty($ops)) {
            $nombreLinea .= ' (' . implode(', ', array_column($ops, 'nombre')) . ')';
        }
        $postFields["line_items[$idx][price_data][currency]"] = 'mxn';
        $postFields["line_items[$idx][price_data][product_data][name]"] = $nombreLinea;
        $postFields["line_items[$idx][price_data][unit_amount]"] = (int)round((float)$it['precio_unitario'] * 100);
        $postFields["line_items[$idx][quantity]"] = (int)$it['cantidad'];
        $idx++;
    }

    if ((float)$pedido['tarifa_envio'] > 0) {
        $postFields["line_items[$idx][price_data][currency]"] = 'mxn';
        $postFields["line_items[$idx][price_data][product_data][name]"] = 'Envío a domicilio MokaHome';
        $postFields["line_items[$idx][price_data][unit_amount]"] = (int)round((float)$pedido['tarifa_envio'] * 100);
        $postFields["line_items[$idx][quantity]"] = 1;
    }

    $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($postFields),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . STRIPE_SECRET_KEY,
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);
    $respuesta = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $stripeData = json_decode((string)$respuesta, true);

    if ($httpCode >= 200 && $httpCode < 300 && !empty($stripeData['url']) && !empty($stripeData['id'])) {
        $updRef = $pdo->prepare(
            "UPDATE pagos SET referencia_stripe = ?, estado = 'Pendiente' WHERE pedido_id = ? ORDER BY id DESC LIMIT 1"
        );
        $updRef->execute([$stripeData['id'], $pedido['id']]);

        // Vaciar carrito de sesión una vez creada la sesión de pago
        unset($_SESSION['carrito']);

        header('Location: ' . $stripeData['url']);
        exit;
    } else {
        $detalleStripe = $stripeData['error']['message'] ?? $curlErr ?: 'Verifica tu llave STRIPE_SECRET_KEY en config/claves.php';
        $error = 'No se pudo iniciar la sesión de Stripe Checkout: ' . $detalleStripe;
    }
}

$tituloPagina = 'Pago con Tarjeta — MokaHome';
require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta" style="max-width:560px; margin:20px auto;">
    <h1>Pago en línea (Stripe Checkout)</h1>
    <div class="alerta alerta-peligro" role="alert"><?= e($error) ?></div>
    <div class="acciones-fila">
        <a href="<?= BASE_URL ?>/carrito.php" class="btn btn-secundario">Volver al carrito</a>
        <?php if ($pedido && $pedido['estado'] === 'Pago pendiente'): ?>
            <a href="<?= BASE_URL ?>/pago.php?reintentar_pedido_id=<?= (int)$pedido['id'] ?>&token=<?= urlencode($pedido['token_seguimiento']) ?>" class="btn btn-primario">
                Reintentar pago
            </a>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>