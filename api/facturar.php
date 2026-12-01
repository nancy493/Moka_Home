<?php
// api/facturar.php
// Emite factura electrónica (CFDI) en Facturapi (modo Sandbox sk_test_) vía cURL (RF-16, RN-06, RN-07).
// Valida: pedido existe, pagado, estado Entregado, facturado = 0, dentro del mes de compra,
// y si es invitado valida folio (numero_pedido) y total.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verificarCsrf($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Solicitud inválida.']);
    exit;
}

$usuario = usuarioActual();
$folio = trim((string)($_POST['folio'] ?? ''));
$totalIngresado = (float)($_POST['total'] ?? 0);

$rfc = strtoupper(trim((string)($_POST['rfc'] ?? '')));
$razonSocial = trim((string)($_POST['razon_social'] ?? ''));
$codigoPostal = trim((string)($_POST['codigo_postal'] ?? ''));
$regimenFiscal = trim((string)($_POST['regimen_fiscal'] ?? '601'));
$usoCfdi = trim((string)($_POST['uso_cfdi'] ?? 'G03'));
$correo = trim((string)($_POST['correo'] ?? ''));

if ($folio === '' || $rfc === '' || $razonSocial === '' || $codigoPostal === '' || $correo === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Completa todos los campos fiscales obligatorios.']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmtPed = $pdo->prepare('SELECT * FROM pedidos WHERE numero_pedido = ? FOR UPDATE');
    $stmtPed->execute([$folio]);
    $pedido = $stmtPed->fetch();

    if (!$pedido) {
        throw new RuntimeException('No se encontró ningún pedido con el número de folio indicado.');
    }

    // Validación para cliente invitado o sin sesión: verificar folio y total del ticket (RN-06)
    if (!$usuario) {
        if (abs((float)$pedido['total'] - $totalIngresado) > 0.01) {
            throw new RuntimeException('El total ingresado no coincide con el ticket del pedido.');
        }
    } elseif ($usuario['rol'] === 'Cliente') {
        if ((int)$pedido['cliente_id'] !== (int)$usuario['id']) {
            // Si un cliente registrado consulta con folio y total de otro pedido, validar coincidencia de total
            if (abs((float)$pedido['total'] - $totalIngresado) > 0.01) {
                throw new RuntimeException('El pedido no pertenece a tu cuenta y el total no coincide.');
            }
        }
    }

    // RN-06: Solo se factura un pedido Entregado, una vez por pedido y hasta el último día del mes de compra
    if ($pedido['estado'] !== 'Entregado') {
        throw new RuntimeException('RN-06: Solo se pueden facturar pedidos en estado Entregado.');
    }
    if ((int)$pedido['facturado'] === 1) {
        throw new RuntimeException('RN-06: Este pedido ya fue facturado anteriormente.');
    }

    $stmtPago = $pdo->prepare("SELECT * FROM pagos WHERE pedido_id = ? AND estado = 'Aprobado' ORDER BY id DESC LIMIT 1");
    $stmtPago->execute([$pedido['id']]);
    $pago = $stmtPago->fetch();
    if (!$pago) {
        throw new RuntimeException('RN-06: El pedido no cuenta con un pago aprobado.');
    }

    // Verificar que estemos dentro del mes calendario de la compra
    $dtCompra = new DateTime($pedido['fecha'], new DateTimeZone('America/Mexico_City'));
    $dtHoy = new DateTime('now', new DateTimeZone('America/Mexico_City'));
    if ($dtCompra->format('Y-m') !== $dtHoy->format('Y-m')) {
        throw new RuntimeException('RN-06: El plazo para facturar este pedido venció al cerrar el mes de la compra.');
    }

    // Recolectar productos con claves SAT (SUPUESTO: se incluye envío como concepto si tarifa_envio > 0)
    $stmtDet = $pdo->prepare(
        'SELECT dp.cantidad, dp.precio_unitario, dp.opciones_elegidas,
                pr.nombre, pr.clave_sat_producto, pr.clave_sat_unidad
         FROM detalle_pedido dp
         JOIN productos pr ON pr.id = dp.producto_id
         WHERE dp.pedido_id = ?'
    );
    $stmtDet->execute([$pedido['id']]);
    $detalles = $stmtDet->fetchAll();

    $itemsFacturapi = [];
    foreach ($detalles as $d) {
        $ops = json_decode((string)$d['opciones_elegidas'], true) ?: [];
        $desc = $d['nombre'];
        if (!empty($ops)) {
            $desc .= ' (' . implode(', ', array_column($ops, 'nombre')) . ')';
        }
        $itemsFacturapi[] = [
            'quantity' => (int)$d['cantidad'],
            'product'  => [
                'description'     => $desc,
                'product_key'     => (string)$d['clave_sat_producto'],
                'unit_key'        => (string)$d['clave_sat_unidad'],
                'price'           => (float)$d['precio_unitario'],
                'tax_included'    => defined('IVA_INCLUIDO') ? (bool)IVA_INCLUIDO : true,
                'taxes'           => [
                    [
                        'type' => 'IVA',
                        'rate' => defined('IVA_TASA') ? (float)IVA_TASA : 0.16,
                    ],
                ],
            ],
        ];
    }

    if ((float)$pedido['tarifa_envio'] > 0) {
        $itemsFacturapi[] = [
            'quantity' => 1,
            'product'  => [
                'description'  => 'Servicio de entrega a domicilio MokaHome',
                'product_key'  => '78101802', // SUPUESTO: clave SAT de muestra para transporte de carga/paquetería
                'unit_key'     => 'E48',      // SUPUESTO: clave SAT de muestra para unidad de servicio
                'price'        => (float)$pedido['tarifa_envio'],
                'tax_included' => defined('IVA_INCLUIDO') ? (bool)IVA_INCLUIDO : true,
                'taxes'        => [
                    [
                        'type' => 'IVA',
                        'rate' => defined('IVA_TASA') ? (float)IVA_TASA : 0.16,
                    ],
                ],
            ],
        ];
    }

    $payloadFacturapi = [
        'customer' => [
            'legal_name' => $razonSocial,
            'tax_id'     => $rfc,
            'tax_system' => $regimenFiscal,
            'email'      => $correo,
            'address'    => [
                'zip' => $codigoPostal,
            ],
        ],
        'items'        => $itemsFacturapi,
        'payment_form' => (string)$pago['forma_pago_sat'], // '01', '04' o '28'
        'use'          => $usoCfdi,
    ];

    $ch = curl_init('https://www.facturapi.io/v2/invoices');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payloadFacturapi, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . FACTURAPI_SECRET_KEY,
            'Content-Type: application/json',
        ],
    ]);
    $respuestaRaw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $respData = json_decode((string)$respuestaRaw, true);

    if ($httpCode < 200 || $httpCode >= 300 || empty($respData['id'])) {
        $msgErrorApi = $respData['message'] ?? ($curlErr ?: 'Error al timbrar CFDI en Facturapi.');
        throw new RuntimeException('Facturapi: ' . $msgErrorApi);
    }

    $idFacturapi = (string)$respData['id'];
    $uuid = (string)($respData['uuid'] ?? ($respData['stamp']['uuid'] ?? $idFacturapi));

    $insFac = $pdo->prepare(
        'INSERT INTO facturas (pedido_id, id_facturapi, uuid, rfc_receptor) VALUES (?, ?, ?, ?)'
    );
    $insFac->execute([$pedido['id'], $idFacturapi, $uuid, $rfc]);

    $updPed = $pdo->prepare('UPDATE pedidos SET facturado = 1 WHERE id = ?');
    $updPed->execute([$pedido['id']]);

    // Si es cliente registrado, guardar o actualizar sus datos fiscales (RF-21)
    if ($usuario && $usuario['rol'] === 'Cliente') {
        $stmtDf = $pdo->prepare('SELECT id FROM datos_fiscales WHERE usuario_id = ? LIMIT 1');
        $stmtDf->execute([(int)$usuario['id']]);
        if ($stmtDf->fetch()) {
            $updDf = $pdo->prepare(
                'UPDATE datos_fiscales
                 SET rfc = ?, razon_social = ?, codigo_postal = ?, regimen_fiscal = ?, uso_cfdi = ?, correo = ?
                 WHERE usuario_id = ?'
            );
            $updDf->execute([$rfc, $razonSocial, $codigoPostal, $regimenFiscal, $usoCfdi, $correo, (int)$usuario['id']]);
        } else {
            $insDf = $pdo->prepare(
                'INSERT INTO datos_fiscales (usuario_id, rfc, razon_social, codigo_postal, regimen_fiscal, uso_cfdi, correo)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $insDf->execute([(int)$usuario['id'], $rfc, $razonSocial, $codigoPostal, $regimenFiscal, $usoCfdi, $correo]);
        }
    }

    $pdo->commit();

    echo json_encode([
        'ok'           => true,
        'id_facturapi' => $idFacturapi,
        'uuid'         => $uuid,
        'rfc_receptor' => $rfc,
        'mensaje'      => 'Factura emitida correctamente.',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}