-- sql/dominio.sql
-- Tablas del modelo de dominio (sección 5.1) y datos iniciales de prueba.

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

-- =========================================================================
-- Datos de prueba iniciales
-- Contraseña para los 5 usuarios de prueba: Moka2026!
-- =========================================================================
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