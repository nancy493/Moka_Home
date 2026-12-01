<?php
// factura.php
// Solicitud de factura o autofactura (RF-16, RF-21, RN-06, sección 11):
// autocompleta datos fiscales del cliente registrado, incluye botón auxiliar con RFC de pruebas SAT
// EKU9003173C9, envía por fetch a api/facturar.php y muestra folio/UUID + descarga PDF y XML.
// Incluye encabezado/logotipo de MokaHome para impresión.

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$tituloPagina = 'Facturación Electrónica — MokaHome';
$usuario = usuarioActual();

$folioParam = trim((string)($_GET['folio'] ?? ''));
$totalParam = trim((string)($_GET['total'] ?? ''));

$datosFiscales = [
    'rfc'            => '',
    'razon_social'   => '',
    'codigo_postal'  => '',
    'regimen_fiscal' => '601',
    'uso_cfdi'       => 'G03',
    'correo'         => $usuario['correo'] ?? '',
];

if ($usuario && $usuario['rol'] === 'Cliente') {
    $stmtDf = $pdo->prepare('SELECT * FROM datos_fiscales WHERE usuario_id = ? LIMIT 1');
    $stmtDf->execute([(int)$usuario['id']]);
    $dfRow = $stmtDf->fetch();
    if ($dfRow) {
        $datosFiscales = $dfRow;
    }
}

$facturaExistente = null;
$pedidoConsultado = null;

if ($folioParam !== '') {
    $stmtP = $pdo->prepare('SELECT * FROM pedidos WHERE numero_pedido = ? LIMIT 1');
    $stmtP->execute([$folioParam]);
    $pedidoConsultado = $stmtP->fetch();

    if ($pedidoConsultado) {
        $stmtF = $pdo->prepare('SELECT * FROM facturas WHERE pedido_id = ? LIMIT 1');
        $stmtF->execute([$pedidoConsultado['id']]);
        $facturaExistente = $stmtF->fetch();
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta" style="max-width:740px; margin:0 auto;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; border-bottom:1px solid var(--crema-borde); padding-bottom:14px; margin-bottom:18px;">
        <div style="display:flex; align-items:center; gap:12px;">
            <img src="<?= BASE_URL ?>/assets/img/logo.svg" alt="Logotipo MokaHome" style="height:44px; width:auto;">
            <div>
                <h1 style="margin:0;">Facturación / Autofactura (CFDI)</h1>
                <p style="margin:0; color:var(--texto-secundario); font-size:0.9rem;">
                    Disponible para pedidos Entregados dentro del mes de compra (RN-06).
                </p>
            </div>
        </div>
        
    </div>

    <div id="bloqueEstadoFactura">
        <?php if ($facturaExistente): ?>
            <div class="alerta alerta-exito">
                <strong>Este pedido ya cuenta con factura emitida.</strong>
            </div>
            <p><strong>Folio / UUID:</strong> <?= e($facturaExistente['uuid']) ?></p>
            <p><strong>ID Facturapi:</strong> <?= e($facturaExistente['id_facturapi']) ?></p>
            <p><strong>RFC receptor:</strong> <?= e($facturaExistente['rfc_receptor']) ?></p>
            <div class="acciones-fila" style="margin-top:14px;">
                <a href="<?= BASE_URL ?>/api/descargar_factura.php?id=<?= urlencode($facturaExistente['id_facturapi']) ?>&formato=pdf" class="btn btn-primario">
                    Descargar PDF
                </a>
                <a href="<?= BASE_URL ?>/api/descargar_factura.php?id=<?= urlencode($facturaExistente['id_facturapi']) ?>&formato=xml" class="btn btn-dorado">
                    Descargar XML
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div id="mensajeFactura" style="display:none;" class="alerta" role="alert"></div>

    <div id="contenedorFormularioFactura" style="<?= $facturaExistente ? 'display:none;' : '' ?>">
        <form id="formFacturar">
            <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">

            <div class="rejilla-2">
                <div class="campo-grupo">
                    <label for="folio">Número de pedido (folio)</label>
                    <input type="text" id="folio" name="folio" value="<?= e($folioParam) ?>" placeholder="Ej. MK-20261201-001" required>
                </div>
                <div class="campo-grupo">
                    <label for="total">Total del ticket (MXN)</label>
                    <input type="number" id="total" name="total" step="0.01" min="0" value="<?= e($totalParam) ?>" placeholder="Ej. 90.00" required>
                </div>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin:12px 0 6px;">
                <h2 style="margin:0;">Datos fiscales del receptor</h2>
                <button type="button" id="btnRfcPrueba" class="btn btn-secundario">
                    Llenar RFC pruebas SAT (EKU9003173C9)
                </button>
            </div>

            <div class="rejilla-2">
                <div class="campo-grupo">
                    <label for="rfc">RFC</label>
                    <input type="text" id="rfc" name="rfc" maxlength="13" value="<?= e((string)$datosFiscales['rfc']) ?>" placeholder="Ej. EKU9003173C9" required>
                </div>
                <div class="campo-grupo">
                    <label for="codigo_postal">Código postal</label>
                    <input type="text" id="codigo_postal" name="codigo_postal" maxlength="5" value="<?= e((string)$datosFiscales['codigo_postal']) ?>" placeholder="Ej. 72000" required>
                </div>
            </div>

            <div class="campo-grupo">
                <label for="razon_social">Razón social / Nombre fiscal</label>
                <input type="text" id="razon_social" name="razon_social" value="<?= e((string)$datosFiscales['razon_social']) ?>" placeholder="Ej. ESCUELA KEMPER URGATE" required>
            </div>

            <div class="rejilla-2">
                <div class="campo-grupo">
                    <label for="regimen_fiscal">Régimen fiscal (SAT)</label>
                    <input type="text" id="regimen_fiscal" name="regimen_fiscal" maxlength="10" value="<?= e((string)$datosFiscales['regimen_fiscal']) ?>" required>
                </div>
                <div class="campo-grupo">
                    <label for="uso_cfdi">Uso de CFDI (SAT)</label>
                    <input type="text" id="uso_cfdi" name="uso_cfdi" maxlength="10" value="<?= e((string)$datosFiscales['uso_cfdi']) ?>" required>
                </div>
            </div>

            <div class="campo-grupo">
                <label for="correo">Correo electrónico para envío de factura</label>
                <input type="email" id="correo" name="correo" value="<?= e((string)$datosFiscales['correo']) ?>" required>
            </div>

            <button type="submit" id="btnEmitirFactura" class="btn btn-primario">Emitir factura</button>
        </form>
    </div>
</div>

<script>
(function () {
    const btnPrueba = document.getElementById('btnRfcPrueba');
    const form = document.getElementById('formFacturar');
    const msgBox = document.getElementById('mensajeFactura');
    const estadoBloque = document.getElementById('bloqueEstadoFactura');
    const formCont = document.getElementById('contenedorFormularioFactura');
    const btnSubmit = document.getElementById('btnEmitirFactura');

    if (btnPrueba) {
        btnPrueba.addEventListener('click', function () {
            document.getElementById('rfc').value = 'EKU9003173C9';
            if (!document.getElementById('razon_social').value.trim()) {
                document.getElementById('razon_social').value = 'ESCUELA KEMPER URGATE';
            }
            if (!document.getElementById('codigo_postal').value.trim()) {
                document.getElementById('codigo_postal').value = '72000';
            }
            if (!document.getElementById('regimen_fiscal').value.trim()) {
                document.getElementById('regimen_fiscal').value = '601';
            }
            if (!document.getElementById('uso_cfdi').value.trim()) {
                document.getElementById('uso_cfdi').value = 'G03';
            }
        });
    }

    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            btnSubmit.disabled = true;
            msgBox.style.display = 'none';

            try {
                const datosForm = new FormData(form);
                const resp = await fetch(<?= json_encode(BASE_URL . '/api/facturar.php') ?>, {
                    method: 'POST',
                    body: datosForm
                });
                const data = await resp.json();

                if (!resp.ok || !data.ok) {
                    msgBox.className = 'alerta alerta-peligro';
                    msgBox.textContent = data.error || 'No se pudo emitir la factura.';
                    msgBox.style.display = 'block';
                    btnSubmit.disabled = false;
                    return;
                }

                // Ocultar formulario y mostrar folio fiscal + botones PDF/XML
                formCont.style.display = 'none';
                msgBox.style.display = 'none';

                const baseUrl = <?= json_encode(BASE_URL) ?>;
                const pdfUrl = baseUrl + '/api/descargar_factura.php?id=' + encodeURIComponent(data.id_facturapi) + '&formato=pdf';
                const xmlUrl = baseUrl + '/api/descargar_factura.php?id=' + encodeURIComponent(data.id_facturapi) + '&formato=xml';

                estadoBloque.innerHTML =
                    '<div class="alerta alerta-exito"><strong>' + data.mensaje + '</strong></div>' +
                    '<p><strong>Folio / UUID:</strong> ' + data.uuid + '</p>' +
                    '<p><strong>RFC receptor:</strong> ' + data.rfc_receptor + '</p>' +
                    '<div class="acciones-fila" style="margin-top:14px;">' +
                    '<a href="' + pdfUrl + '" class="btn btn-primario">Descargar PDF</a>' +
                    '<a href="' + xmlUrl + '" class="btn btn-dorado">Descargar XML</a>' +
                    '</div>';
            } catch (err) {
                msgBox.className = 'alerta alerta-peligro';
                msgBox.textContent = 'Error de comunicación al solicitar la factura.';
                msgBox.style.display = 'block';
                btnSubmit.disabled = false;
            }
        });
    }
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>