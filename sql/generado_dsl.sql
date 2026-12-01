-- Archivo generado automáticamente por herramientas/generar_sql.php (T1 + T3)
-- Fuente: modelo/menu.json

CREATE TABLE configuracion (
    id INT PRIMARY KEY,
    nombre_negocio VARCHAR(100) NOT NULL,
    moneda CHAR(3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE categorias (
    id VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    orden INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE opciones_personalizacion (
    id VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    tipo ENUM('tamano', 'leche', 'extra') NOT NULL,
    precio_extra DECIMAL(10,2) NOT NULL CHECK (precio_extra >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE productos (
    id VARCHAR(50) PRIMARY KEY,
    categoria_id VARCHAR(50) NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255),
    precio DECIMAL(10,2) NOT NULL CHECK (precio >= 0),
    stock INT NOT NULL CHECK (stock >= 0),
    stock_minimo INT NOT NULL CHECK (stock_minimo >= 0),
    activo TINYINT(1) NOT NULL DEFAULT 1,
    clave_sat_producto VARCHAR(8) NOT NULL,
    clave_sat_unidad VARCHAR(3) NOT NULL,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE producto_opcion (
    producto_id VARCHAR(50) NOT NULL,
    opcion_id VARCHAR(50) NOT NULL,
    PRIMARY KEY (producto_id, opcion_id),
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
    FOREIGN KEY (opcion_id) REFERENCES opciones_personalizacion(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO configuracion VALUES
    (1, 'MokaHome', 'MXN');

INSERT INTO categorias VALUES
    ('bebidas-calientes', 'Bebidas calientes', 1),
    ('postres', 'Postres', 2);

INSERT INTO opciones_personalizacion VALUES
    ('tam-mediano', 'Mediano', 'tamano', 0.00),
    ('tam-grande', 'Grande', 'tamano', 10.00),
    ('leche-entera', 'Leche entera', 'leche', 0.00),
    ('leche-avena', 'Leche de avena', 'leche', 12.00),
    ('extra-shot', 'Shot extra de espresso', 'extra', 15.00);

INSERT INTO productos VALUES
    ('latte', 'bebidas-calientes', 'Latte', 'Espresso con leche vaporizada', 55.00, 40, 10, 1, '90101501', 'H87'),
    ('capuchino', 'bebidas-calientes', 'Capuchino', 'Espresso con leche y espuma', 50.00, 35, 10, 1, '90101501', 'H87'),
    ('pay-limon', 'postres', 'Pay de limón', 'Rebanada de pay de limón', 48.00, 12, 3, 1, '90101501', 'H87');

INSERT INTO producto_opcion VALUES
    ('latte', 'tam-mediano'),
    ('latte', 'tam-grande'),
    ('latte', 'leche-entera'),
    ('latte', 'leche-avena'),
    ('latte', 'extra-shot'),
    ('capuchino', 'tam-mediano'),
    ('capuchino', 'tam-grande'),
    ('capuchino', 'leche-entera'),
    ('capuchino', 'leche-avena'),
    ('capuchino', 'extra-shot');
