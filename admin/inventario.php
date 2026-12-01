<?php
// admin/inventario.php
// Gestión de inventario masivo y tarifa de envío (RF-02, RF-07).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Inventario y Envío — MokaHome';
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad no válido.';
    } else {
        $accion = $_POST['accion'] ?? '';
        try {
            if ($accion === 'guardar_envio') {
                $tarifa = max(0.0, (float)($_POST['tarifa_envio'] ?? 0));
                $stmt = $pdo->prepare('UPDATE configuracion SET tarifa_envio = ? WHERE id = 1');
                $stmt->execute([$tarifa]);
                $mensajeOk = 'Tarifa de envío actualizada correctamente.';

            } elseif ($accion === 'guardar_todo_inventario') {
                $stocks = $_POST['stock'] ?? [];
                $minimos = $_POST['stock_minimo'] ?? [];
                $activos = $_POST['activo'] ?? [];

                $pdo->beginTransaction();
                $stmt = $pdo->prepare('UPDATE productos SET stock = ?, stock_minimo = ?, activo = ? WHERE id = ?');

                foreach ($stocks as $prodId => $stockRaw) {
                    $idStr = trim((string)$prodId);
                    if ($idStr === '') continue;

                    $nuevoStock = max(0, (int)$stockRaw);
                    $nuevoMinimo = max(0, (int)($minimos[$idStr] ?? 5));
                    $nuevoActivo = isset($activos[$idStr]) ? 1 : 0;

                    $stmt->execute([$nuevoStock, $nuevoMinimo, $nuevoActivo, $idStr]);
                }

                $pdo->commit();
                $mensajeOk = 'Existencias de todos los productos actualizadas correctamente.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensajeError = 'Error: ' . $e->getMessage();
        }
    }
}

$config = $pdo->query('SELECT tarifa_envio, moneda FROM configuracion WHERE id = 1')->fetch();
$tarifaActual = (float)($config['tarifa_envio'] ?? 0);
$moneda = $config['moneda'] ?? 'MXN';

$productos = $pdo->query(
    'SELECT p.id, p.nombre, p.stock, p.stock_minimo, p.activo, c.nombre AS categoria
     FROM productos p
     JOIN categorias c ON c.id = p.categoria_id
     ORDER BY c.orden ASC, p.nombre ASC'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Inventario y Tarifa de Envío</h1>
            <p style="color:var(--texto-secundario); margin:0;">Control de existencias (RN-09) y costo fijo de entrega a domicilio (RN-08).</p>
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
    <h2>Tarifa fija de envío (RN-08)</h2>
    <form method="post" class="acciones-fila" style="align-items:flex-end;">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="guardar_envio">
        <div class="campo-grupo" style="margin-bottom:0; width:220px;">
            <label for="tarifa_envio">Monto de envío (<?= e($moneda) ?>)</label>
            <input type="number" id="tarifa_envio" name="tarifa_envio" step="0.01" min="0" value="<?= e(number_format($tarifaActual, 2, '.', '')) ?>" required>
        </div>
        <button type="submit" class="btn btn-dorado">Guardar tarifa</button>
    </form>
</section>

<section class="tarjeta">
    <h2>Existencias por producto</h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="guardar_todo_inventario">

        <table class="tabla-datos">
            <thead>
            <tr>
                <th>Producto</th>
                <th>Categoría</th>
                <th>Estado</th>
                <th>Stock</th>
                <th>Stock mínimo</th>
                <th>Visible en menú</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($productos as $p): ?>
                <?php
                $idP = $p['id'];
                $st = (int)$p['stock'];
                $min = (int)$p['stock_minimo'];
                ?>
                <tr>
                    <td data-label="Producto"><strong><?= e($p['nombre']) ?></strong></td>
                    <td data-label="Categoría"><?= e($p['categoria']) ?></td>
                    <td data-label="Estado">
                        <?php if ($st <= 0): ?>
                            <span class="etiqueta etiqueta-agotado">Agotado</span>
                        <?php elseif ($st <= $min): ?>
                            <span class="etiqueta etiqueta-dorada">Stock bajo</span>
                        <?php else: ?>
                            <span class="etiqueta etiqueta-disponible">Disponible</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Stock">
                        <input type="number" name="stock[<?= e($idP) ?>]" min="0" value="<?= $st ?>" style="width:90px;" required>
                    </td>
                    <td data-label="Stock mínimo">
                        <input type="number" name="stock_minimo[<?= e($idP) ?>]" min="0" value="<?= $min ?>" style="width:90px;" required>
                    </td>
                    <td data-label="Visible">
                        <label class="campo-check" style="min-height:auto; margin:0;">
                            <input type="checkbox" name="activo[<?= e($idP) ?>]" value="1" <?= (int)$p['activo'] === 1 ? 'checked' : '' ?>>
                            <span>Activo</span>
                        </label>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div style="margin-top:18px; text-align:right;">
            <button type="submit" class="btn btn-primario">Guardar</button>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>