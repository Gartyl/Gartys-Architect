<?php
// ==============================================================================
// --- MÓDULO UTILIDADES: VARITA MÁGICA, TRADUCTOR Y SORPRÉNDEME ---
// ==============================================================================

if ($action === 'amplificar_prompt') {
    $idea_basica = $_POST['descripcion'] ?? '';
    if (empty($idea_basica)) { echo json_encode(['error' => __('err_no_idea_amplify')]); exit(); }

    // 1. Buscamos un único prompt maestro activo, ignorando el idioma del usuario
    $stmtVarita = $pdo->prepare("SELECT prompt_texto, parametros FROM personalidades_prompts WHERE LOWER(tipo) = 'enhance_prompt' AND activo = 1 LIMIT 1");
    $stmtVarita->execute();
    $resultado_varita = $stmtVarita->fetch(PDO::FETCH_ASSOC);

    // 2. Fallback de seguridad blindado (por si la base de datos está vacía)
    $prompt_fallback = "You are an expert prompt engineer for advanced AI image generation models. The user will provide a basic concept in their native language. Expand it into a highly detailed, visually rich, and professional image generation prompt. Include details about lighting, composition, camera angles, and artistic style. CRITICAL RULE: You MUST translate and write the final output STRICTLY IN ENGLISH. DO NOT include any conversational text, explanations, or formatting. Output ONLY the raw prompt ready to be pasted into the image generator.";

    $prompt_sistema = (!empty($resultado_varita['prompt_texto'])) ? $resultado_varita['prompt_texto'] : $prompt_fallback;
    $temperatura_varita = 0.7; 
    
    // SIEMPRE forzamos la búsqueda del SYS_LLM para utilidades en la sombra
    $stmt_llm = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND categoria = LOWER(categoria) = 'sys_llm' AND activo = 1 LIMIT 1");
    $modelo_varita = $stmt_llm->fetchColumn() ?: $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND activo = 1 LIMIT 1")->fetchColumn();
    
    if (empty($modelo_varita)) { echo json_encode(['error' => __('err_no_sys_llm_active')]); exit(); }
    
    if (!empty($resultado_varita['parametros'])) {
        $json_params = json_decode($resultado_varita['parametros'], true);
        if (isset($json_params['temperature'])) $temperatura_varita = (float)$json_params['temperature'];
        if (isset($json_params['model'])) $modelo_varita = $json_params['model'];
    }

    // Buscamos si hay regla específica de keep_alive en la BD (con try-catch de seguridad)
    $ka_db = null;
    try {
        $stmt_ka = $pdo->prepare("SELECT keep_alive FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1");
        $stmt_ka->execute([$modelo_varita]);
        $ka_db = $stmt_ka->fetchColumn();
    } catch (Exception $e) {}

    // FALLBACK: Como es una utilidad gráfica, liberamos VRAM al instante (0)
    $keep_alive_val = (!empty($ka_db)) ? trim($ka_db) : 0;

    $data = [
        "model" => $modelo_varita,
        "messages" => [
            ["role" => "system", "content" => $prompt_sistema],
            ["role" => "user", "content" => __('cmd_amplify_idea') . " " . $idea_basica]
        ],
        "stream" => false, 
        "keep_alive" => $keep_alive_val, 
        "options" => [ "temperature" => $temperatura_varita ]
    ];
	
	if (function_exists('protegerPayloadOllamaVram')) protegerPayloadOllamaVram($data);

    $ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/chat");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data)); curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    curl_setopt($ch, CURLOPT_TIMEOUT, 120); 
    $respuesta = curl_exec($ch);

    if ($respuesta) {
        $resultado = json_decode($respuesta, true);
        $clean = trim(str_replace('"', '', $resultado['message']['content'] ?? ''));
        if (empty($clean)) { echo json_encode(['error' => __('err_llm_empty_response')]); exit(); }
        echo json_encode(['prompt_amplificado' => $clean]);
    } else { echo json_encode(['error' => __('err_ollama_conn_failed')]); }
    exit();
}

if ($action === 'generar_storyboard') {
    $idea = trim($_POST['idea'] ?? '');
    $num_escenas = max(2, min(10, intval($_POST['num_escenas'] ?? 3)));
    if ($idea === '') {
        echo json_encode(['error' => __('err_no_idea_amplify') ?? 'Escribe una idea general para generar el storyboard.']);
        exit();
    }

    $stmt_llm = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND LOWER(categoria) = 'sys_llm' AND activo = 1 LIMIT 1");
    $modelo_sb = $stmt_llm ? $stmt_llm->fetchColumn() : '';
    if (empty($modelo_sb)) {
        $stmt_fb = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND activo = 1 LIMIT 1");
        $modelo_sb = $stmt_fb ? $stmt_fb->fetchColumn() : '';
    }
    if (empty($modelo_sb)) {
        echo json_encode(['error' => __('err_no_sys_llm_active') ?? 'No hay ningún modelo Ollama activo.']);
        exit();
    }

    $ka_db = null;
    try {
        $stmt_ka = $pdo->prepare("SELECT keep_alive FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1");
        $stmt_ka->execute([$modelo_sb]);
        $ka_db = $stmt_ka->fetchColumn();
    } catch (Exception $e) {}
    $keep_alive_val = (!empty($ka_db)) ? trim($ka_db) : 0;

    $system_prompt = "You are an expert AI video director and storyboard writer for autoregressive video models (LTX, MiniMax H3, Wan, Hunyuan).
Break the user's concept into EXACTLY {$num_escenas} sequential video shots that flow seamlessly into each other (each clip continues directly from the final frames of the previous clip).
STRICT RULES:
1. Keep visual consistency across EVERY scene (same subject appearance, clothing, lighting, color palette, and setting unless a clear transition happens).
2. Each scene prompt MUST be written in rich, cinematic ENGLISH describing concrete action, camera movement, lighting, and atmosphere (2-3 concise sentences per scene).
3. Return ONLY valid JSON with this exact structure and nothing else:
{\"escenas\":[{\"titulo\":\"Short scene title\",\"prompt\":\"Detailed English video prompt...\"}]}
4. No markdown fences, no commentary, no extra keys.";

    $payload = [
        "model" => $modelo_sb,
        "messages" => [
            ["role" => "system", "content" => $system_prompt],
            ["role" => "user", "content" => "Create a {$num_escenas}-scene continuous video storyboard for this concept:\n\n" . $idea]
        ],
        "stream" => false,
        "keep_alive" => $keep_alive_val,
        "options" => ["temperature" => 0.7]
    ];

    $ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/chat");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 180);
    $respuesta = curl_exec($ch);

    if (!$respuesta) {
        echo json_encode(['error' => __('err_ollama_conn_failed') ?? 'No se pudo conectar con Ollama.']);
        exit();
    }

    $json_res = json_decode($respuesta, true);
    $raw = trim((string)($json_res['message']['content'] ?? ''));
    // Limpieza de bloques <think> y fences Markdown
    $raw = preg_replace('/<think>.*?<\/think>/is', '', $raw);
    if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $raw, $m)) {
        $raw = trim($m[1]);
    }

    $escenas = [];
    $parsed = json_decode($raw, true);
    if (!is_array($parsed) && preg_match('/(\{[\s\S]*\}|\[[\s\S]*\])/', $raw, $mObj)) {
        $parsed = json_decode($mObj[1], true);
    }

    if (is_array($parsed)) {
        $lista = isset($parsed['escenas']) && is_array($parsed['escenas']) ? $parsed['escenas']
               : (isset($parsed['scenes']) && is_array($parsed['scenes']) ? $parsed['scenes']
               : (array_is_list($parsed) ? $parsed : []));
        foreach ($lista as $idx => $item) {
            if (is_string($item) && trim($item) !== '') {
                $escenas[] = ['titulo' => 'Escena ' . ($idx + 1), 'prompt' => trim($item)];
            } elseif (is_array($item)) {
                $p = trim((string)($item['prompt'] ?? $item['description'] ?? $item['text'] ?? ''));
                if ($p !== '') {
                    $t = trim((string)($item['titulo'] ?? $item['title'] ?? ('Escena ' . ($idx + 1))));
                    $escenas[] = ['titulo' => $t, 'prompt' => $p];
                }
            }
        }
    }

    // Fallback por líneas si el modelo ignoró el formato JSON
    if (empty($escenas) && $raw !== '') {
        $lineas = preg_split('/\r?\n+/', $raw);
        foreach ($lineas as $ln) {
            $ln = trim(preg_replace('/^(?:[-*]|\d+[\.\):]|Scene\s*\d+:?|Escena\s*\d+:?)\s*/i', '', trim($ln)));
            if (mb_strlen($ln, 'UTF-8') > 15) {
                $escenas[] = ['titulo' => 'Escena ' . (count($escenas) + 1), 'prompt' => $ln];
            }
        }
    }

    if (empty($escenas)) {
        echo json_encode(['error' => __('err_llm_empty_response') ?? 'El LLM no devolvió escenas válidas.']);
        exit();
    }

    echo json_encode(['status' => 'ok', 'escenas' => array_slice($escenas, 0, 10)]);
    exit();
}

if ($action === 'traducir_rapido') {
    $texto = trim($_POST['texto'] ?? '');
    if (empty($texto)) { echo json_encode(['error' => __('err_empty_text')]); exit(); }

    $stmt_llm =$pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND categoria = LOWER(categoria) = 'sys_llm' AND activo = 1 LIMIT 1");
    $modelo_traductor = $stmt_llm->fetchColumn() ?:$pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND activo = 1 LIMIT 1")->fetchColumn();

    if (empty($modelo_traductor)) { echo json_encode(['error' => __('err_no_sys_llm_active')]); exit(); }

    // Buscamos si hay regla específica de keep_alive en la BD (con try-catch)
    $ka_db = null;
    try {
        $stmt_ka = $pdo->prepare("SELECT keep_alive FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1");
        $stmt_ka->execute([$modelo_traductor]);
        $ka_db = $stmt_ka->fetchColumn();
    } catch (Exception $e) {}

    // FALLBACK: El traductor siempre 0 por defecto para que ComfyUI tenga la GPU libre al instante
    $keep_alive_val = (!empty($ka_db)) ? trim($ka_db) : 0;

    $payload = [
        "model" => $modelo_traductor,
        "messages" => [
            // Prompt dictatorial
            ["role" => "system", "content" => "You are a direct translation engine. Translate the user's text to English. Output ONLY the English translation. NO introductions, NO explanations, NO markdown, NO quotes. IMPORTANT: Do NOT translate any word enclosed in asterisks (e.g. *word*) or quotes (e.g. \"word\")."],
            ["role" => "user", "content" => "Translate this exact text into English:\n\n" . $texto]
        ],
        "stream" => false, 
        "keep_alive" => $keep_alive_val, 
        "options" => ["temperature" => 0.1]
    ];
	
	if (function_exists('protegerPayloadOllamaVram')) protegerPayloadOllamaVram($payload);
    
    $ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/chat");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload)); curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $api_res = curl_exec($ch);

    if ($api_res) {
        $res_trad = json_decode($api_res, true);
        if (isset($res_trad['message']['content'])) {
            $clean_trad =$res_trad['message']['content'];
            
            // 🌟 BLINDAJE 1: Limpiamos los tags de "pensamiento" (DeepSeek R1)
            $clean_trad = preg_replace('/<think>.*?<\/think>/is', '',$clean_trad);
            
            // 🌟 BLINDAJE 2: Extraer de bloques Markdown (```texto```) si el LLM se pone creativo
            if (preg_match('/```[a-z]*\s*([\s\S]*?)\s*```/i', $clean_trad, $matches)) {
                $clean_trad = $matches[1];
            }
            
            // 🌟 BLINDAJE 3: Si el modelo intenta devolver un JSON por su cuenta (como un rebelde)
            $json_attempt = json_decode($clean_trad, true);
            if (is_array($json_attempt)) {
                foreach ($json_attempt as $val) {
                    // Extraemos el primer texto que veamos en ese JSON rebelde
                    if (is_string($val)) { $clean_trad = $val; break; }
                }
            }
            
            // 🌟 BLINDAJE 4: Eliminar muletillas ("Here is the translation: Woman running")
            if (strpos($clean_trad, ':') !== false) {
                $partes = explode(':', $clean_trad, 2); // Cortamos por los dos puntos
                if (strlen(trim($partes[0])) < 60) {    // Si lo de la izquierda es corto, es una muletilla
                    $clean_trad = $partes[1];
                }
            }
            
            // 🌟 BLINDAJE 5: Limpieza final de comillas, asteriscos y espacios
            $clean_trad = trim(str_replace(['"', "'", '*', '`'], '', strip_tags($clean_trad)));
            
            // Ahora sí, devolvemos el texto puro al navegador
            echo json_encode(['success' => true, 'traduccion' => $clean_trad]);
        } else { echo json_encode(['error' => __('err_ollama_unexp_format') . ' ' . $api_res]); }
    } else { echo json_encode(['error' => __('err_ollama_conn_fail_curl') . ' ' . curl_error($ch)]); }
    exit();
}

if ($action === 'generar_prompt_sorpresa') {
    try {
        $contexto_recibido = strtolower($_POST['contexto'] ?? 'imagen'); 

        // 1. Limpiamos el mapa de contextos (eliminamos 'chat')
        $mapa_contextos = [ 'imagen' => 'image', 'video' => 'video' ];
        $contexto_en = $mapa_contextos[$contexto_recibido] ?? 'image';
        $tipo_semilla = 'seed_' . $contexto_en; 
        
        // 2. Buscamos la semilla base directamente (ignoramos el idioma)
        $stmtSemilla = $pdo->prepare("SELECT prompt_texto FROM personalidades_prompts WHERE LOWER(tipo) = ? AND activo = 1 LIMIT 1");
        $stmtSemilla->execute([$tipo_semilla]); 
        $semilla = $stmtSemilla->fetchColumn();

        // Fallback de emergencia en código por si alguna vez borras la semilla de la BD sin querer
        if (empty($semilla)) { 
            $semilla = "You are a master creative director. Generate a highly detailed, professional image generation prompt in English based on the rules provided."; 
        }

        // 3. Buscamos una personalidad aleatoria directamente (ignoramos el idioma)
		
		//$stmtDado = $pdo->query("SELECT titulo, prompt_texto, parametros FROM personalidades_prompts WHERE LOWER(tipo) = 'random_prompt' AND activo = 1 ORDER BY RAND() LIMIT 1");
		
		// INTENTAR REPETIR MENYS (Compatible MySQL + SQLite)
		$rand_fn = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? 'RANDOM()' : 'RAND()';
		$ultimos = $_SESSION['ultimos_dados'] ?? [];
		$filtroNoRepetir = !empty($ultimos) ? "AND titulo NOT IN (" . implode(',', array_map([$pdo, 'quote'], $ultimos)) . ")" : "";
		$stmtDado = $pdo->query("SELECT titulo, prompt_texto, parametros FROM personalidades_prompts WHERE LOWER(tipo) = 'random_prompt' AND activo = 1 $filtroNoRepetir ORDER BY $rand_fn LIMIT 1");
		// FINS ACÍ
		
        $resultado_db = $stmtDado ? $stmtDado->fetch(PDO::FETCH_ASSOC) : false;
		
		// CONTINUA
        $_SESSION['ultimos_dados'][] = $resultado_db['titulo'];
        if (count($_SESSION['ultimos_dados']) > 8) array_shift($_SESSION['ultimos_dados']);
        //FINS ACÍ

        if (!$resultado_db || empty($resultado_db['prompt_texto'])) { 
            echo json_encode(['error' => __('err_surprise_config_char')]); 
            exit(); 
        }

        $sys = $semilla;
        $factor_caos = rand(10000, 99999);
        
        // 🛑 INSTRUCCIÓN BASE Y BLOQUEO DE REPETICIONES
        $usr = __('cmd_adopt_persona') . "\n[" . $resultado_db['prompt_texto'] . "]\n\n" . __('cmd_adopt_persona_rules') . "\n\n[SYSTEM DIRECTIVE: This is a highly creative task. Chaos Factor: " . $factor_caos . ". DO NOT rely on common concepts like A24 movies, miniatures, giant heads, robots, bugs, beetles, or clocks. Be radically original and explore completely different themes.]";

        $temperatura_final = 0.95; // Temperatura por defecto para asegurar máxima creatividad
        
        // SIEMPRE forzamos el SYS_LLM
        $stmt_llm = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND categoria = LOWER(categoria) = 'sys_llm' AND activo = 1 LIMIT 1");
        $modelo_base = $stmt_llm ? $stmt_llm->fetchColumn() : false;
        if (!$modelo_base) {
            $stmt_fb = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND activo = 1 LIMIT 1");
            $modelo_base = $stmt_fb ? $stmt_fb->fetchColumn() : false;
        }
        
        if (empty($modelo_base)) { echo json_encode(['error' => __('err_surprise_no_sys_llm')]); exit(); }
        
        $modelo_dado = $modelo_base;

        if (!empty($resultado_db['parametros'])) {
            $json_params = json_decode($resultado_db['parametros'], true);
            // ✅ Respetamos la temperatura de la BD si el usuario la ha configurado ahí
            if (isset($json_params['temperature'])) $temperatura_final = (float)$json_params['temperature'];
            if (isset($json_params['model']) && !empty($json_params['model'])) $modelo_dado = $json_params['model'];
        }

        // Buscamos si hay regla específica de keep_alive en la BD (con try-catch)
        $ka_db = null;
        try {
            $stmt_ka = $pdo->prepare("SELECT keep_alive FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1");
            $stmt_ka->execute([$modelo_dado]);
            $ka_db = $stmt_ka->fetchColumn();
        } catch (Exception $e) {}

        // FALLBACK: Al ser utilidad para generar imagen, liberamos la memoria (0)
        $keep_alive_val = (!empty($ka_db)) ? trim($ka_db) : 0;

        // 🚀 PAYLOAD ÚNICO CON INYECCIÓN DE CAOS
        $payload = [
            "model" => $modelo_dado, 
            "messages" => [ ["role" => "system", "content" => $sys], ["role" => "user", "content" => $usr] ], 
            "stream" => false, 
            "keep_alive" => $keep_alive_val, 
            "options" => [ 
                "temperature" => $temperatura_final, 
                "top_p" => 0.95,            
                "top_k" => 80,              
                "repeat_penalty" => 1.3,   
                "seed" => rand(1, 2147483647) 
            ]
        ];
		
		if (function_exists('protegerPayloadOllamaVram')) protegerPayloadOllamaVram($payload);
        
        $ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/chat");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); curl_setopt($ch, CURLOPT_TIMEOUT, 180); 
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload)); curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $api_res = curl_exec($ch);
        
        if ($api_res === false) { echo json_encode(['error' => __('err_surprise_ollama_off')]); exit(); }
        
        $result_data = json_decode($api_res, true);

        if (isset($result_data['message']['content'])) {
            $raw = $result_data['message']['content'];
            $clean = preg_replace('/<think>.*?<\/think>/is', '', $raw);
            if ($clean === null) $clean = $raw;
            if (empty(trim($clean))) $clean = trim(strip_tags($raw)); 
            
            // Texto de salida final limpio
            $texto_final = trim(str_replace('"', '', $clean));
			
			// Opcional para depurar los prompts (comentar con // al terminar)
            //$texto_final .= ', small clean text in the bottom corner reading "' . $resultado_db['titulo'] . '"';
            
            echo json_encode(['success' => true, 'prompt' => $texto_final]);
        } else {
            $err = $result_data['error'] ?? __('err_surprise_empty');
            echo json_encode(['error' => is_string($err) ? $err : json_encode($err)]);
        }
        exit();
    } catch (Throwable $e) {
        echo json_encode(['error' => __('err_internal') . ': ' . $e->getMessage() . ' ' . __('err_line') . ' ' . $e->getLine()]);
        exit();
    }
}

// ==============================================================================
// --- HELPERS INTERNOS: ESCÁNER Y MINIATURAS DE WILDCARDS ---
// ==============================================================================
function buscarThumbWildcard($wc_path, $local_thumbs_dir, $comfy_wc_dir, $yaml_dir = '') {
    $exts = ['webp', 'png', 'jpg', 'jpeg'];
    $wc_clean = ltrim(str_replace('\\', '/', $wc_path), '/');

    // 1. Carpeta propia de la app: wildcards_thumbs/ (carga directa HTTP, sin PHP)
    if (is_dir($local_thumbs_dir)) {
        foreach ($exts as $ext) {
            $cand = $local_thumbs_dir . '/' . $wc_clean . '.' . $ext;
            if (is_file($cand)) {
                $url_rel = implode('/', array_map('rawurlencode', explode('/', $wc_clean . '.' . $ext)));
                return 'wildcards_thumbs/' . $url_rel . '?v=' . filemtime($cand);
            }
        }
    }

    // 2. Miniaturas incluidas en packs dentro de ComfyUI (thumbnails/... o junto al YAML)
    $bases_busqueda = [];
    if ($yaml_dir !== '' && is_dir($yaml_dir . '/thumbnails')) $bases_busqueda[] = $yaml_dir . '/thumbnails';
    if ($yaml_dir !== '' && is_dir(dirname($yaml_dir) . '/thumbnails')) $bases_busqueda[] = dirname($yaml_dir) . '/thumbnails';
    if ($comfy_wc_dir !== '' && is_dir($comfy_wc_dir . '/thumbnails')) $bases_busqueda[] = $comfy_wc_dir . '/thumbnails';
    if ($yaml_dir !== '' && is_dir($yaml_dir)) $bases_busqueda[] = $yaml_dir;

    $comfy_real = $comfy_wc_dir ? realpath($comfy_wc_dir) : false;
    if ($comfy_real) {
        foreach (array_unique($bases_busqueda) as $base) {
            foreach ($exts as $ext) {
                $cand = $base . '/' . $wc_clean . '.' . $ext;
                if (is_file($cand)) {
                    $real_cand = realpath($cand);
                    if ($real_cand && strpos($real_cand, $comfy_real) === 0) {
                        $rel = ltrim(str_replace('\\', '/', substr($real_cand, strlen($comfy_real))), '/');
                        return 'procesar.php?action=get_wildcard_thumb&f=' . rawurlencode($rel);
                    }
                }
            }
        }
    }

    return '';
}

function parsearYamlWildcards($filepath) {
    $lineas = @file($filepath, FILE_IGNORE_NEW_LINES);
    if (!$lineas) return [];

    $stack = [];
    $nodos = [];       // path => ['sample' => string, 'has_items' => bool]
    $last_path = '';

    foreach ($lineas as $raw) {
        $trim = trim($raw);
        if ($trim === '' || $trim[0] === '#') continue;

        // Línea de elemento de lista ("- prompt..." tanto sangrada como en columna 0)
        if (preg_match('/^[ \t]*-\s+(.+)$/', $raw, $m)) {
            if ($last_path !== '') {
                $nodos[$last_path]['has_items'] = true;
                if ($nodos[$last_path]['sample'] === '') {
                    $txt = trim($m[1], " \t\r\n\"'");
                    $nodos[$last_path]['sample'] = $txt;
                }
            }
            continue;
        }

        // Clave YAML multinivel ("clave:" o "  sub_clave:")
        if (preg_match('/^([ \t]*)([^:#][^:]*?):\s*(?:#.*)?$/', $raw, $m)) {
            $indent = strlen(str_replace("\t", '  ', $m[1]));
            $key = trim($m[2], " \t\"'");
            if ($key === '') continue;

            while (!empty($stack) && end($stack)['indent'] >= $indent) {
                array_pop($stack);
            }
            $stack[] = ['indent' => $indent, 'key' => $key];
            $path = implode('/', array_column($stack, 'key'));

            if (!isset($nodos[$path])) {
                $nodos[$path] = ['sample' => '', 'has_items' => false];
            }
            $last_path = $path;
        }
    }

    // Devolvemos solo las ramas hoja con elementos (evita carpetas vacías intermedias)
    $resultado = [];
    foreach ($nodos as $path => $info) {
        if ($info['has_items']) {
            $resultado[$path] = $info['sample'];
        }
    }
    if (empty($resultado)) {
        foreach ($nodos as $path => $info) {
            $resultado[$path] = $info['sample'];
        }
    }
    return $resultado;
}

if ($action === 'get_wildcards') {
    $items_map = []; // path => ['name', 'group', 'thumb', 'sample', 'source']
    $local_thumbs_dir = __DIR__ . '/../wildcards_thumbs';

    $comfy_base = defined('COMFY_MODELS_DIR') ? dirname(rtrim(COMFY_MODELS_DIR, '/\\')) : 'C:/ComfyUI';
    $comfy_wildcards_dir = $comfy_base . '/custom_nodes/comfyui-dynamicprompts/wildcards';

    // 1. CARPETA LOCAL (.txt clásicos de Garty's Architect)
    $wildcards_dir_local = __DIR__ . '/../wildcards';
    if (is_dir($wildcards_dir_local)) {
        foreach (scandir($wildcards_dir_local) as $item) {
            if (strtolower(pathinfo($item, PATHINFO_EXTENSION)) === 'txt') {
                $name = basename($item, '.txt');
                $sample = '';
                $lineas = @file($wildcards_dir_local . '/' . $item, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                if ($lineas) {
                    foreach ($lineas as $l) {
                        $l = trim($l);
                        if ($l !== '' && $l[0] !== '#') { $sample = $l; break; }
                    }
                }
                $items_map[$name] = [
                    'name'   => $name,
                    'group'  => 'Local (.txt)',
                    'thumb'  => buscarThumbWildcard($name, $local_thumbs_dir, $comfy_wildcards_dir),
                    'sample' => $sample,
                    'source' => 'local'
                ];
            }
        }
    }

    // 2. CARPETA COMFYUI DYNAMIC PROMPTS (.txt y .yaml multinivel)
    if (is_dir($comfy_wildcards_dir)) {
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($comfy_wildcards_dir, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isDir()) continue;

                $ext = strtolower($file->getExtension());
                $ruta_relativa = ltrim(str_replace('\\', '/', str_replace($comfy_wildcards_dir, '', $file->getPathname())), '/');
                $yaml_dir = dirname($file->getPathname());

                if ($ext === 'txt') {
                    $name = preg_replace('/\.txt$/i', '', $ruta_relativa);
                    $sample = '';
                    $lineas = @file($file->getPathname(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    if ($lineas) {
                        foreach ($lineas as $l) {
                            $l = trim($l);
                            if ($l !== '' && $l[0] !== '#') { $sample = $l; break; }
                        }
                    }
                    $partes = explode('/', $name);
                    $grupo = (count($partes) > 1) ? $partes[0] : 'ComfyUI (.txt)';
                    $items_map[$name] = [
                        'name'   => $name,
                        'group'  => $grupo,
                        'thumb'  => buscarThumbWildcard($name, $local_thumbs_dir, $comfy_wildcards_dir, $yaml_dir),
                        'sample' => $sample,
                        'source' => 'comfy'
                    ];
                } elseif ($ext === 'yaml' || $ext === 'yml') {
                    $parsed = parsearYamlWildcards($file->getPathname());
                    foreach ($parsed as $name => $sample) {
                        $partes = explode('/', $name);
                        $grupo = $partes[0];
                        $items_map[$name] = [
                            'name'   => $name,
                            'group'  => $grupo,
                            'thumb'  => buscarThumbWildcard($name, $local_thumbs_dir, $comfy_wildcards_dir, $yaml_dir),
                            'sample' => $sample,
                            'source' => 'yaml'
                        ];
                    }
                }
            }
        } catch (Exception $e) {}
    }

    ksort($items_map, SORT_NATURAL | SORT_FLAG_CASE);

    // 3. MODELOS DISPONIBLES PARA AUTO-MINIATURAS (SYS_REFINER primero, luego SD15/SDXL)
    $thumb_models = [];
    try {
        $stmtM = $pdo->query("
            SELECT * FROM modelos_ia
            WHERE activo = 1 AND LOWER(motor) != 'ollama'
              AND LOWER(categoria) IN ('sys_refiner', 'sd15', 'sdxl')
            ORDER BY CASE
                WHEN LOWER(categoria) = 'sys_refiner' THEN 0
                WHEN LOWER(categoria) = 'sd15' THEN 1
                ELSE 2
            END, nombre_archivo ASC
        ");
        while ($row = $stmtM->fetch(PDO::FETCH_ASSOC)) {
            $cat = strtolower($row['categoria'] ?? '');
            $file = $row['nombre_archivo'] ?? '';
            if ($file === '') continue;
            $label = $row['nombre_visible'] ?? $row['nombre'] ?? $row['titulo'] ?? basename($file);
            $tag = ($cat === 'sys_refiner') ? 'SYS_REFINER ⚡' : strtoupper($cat);
            $thumb_models[] = [
                'file'  => $file,
                'label' => "[{$tag}] {$label}",
                'cat'   => $cat
            ];
        }
    } catch (Exception $e) {}

    echo json_encode([
        'wildcards'    => array_keys($items_map),   // Retrocompatibilidad
        'items'        => array_values($items_map), // Nuevo formato enriquecido
        'thumb_models' => $thumb_models
    ]);
    exit();
}

// ==============================================================================
// --- ACCIÓN: GENERADOR AUTOMÁTICO DE MINIATURAS PARA WILDCARDS ---
// ==============================================================================
if ($action === 'generar_thumb_wildcard') {
    $wc_name   = ltrim(str_replace('\\', '/', trim((string)($_POST['wildcard'] ?? ''))), '/');
    $sample    = trim((string)($_POST['sample'] ?? ''));
    $template  = trim((string)($_POST['template'] ?? '{item}'));
    $ckpt_req  = trim((string)($_POST['model_file'] ?? ''));

    if ($wc_name === '' || strpos($wc_name, '..') !== false) {
        echo json_encode(['error' => __('err_wild_invalid_name')]); exit(); // <-- CAMBIO 1
    }

    // Validamos el checkpoint contra la BD (priorizando SYS_REFINER si no viene especificado)
    $model_row = null;
    try {
        if ($ckpt_req !== '') {
            $st = $pdo->prepare("SELECT nombre_archivo, LOWER(categoria) AS cat FROM modelos_ia WHERE nombre_archivo = ? AND activo = 1 LIMIT 1");
            $st->execute([$ckpt_req]);
            $model_row = $st->fetch(PDO::FETCH_ASSOC);
        }
        if (!$model_row) {
            $st = $pdo->query("SELECT nombre_archivo, LOWER(categoria) AS cat FROM modelos_ia WHERE activo = 1 AND LOWER(categoria) IN ('sys_refiner', 'sd15', 'sdxl') ORDER BY CASE WHEN LOWER(categoria) = 'sys_refiner' THEN 0 WHEN LOWER(categoria) = 'sd15' THEN 1 ELSE 2 END LIMIT 1");
            $model_row = $st->fetch(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {}

    if (!$model_row || empty($model_row['nombre_archivo'])) {
        echo json_encode(['error' => __('err_wild_no_ckpt')]); exit(); // <-- CAMBIO 2
    }

    $ckpt_name = $model_row['nombre_archivo'];
    $es_sdxl   = ($model_row['cat'] === 'sdxl');
    $res_px    = $es_sdxl ? 768 : 512;

    // Construimos el prompt limpio sustituyendo {item}
    $item_text = ($sample !== '') ? $sample : str_replace(['/', '_', '-'], ', ', $wc_name);
    // Eliminamos comodines anidados __algo__ para no confundir al checkpoint
    $item_text = trim(preg_replace('/__[^_]+__/', '', $item_text), " ,\t\n\r");
    if ($item_text === '') $item_text = basename($wc_name);

    $prompt_final = (stripos($template, '{item}') !== false)
        ? str_ireplace('{item}', $item_text, $template)
        : trim($template . ', ' . $item_text, ', ');

    // Grafo mínimo ultrarrápido de ComfyUI (no ensucia BD ni galería)
    $workflow = [
        "1" => ["inputs" => ["ckpt_name" => $ckpt_name], "class_type" => "CheckpointLoaderSimple"],
        "2" => ["inputs" => ["text" => $prompt_final, "clip" => ["1", 1]], "class_type" => "CLIPTextEncode"],
        "3" => ["inputs" => ["text" => "text, watermark, signature, blurry, low quality, worst quality, deformed", "clip" => ["1", 1]], "class_type" => "CLIPTextEncode"],
        "4" => ["inputs" => ["width" => $res_px, "height" => $res_px, "batch_size" => 1], "class_type" => "EmptyLatentImage"],
        "5" => [
            "inputs" => [
                "seed" => random_int(1, 2147483647),
                "steps" => 15,
                "cfg" => 6.5,
                "sampler_name" => "dpmpp_2m",
                "scheduler" => "karras",
                "denoise" => 1.0,
                "model" => ["1", 0],
                "positive" => ["2", 0],
                "negative" => ["3", 0],
                "latent_image" => ["4", 0]
            ],
            "class_type" => "KSampler"
        ],
        "6" => ["inputs" => ["samples" => ["5", 0], "vae" => ["1", 2]], "class_type" => "VAEDecode"],
        "7" => ["inputs" => ["images" => ["6", 0]], "class_type" => "PreviewImage"]
    ];

    $ch = curl_init(rtrim(COMFY_URL, '/') . '/prompt');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['prompt' => $workflow]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $resp = curl_exec($ch);
    curl_close($ch);

    $dec = $resp ? json_decode($resp, true) : null;
    $prompt_id = $dec['prompt_id'] ?? '';
    if ($prompt_id === '') {
        $err_comfy = $dec['error']['message'] ?? __('err_wild_no_ticket'); // <-- CAMBIO 3
        echo json_encode(['error' => $err_comfy]); exit();
    }

    // Espera activa corta hasta recoger la imagen (máx. 90 s)
    $img_info = null;
    $inicio = time();
    while ((time() - $inicio) < 90) {
        usleep(400000); // 0.4 s
        $chH = curl_init(rtrim(COMFY_URL, '/') . '/history/' . rawurlencode($prompt_id));
        curl_setopt($chH, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chH, CURLOPT_TIMEOUT, 5);
        $rawH = curl_exec($chH);
        curl_close($chH);

        $hist = $rawH ? json_decode($rawH, true) : null;
        if (isset($hist[$prompt_id]['outputs']['7']['images'][0])) {
            $img_info = $hist[$prompt_id]['outputs']['7']['images'][0];
            break;
        }
        if (isset($hist[$prompt_id]['status']['status_str']) && $hist[$prompt_id]['status']['status_str'] === 'error') {
            echo json_encode(['error' => __('err_wild_comfy_err')]); exit(); // <-- CAMBIO 4
        }
    }

    if (!$img_info) {
        echo json_encode(['error' => __('err_wild_timeout')]); exit(); // <-- CAMBIO 5
    }

    // Descargamos la imagen desde ComfyUI
    $view_url = rtrim(COMFY_URL, '/') . '/view?' . http_build_query([
        'filename'  => $img_info['filename'],
        'subfolder' => $img_info['subfolder'] ?? '',
        'type'      => $img_info['type'] ?? 'output'
    ]);
    $chV = curl_init($view_url);
    curl_setopt($chV, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chV, CURLOPT_TIMEOUT, 15);
    $bin = curl_exec($chV);
    curl_close($chV);

    if (!$bin) {
        echo json_encode(['error' => __('err_wild_download_fail')]); exit(); // <-- CAMBIO 6
    }

    // Guardamos en wildcards_thumbs/ redimensionada a 256x256 WebP ligero
    $dest_dir = __DIR__ . '/../wildcards_thumbs/' . dirname($wc_name);
    if (!is_dir($dest_dir)) @mkdir($dest_dir, 0775, true);

    $ext_final = (function_exists('imagewebp')) ? 'webp' : 'png';
    $dest_file = __DIR__ . '/../wildcards_thumbs/' . $wc_name . '.' . $ext_final;

    $guardado = false;
    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring($bin);
        if ($src) {
            $sw = imagesx($src); $sh = imagesy($src);
            $lado = min($sw, $sh);
            $sx = (int)(($sw - $lado) / 2);
            $sy = (int)(($sh - $lado) / 2);
            $dst = imagecreatetruecolor(256, 256);
            imagecopyresampled($dst, $src, 0, 0, $sx, $sy, 256, 256, $lado, $lado);
            $guardado = ($ext_final === 'webp') ? @imagewebp($dst, $dest_file, 82) : @imagepng($dst, $dest_file, 6);
            imagedestroy($src);
            imagedestroy($dst);
        }
    }
    if (!$guardado) {
        $ext_final = 'png';
        $dest_file = __DIR__ . '/../wildcards_thumbs/' . $wc_name . '.png';
        file_put_contents($dest_file, $bin);
    }

    $url_rel = implode('/', array_map('rawurlencode', explode('/', $wc_name . '.' . $ext_final)));
    echo json_encode([
        'success' => true,
        'thumb'   => 'wildcards_thumbs/' . $url_rel . '?v=' . time(),
        'prompt'  => $prompt_final
    ]);
    exit();
}

if ($action === 'get_ollama_models') {
    $url = "http://" . LLM_IP . ":" . LLM_PORT . "/api/tags";
    $ch = curl_init($url); curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $res = curl_exec($ch);
    $models = [];
    if ($res) {
        $data = json_decode($res, true);
        if (isset($data['models'])) {
            foreach ($data['models'] as $m) { $models[] = $m['name']; }
            sort($models, SORT_NATURAL | SORT_FLAG_CASE);
        }
    } else { error_log(__('log_err_ollama_curl') . ": " . curl_error($ch)); }
    echo json_encode(['models' => $models]);
    exit();
}

// ==============================================================================
// --- MÓDULO: MONITOR DE SISTEMA EN TIEMPO REAL (VRAM, OLLAMA, COMFYUI) ---
// ==============================================================================

if ($action === 'liberar_modelo_ollama') {
    $modelo = trim($_POST['modelo'] ?? '');
    if (!empty($modelo)) {
        // Rescatamos tu constante dinámica o caemos al puerto por defecto
        $puerto = defined('LLM_PORT') ? LLM_PORT : '11434';
        
        // keep_alive: 0 es la orden nativa de Ollama para descargar de la VRAM
        $payload = ["model" => $modelo, "keep_alive" => 0];
        
        $ch = curl_init("http://" . LLM_IP . ":" . $puerto . "/api/generate");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true); // <-- CRÍTICO: Forzamos envío por POST
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        
        curl_exec($ch);
        $ch = null;
    }
    echo json_encode(['success' => true]);
    exit();
}

if ($action === 'get_system_stats') {
    session_write_close(); 
    $stats = ['ollama' => null, 'comfy_queue' => null, 'comfy_sys' => null];

    // Array de peticiones
    $requests = [
        'ollama'      => "http://" . LLM_IP . ":" . LLM_PORT . "/api/ps",
        'comfy_queue' => COMFY_URL . "/queue",
        'comfy_sys'   => COMFY_URL . "/system_stats"
    ];

    // Iniciamos cURL múltiple para consultar a la vez y no bloquearnos
    $mh = curl_multi_init();
    $handles = [];

    foreach ($requests as $key => $url) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2); // Máximo 2 segundos por intento
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
    }

    // Ejecutar todas las peticiones en paralelo
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh);
    } while ($running > 0);

    // Recoger los resultados
    foreach ($handles as $key => $ch) {
        $res = curl_multi_getcontent($ch);
        if ($res) {
            $stats[$key] = json_decode($res, true);
        }
        curl_multi_remove_handle($mh, $ch);
        $ch = null;
    }
    curl_multi_close($mh);
	
	// 👇 NUEVO: Consultar temperatura y uso del procesador a NVIDIA 👇
    $nvidia_stats = shell_exec('nvidia-smi --query-gpu=temperature.gpu,utilization.gpu --format=csv,noheader,nounits 2>nul');
    if ($nvidia_stats) {
        $valores = explode(',', trim($nvidia_stats));
        if (count($valores) >= 2) {
            $stats['gpu_extra'] = [
                'temp' => (int) trim($valores[0]),
                'util' => (int) trim($valores[1])
            ];
        }
    }
    // 👆 HASTA AQUÍ 👆

    echo json_encode($stats);
    exit();
}

// ==============================================================================
// --- ACCIÓN: LIBRERÍA DE EMBEDDINGS ---
// ==============================================================================
if ($action === 'get_embeddings') {
    $comfy_base = defined('COMFY_MODELS_DIR') ? dirname(rtrim(COMFY_MODELS_DIR, '/\\')) : 'C:/ComfyUI';
    $embeddings_dir = $comfy_base . '/models/embeddings';
    
    $files = [];

    if (is_dir($embeddings_dir)) {
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($embeddings_dir));
            foreach ($iterator as $file) {
                if ($file->isDir()) continue;
                
                $ext = strtolower($file->getExtension());
                // Solo leemos archivos binarios de embeddings, ignoramos los .json
                if ($ext === 'pt' || $ext === 'safetensors' || $ext === 'ckpt') {
                    // Extraemos la ruta relativa para saber en qué subcarpeta está
                    $ruta_relativa = str_replace('\\', '/', str_replace($embeddings_dir . DIRECTORY_SEPARATOR, '', $file->getPathname()));
                    $ruta_relativa = ltrim($ruta_relativa, '/');
                    
                    // Separamos la carpeta (si la hay) del nombre del archivo
                    $partes = explode('/', $ruta_relativa);
                    $nombre_archivo = array_pop($partes);
                    $carpeta = empty($partes) ? 'Raíz' : implode('/', $partes);
                    
                    // Quitamos la extensión al nombre para que el botón quede limpio
                    $nombre_limpio = preg_replace('/\.(pt|safetensors|ckpt)$/i', '', $nombre_archivo);
                    
                    if (!isset($files[$carpeta])) {
                        $files[$carpeta] = [];
                    }
                    $files[$carpeta][] = $nombre_limpio;
                }
            }
        } catch (Exception $e) {
            // Silenciamos posibles errores de permisos
        }
    }

    // Ordenamos las carpetas alfabéticamente (dejando "Raíz" al principio si es posible)
    ksort($files);
    foreach ($files as $carpeta => &$lista_archivos) {
        sort($lista_archivos);
    }

    echo json_encode(['embeddings' => $files]);
    exit();
}

?>