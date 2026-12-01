-- Datos iniciales de demostración para SpacellFix MCP (compatible con MySQL 8+ y SQLite)
-- Alternativa rápida recomendada en Laravel: ejecutar `php artisan migrate --seed`

CREATE TABLE IF NOT EXISTS modelos_dispositivos (
    id INTEGER PRIMARY KEY AUTO_INCREMENT,
    tipo VARCHAR(30) DEFAULT 'CELULAR',
    marca VARCHAR(60) NOT NULL,
    modelo VARCHAR(100) NOT NULL,
    codigo_modelo VARCHAR(60) NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY modelos_marca_modelo_unique (marca, modelo)
);

CREATE TABLE IF NOT EXISTS servicios (
    id INTEGER PRIMARY KEY AUTO_INCREMENT,
    clave VARCHAR(80) NOT NULL UNIQUE,
    nombre VARCHAR(140) NOT NULL,
    descripcion TEXT NULL,
    requiere_diagnostico_fisico TINYINT(1) DEFAULT 0,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);

INSERT INTO modelos_dispositivos (tipo, marca, modelo, codigo_modelo, activo) VALUES
('CELULAR', 'Apple', 'iPhone 12', 'A2403', 1),
('CELULAR', 'Apple', 'iPhone 13', 'A2633', 1),
('CELULAR', 'Samsung', 'Galaxy A54 5G', 'SM-A546E', 1),
('CELULAR', 'Xiaomi', 'Redmi Note 13', '23129RAA4G', 1);

INSERT INTO servicios (clave, nombre, descripcion, activo) VALUES
('cambio-pantalla', 'Cambio de pantalla', 'Reemplazo de módulo display/táctil.', 1),
('cambio-bateria', 'Cambio de batería', 'Instalación de batería nueva con calibración.', 1),
('centro-carga', 'Cambio de placa / flex de carga (subplaca completa)', 'Reemplazo completo de subplaca o flex de carga.', 1),
('cambio-pin-carga', 'Cambio de pin de carga (microsoldadura)', 'Reemplazo únicamente del conector de carga mediante microsoldadura.', 1),
('tapa-trasera', 'Cambio de tapa / cristal trasero', 'Sustitución de tapa trasera o cristal.', 1);

-- Nota: Las tablas completas (`catalogo_precios`, `clientes`, `ordenes_servicio`, `cotizaciones`,
-- `cotizacion_detalles`, `bot_configuraciones`) y las órdenes de prueba (`SF-2UD5`, `SF-7K2M`)
-- se crean y poblan automáticamente ejecutando: php artisan migrate --seed
