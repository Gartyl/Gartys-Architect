<?php
// ==============================================================================
// --- API ESTILOS: Catálogo de Estilos Globales en BD (SQLite / MySQL) ---
// ==============================================================================
require_once __DIR__ . '/../includes/core/init.php';

header('Content-Type: application/json; charset=utf-8');

if (defined('APP_MODE') && APP_MODE === 'servidor' && empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => function_exists('__') ? __('err_session_expired') : 'Sesión expirada']);
    exit;
}

global $pdo;

function puedeBorrarEstilos(): bool {
    if (!defined('APP_MODE') || APP_MODE !== 'servidor') {
        return true;
    }
    return isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin';
}

function asegurarYSeedarEstilos(PDO $pdo): void {
    $driver =$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    if ($driver === 'sqlite') {
        $existeTabla = (bool)$pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='estilos_globales'")->fetchColumn();
        if (!$existeTabla) {$pdo->exec("CREATE TABLE IF NOT EXISTS estilos_globales (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                clave TEXT NOT NULL UNIQUE,
                grupo TEXT NOT NULL DEFAULT 'General',
                nombre TEXT NOT NULL,
                descripcion TEXT DEFAULT '',
                prompt TEXT DEFAULT '',
                negative_prompt TEXT DEFAULT '',
                is_starred INTEGER NOT NULL DEFAULT 0,
                autor TEXT DEFAULT 'local',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )");
        }
    } else {
        $existeTabla = (bool)$pdo->query("SHOW TABLES LIKE 'estilos_globales'")->fetchColumn();
        if (!$existeTabla) {$pdo->exec("CREATE TABLE IF NOT EXISTS estilos_globales (
                id INT AUTO_INCREMENT PRIMARY KEY,
                clave VARCHAR(255) NOT NULL UNIQUE,
                grupo VARCHAR(120) NOT NULL DEFAULT 'General',
                nombre VARCHAR(150) NOT NULL,
                descripcion TEXT,
                prompt TEXT,
                negative_prompt TEXT,
                is_starred TINYINT(1) NOT NULL DEFAULT 0,
                autor VARCHAR(80) DEFAULT 'local',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    }

    // Auto-importación inicial solo al crearse la tabla por primera vez
    if (!$existeTabla) {
        importarEstilosDesdeSemilla($pdo);
    }
}

function importarEstilosDesdeSemilla(PDO $pdo): int {$rutasPosibles = [
        dirname(__DIR__) . '/data/estilos_seed.json',
        dirname(__DIR__) . '/assets/js/presets.js'
    ];

    $raw = null;
    foreach ($rutasPosibles as$ruta) {
        if (is_file($ruta) && is_readable($ruta)) {
            $raw = file_get_contents($ruta);
            if ($raw !== false && trim($raw) !== '') break;
        }
    }
    if (!$raw) return 0;

    // Extraer el objeto JSON desde la primera '{' hasta la última '}' (ignora BOM, cabeceras JS y ';')
    $ini = strpos($raw, '{');
    $fin = strrpos($raw, '}');
    if ($ini === false || $fin === false || $fin <= $ini) return 0;
    $raw = substr($raw, $ini, $fin - $ini + 1);
    $raw = preg_replace('/,\s*([}\]])/', '$1', $raw);

    $data = json_decode($raw, true);
    if (!is_array($data)) return 0;

    $driver =$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $sql = ($driver === 'sqlite')
        ? "INSERT OR IGNORE INTO estilos_globales (clave, grupo, nombre, descripcion, prompt, negative_prompt, is_starred, autor) VALUES (:clave, :grupo, :nombre, :descripcion, :prompt, :negative_prompt, :is_starred, :autor)"
        : "INSERT IGNORE INTO estilos_globales (clave, grupo, nombre, descripcion, prompt, negative_prompt, is_starred, autor) VALUES (:clave, :grupo, :nombre, :descripcion, :prompt, :negative_prompt, :is_starred, :autor)";

    $stmt =$pdo->prepare($sql);$insertados = 0;

    $cut = function ($val, int $max): string {
     if (is_array($val)) $val = implode(', ', $val);
     $s = trim((string)$val);
     return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
	 };

	 $pdo->beginTransaction();
	 try {
		 foreach ($data as $key => $item) {
			 if (!is_array($item)) continue;
			 $clave = $cut($key, 250);
			 if ($clave === '') continue;

			 if (strpos($clave, '/') !== false) {
				 [$grupoRaw, $nombreRaw] = explode('/', $clave, 2);
			 } else {
				 $grupoRaw = 'General';
				 $nombreRaw = $item['title'] ?? $item['name'] ?? $clave;
			 }

			 $prompt = $item['param_map']['prompt'] ?? $item['prompt'] ?? $item['pos'] ?? '';
			 $neg    = $item['param_map']['negativeprompt'] ?? $item['negative_prompt'] ?? $item['negativeprompt'] ?? $item['neg'] ?? '';
			 if (is_array($prompt)) $prompt = implode(', ', $prompt);
			 if (is_array($neg))    $neg    = implode(', ', $neg);

			 $grupo  = $cut($grupoRaw, 120);
			 $nombre = $cut($nombreRaw, 150);

			 $stmt->execute([
				 ':clave'           => $clave,
				 ':grupo'           => $grupo !== '' ? $grupo : 'General',
				 ':nombre'          => $nombre !== '' ? $nombre : $clave,
				 ':descripcion'     => is_array($item['description'] ?? '') ? implode(', ', $item['description']) : (string)($item['description'] ?? ''),
				 ':prompt'          => (string)$prompt,
				 ':negative_prompt' => (string)$neg,
				 ':is_starred'      => !empty($item['is_starred']) ? 1 : 0,
				 ':autor'           => $cut($item['author'] ?? 'local', 80),
			 ]);
			 $insertados += $stmt->rowCount();
		 }
		 $pdo->commit();
	 } catch (Throwable $e) {
		 if ($pdo->inTransaction()) $pdo->rollBack();
		 throw $e;
	 }

    return $insertados;
}

try {
    asegurarYSeedarEstilos($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt =$pdo->query("SELECT id, clave, grupo, nombre, descripcion, prompt, negative_prompt, is_starred, autor
                             FROM estilos_globales
                             ORDER BY is_starred DESC, grupo ASC, nombre ASC");
        $rows =$stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['is_starred'] = ((int)$r['is_starred']) === 1;
        }
        unset($r);

        echo json_encode([
            'status'     => 'ok',
            'can_delete' => puedeBorrarEstilos(),
            'styles'     => $rows
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {$input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input =$_POST;

        $action =$input['action'] ?? '';

        if ($action === 'save') {
            $id          = isset($input['id']) && $input['id'] !== '' ? (int)$input['id'] : 0;
            $grupo       = trim((string)($input['grupo'] ?? 'Personal'));
            $nombre      = trim((string)($input['nombre'] ?? ''));
            $descripcion = trim((string)($input['descripcion'] ?? ''));
            $prompt      = trim((string)($input['prompt'] ?? ''));
            $negPrompt   = trim((string)($input['negative_prompt'] ?? ''));
            $isStarred   = !empty($input['is_starred']) ? 1 : 0;

            if ($grupo === '')$grupo = 'Personal';
            $grupo  = str_replace('/', '-',$grupo);
            $nombre = str_replace('/', '-',$nombre);

            if ($nombre === '') {
                echo json_encode(['error' => 'El nombre del estilo es obligatorio.']);
                exit;
            }
            if ($prompt === '' &&$negPrompt === '') {
                echo json_encode(['error' => 'Indica al menos un prompt positivo o negativo.']);
                exit;
            }

            $clave = $grupo . '/' .$nombre;

            $chk =$pdo->prepare("SELECT id FROM estilos_globales WHERE clave = :clave AND id != :id");
            $chk->execute([':clave' => $clave, ':id' =>$id]);
            if ($chk->fetchColumn()) {
                echo json_encode(['error' => "Ya existe un estilo llamado «{$clave}»."]);
                exit;
            }

            if ($id > 0) {
                $stmt =$pdo->prepare("UPDATE estilos_globales
                                       SET clave = :clave, grupo = :grupo, nombre = :nombre,
                                           descripcion = :descripcion, prompt = :prompt,
                                           negative_prompt = :neg, is_starred = :starred,
                                           updated_at = CURRENT_TIMESTAMP
                                       WHERE id = :id");
                $stmt->execute([
                    ':clave'       => $clave,
                    ':grupo'       => $grupo,
                    ':nombre'      => $nombre,
                    ':descripcion' => $descripcion,
                    ':prompt'      => $prompt,
                    ':neg'         => $negPrompt,
                    ':starred'     => $isStarred,
                    ':id'          => $id
                ]);
            } else {
                $stmt =$pdo->prepare("INSERT INTO estilos_globales
                                       (clave, grupo, nombre, descripcion, prompt, negative_prompt, is_starred, autor)
                                       VALUES (:clave, :grupo, :nombre, :descripcion, :prompt, :neg, :starred, 'user')");
                $stmt->execute([
                    ':clave'       => $clave,
                    ':grupo'       => $grupo,
                    ':nombre'      => $nombre,
                    ':descripcion' => $descripcion,
                    ':prompt'      => $prompt,
                    ':neg'         => $negPrompt,
                    ':starred'     => $isStarred
                ]);
                $id = (int)$pdo->lastInsertId();
            }

            echo json_encode([
                'status' => 'ok',
                'style' => [
                    'id'              => $id,
                    'clave'           => $clave,
                    'grupo'           => $grupo,
                    'nombre'          => $nombre,
                    'descripcion'     => $descripcion,
                    'prompt'          => $prompt,
                    'negative_prompt' => $negPrompt,
                    'is_starred'      => $isStarred === 1
                ]
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'toggle_star') {
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['error' => 'ID no válido.']);
                exit;
            }
            $cur =$pdo->prepare("SELECT is_starred FROM estilos_globales WHERE id = :id");
            $cur->execute([':id' =>$id]);
            $val =$cur->fetchColumn();
            if ($val === false) {
                echo json_encode(['error' => 'Estilo no encontrado.']);
                exit;
            }
            $nuevo = ((int)$val === 1) ? 0 : 1;
            $upd =$pdo->prepare("UPDATE estilos_globales SET is_starred = :s, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            $upd->execute([':s' => $nuevo, ':id' =>$id]);

            echo json_encode(['status' => 'ok', 'id' => $id, 'is_starred' =>$nuevo === 1]);
            exit;
        }

        if ($action === 'delete') {
            if (!puedeBorrarEstilos()) {
                http_response_code(403);
                echo json_encode(['error' => function_exists('__') ? __('err_solo_admin_borrar_estilo') : 'Solo el administrador puede eliminar estilos.']);
                exit;
            }
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['error' => 'ID no válido.']);
                exit;
            }
            $del = $pdo->prepare("DELETE FROM estilos_globales WHERE id = :id");
            $del->execute([':id' => $id]);
            echo json_encode(['status' => 'ok', 'id' => $id]);
            exit;
        }

        if ($action === 'restore_defaults') {
            if (!puedeBorrarEstilos()) {
                http_response_code(403);
                echo json_encode(['error' => function_exists('__') ? __('err_solo_admin_borrar_estilo') : 'Solo el administrador puede restaurar estilos.']);
                exit;
            }
            $importados = importarEstilosDesdeSemilla($pdo);
            echo json_encode(['status' => 'ok', 'imported' => $importados]);
            exit;
        }

        echo json_encode(['error' => 'Acción no reconocida.']);
        exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error BD estilos: ' . $e->getMessage()]);
}