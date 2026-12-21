<?php
// ==============================================================================
// --- AUTO-ARQUITECTO (V3): ENRUTAMIENTO POR ID (BLINDAJE ABSOLUTO) ---
// ==============================================================================
if (!defined('COMFY_URL')) exit;

global $pdo;

$idea = trim($_POST['idea'] ?? '');
if (empty($idea)) {
    echo json_encode(['error' => __('err_falta_idea') ?? 'La idea está vacía.']);
    exit;
}

// 1. OBTENER MODELOS ACTIVOS Y SUS ETIQUETAS DE LA BASE DE DATOS (excluyendo SeedVR2)
try {
    $stmt =$pdo->query("SELECT id, nombre_archivo, categoria, tags_uso FROM modelos_ia WHERE activo = 1 AND LOWER(categoria) IN ('sd15', 'sdxl', 'flux', 'video') AND LOWER(nombre_archivo) NOT LIKE '%seedvr2%'");
    $modelos_db =$stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo json_encode(['error' => __('err_db_query') ?? 'Error leyendo la base de datos.']);
    exit;
}

if (empty($modelos_db)) {
    echo json_encode(['error' => __('err_no_graphic_models') ?? 'No hay modelos gráficos activos en la base de datos.']);
    exit;
}

// 2. CONSTRUIR LISTA NUMERADA PARA EL LLM
$contexto_modelos = "";
$fallback_modelo = $modelos_db[0];$encontrado_flux = false;

foreach ($modelos_db as $m) {$tags = !empty(trim((string)$m['tags_uso'])) ? trim((string)$m['tags_uso']) : 'general purpose, any style';
    $contexto_modelos .= "- ID: {$m['id']} | Category: {$m['categoria']} | Specialty: {$tags}\n";

    if (strtolower($m['categoria']) === 'flux' && !$encontrado_flux) {
        $fallback_modelo =$m;
        $encontrado_flux = true;
    }
}

// 3. BUSCAR EL MOTOR LLM ACTIVO EN LA BD Y SU KEEP_ALIVE
$stmt_llm =$pdo->query("SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE activo = 1 AND motor = 'ollama' AND LOWER(categoria) = 'sys_llm' LIMIT 1");
$row_llm =$stmt_llm->fetch(PDO::FETCH_ASSOC);

if (!$row_llm || empty($row_llm['nombre_archivo'])) {
    $stmt_fb =$pdo->query("SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE activo = 1 AND motor = 'ollama' LIMIT 1");
    $row_llm =$stmt_fb->fetch(PDO::FETCH_ASSOC);
}

if (!$row_llm || empty($row_llm['nombre_archivo'])) {
    echo json_encode(['error' => __('err_no_sys_llm_active') ?? 'Error: No hay ningún modelo de texto (Ollama) activo en el sistema.']);
    exit;
}

$llm_model =$row_llm['nombre_archivo'];
$ka_raw = (isset($row_llm['keep_alive']) && trim((string)$row_llm['keep_alive']) !== '') ? trim((string)$row_llm['keep_alive']) : '0';
if ($ka_raw === '0' || $ka_raw === 0)$keep_alive_val = 0;
elseif ($ka_raw === '-1' || $ka_raw === -1)$keep_alive_val = -1;
elseif (is_numeric($ka_raw)) $keep_alive_val =$ka_raw . 'm';
else $keep_alive_val =$ka_raw;

// 4. PROMPT MAESTRO (Alineado con las proporciones reales de panel_principal.php)
$system_prompt = "You are an expert AI routing system.
Analyze the USER PROMPT and match it with the best model from the MODELS LIST based on its 'Specialty'.

MODELS LIST:
{$contexto_modelos}

USER PROMPT: \"{$idea}\"

RULES:
1. Select the single best 'ID' from the list that matches the user's request.
2. Determine the best proportion based on the subject: '1024x1024' (square/logos/products), '896x1152' (portraits/vertical), or '1344x768' (landscapes/cinematic/horizontal).
3. Output ONLY a valid JSON object. No markdown, no greetings, no explanations.

EXAMPLE OUTPUT:
{
  \"id_modelo\": 5,
  \"proporcion\": \"1024x1024\"
}";

// 5. PETICIÓN A OLLAMA
$payload_auto = [
    'model' => $llm_model,
    'prompt' => $system_prompt,
    'stream' => false,
    'format' => 'json',
    'keep_alive' => $keep_alive_val,
    'options' => ['temperature' => 0.0]
];
$en_cpu = function_exists('protegerPayloadOllamaVram') && protegerPayloadOllamaVram($payload_auto);

$ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/generate");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_TIMEOUT, $en_cpu ? 90 : 45);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload_auto));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$res = curl_exec($ch);$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);$ch = null;

// 6. EXTRACCIÓN DEL ID Y PROPORCIÓN
$id_elegido = null;
$proporcion_elegida = "1024x1024";
$raw_json = "";

if ($http_code === 200 &&$res) {
    $llm_response = json_decode($res, true);
    if (isset($llm_response['response'])) {
        $raw_json = preg_replace('/<think>[\s\S]*?<\/think>/i', '', (string)$llm_response['response']);
        if (preg_match('/\{[\s\S]*\}/', $raw_json,$matches)) {
            $datos_json = json_decode($matches[0], true);
            if (isset($datos_json['id_modelo'])) $id_elegido = intval($datos_json['id_modelo']);
            if (!empty($datos_json['proporcion'])) {
                $prop_tmp = trim((string)$datos_json['proporcion']);
                if ($prop_tmp === '1152x896')$prop_tmp = '1344x768';
                if (in_array($prop_tmp, ['1024x1024', '896x1152', '1344x768'], true)) {
                    $proporcion_elegida =$prop_tmp;
                }
            }
        }
    }
}

// 7. BÚSQUEDA DEL MODELO EN LA BD Y RECONSTRUCCIÓN PARA EL FRONTEND
$modelo_final =$fallback_modelo;
$uso_fallback = true;

if ($id_elegido !== null) {
    foreach ($modelos_db as$m) {
        if ($m['id'] ==$id_elegido) {
            $modelo_final =$m;
            $uso_fallback = false;
            break;
        }
    }
}

$cat_map = ['sd15' => '[SD15]', 'sdxl' => '[SDXL]', 'flux' => '[NATURAL_IMAGE]', 'video' => '[VIDEO]'];$cat_frontend = $cat_map[strtolower($modelo_final['categoria'])] ?? '[NATURAL_IMAGE]';

$reglas = [
    "categoria" => $cat_frontend,
    "modelo_keyword" => strtolower($modelo_final['categoria']),
    "modelo_exacto" => $modelo_final['nombre_archivo'],
    "modelo_id" => $modelo_final['id'],
    "proporcion" => $proporcion_elegida
];

// 8. LOG ESPÍA (DEBUG)
$debug_info = "--- NUEVA CONSULTA AUTO-ARQUITECTO (V3) ---\n";
$debug_info .= "FECHA: " . date("Y-m-d H:i:s") . "\n";
$debug_info .= "IDEA USUARIO: $idea\n\n";
$debug_info .= "RESPUESTA CRUDA DEL LLM:\n$raw_json\n\n";
if ($uso_fallback) {$debug_info .= "⚠ ERROR. SE USÓ FALLBACK. EL LLM NO DEVOLVIÓ UN ID VÁLIDO.\n";
} else {
    $debug_info .= "✅ ID $id_elegido MAPEADO CORRECTAMENTE AL MODELO: " . $modelo_final['nombre_archivo'] . "\n";
}
$debug_info .= print_r($reglas, true) . "\n=====================================\n\n";
@file_put_contents(__DIR__ . '/../debug_arquitecto.txt', $debug_info, FILE_APPEND);

// 9. ENVÍO DE ORDEN AL FRONTEND
echo json_encode([
    'success' => true,
    'reglas' => $reglas
]);
exit;