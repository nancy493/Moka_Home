<?php
// admin/opciones_guardar.php (generado automáticamente por herramientas/generar_crud.php - T4)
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
        $stmt = $pdo->prepare('DELETE FROM opciones_personalizacion WHERE id = ?');
        $stmt->execute([$id]);
        header('Location: opciones_lista.php?ok=' . urlencode('Registro eliminado correctamente.'));
        exit;
    }

$id = trim((string)($_POST['id'] ?? ''));
$nombre = trim((string)($_POST['nombre'] ?? ''));
$tipo = trim((string)($_POST['tipo'] ?? ''));
$precio_extra = max(0.0, (float)($_POST['precio_extra'] ?? 0));

    if ($id === '') {
        throw new RuntimeException('El identificador (ID) es obligatorio.');
    }

    if ($accion === 'crear') {
        $stmt = $pdo->prepare('INSERT INTO opciones_personalizacion (id, nombre, tipo, precio_extra) VALUES (?, ?, ?, ?)');
        $stmt->execute([$id, $nombre, $tipo, $precio_extra]);
    } elseif ($accion === 'actualizar') {
        $stmt = $pdo->prepare('UPDATE opciones_personalizacion SET nombre = ?, tipo = ?, precio_extra = ? WHERE id = ?');
        $stmt->execute([$nombre, $tipo, $precio_extra, $id]);
    } else {
        throw new RuntimeException('Acción no reconocida.');
    }



    header('Location: opciones_lista.php?ok=' . urlencode('Cambios guardados correctamente.'));
    exit;
} catch (Throwable $e) {
    header('Location: opciones_lista.php?error=' . urlencode('Error al guardar: ' . $e->getMessage()));
    exit;
}