<?php
// carrito.php
// Carrito en sesión PHP ($_SESSION['carrito']), personalización (tamaño, leche, extras)
// y elección de modalidad (Recoger o Domicilio) (RF-10, RF-11, RN-02, RN-08, RN-09).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/estados.php';

if (!isset($_SESSION['carrito']) || !is_array($_SESSION['carrito'])) {
    $_SESSION['carrito'] = [];
}
if (!isset($_SESSION['modalidad_pedido'])) {
    $_SESSION['modalidad_pedido'] = 'Recoger';
}

$tituloPagina = 'Carrito y Personalización — MokaHome';
$abierto = estaAbiertoAhora($pdo);
$config = $pdo->query('SELECT moneda, tarifa_envio FROM configuracion WHERE id = 1')->fetch();
$moneda = $config['moneda'] ?? 'MXN';
$tarifaEnvio = (float)($config['tarifa_envio'] ?? 0);

$mensajeOk = '';
$mensajeError = '';

// Producto preseleccionado desde index.php?agregar={id}
$productoSeleccionarId = trim((string)($_GET['agregar'] ?? ''));
$productoConfigurar = null;
$opcionesDisponiblesProducto = [];

if ($productoSeleccionarId !== '') {
    $stmtP = $pdo->prepare('SELECT id, nombre, descripcion, precio, stock, activo FROM productos WHERE id = ? LIMIT 1');
    $stmtP->execute([$productoSeleccionarId]);
    $prodTmp = $stmtP->fetch();

    if (!$prodTmp || (int)$prodTmp['activo'] !== 1) {
        $mensajeError = 'El producto seleccionado no está disponible.';
    } elseif ((int)$prodTmp['stock'] <= 0) {
        // RN-09: Producto agotado no puede añadirse
        $mensajeError = "RN-09: '{$prodTmp['nombre']}' está agotado y no puede añadirse al carrito.";
    } else {
        $productoConfigurar = $prodTmp;
        $stmtOps = $pdo->prepare(
            'SELECT op.id, op.nombre, op.tipo, op.precio_extra
             FROM opciones_personalizacion op
             JOIN producto_opcion po ON po.opcion_id = op.id
             WHERE po.producto_id = ?
             ORDER BY FIELD(op.tipo, "tamano", "leche", "extra"), op.precio_extra ASC, op.nombre ASC'
        );
        $stmtOps->execute([$productoSeleccionarId]);
        $opcionesDisponiblesProducto = $stmtOps->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $accion = $_POST['accion'] ?? '';

        if ($accion === 'agregar_item') {
            $prodId = trim((string)($_POST['producto_id'] ?? ''));
            $cantidad = max(1, (int)($_POST['cantidad'] ?? 1));
            $notas = trim((string)($_POST['notas'] ?? ''));

            $stmtP = $pdo->prepare('SELECT id, nombre, precio, stock, activo FROM productos WHERE id = ? LIMIT 1');
            $stmtP->execute([$prodId]);
            $prod = $stmtP->fetch();

            if (!$prod || (int)$prod['activo'] !== 1) {
                $mensajeError = 'Producto no disponible.';
            } elseif ((int)$prod['stock'] <= 0) {
                $mensajeError = "RN-09: '{$prod['nombre']}' está agotado.";
            } else {
                // Calcular cantidad ya acumulada de este producto en carrito
                $cantidadEnCarrito = 0;
                foreach ($_SESSION['carrito'] as $it) {
                    if ($it['producto_id'] === $prodId) {
                        $cantidadEnCarrito += (int)$it['cantidad'];
                    }
                }
                if (($cantidadEnCarrito + $cantidad) > (int)$prod['stock']) {
                    $mensajeError = "Stock insuficiente para '{$prod['nombre']}'. Disponible: {$prod['stock']}.";
                } else {
                    // Opciones permitidas del producto
                    $stmtOps = $pdo->prepare(
                        'SELECT op.id, op.nombre, op.tipo, op.precio_extra
                         FROM opciones_personalizacion op
                         JOIN producto_opcion po ON po.opcion_id = op.id
                         WHERE po.producto_id = ?'
                    );
                    $stmtOps->execute([$prodId]);
                    $opsPermitidas = [];
                    foreach ($stmtOps->fetchAll() as $opRow) {
                        $opsPermitidas[$opRow['id']] = $opRow;
                    }

                    $opcionesElegidas = [];
                    $precioUnitario = (float)$prod['precio'];

                    // Tamaño (radio) y Leche (radio) y Extras (checkboxes)
                    $idsSeleccionados = [];
                    if (!empty($_POST['opcion_tamano'])) {
                        $idsSeleccionados[] = (string)$_POST['opcion_tamano'];
                    }
                    if (!empty($_POST['opcion_leche'])) {
                        $idsSeleccionados[] = (string)$_POST['opcion_leche'];
                    }
                    if (!empty($_POST['opciones_extra']) && is_array($_POST['opciones_extra'])) {
                        foreach ($_POST['opciones_extra'] as $exId) {
                            $idsSeleccionados[] = (string)$exId;
                        }
                    }

                    foreach (array_unique($idsSeleccionados) as $opId) {
                        if (isset($opsPermitidas[$opId])) {
                            $opData = $opsPermitidas[$opId];
                            $precioUnitario += (float)$opData['precio_extra'];
                            $opcionesElegidas[] = [
                                'id'           => $opData['id'],
                                'nombre'       => $opData['nombre'],
                                'tipo'         => $opData['tipo'],
                                'precio_extra' => (float)$opData['precio_extra'],
                            ];
                        }
                    }

                    $claveItem = bin2hex(random_bytes(8));
                    $_SESSION['carrito'][$claveItem] = [
                        'producto_id'       => $prod['id'],
                        'nombre'            => $prod['nombre'],
                        'cantidad'          => $cantidad,
                        'precio_unitario'   => $precioUnitario,
                        'opciones_elegidas' => $opcionesElegidas,
                        'notas'             => $notas,
                    ];

                    $productoConfigurar = null;
                    $mensajeOk = "Se añadió '{$prod['nombre']}' al carrito.";
                }
            }
        } elseif ($accion === 'eliminar_item') {
            $clave = (string)($_POST['clave'] ?? '');
            unset($_SESSION['carrito'][$clave]);
            $mensajeOk = 'Producto eliminado del carrito.';
        } elseif ($accion === 'cambiar_modalidad') {
            $mod = ($_POST['modalidad'] ?? 'Recoger') === 'Domicilio' ? 'Domicilio' : 'Recoger';
            $_SESSION['modalidad_pedido'] = $mod;
            $mensajeOk = "Modalidad actualizada a: {$mod}.";
        } elseif ($accion === 'continuar_datos') {
            $mod = ($_POST['modalidad'] ?? 'Recoger') === 'Domicilio' ? 'Domicilio' : 'Recoger';
            $_SESSION['modalidad_pedido'] = $mod;

            if (!$abierto) {
                $mensajeError = 'RN-02: MokaHome está cerrado en este momento. No se aceptan pedidos fuera de horario.';
            } elseif (empty($_SESSION['carrito'])) {
                $mensajeError = 'Tu carrito está vacío.';
            } else {
                header('Location: ' . BASE_URL . '/datos.php');
                exit;
            }
        }
    }
}

$modalidadActual = $_SESSION['modalidad_pedido'];
$subtotalCarrito = 0.0;
foreach ($_SESSION['carrito'] as $item) {
    $subtotalCarrito += ((float)$item['precio_unitario'] * (int)$item['cantidad']);
}
$envioAplicado = ($modalidadActual === 'Domicilio') ? $tarifaEnvio : 0.0;
$totalEstimado = $subtotalCarrito + $envioAplicado;

require_once __DIR__ . '/includes/header.php';
?>

<?php if (!$abierto): ?>
    <div class="alerta alerta-peligro" role="alert">
        <strong>Cerrado fuera de horario (RN-02):</strong> Actualmente no se pueden procesar pedidos web ni pagos.
    </div>
<?php endif; ?>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= e($mensajeOk) ?></div>
<?php endif; ?>
<?php if ($mensajeError !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($mensajeError) ?></div>
<?php endif; ?>

<?php if ($productoConfigurar): ?>
    <section class="tarjeta" style="border:2px solid var(--dorado-moka);">
        <h2>Personalizar: <?= e($productoConfigurar['nombre']) ?></h2>
        <p style="color:var(--texto-secundario);">
            <?= e((string)$productoConfigurar['descripcion']) ?> · Precio base: <strong>$<?= number_format((float)$productoConfigurar['precio'], 2) ?> <?= e($moneda) ?></strong>
        </p>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
            <input type="hidden" name="accion" value="agregar_item">
            <input type="hidden" name="producto_id" value="<?= e($productoConfigurar['id']) ?>">

            <?php
            $tamanos = array_filter($opcionesDisponiblesProducto, fn($o) => $o['tipo'] === 'tamano');
            $leches  = array_filter($opcionesDisponiblesProducto, fn($o) => $o['tipo'] === 'leche');
            $extras  = array_filter($opcionesDisponiblesProducto, fn($o) => $o['tipo'] === 'extra');
            ?>

            <?php if (!empty($tamanos)): ?>
                <div class="campo-grupo">
                    <label>Tamaño</label>
                    <?php $primero = true; foreach ($tamanos as $t): ?>
                        <label class="campo-check">
                            <input type="radio" name="opcion_tamano" value="<?= e($t['id']) ?>" <?= $primero ? 'checked' : '' ?>>
                            <span><?= e($t['nombre']) ?> (+\$<?= number_format((float)$t['precio_extra'], 2) ?>)</span>
                        </label>
                    <?php $primero = false; endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($leches)): ?>
                <div class="campo-grupo">
                    <label>Tipo de leche</label>
                    <?php $primero = true; foreach ($leches as $l): ?>
                        <label class="campo-check">
                            <input type="radio" name="opcion_leche" value="<?= e($l['id']) ?>" <?= $primero ? 'checked' : '' ?>>
                            <span><?= e($l['nombre']) ?> (+\$<?= number_format((float)$l['precio_extra'], 2) ?>)</span>
                        </label>
                    <?php $primero = false; endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($extras)): ?>
                <div class="campo-grupo">
                    <label>Extras</label>
                    <?php foreach ($extras as $ex): ?>
                        <label class="campo-check">
                            <input type="checkbox" name="opciones_extra[]" value="<?= e($ex['id']) ?>">
                            <span><?= e($ex['nombre']) ?> (+\$<?= number_format((float)$ex['precio_extra'], 2) ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="rejilla-2">
                <div class="campo-grupo">
                    <label for="cantidad_prod">Cantidad (máx. <?= (int)$productoConfigurar['stock'] ?>)</label>
                    <input type="number" id="cantidad_prod" name="cantidad" min="1" max="<?= (int)$productoConfigurar['stock'] ?>" value="1" required>
                </div>
                <div class="campo-grupo">
                    <label for="notas_prod">Notas especiales (opcional)</label>
                    <input type="text" id="notas_prod" name="notas" maxlength="255" placeholder="Ej. bien caliente, sin canela">
                </div>
            </div>

            <div class="acciones-fila">
                <button type="submit" class="btn btn-primario">Agregar al carrito</button>
                <a href="<?= BASE_URL ?>/index.php" class="btn btn-secundario">Seguir viendo menú</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<div class="rejilla-2">
    <section class="tarjeta">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <h1 style="margin:0;">Tu carrito</h1>
            <a href="<?= BASE_URL ?>/index.php" class="btn btn-secundario">+ Agregar más productos</a>
        </div>

        <?php if (empty($_SESSION['carrito'])): ?>
            <p style="color:var(--texto-secundario);">Aún no tienes productos en tu carrito.</p>
        <?php else: ?>
            <?php foreach ($_SESSION['carrito'] as $clave => $item): ?>
                <div class="tarjeta" style="margin-bottom:12px; background:var(--crema-fondo);">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
                        <div>
                            <strong><?= (int)$item['cantidad'] ?>x <?= e($item['nombre']) ?></strong>
                            <?php if (!empty($item['opciones_elegidas'])): ?>
                                <div style="font-size:0.88rem; color:var(--texto-secundario);">
                                    <?= e(implode(' · ', array_column($item['opciones_elegidas'], 'nombre'))) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($item['notas'])): ?>
                                <div style="font-size:0.85rem; color:var(--cafe-tostado);">Nota: <?= e($item['notas']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div style="text-align:right;">
                            <strong>$<?= number_format((float)$item['precio_unitario'] * (int)$item['cantidad'], 2) ?> <?= e($moneda) ?></strong>
                            <form method="post" style="margin-top:6px;">
                                <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                                <input type="hidden" name="accion" value="eliminar_item">
                                <input type="hidden" name="clave" value="<?= e($clave) ?>">
                                <button type="submit" class="btn btn-peligro" style="padding:6px 12px; min-height:36px;">Quitar</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <aside class="tarjeta">
        <h2>Resumen y modalidad</h2>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">

            <div class="campo-grupo">
                <label>¿Cómo deseas recibir tu pedido?</label>
                <label class="campo-check">
                    <input type="radio" name="modalidad" value="Recoger" <?= $modalidadActual === 'Recoger' ? 'checked' : '' ?> onchange="this.form.accion.value='cambiar_modalidad'; this.form.submit();">
                    <span>Recoger en tienda ($0.00 envío)</span>
                </label>
                <label class="campo-check">
                    <input type="radio" name="modalidad" value="Domicilio" <?= $modalidadActual === 'Domicilio' ? 'checked' : '' ?> onchange="this.form.accion.value='cambiar_modalidad'; this.form.submit();">
                    <span>Entrega a domicilio (+\$<?= number_format($tarifaEnvio, 2) ?>)</span>
                </label>
            </div>

            <hr style="border:none; border-top:1px solid var(--crema-borde); margin:14px 0;">

            <p style="display:flex; justify-content:space-between; margin:6px 0;">
                <span>Subtotal:</span>
                <strong>$<?= number_format($subtotalCarrito, 2) ?> <?= e($moneda) ?></strong>
            </p>
            <p style="display:flex; justify-content:space-between; margin:6px 0;">
                <span>Envío fijo (RN-08):</span>
                <strong>$<?= number_format($envioAplicado, 2) ?> <?= e($moneda) ?></strong>
            </p>
            <p style="display:flex; justify-content:space-between; font-size:1.2rem; margin:12px 0;">
                <span>Total:</span>
                <strong>$<?= number_format($totalEstimado, 2) ?> <?= e($moneda) ?></strong>
            </p>

            <input type="hidden" name="accion" value="continuar_datos">
            <button type="submit" class="btn btn-primario" style="width:100%;" <?= (empty($_SESSION['carrito']) || !$abierto) ? 'disabled' : '' ?>>
                Continuar a datos y pago
            </button>
        </form>
    </aside>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>