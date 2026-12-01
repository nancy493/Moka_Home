<?php
// api/pedidos_listos.php
// Devuelve en JSON los números de pedido en estado "Listo" para la pantalla pública.

require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$stmt = $pdo->query(
    "SELECT numero_pedido, modalidad, fecha
     FROM pedidos
     WHERE estado = 'Listo' AND numero_pedido IS NOT NULL
     ORDER BY id ASC"
);
$listos = $stmt->fetchAll();

echo json_encode([
    'ok'      => true,
    'pedidos' => $listos,
    'hora'    => date('H:i:s'),
], JSON_UNESCAPED_UNICODE);