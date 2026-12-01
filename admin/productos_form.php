<?php
// admin/productos_form.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$id = trim((string)($_GET['id'] ?? ''));
$editando = ($id !== '');
$registro = [];

if ($editando) {
    $stmt = $pdo->prepare('SELECT * FROM productos WHERE id = ?');
    $stmt->execute([$id]);
    $registro = $stmt->fetch();
    if (!$registro) {
        header('Location: productos_lista.php?error=' . urlencode('Registro no encontrado.'));
        exit;
    }
}

$opciones_categoria_id = $pdo->query('SELECT id, nombre FROM categorias ORDER BY nombre')->fetchAll();

$todasOpciones = $pdo->query('SELECT id, nombre, tipo, precio_extra FROM opciones_personalizacion ORDER BY tipo, nombre')->fetchAll();
$opcionesAsignadas = [];
if ($editando) {
    $stmtRel = $pdo->prepare('SELECT opcion_id FROM producto_opcion WHERE producto_id = ?');
    $stmtRel->execute([$id]);
    $opcionesAsignadas = $stmtRel->fetchAll(PDO::FETCH_COLUMN);
}

$tituloPagina = ($editando ? 'Editar ' : 'Nuevo ') . 'Producto — MokaHome';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta" style="max-width:680px; margin:0 auto;">
    <h1><?= $editando ? 'Editar Producto' : 'Nuevo Producto' ?></h1>

    <form method="post" action="productos_guardar.php">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="<?= $editando ? 'actualizar' : 'crear' ?>">

        <div class="campo-grupo">
            <label for="id">ID (ej. americano)</label>
            <input type="text" id="id" name="id" value="<?= e($registro['id'] ?? '') ?>" <?= $editando ? 'readonly' : 'required' ?>>
        </div>
        <div class="campo-grupo">
            <label for="categoria_id">Categoría</label>
            <select id="categoria_id" name="categoria_id" required>
                <?php foreach ($opciones_categoria_id as $opt): ?>
                    <option value="<?= e($opt['id']) ?>" <?= (($registro['categoria_id'] ?? '') === $opt['id']) ? 'selected' : '' ?>>
                        <?= e($opt['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo-grupo">
            <label for="nombre">Nombre del producto</label>
            <input type="text" id="nombre" name="nombre" value="<?= e($registro['nombre'] ?? '') ?>" required>
        </div>
        <div class="campo-grupo">
            <label for="descripcion">Descripción</label>
            <input type="text" id="descripcion" name="descripcion" value="<?= e($registro['descripcion'] ?? '') ?>" >
        </div>
        <div class="campo-grupo">
            <label for="precio">Precio (MXN)</label>
            <input type="number" id="precio" name="precio" min="0" step="0.01" value="<?= e((string)($registro['precio'] ?? '0.00')) ?>" required>
        </div>
        <div class="campo-grupo">
            <label for="stock">Stock disponible</label>
            <input type="number" id="stock" name="stock" min="0" step="1" value="<?= e((string)($registro['stock'] ?? '0')) ?>" required>
        </div>
        <div class="campo-grupo">
            <label for="stock_minimo">Stock mínimo de alerta</label>
            <input type="number" id="stock_minimo" name="stock_minimo" min="0" step="1" value="<?= e((string)($registro['stock_minimo'] ?? '0')) ?>" required>
        </div>
        <div class="campo-grupo campo-check">
            <input type="checkbox" id="activo" name="activo" value="1" <?= (!isset($registro['activo']) || (int)$registro['activo'] === 1) ? 'checked' : '' ?>>
            <label for="activo" style="margin:0;">Visible en el menú digital</label>
        </div>
        <div class="campo-grupo">
            <label for="clave_sat_producto">Clave SAT Producto/Servicio (8 dígitos)</label>
            <input type="text" id="clave_sat_producto" name="clave_sat_producto" value="<?= e($registro['clave_sat_producto'] ?? '90101501') ?>" required>
        </div>
        <div class="campo-grupo">
            <label for="clave_sat_unidad">Clave SAT Unidad (ej. H87)</label>
            <input type="text" id="clave_sat_unidad" name="clave_sat_unidad" value="<?= e($registro['clave_sat_unidad'] ?? 'H87') ?>" required>
        </div>
        <div class="campo-grupo">
            <label>Opciones de personalización disponibles</label>
            <?php foreach ($todasOpciones as $opItem): ?>
                <div class="campo-check">
                    <input type="checkbox" id="op_<?= e($opItem['id']) ?>" name="opciones_nm[]" value="<?= e($opItem['id']) ?>"
                        <?= in_array($opItem['id'], $opcionesAsignadas, true) ? 'checked' : '' ?>>
                    <label for="op_<?= e($opItem['id']) ?>" style="margin:0;">
                        <?= e($opItem['nombre']) ?> (<?= e($opItem['tipo']) ?>, +$<?= number_format((float)$opItem['precio_extra'], 2) ?>)
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="acciones-fila" style="margin-top:18px;">
            <button type="submit" class="btn btn-primario">Guardar</button>
            <a href="productos_lista.php" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>