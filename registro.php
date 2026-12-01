<?php
// registro.php
// Registro de cuenta nueva para clientes (RF-20, sección 5.4: redirige a Inicio de sesión).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (usuarioActual()) {
    header('Location: ' . rutaPanelPorRol(usuarioActual()['rol']));
    exit;
}

$tituloPagina = 'Crear Cuenta — MokaHome';
$error = '';
$nombrePrevio = '';
$correoPrevio = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombrePrevio = trim((string)($_POST['nombre'] ?? ''));
    $correoPrevio = trim((string)($_POST['correo'] ?? ''));
    $contrasena = (string)($_POST['contrasena'] ?? '');
    $confirmar = (string)($_POST['confirmar_contrasena'] ?? '');

    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token de seguridad inválido.';
    } elseif ($nombrePrevio === '' || $correoPrevio === '') {
        $error = 'Completa tu nombre y correo electrónico.';
    } elseif (!filter_var($correoPrevio, FILTER_VALIDATE_EMAIL)) {
        $error = 'Ingresa un correo electrónico válido.';
    } elseif (strlen($contrasena) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } elseif ($contrasena !== $confirmar) {
        $error = 'Las contraseñas no coinciden.';
    } else {
        $stmtCheck = $pdo->prepare('SELECT id FROM usuarios WHERE correo = ? LIMIT 1');
        $stmtCheck->execute([$correoPrevio]);
        if ($stmtCheck->fetch()) {
            $error = 'Ya existe una cuenta registrada con ese correo.';
        } else {
            $hash = password_hash($contrasena, PASSWORD_DEFAULT);
            $ins = $pdo->prepare(
                "INSERT INTO usuarios (nombre, correo, contrasena, rol, activo) VALUES (?, ?, ?, 'Cliente', 1)"
            );
            $ins->execute([$nombrePrevio, $correoPrevio, $hash]);
            header('Location: ' . BASE_URL . '/login.php?registrado=1');
            exit;
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta" style="max-width:480px; margin:20px auto;">
    <h1>Crear cuenta de cliente</h1>
    <p style="color:var(--texto-secundario);">Guarda tus datos fiscales y consulta el historial de tus pedidos en MokaHome.</p>

    <?php if ($error !== ''): ?>
        <div class="alerta alerta-peligro" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <div class="campo-grupo">
            <label for="nombre">Nombre completo</label>
            <input type="text" id="nombre" name="nombre" value="<?= e($nombrePrevio) ?>" required autocomplete="name">
        </div>
        <div class="campo-grupo">
            <label for="correo">Correo electrónico</label>
            <input type="email" id="correo" name="correo" value="<?= e($correoPrevio) ?>" required autocomplete="email">
        </div>
        <div class="campo-grupo">
            <label for="contrasena">Contraseña (mínimo 6 caracteres)</label>
            <input type="password" id="contrasena" name="contrasena" minlength="6" required autocomplete="new-password">
        </div>
        <div class="campo-grupo">
            <label for="confirmar_contrasena">Confirmar contraseña</label>
            <input type="password" id="confirmar_contrasena" name="confirmar_contrasena" minlength="6" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primario" style="width:100%;">Registrarme</button>
    </form>

    <p style="margin-top:16px; text-align:center; font-size:0.92rem;">
        ¿Ya tienes cuenta? <a href="<?= BASE_URL ?>/login.php">Inicia sesión</a>
    </p>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>