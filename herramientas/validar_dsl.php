<?php
// herramientas/validar_dsl.php
// Valida modelo/menu.json contra las 8 restricciones del metamodelo (sección 6.1).

/**
 * Carga y valida el modelo DSL. Devuelve ['valido' => bool, 'errores' => array, 'modelo' => ?array].
 */
function validarModeloDsl(string $rutaJson): array
{
    $errores = [];

    if (!file_exists($rutaJson)) {
        return ['valido' => false, 'errores' => ["No se encontró el archivo DSL en $rutaJson"], 'modelo' => null];
    }

    $contenido = file_get_contents($rutaJson);
    $modelo = json_decode($contenido, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($modelo)) {
        return ['valido' => false, 'errores' => ['JSON inválido: ' . json_last_error_msg()], 'modelo' => null];
    }

    // Restricción 8: estructura base del menú
    if (empty($modelo['menu']) || !is_string($modelo['menu'])) {
        $errores[] = 'El atributo "menu" es obligatorio y debe ser texto.';
    }
    if (empty($modelo['moneda']) || !is_string($modelo['moneda']) || strlen($modelo['moneda']) !== 3) {
        $errores[] = 'El atributo "moneda" es obligatorio y debe tener 3 caracteres (ej. MXN).';
    }
    if (!isset($modelo['opciones']) || !is_array($modelo['opciones'])) {
        $errores[] = 'El menú debe contener la lista "opciones".';
        $modelo['opciones'] = [];
    }
    if (empty($modelo['categorias']) || !is_array($modelo['categorias'])) {
        $errores[] = 'El menú debe contener al menos una categoría en "categorias".';
        $modelo['categorias'] = [];
    }

    // Validar opciones de personalización
    $idsOpciones = [];
    $tiposPermitidos = ['tamano', 'leche', 'extra'];

    foreach ($modelo['opciones'] as $idx => $op) {
        $idOp = $op['id'] ?? '';
        if ($idOp === '' || !is_string($idOp)) {
            $errores[] = "Opción en índice $idx sin 'id' válido.";
            continue;
        }
        if (isset($idsOpciones[$idOp])) {
            $errores[] = "ID de opción duplicado: '$idOp'.";
        }
        $idsOpciones[$idOp] = true;

        if (empty($op['nombre']) || !is_string($op['nombre'])) {
            $errores[] = "La opción '$idOp' debe tener 'nombre'.";
        }
        $tipo = $op['tipo'] ?? '';
        if (!in_array($tipo, $tiposPermitidos, true)) {
            $errores[] = "La opción '$idOp' tiene tipo inválido ('$tipo'). Permitidos: tamano, leche, extra.";
        }
        if (!isset($op['precioExtra']) || !is_numeric($op['precioExtra']) || (float)$op['precioExtra'] < 0) {
            $errores[] = "La opción '$idOp' debe tener 'precioExtra' >= 0.";
        }
    }

    // Validar categorías y productos
    $idsCategorias = [];
    $idsProductos = [];

    foreach ($modelo['categorias'] as $cIdx => $cat) {
        $idCat = $cat['id'] ?? '';
        if ($idCat === '' || !is_string($idCat)) {
            $errores[] = "Categoría en índice $cIdx sin 'id' válido.";
            continue;
        }
        if (isset($idsCategorias[$idCat])) {
            $errores[] = "ID de categoría duplicado: '$idCat'.";
        }
        $idsCategorias[$idCat] = true;

        if (empty($cat['nombre']) || !is_string($cat['nombre'])) {
            $errores[] = "La categoría '$idCat' debe tener 'nombre'.";
        }
        if (!isset($cat['orden']) || !is_int($cat['orden'])) {
            $errores[] = "La categoría '$idCat' debe tener 'orden' entero.";
        }

        // Restricción 7: cada categoría contiene al menos un producto
        if (empty($cat['productos']) || !is_array($cat['productos'])) {
            $errores[] = "La categoría '$idCat' debe contener al menos un producto.";
            continue;
        }

        foreach ($cat['productos'] as $pIdx => $prod) {
            $idProd = $prod['id'] ?? '';
            if ($idProd === '' || !is_string($idProd)) {
                $errores[] = "Producto en categoría '$idCat' índice $pIdx sin 'id' válido.";
                continue;
            }
            if (isset($idsProductos[$idProd])) {
                $errores[] = "ID de producto duplicado: '$idProd'.";
            }
            $idsProductos[$idProd] = true;

            if (empty($prod['nombre']) || !is_string($prod['nombre'])) {
                $errores[] = "El producto '$idProd' debe tener 'nombre'.";
            }
            if (!isset($prod['precio']) || !is_numeric($prod['precio']) || (float)$prod['precio'] < 0) {
                $errores[] = "El producto '$idProd' debe tener 'precio' >= 0.";
            }
            if (!isset($prod['stock']) || !is_int($prod['stock']) || $prod['stock'] < 0) {
                $errores[] = "El producto '$idProd' debe tener 'stock' entero >= 0.";
            }
            if (!isset($prod['stockMinimo']) || !is_int($prod['stockMinimo']) || $prod['stockMinimo'] < 0) {
                $errores[] = "El producto '$idProd' debe tener 'stockMinimo' entero >= 0.";
            }
            if (!isset($prod['activo']) || !is_bool($prod['activo'])) {
                $errores[] = "El producto '$idProd' debe tener 'activo' booleano.";
            }
            if (empty($prod['claveSatProducto']) || !is_string($prod['claveSatProducto'])) {
                $errores[] = "El producto '$idProd' debe tener 'claveSatProducto' no vacía.";
            }
            if (empty($prod['claveSatUnidad']) || !is_string($prod['claveSatUnidad'])) {
                $errores[] = "El producto '$idProd' debe tener 'claveSatUnidad' no vacía.";
            }

            $opcionesProd = $prod['opciones'] ?? [];
            if (!is_array($opcionesProd)) {
                $errores[] = "El atributo 'opciones' del producto '$idProd' debe ser una lista.";
            } else {
                foreach ($opcionesProd as $opRef) {
                    if (!isset($idsOpciones[$opRef])) {
                        $errores[] = "El producto '$idProd' referencia la opción inexistente '$opRef'.";
                    }
                }
            }
        }
    }

    return [
        'valido'  => count($errores) === 0,
        'errores' => $errores,
        'modelo'  => $modelo,
    ];
}

// Ejecución directa por CLI o navegador
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    $ruta = __DIR__ . '/../modelo/menu.json';
    $resultado = validarModeloDsl($ruta);

    if (PHP_SAPI !== 'cli') {
        header('Content-Type: text/plain; charset=utf-8');
    }

    if ($resultado['valido']) {
        echo "OK: El DSL modelo/menu.json cumple todas las restricciones del metamodelo.\n";
        exit(0);
    } else {
        echo "ERRORES DE VALIDACIÓN DEL METAMODELO:\n";
        foreach ($resultado['errores'] as $err) {
            echo " - $err\n";
        }
        exit(1);
    }
}