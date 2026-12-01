# Metamodelo del DSL MokaHome-Menú (Sección 6.1)

## Conceptos y atributos
- **Menu**: `menu` (texto), `moneda` (texto), contiene `categorias` (1..*) y `opciones` (0..*).
- **Categoria**: `id` (texto), `nombre` (texto), `orden` (entero), contiene `productos` (1..*).
- **Producto**: `id` (texto), `nombre` (texto), `descripcion` (texto), `precio` (decimal), `stock` (entero), `stockMinimo` (entero), `activo` (booleano), `claveSatProducto` (texto), `claveSatUnidad` (texto), ofrece `opciones` (lista de ids).
- **OpcionPersonalizacion**: `id` (texto), `nombre` (texto), `tipo` (`tamano | leche | extra`), `precioExtra` (decimal).

## Restricciones verificadas por `herramientas/validar_dsl.php`
1. Los `id` son únicos dentro de su tipo (`categoria`, `producto`, `opcion`).
2. `precio` y `precioExtra` son números mayores o iguales que 0.
3. `stock` y `stockMinimo` son enteros mayores o iguales que 0.
4. El `tipo` de cada opción es `tamano`, `leche` o `extra`.
5. Cada `id` referenciado en `producto.opciones` existe en `menu.opciones`.
6. `claveSatProducto` y `claveSatUnidad` no están vacías.
7. Cada categoría contiene al menos un producto.
8. El menú contiene al menos una categoría y las listas obligatorias están definidas.