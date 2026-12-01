<?php
// tienda/panel.php
// Panel del Colaborador (sección 5.4: Pedido en tienda, Cobro en caja y Entregas en tienda).

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Colaborador']);

$tituloPagina = 'Panel de Tienda — MokaHome';

$pendientesCobro = (int)$pdo->query(
    "SELECT COUNT(*) FROM pedidos WHERE canal = 'Tienda' AND estado = 'Pago pendiente'"
)->fetchColumn();

$enPreparacion = (int)$pdo->query(
    "SELECT COUNT(*) FROM pedidos WHERE estado IN ('Recibido', 'En preparación')"
)->fetchColumn();

$listosRecoger = (int)$pdo->query(
    "SELECT COUNT(*) FROM pedidos WHERE estado = 'Listo' AND modalidad = 'Recoger'"
)->fetchColumn();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="tarjeta">
    <h1>Panel de Tienda (Colaborador)</h1>
    <p style="color:var(--texto-secundario);">
        Hola, <strong><?= e($usuario['nombre']) ?></strong>. Registra pedidos en mostrador, cobra en efectivo y entrega órdenes listas.
    </p>

    <div class="rejilla-3" style="margin-top:16px;">
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">Por cobrar en caja</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700; color:var(--alerta-texto);"><?= $pendientesCobro ?></p>
        </div>
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">En cocina</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700;"><?= $enPreparacion ?></p>
        </div>
        <div class="tarjeta" style="margin-bottom:0;">
            <p style="margin:0; color:var(--texto-secundario); font-size:0.88rem;">Listos para entregar en tienda</p>
            <p style="margin:6px 0 0; font-size:1.7rem; font-weight:700; color:var(--exito-texto);"><?= $listosRecoger ?></p>
        </div>
    </div>
</section>

<section class="tarjeta">
    <h2>Acciones de mostrador</h2>
    <div class="acciones-fila">
        <a href="pedido.php" class="btn btn-primario">1. Registrar pedido en tienda</a>
        <a href="cobro.php" class="btn btn-dorado">2. Cobrar en efectivo (Caja)</a>
        <a href="entregas.php" class="btn btn-secundario">3. Entregar pedidos listos</a>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>