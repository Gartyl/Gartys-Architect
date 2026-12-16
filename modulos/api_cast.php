<?php
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => __('err_session_expired')]);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$castDir = dirname(__DIR__) . '/cast';

if (!is_dir($castDir)) {
    @mkdir($castDir, 0755, true);
}

// Creación y actualización automática compatible con SQLite y MySQL
function asegurarTablaCast(PDO $pdo): void {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cast_personajes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            nombre TEXT NOT NULL,
            avatar_path TEXT DEFAULT NULL,
            trigger_prompt TEXT DEFAULT '',
            reactor_face TEXT DEFAULT '',
            lora_name TEXT DEFAULT '',
            lora_weight REAL DEFAULT 0.8,
            loras_json TEXT DEFAULT '[]',
            voice_file TEXT DEFAULT '',
            ref_images TEXT DEFAULT '[]',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");
        $cols = $pdo->query("PRAGMA table_info(cast_personajes)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('loras_json', $cols, true)) {
            $pdo->exec("ALTER TABLE cast_personajes ADD COLUMN loras_json TEXT DEFAULT '[]'");
        }
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS cast_personajes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            nombre VARCHAR(120) NOT NULL,
            avatar_path VARCHAR(255) DEFAULT NULL,
            trigger_prompt TEXT,
            reactor_face VARCHAR(255) DEFAULT '',
            lora_name VARCHAR(255) DEFAULT '',
            lora_weight DECIMAL(4,2) DEFAULT 0.80,
            loras_json TEXT,
            voice_file VARCHAR(255) DEFAULT '',
            ref_images TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_cast_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $chk = $pdo->query("SHOW COLUMNS FROM cast_personajes LIKE 'loras_json'")->fetch();
        if (!$chk) {
            $pdo->exec("ALTER TABLE cast_personajes ADD COLUMN loras_json TEXT AFTER lora_weight");
        }
    }
}

function guardarBase64EnCast(string $dataUrl, string $prefix, string $castDir, int $user_id): ?string {
    if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i', $dataUrl, $m)) {
        return null;
    }
    $ext = strtolower($m[1]);
    if ($ext === 'jpeg') $ext = 'jpg';
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) < 32) {
        return null;
    }
    $filename = sprintf('%s_u%d_%d_%s.%s', $prefix, $user_id, time(), bin2hex(random_bytes(4)), $ext);
    if (file_put_contents($castDir . '/' . $filename, $bin) === false) {
        return null;
    }
    return $filename;
}

function borrarArchivoCast(?string $filename, string $castDir): void {
    if (!$filename) return;
    $safe = basename($filename);
    $full = $castDir . '/' . $safe;
    if ($safe !== '' && is_file($full)) {
        @unlink($full);
    }
}

function sanitizarLorasCast(array $rawList): array {
    $clean = [];
    $seen = [];
    foreach ($rawList as $item) {
        if (!is_array($item)) continue;
        $name = trim((string)($item['name'] ?? ''));
        if ($name === '') continue;
        $type = (($item['type'] ?? 'lora') === 'refmod') ? 'refmod' : 'lora';
        $weight = is_numeric($item['weight'] ?? null) ? round((float)$item['weight'], 2) : ($type === 'refmod' ? 1.00 : 0.80);
        $key = $type . '::' . $name;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $clean[] = ['type' => $type, 'name' => $name, 'weight' => $weight];
    }
    return $clean;
}

function normalizarFilaCast(array $row): array {
    $refs = json_decode($row['ref_images'] ?? '[]', true);
    if (!is_array($refs)) $refs = [];

    $loras = json_decode($row['loras_json'] ?? '[]', true);
    if (!is_array($loras)) $loras = [];
    $loras = sanitizarLorasCast($loras);

    // Retrocompatibilidad con fichas guardadas antes de loras_json
    if (empty($loras) && !empty($row['lora_name'])) {
        $loras[] = [
            'type'   => 'lora',
            'name'   => trim((string)$row['lora_name']),
            'weight' => round((float)($row['lora_weight'] ?? 0.80), 2)
        ];
    }

    $row['id'] = (int)$row['id'];
    $row['lora_weight'] = (float)($row['lora_weight'] ?? 0.8);
    $row['loras'] = $loras;
    unset($row['loras_json']);
    $row['ref_images'] = array_values(array_map('basename', $refs));
    $row['avatar_path'] = !empty($row['avatar_path']) ? basename($row['avatar_path']) : '';
    return $row;
}

try {
    asegurarTablaCast($pdo);
} catch (Throwable $e) {
    echo json_encode(['error' => $e->getMessage()]);
    exit();
}

// ---------------------------------------------------------
// OBTENER PERSONAJES DEL USUARIO
// ---------------------------------------------------------
if ($action === 'obtener_cast') {
    try {
        $stmt = $pdo->prepare("SELECT id, nombre, avatar_path, trigger_prompt, reactor_face, lora_name, lora_weight, loras_json, voice_file, ref_images FROM cast_personajes WHERE user_id = ? ORDER BY nombre ASC");
        $stmt->execute([$user_id]);
        $rows = array_map('normalizarFilaCast', $stmt->fetchAll(PDO::FETCH_ASSOC));
        echo json_encode(['success' => true, 'personajes' => $rows]);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// ---------------------------------------------------------
// CREAR O ACTUALIZAR PERSONAJE
// ---------------------------------------------------------
if ($action === 'guardar_cast') {
    try {
        $id             = (int)($_POST['id'] ?? 0);
        $nombre         = trim($_POST['nombre'] ?? '');
        $trigger_prompt = trim($_POST['trigger_prompt'] ?? '');
        $reactor_face   = trim($_POST['reactor_face'] ?? '');
        $voice_file     = trim($_POST['voice_file'] ?? '');
        $avatar_b64     = $_POST['avatar_base64'] ?? '';
        $remove_avatar  = ($_POST['remove_avatar'] ?? '0') === '1';

        $lorasRaw = json_decode($_POST['loras_json'] ?? '[]', true);
        if (!is_array($lorasRaw)) $lorasRaw = [];
        $lorasList = sanitizarLorasCast($lorasRaw);
        $lorasJson = json_encode($lorasList);

        // Guardamos también el primer LoRA en los campos legados por compatibilidad
        $firstLora = null;
        foreach ($lorasList as $it) {
            if ($it['type'] === 'lora') { $firstLora = $it; break; }
        }
        $lora_name   = $firstLora ? substr($firstLora['name'], 0, 250) : '';
        $lora_weight = $firstLora ? $firstLora['weight'] : 0.80;

        if ($nombre === '') {
            echo json_encode(['error' => __('cast_err_no_name')]);
            exit();
        }

        $prevRow = null;
        if ($id > 0) {
            $stmtPrev = $pdo->prepare("SELECT * FROM cast_personajes WHERE id = ? AND user_id = ?");
            $stmtPrev->execute([$id, $user_id]);
            $prevRow = $stmtPrev->fetch(PDO::FETCH_ASSOC);
            if (!$prevRow) {
                echo json_encode(['error' => 'Not found']);
                exit();
            }
        }

        // 1. Gestión de Avatar
        $avatar_path = $prevRow ? ($prevRow['avatar_path'] ?? '') : '';
        if ($remove_avatar && $avatar_path !== '') {
            borrarArchivoCast($avatar_path, $castDir);
            $avatar_path = '';
        }
        if ($avatar_b64 !== '') {
            $nuevoAvatar = guardarBase64EnCast($avatar_b64, 'avatar', $castDir, $user_id);
            if ($nuevoAvatar) {
                if ($avatar_path !== '') borrarArchivoCast($avatar_path, $castDir);
                $avatar_path = $nuevoAvatar;
            }
        }

        // 2. Gestión de Imágenes de Referencia (máx. 6)
        $prevRefs = $prevRow ? (json_decode($prevRow['ref_images'] ?? '[]', true) ?: []) : [];
        $prevRefs = array_values(array_map('basename', $prevRefs));

        $keptRefs = json_decode($_POST['existing_refs'] ?? '[]', true);
        if (!is_array($keptRefs)) $keptRefs = [];
        $keptRefs = array_values(array_intersect($prevRefs, array_map('basename', $keptRefs)));

        foreach ($prevRefs as $oldRef) {
            if (!in_array($oldRef, $keptRefs, true)) {
                borrarArchivoCast($oldRef, $castDir);
            }
        }

        $newRefsB64 = json_decode($_POST['new_refs'] ?? '[]', true);
        if (!is_array($newRefsB64)) $newRefsB64 = [];

        $finalRefs = $keptRefs;
        foreach ($newRefsB64 as $b64) {
            if (count($finalRefs) >= 6) break;
            if (is_string($b64) && $b64 !== '') {
                $savedRef = guardarBase64EnCast($b64, 'ref', $castDir, $user_id);
                if ($savedRef) $finalRefs[] = $savedRef;
            }
        }

        $refsJson = json_encode($finalRefs);

        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE cast_personajes
                SET nombre = ?, avatar_path = ?, trigger_prompt = ?, reactor_face = ?, lora_name = ?, lora_weight = ?, loras_json = ?, voice_file = ?, ref_images = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ? AND user_id = ?");
            $stmt->execute([$nombre, $avatar_path, $trigger_prompt, $reactor_face, $lora_name, $lora_weight, $lorasJson, $voice_file, $refsJson, $id, $user_id]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO cast_personajes
                (user_id, nombre, avatar_path, trigger_prompt, reactor_face, lora_name, lora_weight, loras_json, voice_file, ref_images)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $nombre, $avatar_path, $trigger_prompt, $reactor_face, $lora_name, $lora_weight, $lorasJson, $voice_file, $refsJson]);
            $id = (int)$pdo->lastInsertId();
        }

        $stmtOut = $pdo->prepare("SELECT id, nombre, avatar_path, trigger_prompt, reactor_face, lora_name, lora_weight, loras_json, voice_file, ref_images FROM cast_personajes WHERE id = ? AND user_id = ?");
        $stmtOut->execute([$id, $user_id]);
        $saved = normalizarFilaCast($stmtOut->fetch(PDO::FETCH_ASSOC));

        echo json_encode(['success' => true, 'personaje' => $saved]);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// ---------------------------------------------------------
// ELIMINAR PERSONAJE Y SUS ARCHIVOS EN cast/
// ---------------------------------------------------------
if ($action === 'eliminar_cast') {
    try {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            echo json_encode(['error' => 'Invalid ID']);
            exit();
        }
        $stmt = $pdo->prepare("SELECT avatar_path, ref_images FROM cast_personajes WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            borrarArchivoCast($row['avatar_path'] ?? '', $castDir);
            $refs = json_decode($row['ref_images'] ?? '[]', true);
            if (is_array($refs)) {
                foreach ($refs as $r) borrarArchivoCast($r, $castDir);
            }
            $del = $pdo->prepare("DELETE FROM cast_personajes WHERE id = ? AND user_id = ?");
            $del->execute([$id, $user_id]);
        }

        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}