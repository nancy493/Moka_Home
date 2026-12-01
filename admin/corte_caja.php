<?php
// admin/corte_caja.php
// Corte de caja por turno ejecutado por el Administrador (RF-08).
// Agrupa pagos en efectivo aprobados sin corte asignado y los vincula al corte creado.

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

$tituloPagina = 'Corte de Caja — MokaHome';
$mensajeOk = '';
$mensajeError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? null)) {
        $mensajeError = 'Token de seguridad inválido.';
    } else {
        $colaboradorId = (int)($_POST['colaborador_id'] ?? 0);
        try {
            $pdo->beginTransaction();

            $stmtCol = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE id = ? AND rol = 'Colaborador'");
            $stmtCol->execute([$colaboradorId]);
            $colaborador = $stmtCol->fetch();
            if (!$colaborador) {
                throw new RuntimeException('Selecciona un colaborador responsable del turno válido.');
            }

            $stmtPend = $pdo->query(
                "SELECT id, monto, fecha
                 FROM pagos
                 WHERE metodo = 'Efectivo' AND estado = 'Aprobado' AND corte_caja_id IS NULL
                 FOR UPDATE"
            );
            $pagosEfectivo = $stmtPend->fetchAll();

            if (empty($pagosEfectivo)) {
                throw new RuntimeException('No hay cobros en efectivo pendientes de corte.');
            }

            $totalEfectivo = 0.0;
            $inicioTurno = $pagosEfectivo[0]['fecha'];
            foreach ($pagosEfectivo as $pe) {
                $totalEfectivo += (float)$pe['monto'];
                if ($pe['fecha'] < $inicioTurno) {
                    $inicioTurno = $pe['fecha'];
                }
            }
            $finTurno = date('Y-m-d H:i:s');

            $insCorte = $pdo->prepare(
                'INSERT INTO cortes_caja (colaborador_id, inicio, fin, total_efectivo) VALUES (?, ?, ?, ?)'
            );
            $insCorte->execute([$colaboradorId, $inicioTurno, $finTurno, $totalEfectivo]);
            $corteId = (int)$pdo->lastInsertId();

            $updPago = $pdo->prepare('UPDATE pagos SET corte_caja_id = ? WHERE id = ?');
            foreach ($pagosEfectivo as $pe) {
                $updPago->execute([$corteId, $pe['id']]);
            }

            $pdo->commit();
            $mensajeOk = "Corte de caja #{$corteId} registrado a cargo de {$colaborador['nombre']} por $" . number_format($totalEfectivo, 2) . " MXN.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensajeError = $e->getMessage();
        }
    }
}

$colaboradores = $pdo->query("SELECT id, nombre FROM usuarios WHERE rol = 'Colaborador' AND activo = 1 ORDER BY nombre")->fetchAll();

$efectivoSinCorte = $pdo->query(
    "SELECT pg.id, pg.monto, pg.fecha, p.numero_pedido
     FROM pagos pg
     JOIN pedidos p ON p.id = pg.pedido_id
     WHERE pg.metodo = 'Efectivo' AND pg.estado = 'Aprobado' AND pg.corte_caja_id IS NULL
     ORDER BY pg.fecha ASC"
)->fetchAll();

$sumaSinCorte = array_sum(array_column($efectivoSinCorte, 'monto'));

$cortesHistorial = $pdo->query(
    "SELECT c.id, c.inicio, c.fin, c.total_efectivo, u.nombre AS colaborador_nombre
     FROM cortes_caja c
     JOIN usuarios u ON u.id = c.colaborador_id
     ORDER BY c.id DESC
     LIMIT 20"
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>Corte de Caja por Turno</h1>
            <p style="color:var(--texto-secundario); margin:0;">Solo los pagos en efectivo pertenecen a un corte de caja (RF-08).</p>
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

<div class="rejilla-2">
    <section class="tarjeta">
        <h2>Efectivo acumulado sin corte</h2>
        <p style="font-size:1.8rem; font-weight:700; color:var(--cafe-espresso); margin:6px 0 14px;">
            $<?= number_format((float)$sumaSinCorte, 2) ?> MXN
        </p>

        <?php if (!empty($efectivoSinCorte)): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                <div class="campo-grupo">
                    <label for="colaborador_id">Colaborador responsable del turno</label>
                    <select id="colaborador_id" name="colaborador_id" required>
                        <?php foreach ($colaboradores as $col): ?>
                            <option value="<?= (int)$col['id'] ?>"><?= e($col['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primario">Ejecutar corte de caja</button>
            </form>

            <h3 style="margin-top:20px;">Movimientos incluidos en este turno</h3>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>Pedido</th>
                    <th>Fecha y hora</th>
                    <th>Monto</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($efectivoSinCorte as $mov): ?>
                    <tr>
                        <td data-label="Pedido"><?= e((string)$mov['numero_pedido']) ?></td>
                        <td data-label="Fecha"><?= e($mov['fecha']) ?></td>
                        <td data-label="Monto">$<?= number_format((float)$mov['monto'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="color:var(--texto-secundario);">Todo el efectivo cobrado ya cuenta con corte de caja.</p>
        <?php endif; ?>
    </section>

    <section class="tarjeta">
        <h2>Historial de cortes realizados</h2>
        <?php if (empty($cortesHistorial)): ?>
            <p style="color:var(--texto-secundario);">Aún no se han realizado cortes de caja.</p>
        <?php else: ?>
            <table class="tabla-datos">
                <thead>
                <tr>
                    <th>#</th>
                    <th>Responsable</th>
                    <th>Cierre</th>
                    <th>Total efectivo</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($cortesHistorial as $ch): ?>
                    <tr>
                        <td data-label="Corte">#<?= (int)$ch['id'] ?></td>
                        <td data-label="Responsable"><?= e($ch['colaborador_nombre']) ?></td>
                        <td data-label="Cierre"><?= e($ch['fin']) ?></td>
                        <td data-label="Total"><strong>$<?= number_format((float)$ch['total_efectivo'], 2) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>