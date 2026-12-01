<?php
// admin/horario.php
// Configuración de horarios de atención y anuncios vigentes (RF-01, RF-19).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Horario y Anuncios — MokaHome';
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad no válido.';
    } else {
        $accion = $_POST['accion'] ?? '';
        try {
            if ($accion === 'guardar_todos_horarios') {
                $horariosPost = $_POST['horarios'] ?? [];
                if (!is_array($horariosPost) || empty($horariosPost)) {
                    throw new RuntimeException('No se recibieron datos de horarios.');
                }

                $pdo->beginTransaction();
                $stmt = $pdo->prepare('UPDATE horarios SET apertura = ?, cierre = ? WHERE id = ?');

                foreach ($horariosPost as $idRaw => $fila) {
                    $idHorario = (int)$idRaw;
                    $apertura = trim((string)($fila['apertura'] ?? ''));
                    $cierre = trim((string)($fila['cierre'] ?? ''));

                    if ($idHorario <= 0) {
                        continue;
                    }
                    if ($apertura === '' || $cierre === '' || $apertura >= $cierre) {
                        throw new RuntimeException('En todos los días, la hora de apertura debe ser menor que la hora de cierre.');
                    }

                    $stmt->execute([$apertura . ':00', $cierre . ':00', $idHorario]);
                }

                $pdo->commit();
                $mensajeOk = 'Todo el horario semanal se actualizó correctamente.';
            } elseif ($accion === 'crear_anuncio') {
                $texto = trim((string)($_POST['texto'] ?? ''));
                $vigente = isset($_POST['vigente']) ? 1 : 0;

                if ($texto === '') {
                    throw new RuntimeException('El texto del anuncio no puede estar vacío.');
                }

                $stmt = $pdo->prepare('INSERT INTO anuncios (texto, vigente) VALUES (?, ?)');
                $stmt->execute([$texto, $vigente]);
                $mensajeOk = 'Anuncio publicado correctamente.';
            } elseif ($accion === 'toggle_anuncio') {
                $idAnuncio = (int)($_POST['id'] ?? 0);
                $vigente = ((int)($_POST['vigente'] ?? 0) === 1) ? 1 : 0;

                $stmt = $pdo->prepare('UPDATE anuncios SET vigente = ? WHERE id = ?');
                $stmt->execute([$vigente, $idAnuncio]);
                $mensajeOk = 'Estado del anuncio actualizado.';
            } elseif ($accion === 'eliminar_anuncio') {
                $idAnuncio = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare('DELETE FROM anuncios WHERE id = ?');
                $stmt->execute([$idAnuncio]);
                $mensajeOk = 'Anuncio eliminado.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensajeError = 'Error: ' . $e->getMessage();
        }
    }
}

$horarios = $pdo->query('SELECT id, dia, apertura, cierre FROM horarios ORDER BY id ASC')->fetchAll();
$anuncios = $pdo->query('SELECT id, texto, vigente FROM anuncios ORDER BY id DESC')->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Horario de Atención y Anuncios</h1>
            <p style="color:var(--texto-secundario); margin:0;">Configuración de horarios (RN-02) y avisos visibles en el menú digital.</p>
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

<section class="tarjeta">
    <h2>Horario semanal</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="guardar_todos_horarios">

        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Día</th>
                <th>Apertura</th>
                <th>Cierre</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($horarios as $h): ?>
                <?php $idH = (int)$h['id']; ?>
                <tr>
                    <td data-label="Día"><strong><?= e($h['dia']) ?></strong></td>
                    <td data-label="Apertura">
                        <input type="time" name="horarios[<?= $idH ?>][apertura]" value="<?= e(substr((string)$h['apertura'], 0, 5)) ?>" required style="width:140px;">
                    </td>
                    <td data-label="Cierre">
                        <input type="time" name="horarios[<?= $idH ?>][cierre]" value="<?= e(substr((string)$h['cierre'], 0, 5)) ?>" required style="width:140px;">
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top:16px; text-align:right;">
            <button type="submit" class="btn btn-primario">Actualizar</button>
        </div>
    </form>
</section>

<div class="rejilla-2">
    <section class="tarjeta">
        <h2>Nuevo anuncio</h2>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
            <input type="hidden" name="accion" value="crear_anuncio">
            <div class="campo-grupo">
                <label for="texto_anuncio">Mensaje del anuncio</label>
                <input type="text" id="texto_anuncio" name="texto" maxlength="255" placeholder="Ej. ¡Nuevo latte de temporada disponible!" required>
            </div>
            <div class="campo-grupo campo-check">
                <input type="checkbox" id="vigente_nuevo" name="vigente" value="1" checked>
                <label for="vigente_nuevo" style="margin:0;">Mostrar como vigente en la página principal</label>
            </div>
            <button type="submit" class="btn btn-dorado">Publicar anuncio</button>
        </form>
    </section>

    <section class="tarjeta">
        <h2>Anuncios registrados</h2>
        <?php if (empty($anuncios)): ?>
            <p style="color:var(--texto-secundario);">No hay anuncios registrados.</p>
        <?php else: ?>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>Mensaje</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($anuncios as $an): ?>
                    <tr>
                        <td data-label="Mensaje"><?= e($an['texto']) ?></td>
                        <td data-label="Estado">
                            <?php if ((int)$an['vigente'] === 1): ?>
                                <span class="etiqueta etiqueta-disponible">Vigente</span>
                            <?php else: ?>
                                <span class="etiqueta etiqueta-agotado">Inactivo</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="acciones-fila">
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                                    <input type="hidden" name="accion" value="toggle_anuncio">
                                    <input type="hidden" name="id" value="<?= (int)$an['id'] ?>">
                                    <input type="hidden" name="vigente" value="<?= (int)$an['vigente'] === 1 ? 0 : 1 ?>">
                                    <button type="submit" class="btn btn-secundario">
                                        <?= (int)$an['vigente'] === 1 ? 'Desactivar' : 'Activar' ?>
                                    </button>
                                </form>
                                <form method="post" onsubmit="return confirm('¿Eliminar este anuncio?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                                    <input type="hidden" name="accion" value="eliminar_anuncio">
                                    <input type="hidden" name="id" value="<?= (int)$an['id'] ?>">
                                    <button type="submit" class="btn btn-peligro">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>