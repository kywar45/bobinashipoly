<?php

require __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Session-Token');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

try {
    $action = $_GET['action'] ?? 'dashboard';

    if ($action === 'login') {
        login();
        exit;
    }

    $user = require_user();

    match ($action) {
        'dashboard' => dashboard(),
        'bobinas.buscar' => search_rolls(),
        'bobinas.crear' => create_roll($user),
        'bobinas.actualizar' => update_roll($user),
        'bobinas.actualizar_termoformadora' => update_roll_thermoforming_line(),
        'bobinas.usar' => use_roll($user),
        'materia_prima.crear' => create_raw_material_load($user),
        'materia_prima.actualizar' => update_raw_material_load($user),
        default => fail('Accion no encontrada', 404),
    };
} catch (Throwable $error) {
    fail($error->getMessage(), 500);
}

function input(): array
{
    $raw = file_get_contents('php://input') ?: '{}';
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function ok(array $payload = []): void
{
    echo json_encode(['ok' => true] + $payload, JSON_UNESCAPED_UNICODE);
}

function fail(string $message, int $status = 400): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function login(): void
{
    $data = input();
    $password = (string) ($data['password'] ?? '');

    if ($password === '') {
        fail('Captura la contrasena');
    }

    $stmt = db()->query("
        SELECT id, name, lastname, email, password
        FROM users
        WHERE role_id = 6
          AND COALESCE(status, 1) = 1
          AND deleted_at IS NULL
    ");
    $user = null;

    foreach ($stmt->fetchAll() as $candidate) {
        $storedPassword = (string) $candidate['password'];
        if (password_verify($password, $storedPassword) || hash_equals($storedPassword, $password)) {
            $user = $candidate;
            break;
        }
    }

    if (!$user) {
        fail('Contrasena incorrecta o rol no autorizado', 401);
    }

    $token = bin2hex(random_bytes(32));
    $insert = db()->prepare('INSERT INTO bobinas_sessions (user_id, token) VALUES (?, ?)');
    $insert->execute([$user['id'], $token]);

    ok([
        'token' => $token,
        'user' => [
            'id' => (int) $user['id'],
            'usuario' => $user['email'],
            'nombre' => trim($user['name'] . ' ' . $user['lastname']),
        ],
    ]);
}

function require_user(): array
{
    $token = $_SERVER['HTTP_X_SESSION_TOKEN'] ?? '';
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if ($token === '' && preg_match('/Bearer\s+(.+)/', $header, $matches)) {
        $token = $matches[1];
    }

    if ($token === '') {
        fail('Sesion requerida', 401);
    }

    $stmt = db()->prepare("
        SELECT users.id, users.email AS usuario, CONCAT(users.name, ' ', users.lastname) AS nombre
        FROM bobinas_sessions
        INNER JOIN users ON users.id = bobinas_sessions.user_id
        WHERE bobinas_sessions.token = ?
          AND users.role_id = 6
          AND COALESCE(users.status, 1) = 1
          AND users.deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $user = $stmt->fetch();

    if (!$user) {
        fail('Sesion vencida, vuelve a entrar', 401);
    }

    return $user;
}

function dashboard(): void
{
    $stats = db()->query("
        SELECT
            COUNT(CASE WHEN estado = 'activa' THEN 1 END) AS activas,
            COALESCE(SUM(CASE WHEN estado = 'activa' THEN peso_inicial ELSE 0 END), 0) AS kg_disponibles
        FROM bobinas
    ")->fetch();

    $rolls = db()->query('
        SELECT bobinas.id, bobinas.codigo, bobinas.calibre,
               bobinas.metros_producidos,
               bobinas.production_line_id, extrusoras.name AS production_line_name,
               bobinas.termoformadora_line_id, termoformadoras.name AS termoformadora_line_name,
               bobinas.fecha_uso, bobinas.hora_uso, bobinas.usada_en,
               bobinas.peso_inicial, bobinas.operador, bobinas.turno,
               bobinas.estado, bobinas.creada_en
        FROM bobinas
        LEFT JOIN production_lines extrusoras ON extrusoras.id = bobinas.production_line_id
        LEFT JOIN production_lines termoformadoras ON termoformadoras.id = bobinas.termoformadora_line_id
        ORDER BY bobinas.id DESC
        LIMIT 30
    ')->fetchAll();

    $rawMaterialLoads = db()->query('
        SELECT materia_prima_cargas.id, materia_prima_cargas.raw_material_id,
               materia_prima_cargas.raw_material_name, materia_prima_cargas.peso,
               materia_prima_cargas.production_line_id, production_lines.name AS production_line_name,
               materia_prima_cargas.turno, materia_prima_cargas.operador,
               materia_prima_cargas.creada_en
        FROM materia_prima_cargas
        LEFT JOIN production_lines ON production_lines.id = materia_prima_cargas.production_line_id
        ORDER BY materia_prima_cargas.id DESC
        LIMIT 30
    ')->fetchAll();

    ok([
        'stats' => [
            'activas' => (int) $stats['activas'],
            'kg_disponibles' => (float) $stats['kg_disponibles'],
        ],
        'bobinas' => normalize_rolls($rolls),
        'raw_material_loads' => normalize_raw_material_loads($rawMaterialLoads),
        'production_lines' => production_lines(),
        'thermoforming_lines' => thermoforming_lines(),
        'raw_materials' => raw_materials(),
    ]);
}

function normalize_raw_material_loads(array $loads): array
{
    return array_map(static function (array $load): array {
        $load['id'] = (int) $load['id'];
        $load['raw_material_id'] = isset($load['raw_material_id']) ? (int) $load['raw_material_id'] : null;
        $load['production_line_id'] = isset($load['production_line_id']) ? (int) $load['production_line_id'] : null;
        $load['peso'] = (float) $load['peso'];
        return $load;
    }, $loads);
}

function search_rolls(): void
{
    $q = '%' . trim($_GET['q'] ?? '') . '%';
    $stmt = db()->prepare("
        SELECT bobinas.id, bobinas.codigo, bobinas.calibre,
               bobinas.metros_producidos,
               bobinas.production_line_id, extrusoras.name AS production_line_name,
               bobinas.termoformadora_line_id, termoformadoras.name AS termoformadora_line_name,
               bobinas.fecha_uso, bobinas.hora_uso, bobinas.usada_en,
               bobinas.peso_inicial, bobinas.operador, bobinas.turno,
               bobinas.estado, bobinas.creada_en
        FROM bobinas
        LEFT JOIN production_lines extrusoras ON extrusoras.id = bobinas.production_line_id
        LEFT JOIN production_lines termoformadoras ON termoformadoras.id = bobinas.termoformadora_line_id
        WHERE bobinas.estado = 'activa'
          AND bobinas.codigo LIKE ?
        ORDER BY bobinas.id DESC
        LIMIT 40
    ");
    $stmt->execute([$q]);

    ok(['bobinas' => normalize_rolls($stmt->fetchAll())]);
}

function create_roll(array $user): void
{
    $data = input();
    $pdo = db();
    $payload = roll_payload($data);
    ensure_support_available($pdo, $payload['codigo']);

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('
            INSERT INTO bobinas (codigo, calibre, metros_producidos, production_line_id, peso_inicial, operador, turno, creada_por)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $payload['codigo'],
            (string) $payload['calibre'],
            $payload['metros'],
            $payload['production_line_id'],
            $payload['peso'],
            $user['nombre'],
            $payload['turno'],
            $user['id'],
        ]);

        $rollId = (int) $pdo->lastInsertId();
        insert_movement($rollId, 'produccion', $payload['peso'], 0, $payload['peso'], null, $data, $user);
        $pdo->commit();

        ok(['id' => $rollId]);
    } catch (PDOException $error) {
        $pdo->rollBack();
        throw $error;
    }
}

function update_roll(array $user): void
{
    $data = input();
    $id = (int) ($data['id'] ?? 0);

    if ($id <= 0) {
        fail('Bobina no valida');
    }

    $pdo = db();
    $payload = roll_payload($data);
    ensure_support_available($pdo, $payload['codigo'], $id);

    $stmt = $pdo->prepare("
        SELECT id, estado
        FROM bobinas
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);

    $roll = $stmt->fetch();

    if (!$roll) {
        fail('Bobina no encontrada', 404);
    }

    if ($roll['estado'] !== 'activa') {
        fail('Solo puedes editar completa una bobina disponible');
    }

    $update = $pdo->prepare('
        UPDATE bobinas
        SET codigo = ?,
            calibre = ?,
            metros_producidos = ?,
            production_line_id = ?,
            peso_inicial = ?,
            operador = ?,
            turno = ?
        WHERE id = ?
    ');
    $update->execute([
        $payload['codigo'],
        (string) $payload['calibre'],
        $payload['metros'],
        $payload['production_line_id'],
        $payload['peso'],
        $user['nombre'],
        $payload['turno'],
        $id,
    ]);

    ok(['id' => $id]);
}

function update_roll_thermoforming_line(): void
{
    $data = input();
    $id = (int) ($data['id'] ?? 0);
    $thermoformingLineId = (int) ($data['termoformadora_line_id'] ?? 0);

    if ($id <= 0) {
        fail('Bobina no valida');
    }

    if ($thermoformingLineId <= 0 || !thermoforming_line_exists($thermoformingLineId)) {
        fail('Selecciona una termoformadora');
    }

    $stmt = db()->prepare("
        SELECT id, estado
        FROM bobinas
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $roll = $stmt->fetch();

    if (!$roll) {
        fail('Bobina no encontrada', 404);
    }

    if ($roll['estado'] === 'activa') {
        fail('Esta bobina aun esta disponible; usa editar bobina');
    }

    $update = db()->prepare('
        UPDATE bobinas
        SET termoformadora_line_id = ?
        WHERE id = ?
    ');
    $update->execute([$thermoformingLineId, $id]);

    ok(['id' => $id]);
}

function roll_payload(array $data): array
{
    $codigo = trim((string) ($data['num_soporte'] ?? ''));
    $calibre = (float) ($data['calibre_laminado'] ?? 0);
    $metros = (float) ($data['metros_producidos'] ?? 0);
    $peso = (float) ($data['peso'] ?? 0);
    $turno = trim((string) ($data['turno'] ?? ''));
    $productionLineId = (int) ($data['production_line_id'] ?? 0);

    if ($codigo === '') {
        fail('Captura el num de soporte');
    }

    if ($calibre <= 0) {
        fail('El calibre de laminado debe ser mayor a cero');
    }

    if ($metros <= 0) {
        fail('Los metros producidos deben ser mayores a cero');
    }

    if ($peso <= 0) {
        fail('El peso debe ser mayor a cero');
    }

    if ($turno === '') {
        fail('Captura el turno');
    }

    if ($productionLineId <= 0 || !production_line_exists($productionLineId)) {
        fail('Selecciona una linea de extrusora');
    }

    return [
        'codigo' => $codigo,
        'calibre' => $calibre,
        'metros' => $metros,
        'peso' => $peso,
        'turno' => $turno,
        'production_line_id' => $productionLineId,
    ];
}

function ensure_support_available(PDO $pdo, string $codigo, ?int $excludeId = null): void
{
    $sql = "SELECT id FROM bobinas WHERE codigo = ? AND estado = 'activa'";
    $params = [$codigo];

    if ($excludeId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }

    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if ($stmt->fetch()) {
        fail('Ese num de soporte ya tiene una bobina activa');
    }
}

function use_roll(array $user): void
{
    $data = input();
    $rollId = (int) ($data['bobina_id'] ?? 0);
    $peso = isset($data['peso_usado']) && $data['peso_usado'] !== '' ? (float) $data['peso_usado'] : null;
    $thermoformingLineId = (int) ($data['termoformadora_line_id'] ?? 0);

    if ($rollId <= 0) {
        fail('Selecciona una bobina');
    }

    if ($thermoformingLineId <= 0 || !thermoforming_line_exists($thermoformingLineId)) {
        fail('Selecciona una termoformadora');
    }

    $pdo = db();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT id, peso_inicial FROM bobinas WHERE id = ? AND estado = 'activa' FOR UPDATE");
    $stmt->execute([$rollId]);
    $roll = $stmt->fetch();

    if (!$roll) {
        $pdo->rollBack();
        fail('Bobina no disponible');
    }

    $before = (float) $roll['peso_inicial'];
    $peso = $peso ?? $before;

    if ($peso <= 0) {
        $pdo->rollBack();
        fail('El peso usado debe ser mayor a cero');
    }

    if ($peso > $before) {
        $pdo->rollBack();
        fail('El peso usado no puede ser mayor al disponible');
    }

    $after = $before - $peso;
    $estado = $after <= 0 ? 'agotada' : 'activa';
    $fechaUso = date('Y-m-d');
    $horaUso = date('H:i:s');
    $usadaEn = $fechaUso . ' ' . $horaUso;

    $update = $pdo->prepare('
        UPDATE bobinas
        SET estado = ?,
            termoformadora_line_id = ?,
            fecha_uso = ?,
            hora_uso = ?,
            usada_en = ?
        WHERE id = ?
    ');
    $update->execute([$estado, $thermoformingLineId, $fechaUso, $horaUso, $usadaEn, $rollId]);
    insert_movement($rollId, 'uso', $peso, $before, $after, clean($data['area'] ?? null), $data, $user);
    $pdo->commit();

    ok(['peso_usado' => $peso, 'estado' => $estado]);
}

function create_raw_material_load(array $user): void
{
    $data = input();
    $payload = raw_material_load_payload($data);

    $stmt = db()->prepare('
        INSERT INTO materia_prima_cargas (raw_material_id, raw_material_name, peso, production_line_id, turno, operador, creada_por)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $payload['raw_material']['id'],
        $payload['raw_material']['name'],
        $payload['peso'],
        $payload['production_line_id'],
        $payload['turno'],
        $user['nombre'],
        $user['id'],
    ]);

    ok(['id' => (int) db()->lastInsertId()]);
}

function update_raw_material_load(array $user): void
{
    $data = input();
    $id = (int) ($data['id'] ?? 0);

    if ($id <= 0) {
        fail('Carga no valida');
    }

    $payload = raw_material_load_payload($data);
    $stmt = db()->prepare('
        UPDATE materia_prima_cargas
        SET raw_material_id = ?,
            raw_material_name = ?,
            peso = ?,
            production_line_id = ?,
            turno = ?,
            operador = ?,
            creada_por = ?
        WHERE id = ?
    ');
    $stmt->execute([
        $payload['raw_material']['id'],
        $payload['raw_material']['name'],
        $payload['peso'],
        $payload['production_line_id'],
        $payload['turno'],
        $user['nombre'],
        $user['id'],
        $id,
    ]);

    if ($stmt->rowCount() === 0) {
        $exists = db()->prepare('SELECT id FROM materia_prima_cargas WHERE id = ? LIMIT 1');
        $exists->execute([$id]);
        if (!$exists->fetch()) {
            fail('Carga no encontrada', 404);
        }
    }

    ok(['id' => $id]);
}

function raw_material_load_payload(array $data): array
{
    $rawMaterialId = (int) ($data['raw_material_id'] ?? 0);
    $peso = (float) ($data['peso'] ?? 0);
    $productionLineId = (int) ($data['production_line_id'] ?? 0);
    $turno = trim((string) ($data['turno'] ?? ''));

    $rawMaterial = raw_material($rawMaterialId);
    if (!$rawMaterial) {
        fail('Selecciona la materia prima');
    }

    if ($peso <= 0) {
        fail('El peso debe ser mayor a cero');
    }

    if ($productionLineId <= 0 || !production_line_exists($productionLineId)) {
        fail('Selecciona una linea de extrusora');
    }

    if ($turno === '') {
        fail('Selecciona el turno');
    }

    return [
        'raw_material' => $rawMaterial,
        'peso' => $peso,
        'production_line_id' => $productionLineId,
        'turno' => $turno,
    ];
}

function raw_materials(): array
{
    $stmt = db()->prepare("
        SELECT id, name
        FROM raw_materials
        WHERE COALESCE(status, 1) = 1
          AND deleted_at IS NULL
        ORDER BY name
    ");
    $stmt->execute();

    return array_map(static function (array $material): array {
        return [
            'id' => (int) $material['id'],
            'name' => $material['name'],
        ];
    }, $stmt->fetchAll());
}

function raw_material(int $id): ?array
{
    $stmt = db()->prepare("
        SELECT id, name
        FROM raw_materials
        WHERE id = ?
          AND COALESCE(status, 1) = 1
          AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $material = $stmt->fetch();

    if (!$material) {
        return null;
    }

    return [
        'id' => (int) $material['id'],
        'name' => $material['name'],
    ];
}

function insert_movement(int $rollId, string $type, float $weight, float $before, float $after, ?string $area, array $data, array $user): void
{
    $stmt = db()->prepare('
        INSERT INTO bobina_movimientos (bobina_id, tipo, peso, peso_antes, peso_despues, area, operador, notas, usuario_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmt->execute([
        $rollId,
        $type,
        $weight,
        $before,
        $after,
        $area,
        clean($data['operador'] ?? null) ?? $user['nombre'],
        clean($data['notas'] ?? null),
        $user['id'],
    ]);
}

function clean(?string $value): ?string
{
    $value = trim((string) $value);
    return $value === '' ? null : $value;
}

function production_lines(): array
{
    $stmt = db()->prepare("
        SELECT id, name
        FROM production_lines
        WHERE description = 'extrucsora'
          AND status = 1
          AND deleted_at IS NULL
        ORDER BY id
    ");
    $stmt->execute();

    return array_map(static function (array $line): array {
        return [
            'id' => (int) $line['id'],
            'name' => $line['name'],
        ];
    }, $stmt->fetchAll());
}

function thermoforming_lines(): array
{
    $stmt = db()->prepare("
        SELECT id, name
        FROM production_lines
        WHERE description = 'producción de vasos'
          AND status = 1
          AND deleted_at IS NULL
        ORDER BY id
    ");
    $stmt->execute();

    return array_map(static function (array $line): array {
        return [
            'id' => (int) $line['id'],
            'name' => $line['name'],
        ];
    }, $stmt->fetchAll());
}

function production_line_exists(int $id): bool
{
    $stmt = db()->prepare("
        SELECT COUNT(*)
        FROM production_lines
        WHERE id = ?
          AND description = 'extrucsora'
          AND status = 1
          AND deleted_at IS NULL
    ");
    $stmt->execute([$id]);

    return (int) $stmt->fetchColumn() > 0;
}

function thermoforming_line_exists(int $id): bool
{
    $stmt = db()->prepare("
        SELECT COUNT(*)
        FROM production_lines
        WHERE id = ?
          AND description = 'producción de vasos'
          AND status = 1
          AND deleted_at IS NULL
    ");
    $stmt->execute([$id]);

    return (int) $stmt->fetchColumn() > 0;
}

function normalize_rolls(array $rolls): array
{
    return array_map(static function (array $roll): array {
        $roll['id'] = (int) $roll['id'];
        $roll['metros_producidos'] = (float) ($roll['metros_producidos'] ?? 0);
        $roll['production_line_id'] = isset($roll['production_line_id']) ? (int) $roll['production_line_id'] : null;
        $roll['termoformadora_line_id'] = isset($roll['termoformadora_line_id']) ? (int) $roll['termoformadora_line_id'] : null;
        $roll['peso_inicial'] = (float) $roll['peso_inicial'];
        return $roll;
    }, $rolls);
}
