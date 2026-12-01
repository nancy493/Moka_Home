<?php
// api/descargar_factura.php
// Descarga el PDF o XML de una factura emitida en Facturapi vía cURL (RF-16).

require_once __DIR__ . '/../config/db.php';

$idFacturaFacturapi = trim((string)($_GET['id'] ?? ''));
$formato = strtolower(trim((string)($_GET['formato'] ?? 'pdf')));

if ($idFacturaFacturapi === '' || !in_array($formato, ['pdf', 'xml'], true)) {
    http_response_code(400);
    exit('Parámetros de descarga inválidos.');
}

// Verificar que la factura exista en la base de datos local
$stmt = $pdo->prepare('SELECT id_facturapi, uuid FROM facturas WHERE id_facturapi = ? LIMIT 1');
$stmt->execute([$idFacturaFacturapi]);
$fac = $stmt->fetch();

if (!$fac) {
    http_response_code(404);
    exit('Factura no encontrada.');
}

$endpoint = 'https://www.facturapi.io/v2/invoices/' . rawurlencode($idFacturaFacturapi) . '/' . $formato;
$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . FACTURAPI_SECRET_KEY,
    ],
]);
$archivo = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($httpCode < 200 || $httpCode >= 300 || $archivo === false || $archivo === '') {
    http_response_code(502);
    exit('No se pudo descargar el archivo desde Facturapi: ' . ($curlErr ?: "HTTP $httpCode"));
}

$nombreArchivo = 'Factura_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)$fac['uuid']) . '.' . $formato;

if ($formato === 'pdf') {
    header('Content-Type: application/pdf');
} else {
    header('Content-Type: application/xml; charset=utf-8');
}
header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
header('Content-Length: ' . strlen($archivo));

echo $archivo;