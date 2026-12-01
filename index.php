<?php
// index.php
// Pantalla de inicio (PSM Web y PSM Móvil): menú digital activo agrupado por categoría
// y ordenado por "orden", horario del día, anuncios vigentes y avisos de estado (RF-01, RN-02, RN-09).

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/estados.php';

$tituloPagina = 'MokaHome — Menú Digital';

// Configuración del negocio (nombre, moneda, tarifa de envío)
$config = $pdo->query('SELECT nombre_negocio, moneda, tarifa_envio FROM configuracion WHERE id = 1')->fetch();
$nombreNegocio = $config['nombre_negocio'] ?? 'MokaHome';
$moneda = $config['moneda'] ?? 'MXN';
$tarifaEnvio = (float)($config['tarifa_envio'] ?? 0);

// Anuncios vigentes
$anuncios = $pdo->query('SELECT id, texto FROM anuncios WHERE vigente = 1 ORDER BY id DESC')->fetchAll();

// Horarios semanales y estado actual (abierto / cerrado)
$horarios = $pdo->query('SELECT dia, apertura, cierre FROM horarios ORDER BY id ASC')->fetchAll();
$abiertoAhora = estaAbiertoAhora($pdo);

// Categorías ordenadas por "orden" y productos activos
$categorias = $pdo->query('SELECT id, nombre, orden FROM categorias ORDER BY orden ASC, nombre ASC')->fetchAll();
$stmtProductos = $pdo->prepare(
    'SELECT id, categoria_id, nombre, descripcion, precio, stock, stock_minimo
     FROM productos
     WHERE activo = 1 AND categoria_id = ?
     ORDER BY nombre ASC'
);

// Mensaje flash opcional (por ejemplo, al intentar agregar agotado o fuera de horario)
$avisoFlash = $_GET['aviso'] ?? '';
$tipoAviso = $_GET['tipo_aviso'] ?? 'aviso';

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($avisoFlash !== ''): ?>
    <div class="alerta alerta-<?= in_array($tipoAviso, ['exito', 'aviso', 'peligro'], true) ? e($tipoAviso) : 'aviso' ?>" role="alert">
        <?= e($avisoFlash) ?>
    </div>
<?php endif; ?>

<?php if (!$abiertoAhora): ?>
    <!-- RU-7: Aviso visible sin desplazarse cuando está cerrado (RN-02) -->
    <div class="alerta alerta-peligro" role="alert">
        <strong>MokaHome está cerrado en este momento.</strong> Puedes explorar el menú, pero no se aceptan pedidos ni pagos fuera del horario de atención.
    </div>
<?php else: ?>
    <div class="alerta alerta-exito" role="status">
        <strong>Abierto ahora</strong> · Tarifa fija a domicilio: <strong>$<?= number_format($tarifaEnvio, 2) ?> <?= e($moneda) ?></strong>.
    </div>
<?php endif; ?>

<?php foreach ($anuncios as $anuncio): ?>
    <div class="alerta alerta-aviso" role="status">
        <strong>Aviso:</strong> <?= e($anuncio['texto']) ?>
    </div>
<?php endforeach; ?>

<section class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Menú de <?= e($nombreNegocio) ?></h1>
            <p style="margin:0; color:var(--texto-secundario);">
                Espresso de especialidad, bebidas preparadas al momento y repostería artesanal.
            </p>
        </div>
        <a href="<?= BASE_URL ?>/carrito.php" class="btn btn-primario">Ver carrito</a>
    </div>
</section>

<?php foreach ($categorias as $cat): ?>
    <?php
    $stmtProductos->execute([$cat['id']]);
    $productosCat = $stmtProductos->fetchAll();
    if (empty($productosCat)) {
        continue;
    }
    ?>
    <section class="tarjeta">
        <h2><?= e($cat['nombre']) ?></h2>
        <div class="rejilla-3">
            <?php foreach ($productosCat as $prod): ?>
                <?php $agotado = ((int)$prod['stock'] <= 0); ?>
                <article class="tarjeta" style="margin-bottom:0; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <h3 style="margin-bottom:4px;"><?= e($prod['nombre']) ?></h3>
                            <?php if ($agotado): ?>
                                <span class="etiqueta etiqueta-agotado">Agotado</span>
                            <?php else: ?>
                                <span class="etiqueta etiqueta-disponible">Disponible</span>
                            <?php endif; ?>
                        </div>
                        <p style="color:var(--texto-secundario); font-size:0.92rem; margin:6px 0 12px;">
                            <?= e((string)$prod['descripcion']) ?>
                        </p>
                    </div>

                    <div>
                        <p style="font-size:1.15rem; font-weight:700; color:var(--cafe-espresso); margin:0 0 10px;">
                            $<?= number_format((float)$prod['precio'], 2) ?> <?= e($moneda) ?>
                        </p>
                        <?php if ($agotado): ?>
                            <button type="button" class="btn btn-secundario" disabled style="opacity:0.65; cursor:not-allowed;">
                                Agotado
                            </button>
                        <?php else: ?>
                            <a href="<?= BASE_URL ?>/carrito.php?agregar=<?= urlencode($prod['id']) ?>" class="btn btn-dorado">
                                Personalizar y pedir
                            </a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<section class="tarjeta">
    <h2>Horario de atención</h2>
    <table class="tabla-datos">
        <thead>
        <tr>
            <th>Día</th>
            <th>Apertura</th>
            <th>Cierre</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($horarios as $h): ?>
            <tr>
                <td data-label="Día"><?= e($h['dia']) ?></td>
                <td data-label="Apertura"><?= e(substr((string)$h['apertura'], 0, 5)) ?></td>
                <td data-label="Cierre"><?= e(substr((string)$h['cierre'], 0, 5)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>