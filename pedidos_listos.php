<?php
// pedidos_listos.php
// Pantalla pública de pedidos listos para recoger (RF-04), actualizada cada 5 segundos con fetch.

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$tituloPagina = 'Pedidos Listos — MokaHome';

$iniciales = $pdo->query(
    "SELECT numero_pedido, modalidad, fecha
     FROM pedidos
     WHERE estado = 'Listo' AND numero_pedido IS NOT NULL
     ORDER BY id ASC"
)->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Pedidos listos para recoger</h1>
            <p style="color:var(--texto-secundario); margin:0;">
                Cuando aparezca tu número de pedido, pasa al mostrador de entrega.
            </p>
        </div>
        <div class="acciones-fila">
            <span id="estadoActualizacion" class="etiqueta etiqueta-dorada">Actualizando cada 5 s</span>
            <a href="<?= BASE_URL ?>/index.php" class="btn btn-secundario">Volver al menú</a>
        </div>
    </div>
</div>

<div id="contenedorListos" class="rejilla-3">
    <?php if (empty($iniciales)): ?>
        <div class="tarjeta" style="grid-column: 1 / -1; text-align:center;">
            <p style="font-size:1.1rem; color:var(--texto-secundario); margin:12px 0;">
                No hay pedidos listos en este momento.
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($iniciales as $p): ?>
            <div class="tarjeta" style="text-align:center; border:2px solid var(--dorado-moka);">
                <span class="etiqueta etiqueta-disponible">Listo · <?= e($p['modalidad']) ?></span>
                <p style="font-family:var(--fuente-titulo); font-size:2.2rem; font-weight:700; margin:10px 0; color:var(--cafe-espresso);">
                    <?= e($p['numero_pedido']) ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
(function () {
    const contenedor = document.getElementById('contenedorListos');
    const indicador = document.getElementById('estadoActualizacion');
    const urlApi = <?= json_encode(BASE_URL . '/api/pedidos_listos.php') ?>;

    function escaparHtml(txt) {
        const div = document.createElement('div');
        div.textContent = txt ?? '';
        return div.innerHTML;
    }

    async function refrescarPedidosListos() {
        try {
            const resp = await fetch(urlApi, { cache: 'no-store' });
            if (!resp.ok) return;
            const data = await resp.json();
            if (!data.ok) return;

            indicador.textContent = 'Actualizado ' + data.hora;

            if (!data.pedidos || data.pedidos.length === 0) {
                contenedor.innerHTML =
                    '<div class="tarjeta" style="grid-column: 1 / -1; text-align:center;">' +
                    '<p style="font-size:1.1rem; color:var(--texto-secundario); margin:12px 0;">No hay pedidos listos en este momento.</p>' +
                    '</div>';
                return;
            }

            contenedor.innerHTML = data.pedidos.map(function (p) {
                return (
                    '<div class="tarjeta" style="text-align:center; border:2px solid var(--dorado-moka);">' +
                    '<span class="etiqueta etiqueta-disponible">Listo · ' + escaparHtml(p.modalidad) + '</span>' +
                    '<p style="font-family:var(--fuente-titulo); font-size:2.2rem; font-weight:700; margin:10px 0; color:var(--cafe-espresso);">' +
                    escaparHtml(p.numero_pedido) +
                    '</p></div>'
                );
            }).join('');
        } catch (e) {
            // Ignora errores de red temporales
        }
    }

    setInterval(refrescarPedidosListos, 5000);
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>