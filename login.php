<?php
// login.php
// Inicio de sesión para personal y clientes (sección 5.4: personal -> panel de su rol; cliente -> Inicio).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if (usuarioActual()) {
    header('Location: ' . rutaPanelPorRol(usuarioActual()['rol']));
    exit;
}

$tituloPagina = 'Iniciar sesión — MokaHome';
$error = '';
$correoPrevio = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correoPrevio = trim((string)($_POST['correo'] ?? ''));
    $contrasena = (string)($_POST['contrasena'] ?? '');

    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Token de seguridad inválido. Intenta nuevamente.';
    } elseif ($correoPrevio === '' || $contrasena === '') {
        $error = 'Ingresa tu correo y contraseña.';
    } else {
        $stmt = $pdo->prepare('SELECT id, nombre, correo, contrasena, rol, activo FROM usuarios WHERE correo = ? LIMIT 1');
        $stmt->execute([$correoPrevio]);
        $usr = $stmt->fetch();

        if ($usr && (int)$usr['activo'] === 1 && password_verify($contrasena, $usr['contrasena'])) {
            iniciarSesionUsuario($usr);
            header('Location: ' . rutaPanelPorRol($usr['rol']));
            exit;
        } else {
            $error = 'Credenciales incorrectas o cuenta desactivada.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta" style="max-width:460px; margin:20px auto;">
    <h1>Iniciar sesión</h1>
    <p style="color:var(--texto-secundario);">Accede con tu cuenta de cliente o personal de MokaHome.</p>

    <?php if (!empty($_GET['registrado'])): ?>
        <div class="alerta alerta-exito" role="alert">Cuenta creada correctamente. Ya puedes iniciar sesión.</div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alerta alerta-peligro" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <div class="campo-grupo">
            <label for="correo">Correo electrónico</label>
            <input type="email" id="correo" name="correo" value="<?= e($correoPrevio) ?>" required autocomplete="email">
        </div>
        <div class="campo-grupo">
            <label for="contrasena">Contraseña</label>
            <input type="password" id="contrasena" name="contrasena" required autocomplete="current-password">
        </div>
        <button type="submit" class="btn btn-primario" style="width:100%;">Entrar</button>
    </form>

    <p style="margin-top:16px; text-align:center; font-size:0.92rem;">
        ¿Aún no tienes cuenta de cliente? <a href="<?= BASE_URL ?>/registro.php">Regístrate aquí</a>
    </p>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>