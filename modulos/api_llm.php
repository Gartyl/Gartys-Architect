<?php
/*
 * ==============================================================================
 * --- MÓDULO LLM (Incluido desde procesar.php) ---
 * --- Maneja la Ejecución Directa de Chat y el Arquitecto IA ---
 * ==============================================================================
 */

// Helper interno para obtener el nombre limpio del LLM sin riesgo de romper la ejecución
if (!function_exists('obtenerNombreBonitoLlm')) {
    function obtenerNombreBonitoLlm($pdo, $nombre_archivo, $info_modelo = null) {
        if (is_array($info_modelo)) {
            if (!empty($info_modelo['nombre_visual'])) return $info_modelo['nombre_visual'];
            if (!empty($info_modelo['nombre'])) return $info_modelo['nombre'];
            if (!empty($info_modelo['titulo'])) return $info_modelo['titulo'];
            if (!empty($info_modelo['nombre_visible'])) return $info_modelo['nombre_visible'];
        }
        try {
            $stmt = $pdo->prepare("SELECT nombre_visual FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1");
            $stmt->execute([$nombre_archivo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['nombre_visual'])) {
                return $row['nombre_visual'];
            }
        } catch (Throwable $e) {
            // Silencioso si falla la consulta
        }
        return basename($nombre_archivo);
    }
}

// ==============================================================================
// --- 1. ACCIÓN: EJECUTAR LLM (Ejecución Directa / Redacción) ---
// ==============================================================================
if (isset($_POST['ejecutar_llm']) && $_POST['ejecutar_llm'] === 'true') {
    try {
        $prompt_id = intval($_POST['prompt_id'] ?? 0); 
        $modelo_recibido = !empty($_POST['llm_model']) ? $_POST['llm_model'] : '';
        
        if (empty($modelo_recibido)) {
            $stmt_llm = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND categoria = 'SYS_LLM' AND activo = 1 LIMIT 1");
            $modelo_recibido = $stmt_llm->fetchColumn() ?: ($pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE motor = 'ollama' AND activo = 1 LIMIT 1")->fetchColumn());
        }
        
        if (empty($modelo_recibido)) { echo json_encode(['error' => __('err_no_llm_selected')]); exit(); }
        
        $info_modelo = obtener_info_modelo($modelo_recibido, $pdo, 'ollama');
        $llm_model_selected = $info_modelo['nombre_archivo'];
        
        $prompt_final = trim($_POST['prompt_final'] ?? '');
        $descripcion_original = $_POST['descripcion_original'] ?? $prompt_final;
        $document_text = $_POST['document_text'] ?? null;
        if ($document_text === 'null' || $document_text === 'undefined') $document_text = null;

        // Filtro estricto para evitar enviar imágenes fantasma a modelos sin visión
        $image_data = $_POST['image_data'] ?? null;
        if (!empty($image_data) && strpos(trim($image_data), 'data:image') !== 0) {
            $image_data = null;
        }
        
        $stmtSys = $pdo->prepare("SELECT prompt_texto, parametros FROM personalidades_prompts WHERE tipo = 'sys_prompt_chat' AND idioma = ? AND activo = 1 LIMIT 1");
        $stmtSys->execute([$lang]);
        $rowSys = $stmtSys->fetch(PDO::FETCH_ASSOC);

        $sys_prompt = $rowSys ? $rowSys['prompt_texto'] : "You are a helpful and conversational AI assistant. Your default language is [" . strtoupper($lang) . "]. However, if the user speaks to you in another language, you must reply naturally in that same language.";
        $temp_llm = 0.7;

        if ($rowSys && !empty($rowSys['parametros'])) {
            $json_params = json_decode($rowSys['parametros'], true);
            if (isset($json_params['temperature'])) $temp_llm = (float)$json_params['temperature'];
        }
        
        // --- INYECCIÓN DE REGLAS ESPECÍFICAS DEL MODELO (CHAT DIRECTO) ---
        if (!empty($modelo_recibido)) {
            try {
                $sql = is_numeric($modelo_recibido) ? "SELECT reglas_arquitecto FROM modelos_ia WHERE id = ? LIMIT 1" : "SELECT reglas_arquitecto FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1";
                $stmtReglas = $pdo->prepare($sql);
                $stmtReglas->execute([$modelo_recibido]);
                $reglas_modelo = $stmtReglas->fetchColumn();
                
                if (!empty($reglas_modelo)) {
                    $sys_prompt .= "\n\n[SYSTEM DIRECTIVE FOR THIS SPECIFIC MODEL]:\n" . trim($reglas_modelo);
                }
            } catch (Exception $e) { /* Silencioso */ }
        }

        // ====================================================================
        // 🌐 RAG FRANCOTIRADOR (WIKIPEDIA API + DDG LITE + DEBUGGING)
        // ====================================================================
        $usar_internet = isset($_POST['usar_internet']) && $_POST['usar_internet'] === 'true';
        $contexto_web = "";

        if ($usar_internet && !empty($prompt_final)) {
            $codigo_base = strtolower(substr($lang ?? 'es', 0, 2));
            $excepciones_wiki = ['jp' => 'ja', 'kr' => 'ko', 'cn' => 'zh', 'ca' => 'ca'];
            $idioma_wiki = $excepciones_wiki[$codigo_base] ?? $codigo_base;
            
            $stopwords = ['/h[áa]blame\s+de\s+/i', '/informaci[oó]n\s+(sobre|de)\s+/i', '/qu[ée]\s+es\s+/i', '/dime\s+algo\s+de\s+/i', '/expl[íi]came\s+/i'];
            $termino_limpio = trim(preg_replace($stopwords, '', $prompt_final));
            if (empty($termino_limpio)) $termino_limpio = trim($prompt_final);

            // MOTOR 1: WIKIPEDIA API
            $wiki_search_url = "https://{$idioma_wiki}.wikipedia.org/w/api.php?action=query&list=search&srsearch=" . urlencode($termino_limpio) . "&utf8=&format=json&srlimit=1";
            
            $ch_w = curl_init($wiki_search_url);
            curl_setopt($ch_w, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch_w, CURLOPT_USERAGENT, 'GartysArchitect/1.2 (Local RAG System)');
            curl_setopt($ch_w, CURLOPT_TIMEOUT, 4);
            $res_w = curl_exec($ch_w);
            curl_close($ch_w);

            if ($res_w) {
                $wiki_data = json_decode($res_w, true);
                if (!empty($wiki_data['query']['search'][0]['pageid'])) {
                    $pageid = $wiki_data['query']['search'][0]['pageid'];
                    $wiki_text_url = "https://{$idioma_wiki}.wikipedia.org/w/api.php?action=query&prop=extracts&exsentences=7&explaintext&redirects=1&format=json&pageids={$pageid}";
                    
                    $ch_t = curl_init($wiki_text_url);
                    curl_setopt($ch_t, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch_t, CURLOPT_USERAGENT, 'GartysArchitect/1.2 (Local RAG System)');
                    $res_t = curl_exec($ch_t);
                    curl_close($ch_t);
                    
                    if ($res_t) {
                        $text_data = json_decode($res_t, true);
                        if (isset($text_data['query']['pages'][$pageid]['extract'])) {
                            $extracto = trim($text_data['query']['pages'][$pageid]['extract']);
                            if (strlen($extracto) > 50) {
                                $contexto_web .= "WIKIPEDIA: " . $extracto . "\n\n";
                            }
                        }
                    }
                }
            }

            // MOTOR 2: DUCKDUCKGO LITE
            if (empty($contexto_web)) { 
                $url_ddg = "https://lite.duckduckgo.com/lite/";
                $ch_ddg = curl_init($url_ddg);
                curl_setopt($ch_ddg, CURLOPT_POST, true);
                curl_setopt($ch_ddg, CURLOPT_POSTFIELDS, "q=" . urlencode($prompt_final)); 
                curl_setopt($ch_ddg, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch_ddg, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch_ddg, CURLOPT_TIMEOUT, 5);
                curl_setopt($ch_ddg, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; rv:120.0) Gecko/20100101 Firefox/120.0'); 
                $res_ddg = curl_exec($ch_ddg);
                curl_close($ch_ddg);

                if ($res_ddg) {
                    preg_match_all('/class=[\'"]?result-snippet[\'"]?[^>]*>(.*?)<\//is', $res_ddg, $matches);
                    if (!empty($matches[1])) {
                        $top_resultados = array_slice($matches[1], 0, 4);
                        foreach ($top_resultados as $snippet) {
                            $texto_limpio = html_entity_decode(trim(strip_tags($snippet)), ENT_QUOTES, 'UTF-8');
                            if (strlen($texto_limpio) > 20) {
                                $contexto_web .= "- " . $texto_limpio . "\n";
                            }
                        }
                    }
                }
            }

			// ---------------------------------------------------------
            // 3. CHIVATO DE DEPURACIÓN (Borrar cuando funcione)
            // ---------------------------------------------------------																																
            //file_put_contents(__DIR__ . '/debug_rag.txt', "PROMPT ORIGINAL: {$prompt_final}\nLIMPIADO PARA WIKI: {$termino_limpio}\nRESULTADOS OBTENIDOS:\n" . ($contexto_web ?: "NADA ENCONTRADO"));

			// ---------------------------------------------------------
            // 4. INYECCIÓN DEL CONTEXTO REAL EN EL MODELO
            // ---------------------------------------------------------															
            if (!empty($contexto_web)) {
                $sys_prompt .= "\n\n[REAL-TIME SEARCH RESULTS]\n\"\"\"\n{$contexto_web}\n\"\"\"\n\n[CRITICAL DIRECTIVE]: You are a conversational and helpful assistant. Use the search results above to answer the user's question accurately. Ignore your previous knowledge if it contradicts the search results. Talk naturally directly to the user.";
            }
        }
        // ====================================================================

        $messages = [["role" => "system", "content" => $sys_prompt]];

        if (!empty($image_data)) {
            $base64_clean = preg_replace('#^data:image/[^;]+;base64,#', '', $image_data);
            $user_content = empty($prompt_final) ? __('cmd_analyze_image') : $prompt_final;
            $messages[] = ["role" => "user", "content" => $user_content, "images" => [$base64_clean]];
            $descripcion_original = "[" . __('lbl_attached_image') . "] " . $descripcion_original;
        } elseif (!empty($document_text)) {
            $instruction = empty($prompt_final) ? __('cmd_analyze_doc') : $prompt_final;
            $full_text = __('lbl_doc_content') . ":\n\n---\n" . $document_text . "\n---\n\n" . __('lbl_user_instruction') . ": " . $instruction;
            $messages[] = ["role" => "user", "content" => $full_text]; 
            $descripcion_original = "[" . __('lbl_attached_doc') . "] " . $descripcion_original;
        } else {
            $messages[] = ["role" => "user", "content" => $prompt_final];
        }

        $temp_segura = ($temp_llm < 0.4) ? 0.7 : $temp_llm;
		// Comprobamos si el Frontend nos está pidiendo Streaming														  
        $is_stream = isset($_POST['stream']) && $_POST['stream'] === 'true';

        // --- CONTROL INTELIGENTE DE MEMORIA (VRAM) ---
        $keep_alive_fallback = "10m";
        $ka_raw = (isset($info_modelo['keep_alive']) && trim($info_modelo['keep_alive']) !== '') ? trim($info_modelo['keep_alive']) : $keep_alive_fallback;
        if ($ka_raw === '0' || $ka_raw === 0) $keep_alive_val = 0;
        elseif ($ka_raw === '-1' || $ka_raw === -1) $keep_alive_val = -1;
        elseif (is_numeric($ka_raw)) $keep_alive_val = $ka_raw . 'm';
        else $keep_alive_val = $ka_raw;

        $payload = [
            "model" => $llm_model_selected,
            "messages" => $messages, 
            "stream" => $is_stream, 
            "keep_alive" => $keep_alive_val,
            "options" => [
                "temperature" => $temp_segura,
                "num_ctx" => 8192,
                "num_predict" => 4096
            ]
        ];
		
		if (function_exists('protegerPayloadOllamaVram')) protegerPayloadOllamaVram($payload);
        
        session_write_close();

        $ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/chat");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 0); 
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE)); 
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

        $full_generated_text = "";
        $buffer = "";

        // --- LÓGICA DE STREAMING (FASE 2) ---
        if ($is_stream) {
			// Anulamos el buffer de salida de PHP para que escupa los datos instantáneamente																				  
            if (ob_get_level()) ob_end_clean();
            header('Content-Type: application/x-ndjson');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');

			// Interceptamos los datos a medida que Ollama los genera														 
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($curl, $data) use (&$buffer, &$full_generated_text) {
                $buffer .= $data;
                while (($pos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);
                    
                    if (empty($line)) continue;

                    $decoded = json_decode($line, true);
                    if ($decoded && isset($decoded['message'])) {
                        $raw_content = $decoded['message']['content'] ?? '';
                        $raw_thinking = $decoded['message']['thinking'] ?? '';
                        
                        $chunk = (empty($raw_content) && !empty($raw_thinking)) ? $raw_thinking : $raw_content;
                        $full_generated_text .= $chunk;

                        $decoded['message']['content'] = $chunk;
                        unset($decoded['message']['thinking']);
                        
                        echo json_encode($decoded, JSON_UNESCAPED_UNICODE) . "\n";
                    } else {
                        echo $line . "\n";
                    }
                    flush();
                }
                return strlen($data);
            });
        }

        $api_res = curl_exec($ch);

        if ($api_res === false) { 
            $err_msg = json_encode(['error' => __('err_llm_unresponsive') . ' (cURL: ' . curl_error($ch) . ')']);
            if ($is_stream) { echo $err_msg . "\n"; flush(); exit(); }
            else { echo $err_msg; exit(); }
        }

        // --- NOMBRE LIMPIO DEL MODELO PARA EL HISTORIAL ---
        $nombreLlmBonito = obtenerNombreBonitoLlm($pdo, $llm_model_selected, $info_modelo);
        $meta_json = json_encode([
            'llm_model' => $nombreLlmBonito,
            'Model'     => $nombreLlmBonito,
            'Modo'      => __('lbl_mode_direct')
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        // --- FINALIZACIÓN DEL STREAMING Y GUARDADO EN BBDD ---
        if ($is_stream) {
            $clean = preg_replace('/<think>.*?<\/think>/is', '', $full_generated_text);
            $final_text = trim(preg_replace('/<think>.*/is', '', $clean ?? $full_generated_text));
            if (empty($final_text) && !empty(trim($full_generated_text))) $final_text = trim($full_generated_text);

            $safe_desc = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $descripcion_original);
            $safe_pos = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $prompt_final);
            $new_prompt_id = $prompt_id;

            if (!empty($final_text)) {
                if ($prompt_id > 0) {
                    $stmt_check = $pdo->prepare("SELECT texto_generado, user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata FROM historial_prompts WHERE id = ?");
                    $stmt_check->execute([$prompt_id]);
                    $row_hist = $stmt_check->fetch();

                    if ($row_hist) {
                        if (!empty($row_hist['texto_generado'])) {
                            $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata, texto_generado) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            $stmt_ins->execute([$row_hist['user_id'], $row_hist['modelo'], $row_hist['descripcion_original'], $row_hist['prompt_positivo'], $row_hist['prompt_negativo'], $meta_json, $final_text]);
                            $new_prompt_id = $pdo->lastInsertId();
                        } else {
                            $stmt_upd = $pdo->prepare("UPDATE historial_prompts SET texto_generado = ?, metadata = ? WHERE id = ?");
                            $stmt_upd->execute([$final_text, $meta_json, $prompt_id]);
                        }
                    }
                } else {
                    $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata, texto_generado) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt_ins->execute([$_SESSION['user_id'], '[LLM]', $safe_desc, $safe_pos, '', $meta_json, $final_text]);
                    $new_prompt_id = $pdo->lastInsertId();
                }

                if (function_exists('guardarEmbeddingHistorial') && $new_prompt_id > 0) {
                    guardarEmbeddingHistorial($new_prompt_id, $pdo);
                }
            }
            
            echo json_encode(['new_prompt_id' => $new_prompt_id]) . "\n";
            flush();
            exit();

        } else {
            // --- LÓGICA ORIGINAL POR BLOQUES (Para Retrocompatibilidad) ---
            $res_ollama = json_decode($api_res, true);
            
            if (isset($res_ollama['message'])) {
                $raw_content = $res_ollama['message']['content'] ?? '';
                $raw_thinking = $res_ollama['message']['thinking'] ?? '';
                
                $raw = (empty(trim($raw_content)) && !empty(trim($raw_thinking))) ? $raw_thinking : $raw_content;

                $clean = preg_replace('/<think>.*?<\/think>/is', '', $raw);
                $final_text = trim(preg_replace('/<think>.*/is', '', $clean ?? $raw));
                
                if (empty($final_text) && !empty(trim($raw))) $final_text = trim($raw);

                if (empty($final_text)) {
                    echo json_encode(['error' => __('err_model_empty_response')]);
                    exit();
                }

                $res = ['choices' => [['message' => ['content' => $final_text]]]];
                $safe_desc = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $descripcion_original);
                $safe_pos = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $prompt_final);

                if ($prompt_id > 0) {
                    $stmt_check = $pdo->prepare("SELECT texto_generado, user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata FROM historial_prompts WHERE id = ?");
                    $stmt_check->execute([$prompt_id]);
                    $row_hist = $stmt_check->fetch();

                    if ($row_hist) {
                        if (!empty($row_hist['texto_generado'])) {
                            $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata, texto_generado) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            $stmt_ins->execute([$row_hist['user_id'], $row_hist['modelo'], $row_hist['descripcion_original'], $row_hist['prompt_positivo'], $row_hist['prompt_negativo'], $meta_json, $final_text]);
                            $res['new_prompt_id'] = $pdo->lastInsertId();
                        } else {
                            $stmt_upd = $pdo->prepare("UPDATE historial_prompts SET texto_generado = ?, metadata = ? WHERE id = ?");
                            $stmt_upd->execute([$final_text, $meta_json, $prompt_id]);
                            $res['new_prompt_id'] = $prompt_id;
                        }
                    }
                } else {
                    $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata, texto_generado) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt_ins->execute([$_SESSION['user_id'], '[LLM]', $safe_desc, $safe_pos, '', $meta_json, $final_text]);
                    $res['new_prompt_id'] = $pdo->lastInsertId();
                }

                if (function_exists('guardarEmbeddingHistorial') && !empty($res['new_prompt_id'])) {
                    guardarEmbeddingHistorial($res['new_prompt_id'], $pdo);
                }

                echo json_encode($res, JSON_INVALID_UTF8_SUBSTITUTE);
            } else { 
                echo json_encode(['error' => __('err_llm_format') . ': ' . $api_res]); 
            }
            exit();
        }

    } catch (Throwable $t) {
        file_put_contents(__DIR__ . '/debug_llm_fatal.txt', "Error en ejecutar_llm: " . $t->getMessage() . " en línea " . $t->getLine());
        echo json_encode(['error' => __('err_internal_fatal')]);
        exit();
    }
}

// ==============================================================================
// --- 2. ACCIÓN: ARQUITECTO IA (GENERACIÓN DE PROMPT Y CHAT) ---
// ==============================================================================
if (!empty($action) && $action !== 'generar_prompt') {
    exit();
}

$selector = trim($_POST['selector'] ?? '[LLM]');
$descripcion = trim($_POST['descripcion'] ?? '');
$descripcion = process_dynamic_prompts($descripcion);

$isChat = ($selector === '[CHAT]');

// Filtro estricto para que no se cuele 'null', 'undefined' o basura en image_data / document_text
$image_data = $_POST['image_data'] ?? null;
if (!empty($image_data) && strpos(trim($image_data), 'data:image') !== 0) {
    $image_data = null;
}

$document_text = $_POST['document_text'] ?? null;
if ($document_text === 'null' || $document_text === 'undefined') {
    $document_text = null;
}

$temp_final = 0.7; 

if ($isChat) {
    if (isset($_POST['chat_role']) && $_POST['chat_role'] === 'custom') {
        if (!empty($_POST['custom_role'])) {
            $system_prompt = trim($_POST['custom_role']);
        } else {
            $stmtDef = $pdo->prepare("SELECT prompt_texto, parametros FROM personalidades_prompts WHERE tipo = 'chat_default' AND idioma = ? AND activo = 1 LIMIT 1");
            $stmtDef->execute([$lang]);
            $rowDef = $stmtDef->fetch(PDO::FETCH_ASSOC);
            if (!$rowDef) {
                $stmtDef->execute(['es']);
                $rowDef = $stmtDef->fetch(PDO::FETCH_ASSOC);
            }
            $system_prompt = $rowDef ? $rowDef['prompt_texto'] : "Eres un asistente de Inteligencia Artificial experto.";
            if ($rowDef && !empty($rowDef['parametros'])) {
                $json_params = json_decode($rowDef['parametros'], true);
                if (isset($json_params['temperature'])) $temp_final = (float)$json_params['temperature'];
            }
        }
    } else {
        if (!empty($_POST['chat_role'])) {
            $system_prompt = $_POST['chat_role'];
            $stmtParam = $pdo->prepare("SELECT parametros FROM personalidades_prompts WHERE prompt_texto = ? LIMIT 1");
            $stmtParam->execute([$system_prompt]);
            $param_str = $stmtParam->fetchColumn();
            if (!empty($param_str)) {
                $json_params = json_decode($param_str, true);
                if (isset($json_params['temperature'])) $temp_final = (float)$json_params['temperature'];
            }
        } else {
            $stmtDef = $pdo->prepare("SELECT prompt_texto, parametros FROM personalidades_prompts WHERE tipo = 'chat_default' AND idioma = ? AND activo = 1 LIMIT 1");
            $stmtDef->execute([$lang]);
            $rowDef = $stmtDef->fetch(PDO::FETCH_ASSOC);
            
            if (empty($rowDef['prompt_texto'])) {
                $system_prompt = "You are a helpful and conversational AI assistant. Your default language is [" . strtoupper($lang) . "]. However, if the user speaks to you in another language, you must reply naturally in that same language. NEVER act as a language teacher, do not correct grammar, and do not evaluate the user's text unless explicitly asked to do so.";
            } else {
                $system_prompt = $rowDef['prompt_texto'];
            }
            if ($rowDef && !empty($rowDef['parametros'])) {
                $json_params = json_decode($rowDef['parametros'], true);
                if (isset($json_params['temperature'])) $temp_final = (float)$json_params['temperature'];
            }
        }
    }
} else {
    try {
        $stmtCore = $pdo->prepare("SELECT prompt_texto, parametros FROM personalidades_prompts WHERE tipo = 'core_architect' AND activo = 1 LIMIT 1");
        $stmtCore->execute();
        $coreResult = $stmtCore->fetch(PDO::FETCH_ASSOC);
        
        if ($coreResult && !empty($coreResult['prompt_texto'])) {
            $system_prompt = $coreResult['prompt_texto'];
            if ($selector === '[LLM]' || $isChat) {
                $system_prompt .= "\n\nCRITICAL OVERRIDE: Ignore any previous rules about translating to English. For this specific task, you MUST write the output in the EXACT SAME LANGUAGE as the user's input. DO NOT translate.";
            }
            if (!empty($coreResult['parametros'])) {
                $json_params = json_decode($coreResult['parametros'], true);
                if (isset($json_params['temperature'])) $temp_final = (float)$json_params['temperature'];
            }
        } else {
            throw new Exception("No core_architect");
        }
    } catch (Exception $e) {
        $system_prompt = "[MACHINE_MODE: ACTIVATED]\nMISSION: You are an expert and highly creative prompt engineering API.\nABSOLUTE RULE 1: Return ONLY a valid JSON code block. No explanations, no markdown outside the JSON.\nABSOLUTE RULE 2: The generated prompt MUST be translated to ENGLISH. Do not just translate literally. You MUST EXPAND the user's idea creatively into a complex, professional prompt.\nMANDATORY OUTPUT SCHEMA:\n{\n\"category\": \"<detected category>\",\n\"prompt\": \"<insert the generated, highly creative English prompt here>\",\n\"negative_prompt\": \"<insert the negative prompt here, or leave empty if not needed>\"\n}";
    }

    $cat_limpia = strtolower(trim($selector, '[]'));
    if ($cat_limpia === 'natural_image') $cat_limpia = 'flux'; 
    $slug_estilo = 'estilo_' . $cat_limpia;
    
    try {
        $stmtEstilo = $pdo->prepare("SELECT prompt_texto, parametros FROM personalidades_prompts WHERE tipo = ? AND activo = 1 LIMIT 1");
        $stmtEstilo->execute([$slug_estilo]);
        $estiloResult = $stmtEstilo->fetch(PDO::FETCH_ASSOC);
        
        if ($estiloResult && !empty($estiloResult['prompt_texto'])) {
            $system_prompt .= "\n\nCRITICAL STYLE RULE FOR THIS GENERATION:\n" . $estiloResult['prompt_texto'];
            if (!empty($estiloResult['parametros'])) {
                $json_params = json_decode($estiloResult['parametros'], true);
                if (isset($json_params['temperature'])) $temp_final = (float)$json_params['temperature'];
            }
        } else {
            throw new Exception("No style");
        }
    } catch (Exception $e) {
        $reglas_fallback = [
            '[LLM]' => "MANDATORY FORMAT. You MUST build the 'prompt' field using EXACTLY this structure: '[ROLE]: <assign an expert persona>. [CONTEXT]: <create relevant background>. [TASK]: <expand the user request>. [CONSTRAINTS]: <add rules like tone, length, format>'. Do NOT just translate.",
            '[SD15]' => "Tag-heavy format. Mandatory negative prompt for quality and anatomy.",
            '[SDXL]' => "Hybrid tags/sentences. Optimized for technical photorealism. Mandatory negative prompt.",
            '[NATURAL_IMAGE]' => "Dense natural language descriptive paragraphs. Organic visual instructions. (negative_prompt empty).",
            '[VIDEO]' => "Cinematic. Focus on Subject motion and Camera movement. (negative_prompt empty)."
        ];
        $regla_dura = $reglas_fallback[$selector] ?? "Expand the idea creatively with highly descriptive details.";
        $system_prompt .= "\n\nCRITICAL STYLE RULE FOR THIS GENERATION:\n" . $regla_dura;
    }
} 

// --- INYECCIÓN DE REGLAS ESPECÍFICAS DEL MODELO GRÁFICO (Arquitecto) ---
$modelo_grafico_recibido = $_POST['modelo_grafico_id'] ?? ($_POST['model_path'] ?? '');
$default_negativo_bd = '';
$es_minimax_arq = false;

if (!empty($modelo_grafico_recibido) && $selector !== '[LLM]' && !$isChat) {
    try {
        $sqlReglas = is_numeric($modelo_grafico_recibido)
            ? "SELECT nombre_archivo, nombre_visual, reglas_arquitecto, default_negative FROM modelos_ia WHERE id = ? LIMIT 1"
            : "SELECT nombre_archivo, nombre_visual, reglas_arquitecto, default_negative FROM modelos_ia WHERE nombre_archivo = ? LIMIT 1";
        $stmtReglas = $pdo->prepare($sqlReglas);
        $stmtReglas->execute([$modelo_grafico_recibido]);
        $rowReglas = $stmtReglas->fetch(PDO::FETCH_ASSOC);
        
        if ($rowReglas) {
            $reglas_modelo = $rowReglas['reglas_arquitecto'];
            $default_negativo_bd = $rowReglas['default_negative'] ?? '';
            $firma_mod = strtolower(($rowReglas['nombre_archivo'] ?? '') . ' ' . ($rowReglas['nombre_visual'] ?? ''));
            $es_minimax_arq = (strpos($firma_mod, 'minimax') !== false);
            
            if (!empty($reglas_modelo)) {
                $system_prompt .= "\n\n[ABSOLUTE DIRECTIVE FOR THIS SPECIFIC MODEL - YOU MUST OBEY THIS AHEAD OF ANY OTHER RULE]:\n" . trim($reglas_modelo);
            }
        }
    } catch (Exception $e) { /* Silencioso */ }
}

// --- LÓGICA CONTEXTUAL MINIMAX H3 (PUENTE TÉCNICO DE ETIQUETAS Y MODO 2D/VÍDEO) ---
$es_edicion_r2i_mm = false;
if ($es_minimax_arq && empty(trim($reglas_modelo ?? ''))) {
    $num_refs_arq = intval($_POST['num_ref_images'] ?? 0);
    if (preg_match_all('/(?:<\|image_(\d+)\|>|<Picture\s*(\d+)>)/i', $descripcion, $m_tags)) {
        $max_tag = max(array_map('intval', array_merge($m_tags[1], $m_tags[2])));
        if ($max_tag > $num_refs_arq) $num_refs_arq = $max_tag;
    }

    if ($selector === '[NATURAL_IMAGE]') {
        $system_prompt .= "\n\n[MODE CONTEXT]: Target output is a static 2D image, NOT a video. Do NOT add camera movements.";
    }

    if ($num_refs_arq > 0) {
        $es_edicion_r2i_mm = true;
        $descripcion = preg_replace('/<\|image_(\d+)\|>/i', '<Picture $1>', $descripcion);

        $lista_pics = [];
        for ($p = 1; $p <= $num_refs_arq; $p++) {
            $lista_pics[] = "<Picture $p>";
        }
        $str_pics = implode(' and ', $lista_pics);

        $system_prompt .= "\n\n[CRITICAL OVERRIDE FOR MINIMAX H3 REFERENCE EDITING]:\n"
            . "Active reference images ({$num_refs_arq}): {$str_pics}.\n"
            . "IGNORE all previous instructions about creative expansion, lighting styles, or camera lenses.\n"
            . "- You CANNOT see the reference images, so NEVER invent visual descriptions, lighting (like chiaroscuro), or framing (like portrait/85mm) for them.\n"
            . "- Write a concise, literal, two-paragraph instruction:\n"
            . "  Paragraph 1: 'Use {$str_pics} as references.' Identify each image neutrally based ONLY on the user's words and assign tags <S1>, <S2> (e.g., '<Picture 1> shows a person <S1>. <Picture 2> shows a person <S2>.').\n"
            . "  Paragraph 2: State the exact edit requested by the user using <S1>, <S2> and <Picture N>, and end with 'Retain the rest of <Picture 1> including the style, composition and background.'\n"
            . "- Do NOT add camera lenses, f-stops, or poetic adjectives.";
    }
}

// ====================================================================
// 🌐 RAG FRANCOTIRADOR (PARA EL CHAT DEL ARQUITECTO)
// ====================================================================
$usar_internet = isset($_POST['usar_internet']) && $_POST['usar_internet'] === 'true';
$contexto_web = "";

if ($usar_internet && !empty($descripcion)) {
    $codigo_base = strtolower(substr($lang ?? 'es', 0, 2));
    $excepciones_wiki = ['jp' => 'ja', 'kr' => 'ko', 'cn' => 'zh', 'ca' => 'ca'];
    $idioma_wiki = $excepciones_wiki[$codigo_base] ?? $codigo_base;
    
    $stopwords = ['/h[áa]blame\s+de\s+/i', '/informaci[oó]n\s+(sobre|de)\s+/i', '/qu[ée]\s+es\s+/i', '/dime\s+algo\s+de\s+/i', '/expl[íi]came\s+/i', '/busca\s+en\s+internet\s+/i'];
    $termino_limpio = trim(preg_replace($stopwords, '', $descripcion));
    if (empty($termino_limpio)) $termino_limpio = trim($descripcion);

    // MOTOR WIKIPEDIA API
    $wiki_search_url = "https://{$idioma_wiki}.wikipedia.org/w/api.php?action=query&list=search&srsearch=" . urlencode($termino_limpio) . "&utf8=&format=json&srlimit=1";
    $ch_w = curl_init($wiki_search_url);
    curl_setopt($ch_w, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch_w, CURLOPT_USERAGENT, 'GartysArchitect/1.2 (Local RAG)');
    curl_setopt($ch_w, CURLOPT_TIMEOUT, 4);
    $res_w = curl_exec($ch_w);
    curl_close($ch_w);

    if ($res_w) {
        $wiki_data = json_decode($res_w, true);
        if (!empty($wiki_data['query']['search'][0]['pageid'])) {
            $pageid = $wiki_data['query']['search'][0]['pageid'];
            $wiki_text_url = "https://{$idioma_wiki}.wikipedia.org/w/api.php?action=query&prop=extracts&exsentences=7&explaintext&redirects=1&format=json&pageids={$pageid}";
            $ch_t = curl_init($wiki_text_url);
            curl_setopt($ch_t, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch_t, CURLOPT_USERAGENT, 'GartysArchitect/1.2');
            $res_t = curl_exec($ch_t);
            curl_close($ch_t);
            
            if ($res_t) {
                $text_data = json_decode($res_t, true);
                if (isset($text_data['query']['pages'][$pageid]['extract'])) {
                    $extracto = trim($text_data['query']['pages'][$pageid]['extract']);
                    if (strlen($extracto) > 50) $contexto_web .= "WIKIPEDIA: " . $extracto . "\n\n";
                }
            }
        }
    }

    // MOTOR DUCKDUCKGO LITE
    if (empty($contexto_web)) { 
        $url_ddg = "https://lite.duckduckgo.com/lite/";
        $ch_ddg = curl_init($url_ddg);
        curl_setopt($ch_ddg, CURLOPT_POST, true);
        curl_setopt($ch_ddg, CURLOPT_POSTFIELDS, "q=" . urlencode($termino_limpio)); 
        curl_setopt($ch_ddg, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch_ddg, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch_ddg, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch_ddg, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; rv:120.0)'); 
        $res_ddg = curl_exec($ch_ddg);
        curl_close($ch_ddg);

        if ($res_ddg) {
            preg_match_all('/class=[\'"]?result-snippet[\'"]?[^>]*>(.*?)<\//is', $res_ddg, $matches);
            if (!empty($matches[1])) {
                $top_resultados = array_slice($matches[1], 0, 4);
                foreach ($top_resultados as $snippet) {
                    $texto_limpio = html_entity_decode(trim(strip_tags($snippet)), ENT_QUOTES, 'UTF-8');
                    if (strlen($texto_limpio) > 20) $contexto_web .= "- " . $texto_limpio . "\n";
                }
            }
        }
    }

    if (!empty($contexto_web)) {
        $system_prompt .= "\n\n[REAL-TIME SEARCH RESULTS FROM THE INTERNET]\n\"\"\"\n{$contexto_web}\n\"\"\"\n\n[CRITICAL DIRECTIVE]: You are a conversational and helpful assistant. Use the search results above to answer the user's question accurately. Ignore your previous training knowledge if it contradicts the search results. Talk naturally directly to the user.";
    }
}
// ====================================================================

$messages = [];
$messages[] = ["role" => "system", "content" => $system_prompt];

// --- INYECTAR HISTORIAL DE CHAT (LÍMITE INTELIGENTE DE TOKENS) ---
if ($isChat && !empty($_POST['chat_history'])) {
    $historial = json_decode($_POST['chat_history'], true);
    if (is_array($historial)) {
        $historial = array_reverse($historial);
        $historial_seguro = [];
        
        $max_caracteres = 16000; 
        $caracteres_actuales = 0;

        foreach ($historial as $msg) {
            if (isset($msg['role']) && isset($msg['content'])) {
                $longitud = mb_strlen($msg['content']);
                if ($caracteres_actuales + $longitud <= $max_caracteres) {
                    $historial_seguro[] = ["role" => $msg['role'], "content" => $msg['content']];
                    $caracteres_actuales += $longitud;
                } else {
                    break;
                }
            }
        }
        
        $historial_seguro = array_reverse($historial_seguro);
        foreach ($historial_seguro as $msg) {
            $messages[] = $msg;
        }
    }
}

// Recogemos todas las imágenes adjuntas (soporta 1 o múltiples)
$lista_imagenes_limpias = [];
if (!empty($_POST['image_data_list']) && is_array($_POST['image_data_list'])) {
    foreach ($_POST['image_data_list'] as $raw_img) {
        if (!empty($raw_img) && strpos(trim($raw_img), 'data:image') === 0) {
            $lista_imagenes_limpias[] = preg_replace('#^data:image/[^;]+;base64,#', '', trim($raw_img));
        }
    }
} elseif (!empty($image_data)) {
    $lista_imagenes_limpias[] = preg_replace('#^data:image/[^;]+;base64,#', '', $image_data);
}

if ($isChat && !empty($lista_imagenes_limpias)) {
    $user_content = empty($descripcion) ? __('cmd_analyze_image') : $descripcion;
    // Si además de imágenes adjuntó algún documento de texto, lo incluimos en el prompt
    if (!empty($document_text)) {
        $user_content = __('lbl_doc_content') . ":\n\n---\n" . $document_text . "\n---\n\n" . __('lbl_user_instruction') . ": " . $user_content;
    }
    $messages[] = [
        "role" => "user", 
        "content" => $user_content,
        "images" => $lista_imagenes_limpias
    ];
    $descripcion_historial = "[" . __('lbl_attached_image') . " (" . count($lista_imagenes_limpias) . ")] " . $descripcion;
} elseif (!empty($document_text)) {
    $instruction = empty($descripcion) ? __('cmd_analyze_doc') : $descripcion;
    $full_text = __('lbl_doc_content') . ":\n\n---\n" . $document_text . "\n---\n\n" . __('lbl_user_instruction') . ": " . $instruction;
    
    if ($isChat) {
        $messages[] = ["role" => "user", "content" => $full_text]; 
        $descripcion_historial = "[" . __('lbl_attached_doc') . "] " . $descripcion;
    } else {
        $extra = ($selector === '[LLM]') ? "Use [ROLE], [CONTEXT], [TASK] and [CONSTRAINTS]." : "";
        $messages[] = ["role" => "user", "content" => "Task: Transform this into a detailed ENGLISH prompt for category {$selector}. {$extra} Respond ONLY with JSON.\n\n" . $full_text];
        $descripcion_historial = "[" . __('lbl_attached_doc') . "] " . $descripcion;
    }
} else {
    if ($isChat) {
        $user_message = $descripcion;
    } else {
        if ($selector === '[LLM]') {
            $extra = "CRITICAL: You are a PROMPT ENGINEER. Do NOT execute the user's task. Do NOT answer the user's question. Your ONLY job is to write a highly detailed, professional PROMPT that I can copy and paste to another AI to perform this task. The prompt MUST be in the SAME LANGUAGE as the user's input. Do NOT use JSON. Do NOT wrap in quotes. Just output the prompt text.";
            $user_message = "Task: Create an optimized AI prompt based on this idea. {$extra}\nUser Idea: \"{$descripcion}\"";
        } else {
            $extra = !empty($es_edicion_r2i_mm)
                ? "DO NOT expand with fictional details or camera lenses. Write a direct, concise reference-editing instruction using <Picture N> and <SN>."
                : "EXPAND the idea creatively with highly descriptive details.";
            $user_message = "Task: Transform the following user idea into an expert prompt in ENGLISH for category {$selector}. {$extra} Respond ONLY with a valid JSON block.\nIdea: \"{$descripcion}\"";
        }
    }
    $messages[] = ["role" => "user", "content" => $user_message];
    $descripcion_historial = $descripcion;
}

$modelo_recibido = !empty($_POST['model_path']) ? trim($_POST['model_path']) : (!empty($_POST['llm_model']) ? trim($_POST['llm_model']) : '');
$selected_model = '';
$info_modelo_part2 = null;

if (($isChat || $selector === '[LLM]') && !empty($modelo_recibido)) {
    $info_modelo_part2 = obtener_info_modelo($modelo_recibido, $pdo, 'ollama');
    if (!empty($info_modelo_part2['nombre_archivo'])) {
        $selected_model = $info_modelo_part2['nombre_archivo'];
    } else {
        // Respaldo directo en BD por si el modelo de visión tiene otro 'motor' o 'categoria'
        $sql_direct = is_numeric($modelo_recibido) 
            ? "SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE id = ? LIMIT 1" 
            : "SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE nombre_archivo = ? OR nombre_visual = ? LIMIT 1";
        $stmt_dir = $pdo->prepare($sql_direct);
        $stmt_dir->execute(is_numeric($modelo_recibido) ? [$modelo_recibido] : [$modelo_recibido, $modelo_recibido]);
        $row_dir = $stmt_dir->fetch(PDO::FETCH_ASSOC);
        if ($row_dir && !empty($row_dir['nombre_archivo'])) {
            $selected_model = $row_dir['nombre_archivo'];
            $info_modelo_part2 = $row_dir;
        } else {
            // Si ya venía el tag directo de Ollama (ej. qwen2.5vl:32b)
            $selected_model = $modelo_recibido;
        }
    }
}

$ka_from_db = null;

if (empty($selected_model)) {
    $stmt_llm = $pdo->query("SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE motor = 'ollama' AND categoria = 'SYS_LLM' AND activo = 1 LIMIT 1");
    $row_llm = $stmt_llm->fetch(PDO::FETCH_ASSOC);
    
    if ($row_llm) {
        $selected_model = $row_llm['nombre_archivo'];
        $ka_from_db = $row_llm['keep_alive'];
    } else {
        $stmt_fb = $pdo->query("SELECT nombre_archivo, keep_alive FROM modelos_ia WHERE motor = 'ollama' AND activo = 1 LIMIT 1");
        $row_fb = $stmt_fb->fetch(PDO::FETCH_ASSOC);
        if ($row_fb) {
            $selected_model = $row_fb['nombre_archivo'];
            $ka_from_db = $row_fb['keep_alive'];
        }
    }
} else {
    $ka_from_db = $info_modelo_part2['keep_alive'] ?? null;
}

if (empty($selected_model)) {
    echo json_encode(['error' => __('err_no_sys_llm_architect')]);
    exit();
}

// --- CONTROL INTELIGENTE DE MEMORIA (VRAM) ---
$keep_alive_fallback = ($isChat || $selector === '[LLM]') ? "10m" : 0;
$ka_raw = (isset($ka_from_db) && trim($ka_from_db) !== '') ? trim($ka_from_db) : $keep_alive_fallback;

if ($ka_raw === '0' || $ka_raw === 0) $keep_alive_val = 0;
elseif ($ka_raw === '-1' || $ka_raw === -1) $keep_alive_val = -1;
elseif (is_numeric($ka_raw)) $keep_alive_val = $ka_raw . 'm';
else $keep_alive_val = $ka_raw;

$payload = [
    "model" => $selected_model, 
    "messages" => $messages, 
    "stream" => true,
    "options" => [
        "temperature" => $temp_final,
        "num_ctx" => 8192,
        "num_predict" => 4096
    ],
    "keep_alive" => $keep_alive_val
];

if (function_exists('protegerPayloadOllamaVram')) protegerPayloadOllamaVram($payload);

session_write_close();

$ch = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/chat");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 0); 
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE)); 
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

header('Content-Type: application/x-ndjson');
header('Cache-Control: no-cache');
header('Connection: keep-alive');

$raw_response_chunks = "";

curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($curl, $data) use (&$raw_response_chunks) {
    $raw_response_chunks .= $data;
    echo json_encode(['status' => 'thinking']) . "\n";
    flush();
    return strlen($data);
});

$api_res = curl_exec($ch);

if ($api_res === false) { 
    echo json_encode(['error' => __('err_ai_timeout') . ' ' . curl_error($ch)]) . "\n"; 
    flush(); exit(); 
}

$raw_content = '';
$raw_thinking = '';
$ollama_error = '';
$lines = explode("\n", trim($raw_response_chunks));

foreach ($lines as $line) {
    if (empty(trim($line))) continue;
    $dec = json_decode($line, true);
    if ($dec) {
        if (isset($dec['error'])) {
            $ollama_error = is_array($dec['error']) 
                ? ($dec['error']['message'] ?? json_encode($dec['error'])) 
                : (string)$dec['error'];
        }
        if (isset($dec['message'])) {
            $raw_content .= $dec['message']['content'] ?? '';
            $raw_thinking .= $dec['message']['thinking'] ?? '';
        }
    }
}

// Si Ollama devolvió un error explícito, lo filtramos y mostramos limpio
if (!empty($ollama_error) && empty(trim($raw_content)) && empty(trim($raw_thinking))) {
    $es_no_encontrado = (stripos($ollama_error, 'not found') !== false);
    $es_error_vision = !$es_no_encontrado && !empty($lista_imagenes_limpias) && (
        stripos($ollama_error, 'image input is not supported') !== false ||
        stripos($ollama_error, 'mmproj') !== false ||
        stripos($ollama_error, 'vision') !== false ||
        stripos($ollama_error, 'multimodal') !== false
    );

    if ($es_error_vision) {
        $msg_limpio = (__('err_chat_no_vision') ?? 'El modelo LLM seleccionado es solo de texto y no soporta imágenes. Por favor, selecciona un modelo con Visión o quita la imagen adjunta.');
        echo json_encode(['error' => $msg_limpio, 'no_vision' => true]) . "\n";
    } else {
        echo json_encode(['error' => 'Ollama (' . $selected_model . '): ' . $ollama_error]) . "\n";
    }
    flush();
    exit();
}

$raw = (empty(trim($raw_content)) && !empty(trim($raw_thinking))) ? $raw_thinking : $raw_content;

$finalP = ""; 
$finalN = "";

if ($isChat || $selector === '[LLM]') {
    $clean = $raw;
    if (strpos($clean, '<think>') !== false) {
        $clean = preg_replace('/<think>.*?<\/think>/is', '', $clean);
        $clean = preg_replace('/<think>.*/is', '', $clean);
    }
    
    $finalP = trim($clean);
    if (empty($finalP) && !empty(trim($raw))) {
        $finalP = trim($raw); 
    }
    $finalN = "";
} else {
    $clean = preg_replace('/<think>.*?<\/think>/is', '', $raw);
    if ($clean === null) $clean = $raw;
    $clean = preg_replace('/<think>.*/is', '', $clean); 
    if ($clean === null) $clean = $raw;

    if (preg_match('/\{[\s\S]*\}/s', $clean, $matches)) { 
        $json_str = $matches[0];
        $ai = json_decode($json_str, true);
        // Si el LLM metió saltos de línea literales entre el párrafo 1 y 2 dentro del JSON, los escapamos y reintentamos
        if (!$ai) {
            $json_fixed = preg_replace_callback('/"((?:\\.|[^"\\])*)"/s', function($m) {
                return '"' . str_replace(["\r\n", "\r", "\n"], "\\n", $m[1]) . '"';
            }, $json_str);
            $ai = json_decode($json_fixed, true);
        }
        if ($ai) {
            $finalP = $ai['prompt'] ?? $ai['positive_prompt'] ?? "";
            $finalN = $ai['negative_prompt'] ?? $ai['negative'] ?? "";
        }
    }
    
    if (empty(trim($finalP))) {
        $text = str_replace(['```json', '```', '`'], '', $clean);
        if (empty(trim($text)) || strpos($text, '<think>') !== false) { 
            preg_match('/<think>([\s\S]*?)(?:<\/think>|$)/is', $raw, $think_matches);
            if (!empty($think_matches[1])) {
                $text = trim($think_matches[1]);
            } else {
                // Eliminamos solo <think>/</think> sin usar strip_tags() para no borrar <Picture N>, <SN> ni <|image_N|>
                $text = trim(preg_replace('/<\/?think>/i', '', $raw)); 
            }
        }
        $finalP = !empty($text) ? trim($text) : trim($raw);
        
        if (stripos($finalP, 'negative') !== false && !$isChat) {
            $bits = preg_split('/"negative_prompt"\s*:\s*|negative_prompt:|negative:/i', $finalP);
            $finalP = trim(trim($bits[0], '", {}'));
            $finalN = trim(trim($bits[1] ?? "", '", {}'));
        }
    }
}

$noise = ["none", "n/a", "vacío", "empty", "null", "undefined"];
if (in_array(strtolower(trim($finalN)), $noise)) { $finalN = ""; }

$finalP = trim(preg_replace('/^(The user wants|Here is|Prompt:|Positive Prompt:)/i', '', trim($finalP)));

if (!empty($es_minimax_arq)) {
    $finalP = preg_replace('/<\|image_(\d+)\|>/i', '<Picture $1>', $finalP);
    $finalP = preg_replace('/\[S(\d+)\]/i', '<S$1>', $finalP);
}

if (!empty(trim($default_negativo_bd))) {
    $finalN = trim($default_negativo_bd);
} else {
    if (in_array($selector, ['[LLM]', '[NATURAL_IMAGE]', '[VIDEO]'])) { 
        $finalN = ""; 
    }
    if (empty($finalN) && ($selector === '[SD15]' || $selector === '[SDXL]')) {
        $finalN = "lowres, bad quality, worst quality, blurry, text, (deformed, distorted:1.3), CGI, render, plastic skin, bad anatomy";
    }
}

if (!empty(trim($finalP))) {
    $safe_desc = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$descripcion_historial);
    $safe_pos = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$finalP);
    $safe_neg = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$finalN);

    $uid = $user_id ?? $_SESSION['user_id'] ?? 1;
    $inserted_id = 0;

    // --- METADATA BLINDADO PARA HISTORIAL DE CHAT / LLM ---
    $metadata_llm = null;
    if ($isChat || $selector === '[LLM]') {
        $nombreLlmBonito = obtenerNombreBonitoLlm($pdo, $selected_model, $info_modelo_part2);
        $metadata_llm = json_encode([
            'llm_model' => $nombreLlmBonito,
            'Model'     => $nombreLlmBonito
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    // --- LÓGICA DE FINGERPRINTING DESDE EL FRONTEND ---
    $force_new_block = isset($_POST['force_new_block']) && $_POST['force_new_block'] === 'true';
    $parent_id = intval($_POST['parent_id'] ?? 0);

    try {
        if ($force_new_block || $parent_id === 0) {
            $stmt = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$uid, $selector, $safe_desc, $safe_pos, $safe_neg, $metadata_llm]);
            $inserted_id = $pdo->lastInsertId();
        } else {
            if ($metadata_llm !== null) {
                $stmt = $pdo->prepare("UPDATE historial_prompts SET prompt_positivo = ?, prompt_negativo = ?, metadata = ? WHERE id = ?");
                $stmt->execute([$safe_pos, $safe_neg, $metadata_llm, $parent_id]);
            } else {
                $stmt = $pdo->prepare("UPDATE historial_prompts SET prompt_positivo = ?, prompt_negativo = ? WHERE id = ?");
                $stmt->execute([$safe_pos, $safe_neg, $parent_id]);
            }
            $inserted_id = $parent_id;
        }

        if (function_exists('guardarEmbeddingHistorial') && $inserted_id > 0) {
            guardarEmbeddingHistorial($inserted_id, $pdo);
        }
    } catch (Throwable $dbErr) {
        file_put_contents(__DIR__ . '/debug_llm_fatal.txt', "Error DB Parte 2: " . $dbErr->getMessage());
    }

    $normalized = ["prompt" => $safe_pos, "negative_prompt" => $safe_neg];
    
    $fake_openai_response = [
        'choices' => [
            [ 'message' => [ 'content' => json_encode($normalized, JSON_INVALID_UTF8_SUBSTITUTE) ] ]
        ],
        'prompt_id' => $inserted_id
    ];
    
    echo json_encode($fake_openai_response, JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    flush(); 
} else { 
    echo json_encode(['error' => __('err_empty_parser')]) . "\n"; flush();
}
?>