<?php
// admin/usuarios.php
// Administración de usuarios y roles (RF-18: cada usuario tiene un solo rol).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Usuarios y Roles — MokaHome';
$rolesPermitidos = ['Administrador', 'Colaborador', 'Cocinero', 'Repartidor', 'Cliente'];
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad no válido.';
    } else {
        $accion = $_POST['accion'] ?? '';
        try {
            if ($accion === 'crear_usuario') {
                $nombre = trim((string)($_POST['nombre'] ?? ''));
                $correo = trim((string)($_POST['correo'] ?? ''));
                $contrasena = (string)($_POST['contrasena'] ?? '');
                $rol = trim((string)($_POST['rol'] ?? ''));
                $activo = isset($_POST['activo']) ? 1 : 0;

                if ($nombre === '' || $correo === '' || strlen($contrasena) < 6) {
                    throw new RuntimeException('Completa nombre, correo válido y contraseña de al menos 6 caracteres.');
                }
                if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('El correo electrónico no tiene un formato válido.');
                }
                if (!in_array($rol, $rolesPermitidos, true)) {
                    throw new RuntimeException('Rol no válido.');
                }

                $hash = password_hash($contrasena, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO usuarios (nombre, correo, contrasena, rol, activo) VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$nombre, $correo, $hash, $rol, $activo]);
                $mensajeOk = 'Usuario creado correctamente.';
            } elseif ($accion === 'actualizar_usuario') {
                $idUsr = (int)($_POST['id'] ?? 0);
                $rol = trim((string)($_POST['rol'] ?? ''));
                $activo = isset($_POST['activo']) ? 1 : 0;

                if (!in_array($rol, $rolesPermitidos, true)) {
                    throw new RuntimeException('Rol no válido.');
                }
                if ($idUsr === (int)$usuario['id'] && $activo === 0) {
                    throw new RuntimeException('No puedes desactivar tu propia cuenta activa.');
                }

                $stmt = $pdo->prepare('UPDATE usuarios SET rol = ?, activo = ? WHERE id = ?');
                $stmt->execute([$rol, $activo, $idUsr]);
                $mensajeOk = 'Usuario actualizado correctamente.';
            } elseif ($accion === 'eliminar_usuario') {
                $idUsr = (int)($_POST['id'] ?? 0);
                if ($idUsr === (int)$usuario['id']) {
                    throw new RuntimeException('No puedes eliminar tu propio usuario mientras estás conectado.');
                }
                $stmt = $pdo->prepare('DELETE FROM usuarios WHERE id = ?');
                $stmt->execute([$idUsr]);
                $mensajeOk = 'Usuario eliminado.';
            }
        } catch (Throwable $e) {
            $mensajeError = 'Error: ' . $e->getMessage();
        }
    }
}

$usuarios = $pdo->query('SELECT id, nombre, correo, rol, activo FROM usuarios ORDER BY id ASC')->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Usuarios y Roles</h1>
            <p style="color:var(--texto-secundario); margin:0;">Cada usuario cuenta con un único rol asignado (RF-18).</p>
        </div>
        <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
    </div>
</div>

<?php if ($mensajeOk !== ''): ?>
    <div class="alerta alerta-exito" role="alert"><?= e($mensajeOk) ?></div>
<?php endif; ?>
<?php if ($mensajeError !== ''): ?>
    <div class="alerta alerta-peligro" role="alert"><?= e($mensajeError) ?></div>
<?php endif; ?>

<div class="rejilla-2">
    <section class="tarjeta">
        <h2>Registrar nuevo usuario</h2>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
            <input type="hidden" name="accion" value="crear_usuario">

            <div class="campo-grupo">
                <label for="nombre_usr">Nombre completo</label>
                <input type="text" id="nombre_usr" name="nombre" required>
            </div>
            <div class="campo-grupo">
                <label for="correo_usr">Correo electrónico</label>
                <input type="email" id="correo_usr" name="correo" required>
            </div>
            <div class="campo-grupo">
                <label for="pass_usr">Contraseña (mínimo 6 caracteres)</label>
                <input type="password" id="pass_usr" name="contrasena" minlength="6" required>
            </div>
            <div class="campo-grupo">
                <label for="rol_usr">Rol único</label>
                <select id="rol_usr" name="rol" required>
                    <?php foreach ($rolesPermitidos as $r): ?>
                        <option value="<?= e($r) ?>"><?= e($r) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="campo-grupo campo-check">
                <input type="checkbox" id="activo_usr" name="activo" value="1" checked>
                <label for="activo_usr" style="margin:0;">Cuenta activa</label>
            </div>
            <button type="submit" class="btn btn-primario">Crear usuario</button>
        </form>
    </section>

    <section class="tarjeta">
        <h2>Usuarios existentes</h2>
        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Nombre / Correo</th>
                <th>Rol y estado</th>
                <th>Acciones</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td data-label="Usuario">
                        <strong><?= e($u['nombre']) ?></strong><br>
                        <small style="color:var(--texto-secundario);"><?= e($u['correo']) ?></small>
                    </td>
                    <td data-label="Rol y estado">
                        <form method="post" class="acciones-fila" style="align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                            <input type="hidden" name="accion" value="actualizar_usuario">
                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <select name="rol" aria-label="Rol de <?= e($u['nombre']) ?>" style="width:auto;">
                                <?php foreach ($rolesPermitidos as $r): ?>
                                    <option value="<?= e($r) ?>" <?= $u['rol'] === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="campo-check" style="margin:0;">
                                <input type="checkbox" name="activo" value="1" <?= (int)$u['activo'] === 1 ? 'checked' : '' ?>>
                                <span>Activo</span>
                            </label>
                            <button type="submit" class="btn btn-dorado">Guardar</button>
                        </form>
                    </td>
                    <td>
                        <?php if ((int)$u['id'] !== (int)$usuario['id']): ?>
                            <form method="post" onsubmit="return confirm('¿Eliminar este usuario?');">
                                <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                                <input type="hidden" name="accion" value="eliminar_usuario">
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <button type="submit" class="btn btn-peligro">Eliminar</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>