CREATE TABLE IF NOT EXISTS bobinas_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token VARCHAR(128) NOT NULL UNIQUE,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_bobinas_sessions_token (token),
  INDEX idx_bobinas_sessions_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bobinas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(80) NOT NULL,
  calibre VARCHAR(80) NULL,
  metros_producidos DECIMAL(12,2) NOT NULL DEFAULT 0,
  production_line_id INT NULL,
  peso_inicial DECIMAL(12,2) NOT NULL,
  termoformadora_line_id INT NULL,
  fecha_uso DATE NULL,
  hora_uso TIME NULL,
  usada_en DATETIME NULL,
  operador VARCHAR(120) NULL,
  turno VARCHAR(40) NULL,
  estado ENUM('activa', 'agotada', 'cancelada') NOT NULL DEFAULT 'activa',
  creada_por INT UNSIGNED NULL,
  creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizada_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_bobinas_estado (estado),
  INDEX idx_bobinas_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bobina_movimientos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bobina_id INT UNSIGNED NOT NULL,
  tipo ENUM('produccion', 'uso') NOT NULL,
  peso DECIMAL(12,2) NOT NULL,
  peso_antes DECIMAL(12,2) NOT NULL,
  peso_despues DECIMAL(12,2) NOT NULL,
  area VARCHAR(120) NULL,
  operador VARCHAR(120) NULL,
  notas TEXT NULL,
  usuario_id INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_movimientos_bobina (bobina_id),
  CONSTRAINT fk_movimientos_bobina FOREIGN KEY (bobina_id) REFERENCES bobinas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS materia_prima_cargas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  raw_material_id INT NULL,
  raw_material_name VARCHAR(120) NULL,
  peso DECIMAL(12,2) NOT NULL,
  production_line_id INT NULL,
  turno VARCHAR(40) NULL,
  operador VARCHAR(120) NULL,
  creada_por INT UNSIGNED NULL,
  creada_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizada_en TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_materia_prima_material (raw_material_id),
  INDEX idx_materia_prima_linea (production_line_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
