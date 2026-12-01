<?php
// herramientas/generar_crud.php
// Transformación T4 (M2T): PSM Web -> admin/{entidad}_lista.php, _form.php y _guardar.php
// para categorias, productos y opciones, siguiendo la tabla de controles de la sección 7.4.

$entidades = [
    'categorias' => [
        'tabla'         => 'categorias',
        'titulo_plural' => 'Categorías',
        'titulo_singular'=> 'Categoría',
        'orden_sql'     => 'orden ASC, nombre ASC',
        'columnas_lista'=> ['id' => 'ID', 'nombre' => 'Nombre', 'orden' => 'Orden'],
        'campos'        => [
            'id'     => ['etiqueta' => 'ID (ej. bebidas-frias)', 'tipo' => 'VARCHAR', 'pk' => true, 'requerido' => true],
            'nombre' => ['etiqueta' => 'Nombre de categoría', 'tipo' => 'VARCHAR', 'requerido' => true],
            'orden'  => ['etiqueta' => 'Orden de aparición', 'tipo' => 'INT', 'requerido' => true],
        ],
    ],
    'productos' => [
        'tabla'         => 'productos',
        'titulo_plural' => 'Productos',
        'titulo_singular'=> 'Producto',
        'orden_sql'     => 'nombre ASC',
        'columnas_lista'=> ['id' => 'ID', 'nombre' => 'Nombre', 'categoria_id' => 'Categoría', 'precio' => 'Precio', 'stock' => 'Stock', 'activo' => 'Activo'],
        'campos'        => [
            'id'                 => ['etiqueta' => 'ID (ej. americano)', 'tipo' => 'VARCHAR', 'pk' => true, 'requerido' => true],
            'categoria_id'       => ['etiqueta' => 'Categoría', 'tipo' => 'FK', 'fk_tabla' => 'categorias', 'fk_col_id' => 'id', 'fk_col_texto' => 'nombre', 'requerido' => true],
            'nombre'             => ['etiqueta' => 'Nombre del producto', 'tipo' => 'VARCHAR', 'requerido' => true],
            'descripcion'        => ['etiqueta' => 'Descripción', 'tipo' => 'VARCHAR', 'requerido' => false],
            'precio'             => ['etiqueta' => 'Precio (MXN)', 'tipo' => 'DECIMAL', 'requerido' => true],
            'stock'              => ['etiqueta' => 'Stock disponible', 'tipo' => 'INT', 'requerido' => true],
            'stock_minimo'       => ['etiqueta' => 'Stock mínimo de alerta', 'tipo' => 'INT', 'requerido' => true],
            'activo'             => ['etiqueta' => 'Visible en el menú digital', 'tipo' => 'TINYINT', 'requerido' => false],
            'clave_sat_producto' => ['etiqueta' => 'Clave SAT Producto/Servicio (8 dígitos)', 'tipo' => 'VARCHAR', 'requerido' => true, 'default' => '90101501'],
            'clave_sat_unidad'   => ['etiqueta' => 'Clave SAT Unidad (ej. H87)', 'tipo' => 'VARCHAR', 'requerido' => true, 'default' => 'H87'],
        ],
        'relacion_nm'   => [
            'tabla_puente' => 'producto_opcion',
            'col_local'    => 'producto_id',
            'col_remota'   => 'opcion_id',
            'tabla_remota' => 'opciones_personalizacion',
            'etiqueta'     => 'Opciones de personalización disponibles',
        ],
    ],
    'opciones' => [
        'tabla'         => 'opciones_personalizacion',
        'titulo_plural' => 'Opciones de personalización',
        'titulo_singular'=> 'Opción de personalización',
        'orden_sql'     => 'tipo ASC, nombre ASC',
        'columnas_lista'=> ['id' => 'ID', 'nombre' => 'Nombre', 'tipo' => 'Tipo', 'precio_extra' => 'Precio extra'],
        'campos'        => [
            'id'           => ['etiqueta' => 'ID (ej. leche-almendra)', 'tipo' => 'VARCHAR', 'pk' => true, 'requerido' => true],
            'nombre'       => ['etiqueta' => 'Nombre de la opción', 'tipo' => 'VARCHAR', 'requerido' => true],
            'tipo'         => ['etiqueta' => 'Tipo de opción', 'tipo' => 'ENUM', 'valores' => ['tamano', 'leche', 'extra'], 'requerido' => true],
            'precio_extra' => ['etiqueta' => 'Precio extra (MXN)', 'tipo' => 'DECIMAL', 'requerido' => true],
        ],
    ],
];

$dirAdmin = __DIR__ . '/../admin';
if (!is_dir($dirAdmin)) {
    mkdir($dirAdmin, 0755, true);
}

$archivosGenerados = [];

foreach ($entidades as $entidad => $cfg) {
    $tabla = $cfg['tabla'];
    $tituloPlural = $cfg['titulo_plural'];
    $tituloSingular = $cfg['titulo_singular'];

    // ---------------------------------------------------------------------
    // 1. Generar admin/{entidad}_lista.php
    // ---------------------------------------------------------------------
    $colsSelect = implode(', ', array_keys($cfg['columnas_lista']));
    $ths = '';
    foreach ($cfg['columnas_lista'] as $etq) {
        $ths .= "            <th>" . htmlspecialchars($etq, ENT_QUOTES, 'UTF-8') . "</th>\n";
    }
    $ths .= "            <th>Acciones</th>\n";

    $tds = '';
    foreach ($cfg['columnas_lista'] as $col => $etq) {
        $etqEsc = htmlspecialchars($etq, ENT_QUOTES, 'UTF-8');
        $tipoCol = $cfg['campos'][$col]['tipo'] ?? 'VARCHAR';
        if ($tipoCol === 'DECIMAL') {
            $tds .= "            <td data-label=\"$etqEsc\">\$<?= number_format((float)\$f['$col'], 2) ?></td>\n";
        } elseif ($tipoCol === 'INT') {
            $tds .= "            <td data-label=\"$etqEsc\"><?= (int)\$f['$col'] ?></td>\n";
        } elseif ($tipoCol === 'TINYINT') {
            $tds .= "            <td data-label=\"$etqEsc\"><?= \$f['$col'] ? 'Sí' : 'No' ?></td>\n";
        } else {
            $tds .= "            <td data-label=\"$etqEsc\"><?= e((string)\$f['$col']) ?></td>\n";
        }
    }

    $codigoLista = <<<PHP
<?php
// admin/{$entidad}_lista.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

\$tituloPagina = 'Administrar {$tituloPlural} — MokaHome';
\$filas = \$pdo->query('SELECT {$colsSelect} FROM {$tabla} ORDER BY {$cfg['orden_sql']}')->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h1>{$tituloPlural}</h1>
            <p>Administración del catálogo generado desde el modelo.</p>
        </div>
        <div class="acciones-fila">
            <a href="panel.php" class="btn btn-secundario">Volver al panel</a>
            <a href="{$entidad}_form.php" class="btn btn-primario">+ Nuevo {$tituloSingular}</a>
        </div>
    </div>

    <?php if (!empty(\$_GET['ok'])): ?>
        <div class="alerta alerta-exito"><?= e(\$_GET['ok']) ?></div>
    <?php endif; ?>
    <?php if (!empty(\$_GET['error'])): ?>
        <div class="alerta alerta-peligro"><?= e(\$_GET['error']) ?></div>
    <?php endif; ?>

    <table class="tabla-datos">
        <thead>
        <tr>
{$ths}        </tr>
        </thead>
        <tbody>
        <?php foreach (\$filas as \$f): ?>
        <tr>
{$tds}            <td>
                <div class="acciones-fila">
                    <a href="{$entidad}_form.php?id=<?= urlencode(\$f['id']) ?>" class="btn btn-secundario">Editar</a>
                    <form method="post" action="{$entidad}_guardar.php" onsubmit="return confirm('¿Eliminar este registro?');">
                        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= e(\$f['id']) ?>">
                        <button type="submit" class="btn btn-peligro">Eliminar</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
PHP;

    // ---------------------------------------------------------------------
    // 2. Generar admin/{entidad}_form.php
    // ---------------------------------------------------------------------
    $consultasFk = '';
    $controlesHtml = '';

    foreach ($cfg['campos'] as $col => $meta) {
        $etq = htmlspecialchars($meta['etiqueta'], ENT_QUOTES, 'UTF-8');
        $req = !empty($meta['requerido']) ? 'required' : '';
        $defVal = htmlspecialchars((string)($meta['default'] ?? ''), ENT_QUOTES, 'UTF-8');

        if (!empty($meta['pk'])) {
            $controlesHtml .= <<<HTML
        <div class="campo-grupo">
            <label for="{$col}">{$etq}</label>
            <input type="text" id="{$col}" name="{$col}" value="<?= e(\$registro['{$col}'] ?? '') ?>" <?= \$editando ? 'readonly' : 'required' ?>>
        </div>

HTML;
            continue;
        }

        switch ($meta['tipo']) {
            case 'VARCHAR':
                $controlesHtml .= <<<HTML
        <div class="campo-grupo">
            <label for="{$col}">{$etq}</label>
            <input type="text" id="{$col}" name="{$col}" value="<?= e(\$registro['{$col}'] ?? '{$defVal}') ?>" {$req}>
        </div>

HTML;
                break;

            case 'INT':
                $controlesHtml .= <<<HTML
        <div class="campo-grupo">
            <label for="{$col}">{$etq}</label>
            <input type="number" id="{$col}" name="{$col}" min="0" step="1" value="<?= e((string)(\$registro['{$col}'] ?? '0')) ?>" {$req}>
        </div>

HTML;
                break;

            case 'DECIMAL':
                $controlesHtml .= <<<HTML
        <div class="campo-grupo">
            <label for="{$col}">{$etq}</label>
            <input type="number" id="{$col}" name="{$col}" min="0" step="0.01" value="<?= e((string)(\$registro['{$col}'] ?? '0.00')) ?>" {$req}>
        </div>

HTML;
                break;

            case 'TINYINT':
                $controlesHtml .= <<<HTML
        <div class="campo-grupo campo-check">
            <input type="checkbox" id="{$col}" name="{$col}" value="1" <?= (!isset(\$registro['{$col}']) || (int)\$registro['{$col}'] === 1) ? 'checked' : '' ?>>
            <label for="{$col}" style="margin:0;">{$etq}</label>
        </div>

HTML;
                break;

            case 'ENUM':
                $optsHtml = '';
                foreach ($meta['valores'] as $v) {
                    $optsHtml .= "                <option value=\"{$v}\" <?= ((\$registro['{$col}'] ?? '') === '{$v}') ? 'selected' : '' ?>>{$v}</option>\n";
                }
                $controlesHtml .= <<<HTML
        <div class="campo-grupo">
            <label for="{$col}">{$etq}</label>
            <select id="{$col}" name="{$col}" {$req}>
{$optsHtml}            </select>
        </div>

HTML;
                break;

            case 'FK':
                $fkTabla = $meta['fk_tabla'];
                $fkId = $meta['fk_col_id'];
                $fkTxt = $meta['fk_col_texto'];
                $consultasFk .= "\$opciones_{$col} = \$pdo->query('SELECT {$fkId}, {$fkTxt} FROM {$fkTabla} ORDER BY {$fkTxt}')->fetchAll();\n";
                $controlesHtml .= <<<HTML
        <div class="campo-grupo">
            <label for="{$col}">{$etq}</label>
            <select id="{$col}" name="{$col}" {$req}>
                <?php foreach (\$opciones_{$col} as \$opt): ?>
                    <option value="<?= e(\$opt['{$fkId}']) ?>" <?= ((\$registro['{$col}'] ?? '') === \$opt['{$fkId}']) ? 'selected' : '' ?>>
                        <?= e(\$opt['{$fkTxt}']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

HTML;
                break;
        }
    }

    // Relación N:M (ej. producto_opcion)
    $consultasNm = '';
    $bloqueNmHtml = '';
    if (!empty($cfg['relacion_nm'])) {
        $rel = $cfg['relacion_nm'];
        $consultasNm = <<<PHP
\$todasOpciones = \$pdo->query('SELECT id, nombre, tipo, precio_extra FROM {$rel['tabla_remota']} ORDER BY tipo, nombre')->fetchAll();
\$opcionesAsignadas = [];
if (\$editando) {
    \$stmtRel = \$pdo->prepare('SELECT {$rel['col_remota']} FROM {$rel['tabla_puente']} WHERE {$rel['col_local']} = ?');
    \$stmtRel->execute([\$id]);
    \$opcionesAsignadas = \$stmtRel->fetchAll(PDO::FETCH_COLUMN);
}
PHP;
        $bloqueNmHtml = <<<HTML
        <div class="campo-grupo">
            <label>{$rel['etiqueta']}</label>
            <?php foreach (\$todasOpciones as \$opItem): ?>
                <div class="campo-check">
                    <input type="checkbox" id="op_<?= e(\$opItem['id']) ?>" name="opciones_nm[]" value="<?= e(\$opItem['id']) ?>"
                        <?= in_array(\$opItem['id'], \$opcionesAsignadas, true) ? 'checked' : '' ?>>
                    <label for="op_<?= e(\$opItem['id']) ?>" style="margin:0;">
                        <?= e(\$opItem['nombre']) ?> (<?= e(\$opItem['tipo']) ?>, +\$<?= number_format((float)\$opItem['precio_extra'], 2) ?>)
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
HTML;
    }

    $codigoForm = <<<PHP
<?php
// admin/{$entidad}_form.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

\$id = trim((string)(\$_GET['id'] ?? ''));
\$editando = (\$id !== '');
\$registro = [];

if (\$editando) {
    \$stmt = \$pdo->prepare('SELECT * FROM {$tabla} WHERE id = ?');
    \$stmt->execute([\$id]);
    \$registro = \$stmt->fetch();
    if (!\$registro) {
        header('Location: {$entidad}_lista.php?error=' . urlencode('Registro no encontrado.'));
        exit;
    }
}

{$consultasFk}
{$consultasNm}

\$tituloPagina = (\$editando ? 'Editar ' : 'Nuevo ') . '{$tituloSingular} — MokaHome';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="tarjeta" style="max-width:680px; margin:0 auto;">
    <h1><?= \$editando ? 'Editar {$tituloSingular}' : 'Nuevo {$tituloSingular}' ?></h1>

    <form method="post" action="{$entidad}_guardar.php">
        <input type="hidden" name="csrf_token" value="<?= e(obtenerTokenCsrf()) ?>">
        <input type="hidden" name="accion" value="<?= \$editando ? 'actualizar' : 'crear' ?>">

{$controlesHtml}{$bloqueNmHtml}
        <div class="acciones-fila" style="margin-top:18px;">
            <button type="submit" class="btn btn-primario">Guardar</button>
            <a href="{$entidad}_lista.php" class="btn btn-secundario">Cancelar</a>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
PHP;

    // ---------------------------------------------------------------------
    // 3. Generar admin/{entidad}_guardar.php
    // ---------------------------------------------------------------------
    $lecturaCampos = '';
    $colsInsert = [];
    $placeholdersInsert = [];
    $valoresInsert = [];
    $setsUpdate = [];
    $valoresUpdate = [];

    foreach ($cfg['campos'] as $col => $meta) {
        if ($meta['tipo'] === 'INT') {
            $lecturaCampos .= "\${$col} = max(0, (int)(\$_POST['{$col}'] ?? 0));\n";
        } elseif ($meta['tipo'] === 'DECIMAL') {
            $lecturaCampos .= "\${$col} = max(0.0, (float)(\$_POST['{$col}'] ?? 0));\n";
        } elseif ($meta['tipo'] === 'TINYINT') {
            $lecturaCampos .= "\${$col} = isset(\$_POST['{$col}']) ? 1 : 0;\n";
        } else {
            $lecturaCampos .= "\${$col} = trim((string)(\$_POST['{$col}'] ?? ''));\n";
        }

        $colsInsert[] = $col;
        $placeholdersInsert[] = '?';
        $valoresInsert[] = "\${$col}";

        if (empty($meta['pk'])) {
            $setsUpdate[] = "{$col} = ?";
            $valoresUpdate[] = "\${$col}";
        }
    }
    $valoresUpdate[] = '$id';

    $colsInsertStr = implode(', ', $colsInsert);
    $placeholdersStr = implode(', ', $placeholdersInsert);
    $valoresInsertStr = implode(', ', $valoresInsert);
    $setsUpdateStr = implode(', ', $setsUpdate);
    $valoresUpdateStr = implode(', ', $valoresUpdate);

    $guardadoNm = '';
    if (!empty($cfg['relacion_nm'])) {
        $rel = $cfg['relacion_nm'];
        $guardadoNm = <<<PHP
        \$delRel = \$pdo->prepare('DELETE FROM {$rel['tabla_puente']} WHERE {$rel['col_local']} = ?');
        \$delRel->execute([\$id]);
        \$opcionesSeleccionadas = \$_POST['opciones_nm'] ?? [];
        if (is_array(\$opcionesSeleccionadas)) {
            \$insRel = \$pdo->prepare('INSERT INTO {$rel['tabla_puente']} ({$rel['col_local']}, {$rel['col_remota']}) VALUES (?, ?)');
            foreach (\$opcionesSeleccionadas as \$opId) {
                \$insRel->execute([\$id, trim((string)\$opId)]);
            }
        }
PHP;
    }

    $codigoGuardar = <<<PHP
<?php
// admin/{$entidad}_guardar.php (generado automáticamente por herramientas/generar_crud.php - T4)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
exigirRol(['Administrador']);

if (\$_SERVER['REQUEST_METHOD'] !== 'POST' || !verificarCsrf(\$_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('Solicitud inválida.');
}

\$accion = \$_POST['accion'] ?? '';

try {
    if (\$accion === 'eliminar') {
        \$id = trim((string)(\$_POST['id'] ?? ''));
        \$stmt = \$pdo->prepare('DELETE FROM {$tabla} WHERE id = ?');
        \$stmt->execute([\$id]);
        header('Location: {$entidad}_lista.php?ok=' . urlencode('Registro eliminado correctamente.'));
        exit;
    }

{$lecturaCampos}
    if (\$id === '') {
        throw new RuntimeException('El identificador (ID) es obligatorio.');
    }

    if (\$accion === 'crear') {
        \$stmt = \$pdo->prepare('INSERT INTO {$tabla} ({$colsInsertStr}) VALUES ({$placeholdersStr})');
        \$stmt->execute([{$valoresInsertStr}]);
    } elseif (\$accion === 'actualizar') {
        \$stmt = \$pdo->prepare('UPDATE {$tabla} SET {$setsUpdateStr} WHERE id = ?');
        \$stmt->execute([{$valoresUpdateStr}]);
    } else {
        throw new RuntimeException('Acción no reconocida.');
    }

{$guardadoNm}

    header('Location: {$entidad}_lista.php?ok=' . urlencode('Cambios guardados correctamente.'));
    exit;
} catch (Throwable \$e) {
    header('Location: {$entidad}_lista.php?error=' . urlencode('Error al guardar: ' . \$e->getMessage()));
    exit;
}
PHP;

    file_put_contents("$dirAdmin/{$entidad}_lista.php", $codigoLista);
    file_put_contents("$dirAdmin/{$entidad}_form.php", $codigoForm);
    file_put_contents("$dirAdmin/{$entidad}_guardar.php", $codigoGuardar);

    $archivosGenerados[] = "admin/{$entidad}_lista.php";
    $archivosGenerados[] = "admin/{$entidad}_form.php";
    $archivosGenerados[] = "admin/{$entidad}_guardar.php";
}

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
echo "OK: Pantallas CRUD generadas mediante T4:\n";
foreach ($archivosGenerados as $arch) {
    echo " - $arch\n";
}