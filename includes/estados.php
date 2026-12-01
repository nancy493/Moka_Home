<?php
// includes/estados.php
// Máquina de estados centralizada del pedido (sección 5.3) y reglas de negocio asociadas.

/**
 * Mapa estricto de transiciones permitidas según la tabla de la sección 5.3.
 */
function transicionesPermitidas(): array
{
    return [
        'Pago pendiente' => ['Pago pendiente', 'Recibido', 'Cancelado'],
        'Recibido'       => ['En preparación', 'Cancelado'],
        'Cancelado'      => ['Reembolsado'],
        'En preparación' => ['Listo'],
        'Listo'          => ['Entregado', 'En camino'],
        'En camino'      => ['Entregado', 'Entrega fallida'],
        'Entrega fallida'=> ['Listo', 'Cancelado'],
        'Entregado'      => [],
        'Reembolsado'    => [],
    ];
}

/**
 * Verifica si el negocio está abierto según la tabla horarios (RN-02).
 */
function estaAbiertoAhora(PDO $pdo, ?DateTimeInterface $momento = null): bool
{
    $ahora = $momento ?? new DateTime('now', new DateTimeZone('America/Mexico_City'));
    $dias = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];
    $diaNombre = $dias[(int)$ahora->format('N')];
    $horaActual = $ahora->format('H:i:s');

    $stmt = $pdo->prepare('SELECT apertura, cierre FROM horarios WHERE dia = ? LIMIT 1');
    $stmt->execute([$diaNombre]);
    $horario = $stmt->fetch();

    if (!$horario) {
        return false;
    }

    return ($horaActual >= $horario['apertura'] && $horaActual <= $horario['cierre']);
}

/**
 * Genera un número de pedido único del día (ejemplo: MK-20261130-001).
 */
function generarNumeroPedido(PDO $pdo): string
{
    $prefijo = 'MK-' . date('Ymd') . '-';
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM pedidos WHERE numero_pedido LIKE ?');
    $stmt->execute([$prefijo . '%']);
    $consecutivo = (int)$stmt->fetchColumn() + 1;

    do {
        $folio = $prefijo . str_pad((string)$consecutivo, 3, '0', STR_PAD_LEFT);
        $check = $pdo->prepare('SELECT id FROM pedidos WHERE numero_pedido = ?');
        $check->execute([$folio]);
        $existe = $check->fetch();
        $consecutivo++;
    } while ($existe);

    return $folio;
}

/**
 * Cambia el estado de un pedido aplicando todas las validaciones de la sección 5.3 y RN-01 a RN-11.
 * Nunca se debe actualizar pedidos.estado fuera de esta función.
 *
 * @throws RuntimeException Si la transición o regla de negocio no se cumple.
 */
function cambiarEstadoPedido(PDO $pdo, int $pedidoId, string $nuevoEstado, array $contexto = []): array
{
    $iniciadaTransaccionAqui = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $iniciadaTransaccionAqui = true;
    }

    try {
        $stmt = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
        $stmt->execute([$pedidoId]);
        $pedido = $stmt->fetch();

        if (!$pedido) {
            throw new RuntimeException('El pedido solicitado no existe.');
        }

        $estadoActual = $pedido['estado'];
        $permitidas = transicionesPermitidas()[$estadoActual] ?? [];

        if (!in_array($nuevoEstado, $permitidas, true)) {
            throw new RuntimeException("Transición no permitida: de '$estadoActual' a '$nuevoEstado'.");
        }

        // Consultar pago asociado (si existe)
        $stmtPago = $pdo->prepare('SELECT * FROM pagos WHERE pedido_id = ? ORDER BY id DESC LIMIT 1');
        $stmtPago->execute([$pedidoId]);
        $pago = $stmtPago->fetch();

        // Validaciones específicas por transición (Sección 5.3 y Reglas de Negocio)
        if ($estadoActual === 'Pago pendiente' && $nuevoEstado === 'Recibido') {
            if (!$pago || $pago['estado'] !== 'Aprobado') {
                throw new RuntimeException('RN-01: El pedido no puede pasar a Recibido sin pago aprobado.');
            }
            if (empty($pedido['numero_pedido'])) {
                $numeroPedido = generarNumeroPedido($pdo);
                $updFolio = $pdo->prepare('UPDATE pedidos SET numero_pedido = ? WHERE id = ?');
                $updFolio->execute([$numeroPedido, $pedidoId]);
                $pedido['numero_pedido'] = $numeroPedido;
            }
        }

        if ($estadoActual === 'Recibido' && $nuevoEstado === 'En preparación') {
            $pagoValido = $pago && (
                ($pago['metodo'] === 'Tarjeta' && $pago['estado'] === 'Aprobado') ||
                ($pago['metodo'] === 'Efectivo' && $pago['estado'] === 'Aprobado')
            );
            if (!$pagoValido) {
                throw new RuntimeException('RN-01: Ningún pedido pasa a preparación sin pago confirmado.');
            }
        }

        if ($estadoActual === 'Recibido' && $nuevoEstado === 'Cancelado') {
            if ($pedido['canal'] !== 'Web') {
                throw new RuntimeException('RN-03: Solo los pedidos web pueden cancelarse por esta vía.');
            }
            if (!$pago || $pago['estado'] !== 'Aprobado') {
                throw new RuntimeException('RN-03: No existe un pago aprobado para cancelar.');
            }
            $fechaPago = new DateTime($pago['fecha'], new DateTimeZone('America/Mexico_City'));
            $ahora = new DateTime('now', new DateTimeZone('America/Mexico_City'));
            $segundosTranscurridos = $ahora->getTimestamp() - $fechaPago->getTimestamp();
            if ($segundosTranscurridos > 120) {
                throw new RuntimeException('RN-03/RN-04: Han pasado más de 2 minutos desde el pago; la cancelación ya no está disponible.');
            }
        }

        if ($estadoActual === 'Cancelado' && $nuevoEstado === 'Reembolsado') {
            if (!$pago || $pago['metodo'] !== 'Tarjeta' || $pago['estado'] !== 'Aprobado') {
                throw new RuntimeException('RN-07: Solo se reembolsa un pedido cancelado pagado con tarjeta aprobada.');
            }
            $updPago = $pdo->prepare("UPDATE pagos SET estado = 'Reembolsado' WHERE id = ?");
            $updPago->execute([$pago['id']]);
        }

        if ($estadoActual === 'Listo' && $nuevoEstado === 'Entregado') {
            if ($pedido['modalidad'] !== 'Recoger') {
                throw new RuntimeException('La entrega directa en tienda solo aplica a modalidad Recoger.');
            }
        }

        if ($estadoActual === 'Listo' && $nuevoEstado === 'En camino') {
            if ($pedido['modalidad'] !== 'Domicilio') {
                throw new RuntimeException('Solo los pedidos a domicilio pasan a En camino.');
            }
            $repartidorId = $contexto['repartidor_id'] ?? null;
            if (!$repartidorId) {
                throw new RuntimeException('Se requiere un repartidor asignado para marcar En camino.');
            }
            $updEntrega = $pdo->prepare("UPDATE entregas SET repartidor_id = ?, estado = 'En camino' WHERE pedido_id = ?");
            $updEntrega->execute([(int)$repartidorId, $pedidoId]);
        }

        if ($estadoActual === 'En camino' && $nuevoEstado === 'Entregado') {
            $updEntrega = $pdo->prepare("UPDATE entregas SET estado = 'Entregada' WHERE pedido_id = ?");
            $updEntrega->execute([$pedidoId]);
        }

        if ($estadoActual === 'En camino' && $nuevoEstado === 'Entrega fallida') {
            $motivo = trim((string)($contexto['motivo'] ?? ''));
            if ($motivo === '') {
                throw new RuntimeException('RN-10: El repartidor debe indicar el motivo de la incidencia.');
            }
            $updEntrega = $pdo->prepare("UPDATE entregas SET estado = 'Fallida', motivo = ? WHERE pedido_id = ?");
            $updEntrega->execute([$motivo, $pedidoId]);
        }

        if ($estadoActual === 'Entrega fallida' && $nuevoEstado === 'Listo') {
            $updEntrega = $pdo->prepare("UPDATE entregas SET estado = 'Pendiente', repartidor_id = NULL, decision_admin = 'Reintentar' WHERE pedido_id = ?");
            $updEntrega->execute([$pedidoId]);
        }

        if ($estadoActual === 'Entrega fallida' && $nuevoEstado === 'Cancelado') {
            if (!$pago || $pago['metodo'] !== 'Tarjeta' || $pago['estado'] !== 'Aprobado') {
                throw new RuntimeException('RN-10: Solo se cancelan con reembolso pedidos pagados con tarjeta.');
            }
            $updEntrega = $pdo->prepare("UPDATE entregas SET decision_admin = 'Cancelar' WHERE pedido_id = ?");
            $updEntrega->execute([$pedidoId]);
        }

        // Actualizar estado en pedidos
        $updPedido = $pdo->prepare('UPDATE pedidos SET estado = ? WHERE id = ?');
        $updPedido->execute([$nuevoEstado, $pedidoId]);

        // RF-06 y RF-07: Al llegar a Entregado, descontar inventario automáticamente y verificar stock bajo
        $alertasStock = [];
        if ($nuevoEstado === 'Entregado' && $estadoActual !== 'Entregado') {
            $stmtDetalles = $pdo->prepare(
                'SELECT dp.producto_id, dp.cantidad, p.nombre, p.stock, p.stock_minimo
                 FROM detalle_pedido dp
                 JOIN productos p ON p.id = dp.producto_id
                 WHERE dp.pedido_id = ?
                 FOR UPDATE'
            );
            $stmtDetalles->execute([$pedidoId]);
            $detalles = $stmtDetalles->fetchAll();

            $updStock = $pdo->prepare('UPDATE productos SET stock = ? WHERE id = ?');
            foreach ($detalles as $det) {
                $nuevoStock = max(0, (int)$det['stock'] - (int)$det['cantidad']);
                $updStock->execute([$nuevoStock, $det['producto_id']]);

                if ($nuevoStock === 0) {
                    $alertasStock[] = "Agotado: {$det['nombre']} (stock 0)";
                } elseif ($nuevoStock <= (int)$det['stock_minimo']) {
                    $alertasStock[] = "Stock bajo: {$det['nombre']} (quedan {$nuevoStock}, mínimo {$det['stock_minimo']})";
                }
            }
        }

        if ($iniciadaTransaccionAqui) {
            $pdo->commit();
        }

        $pedido['estado'] = $nuevoEstado;
        return [
            'pedido'        => $pedido,
            'alertas_stock' => $alertasStock,
        ];
    } catch (Throwable $e) {
        if ($iniciadaTransaccionAqui && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}