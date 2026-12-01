<?php
// herramientas/generar_sql.php
// Transformaciones T1 (M2M: DSL -> Modelo Relacional, reglas R1-R6) y T3 (M2T: Modelo Relacional -> SQL).

require_once __DIR__ . '/validar_dsl.php';

function escaparSql(string $texto): string
{
    return "'" . str_replace(["\\", "'"], ["\\\\", "''"], $texto) . "'";
}

$rutaJson = __DIR__ . '/../modelo/menu.json';
$validacion = validarModeloDsl($rutaJson);

if (!$validacion['valido']) {
    if (PHP_SAPI !== 'cli') {
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo "No se puede generar SQL porque el DSL tiene errores:\n";
    foreach ($validacion['errores'] as $err) {
        echo " - $err\n";
    }
    exit(1);
}

$modelo = $validacion['modelo'];

// =========================================================================
// T1 (M2M): Transformación del DSL al Modelo Relacional (Reglas R1 a R6)
// =========================================================================
$modeloRelacional = [
    'tablas' => [
        // R1: menu y moneda -> configuracion
        'configuracion' => [
            'columnas' => [
                'id INT PRIMARY KEY',
                'nombre_negocio VARCHAR(100) NOT NULL',
                'moneda CHAR(3) NOT NULL',
            ],
            'filas' => [
                [1, escaparSql($modelo['menu']), escaparSql($modelo['moneda'])],
            ],
        ],
        // R2: categoria -> categorias
        'categorias' => [
            'columnas' => [
                'id VARCHAR(50) PRIMARY KEY',
                'nombre VARCHAR(100) NOT NULL',
                'orden INT NOT NULL',
            ],
            'filas' => [],
        ],
        // R4: opcion del menú -> opciones_personalizacion
        'opciones_personalizacion' => [
            'columnas' => [
                'id VARCHAR(50) PRIMARY KEY',
                'nombre VARCHAR(100) NOT NULL',
                "tipo ENUM('tamano', 'leche', 'extra') NOT NULL",
                'precio_extra DECIMAL(10,2) NOT NULL CHECK (precio_extra >= 0)',
            ],
            'filas' => [],
        ],
        // R3: producto -> productos con FK categoria_id
        'productos' => [
            'columnas' => [
                'id VARCHAR(50) PRIMARY KEY',
                'categoria_id VARCHAR(50) NOT NULL',
                'nombre VARCHAR(100) NOT NULL',
                'descripcion VARCHAR(255)',
                'precio DECIMAL(10,2) NOT NULL CHECK (precio >= 0)',
                'stock INT NOT NULL CHECK (stock >= 0)',
                'stock_minimo INT NOT NULL CHECK (stock_minimo >= 0)',
                'activo TINYINT(1) NOT NULL DEFAULT 1',
                'clave_sat_producto VARCHAR(8) NOT NULL',
                'clave_sat_unidad VARCHAR(3) NOT NULL',
                'FOREIGN KEY (categoria_id) REFERENCES categorias(id)',
            ],
            'filas' => [],
        ],
        // R5: relación ofrece (N:M) -> tabla puente producto_opcion
        'producto_opcion' => [
            'columnas' => [
                'producto_id VARCHAR(50) NOT NULL',
                'opcion_id VARCHAR(50) NOT NULL',
                'PRIMARY KEY (producto_id, opcion_id)',
                'FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE',
                'FOREIGN KEY (opcion_id) REFERENCES opciones_personalizacion(id) ON DELETE CASCADE',
            ],
            'filas' => [],
        ],
    ],
];

foreach ($modelo['opciones'] as $op) {
    $modeloRelacional['tablas']['opciones_personalizacion']['filas'][] = [
        escaparSql($op['id']),
        escaparSql($op['nombre']),
        escaparSql($op['tipo']),
        number_format((float)$op['precioExtra'], 2, '.', ''),
    ];
}

foreach ($modelo['categorias'] as $cat) {
    $modeloRelacional['tablas']['categorias']['filas'][] = [
        escaparSql($cat['id']),
        escaparSql($cat['nombre']),
        (int)$cat['orden'],
    ];

    foreach ($cat['productos'] as $prod) {
        $modeloRelacional['tablas']['productos']['filas'][] = [
            escaparSql($prod['id']),
            escaparSql($cat['id']),
            escaparSql($prod['nombre']),
            escaparSql($prod['descripcion'] ?? ''),
            number_format((float)$prod['precio'], 2, '.', ''),
            (int)$prod['stock'],
            (int)$prod['stockMinimo'],
            $prod['activo'] ? 1 : 0,
            escaparSql($prod['claveSatProducto']),
            escaparSql($prod['claveSatUnidad']),
        ];

        foreach ($prod['opciones'] ?? [] as $opId) {
            $modeloRelacional['tablas']['producto_opcion']['filas'][] = [
                escaparSql($prod['id']),
                escaparSql($opId),
            ];
        }
    }
}

// =========================================================================
// T3 (M2T): Transformación del Modelo Relacional a Script SQL
// =========================================================================
$sql = [];
$sql[] = '-- Archivo generado automáticamente por herramientas/generar_sql.php (T1 + T3)';
$sql[] = '-- Fuente: modelo/menu.json';
$sql[] = '';

// 1. CREATE TABLE en orden de dependencias
foreach ($modeloRelacional['tablas'] as $nombreTabla => $def) {
    $sql[] = "CREATE TABLE $nombreTabla (";
    $sql[] = "    " . implode(",\n    ", $def['columnas']);
    $sql[] = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $sql[] = '';
}

// 2. INSERT en orden de dependencias
foreach ($modeloRelacional['tablas'] as $nombreTabla => $def) {
    if (empty($def['filas'])) {
        continue;
    }
    $valores = [];
    foreach ($def['filas'] as $fila) {
        $valores[] = '(' . implode(', ', $fila) . ')';
    }
    $sql[] = "INSERT INTO $nombreTabla VALUES\n    " . implode(",\n    ", $valores) . ';';
    $sql[] = '';
}

$contenidoSql = implode("\n", $sql);
$rutaSalida = __DIR__ . '/../sql/generado_dsl.sql';
file_put_contents($rutaSalida, $contenidoSql);

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
echo "OK: Script SQL generado correctamente en sql/generado_dsl.sql\n";