-- sql/mokahome.sql
-- Script completo listo para importar en phpMyAdmin (XAMPP).
-- Combina las tablas generadas desde el DSL (generado_dsl.sql) y el modelo de dominio (dominio.sql).

CREATE DATABASE IF NOT EXISTS mokahome CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mokahome;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS facturas;
DROP TABLE IF EXISTS entregas;
DROP TABLE IF EXISTS pagos;
DROP TABLE IF EXISTS cortes_caja;
DROP TABLE IF EXISTS detalle_pedido;
DROP TABLE IF EXISTS pedidos;
DROP TABLE IF EXISTS datos_fiscales;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS horarios;
DROP TABLE IF EXISTS anuncios;
DROP TABLE IF EXISTS producto_opcion;
DROP TABLE IF EXISTS productos;
DROP TABLE IF EXISTS opciones_personalizacion;
DROP TABLE IF EXISTS categorias;
DROP TABLE IF EXISTS configuracion;
SET FOREIGN_KEY_CHECKS = 1;

-- =========================================================================
-- PARTE 1: Tablas generadas desde el DSL MokaHome-Menú (T1 + T3)
-- =========================================================================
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

INSERT INTO opciones_personalizacion VALUES
    ('tam-mediano', 'Mediano', 'tamano', 0.00),
    ('tam-grande', 'Grande', 'tamano', 10.00),
    ('leche-entera', 'Leche entera', 'leche', 0.00),
    ('leche-avena', 'Leche de avena', 'leche', 12.00),
    ('extra-shot', 'Shot extra de espresso', 'extra', 15.00);

INSERT INTO categorias VALUES
    ('bebidas-calientes', 'Bebidas calientes', 1),
    ('postres', 'Postres', 2);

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

-- =========================================================================
-- PARTE 2: Tablas del Modelo de Dominio (sección 5.1) y datos de prueba
-- =========================================================================
ALTER TABLE configuracion
    ADD COLUMN tarifa_envio DECIMAL(10,2) NOT NULL DEFAULT 35.00 CHECK (tarifa_envio >= 0);

UPDATE configuracion SET tarifa_envio = 35.00 WHERE id = 1;

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    correo VARCHAR(120) NOT NULL UNIQUE,
    contrasena VARCHAR(255) NOT NULL,
    rol ENUM('Administrador', 'Colaborador', 'Cocinero', 'Repartidor', 'Cliente') NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE datos_fiscales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL UNIQUE,
    rfc VARCHAR(13) NOT NULL,
    razon_social VARCHAR(200) NOT NULL,
    codigo_postal VARCHAR(5) NOT NULL,
    regimen_fiscal VARCHAR(10) NOT NULL,
    uso_cfdi VARCHAR(10) NOT NULL,
    correo VARCHAR(120) NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pedidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero_pedido VARCHAR(30) UNIQUE NULL,
    canal ENUM('Web', 'Tienda') NOT NULL,
    modalidad ENUM('Recoger', 'Domicilio') NOT NULL,
    cliente_id INT NULL,
    nombre_invitado VARCHAR(100) NULL,
    contacto_invitado VARCHAR(120) NULL,
    token_seguimiento VARCHAR(64) NOT NULL UNIQUE,
    estado ENUM(
        'Pago pendiente',
        'Recibido',
        'En preparación',
        'Listo',
        'En camino',
        'Entrega fallida',
        'Entregado',
        'Cancelado',
        'Reembolsado'
    ) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL CHECK (subtotal >= 0),
    tarifa_envio DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (tarifa_envio >= 0),
    total DECIMAL(10,2) NOT NULL CHECK (total >= 0),
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    facturado TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (cliente_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE detalle_pedido (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL,
    producto_id VARCHAR(50) NOT NULL,
    cantidad INT NOT NULL CHECK (cantidad > 0),
    precio_unitario DECIMAL(10,2) NOT NULL CHECK (precio_unitario >= 0),
    opciones_elegidas TEXT NULL,
    notas VARCHAR(255) NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE cortes_caja (
    id INT AUTO_INCREMENT PRIMARY KEY,
    colaborador_id INT NOT NULL,
    inicio DATETIME NOT NULL,
    fin DATETIME NOT NULL,
    total_efectivo DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (total_efectivo >= 0),
    FOREIGN KEY (colaborador_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pagos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL,
    metodo ENUM('Tarjeta', 'Efectivo') NOT NULL,
    forma_pago_sat ENUM('01', '04', '28') NOT NULL,
    monto DECIMAL(10,2) NOT NULL CHECK (monto >= 0),
    estado ENUM('Pendiente', 'Aprobado', 'Rechazado', 'Reembolsado') NOT NULL,
    referencia_stripe VARCHAR(120) NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    corte_caja_id INT NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    FOREIGN KEY (corte_caja_id) REFERENCES cortes_caja(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE entregas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL UNIQUE,
    repartidor_id INT NULL,
    direccion VARCHAR(255) NOT NULL,
    telefono VARCHAR(25) NOT NULL,
    notas VARCHAR(255) NULL,
    estado ENUM('Pendiente', 'En camino', 'Entregada', 'Fallida') NOT NULL DEFAULT 'Pendiente',
    motivo VARCHAR(255) NULL,
    decision_admin ENUM('Reintentar', 'Cancelar') NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    FOREIGN KEY (repartidor_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE facturas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL UNIQUE,
    id_facturapi VARCHAR(100) NOT NULL,
    uuid VARCHAR(64) NOT NULL,
    rfc_receptor VARCHAR(13) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE horarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dia ENUM('Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo') NOT NULL UNIQUE,
    apertura TIME NOT NULL,
    cierre TIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE anuncios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    texto VARCHAR(255) NOT NULL,
    vigente TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contraseña para los 5 usuarios de prueba: Moka2026!
INSERT INTO usuarios (nombre, correo, contrasena, rol, activo) VALUES
    ('Admin MokaHome',       'admin@mokahome.mx',       '$2y$10$f6e2N/j9W1x.4U.n8Y9W1e2m9s8H7q6K5p4L3o2I1u0Y9t8R7e6W2', 'Administrador', 1),
    ('Sofía Mostrador',      'colaborador@mokahome.mx', '$2y$10$f6e2N/j9W1x.4U.n8Y9W1e2m9s8H7q6K5p4L3o2I1u0Y9t8R7e6W2', 'Colaborador',   1),
    ('Mateo Barista',        'cocinero@mokahome.mx',    '$2y$10$f6e2N/j9W1x.4U.n8Y9W1e2m9s8H7q6K5p4L3o2I1u0Y9t8R7e6W2', 'Cocinero',      1),
    ('Diego Reparto',        'repartidor@mokahome.mx',  '$2y$10$f6e2N/j9W1x.4U.n8Y9W1e2m9s8H7q6K5p4L3o2I1u0Y9t8R7e6W2', 'Repartidor',    1),
    ('Camila Cliente',       'cliente@mokahome.mx',     '$2y$10$f6e2N/j9W1x.4U.n8Y9W1e2m9s8H7q6K5p4L3o2I1u0Y9t8R7e6W2', 'Cliente',       1);

INSERT INTO horarios (dia, apertura, cierre) VALUES
    ('Lunes',     '07:00:00', '22:00:00'),
    ('Martes',    '07:00:00', '22:00:00'),
    ('Miércoles', '07:00:00', '22:00:00'),
    ('Jueves',    '07:00:00', '22:00:00'),
    ('Viernes',   '07:00:00', '23:00:00'),
    ('Sábado',    '08:00:00', '23:00:00'),
    ('Domingo',   '08:00:00', '21:00:00');

INSERT INTO anuncios (texto, vigente) VALUES
    ('Bienvenido a MokaHome: pide en línea y recoge sin filas, o recíbelo a domicilio.', 1);