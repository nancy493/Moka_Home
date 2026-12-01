<?php
// tienda/pedido.php
// Registro de pedido en tienda por el Colaborador (RF-03, RN-01, RN-02, RN-05, RN-09).
// Se crea en estado "Pago pendiente" y pasa inmediatamente a cobro.php para cobrar en efectivo antes de cocina.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/estados.php';
exigirRol(['Colaborador']);

$tituloPagina = 'Nuevo Pedido en Tienda — MokaHome';
$abierto = estaAbiertoAhora($pdo);
$error = '';

$productos = $pdo->query(
    'SELECT p.id, p.nombre, p.precio, p.stock, c.nombre AS categoria_nombre
     FROM productos p
     JOIN categorias c ON c.id = p.categoria_id
     WHERE p.activo = 1
     ORDER BY c.orden ASC, p.nombre ASC'
)->fetchAll();

$opciones = $pdo->query(
    'SELECT id, nombre, tipo, precio_extra FROM opciones_personalizacion ORDER BY tipo, nombre'
)->fetchAll();

$stmtProdOpciones = $pdo->query('SELECT producto_id, opcion_id FROM producto_opcion');
$mapaOpcionesProd = [];
foreach ($stmtProdOpciones as $rel) {
    $mapaOpcionesProd[$rel['producto_id']][] = $rel['opcion_id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token de seguridad inválido.';
    } elseif (!$abierto) {
        $error = 'RN-02: Fuera del horario de atención no se pueden registrar pedidos.';
    } else {
        $nombreCliente = trim((string)($_POST['nombre_cliente'] ?? 'Cliente mostrador'));
        if ($nombreCliente === '') {
            $nombreCliente = 'Cliente mostrador';
        }
        $cantidades = $_POST['cantidad'] ?? [];
        $opcionesPost = $_POST['opciones'] ?? [];
        $notasPost = $_POST['notas'] ?? [];

        try {
            $pdo->beginTransaction();

            $lineas = [];
            $subtotal = 0.0;

            $stmtProdLock = $pdo->prepare('SELECT id, nombre, precio, stock, activo FROM productos WHERE id = ? FOR UPDATE');
            $stmtOpInfo = $pdo->prepare('SELECT id, nombre, tipo, precio_extra FROM opciones_personalizacion WHERE id = ?');

            foreach ($cantidades as $prodId => $cantRaw) {
                $cantidad = (int)$cantRaw;
                if ($cantidad <= 0) {
                    continue;
                }

                $stmtProdLock->execute([$prodId]);
                $prod = $stmtProdLock->fetch();

                if (!$prod || (int)$prod['activo'] !== 1) {
                    throw new RuntimeException("El producto seleccionado no está disponible.");
                }
                // RN-09: Producto agotado no puede añadirse
                if ((int)$prod['stock'] <= 0 || $cantidad > (int)$prod['stock']) {
                    throw new RuntimeException("RN-09: Stock insuficiente para {$prod['nombre']} (disponible: {$prod['stock']}).");
                }

                $precioUnitario = (float)$prod['precio'];
                $opcionesElegidas = [];
                $permitidasProd = $mapaOpcionesProd[$prodId] ?? [];

                $opsElegidasIds = $opcionesPost[$prodId] ?? [];
                if (is_array($opsElegidasIds)) {
                    foreach ($opsElegidasIds as $opId) {
                        if (!in_array($opId, $permitidasProd, true)) {
                            continue;
                        }
                        $stmtOpInfo->execute([$opId]);
                        $opRow = $stmtOpInfo->fetch();
                        if ($opRow) {
                            $precioUnitario += (float)$opRow['precio_extra'];
                            $opcionesElegidas[] = [
                                'id'           => $opRow['id'],
                                'nombre'       => $opRow['nombre'],
                                'tipo'         => $opRow['tipo'],
                                'precio_extra' => (float)$opRow['precio_extra'],
                            ];
                        }
                    }
                }

                $lineaSubtotal = $precioUnitario * $cantidad;
                $subtotal += $lineaSubtotal;

                $lineas[] = [
                    'producto_id'       => $prod['id'],
                    'cantidad'          => $cantidad,
                    'precio_unitario'   => $precioUnitario,
                    'opciones_elegidas' => json_encode($opcionesElegidas, JSON_UNESCAPED_UNICODE),
                    'notas'             => trim((string)($notasPost[$prodId] ?? '')),
                ];
            }

            if (empty($lineas)) {
                throw new RuntimeException('Selecciona al menos un producto con cantidad mayor a 0.');
            }

            $tokenSeguimiento = bin2hex(random_bytes(16));
            // Pedido en tienda nace en Pago pendiente hasta confirmar el cobro en caja (RN-01)
            $insPedido = $pdo->prepare(
                "INSERT INTO pedidos (numero_pedido, canal, modalidad, cliente_id, nombre_invitado, contacto_invitado, token_seguimiento, estado, subtotal, tarifa_envio, total)
                 VALUES (NULL, 'Tienda', 'Recoger', NULL, ?, 'Mostrador', ?, 'Pago pendiente', ?, 0.00, ?)"
            );
            $insPedido->execute([$nombreCliente, $tokenSeguimiento, $subtotal, $subtotal]);
            $pedidoId = (int)$pdo->lastInsertId();

            $insDet = $pdo->prepare(
                'INSERT INTO detalle_pedido (pedido_id, producto_id, cantidad, precio_unitario, opciones_elegidas, notas)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($lineas as $l) {
                $insDet->execute([
                    $pedidoId,
                    $l['producto_id'],
                    $l['cantidad'],
                    $l['precio_unitario'],
                    $l['opciones_elegidas'],
                    $l['notas'] !== '' ? $l['notas'] : null,
                ]);
            }

            $pdo->commit();
            header('Location: cobro.php?pedido_id=' . $pedidoId);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }
}

$opcionesPorId = [];
foreach ($opciones as $o) {
    $opcionesPorId[$o['id']] = $o;
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Registrar Pedido en Tienda</h1>
            <p style="color:var(--texto-secundario); margin:0;">Después de registrar los productos, se realiza el cobro en efectivo antes de pasar a cocina (RN-01).</p>
        </div>
        <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
    </div>
</div>

<?php if (!$abierto): ?>
    <div class="alerta alerta-peligro" role="alert">
        <strong>Horario cerrado (RN-02):</strong> No se pueden registrar pedidos fuera del horario de atención.
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">

    <div class="tarjeta">
        <div class="campo-grupo" style="max-width:420px; margin-bottom:0;">
            <label for="nombre_cliente">Nombre del cliente (para llamar en mostrador)</label>
            <input type="text" id="nombre_cliente" name="nombre_cliente" placeholder="Ej. Ana López" required>
        </div>
    </div>

    <div class="tarjeta">
        <h2>Seleccionar productos</h2>
        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Producto</th>
                <th>Precio base</th>
                <th>Stock</th>
                <th>Personalización y notas</th>
                <th>Cantidad</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($productos as $p): ?>
                <?php
                $agotado = ((int)$p['stock'] <= 0);
                $opsProd = $mapaOpcionesProd[$p['id']] ?? [];
                ?>
                <tr>
                    <td data-label="Producto">
                        <strong><?= e($p['nombre']) ?></strong><br>
                        <small style="color:var(--texto-secundario);"><?= e($p['categoria_nombre']) ?></small>
                    </td>
                    <td data-label="Precio base">$<?= number_format((float)$p['precio'], 2) ?></td>
                    <td data-label="Stock">
                        <?php if ($agotado): ?>
                            <span class="etiqueta etiqueta-agotado">Agotado</span>
                        <?php else: ?>
                            <?= (int)$p['stock'] ?> disp.
                        <?php endif; ?>
                    </td>
                    <td data-label="Opciones">
                        <?php if (!$agotado && !empty($opsProd)): ?>
                            <?php foreach ($opsProd as $opId): ?>
                                <?php if (!isset($opcionesPorId[$opId])) continue; $op = $opcionesPorId[$opId]; ?>
                                <label class="campo-check" style="min-height:28px; font-size:0.88rem;">
                                    <input type="checkbox" name="opciones[<?= e($p['id']) ?>][]" value="<?= e($op['id']) ?>">
                                    <span><?= e($op['nombre']) ?> (+\$<?= number_format((float)$op['precio_extra'], 2) ?>)</span>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <?php if (!$agotado): ?>
                            <input type="text" name="notas[<?= e($p['id']) ?>]" placeholder="Notas (ej. sin azúcar)" style="margin-top:6px;">
                        <?php endif; ?>
                    </td>
                    <td data-label="Cantidad">
                        <?php if ($agotado): ?>
                            <input type="number" value="0" disabled style="width:90px;">
                        <?php else: ?>
                            <input type="number" name="cantidad[<?= e($p['id']) ?>]" min="0" max="<?= (int)$p['stock'] ?>" value="0" style="width:90px;">
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top:18px;">
            <button type="submit" class="btn btn-primario" <?= !$abierto ? 'disabled' : '' ?>>
                Continuar al cobro en caja
            </button>
        </div>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>