<?php
// admin/productos_guardar.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verificarCsrf($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('Solicitud inválida.');
}

$accion = $_POST['accion'] ?? '';

try {
    if ($accion === 'eliminar') {
        $id = trim((string)($_POST['id'] ?? ''));
        $stmt = $pdo->prepare('DELETE FROM productos WHERE id = ?');
        $stmt->execute([$id]);
        header('Location: productos_lista.php?ok=' . urlencode('Registro eliminado correctamente.'));
        exit;
    }

$id = trim((string)($_POST['id'] ?? ''));
$categoria_id = trim((string)($_POST['categoria_id'] ?? ''));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$precio = max(0.0, (float)($_POST['precio'] ?? 0));
$stock = max(0, (int)($_POST['stock'] ?? 0));
$stock_minimo = max(0, (int)($_POST['stock_minimo'] ?? 0));
$activo = isset($_POST['activo']) ? 1 : 0;
$clave_sat_producto = trim((string)($_POST['clave_sat_producto'] ?? ''));
$clave_sat_unidad = trim((string)($_POST['clave_sat_unidad'] ?? ''));

    if ($id === '') {
        throw new RuntimeException('El identificador (ID) es obligatorio.');
    }

    if ($accion === 'crear') {
        $stmt = $pdo->prepare('INSERT INTO productos (id, categoria_id, nombre, descripcion, precio, stock, stock_minimo, activo, clave_sat_producto, clave_sat_unidad) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$id, $categoria_id, $nombre, $descripcion, $precio, $stock, $stock_minimo, $activo, $clave_sat_producto, $clave_sat_unidad]);
    } elseif ($accion === 'actualizar') {
        $stmt = $pdo->prepare('UPDATE productos SET categoria_id = ?, nombre = ?, descripcion = ?, precio = ?, stock = ?, stock_minimo = ?, activo = ?, clave_sat_producto = ?, clave_sat_unidad = ? WHERE id = ?');
        $stmt->execute([$categoria_id, $nombre, $descripcion, $precio, $stock, $stock_minimo, $activo, $clave_sat_producto, $clave_sat_unidad, $id]);
    } else {
        throw new RuntimeException('Acción no reconocida.');
    }

        $delRel = $pdo->prepare('DELETE FROM producto_opcion WHERE producto_id = ?');
        $delRel->execute([$id]);
        $opcionesSeleccionadas = $_POST['opciones_nm'] ?? [];
        if (is_array($opcionesSeleccionadas)) {
            $insRel = $pdo->prepare('INSERT INTO producto_opcion (producto_id, opcion_id) VALUES (?, ?)');
            foreach ($opcionesSeleccionadas as $opId) {
                $insRel->execute([$id, trim((string)$opId)]);
            }
        }

    header('Location: productos_lista.php?ok=' . urlencode('Cambios guardados correctamente.'));
    exit;
} catch (Throwable $e) {
    header('Location: productos_lista.php?error=' . urlencode('Error al guardar: ' . $e->getMessage()));
    exit;
}