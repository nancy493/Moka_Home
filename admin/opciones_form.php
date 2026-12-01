<?php
// admin/opciones_form.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$id = trim((string)($_GET['id'] ?? ''));
$editando = ($id !== '');
$registro = [];

if ($editando) {
    $stmt = $pdo->prepare('SELECT * FROM opciones_personalizacion WHERE id = ?');
    $stmt->execute([$id]);
    $registro = $stmt->fetch();
    if (!$registro) {
        header('Location: opciones_lista.php?error=' . urlencode('Registro no encontrado.'));
        exit;
    }
}




$tituloPagina = ($editando ? 'Editar ' : 'Nuevo ') . 'Opción de personalización — MokaHome';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta" style="max-width:680px; margin:0 auto;">
    <h1><?= $editando ? 'Editar Opción de personalización' : 'Nuevo Opción de personalización' ?></h1>

    <form method="post" action="opciones_guardar.php">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="<?= $editando ? 'actualizar' : 'crear' ?>">

        <div class="campo-grupo">
            <label for="id">ID (ej. leche-almendra)</label>
            <input type="text" id="id" name="id" value="<?= e($registro['id'] ?? '') ?>" <?= $editando ? 'readonly' : 'required' ?>>
        </div>
        <div class="campo-grupo">
            <label for="nombre">Nombre de la opción</label>
            <input type="text" id="nombre" name="nombre" value="<?= e($registro['nombre'] ?? '') ?>" required>
        </div>
        <div class="campo-grupo">
            <label for="tipo">Tipo de opción</label>
            <select id="tipo" name="tipo" required>
                <option value="tamano" <?= (($registro['tipo'] ?? '') === 'tamano') ? 'selected' : '' ?>>tamano</option>
                <option value="leche" <?= (($registro['tipo'] ?? '') === 'leche') ? 'selected' : '' ?>>leche</option>
                <option value="extra" <?= (($registro['tipo'] ?? '') === 'extra') ? 'selected' : '' ?>>extra</option>
            </select>
        </div>
        <div class="campo-grupo">
            <label for="precio_extra">Precio extra (MXN)</label>
            <input type="number" id="precio_extra" name="precio_extra" min="0" step="0.01" value="<?= e((string)($registro['precio_extra'] ?? '0.00')) ?>" required>
        </div>

        <div class="acciones-fila" style="margin-top:18px;">
            <button type="submit" class="btn btn-primario">Guardar</button>
            <a href="opciones_lista.php" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>