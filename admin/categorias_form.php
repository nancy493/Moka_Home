<?php
// admin/categorias_form.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$id = trim((string)($_GET['id'] ?? ''));
$editando = ($id !== '');
$registro = [];

if ($editando) {
    $stmt = $pdo->prepare('SELECT * FROM categorias WHERE id = ?');
    $stmt->execute([$id]);
    $registro = $stmt->fetch();
    if (!$registro) {
        header('Location: categorias_lista.php?error=' . urlencode('Registro no encontrado.'));
        exit;
    }
}




$tituloPagina = ($editando ? 'Editar ' : 'Nuevo ') . 'Categoría — MokaHome';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta" style="max-width:680px; margin:0 auto;">
    <h1><?= $editando ? 'Editar Categoría' : 'Nuevo Categoría' ?></h1>

    <form method="post" action="categorias_guardar.php">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="<?= $editando ? 'actualizar' : 'crear' ?>">

        <div class="campo-grupo">
            <label for="id">ID (ej. bebidas-frias)</label>
            <input type="text" id="id" name="id" value="<?= e($registro['id'] ?? '') ?>" <?= $editando ? 'readonly' : 'required' ?>>
        </div>
        <div class="campo-grupo">
            <label for="nombre">Nombre de categoría</label>
            <input type="text" id="nombre" name="nombre" value="<?= e($registro['nombre'] ?? '') ?>" required>
        </div>
        <div class="campo-grupo">
            <label for="orden">Orden de aparición</label>
            <input type="number" id="orden" name="orden" min="0" step="1" value="<?= e((string)($registro['orden'] ?? '0')) ?>" required>
        </div>

        <div class="acciones-fila" style="margin-top:18px;">
            <button type="submit" class="btn btn-primario">Guardar</button>
            <a href="categorias_lista.php" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>