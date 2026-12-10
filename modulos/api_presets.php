<?php
// ==============================================================================
// --- API PRESETS: Gestión de Presets en Base de Datos ---
// ==============================================================================
require_once __DIR__ . '/../includes/core/init.php';

if (defined('APP_MODE') && APP_MODE === 'servidor' && empty($_SESSION['user_id'])) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

global $pdo;

// Si recibimos una petición GET, devolvemos la lista de presets
if ($_SERVER['REQUEST_METHOD'] === 'GET') {$presets_data = [];

    try {
        $stmt =$pdo->query("SELECT * FROM presets_personales ORDER BY nombre ASC");
        $resultados =$stmt->fetchAll(PDO::FETCH_ASSOC);

        // Formateamos para mantener la estructura JSON original
        foreach ($resultados as$row) {
            $presets_data[$row['nombre']] = [
                'descripcion'     => $row['descripcion'] ?? '',
                'categoria'       => $row['categoria'] ?? '',
                'prompt'          => $row['prompt'] ?? '',
                'prompt_negativo' => $row['prompt_negativo'] ?? '',
                'modelo'          => $row['modelo_id'],
                'width'           => (int)($row['width'] ?? 1024),
                'height'          => (int)($row['height'] ?? 1024), 'formato'         =>$row['formato'] ?? 'PNG',
                'steps'           => (int)($row['steps'] ?? 30),
                'cfg'             => (float)($row['cfg'] ?? 5.0), 'sampler'         =>$row['sampler'] ?? 'euler',
                'scheduler'       => $row['scheduler'] ?? 'beta',
                'seed'            => (int)($row['seed'] ?? -1), 'flow_shift'      =>$row['flow_shift'] ?? 'Auto',
                'loras'           => json_decode($row['loras_json'] ?? '[]', true) ?: []
            ];
        }

        header('Content-Type: application/json');
        echo json_encode($presets_data, JSON_UNESCAPED_UNICODE);
        exit;
    } catch (PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode([]);
        exit;
    }
}

// Si recibimos una petición POST, leemos los datos
$datos = json_decode(file_get_contents('php://input'), true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_array($datos) && isset($datos['action'])) {
    header('Content-Type: application/json');

    if ($datos['action'] === 'save') {
        $nombre = trim($datos['name'] ?? '');
        if ($nombre === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nombre de preset vacío']);
            exit;
        }

        try {
            $config = is_array($datos['config'] ?? null) ? $datos['config'] : [];

            $descripcion     = $config['descripcion'] ?? '';$categoria       = $config['categoria'] ?? '';$prompt          = $config['prompt'] ?? '';$prompt_negativo = $config['prompt_negativo'] ?? '';$modelo          = !empty($config['modelo']) ?$config['modelo'] : null;
            $width           = (int)($config['width'] ?? 1024);$height          = (int)($config['height'] ?? 1024);$formato         = $config['formato'] ?? 'PNG';$steps           = (int)($config['steps'] ?? 30);$cfg             = (float)($config['cfg'] ?? 5.0);$sampler         = $config['sampler'] ?? 'euler';$scheduler       = $config['scheduler'] ?? 'beta';$seed            = (int)($config['seed'] ?? -1);$flow_shift      = $config['flow_shift'] ?? 'Auto';$loras_json      = json_encode(is_array($config['loras'] ?? null) ? $config['loras'] : []);

            // Comprobamos si el preset ya existe (Hacemos UPDATE) o es nuevo (Hacemos INSERT)
            $check =$pdo->prepare("SELECT id FROM presets_personales WHERE nombre = :nombre");
            $check->execute([':nombre' =>$nombre]);
            $existe =$check->fetchColumn();

            if ($existe) {$sql = "UPDATE presets_personales SET 
                        descripcion = :descripcion, categoria = :categoria, prompt = :prompt, prompt_negativo = :prompt_negativo, modelo_id = :modelo, 
                        width = :width, height = :height, formato = :formato, steps = :steps, 
                        cfg = :cfg, sampler = :sampler, scheduler = :scheduler, seed = :seed, 
                        flow_shift = :flow_shift, loras_json = :loras_json 
                        WHERE nombre = :nombre";
            } else {
                $sql = "INSERT INTO presets_personales 
                        (nombre, descripcion, categoria, prompt, prompt_negativo, modelo_id, width, height, formato, steps, cfg, sampler, scheduler, seed, flow_shift, loras_json) 
                        VALUES 
                        (:nombre, :descripcion, :categoria, :prompt, :prompt_negativo, :modelo, :width, :height, :formato, :steps, :cfg, :sampler, :scheduler, :seed, :flow_shift, :loras_json)";
            }

            $stmt =$pdo->prepare($sql);$stmt->execute([
                ':nombre'          => $nombre,
                ':descripcion'     => $descripcion,
                ':categoria'       => $categoria,
                ':prompt'          => $prompt,
                ':prompt_negativo' => $prompt_negativo,
                ':modelo'          => $modelo,
                ':width'           => $width,
                ':height'          => $height,
                ':formato'         => $formato,
                ':steps'           => $steps,
                ':cfg'             => $cfg,
                ':sampler'         => $sampler,
                ':scheduler'       => $scheduler,
                ':seed'            => $seed,
                ':flow_shift'      => $flow_shift,
                ':loras_json'      => $loras_json
            ]);

            echo json_encode(['status' => 'ok']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($datos['action'] === 'delete') {
        $nombre = trim($datos['name'] ?? '');
        if ($nombre === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nombre de preset vacío']);
            exit;
        }

        try {
            $stmt =$pdo->prepare("DELETE FROM presets_personales WHERE nombre = :nombre");
            $stmt->execute([':nombre' =>$nombre]);

            echo json_encode(['status' => 'ok']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
    exit;
}