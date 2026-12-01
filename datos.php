<?php
// datos.php
// Captura datos de contacto (cliente registrado o invitado) y dirección si la modalidad es Domicilio (RF-10, RF-15, RN-02, RN-05).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/estados.php';

if (empty($_SESSION['carrito'])) {
    header('Location: ' . BASE_URL . '/carrito.php');
    exit;
}

$abierto = estaAbiertoAhora($pdo);
if (!$abierto) {
    header('Location: ' . BASE_URL . '/index.php?tipo_aviso=peligro&aviso=' . urlencode('RN-02: MokaHome está cerrado fuera de horario.'));
    exit;
}

$usuario = usuarioActual();
if ($usuario && $usuario['rol'] !== 'Cliente') {
    http_response_code(403);
    exit('El personal operativo debe registrar pedidos desde su panel.');
}

$modalidad = ($_SESSION['modalidad_pedido'] ?? 'Recoger') === 'Domicilio' ? 'Domicilio' : 'Recoger';
$config = $pdo->query('SELECT moneda, tarifa_envio FROM configuracion WHERE id = 1')->fetch();
$moneda = $config['moneda'] ?? 'MXN';
$tarifaEnvio = ($modalidad === 'Domicilio') ? (float)($config['tarifa_envio'] ?? 0) : 0.0;

$subtotal = 0.0;
foreach ($_SESSION['carrito'] as $it) {
    $subtotal += ((float)$it['precio_unitario'] * (int)$it['cantidad']);
}
$total = $subtotal + $tarifaEnvio;

$previos = $_SESSION['checkout_datos'] ?? [
    'nombre_invitado'   => '',
    'contacto_invitado' => '',
    'direccion'         => '',
    'telefono'          => '',
    'notas_entrega'     => '',
];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token de seguridad inválido.';
    } else {
        $nombreInvitado = trim((string)($_POST['nombre_invitado'] ?? ''));
        $contactoInvitado = trim((string)($_POST['contacto_invitado'] ?? ''));
        $direccion = trim((string)($_POST['direccion'] ?? ''));
        $telefono = trim((string)($_POST['telefono'] ?? ''));
        $notasEntrega = trim((string)($_POST['notas_entrega'] ?? ''));

        $previos = [
            'nombre_invitado'   => $nombreInvitado,
            'contacto_invitado' => $contactoInvitado,
            'direccion'         => $direccion,
            'telefono'          => $telefono,
            'notas_entrega'     => $notasEntrega,
        ];

        if (!$usuario && ($nombreInvitado === '' || $contactoInvitado === '')) {
            $error = 'Ingresa tu nombre y un medio de contacto (correo o teléfono) para continuar como invitado.';
        } elseif ($modalidad === 'Domicilio' && ($direccion === '' || $telefono === '')) {
            $error = 'Para entrega a domicilio debes capturar tu dirección y teléfono.';
        } else {
            $_SESSION['checkout_datos'] = $previos;
            header('Location: ' . BASE_URL . '/pago.php');
            exit;
        }
    }
}

$tituloPagina = 'Datos de Contacto y Entrega — MokaHome';
require_once __DIR__ . '/includes/header.php';
?>
<div class="rejilla-2">
    <section class="tarjeta">
        <h1>Datos de contacto <?= $modalidad === 'Domicilio' ? 'y entrega a domicilio' : '(recoger en tienda)' ?></h1>

        <?php if ($error !== ''): ?>
            <div class="alerta alerta-peligro" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($usuario): ?>
            <div class="alerta alerta-exito">
                Pedido asociado a tu cuenta: <strong><?= e($usuario['nombre']) ?></strong> (<?= e($usuario['correo']) ?>).
            </div>
        <?php else: ?>
            <div class="alerta alerta-aviso">
                Pidiendo como <strong>invitado</strong>. ¿Tienes cuenta? <a href="<?= BASE_URL ?>/login.php">Inicia sesión</a> para guardar tu historial.
            </div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">

            <?php if (!$usuario): ?>
                <div class="campo-grupo">
                    <label for="nombre_invitado">Tu nombre</label>
                    <input type="text" id="nombre_invitado" name="nombre_invitado" value="<?= e($previos['nombre_invitado']) ?>" required autocomplete="name">
                </div>
                <div class="campo-grupo">
                    <label for="contacto_invitado">Correo o teléfono de contacto</label>
                    <input type="text" id="contacto_invitado" name="contacto_invitado" value="<?= e($previos['contacto_invitado']) ?>" required>
                </div>
            <?php endif; ?>

            <?php if ($modalidad === 'Domicilio'): ?>
                <div class="campo-grupo">
                    <label for="direccion">Dirección completa de entrega</label>
                    <input type="text" id="direccion" name="direccion" value="<?= e($previos['direccion']) ?>" placeholder="Calle, número, colonia y referencias" required autocomplete="street-address">
                </div>
                <div class="campo-grupo">
                    <label for="telefono">Teléfono para el repartidor</label>
                    <input type="tel" id="telefono" name="telefono" value="<?= e($previos['telefono']) ?>" placeholder="Ej. 2221234567" required autocomplete="tel">
                </div>
                <div class="campo-grupo">
                    <label for="notas_entrega">Notas de entrega (opcional)</label>
                    <input type="text" id="notas_entrega" name="notas_entrega" value="<?= e($previos['notas_entrega']) ?>" placeholder="Ej. Portón café, tocar timbre">
                </div>
            <?php endif; ?>

            <div class="alerta alerta-aviso">
                <strong>RN-05:</strong> Los pedidos web se pagan únicamente con tarjeta mediante Stripe Checkout (sin cobro contra entrega).
            </div>

            <div class="acciones-fila">
                <a href="<?= BASE_URL ?>/carrito.php" class="btn btn-secundario">Volver al carrito</a>
                <button type="submit" class="btn btn-primario">Ir a pagar con tarjeta</button>
            </div>
        </form>
    </section>

    <aside class="tarjeta">
        <h2>Resumen del pedido</h2>
        <p><strong>Modalidad:</strong> <?= e($modalidad) ?></p>
        <p><strong>Subtotal:</strong> $<?= number_format($subtotal, 2) ?> <?= e($moneda) ?></p>
        <p><strong>Envío:</strong> $<?= number_format($tarifaEnvio, 2) ?> <?= e($moneda) ?></p>
        <p style="font-size:1.25rem;"><strong>Total a pagar: $<?= number_format($total, 2) ?> <?= e($moneda) ?></strong></p>
    </aside>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>