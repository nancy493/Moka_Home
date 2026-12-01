<?php
// admin/categorias_guardar.php (generado automáticamente por herramientas/generar_crud.php - T4)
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
        $stmt = $pdo->prepare('DELETE FROM categorias WHERE id = ?');
        $stmt->execute([$id]);
        header('Location: categorias_lista.php?ok=' . urlencode('Registro eliminado correctamente.'));
        exit;
    }

$id = trim((string)($_POST['id'] ?? ''));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$orden = max(0, (int)($_POST['orden'] ?? 0));

    if ($id === '') {
        throw new RuntimeException('El identificador (ID) es obligatorio.');
    }

    if ($accion === 'crear') {
        $stmt = $pdo->prepare('INSERT INTO categorias (id, nombre, orden) VALUES (?, ?, ?)');
        $stmt->execute([$id, $nombre, $orden]);
    } elseif ($accion === 'actualizar') {
        $stmt = $pdo->prepare('UPDATE categorias SET nombre = ?, orden = ? WHERE id = ?');
        $stmt->execute([$nombre, $orden, $id]);
    } else {
        throw new RuntimeException('Acción no reconocida.');
    }



    header('Location: categorias_lista.php?ok=' . urlencode('Cambios guardados correctamente.'));
    exit;
} catch (Throwable $e) {
    header('Location: categorias_lista.php?error=' . urlencode('Error al guardar: ' . $e->getMessage()));
    exit;
}