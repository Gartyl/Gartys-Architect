<?php
// ==============================================================================
// --- MÓDULO ESTUDIO (FASE 1, 2 & 3A/3B/3C): MODELOS, CANCELAR, OLLAMA, FFMPEG
// ==============================================================================
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => __('err_session_expired') ?? 'Sesión expirada.']);
    exit();
}

$est_user_id = (int)$_SESSION['user_id'];

/**
 * Crea la tabla estudio_escenas si no existe (compatible con SQLite y MySQL).
 */
function asegurarTablaEstudio($pdo) {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS estudio_escenas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                titulo TEXT NOT NULL,
                sinopsis TEXT DEFAULT '',
                config_json TEXT DEFAULT '{}',
                tomas_json TEXT DEFAULT '[]',
                video_final TEXT DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS estudio_escenas (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                titulo VARCHAR(180) NOT NULL,
                sinopsis TEXT,
                config_json TEXT,
                tomas_json LONGTEXT,
                video_final VARCHAR(255) DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_estudio_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

/**
 * Resuelve la URL base de ComfyUI sin asumir un único nombre de constante.
 */
function obtenerUrlComfyEstudio() {
    if (defined('COMFY_URL') && trim((string)COMFY_URL) !== '') {
        return rtrim((string)COMFY_URL, '/');
    }
    $ip = defined('COMFY_IP') ? COMFY_IP : (defined('COMFYUI_IP') ? COMFYUI_IP : '127.0.0.1');
    $port = defined('COMFY_PORT') ? COMFY_PORT : (defined('COMFYUI_PORT') ? COMFYUI_PORT : 8188);
    return "http://{$ip}:{$port}";
}

/**
 * Normaliza una fila de escena para devolver JSON limpio al frontend.
 */
function normalizarFilaEscena($row) {
    $cfg = json_decode($row['config_json'] ?? '{}', true);
    $tomas = json_decode($row['tomas_json'] ?? '[]', true);
    return [
        'id'          => (int)$row['id'],
        'titulo'      => (string)($row['titulo'] ?? ''),
        'sinopsis'    => (string)($row['sinopsis'] ?? ''),
        'config'      => is_array($cfg) ? $cfg : [],
        'tomas'       => is_array($tomas) ? $tomas : [],
        'video_final' => !empty($row['video_final']) ? basename((string)$row['video_final']) : '',
        'updated_at'  => (string)($row['updated_at'] ?? '')
    ];
}

/**
 * Obtiene la lista de modelos LLM de Ollama (BD primero, respaldo /api/tags).
 */
function obtenerModelosOllamaEstudio($pdo) {
    $llms = [];
    try {
        $stmt = $pdo->query("
            SELECT nombre_archivo
            FROM modelos_ia
            WHERE activo = 1
              AND LOWER(COALESCE(motor, '')) = 'ollama'
              AND LOWER(COALESCE(categoria, '')) NOT IN ('sys_embed', 'embedding')
            ORDER BY nombre_archivo ASC
        ");
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $n = trim((string)($r['nombre_archivo'] ?? ''));
                if ($n !== '') $llms[] = $n;
            }
        }
    } catch (Throwable $e) {
        // Fallback directo a Ollama /api/tags
    }

    if (empty($llms)) {
        $ip = defined('LLM_IP') ? LLM_IP : '127.0.0.1';
        $port = defined('LLM_PORT') ? LLM_PORT : 11434;
        $ch = curl_init("http://{$ip}:{$port}/api/tags");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        $raw = @curl_exec($ch);
        curl_close($ch);
        $dec = $raw ? json_decode($raw, true) : null;
        if (!empty($dec['models']) && is_array($dec['models'])) {
            foreach ($dec['models'] as $m) {
                $name = trim((string)($m['name'] ?? ''));
                if ($name !== '') {
                    $llms[] = $name;
                }
            }
        }
    }
    return array_values(array_unique($llms));
}

/**
 * Mide duración de un archivo multimedia con ffprobe (fallback ffmpeg).
 */
function medirDuracionMediaEstudio($ruta) {
    $dur = 0.0;
    $out = [];
    @exec('ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 ' . escapeshellarg($ruta) . ' 2>&1', $out);
    if (!empty($out[0]) && is_numeric(trim($out[0]))) {
        $dur = floatval(trim($out[0]));
    } else {
        $outFf = [];
        @exec('ffmpeg -i ' . escapeshellarg($ruta) . ' 2>&1', $outFf);
        if (preg_match('/Duration:\s*(\d+):(\d+):(\d+(?:\.\d+)?)/', implode("\n", $outFf), $m)) {
            $dur = ($m[1] * 3600) + ($m[2] * 60) + floatval($m[3]);
        }
    }
    return $dur;
}

/**
 * Formatea segundos en formato de marca de tiempo SRT (HH:MM:SS,mmm).
 */
function formatearTiempoSrtEstudio($seg) {
    $msTotal = max(0, (int)round(((float)$seg) * 1000));
    $h = (int)floor($msTotal / 3600000);
    $msTotal %= 3600000;
    $m = (int)floor($msTotal / 60000);
    $msTotal %= 60000;
    $s = (int)floor($msTotal / 1000);
    $ms = $msTotal % 1000;
    return sprintf('%02d:%02d:%02d,%03d', $h, $m, $s, $ms);
}

/**
 * Construye contenido UTF-8 .srt a partir del timeline calculado.
 */
function generarSrtEstudio($bloques) {
    $out = [];
    $idx = 1;
    $total = count($bloques);
    for ($i = 0; $i < $total; $i++) {
        $txt = trim((string)($bloques[$i]['dialogo'] ?? ''));
        if ($txt === '') continue;
        $ini = max(0.0, (float)($bloques[$i]['start'] ?? 0.0));
        $fin = max($ini + 0.25, (float)($bloques[$i]['end'] ?? ($ini + 2.0)));
        if ($i < $total - 1) {
            $sigIni = (float)($bloques[$i + 1]['start'] ?? $fin);
            if ($fin > $sigIni - 0.05) {
                $fin = max($ini + 0.2, $sigIni - 0.05);
            }
        }
        $txtLimpio = preg_replace('/\s+/', ' ', $txt);
        $out[] = $idx . "\r\n"
            . formatearTiempoSrtEstudio($ini) . ' --> ' . formatearTiempoSrtEstudio($fin) . "\r\n"
            . $txtLimpio . "\r\n";
        $idx++;
    }
    return implode("\r\n", $out);
}

switch ($action) {

    // --------------------------------------------------------------------------
    // 1. TODOS LOS MODELOS ACTIVOS DE BD (SIN FILTROS HARDCODEADOS) + OLLAMA
    // --------------------------------------------------------------------------
    case 'estudio_modelos':
        $modelos = [];
        try {
            $stmt = $pdo->query("
                SELECT *
                FROM modelos_ia
                WHERE activo = 1
                  AND LOWER(COALESCE(motor, '')) != 'ollama'
                  AND LOWER(COALESCE(categoria, '')) NOT IN ('sys_embed', 'sys_llm', 'embedding')
                ORDER BY
                  (LOWER(COALESCE(categoria, '')) LIKE '%video%') DESC,
                  COALESCE(categoria, '') ASC,
                  COALESCE(nombre_visual, nombre_archivo) ASC
            ");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $r) {
                $archivo = trim((string)($r['nombre_archivo'] ?? ''));
                if ($archivo === '') continue;
                $visual = trim((string)($r['nombre_visual'] ?? ''));
                $cat = trim((string)($r['categoria'] ?? ''));
                $modelos[] = [
                    'nombre_archivo'    => $archivo,
                    'nombre_visual'     => $visual !== '' ? $visual : basename($archivo),
                    'categoria'         => $cat,
                    'es_video'          => (stripos($cat, 'video') !== false),
                    'motor'             => trim((string)($r['motor'] ?? '')),
                    'etiqueta'          => $visual !== '' ? $visual : basename($archivo),
                    'default_steps'     => isset($r['default_steps']) && $r['default_steps'] !== '' ? (int)$r['default_steps'] : null,
                    'default_cfg'       => isset($r['default_cfg']) && $r['default_cfg'] !== '' ? (float)$r['default_cfg'] : null,
                    'default_sampler'   => isset($r['default_sampler']) ? trim((string)$r['default_sampler']) : '',
                    'default_scheduler' => isset($r['default_scheduler']) ? trim((string)$r['default_scheduler']) : '',
                    'default_negative'  => isset($r['default_negative']) ? trim((string)$r['default_negative']) : '',
                    'limites_frames'    => isset($r['limites_frames']) ? trim((string)$r['limites_frames']) : ''
                ];
            }
        } catch (Throwable $e) {
            echo json_encode(['error' => (__('est_err_query_models') ?? 'Error consultando modelos: ') . $e->getMessage()]);
            exit();
        }

        $llms = obtenerModelosOllamaEstudio($pdo);
        echo json_encode(['success' => true, 'modelos' => $modelos, 'llms' => $llms]);
        exit();

    // --------------------------------------------------------------------------
    // 2. MEDIR AUDIO GENERADO Y PREPARAR MP3 BASE64 (RESPETANDO FPS DEL USUARIO)
    // --------------------------------------------------------------------------
    case 'estudio_medir_audio':
        $safe = basename(trim((string)($_POST['filename'] ?? '')));
        if ($safe === '') {
            echo json_encode(['error' => __('est_err_missing_audio_name') ?? 'Falta el nombre del archivo de audio.']);
            exit();
        }

        $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
        if (!in_array($ext, ['wav', 'flac', 'mp3', 'ogg', 'm4a'], true)) {
            echo json_encode(['error' => __('est_err_invalid_audio_fmt') ?? 'El archivo generado no es un formato de audio válido.']);
            exit();
        }

        $ruta = __DIR__ . '/../galeria/' . $safe;
        if (!is_file($ruta)) {
            echo json_encode(['error' => (__('est_err_audio_not_found') ?? 'No se encontró el audio en galeria/: ') . $safe]);
            exit();
        }

        $fps = max(1, (int)($_POST['fps'] ?? 24));
        $duracion = medirDuracionMediaEstudio($ruta);
        if ($duracion <= 0.1) $duracion = 3.0;

        $dur_obj = max(1.5, $duracion + 0.35);
        $frames_suggested = max(5, (int)ceil($dur_obj * $fps));
        $k_mm = max(1, (int)ceil((($dur_obj * $fps) - 5.0) / 17.0));
        $frames_mm = ($k_mm * 17) + 5;
        $n_ltx = max(3, (int)ceil((($dur_obj * $fps) - 1.0) / 8.0));
        $frames_ltx = ($n_ltx * 8) + 1;

        $mp3_b64 = '';
        if ($ext === 'mp3') {
            $mp3_b64 = base64_encode(file_get_contents($ruta));
        } else {
            $tmp_mp3 = sys_get_temp_dir() . '/est_aud_' . uniqid() . '.mp3';
            @exec('ffmpeg -y -i ' . escapeshellarg($ruta) . ' -vn -acodec libmp3lame -b:a 192k ' . escapeshellarg($tmp_mp3) . ' 2>&1', $o2, $c2);
            if ($c2 === 0 && is_file($tmp_mp3) && filesize($tmp_mp3) > 256) {
                $mp3_b64 = base64_encode(file_get_contents($tmp_mp3));
            } else {
                $mp3_b64 = base64_encode(file_get_contents($ruta));
            }
            @unlink($tmp_mp3);
        }

        echo json_encode([
            'success'          => true,
            'filename'         => $safe,
            'url'              => 'galeria/' . $safe,
            'duration'         => round($duracion, 2),
            'fps'              => $fps,
            'frames_suggested' => $frames_suggested,
            'frames_minimax'   => $frames_mm,
            'frames_ltx'       => $frames_ltx,
            'audio_mp3_b64'    => $mp3_b64
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 3. LISTAR ESCENAS GUARDADAS (BD)
    // --------------------------------------------------------------------------
    case 'estudio_listar_escenas':
        try {
            asegurarTablaEstudio($pdo);
            $stmt = $pdo->prepare("
                SELECT id, titulo, sinopsis, config_json, tomas_json, video_final, updated_at
                FROM estudio_escenas
                WHERE user_id = ?
                ORDER BY updated_at DESC, id DESC
            ");
            $stmt->execute([$est_user_id]);
            $escenas = array_map('normalizarFilaEscena', $stmt->fetchAll(PDO::FETCH_ASSOC));
            echo json_encode(['success' => true, 'escenas' => $escenas]);
        } catch (Throwable $e) {
            echo json_encode(['error' => (__('est_err_db') ?? 'Error de base de datos: ') . $e->getMessage()]);
        }
        exit();

    // --------------------------------------------------------------------------
    // 4. GUARDAR / ACTUALIZAR ESCENA (BD)
    // --------------------------------------------------------------------------
    case 'estudio_guardar_escena':
        try {
            asegurarTablaEstudio($pdo);
            $id = (int)($_POST['id'] ?? 0);
            $titulo = trim((string)($_POST['titulo'] ?? ''));
            if ($titulo === '') {
                $titulo = __('est_default_scene_title') ?? 'Escena sin título';
            }
            $titulo = mb_substr($titulo, 0, 175);
            $sinopsis = trim((string)($_POST['sinopsis'] ?? ''));
            $video_final = basename(trim((string)($_POST['video_final'] ?? '')));

            $cfgDec = json_decode((string)($_POST['config_json'] ?? '{}'), true);
            $config_json = json_encode(is_array($cfgDec) ? $cfgDec : [], JSON_UNESCAPED_UNICODE);

            $tomasDec = json_decode((string)($_POST['tomas_json'] ?? '[]'), true);
            $tomasClean = [];
            if (is_array($tomasDec)) {
                foreach ($tomasDec as $t) {
                    if (!is_array($t)) continue;
                    unset($t['frame0_dataUrl']);
                    if (isset($t['audio_meta']) && is_array($t['audio_meta'])) {
                        unset($t['audio_meta']['audio_mp3_b64']);
                    }
                    $tomasClean[] = $t;
                }
            }
            $tomas_json = json_encode($tomasClean, JSON_UNESCAPED_UNICODE);

            if ($id > 0) {
                $stmtChk = $pdo->prepare("SELECT id FROM estudio_escenas WHERE id = ? AND user_id = ?");
                $stmtChk->execute([$id, $est_user_id]);
                if (!$stmtChk->fetch()) {
                    echo json_encode(['error' => __('est_err_scene_not_found') ?? 'Escena no encontrada.']);
                    exit();
                }
                $stmtUpd = $pdo->prepare("
                    UPDATE estudio_escenas
                    SET titulo = ?, sinopsis = ?, config_json = ?, tomas_json = ?, video_final = ?, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ? AND user_id = ?
                ");
                $stmtUpd->execute([$titulo, $sinopsis, $config_json, $tomas_json, $video_final, $id, $est_user_id]);
            } else {
                $stmtIns = $pdo->prepare("
                    INSERT INTO estudio_escenas (user_id, titulo, sinopsis, config_json, tomas_json, video_final)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmtIns->execute([$est_user_id, $titulo, $sinopsis, $config_json, $tomas_json, $video_final]);
                $id = (int)$pdo->lastInsertId();
            }

            $stmtOut = $pdo->prepare("SELECT id, titulo, sinopsis, config_json, tomas_json, video_final, updated_at FROM estudio_escenas WHERE id = ? AND user_id = ?");
            $stmtOut->execute([$id, $est_user_id]);
            $saved = normalizarFilaEscena($stmtOut->fetch(PDO::FETCH_ASSOC));
            echo json_encode(['success' => true, 'escena' => $saved]);
        } catch (Throwable $e) {
            echo json_encode(['error' => (__('est_err_db') ?? 'Error de base de datos: ') . $e->getMessage()]);
        }
        exit();

    // --------------------------------------------------------------------------
    // 5. BORRAR ESCENA (BD)
    // --------------------------------------------------------------------------
    case 'estudio_borrar_escena':
        try {
            asegurarTablaEstudio($pdo);
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['error' => __('est_err_scene_not_found') ?? 'Escena no encontrada.']);
                exit();
            }
            $stmt = $pdo->prepare("DELETE FROM estudio_escenas WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $est_user_id]);
            echo json_encode(['success' => true]);
        } catch (Throwable $e) {
            echo json_encode(['error' => (__('est_err_db') ?? 'Error de base de datos: ') . $e->getMessage()]);
        }
        exit();

    // --------------------------------------------------------------------------
    // 6. GENERAR GUION MULTI-TOMA CON OLLAMA (PROTECCIÓN VRAM ACTIVA)
    // --------------------------------------------------------------------------
    case 'estudio_generar_guion':
        $llm_model = trim((string)($_POST['llm_model'] ?? ''));
        $idea = trim((string)($_POST['idea'] ?? ''));
        $num_tomas = max(1, (int)($_POST['num_tomas'] ?? 3));
        $idioma = trim((string)($_POST['idioma'] ?? 'Spanish'));
        $permitirMulti = (($_POST['permitir_multi_actor'] ?? '1') === '1');
        $charsRaw = json_decode((string)($_POST['personajes_json'] ?? '[]'), true);
        if (!is_array($charsRaw)) $charsRaw = [];

        if ($idea === '') {
            echo json_encode(['error' => __('est_warn_no_idea') ?? 'Escribe primero una breve idea o sinopsis para el guion.']);
            exit();
        }
        if ($llm_model === '') {
            echo json_encode(['error' => __('est_warn_no_llm') ?? 'Selecciona un modelo de texto Ollama para escribir el guion.']);
            exit();
        }
        if (empty($charsRaw)) {
            echo json_encode(['error' => __('est_warn_no_cast_script') ?? 'Marca al menos un personaje de Cast para la escena.']);
            exit();
        }

        $castLines = [];
        $validIds = [];
        $nameToId = [];
        foreach ($charsRaw as $c) {
            $cid = (string)($c['id'] ?? '');
            $cname = trim((string)($c['nombre'] ?? 'Character'));
            $ctrig = trim((string)($c['trigger_prompt'] ?? ''));
            if ($cid === '') continue;
            $validIds[] = $cid;
            if ($cname !== '') {
                $nameToId[mb_strtolower($cname, 'UTF-8')] = $cid;
            }
            $castLines[] = "- cast_id: \"{$cid}\", name: \"{$cname}\"" . ($ctrig !== '' ? ", appearance: \"{$ctrig}\"" : '');
        }
        if (empty($validIds)) {
            echo json_encode(['error' => __('est_warn_no_cast_script') ?? 'Marca al menos un personaje de Cast para la escena.']);
            exit();
        }

        $esMonologo = (count($validIds) === 1);
        $usarMultiActor = (!$esMonologo && $permitirMulti);

        if ($esMonologo) {
            $reglaDialogo = "3. SOLO MONOLOGUE (1 character selected): Write a continuous natural speech/monologue by this single character directly to the camera (or continuing their own thought across shots). Always set \"extra_cast_ids\": []. NEVER write a two-person Q&A or have the character reply to themselves as if someone else were speaking.";
        } elseif ($usarMultiActor) {
            $reglaDialogo = "3. FLEXIBLE MULTI-ACTOR FRAMING: You may mix single shots (\"extra_cast_ids\": []) and shared two-shots/group shots (list the other visible characters' cast_id values inside \"extra_cast_ids\", NEVER repeating \"cast_id\"). In every shot, \"cast_id\" is ALWAYS the character speaking \"dialogo\" (or the main focus if silent). When \"extra_cast_ids\" is non-empty, clearly describe the relative positions and interaction of ALL characters present in \"accion\" using their names (e.g. 'Medium two-shot: Ana on the left speaking warmly while Carlos on the right listens and nods'). When \"extra_cast_ids\" is empty, show ONLY the active \"cast_id\" in frame.";
        } else {
            $reglaDialogo = "3. STRICT SINGLE-SUBJECT FRAMING (shot / reverse-shot): Always set \"extra_cast_ids\": []. Each shot MUST show ONLY ONE person in frame (the active cast_id). NEVER describe two people together, facing each other, talking across a table, over-the-shoulder, or any second person/face in frame (multiple faces cause identity cloning). Alternate single medium close-ups: character A looking slightly off-camera right, character B looking slightly off-camera left.";
        }

        $sysPrompt = "You are a concise film director and screenwriter for short AI video shots (3 to 5 seconds per shot).\n"
            . "Return ONLY valid JSON with no markdown or extra text, matching this exact schema:\n"
            . "{\"titulo\":\"short scene title in {$idioma}\",\"escenario\":\"1 concise sentence in English describing ONLY the fixed background location, lighting and color palette (NO character names and NO shot framing)\",\"tomas\":[{\"cast_id\":\"ID\",\"extra_cast_ids\":[],\"dialogo\":\"spoken line in {$idioma} (6 to 16 words max)\",\"accion\":\"concise visual direction in English: shot framing, gaze, speaking action and subtle gesture\",\"emocion\":\"calm\"}]}\n"
            . "Rules:\n"
            . "1. Output exactly {$num_tomas} items in \"tomas\".\n"
            . "2. Use ONLY the provided cast_id values in \"cast_id\" and \"extra_cast_ids\". Do NOT repeat the character appearance description inside \"accion\" (it is prepended automatically).\n"
            . $reglaDialogo . "\n"
            . "4. ACTIVE SPEAKING CUE: Whenever \"dialogo\" is not empty, \"accion\" MUST explicitly describe the speaking character actively speaking (e.g. 'speaking warmly with natural lip movement'), NEVER a passive silent pose.\n"
            . "5. Keep every \"dialogo\" short and natural so it fits within 3-5 seconds of speech in {$idioma}.\n"
            . "6. Allowed values for \"emocion\": calm, happy, sad, angry, surprised.";

        $userPrompt = "Available characters:\n" . implode("\n", $castLines) . "\n\nScene idea:\n" . $idea;

        $esModeloRazonamiento = (bool)preg_match('/(?:deepseek|qwq|(?<![a-z0-9])r1(?![a-z0-9])|think|reason)/i', $llm_model);

        $payload = [
            'model'    => $llm_model,
            'stream'   => false,
            'messages' => [
                ['role' => 'system', 'content' => $sysPrompt],
                ['role' => 'user', 'content' => $userPrompt]
            ],
            'options'  => [
                'temperature' => 0.7
            ]
        ];
        if (!$esModeloRazonamiento) {
            $payload['format'] = 'json';
        }

        $en_cpu = false;
        if (function_exists('protegerPayloadOllamaVram')) {
            $en_cpu = (bool)protegerPayloadOllamaVram($payload);
        }

        session_write_close();

        $ip = defined('LLM_IP') ? LLM_IP : '127.0.0.1';
        $port = defined('LLM_PORT') ? LLM_PORT : 11434;
        $ch = curl_init("http://{$ip}:{$port}/api/chat");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $en_cpu ? 240 : 120);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $httpCode >= 400) {
            echo json_encode(['error' => (__('est_err_ollama_conn') ?? 'No se pudo conectar con Ollama: ') . ($curlErr ?: 'HTTP ' . $httpCode)]);
            exit();
        }

        $resp = json_decode($raw, true);
        $content = (string)($resp['message']['content'] ?? ($resp['response'] ?? ''));

        $content = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $content);
        if (stripos($content, '</think>') !== false) {
            $content = preg_replace('/^[\s\S]*?<\/think>/i', '', $content);
        }
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/im', '', trim($content));
		
        $parsed = json_decode($content, true);
        if (!is_array($parsed) || empty($parsed['tomas'])) {
            if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
                $parsed = json_decode($m[0], true);
            }
        }

        if (!is_array($parsed) || empty($parsed['tomas']) || !is_array($parsed['tomas'])) {
            echo json_encode(['error' => __('est_err_ollama_json') ?? 'Ollama no devolvió un guion JSON válido. Prueba de nuevo o cambia de modelo.']);
            exit();
        }

        $resolverCastId = function ($rawVal) use ($validIds, $nameToId) {
            $val = trim((string)$rawVal);
            if ($val === '') return '';
            if (in_array($val, $validIds, true)) return $val;
            $low = mb_strtolower($val, 'UTF-8');
            return $nameToId[$low] ?? '';
        };

        $escenario = trim((string)($parsed['escenario'] ?? ''));
        $emocionesValidas = ['calm', 'happy', 'sad', 'angry', 'surprised'];
        $tomasOut = [];
        foreach (array_slice($parsed['tomas'], 0, $num_tomas) as $idx => $t) {
            if (!is_array($t)) continue;
            $cid = $resolverCastId($t['cast_id'] ?? '');
            if ($cid === '') {
                $cid = $validIds[$idx % count($validIds)];
            }

            $extraIds = [];
            if ($usarMultiActor && isset($t['extra_cast_ids'])) {
                $rawExtras = is_array($t['extra_cast_ids'])
                    ? $t['extra_cast_ids']
                    : explode(',', (string)$t['extra_cast_ids']);
                foreach ($rawExtras as $ex) {
                    $exId = $resolverCastId($ex);
                    if ($exId !== '' && $exId !== $cid && !in_array($exId, $extraIds, true)) {
                        $extraIds[] = $exId;
                    }
                }
            }

            $emo = strtolower(trim((string)($t['emocion'] ?? 'calm')));
            if (!in_array($emo, $emocionesValidas, true)) $emo = 'calm';

            $acc = rtrim(trim((string)($t['accion'] ?? '')), ". \t\n\r");
            $escLimpio = rtrim($escenario, ". \t\n\r");
            if ($escLimpio !== '' && stripos($acc, $escLimpio) === false) {
                $acc = $acc !== '' ? ($acc . '. ' . $escLimpio . '.') : ($escLimpio . '.');
            } elseif ($acc !== '') {
                $acc .= '.';
            }

            $tomasOut[] = [
                'cast_id'        => $cid,
                'extra_cast_ids' => $extraIds,
                'dialogo'        => trim((string)($t['dialogo'] ?? '')),
                'accion'         => $acc,
                'emocion'        => $emo
            ];
        }

        echo json_encode([
            'success' => true,
            'titulo'  => trim((string)($parsed['titulo'] ?? '')),
            'tomas'   => $tomasOut
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 7. EXTRAER ÚLTIMO FOTOGRAMA DE UNA TOMA PARA CONTINUIDAD (FRAME 0)
    // --------------------------------------------------------------------------
    case 'estudio_extraer_frame':
        $safe = basename(trim((string)($_POST['video_file'] ?? '')));
        if ($safe === '') {
            echo json_encode(['error' => __('est_warn_need_video_cont') ?? 'Rueda primero esta toma antes de extraer su último fotograma.']);
            exit();
        }

        $rutaVid = __DIR__ . '/../galeria/' . $safe;
        if (!is_file($rutaVid)) {
            echo json_encode(['error' => (__('est_err_video_not_found') ?? 'No se encontró el vídeo en galeria/: ') . $safe]);
            exit();
        }

        $framesDir = __DIR__ . '/../estudio_frames';
        if (!is_dir($framesDir)) {
            @mkdir($framesDir, 0775, true);
            @file_put_contents($framesDir . '/index.html', '');
        }

        $outName = 'f0_' . $est_user_id . '_' . time() . '_' . mt_rand(100, 999) . '.png';
        $outPath = $framesDir . '/' . $outName;

        @exec('ffmpeg -y -sseof -0.12 -i ' . escapeshellarg($rutaVid) . ' -update 1 -frames:v 1 ' . escapeshellarg($outPath) . ' 2>&1', $o1, $c1);
        if (!is_file($outPath) || filesize($outPath) < 512) {
            @unlink($outPath);
            @exec('ffmpeg -y -i ' . escapeshellarg($rutaVid) . ' -vf "select=eq(n\\,0)" -frames:v 1 ' . escapeshellarg($outPath) . ' 2>&1', $o2, $c2);
        }

        if (!is_file($outPath) || filesize($outPath) < 512) {
            echo json_encode(['error' => __('est_err_extract_frame') ?? 'No se pudo extraer el último fotograma con FFmpeg.']);
            exit();
        }

        echo json_encode([
            'success'  => true,
            'filename' => $outName,
            'url'      => 'estudio_frames/' . $outName
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 8. MONTAR ESCENA COMPLETA CON FFMPEG (FASE 3C: RECORTE, TRANSICIONES, BGM, SRT)
    // --------------------------------------------------------------------------
    case 'estudio_montar_escena':
        $tomasRaw = json_decode((string)($_POST['tomas_json'] ?? '[]'), true);
        if (!is_array($tomasRaw) || empty($tomasRaw)) {
            // Compatibilidad con formato antiguo videos_json
            $videosLegacy = json_decode((string)($_POST['videos_json'] ?? '[]'), true);
            $tomasRaw = [];
            if (is_array($videosLegacy)) {
                foreach ($videosLegacy as $v) {
                    $tomasRaw[] = ['video' => $v, 'trim_start' => 0, 'trim_end' => 0, 'dialogo' => ''];
                }
            }
        }

        $clips = [];
        foreach ($tomasRaw as $item) {
            if (!is_array($item)) continue;
            $safe = basename(trim((string)($item['video'] ?? '')));
            if ($safe === '') continue;
            $full = __DIR__ . '/../galeria/' . $safe;
            if (!is_file($full)) {
                echo json_encode(['error' => (__('est_err_video_not_found') ?? 'No se encontró el vídeo en galeria/: ') . $safe]);
                exit();
            }
            $clips[] = [
                'filename'   => $safe,
                'path'       => $full,
                'trim_start' => max(0.0, (float)($item['trim_start'] ?? 0)),
                'trim_end'   => max(0.0, (float)($item['trim_end'] ?? 0)),
                'dialogo'    => trim((string)($item['dialogo'] ?? ''))
            ];
        }

        if (count($clips) < 1) {
            echo json_encode(['error' => __('est_warn_need_1_video') ?? 'Necesitas al menos 1 toma renderizada para montar la escena.']);
            exit();
        }

        $width = max(2, (int)($_POST['width'] ?? 768));
        $height = max(2, (int)($_POST['height'] ?? 512));
        $fps = max(1, (int)($_POST['fps'] ?? 24));
        if ($width % 2 !== 0) $width--;
        if ($height % 2 !== 0) $height--;

        $transPermitidas = ['none', 'fade', 'fadeblack', 'dissolve', 'wipeleft', 'wiperight', 'slideleft', 'smoothleft'];
        $transition = trim((string)($_POST['transition'] ?? 'none'));
        if (!in_array($transition, $transPermitidas, true)) $transition = 'none';
        $transDur = max(0.0, (float)($_POST['trans_dur'] ?? 0.4));

        $bgmVol = max(0.0, (float)($_POST['bgm_vol'] ?? 0.22));
        $bgmDucking = in_array(strtolower(trim((string)($_POST['bgm_ducking'] ?? '1'))), ['1', 'true', 'on', 'yes'], true);
        $bgmFile = basename(trim((string)($_POST['bgm_file'] ?? '')));

        $subsMode = trim((string)($_POST['subs_mode'] ?? 'none'));
        if (!in_array($subsMode, ['none', 'srt', 'burn'], true)) $subsMode = 'none';
        $subsSize = max(8, (int)($_POST['subs_size'] ?? 20));

        $titulo = trim((string)($_POST['titulo'] ?? ''));
        if ($titulo === '') $titulo = __('est_default_scene_title') ?? 'Escena sin título';
        $escena_id = (int)($_POST['escena_id'] ?? 0);

        // Resolver pista de música (local subida tiene prioridad sobre galería)
        $bgmPath = '';
        $tmpBgm = '';
        if (!empty($_FILES['bgm_upload']['tmp_name']) && is_uploaded_file($_FILES['bgm_upload']['tmp_name'])) {
            $extUp = strtolower(pathinfo((string)($_FILES['bgm_upload']['name'] ?? 'bgm.mp3'), PATHINFO_EXTENSION));
            if (!in_array($extUp, ['mp3', 'wav', 'flac', 'ogg', 'm4a'], true)) $extUp = 'mp3';
            $tmpBgm = sys_get_temp_dir() . '/est_bgm_' . uniqid() . '.' . $extUp;
            if (@move_uploaded_file($_FILES['bgm_upload']['tmp_name'], $tmpBgm) && is_file($tmpBgm)) {
                $bgmPath = $tmpBgm;
            }
        } elseif ($bgmFile !== '') {
            $candBgm = __DIR__ . '/../galeria/' . $bgmFile;
            if (!is_file($candBgm)) {
                echo json_encode(['error' => (__('est_err_bgm_not_found') ?? 'No se encontró la pista de música en galeria/: ') . $bgmFile]);
                exit();
            }
            $bgmPath = $candBgm;
        }

        session_write_close();

        $inputsCmd = [];
        $filters = [];
        $durs = [];

        foreach ($clips as $i => $c) {
            $inputsCmd[] = '-i ' . escapeshellarg($c['path']);

            $rawDur = medirDuracionMediaEstudio($c['path']);
            if ($rawDur <= 0.1) $rawDur = 3.0;

            $tStart = $c['trim_start'];
            if ($tStart >= $rawDur - 0.25) {
                $tStart = max(0.0, $rawDur - 0.25);
            }
            $effDur = max(0.2, $rawDur - $tStart - $c['trim_end']);
            $durs[$i] = $effDur;

            $startStr = number_format($tStart, 3, '.', '');
            $durStr = number_format($effDur, 3, '.', '');

            $filters[] = "[{$i}:v]trim=start={$startStr}:duration={$durStr},scale={$width}:{$height}:force_original_aspect_ratio=decrease,pad={$width}:{$height}:(ow-iw)/2:(oh-ih)/2:color=black,fps={$fps},setsar=1,format=yuv420p,settb=AVTB,setpts=PTS-STARTPTS[v{$i}]";

            $probeAud = [];
            @exec('ffprobe -v error -select_streams a -show_entries stream=codec_type -of csv=p=0 ' . escapeshellarg($c['path']) . ' 2>&1', $probeAud);
            $tieneAudio = !empty(trim(implode('', $probeAud)));

            if ($tieneAudio) {
                $filters[] = "[{$i}:a]atrim=start={$startStr}:duration={$durStr},asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,apad,atrim=duration={$durStr},asetpts=PTS-STARTPTS[a{$i}]";
            } else {
                $filters[] = "anullsrc=r=48000:cl=stereo,atrim=duration={$durStr},asetpts=PTS-STARTPTS[a{$i}]";
            }
        }

        $n = count($clips);
        $timelineSubs = [];
        $totalDur = 0.0;
        $videoBaseLabel = 'vbase';
        $audioBaseLabel = 'abase';

        if ($n === 1) {
            $videoBaseLabel = 'v0';
            $audioBaseLabel = 'a0';
            $totalDur = $durs[0];
            $timelineSubs[] = ['start' => 0.0, 'end' => $durs[0], 'dialogo' => $clips[0]['dialogo']];
        } elseif ($transition === 'none' || $transDur <= 0.0) {
            $concatInputs = '';
            $cursor = 0.0;
            for ($i = 0; $i < $n; $i++) {
                $concatInputs .= "[v{$i}][a{$i}]";
                $timelineSubs[] = ['start' => $cursor, 'end' => $cursor + $durs[$i], 'dialogo' => $clips[$i]['dialogo']];
                $cursor += $durs[$i];
            }
            $totalDur = $cursor;
            $filters[] = "{$concatInputs}concat=n={$n}:v=1:a=1[vbase][abase]";
        } else {
            $prevV = 'v0';
            $prevA = 'a0';
            $offset = $durs[0];
            $timelineSubs[] = ['start' => 0.0, 'end' => $durs[0], 'dialogo' => $clips[0]['dialogo']];

            for ($i = 1; $i < $n; $i++) {
                $d = min($transDur, $durs[$i - 1] * 0.45, $durs[$i] * 0.45);
                $d = max(0.05, round($d, 3));
                $offVal = max(0.0, round($offset - $d, 3));
                $dStr = number_format($d, 3, '.', '');
                $offStr = number_format($offVal, 3, '.', '');

                $outV = ($i === $n - 1) ? 'vbase' : "vx{$i}";
                $outA = ($i === $n - 1) ? 'abase' : "ax{$i}";

                $filters[] = "[{$prevV}][v{$i}]xfade=transition={$transition}:duration={$dStr}:offset={$offStr}[{$outV}]";
                $filters[] = "[{$prevA}][a{$i}]acrossfade=d={$dStr}:c1=tri:c2=tri[{$outA}]";

                $timelineSubs[] = ['start' => $offVal, 'end' => $offVal + $durs[$i], 'dialogo' => $clips[$i]['dialogo']];
                $offset = $offVal + $durs[$i];
                $prevV = $outV;
                $prevA = $outA;
            }
            $totalDur = $offset;
        }

        // Audio final: mezcla de música/ambiente con ducking opcional
        $finalAudioLabel = $audioBaseLabel;
        if ($bgmPath !== '') {
            $bgmIdx = $n;
            $inputsCmd[] = '-stream_loop -1 -i ' . escapeshellarg($bgmPath);
            $totalDurStr = number_format(max(0.2, $totalDur), 3, '.', '');
            $bgmVolStr = number_format($bgmVol, 3, '.', '');
            $bgmFade = '';
            if ($totalDur > 1.2) {
                $fadeStart = number_format(max(0.0, $totalDur - 0.8), 3, '.', '');
                $bgmFade = ",afade=t=out:st={$fadeStart}:d=0.8";
            }
            $filters[] = "[{$bgmIdx}:a]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,atrim=duration={$totalDurStr},asetpts=PTS-STARTPTS,volume={$bgmVolStr}{$bgmFade}[bgm_prep]";

            if ($bgmDucking) {
                $filters[] = "[{$audioBaseLabel}]asplit=2[voice_main][voice_sc]";
                $filters[] = "[bgm_prep][voice_sc]sidechaincompress=threshold=0.03:ratio=6:attack=30:release=350[bgm_duck]";
                $filters[] = "[voice_main][bgm_duck]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,alimiter=limit=0.95[aout]";
            } else {
                $filters[] = "[{$audioBaseLabel}][bgm_prep]amix=inputs=2:duration=first:dropout_transition=2:normalize=0,alimiter=limit=0.95[aout]";
            }
            $finalAudioLabel = 'aout';
        }

        $outBase = 'escena_' . time() . '_' . mt_rand(100, 999);
        $outName = $outBase . '.mp4';
        $outPath = __DIR__ . '/../galeria/' . $outName;

        // Subtítulos (.srt y burn-in opcional)
        $srtName = '';
        $finalVideoLabel = $videoBaseLabel;
        if ($subsMode !== 'none') {
            $srtContent = generarSrtEstudio($timelineSubs);
            if ($srtContent !== '') {
                $srtName = $outBase . '.srt';
                $srtPath = __DIR__ . '/../galeria/' . $srtName;
                @file_put_contents($srtPath, "\xEF\xBB\xBF" . $srtContent);

                if ($subsMode === 'burn' && is_file($srtPath)) {
                    $srtReal = realpath($srtPath) ?: $srtPath;
                    $srtEsc = str_replace(['\\', ':', "'", '[', ']'], ['/', '\\:', "\\'", '\\[', '\\]'], $srtReal);
                    $style = "FontSize={$subsSize},PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BorderStyle=1,Outline=2,Shadow=1,MarginV=20";
                    $filters[] = "[{$videoBaseLabel}]subtitles='{$srtEsc}':force_style='{$style}'[vout]";
                    $finalVideoLabel = 'vout';
                }
            }
        }

        $filterComplex = implode(';', $filters);

        $cmd = 'ffmpeg -y ' . implode(' ', $inputsCmd)
            . ' -filter_complex ' . escapeshellarg($filterComplex)
            . ' -map "[' . $finalVideoLabel . ']" -map "[' . $finalAudioLabel . ']"'
            . ' -c:v libx264 -preset fast -crf 18 -pix_fmt yuv420p'
            . ' -c:a aac -b:a 192k -movflags +faststart '
            . escapeshellarg($outPath) . ' 2>&1';

        $ffOut = [];
        $ffCode = 0;
        @exec($cmd, $ffOut, $ffCode);
        if ($tmpBgm !== '') @unlink($tmpBgm);

        if ($ffCode !== 0 || !is_file($outPath) || filesize($outPath) < 2048) {
            @unlink($outPath);
            $tail = implode(' | ', array_slice($ffOut, -3));
            echo json_encode(['error' => (__('est_err_assemble_ffmpeg') ?? 'Error al unir las tomas con FFmpeg.') . ($tail ? ' [' . mb_substr($tail, 0, 260) . ']' : '')]);
            exit();
        }

        try {
            $meta = json_encode([
                'source'     => 'estudio_escena',
                'titulo'     => $titulo,
                'tomas'      => implode(', ', array_column($clips, 'filename')),
                'width'      => $width,
                'height'     => $height,
                'fps'        => $fps,
                'transition' => $transition,
                'bgm'        => $bgmFile ?: ($tmpBgm !== '' ? 'upload' : ''),
                'srt'        => $srtName
            ], JSON_UNESCAPED_UNICODE);
            $stmtHist = $pdo->prepare("
                INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, imagen_path, metadata)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtHist->execute([$est_user_id, '[VIDEO]', $titulo, $titulo, '', $outName, $meta]);
        } catch (Throwable $e) {}

        if ($escena_id > 0) {
            try {
                asegurarTablaEstudio($pdo);
                $stmtUpd = $pdo->prepare("UPDATE estudio_escenas SET video_final = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?");
                $stmtUpd->execute([$outName, $escena_id, $est_user_id]);
            } catch (Throwable $e) {}
        }

        echo json_encode([
            'success'      => true,
            'filename'     => $outName,
            'url'          => 'galeria/' . $outName,
            'srt_filename' => $srtName,
            'srt_url'      => $srtName !== '' ? ('galeria/' . $srtName) : ''
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 9. ADOPTAR IMAGEN DE GALERÍA COMO FRAME 0 PERSISTENTE EN estudio_frames/
    // --------------------------------------------------------------------------
    case 'estudio_adoptar_frame0':
        $safe = basename(trim((string)($_POST['filename'] ?? '')));
        if ($safe === '') {
            echo json_encode(['error' => __('est_err_invalid_img_fmt') ?? 'El archivo generado no es una imagen válida.']);
            exit();
        }

        $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            echo json_encode(['error' => __('est_err_invalid_img_fmt') ?? 'El archivo generado no es una imagen válida.']);
            exit();
        }

        $srcPath = __DIR__ . '/../galeria/' . $safe;
        if (!is_file($srcPath)) {
            echo json_encode(['error' => (__('est_err_img_not_found') ?? 'No se encontró la imagen generada en galeria/: ') . $safe]);
            exit();
        }

        $framesDir = __DIR__ . '/../estudio_frames';
        if (!is_dir($framesDir)) {
            @mkdir($framesDir, 0775, true);
            @file_put_contents($framesDir . '/index.html', '');
        }

        $outName = 'f0_' . $est_user_id . '_' . time() . '_' . mt_rand(100, 999) . '.' . $ext;
        $outPath = $framesDir . '/' . $outName;

        if (!@copy($srcPath, $outPath) || !is_file($outPath)) {
            echo json_encode(['error' => __('est_err_adopt_f0') ?? 'No se pudo guardar el Frame 0 en estudio_frames/.']);
            exit();
        }

        echo json_encode([
            'success'  => true,
            'filename' => $outName,
            'url'      => 'estudio_frames/' . $outName
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 10. ANIMATIC: CONVERTIR FRAME 0 (+ AUDIO OPCIONAL) EN MP4 CON FFMPEG
    // --------------------------------------------------------------------------
    case 'estudio_animatic':
        $frameFile = basename(trim((string)($_POST['frame0_file'] ?? '')));
        $frameData = trim((string)($_POST['frame0_data'] ?? ''));
        $audioFile = basename(trim((string)($_POST['audio_file'] ?? '')));
        $motion    = trim((string)($_POST['motion'] ?? 'zoom_in'));
        $titulo    = trim((string)($_POST['titulo'] ?? ''));
        if ($titulo === '') $titulo = __('est_default_scene_title') ?? 'Escena sin título';

        $imgPath = '';
        $tmpImg = '';
        if ($frameFile !== '') {
            $cand = __DIR__ . '/../estudio_frames/' . $frameFile;
            if (is_file($cand)) $imgPath = $cand;
        }
        if ($imgPath === '' && $frameData !== '') {
            $rawB64 = $frameData;
            if (strpos($rawB64, 'base64,') !== false) {
                $rawB64 = explode('base64,', $rawB64, 2)[1];
            }
            $bin = base64_decode($rawB64, true);
            if ($bin !== false && strlen($bin) > 128) {
                $tmpImg = sys_get_temp_dir() . '/est_ani_' . uniqid() . '.png';
                file_put_contents($tmpImg, $bin);
                $imgPath = $tmpImg;
            }
        }

        if ($imgPath === '' || !is_file($imgPath)) {
            echo json_encode(['error' => __('est_warn_need_frame0') ?? 'Primero genera o sube un Frame 0 para esta toma.']);
            exit();
        }

        $audioPath = '';
        if ($audioFile !== '') {
            $candAud = __DIR__ . '/../galeria/' . $audioFile;
            if (is_file($candAud)) $audioPath = $candAud;
        }

        $width = max(2, (int)($_POST['width'] ?? 768));
        $height = max(2, (int)($_POST['height'] ?? 512));
        $fps = max(1, (int)($_POST['fps'] ?? 24));
        if ($width % 2 !== 0) $width--;
        if ($height % 2 !== 0) $height--;

        $durReq = (isset($_POST['duration']) && trim((string)$_POST['duration']) !== '') ? (float)$_POST['duration'] : 0.0;
        if ($durReq > 0) {
            $dur = max(0.3, $durReq);
        } elseif ($audioPath !== '') {
            $audDur = medirDuracionMediaEstudio($audioPath);
            $dur = max(1.0, ($audDur > 0.1 ? $audDur + 0.35 : 3.5));
        } else {
            $dur = 3.5;
        }
        $durStr = number_format($dur, 3, '.', '');

        session_write_close();

        $filters = [];
        if ($motion === 'static') {
            $inVideo = "-loop 1 -framerate {$fps} -t {$durStr} -i " . escapeshellarg($imgPath);
            $filters[] = "[0:v]scale={$width}:{$height}:force_original_aspect_ratio=decrease,pad={$width}:{$height}:(ow-iw)/2:(oh-ih)/2:color=black,fps={$fps},setsar=1,format=yuv420p,setpts=PTS-STARTPTS[vout]";
        } else {
            $inVideo = '-i ' . escapeshellarg($imgPath);
            $totalFrames = max(2, (int)round($dur * $fps));
            $denom = max(1, $totalFrames - 1);
            $upW = $width * 2;
            $upH = $height * 2;

            switch ($motion) {
                case 'zoom_out':
                    $zp = "zoompan=z='1.12-0.12*on/{$denom}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$totalFrames}:s={$width}x{$height}:fps={$fps}";
                    break;
                case 'pan_right':
                    $zp = "zoompan=z='1.12':x='(iw-iw/zoom)*on/{$denom}':y='ih/2-(ih/zoom/2)':d={$totalFrames}:s={$width}x{$height}:fps={$fps}";
                    break;
                case 'pan_left':
                    $zp = "zoompan=z='1.12':x='(iw-iw/zoom)*(1-on/{$denom})':y='ih/2-(ih/zoom/2)':d={$totalFrames}:s={$width}x{$height}:fps={$fps}";
                    break;
                case 'zoom_in':
                default:
                    $zp = "zoompan=z='1+0.12*on/{$denom}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$totalFrames}:s={$width}x{$height}:fps={$fps}";
                    break;
            }
            $filters[] = "[0:v]scale={$upW}:{$upH}:force_original_aspect_ratio=decrease,pad={$upW}:{$upH}:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1,{$zp},format=yuv420p,setpts=PTS-STARTPTS[vout]";
        }

        if ($audioPath !== '') {
            $inAudio = '-i ' . escapeshellarg($audioPath);
            $filters[] = "[1:a]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,apad,atrim=duration={$durStr},asetpts=PTS-STARTPTS[aout]";
        } else {
            $inAudio = '';
            $filters[] = "anullsrc=r=48000:cl=stereo,atrim=duration={$durStr},asetpts=PTS-STARTPTS[aout]";
        }

        $outName = 'animatic_' . time() . '_' . mt_rand(100, 999) . '.mp4';
        $outPath = __DIR__ . '/../galeria/' . $outName;

        $cmd = 'ffmpeg -y ' . $inVideo . ($inAudio !== '' ? ' ' . $inAudio : '')
            . ' -filter_complex ' . escapeshellarg(implode(';', $filters))
            . ' -map "[vout]" -map "[aout]"'
            . ' -c:v libx264 -preset fast -crf 18 -pix_fmt yuv420p'
            . ' -c:a aac -b:a 192k -movflags +faststart '
            . escapeshellarg($outPath) . ' 2>&1';

        $ffOut = [];
        $ffCode = 0;
        @exec($cmd, $ffOut, $ffCode);
        if ($tmpImg !== '') @unlink($tmpImg);

        if ($ffCode !== 0 || !is_file($outPath) || filesize($outPath) < 2048) {
            @unlink($outPath);
            echo json_encode(['error' => __('est_err_animatic_ffmpeg') ?? 'Error al generar el vídeo Animatic con FFmpeg.']);
            exit();
        }

        try {
            $meta = json_encode([
                'source'   => 'estudio_animatic',
                'titulo'   => $titulo,
                'motion'   => $motion,
                'duration' => round($dur, 2),
                'width'    => $width,
                'height'   => $height,
                'fps'      => $fps
            ], JSON_UNESCAPED_UNICODE);
            $stmtHist = $pdo->prepare("
                INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, imagen_path, metadata)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtHist->execute([$est_user_id, '[VIDEO]', $titulo, $titulo, '', $outName, $meta]);
        } catch (Throwable $e) {}

        echo json_encode([
            'success'  => true,
            'filename' => $outName,
            'url'      => 'galeria/' . $outName,
            'duration' => round($dur, 2)
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 11. CANCELAR RENDERIZADO EN COMFYUI (COLA + INTERRUPCIÓN GPU INMEDIATA)
    // --------------------------------------------------------------------------
    case 'estudio_cancelar_render':
        $prompt_id = trim((string)($_POST['prompt_id'] ?? ''));
        session_write_close();

        $base = obtenerUrlComfyEstudio();
        $okDel = false;
        $okInt = false;

        if ($prompt_id !== '') {
            $chDel = curl_init($base . '/queue');
            curl_setopt($chDel, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($chDel, CURLOPT_POST, true);
            curl_setopt($chDel, CURLOPT_TIMEOUT, 3);
            curl_setopt($chDel, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($chDel, CURLOPT_POSTFIELDS, json_encode(['delete' => [$prompt_id]]));
            @curl_exec($chDel);
            $codeDel = (int)curl_getinfo($chDel, CURLINFO_HTTP_CODE);
            curl_close($chDel);
            $okDel = ($codeDel >= 200 && $codeDel < 300);
        }

        $chInt = curl_init($base . '/interrupt');
        curl_setopt($chInt, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chInt, CURLOPT_POST, true);
        curl_setopt($chInt, CURLOPT_TIMEOUT, 3);
        curl_setopt($chInt, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($chInt, CURLOPT_POSTFIELDS, '{}');
        @curl_exec($chInt);
        $codeInt = (int)curl_getinfo($chInt, CURLINFO_HTTP_CODE);
        curl_close($chInt);
        $okInt = ($codeInt >= 200 && $codeInt < 300);

        if (!$okInt && !$okDel) {
            echo json_encode(['error' => __('est_err_cancel_comfy') ?? 'No se pudo contactar con ComfyUI para cancelar.']);
            exit();
        }

        echo json_encode([
            'success'       => true,
            'interrupted'   => $okInt,
            'deleted_queue' => $okDel
        ]);
        exit();

    // --------------------------------------------------------------------------
    // 12. LISTAR ARCHIVOS DE AUDIO DE GALERÍA PARA MÚSICA / AMBIENTE (3C)
    // --------------------------------------------------------------------------
    case 'estudio_listar_audios':
        $galDir = __DIR__ . '/../galeria';
        $audios = [];
        if (is_dir($galDir)) {
            $files = @scandir($galDir);
            if (is_array($files)) {
                $tmp = [];
                foreach ($files as $f) {
                    if ($f === '.' || $f === '..') continue;
                    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['mp3', 'wav', 'flac', 'ogg', 'm4a'], true)) continue;
                    $full = $galDir . '/' . $f;
                    if (!is_file($full)) continue;
                    $tmp[] = [
                        'filename' => $f,
                        'mtime'    => (int)@filemtime($full),
                        'size_kb'  => (int)round(@filesize($full) / 1024)
                    ];
                }
                usort($tmp, function ($a, $b) {
                    return $b['mtime'] <=> $a['mtime'];
                });
                $audios = $tmp;
            }
        }
        echo json_encode(['success' => true, 'audios' => $audios]);
        exit();
		
	// --------------------------------------------------------------------------
    // 13. TRADUCIR DIRECCIÓN DE ESCENA AL INGLÉS CON OLLAMA (OPCIONAL)
    // --------------------------------------------------------------------------
    case 'estudio_traducir_direccion':
        $llm_model = trim((string)($_POST['llm_model'] ?? ''));
        $texto = trim((string)($_POST['texto'] ?? ''));

        if ($texto === '') {
            echo json_encode(['error' => __('est_warn_empty_action') ?? 'Escribe primero la dirección de escena antes de traducir.']);
            exit();
        }
        if ($llm_model === '') {
            echo json_encode(['error' => __('est_warn_no_llm') ?? 'Selecciona un modelo de texto Ollama para escribir el guion.']);
            exit();
        }

        $payload = [
            'model' => $llm_model,
            'prompt' => "Translate the following film or video scene direction into natural, concise English suitable for an AI image/video generation prompt. Preserve framing, camera movement, lighting, expressions, and visual details. Output ONLY the English translation with no explanations, markdown, or surrounding quotes:\n\n" . $texto,
            'stream' => false,
            'options' => [
                'temperature' => 0.2
            ]
        ];

        $enCpu = function_exists('protegerPayloadOllamaVram') ? protegerPayloadOllamaVram($payload) : false;

        $baseOllama = defined('OLLAMA_URL') ? OLLAMA_URL : 'http://127.0.0.1:11434';
        $ollamaEndpoint = preg_match('#/api/#', $baseOllama)
            ? preg_replace('#/api/.*$#', '/api/generate', $baseOllama)
            : rtrim($baseOllama, '/') . '/api/generate';

        $ch = curl_init($ollamaEndpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, $enCpu ? 120 : 45);

        $resp = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $httpCode < 200 || $httpCode >= 300) {
            echo json_encode(['error' => (__('est_err_ollama_conn') ?? 'No se pudo conectar con Ollama: ') . ($curlErr ?: 'HTTP ' . $httpCode)]);
            exit();
        }

        $dec = json_decode($resp, true);
        $trad = preg_replace('/<think>[\s\S]*?<\/think>/i', '', (string)($dec['response'] ?? ''));
        $trad = trim($trad, " \t\n\r\0\x0B\"'");

        if ($trad === '') {
            echo json_encode(['error' => __('est_err_translate_empty') ?? 'Ollama no devolvió ninguna traducción.']);
            exit();
        }

        echo json_encode([
            'success' => true,
            'traduccion' => $trad
        ]);
        exit();	
}