<?php
// ==============================================================================
// --- MÓDULO VISIÓN: MICROSERVICIO PARA HERRAMIENTAS INTERNAS (ControlNet/IP-Adapter) ---
// ==============================================================================

if ($action === 'vision_extract') {
    $base64_image = $_POST['image'] ?? '';
    $selector_ctx = trim((string)($_POST['selector'] ?? ''));

    if (empty($base64_image)) {
        echo json_encode(['error' => __('err_no_image_received')]);
        exit();
    }

    try {
        $stmtModel = $pdo->prepare("SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE LOWER(categoria) = 'sys_vision' AND activo = 1 LIMIT 1");
        $stmtModel->execute();
        $rowModel = $stmtModel->fetch(PDO::FETCH_ASSOC);

        if (!$rowModel || empty($rowModel['nombre_archivo'])) {
            echo json_encode(['error' => __('err_no_vision_model_db')]);
            exit();
        }

        $visionModel = $rowModel['nombre_archivo'];

        $ka_raw = (isset($rowModel['keep_alive']) && trim((string)$rowModel['keep_alive']) !== '') ? trim((string)$rowModel['keep_alive']) : '0';
        if ($ka_raw === '0' || $ka_raw === 0) $keep_alive_val = 0;
        elseif ($ka_raw === '-1' || $ka_raw === -1) $keep_alive_val = -1;
        elseif (is_numeric($ka_raw)) $keep_alive_val = $ka_raw . 'm';
        else $keep_alive_val = $ka_raw;

    } catch (PDOException $e) {
        echo json_encode(['error' => __('err_db_query') . ' ' . $e->getMessage()]);
        exit();
    }

    $es_lenguaje_natural = in_array($selector_ctx, ['[NATURAL_IMAGE]', '[VIDEO]'], true);

    $promptVis = $es_lenguaje_natural
        ? "Describe this image in 1 or 2 concise, objective English sentences focusing on subject, pose, lighting, and visual style. Do not use introductory phrases, markdown, or labels."
        : "Analyze this image and describe it using only a comma-separated list of highly descriptive English keywords. Focus on subjects, style, and composition. Do not use full sentences, and DO NOT use any prefixes or labels like [REFERENCE]: or [PROMPT]:.";

    $data = [
        "model" => $visionModel,
        "prompt" => $promptVis,
        "images" => [$base64_image],
        "stream" => false,
        "keep_alive" => $keep_alive_val,
        "options" => [
            "temperature" => 0.1
        ]
    ];

	if (function_exists('protegerPayloadOllamaVram')) protegerPayloadOllamaVram($data);

    $ch = curl_init('http://' . LLM_IP . ':' . LLM_PORT . '/api/generate');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);
    curl_setopt($ch, CURLOPT_TIMEOUT, 180);

    $respuesta = curl_exec($ch);
    curl_close($ch);

    if ($respuesta) {
        $resultado = json_decode($respuesta, true);
        if (isset($resultado['error'])) {
            echo json_encode(['error' => $resultado['error']]);
        } else {
            $texto_crudo = $resultado['response'] ?? '';
            $texto_limpio = preg_replace('/<think>[\s\S]*?<\/think>/i', '', $texto_crudo);
            $texto_limpio = preg_replace('/^\[.*?\]:\s*/', '', $texto_limpio);
            $texto_limpio = trim($texto_limpio, " \t\n\r\"'");
            echo json_encode(['response' => $texto_limpio]);
        }
    } else {
        echo json_encode(['error' => __('err_php_ollama_conn')]);
    }
    exit();
}
?>