<?php
// ==============================================================================
// --- MÓDULO NODOS: LECTURA DE MODELOS, LORAS Y REFMODS DESDE COMFYUI ---
// ==============================================================================

if ($action === 'get_checkpoints') {
    $ch_ref = curl_init(COMFY_URL . "/refresh");
    curl_setopt($ch_ref, CURLOPT_POST, true);
    curl_setopt($ch_ref, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch_ref, CURLOPT_TIMEOUT, 5);
    curl_exec($ch_ref);
    curl_close($ch_ref);

    $ch = curl_init(COMFY_URL . "/object_info");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res_json = curl_exec($ch);
    curl_close($ch);

    $checkpoints = [];
    $unets = [];
    $controlnets = [];
    $upscalers = [];
    $adetailers = [];

    $res = is_string($res_json) && $res_json !== '' ? json_decode($res_json, true) : null;

    if (is_array($res)) {
        // Modelos estándar
        if (isset($res['CheckpointLoaderSimple']['input']['required']['ckpt_name'][0]) && is_array($res['CheckpointLoaderSimple']['input']['required']['ckpt_name'][0])) {
            $checkpoints = array_merge($checkpoints, $res['CheckpointLoaderSimple']['input']['required']['ckpt_name'][0]);
        }
        if (isset($res['UNETLoader']['input']['required']['unet_name'][0]) && is_array($res['UNETLoader']['input']['required']['unet_name'][0])) {
            $unets = array_merge($unets, $res['UNETLoader']['input']['required']['unet_name'][0]);
        }

        // Modelos GGUF (LTX) y Vídeo
        if (isset($res['UnetLoaderGGUF']['input']['required']['unet_name'][0]) && is_array($res['UnetLoaderGGUF']['input']['required']['unet_name'][0])) {
            $unets = array_merge($unets, $res['UnetLoaderGGUF']['input']['required']['unet_name'][0]);
        }
        if (isset($res['VideoModelLoader']['input']['required']['ckpt_name'][0]) && is_array($res['VideoModelLoader']['input']['required']['ckpt_name'][0])) {
            $checkpoints = array_merge($checkpoints, $res['VideoModelLoader']['input']['required']['ckpt_name'][0]);
        }
        if (isset($res['HyVideoModelLoader']['input']['required']['model_name'][0]) && is_array($res['HyVideoModelLoader']['input']['required']['model_name'][0])) {
            $unets = array_merge($unets, $res['HyVideoModelLoader']['input']['required']['model_name'][0]);
        }
        if (isset($res['WanModelLoader']['input']['required']['model_name'][0]) && is_array($res['WanModelLoader']['input']['required']['model_name'][0])) {
            $unets = array_merge($unets, $res['WanModelLoader']['input']['required']['model_name'][0]);
        }
        if (isset($res['LTXVideoModelLoader']['input']['required']['model_name'][0]) && is_array($res['LTXVideoModelLoader']['input']['required']['model_name'][0])) {
            $unets = array_merge($unets, $res['LTXVideoModelLoader']['input']['required']['model_name'][0]);
        }

        // ControlNet y Upscalers
        if (isset($res['ControlNetLoader']['input']['required']['control_net_name'][0]) && is_array($res['ControlNetLoader']['input']['required']['control_net_name'][0])) {
            $controlnets = array_merge($controlnets, $res['ControlNetLoader']['input']['required']['control_net_name'][0]);
        }

        if (isset($res['ModelPatchLoader']['input']['required']['name'][0]) && is_array($res['ModelPatchLoader']['input']['required']['name'][0])) {
            $controlnets = array_merge($controlnets, $res['ModelPatchLoader']['input']['required']['name'][0]);
        }

        if (isset($res['UpscaleModelLoader']['input']['required']['model_name'][0]) && is_array($res['UpscaleModelLoader']['input']['required']['model_name'][0])) {
            $upscalers = array_merge($upscalers, $res['UpscaleModelLoader']['input']['required']['model_name'][0]);
        }
        if (isset($res['UltralyticsDetectorProvider']['input']['required']['model_name'][0]) && is_array($res['UltralyticsDetectorProvider']['input']['required']['model_name'][0])) {
            $adetailers = array_merge($adetailers, $res['UltralyticsDetectorProvider']['input']['required']['model_name'][0]);
        }

        // Fix robusto para Upscalers (Bypass SwarmUI)
        foreach ($res as $node_name => $node_data) {
            if (is_array($node_data) && (stripos((string)$node_name, 'upscale') !== false || stripos((string)$node_name, 'esrgan') !== false || stripos((string)$node_name, 'swinir') !== false) && isset($node_data['input']['required']) && is_array($node_data['input']['required'])) {
                foreach ($node_data['input']['required'] as $param_data) {
                    if (is_array($param_data) && isset($param_data[0]) && is_array($param_data[0])) {
                        $first_item = $param_data[0][0] ?? '';
                        if (is_string($first_item) && (stripos($first_item, '.pth') !== false || stripos($first_item, '.safetensors') !== false || stripos($first_item, '.pt') !== false)) {
                            $upscalers = array_merge($upscalers, $param_data[0]);
                        }
                    }
                }
            }
        }
    }

    // Filtro anti-intrusos
    $filter_noise = function($list) {
        return array_values(array_filter($list, function($item) {
            if (!is_string($item)) return false;
            $lower = strtolower($item);
            return (strpos($lower, 'clip') === false && strpos($lower, 't5') === false);
        }));
    };

    $checkpoints = $filter_noise(is_array($checkpoints) ? array_unique($checkpoints) : []);
    $unets = $filter_noise(is_array($unets) ? array_unique($unets) : []);
    $controlnets = is_array($controlnets) ? array_values(array_unique(array_filter($controlnets, 'is_string'))) : [];
    $upscalers = is_array($upscalers) ? array_values(array_unique(array_filter($upscalers, 'is_string'))) : [];
    $adetailers = is_array($adetailers) ? array_values(array_unique(array_filter($adetailers, 'is_string'))) : [];

    if (isset($is_admin) && !$is_admin) {
        $checkpoints = filter_admin_folders($checkpoints);
        $unets = filter_admin_folders($unets);
        $controlnets = filter_admin_folders($controlnets);
    }

    $todos_los_modelos = array_values(array_unique(array_merge($checkpoints, $unets)));

    sort($todos_los_modelos, SORT_NATURAL | SORT_FLAG_CASE);
    sort($controlnets, SORT_NATURAL | SORT_FLAG_CASE);
    sort($upscalers, SORT_NATURAL | SORT_FLAG_CASE);
    sort($adetailers, SORT_NATURAL | SORT_FLAG_CASE);

    echo json_encode([
        'checkpoints' => $todos_los_modelos,
        'unets'       => [],
        'controlnets' => $controlnets,
        'upscalers'   => $upscalers,
        'adetailers'  => $adetailers
    ]);
    exit();
}

if ($action === 'get_loras') {
    $ch_ref = curl_init(COMFY_URL . "/refresh");
    curl_setopt($ch_ref, CURLOPT_POST, true);
    curl_setopt($ch_ref, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch_ref, CURLOPT_TIMEOUT, 5);
    curl_exec($ch_ref);
    curl_close($ch_ref);

    $ch = curl_init(COMFY_URL . "/object_info");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res_json = curl_exec($ch);
    curl_close($ch);

    $loras = [];
    $refmods = [];
    $res = is_string($res_json) && $res_json !== '' ? json_decode($res_json, true) : null;

    if (is_array($res)) {
        if (isset($res['LoraLoader']['input']['required']['lora_name'][0]) && is_array($res['LoraLoader']['input']['required']['lora_name'][0])) {
            $loras = array_values(array_filter($res['LoraLoader']['input']['required']['lora_name'][0], 'is_string'));
        }
        if (isset($res['MiniMaxH3RefModsLoader']['input']['required']['mod_1'][0])) {
            $raw_rm = $res['MiniMaxH3RefModsLoader']['input']['required']['mod_1'][0];
            if (is_array($raw_rm)) {
                $refmods = array_values(array_filter($raw_rm, function($item) {
                    return is_string($item) && $item !== '' && strtolower($item) !== '(none)';
                }));
            }
        }
    }

    if (isset($is_admin) && !$is_admin) {
        $loras = filter_admin_folders($loras);
        $refmods = filter_admin_folders($refmods);
    }

    $loras_ordenados = array_values($loras);
    sort($loras_ordenados, SORT_NATURAL | SORT_FLAG_CASE);

    $refmods_ordenados = array_values($refmods);
    sort($refmods_ordenados, SORT_NATURAL | SORT_FLAG_CASE);

    echo json_encode(['loras' => $loras_ordenados, 'refmods' => $refmods_ordenados]);
    exit();
}

if ($action === 'get_lora_trigger') {
    $lora_name = $_POST['lora_name'] ?? '';
    $is_refmod = isset($_POST['is_refmod']) && ($_POST['is_refmod'] === '1' || $_POST['is_refmod'] === 'true');
    $base_dir = defined('COMFY_MODELS_DIR') ? rtrim(COMFY_MODELS_DIR, '/\\') : 'C:/ComfyUI/models';

    $lora_name = trim((string)$lora_name);
    $lora_name = str_replace('\\', '/', $lora_name);
    while (strpos($lora_name, '..') !== false) {
        $lora_name = str_replace('..', '', $lora_name);
    }
    $lora_name = ltrim($lora_name, '/');

    if ($is_refmod) {
        $rm_base = rtrim($base_dir, '/') . '/refmods/' . $lora_name;
        $filepath = $rm_base;
        if (!file_exists($filepath) && file_exists($rm_base . '.safetensors')) {
            $filepath = $rm_base . '.safetensors';
        } elseif (!file_exists($filepath) && file_exists($rm_base . '.pt')) {
            $filepath = $rm_base . '.pt';
        }
    } else {
        $filepath = rtrim($base_dir, '/') . '/loras/' . $lora_name;
        if (!file_exists($filepath)) {
            $filepath = rtrim($base_dir, '/') . '/Lora/' . $lora_name;
        }
    }

    $real_base = realpath($base_dir);
    $real_file = ($lora_name !== '' && file_exists($filepath)) ? realpath($filepath) : false;
    $inside_base = ($real_base !== false && $real_file !== false)
        ? (strpos(str_replace('\\', '/', $real_file), str_replace('\\', '/', $real_base) . '/') === 0)
        : false;

    if ($lora_name === '' || !file_exists($filepath) || ($real_base !== false && !$inside_base)) {
        echo json_encode(['triggers' => '', 'preview' => '', 'debug_error' => __('err_lora_not_found') . ': ' . $filepath]);
        exit();
    }

    $base_no_ext = preg_replace('/\.(safetensors|pt|ckpt|bin)$/i', '', $filepath);
    $txt_filepath = $base_no_ext . '.txt';

    // --- BUSCAR IMAGEN DE VISTA PREVIA GEMELA (EXACTA O CON SUFIJO -ID) ---
    $preview_b64 = '';
    $extensiones_img = ['.png', '.webp', '.jpg', '.jpeg', '.gif', '.preview.png', '.preview.webp', '.preview.jpg', '.preview.gif'];
    $img_path = '';

    // 1. Búsqueda exacta (ej: nombre_lora.png)
    foreach ($extensiones_img as $ext_img) {
        if (file_exists($base_no_ext . $ext_img)) {
            $img_path = $base_no_ext . $ext_img;
            break;
        }
    }

    // 2. Si no hay exacta, buscamos si la imagen tiene sufijo -ID al final (ej: nombre_lora-12345.png)
    if ($img_path === '') {
        $patron_glob = preg_replace('/([*?\[])/', '[$1]', $base_no_ext) . '-*';
        $coincidencias = @glob($patron_glob);
        if (is_array($coincidencias)) {
            foreach ($coincidencias as $cand) {
                if (preg_match('/\.(png|webp|jpg|jpeg|gif)$/i', $cand)) {
                    $img_path = $cand;
                    break;
                }
            }
        }
    }

    // 3. Si hemos encontrado imagen por cualquiera de las dos vías, la pasamos a Base64
    if ($img_path !== '') {
        $ext_low = strtolower(pathinfo($img_path, PATHINFO_EXTENSION));
        $mime = 'image/png';
        if ($ext_low === 'webp') $mime = 'image/webp';
        elseif ($ext_low === 'jpg' || $ext_low === 'jpeg') $mime = 'image/jpeg';
        elseif ($ext_low === 'gif') $mime = 'image/gif';

        $img_data = @file_get_contents($img_path);
        if ($img_data !== false) {
            $preview_b64 = 'data:' . $mime . ';base64,' . base64_encode($img_data);
        }
    }

    // ==============================================================================
    // 1. ARCHIVO .TXT GEMELO (Prioridad absoluta / caché local instantánea)
    // ==============================================================================
    if (file_exists($txt_filepath)) {
        $txt_raw = @file_get_contents($txt_filepath);
        if ($txt_raw !== false) {
            echo json_encode([
                'triggers'        => trim($txt_raw),
                'preview'         => $preview_b64,
                'debug_exito'     => 'Lectura desde archivo .txt gemelo',
                'debug_meta_keys' => ['manual_txt_override']
            ]);
            exit();
        }
    }

    // ==============================================================================
    // 2. ARCHIVOS METADATA EXTERNOS (.civitai.info / .json de gestores)
    // ==============================================================================
    $sidecars = [$base_no_ext . '.civitai.info', $base_no_ext . '.json', $filepath . '.json'];
    foreach ($sidecars as $sc) {
        if (file_exists($sc)) {
            $sc_raw = @file_get_contents($sc);
            $sc_data = is_string($sc_raw) && $sc_raw !== '' ? json_decode($sc_raw, true) : null;
            if (is_array($sc_data)) {
                $found_sc = [];
                if (!empty($sc_data['trainedWords']) && is_array($sc_data['trainedWords'])) {
                    $found_sc = $sc_data['trainedWords'];
                } elseif (!empty($sc_data['activation text'])) {
                    $found_sc = [$sc_data['activation text']];
                } elseif (!empty($sc_data['trigger_words'])) {
                    $found_sc = is_array($sc_data['trigger_words']) ? $sc_data['trigger_words'] : [$sc_data['trigger_words']];
                } elseif (!empty($sc_data['prompt_hint'])) {
                    $found_sc = is_array($sc_data['prompt_hint']) ? $sc_data['prompt_hint'] : [$sc_data['prompt_hint']];
                }
                $found_sc = array_values(array_unique(array_filter(array_map('trim', array_filter($found_sc, 'is_string')))));
                if (!empty($found_sc)) {
                    $res_str = implode(', ', $found_sc);
                    @file_put_contents($txt_filepath, $res_str);
                    echo json_encode([
                        'triggers'        => $res_str,
                        'preview'         => $preview_b64,
                        'debug_exito'     => 'Extraído de sidecar JSON/Civitai',
                        'debug_meta_keys' => ['sidecar_json']
                    ]);
                    exit();
                }
            }
        }
    }

    // ==============================================================================
    // 3. ESCÁNER BINARIO DE CABECERA SAFETENSORS (LoRAs y RefMods)
    // ==============================================================================
    $triggers = [];
    $meta = [];

    $f = @fopen($filepath, 'rb');
    if ($f) {
        $size_bytes = fread($f, 8);
        if ($size_bytes !== false && strlen($size_bytes) === 8) {
            $unpacked = unpack('P', $size_bytes);
            $size = $unpacked[1] ?? 0;
            if ($size > 0 && $size <= 10000000) {
                $json_str = fread($f, $size);
                if (is_string($json_str) && $json_str !== '') {
                    $header = json_decode($json_str, true);
                    if (is_array($header) && isset($header['__metadata__']) && is_array($header['__metadata__'])) {
                        $meta = $header['__metadata__'];
                    }
                }
            }
        }
        fclose($f);
    }

    if (!empty($meta)) {
        // A) Campos directos de diferentes entrenadores (RefMod, Kohya, AI-Toolkit, FluxGym, Swarm, etc.)
        $direct_keys = [
            'prompt_hint',
            'h3_prompt_hint',
            'refmod_prompt_hint',
            'modelspec.trigger_phrase',
            'trigger_words',
            'trigger_word',
            'ss_activation_tags',
            'activation_text',
            'trained_words',
            'prompt'
        ];
        foreach ($direct_keys as $k) {
            if (!empty($meta[$k])) {
                $val = $meta[$k];
                $decoded = is_string($val) ? json_decode($val, true) : null;
                if (is_array($decoded)) {
                    foreach ($decoded as $item) {
                        if (is_string($item)) $triggers[] = trim($item);
                    }
                } elseif (is_string($val)) {
                    $triggers[] = trim($val);
                }
            }
        }

        // A2) Si es RefMod y guarda prompt_hint dentro de un JSON interno en metadata
        if (empty($triggers) && $is_refmod) {
            foreach ($meta as $mv) {
                if (is_string($mv) && strlen($mv) > 2 && $mv[0] === '{') {
                    $sub = json_decode($mv, true);
                    if (is_array($sub)) {
                        foreach (['prompt_hint', 'trigger_phrase', 'trigger_words', 'subject'] as $subk) {
                            if (!empty($sub[$subk]) && is_string($sub[$subk])) {
                                $triggers[] = trim($sub[$subk]);
                            }
                        }
                    }
                }
            }
        }

        // B) Extraer de ss_tag_frequency ORDENADO POR FRECUENCIA REAL (de más repetido a menos)
        if (empty($triggers) && !empty($meta['ss_tag_frequency']) && is_string($meta['ss_tag_frequency'])) {
            $tags_por_carpeta = json_decode($meta['ss_tag_frequency'], true);
            if (is_array($tags_por_carpeta)) {
                $acumulado = [];
                $ruido = [
                    '1girl', '1boy', 'solo', 'highres', 'absurdres', 'masterpiece', 'best quality',
                    'looking at viewer', 'simple background', 'white background', 'black background',
                    'portrait', 'upper body', 'full body', 'cowboy shot', 'close-up', 'realistic',
                    'photorealistic', 'blurry', 'depth of field', 'bokeh', 'smile', 'standing', 'sitting'
                ];
                foreach ($tags_por_carpeta as $tag_list) {
                    if (is_array($tag_list)) {
                        foreach ($tag_list as $tag => $count) {
                            $clean_t = trim((string)$tag);
                            if ($clean_t !== '' && !in_array(strtolower($clean_t), $ruido) && strlen($clean_t) > 1) {
                                $acumulado[$clean_t] = ($acumulado[$clean_t] ?? 0) + intval($count);
                            }
                        }
                    }
                }
                if (!empty($acumulado)) {
                    arsort($acumulado);
                    $max_count = reset($acumulado);
                    foreach ($acumulado as $tag => $count) {
                        if (count($triggers) === 0 || ($count >= $max_count * 0.5 && count($triggers) < 4)) {
                            $triggers[] = $tag;
                        }
                    }
                }
            }
        }

        // C) Extraer del nombre de carpeta de dataset de Kohya (ej. "10_jinx_arcane" -> "jinx_arcane")
        if (empty($triggers) && !empty($meta['ss_dataset_dirs']) && is_string($meta['ss_dataset_dirs'])) {
            $dirs = json_decode($meta['ss_dataset_dirs'], true);
            if (is_array($dirs)) {
                foreach ($dirs as $dir_name => $info) {
                    $clean_dir = preg_replace('/^\d+_/', '', trim((string)$dir_name));
                    $clean_dir = str_replace('_', ' ', $clean_dir);
                    if ($clean_dir !== '' && !in_array(strtolower($clean_dir), ['img', 'image', 'images', 'train', 'dataset', 'data'])) {
                        $triggers[] = $clean_dir;
                        break;
                    }
                }
            }
        }

        // D) Extraer de rutas de OneTrainer / training_datasets
        if (empty($triggers)) {
            $meta_raw = json_encode($meta, JSON_UNESCAPED_SLASHES);
            if (is_string($meta_raw) && preg_match('/training_datasets[\/\\\\]+([^"\/\\\\]+)/i', $meta_raw, $m_ot)) {
                $ot_trigger = trim($m_ot[1]);
                $ot_trigger = preg_replace('/^\d+_/', '', $ot_trigger);
                if ($ot_trigger !== '' && !in_array(strtolower($ot_trigger), ['img', 'image', 'images', 'train', 'dataset', 'data'])) {
                    $triggers[] = $ot_trigger;
                }
            }
        }
    }

    $triggers = array_values(array_unique(array_filter(array_map('trim', $triggers))));

    // ==============================================================================
    // 4. FALLBACK AUTOMÁTICO A CIVITAI API POR HASH SHA256 (Y AUTO-GUARDADO EN .TXT)
    // ==============================================================================
    $file_size = @filesize($filepath);
    if (empty($triggers) && $file_size !== false && $file_size < 1500000000) {
        @set_time_limit(60);
        $sha256 = @hash_file('sha256', $filepath);
        if ($sha256) {
            $ch = curl_init("https://civitai.com/api/v1/model-versions/by-hash/" . $sha256);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Gartys-Architect)');
            $civ_res = curl_exec($ch);
            $http_c = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($http_c === 200 && is_string($civ_res) && $civ_res !== '') {
                $civ_data = json_decode($civ_res, true);
                if (is_array($civ_data) && !empty($civ_data['trainedWords']) && is_array($civ_data['trainedWords'])) {
                    foreach ($civ_data['trainedWords'] as $tw) {
                        if (is_string($tw) && trim($tw) !== '') {
                            $triggers[] = trim($tw);
                        }
                    }
                }

                $triggers = array_values(array_unique(array_filter($triggers)));
                if (!empty($triggers)) {
                    @file_put_contents($txt_filepath, implode(', ', $triggers));
                }
            }
        }
    }

    $final_str = implode(', ', $triggers);
    if ($final_str !== '' && !file_exists($txt_filepath)) {
        @file_put_contents($txt_filepath, $final_str);
    }

    echo json_encode([
        'triggers'        => $final_str,
        'preview'         => $preview_b64,
        'debug_exito'     => __('msg_lora_fast_read'),
        'debug_meta_keys' => array_keys($meta)
    ]);
    exit();
}