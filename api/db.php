<?php

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require __DIR__ . '/config.php';
    date_default_timezone_set($config['timezone']);

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_name']);
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    migrate($pdo);

    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bobinas_sessions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token VARCHAR(128) NOT NULL UNIQUE,
            creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bobinas_sessions_token (token),
            INDEX idx_bobinas_sessions_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    ensure_column($pdo, 'bobinas', 'metros_producidos', 'DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER calibre');
    ensure_column($pdo, 'bobinas', 'production_line_id', 'INT NULL AFTER metros_producidos');
    ensure_column($pdo, 'bobinas', 'termoformadora_line_id', 'INT NULL AFTER peso_inicial');
    ensure_column($pdo, 'bobinas', 'fecha_uso', 'DATE NULL AFTER termoformadora_line_id');
    ensure_column($pdo, 'bobinas', 'hora_uso', 'TIME NULL AFTER fecha_uso');
    ensure_column($pdo, 'bobinas', 'usada_en', 'DATETIME NULL AFTER hora_uso');
    drop_index_if_exists($pdo, 'bobinas', 'codigo');
    drop_column_if_exists($pdo, 'bobinas', 'ancho');
    drop_column_if_exists($pdo, 'bobinas', 'material');
    drop_column_if_exists($pdo, 'bobinas', 'peso_actual');
    drop_column_if_exists($pdo, 'bobinas', 'notas');

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    ensure_column($pdo, 'materia_prima_cargas', 'raw_material_id', 'INT NULL AFTER id');
    ensure_column($pdo, 'materia_prima_cargas', 'raw_material_name', 'VARCHAR(120) NULL AFTER raw_material_id');
    drop_index_if_exists($pdo, 'materia_prima_cargas', 'idx_materia_prima_lote');
    drop_column_if_exists($pdo, 'materia_prima_cargas', 'lote');
}

function drop_index_if_exists(PDO $pdo, string $table, string $index): void
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND INDEX_NAME = ?
    ");
    $stmt->execute([$table, $index]);

    if ((int) $stmt->fetchColumn() > 0) {
        $pdo->exec("ALTER TABLE {$table} DROP INDEX {$index}");
    }
}

function drop_column_if_exists(PDO $pdo, string $table, string $column): void
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);

    if ((int) $stmt->fetchColumn() > 0) {
        $pdo->exec("ALTER TABLE {$table} DROP COLUMN {$column}");
    }
}

function ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);

    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE {$table} ADD {$column} {$definition}");
    }
}
