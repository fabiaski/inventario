
-- =====================================================
-- CAJA MENOR VILLACARO
-- ESTRUCTURA INICIAL
-- =====================================================

-- 1. TABLA PRINCIPAL DE LA CAJA
CREATE TABLE IF NOT EXISTS caja_villacaro (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL DEFAULT 'Caja Villacaro',
    saldo_inicial DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    estado ENUM('activa', 'inactiva') NOT NULL DEFAULT 'activa',
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Crear la caja inicial con saldo cero
INSERT INTO caja_villacaro (id, nombre, saldo_inicial)
VALUES (1, 'Caja Villacaro', 0.00)
ON DUPLICATE KEY UPDATE id = id;


-- 2. TABLA DE CATEGORÍAS
CREATE TABLE IF NOT EXISTS categorias_caja_villacaro (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(255) DEFAULT NULL,
    estado ENUM('activa', 'inactiva') NOT NULL DEFAULT 'activa',
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Categorías iniciales
INSERT INTO categorias_caja_villacaro (nombre) VALUES
('Papelería'),
('Transporte'),
('Alimentación'),
('Materiales'),
('Servicios'),
('Mantenimiento'),
('Compras'),
('Otros');


-- 3. TABLA DE MOVIMIENTOS
CREATE TABLE IF NOT EXISTS movimientos_caja_villacaro (
    id INT AUTO_INCREMENT PRIMARY KEY,

    caja_id INT NOT NULL DEFAULT 1,

    tipo ENUM('ingreso', 'gasto') NOT NULL,

    valor DECIMAL(14,2) NOT NULL,

    categoria_id INT DEFAULT NULL,

    concepto VARCHAR(255) NOT NULL,

    destino VARCHAR(255) DEFAULT NULL,

    responsable VARCHAR(150) DEFAULT NULL,

    usuario_id INT NOT NULL,

    fecha_movimiento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    observaciones TEXT DEFAULT NULL,

    estado ENUM('activo', 'anulado') NOT NULL DEFAULT 'activo',

    usuario_actualizacion INT DEFAULT NULL,

    fecha_actualizacion DATETIME DEFAULT NULL,

    usuario_anulacion INT DEFAULT NULL,

    fecha_anulacion DATETIME DEFAULT NULL,

    motivo_anulacion TEXT DEFAULT NULL,

    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_tipo (tipo),
    INDEX idx_fecha (fecha_movimiento),
    INDEX idx_usuario (usuario_id),
    INDEX idx_estado (estado),
    INDEX idx_categoria (categoria_id),

    CONSTRAINT fk_mov_villacaro_caja
        FOREIGN KEY (caja_id)
        REFERENCES caja_villacaro(id),

    CONSTRAINT fk_mov_villacaro_categoria
        FOREIGN KEY (categoria_id)
        REFERENCES categorias_caja_villacaro(id),

    CONSTRAINT chk_valor_villacaro
        CHECK (valor > 0)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- 4. TABLA DE SOPORTES
CREATE TABLE IF NOT EXISTS soportes_caja_villacaro (
    id INT AUTO_INCREMENT PRIMARY KEY,

    movimiento_id INT NOT NULL,

    nombre_archivo VARCHAR(255) NOT NULL,

    nombre_original VARCHAR(255) NOT NULL,

    ruta_archivo VARCHAR(500) NOT NULL,

    tipo_archivo VARCHAR(100) DEFAULT NULL,

    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    usuario_id INT NOT NULL,

    CONSTRAINT fk_soporte_mov_villacaro
        FOREIGN KEY (movimiento_id)
        REFERENCES movimientos_caja_villacaro(id),

    INDEX idx_soporte_movimiento (movimiento_id)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- 5. HISTORIAL DE CAMBIOS
CREATE TABLE IF NOT EXISTS historial_caja_villacaro (
    id INT AUTO_INCREMENT PRIMARY KEY,

    movimiento_id INT NOT NULL,

    usuario_id INT NOT NULL,

    accion ENUM('edicion', 'anulacion') NOT NULL,

    datos_anteriores JSON DEFAULT NULL,

    datos_nuevos JSON DEFAULT NULL,

    motivo TEXT DEFAULT NULL,

    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_historial_mov_villacaro
        FOREIGN KEY (movimiento_id)
        REFERENCES movimientos_caja_villacaro(id),

    INDEX idx_historial_movimiento (movimiento_id),
    INDEX idx_historial_usuario (usuario_id)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;




INSERT INTO permisos (modulo, accion, descripcion)
VALUES
('caja_villacaro', 'ver', 'Ver Caja Villacaro'),
('caja_villacaro', 'agregar', 'Registrar ingresos y gastos en Caja Villacaro'),
('caja_villacaro', 'editar', 'Editar movimientos de Caja Villacaro');

INSERT INTO permisos (modulo, accion, descripcion)
SELECT 'caja_villacaro', 'ver', 'Ver Caja Villacaro'
WHERE NOT EXISTS (
    SELECT 1 FROM permisos
    WHERE modulo = 'caja_villacaro' AND accion = 'ver'
);

INSERT INTO permisos (modulo, accion, descripcion)
SELECT 'caja_villacaro', 'agregar', 'Registrar ingresos y gastos en Caja Villacaro'
WHERE NOT EXISTS (
    SELECT 1 FROM permisos
    WHERE modulo = 'caja_villacaro' AND accion = 'agregar'
);

INSERT INTO permisos (modulo, accion, descripcion)
SELECT 'caja_villacaro', 'editar', 'Editar movimientos de Caja Villacaro'
WHERE NOT EXISTS (
    SELECT 1 FROM permisos
    WHERE modulo = 'caja_villacaro' AND accion = 'editar'
);