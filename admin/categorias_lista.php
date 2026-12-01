<?php
// admin/categorias_lista.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Administrar Categorías — MokaHome';
$filas = $pdo->query('SELECT id, nombre, orden FROM categorias ORDER BY orden ASC, nombre ASC')->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Categorías</h1>
            <p>Administración del catálogo generado desde el modelo.</p>
        </div>
        <div class="acciones-fila">
            <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
            <a href="categorias_form.php" class="btn btn-primario">+ Nuevo Categoría</a>
        </div>
    </div>

    <?php if (!empty($_GET['ok'])): ?>
        <div class="alerta alerta-exito"><?= e($_GET['ok']) ?></div>
    <?php endif; ?>
    <?php if (!empty($_GET['error'])): ?>
        <div class="alerta alerta-peligro"><?= e($_GET['error']) ?></div>
    <?php endif; ?>

    <table class="tabla-datos">
        <thead>
        <tr>
            <th>ID</th>
            <th>Nombre</th>
            <th>Orden</th>
            <th>Acciones</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($filas as $f): ?>
        <tr>
            <td data-label="ID"><?= e((string)$f['id']) ?></td>
            <td data-label="Nombre"><?= e((string)$f['nombre']) ?></td>
            <td data-label="Orden"><?= (int)$f['orden'] ?></td>
            <td>
                <div class="acciones-fila">
                    <a href="categorias_form.php?id=<?= urlencode($f['id']) ?>" class="btn btn-secundario">Editar</a>
                    <form method="post" action="categorias_guardar.php" onsubmit="return confirm('¿Eliminar este registro?');">
                        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= e($f['id']) ?>">
                        <button type="submit" class="btn btn-peligro">Eliminar</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>