<?php
// ==============================================================================
// --- HELPER: ESCÁNER FÍSICO DE CABECERAS .SAFETENSORS (2 milisegundos) ---
// ==============================================================================
require_once __DIR__ . '/v2v_helpers.php';
function modeloTieneClipIntegrado($nombre_archivo) {
    // Para distribución, dependemos exclusivamente de la constante configurada por el usuario
    $ruta_base = defined('COMFY_MODEL_PATH') ? COMFY_MODEL_PATH : "";
    
    // Si el usuario no ha configurado la ruta física en el init.php, salimos con fallback optimista
    if (empty($ruta_base)) {
        return true; 
    }

    $ruta_completa = rtrim($ruta_base, '/\\') . '/' . ltrim($nombre_archivo, '/\\');

    if (!file_exists($ruta_completa)) {
        return true; // Fallback optimista si no encuentra el archivo exacto
    }

    $f = @fopen($ruta_completa, 'rb');
    if (!$f) return true;

    // Leemos los 8 bytes que indican el tamaño del diccionario JSON
    $bytes_tamano = fread($f, 8);
    $unpacked = unpack('P', $bytes_tamano);
    $tamano_json = $unpacked[1] ?? 0;

    if ($tamano_json <= 0 || $tamano_json > 5242880) {
        fclose($f);
        return true;
    }

    $cabecera_json = fread($f, $tamano_json);
    fclose($f);

    // Si encontramos cualquiera de estas firmas, el modelo lleva su propio CLIP
    if (strpos($cabecera_json, 'cond_stage_model') !== false || 
        strpos($cabecera_json, 'clip_l') !== false || 
        strpos($cabecera_json, 'text_model') !== false || 
        strpos($cabecera_json, 't5xxl') !== false) {
        return true;
    }

    return false; // Es un modelo "UNET-Only" desnudado
}

// ==============================================================================
// --- HELPER: DESALOJO AUTOMÁTICO DE OLLAMA EN VRAM ANTES DE USAR COMFYUI ---
// ==============================================================================
function liberarOllamaSiOcupaVram() {
    global $pdo;
    if (!defined('LLM_IP') || !defined('LLM_PORT')) return;
    $base_ollama = "http://" . LLM_IP . ":" . LLM_PORT;

    // 1. Consultamos qué modelo tiene la categoría SYS_EMBED en la BD (ya cacheado en core_funciones.php)
    $mod_embed = (isset($pdo) && function_exists('obtenerModeloEmbeddingActivo')) 
        ? obtenerModeloEmbeddingActivo($pdo) 
        : null;
    $embed_db = !empty($mod_embed['nombre_archivo']) ? strtolower(trim($mod_embed['nombre_archivo'])) : '';
    $embed_latest = ($embed_db !== '' && strpos($embed_db, ':') === false) ? ($embed_db . ':latest') : $embed_db;

    // 2. Preguntamos a Ollama qué modelos están cargados AHORA MISMO en VRAM (2ms)
    $ch_ps = curl_init($base_ollama . "/api/ps");
    curl_setopt($ch_ps, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch_ps, CURLOPT_TIMEOUT, 2);
    $res_ps = curl_exec($ch_ps);
    curl_close($ch_ps);

    if (!$res_ps) return;

    $data_ps = json_decode($res_ps, true);
    if (empty($data_ps['models']) || !is_array($data_ps['models'])) return;

    // 3. Descargamos los LLMs pesados en VRAM, pero respetamos el modelo de categoría SYS_EMBED
    foreach ($data_ps['models'] as $mod_activo) {
        $nombre_activo = $mod_activo['name'] ?? ($mod_activo['model'] ?? '');
        if (!empty($nombre_activo)) {
            $activo_low = strtolower(trim($nombre_activo));
            if ($embed_db !== '' && ($activo_low === $embed_db || $activo_low === $embed_latest)) {
                continue; // Es el modelo SYS_EMBED activo en la BD, no lo tocamos
            }

            $ch_free = curl_init($base_ollama . "/api/generate");
            curl_setopt($ch_free, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch_free, CURLOPT_POST, true);
            curl_setopt($ch_free, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch_free, CURLOPT_POSTFIELDS, json_encode([
                "model" => $nombre_activo,
                "keep_alive" => 0
            ]));
            curl_setopt($ch_free, CURLOPT_TIMEOUT, 5);
            curl_exec($ch_free);
            curl_close($ch_free);
        }
    }
}

// ==============================================================================
// --- HELPER UNIVERSAL: INYECTOR DE NODOS DE AUDIO PRO (TTS / SFX / CLONACIÓN) ---
// ==============================================================================
function inyectarNodosAudioPro(&$workflow, $engine, $tts_engine, $prompt_audio, $ref_file, $ref_text, $idioma_tts, $emocion, $genero, $edad, $speed, $silence, $seconds, $steps, $pdo, $duracion_forzada = null) {
    $output_node = null;
    $output_port = 0;

    // 1. Si hay archivo de voz en ../voces/, temporal o ya en ComfyUI, lo preparamos
    if (!empty($ref_file)) {
        $ruta_origen_voz = __DIR__ . '/../voces/' . basename($ref_file);
        if (!file_exists($ruta_origen_voz)) {
            $ruta_origen_voz = sys_get_temp_dir() . '/garty_ref_' . basename($ref_file);
        }
        // Si es MiniMax y el archivo solo está en ComfyUI/input, lo traemos al temporal para recortarlo a 4.5s
        if (!file_exists($ruta_origen_voz) && $tts_engine === 'minimax') {
            $raw_in = @file_get_contents(COMFY_URL . '/view?filename=' . urlencode($ref_file) . '&type=input');
            if ($raw_in && strlen($raw_in) > 1000) {
                $ruta_origen_voz = sys_get_temp_dir() . '/garty_ref_' . basename($ref_file);
                @file_put_contents($ruta_origen_voz, $raw_in);
            }
        }
        if (file_exists($ruta_origen_voz)) {
            $archivo_a_subir = $ruta_origen_voz;
            $nombre_subida   = basename($ref_file);
            $borrar_tmp      = false;

            // Si es MiniMax, recortamos silencios y limitamos a 4.5s para evitar ecos/duplicados
            if ($tts_engine === 'minimax') {
                $tmp_trim = sys_get_temp_dir() . '/mm_trim_' . uniqid() . '.wav';
                shell_exec("ffmpeg -y -i " . escapeshellarg($ruta_origen_voz) . " -af silenceremove=start_periods=1:start_silence=0.1:start_threshold=-45dB -t 4.5 -acodec pcm_s16le -ar 24000 " . escapeshellarg($tmp_trim));
                if (file_exists($tmp_trim) && filesize($tmp_trim) > 1000) {
                    $archivo_a_subir = $tmp_trim;
                    $nombre_subida   = 'mm_voice_sample.wav';
                    $borrar_tmp      = true;
                }
            }

            $cfile_aud = function_exists('curl_file_create') ? curl_file_create($archivo_a_subir, 'audio/wav', $nombre_subida) : '@' . realpath($archivo_a_subir);
            $ch_aud = curl_init(COMFY_URL . '/upload/image');
            curl_setopt($ch_aud, CURLOPT_POST, true);
            curl_setopt($ch_aud, CURLOPT_POSTFIELDS, ['image' => $cfile_aud, 'type' => 'input', 'overwrite' => 'true']);
            curl_setopt($ch_aud, CURLOPT_RETURNTRANSFER, true);
            $res_aud = json_decode(curl_exec($ch_aud), true);
            curl_close($ch_aud);
            if ($borrar_tmp) @unlink($archivo_a_subir);

            if (!empty($res_aud['name'])) {
                $ref_file = $res_aud['name'];
            }
        }
    }

    if ($engine === 'tts') {
        if ($tts_engine === 'f5') {
            $speed_real = ($speed > 0.1) ? (1.0 / $speed) : 1.0;
            $workflow['1010'] = ['inputs' => ['audio' => $ref_file], 'class_type' => 'LoadAudio'];
            $workflow['1011'] = [
                'inputs' => [
                    'sample_audio' => ['1010', 0], 'sample_text' => $ref_text, 'speech' => $prompt_audio,
                    'speed' => $speed_real, 'seed' => mt_rand(1, 2147483647), 'model' => 'F5v1',
                    'vocoder' => 'auto', 'model_type' => 'F5TTS_v1_Base', 'remove_silence' => $silence
                ], 'class_type' => 'F5TTSAudioInputs'
            ];
            $output_node = '1011';
            $output_port = 0;

        } elseif ($tts_engine === 'indextts') {
            $workflow['1125'] = [
                'inputs' => [
                    'Happy' => ($emocion === 'happy') ? 0.85 : 0.1, 'Angry' => ($emocion === 'angry') ? 0.85 : 0.1,
                    'Sad' => ($emocion === 'sad') ? 0.85 : 0.1, 'Calm' => ($emocion === 'calm') ? 0.85 : 0.1,
                    'Surprised' => 0.1, 'Afraid' => 0.1, 'Disgusted' => 0.1, 'Melancholic' => 0.1, 'emotion_radar_canvas' => ""
                ], 'class_type' => 'IndexTTSEmotionOptionsNode'
            ];
            $workflow['1065'] = ['inputs' => ['value' => $prompt_audio], 'class_type' => 'PrimitiveStringMultiline'];
            $workflow['1134'] = ['inputs' => ['audio' => $ref_file], 'class_type' => 'LoadAudio'];
            $workflow['1130'] = ['inputs' => ['voice_name' => 'none', 'reference_text' => $ref_text, 'trim_start' => 0, 'trim_end' => 0, 'customized' => true, 'opt_audio_input' => ['1134', 0]], 'class_type' => 'CharacterVoicesNode'];
            $workflow['1123'] = [
                'inputs' => [
                    'language' => $idioma_tts, 'model_path' => 'IndexTTS-2', 'device' => 'auto', 'emotion_alpha' => 0.7, 'use_random' => false,
                    'max_text_tokens_per_segment' => 120, 'interval_silence' => 200, 'temperature' => 0.8, 'top_p' => 0.8,
                    'top_k' => 30, 'do_sample' => true, 'length_penalty' => 0, 'num_beams' => 3, 'repetition_penalty' => 9.5,
                    'max_mel_tokens' => 1500, 'use_fp16' => true, 'use_deepspeed' => true, 'use_cuda_kernel' => 'auto',
                    'use_torch_compile' => false, 'use_accel' => false, 'stream_return' => false, 'more_segment_before' => 0, 'low_vram' => false,
                    'emotion_control' => ['1125', 0]
                ], 'class_type' => 'IndexTTSEngineNode'
            ];
            $workflow['1047'] = [
                'inputs' => [
                    'text' => ['1065', 0], 'narrator_voice' => 'none', 'seed' => mt_rand(1, 2147483647), 'enable_chunking' => true,
                    'max_chars_per_chunk' => 400, 'chunk_combination_method' => 'auto', 'silence_between_chunks_ms' => 100,
                    'enable_audio_cache' => true, 'batch_size' => 0, 'TTS_engine' => ['1123', 0], 'opt_narrator' => ['1130', 0]
                ], 'class_type' => 'UnifiedTTSTextNode'
            ];
            $output_node = '1047';
            $output_port = 0;

        } elseif ($tts_engine === 'minimax') {
            $stmt_mm = $pdo ? $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE activo = 1 AND LOWER(nombre_archivo) LIKE '%minimax%' AND LOWER(nombre_archivo) NOT LIKE '%image%' ORDER BY (LOWER(nombre_archivo) LIKE '%ref%') DESC LIMIT 1") : null;
            $modelo_mm = $stmt_mm ? (string)$stmt_mm->fetchColumn() : '';
            if (!empty($modelo_mm)) {
                $num_chars = mb_strlen($prompt_audio, 'UTF-8');
                $segundos_auto = $duracion_forzada !== null ? $duracion_forzada : max(1.5, min(15.0, round(($num_chars / 14.5) + 0.2, 1)));
                $prompt_mm = "<Voice 1> speaking in {$idioma_tts} ({$emocion} tone): \"{$prompt_audio}\"";
                $ruta_json_mm = __DIR__ . '/../workflows/minimax_h3.json';
                $wf_mm = cargarWorkflowJSON($ruta_json_mm, [
                    '__SEED__' => mt_rand(1, 2147483647), '__WIDTH__' => 256, '__HEIGHT__' => 256,
                    '__TIEMPO_SEGUNDOS__' => $segundos_auto, '__STEPS__' => 20, '__SAMPLER__' => 'euler',
                    '__SCHEDULER__' => 'simple', '__MODELO__' => $modelo_mm, '__PROMPT_POSITIVO__' => ''
                ]);
                if (!empty($wf_mm)) {
                    $wf_mm["131"]["inputs"]["prompt"] = $prompt_mm;
                    if (strpos(strtolower($modelo_mm), '.gguf') !== false && isset($wf_mm["127"])) {
                        $wf_mm["127"]["class_type"] = "UnetLoaderGGUF";
                        unset($wf_mm["127"]["inputs"]["weight_dtype"]);
                    }
                    if (isset($wf_mm["149"]["inputs"]["model"])) $wf_mm["149"]["inputs"]["model"][0] = "146";
                    unset($wf_mm["137"], $wf_mm["130"], $wf_mm["122"], $wf_mm["142"]);

                    $wf_mm["131"]["class_type"] = "MiniMaxH3ReferenceToVideo";
                    unset($wf_mm["131"]["inputs"]["image"], $wf_mm["131"]["inputs"]["images"], $wf_mm["131"]["inputs"]["first_frame"]);
                    $wf_mm["131"]["inputs"]["audio_vae"] = ["120", 0];
                    $wf_mm["131"]["inputs"]["ref_image_size"] = "max";
                    if (!empty($ref_file)) {
                        $wf_mm["131_audio_load"] = ["inputs" => ["audio" => $ref_file], "class_type" => "LoadAudio"];
                        $wf_mm["131"]["inputs"]["ref_audios.ref_audio_0"] = ["131_audio_load", 0];
                    }
                    // Prefijamos los IDs con "mm_tts_" para que jamás colisionen con ningún nodo de vídeo
                    foreach ($wf_mm as $k_id => $n_data) {
                        if (isset($n_data['inputs']) && is_array($n_data['inputs'])) {
                            foreach ($n_data['inputs'] as $in_k => $in_v) {
                                if (is_array($in_v) && count($in_v) === 2 && is_string($in_v[0])) {
                                    $n_data['inputs'][$in_k][0] = 'mm_tts_' . $in_v[0];
                                }
                            }
                        }
                        $workflow['mm_tts_' . $k_id] = $n_data;
                    }
                    $output_node = 'mm_tts_121';
                    $output_port = 0;
                }
            }
        } else {
            // OMNIVOICE (Soporta Clonación con Referencia y Diseño Zero-Shot)
            $omni_style = ($emocion === 'whisper') ? 'whisper' : 'None';
            $omni_lang  = ($idioma_tts === 'Chinese') ? 'Chinese' : 'English';
            $idiomas_validos = ['Spanish', 'English', 'French', 'German', 'Russian', 'Chinese'];
            $omni_spoken_lang = in_array($idioma_tts, $idiomas_validos) ? $idioma_tts : 'Auto';

            if (!empty($ref_file)) {
                $workflow['1065'] = ['inputs' => ['value' => $prompt_audio], 'class_type' => 'PrimitiveStringMultiline'];
                $workflow['1134'] = ['inputs' => ['audio' => $ref_file], 'class_type' => 'LoadAudio'];
                $workflow['1130'] = [
                    'inputs' => ['voice_name' => 'none', 'reference_text' => $ref_text, 'trim_start' => 0, 'trim_end' => 0, 'customized' => true, 'opt_audio_input' => ['1134', 0]],
                    'class_type' => 'CharacterVoicesNode'
                ];
                $workflow['1020'] = [
                    'inputs' => [
                        'model_variant' => 'OmniVoice', 'device' => 'auto', 'language' => $omni_spoken_lang,
                        'num_step' => 32, 'guidance_scale' => 2.5, 't_shift' => 0.1, 'speed' => 1.0,
                        'duration' => 0, 'dtype' => 'auto', 'instruct' => '', 'layer_penalty_factor' => 5,
                        'position_temperature' => 5, 'class_temperature' => 0, 'denoise' => true,
                        'preprocess_prompt' => true, 'postprocess_output' => true, 'audio_chunk_duration' => 15,
                        'audio_chunk_threshold' => 30, 'mode' => 'Text to Speech'
                    ], 'class_type' => 'OmniVoiceEngineNode'
                ];
                $workflow['1047'] = [
                    'inputs' => [
                        'text' => ['1065', 0], 'narrator_voice' => 'none', 'seed' => mt_rand(1, 2147483647),
                        'enable_chunking' => true, 'max_chars_per_chunk' => 400, 'chunk_combination_method' => 'auto',
                        'silence_between_chunks_ms' => 100, 'enable_audio_cache' => true, 'batch_size' => 0,
                        'TTS_engine' => ['1020', 0], 'opt_narrator' => ['1130', 0]
                    ], 'class_type' => 'UnifiedTTSTextNode'
                ];
                $output_node = '1047';
                $output_port = 0;
            } else {
                $workflow['1025'] = [
                    'inputs' => [
                        'gender' => $genero, 'age' => $edad, 'pitch' => 'None',
                        'style' => $omni_style, 'accent' => 'None', 'dialect' => 'None',
                        'output_language' => $omni_lang, 'instruct_text' => ''
                    ], 'class_type' => 'OmniVoiceInstructionBuilderNode'
                ];
                $workflow['1020'] = [
                    'inputs' => [
                        'model_variant' => 'OmniVoice', 'device' => 'auto', 'language' => $omni_spoken_lang,
                        'num_step' => 32, 'guidance_scale' => 2.5, 't_shift' => 0.1, 'speed' => 1.0,
                        'duration' => 0, 'dtype' => 'auto', 'instruct' => '', 'layer_penalty_factor' => 5,
                        'position_temperature' => 5, 'class_temperature' => 0, 'denoise' => true,
                        'preprocess_prompt' => true, 'postprocess_output' => true, 'audio_chunk_duration' => 15,
                        'audio_chunk_threshold' => 30, 'mode' => 'Voice Design'
                    ], 'class_type' => 'OmniVoiceEngineNode'
                ];
                $workflow['1017'] = [
                    'inputs' => [
                        'reference_text' => $prompt_audio, 'seed' => mt_rand(1, 2147483647),
                        'voice_instruction' => ['1025', 0], 'TTS_engine' => ['1020', 0]
                    ], 'class_type' => 'UnifiedVoiceDesignerNode'
                ];
                $output_node = '1017';
                $output_port = 1;
            }
        }
    } elseif ($engine === 'sfx') {
        $workflow['2020'] = ['inputs' => ['ckpt_name' => 'stable-audio-open-1.0.safetensors'], 'class_type' => 'CheckpointLoaderSimple'];
        $workflow['2021'] = ['inputs' => ['clip_name' => 't5-base.safetensors', 'type' => 'stable_audio'], 'class_type' => 'CLIPLoader'];
        $workflow['2022'] = ['inputs' => ['seconds' => $seconds, 'batch_size' => 1], 'class_type' => 'EmptyLatentAudio'];
        $workflow['2023'] = ['inputs' => ['text' => $prompt_audio, 'clip' => ['2021', 0]], 'class_type' => 'CLIPTextEncode'];
        $workflow['2024'] = ['inputs' => ['text' => 'low quality, noise, distortion, artifacts, muddy, clipping', 'clip' => ['2021', 0]], 'class_type' => 'CLIPTextEncode'];
        $workflow['2025'] = [
            'inputs' => [
                'seed' => mt_rand(1, 2147483647), 'steps' => $steps > 0 ? $steps : 50, 'cfg' => 6.0, 'sampler_name' => 'euler', 'scheduler' => 'normal',
                'denoise' => 1.0, 'model' => ['2020', 0], 'positive' => ['2023', 0], 'negative' => ['2024', 0], 'latent_image' => ['2022', 0]
            ], 'class_type' => 'KSampler'
        ];
        $workflow['2026'] = ['inputs' => ['samples' => ['2025', 0], 'vae' => ['2020', 2]], 'class_type' => 'VAEDecodeAudio'];
        $output_node = '2026';
        $output_port = 0;
    }

    return $output_node !== null ? [$output_node, $output_port] : null;
}

// ==============================================================================
// --- HELPER: SEEDVR2 NATIVO (RESTAURACIÓN Y ESCALADO 1-STEP IMAGEN/VÍDEO) ---
// ==============================================================================
function obtenerConfigSeedVR2DesdeBD($pdo) {
    if (!$pdo) return null;
    try {
        $stmt = $pdo->query("SELECT nombre_archivo, vae_requerido FROM modelos_ia WHERE activo = 1 AND LOWER(nombre_archivo) LIKE '%seedvr2%' LIMIT 1");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if ($row && !empty($row['nombre_archivo'])) {
            return [
                'model' => trim($row['nombre_archivo']),
                'vae'   => !empty($row['vae_requerido']) ? basename(str_replace('\\', '/', trim($row['vae_requerido']))) : ''
            ];
        }
    } catch (Throwable $e) {}
    return null;
}

function inyectarNodosSeedVR2(&$workflow, $input_image_ref, $seedvr2_model, $seedvr2_vae, $scale_factor, $seed, $color_method = 'lab', $prefix = 'sv2_', $es_video = false) {	
    $scale_val = max(0.5, min(8.0, floatval($scale_factor)));
    $metodos_validos = ['lab', 'wavelet', 'adain', 'none'];
    if (!in_array($color_method, $metodos_validos, true)) {
        $color_method = 'lab';
    }

    $id_scale = $prefix . 'scale';
    $id_prep  = $prefix . 'prep';
    $id_unet  = $prefix . 'unet';
    $id_vae   = $prefix . 'vae';
    $id_enc   = $prefix . 'enc';
    $id_cond  = $prefix . 'cond';
    $id_samp  = $prefix . 'samp';
    $id_dec   = $prefix . 'dec';
    $id_post  = $prefix . 'post';

    $workflow[$id_scale] = [
        "inputs" => ["upscale_method" => "lanczos", "scale_by" => $scale_val, "image" => $input_image_ref],
        "class_type" => "ImageScaleBy"
    ];
    $workflow[$id_prep] = [
        "inputs" => ["resized_images" => [$id_scale, 0]],
        "class_type" => "SeedVR2Preprocess"
    ];
    $workflow[$id_unet] = [
        "inputs" => ["unet_name" => $seedvr2_model, "weight_dtype" => "default"],
        "class_type" => "UNETLoader"
    ];
    $workflow[$id_vae] = [
        "inputs" => ["vae_name" => $seedvr2_vae],
        "class_type" => "VAELoader"
    ];
    $workflow[$id_enc] = [
        "inputs" => [
            "pixels" => [$id_prep, 0], "vae" => [$id_vae, 0],
            "tile_size" => 512, "overlap" => 128, "temporal_size" => 64, "temporal_overlap" => 8
        ],
        "class_type" => "VAEEncodeTiled"
    ];
    $workflow[$id_cond] = [
        "inputs" => ["model" => [$id_unet, 0], "vae_conditioning" => [$id_enc, 0]],
        "class_type" => "SeedVR2Conditioning"
    ];
    $usar_progressive = false;
    if ($es_video) {
        static $tiene_sv2_progressive = null;
        if ($tiene_sv2_progressive === null) {
            $ch_chk = curl_init(COMFY_URL . '/object_info/SeedVR2ProgressiveSampler');
            curl_setopt($ch_chk, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch_chk, CURLOPT_TIMEOUT, 2);
            $res_chk = curl_exec($ch_chk);
            curl_close($ch_chk);
            $decoded_chk = $res_chk ? json_decode($res_chk, true) : null;
            $tiene_sv2_progressive = is_array($decoded_chk) && isset($decoded_chk['SeedVR2ProgressiveSampler']);
        }
        $usar_progressive = $tiene_sv2_progressive;
    }

    if ($usar_progressive) {
        $workflow[$id_samp] = [
            "inputs" => [
                "seed" => intval($seed), "steps" => 1, "cfg" => 1.0,
                "sampler_name" => "euler", "scheduler" => "simple", "denoise" => 1.0,
                "model" => [$id_unet, 0], "positive" => [$id_cond, 0], "negative" => [$id_cond, 1], "latent" => [$id_enc, 0],
                "frames_per_chunk" => 5,
                "temporal_overlap" => 1,
                "chunking_mode" => "auto"
            ],
            "class_type" => "SeedVR2ProgressiveSampler"
        ];
    } else {
        $workflow[$id_samp] = [
            "inputs" => [
                "seed" => intval($seed), "steps" => 1, "cfg" => 1.0,
                "sampler_name" => "euler", "scheduler" => "simple", "denoise" => 1.0,
                "model" => [$id_unet, 0], "positive" => [$id_cond, 0], "negative" => [$id_cond, 1], "latent_image" => [$id_enc, 0]
            ],
            "class_type" => "KSampler"
        ];
    }
    $workflow[$id_dec] = [
        "inputs" => [
            "samples" => [$id_samp, 0], "vae" => [$id_vae, 0],
            "tile_size" => 512, "overlap" => 128, "temporal_size" => 64, "temporal_overlap" => 8
        ],
        "class_type" => "VAEDecodeTiled"
    ];
    $workflow[$id_post] = [
        "inputs" => [
            "images" => [$id_dec, 0],
            "original_resized_images" => [$id_scale, 0],
            "color_correction_method" => $color_method
        ],
        "class_type" => "SeedVR2PostProcessing"
    ];

    return [$id_post, 0];
}

// ==============================================================================
// --- HELPER: INYECTOR DE REFMODS PARA MINIMAX H3 (IMAGEN Y VÍDEO) ---
// ==============================================================================
function inyectarNodosRefModsMiniMax(&$workflow, $cond_ref, $refmods_list, $retention = 1.0, &$metadata_list = [], $prefix = 'mm_rm_') {
    if (empty($refmods_list) || !is_array($refmods_list)) {
        return $cond_ref;
    }

    $activos = [];
    foreach ($refmods_list as $rm) {
        $nombre = trim((string)($rm['name'] ?? ''));
        if ($nombre === '' || strtolower($nombre) === '(none)') continue;
        $str = max(0.0, min(1.0, floatval($rm['strength'] ?? 1.0)));
        if ($str <= 0.0) continue;
        $copies = max(1, min(10, intval($rm['copies'] ?? 1)));
        $comp = in_array($rm['components'] ?? 'All', ['All', 'Visual', 'Audio'], true) ? $rm['components'] : 'All';
        $activos[] = [
            'name'       => $nombre,
            'strength'   => $str,
            'copies'     => $copies,
            'components' => $comp
        ];
        if (count($activos) >= 8) break;
    }

    if (empty($activos)) {
        return $cond_ref;
    }

    $id_loader = $prefix . 'loader';
    $id_apply  = $prefix . 'apply';

    $loader_inputs = ['show_info' => false];
    for ($i = 1; $i <= 8; $i++) {
        $slot = $activos[$i - 1] ?? null;
        if ($slot) {
            $loader_inputs["mod_{$i}"]        = $slot['name'];
            $loader_inputs["strength_{$i}"]   = $slot['strength'];
            $loader_inputs["copies_{$i}"]     = $slot['copies'];
            $loader_inputs["components_{$i}"] = $slot['components'];

            $extra = [];
            if ($slot['copies'] > 1) $extra[] = "x{$slot['copies']}";
            if ($slot['components'] !== 'All') $extra[] = $slot['components'];
            $sufijo = !empty($extra) ? (', ' . implode(', ', $extra)) : '';
            $metadata_list[] = $slot['name'] . " ({$slot['strength']}{$sufijo})";
        } else {
            $loader_inputs["mod_{$i}"]      = "(none)";
            $loader_inputs["strength_{$i}"] = 1.0;
            $loader_inputs["copies_{$i}"]   = 1;
        }
    }

    $workflow[$id_loader] = [
        "inputs"     => $loader_inputs,
        "class_type" => "MiniMaxH3RefModsLoader"
    ];

    $ret_val = max(0.0, min(1.0, floatval($retention)));
    $workflow[$id_apply] = [
        "inputs" => [
            "conditioning"    => $cond_ref,
            "mods"            => [$id_loader, 0],
            "override"        => false,
            "retention"       => $ret_val,
            "curve_direction" => "constant",
            "scramble_seed"   => -1,
            "curve_shape"     => "linear",
            "curve_value"     => 1.0
        ],
        "class_type" => "MiniMaxH3RefModApply"
    ];

    return [$id_apply, 0];
}

// ==============================================================================
// --- HELPER: LECTURA DE METADATOS REALES DE VÍDEO CON FFPROBE (V2V) ----------
// ==============================================================================
function obtenerInfoVideoFFprobe(string $rutaVideo): array {
    $info = ['fps' => 24.0, 'frames' => 0];
    $cmd = 'ffprobe -v error -count_frames -select_streams v:0 -show_entries stream=r_frame_rate,nb_read_frames,duration -of csv=p=0 ' . escapeshellarg($rutaVideo);
    $raw = trim((string)exec($cmd));
    if ($raw !== '') {
        $parts = array_map('trim', explode(',', $raw));
        if (!empty($parts[0])) {
            if (strpos($parts[0], '/') !== false) {
                [$n, $d] = explode('/', $parts[0], 2);
                if (floatval($d) > 0) $info['fps'] = floatval($n) / floatval($d);
            } elseif (is_numeric($parts[0]) && floatval($parts[0]) > 0) {
                $info['fps'] = floatval($parts[0]);
            }
        }
        if ($info['fps'] <= 0.0 || $info['fps'] > 120.0) $info['fps'] = 24.0;

        if (!empty($parts[2]) && is_numeric($parts[2]) && intval($parts[2]) > 0) {
            $info['frames'] = intval($parts[2]);
        } elseif (!empty($parts[1]) && is_numeric($parts[1]) && floatval($parts[1]) > 0) {
            $info['frames'] = max(1, intval(round(floatval($parts[1]) * $info['fps'])));
        }
    }
    return $info;
}

// ==============================================================================
// --- HELPER: EXTRACTOR DE ÚLTIMOS N FOTOGRAMAS EXACTOS (MINIMAX 5f / LTX 9f) --
// ==============================================================================
function extraerUltimosFotogramasClip(string $rutaVideo, string $rutaSalidaMp4, int $numFrames = 5, float $fpsForzado = 0.0): bool {
    $numFrames = max(5, $numFrames);
    $fps = $fpsForzado;

    if ($fps <= 0.0) {
        $probe = trim((string)exec('ffprobe -v error -select_streams v:0 -show_entries stream=r_frame_rate -of csv=p=0 ' . escapeshellarg($rutaVideo)));
        if (strpos($probe, '/') !== false) {
            [$num, $den] = explode('/', $probe, 2);
            if (floatval($den) > 0) $fps = floatval($num) / floatval($den);
        } elseif (is_numeric($probe) && floatval($probe) > 0) {
            $fps = floatval($probe);
        }
        if ($fps <= 0.0 || $fps > 120.0) $fps = 24.0;
    }

    $fpsStr = rtrim(rtrim(number_format($fps, 3, '.', ''), '0'), '.');
    $vf = "reverse,trim=end_frame={$numFrames},reverse,setpts=N/({$fpsStr}*TB)";

    // Intento rápido leyendo los últimos 2s del vídeo
    $cmd = sprintf(
        'ffmpeg -y -sseof -2.0 -i %s -vf %s -r %s -frames:v %d -c:v libx264 -pix_fmt yuv420p -an -preset ultrafast -crf 15 %s 2>&1',
        escapeshellarg($rutaVideo),
        escapeshellarg($vf),
        $fpsStr,
        $numFrames,
        escapeshellarg($rutaSalidaMp4)
    );
    exec($cmd, $out, $code);

    // Fallback para clips cortos (< 2s)
    if ($code !== 0 || !file_exists($rutaSalidaMp4) || filesize($rutaSalidaMp4) < 500) {
        @unlink($rutaSalidaMp4);
        $cmdFallback = sprintf(
            'ffmpeg -y -i %s -vf %s -r %s -frames:v %d -c:v libx264 -pix_fmt yuv420p -an -preset ultrafast -crf 15 %s 2>&1',
            escapeshellarg($rutaVideo),
            escapeshellarg($vf),
            $fpsStr,
            $numFrames,
            escapeshellarg($rutaSalidaMp4)
        );
        exec($cmdFallback, $out2, $code);
    }

    return ($code === 0 && file_exists($rutaSalidaMp4) && filesize($rutaSalidaMp4) > 500);
}

// ==============================================================================
// --- HELPER: AUTO-RECORTE DE SOLAPAMIENTO INICIAL (MINIMAX 5f / LTX 9f) -------
// ==============================================================================
if (!function_exists('recortarSolapamientoVideoBinario')) {
    function recortarSolapamientoVideoBinario(string $mp4Binary, int $frames = 5, float $fps = 24.0): string {
        if ($frames <= 0 || strlen($mp4Binary) < 1000) {
            return $mp4Binary;
        }

        $tmpIn  = sys_get_temp_dir() . '/vid_trim_in_' . uniqid() . '.mp4';
        $tmpOut = sys_get_temp_dir() . '/vid_trim_out_' . uniqid() . '.mp4';
        file_put_contents($tmpIn, $mp4Binary);

        // Detectamos los FPS reales del MP4 para sincronizar exactamente el corte de audio
        $realFps = $fps;
        $probe = trim((string)exec('ffprobe -v error -select_streams v:0 -show_entries stream=r_frame_rate -of csv=p=0 ' . escapeshellarg($tmpIn)));
        if (strpos($probe, '/') !== false) {
            [$num, $den] = explode('/', $probe, 2);
            if (floatval($den) > 0) $realFps = floatval($num) / floatval($den);
        } elseif (is_numeric($probe) && floatval($probe) > 0) {
            $realFps = floatval($probe);
        }
        if ($realFps <= 0.0 || $realFps > 120.0) $realFps = max(1.0, $fps);

        $startSec = number_format($frames / $realFps, 6, '.', '');
        $vf = "trim=start_frame={$frames},setpts=PTS-STARTPTS";
        $af = "atrim=start={$startSec},asetpts=PTS-STARTPTS";

        // Intento 1: recorte exacto de vídeo + audio sincronizado
        $cmd = sprintf(
            'ffmpeg -y -i %s -vf %s -af %s -c:v libx264 -pix_fmt yuv420p -crf 19 -preset fast -c:a aac -b:a 192k -movflags +faststart %s 2>&1',
            escapeshellarg($tmpIn),
            escapeshellarg($vf),
            escapeshellarg($af),
            escapeshellarg($tmpOut)
        );
        exec($cmd, $out, $code);

        // Fallback si el vídeo no trae pista de audio
        if ($code !== 0 || !file_exists($tmpOut) || filesize($tmpOut) < 1000) {
            @unlink($tmpOut);
            $cmdNoAud = sprintf(
                'ffmpeg -y -i %s -vf %s -an -c:v libx264 -pix_fmt yuv420p -crf 19 -preset fast -movflags +faststart %s 2>&1',
                escapeshellarg($tmpIn),
                escapeshellarg($vf),
                escapeshellarg($tmpOut)
            );
            exec($cmdNoAud, $out2, $code);
        }

        $resultado = ($code === 0 && file_exists($tmpOut) && filesize($tmpOut) > 1000)
            ? (file_get_contents($tmpOut) ?: $mp4Binary)
            : $mp4Binary;

        @unlink($tmpIn);
        @unlink($tmpOut);
        return $resultado;
    }
}

// ==============================================================================
// --- HELPER: COMPOSICIÓN NATIVA POR MÁSCARA (SIN IMPACT PACK / DETAILER) ---
// ==============================================================================
function inyectarComposicionMascaraNativa(&$workflow, $dest_img_ref, $src_img_ref, $mask_ref, $mask_blur = 4, $prefix = 'nmask_') {
    $final_mask_ref = $mask_ref;

    if ($mask_blur > 0) {
        $blur_rad = max(1, min(31, intval($mask_blur)));
        $blur_sig = max(0.1, min(10.0, round($blur_rad / 2.0, 2)));

        $id_m2i  = $prefix . 'm2i';
        $id_blur = $prefix . 'blur';
        $id_i2m  = $prefix . 'i2m';

        $workflow[$id_m2i] = [
            "inputs" => ["mask" => $mask_ref],
            "class_type" => "MaskToImage"
        ];
        $workflow[$id_blur] = [
            "inputs" => [
                "image" => [$id_m2i, 0],
                "blur_radius" => $blur_rad,
                "sigma" => $blur_sig
            ],
            "class_type" => "ImageBlur"
        ];
        $workflow[$id_i2m] = [
            "inputs" => [
                "image" => [$id_blur, 0],
                "channel" => "red"
            ],
            "class_type" => "ImageToMask"
        ];
        $final_mask_ref = [$id_i2m, 0];
    }

    $id_comp = $prefix . 'comp';
    $workflow[$id_comp] = [
        "inputs" => [
            "destination" => $dest_img_ref,
            "source" => $src_img_ref,
            "x" => 0,
            "y" => 0,
            "resize_source" => true,
            "mask" => $final_mask_ref
        ],
        "class_type" => "ImageCompositeMasked"
    ];

    return [$id_comp, 0];
}

// ==============================================================================
// --- HELPER: ADAPTADOR AUTOMÁTICO DE TEXT ENCODERS (SAFETENSORS <-> GGUF) ---
// ==============================================================================
function normalizarCargadoresClipGGUF(&$workflow) {
    if (!is_array($workflow)) return;

    $mapa_a_gguf = [
        'CLIPLoader'          => 'CLIPLoaderGGUF',
        'DualCLIPLoader'      => 'DualCLIPLoaderGGUF',
        'TripleCLIPLoader'    => 'TripleCLIPLoaderGGUF',
        'QuadrupleCLIPLoader' => 'QuadrupleCLIPLoaderGGUF'
    ];
    $mapa_a_nativo = array_flip($mapa_a_gguf);
    $claves_clip = ['clip_name', 'clip_name1', 'clip_name2', 'clip_name3', 'clip_name4'];

    foreach ($workflow as &$nodo) {
        if (!isset($nodo['class_type'], $nodo['inputs']) || !is_array($nodo['inputs'])) {
            continue;
        }

        $ct = $nodo['class_type'];
        if (!isset($mapa_a_gguf[$ct]) && !isset($mapa_a_nativo[$ct])) {
            continue;
        }

        $usa_gguf = false;
        foreach ($claves_clip as $clave) {
            if (!empty($nodo['inputs'][$clave]) && is_string($nodo['inputs'][$clave])) {
                if (str_ends_with(strtolower(trim($nodo['inputs'][$clave])), '.gguf')) {
                    $usa_gguf = true;
                    break;
                }
            }
        }

        if ($usa_gguf && isset($mapa_a_gguf[$ct])) {
            $nodo['class_type'] = $mapa_a_gguf[$ct];
            unset($nodo['inputs']['device']);
        } elseif (!$usa_gguf && isset($mapa_a_nativo[$ct])) {
            $nodo['class_type'] = $mapa_a_nativo[$ct];
        }
    }
    unset($nodo);
}

// ==============================================================================
// --- HELPER: SUBIDA DE FONDO PERSONALIZADO PARA REMBG (IMAGEN O VÍDEO) ---
// ==============================================================================
function subirFondoRembgAComfy($data_url_or_b64) {
    if (empty($data_url_or_b64) || !is_string($data_url_or_b64)) {
        return ['filename' => '', 'is_video' => false];
    }

    $is_vid = (strpos($data_url_or_b64, 'data:video/') === 0);
    $raw_b64 = (strpos($data_url_or_b64, 'base64,') !== false)
        ? explode('base64,', $data_url_or_b64, 2)[1]
        : $data_url_or_b64;

    $ext  = $is_vid ? 'mp4' : 'png';
    $mime = $is_vid ? 'video/mp4' : 'image/png';
    $tmp  = sys_get_temp_dir() . '/rembg_bg_' . uniqid() . '.' . $ext;
    file_put_contents($tmp, base64_decode($raw_b64));

    $cfile = function_exists('curl_file_create')
        ? curl_file_create($tmp, $mime, 'rembg_bg.' . $ext)
        : '@' . realpath($tmp);

    $ch = curl_init(COMFY_URL . '/upload/image');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, ['image' => $cfile, 'type' => 'input', 'overwrite' => 'true']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);
    @unlink($tmp);

    return [
        'filename' => $res['name'] ?? '',
        'is_video' => $is_vid
    ];
}

// ==============================================================================
// --- HELPER UNIVERSAL: INYECTOR REMBG DUAL (WAS NODE SUITE + REMOVEBG SET) ---
// ==============================================================================
function inyectarNodosRembg(&$workflow, $input_img_ref, $cfg, $es_video = false, $prefix = 'rmbg_') {
    $model          = trim((string)($cfg['model'] ?? 'isnet-general-use'));
    $bg_mode        = in_array($cfg['bg_mode'] ?? 'transparent', ['transparent', 'color', 'image', 'mask'], true) ? $cfg['bg_mode'] : 'transparent';
    $bg_color       = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($cfg['bg_color'] ?? '')) ? $cfg['bg_color'] : '#000000';
    $refine_edges   = !empty($cfg['refine_edges']);
    $mask_threshold = max(0.0, min(1.0, floatval($cfg['mask_threshold'] ?? 0.0)));
    $batch_size     = max(1, min(16, intval($cfg['batch_size'] ?? ($es_video ? 4 : 1))));
    $bg_filename    = (string)($cfg['bg_filename'] ?? '');
    $bg_is_video    = !empty($cfg['bg_is_video']);

    // =========================================================================
    // MOTOR A: ComfyUI-RemoveBackground_SET (BiRefNet, BEN2, InSPyReNet, etc.)
    // =========================================================================
    if (str_starts_with($model, 'SET::')) {
        $partes = explode('::', $model, 3);
        $loader_class = $partes[1] ?? '';
        $model_name   = $partes[2] ?? '';

        $loaders_permitidos = [
            'AutoDownloadBiRefNetModel_SET',
            'AutoDownloadBENModel_SET',
            'AutoDownloadInSPyReNetModel_SET',
            'AutoDownloadRMFormerModel_SET',
            'AutoDownloadISNetModel_SET',
            'AutoDownloadMODNetModel_SET',
            'AutoDownloadU2NetModel_SET',
            'AutoDownloadBASNetModel_SET',
            'AutoDownloadFSANetModel_SET',
            'AutoDownloadPGNetModel_SET',
            'AutoDownloadBADISModel_SET',
            'AutoDownloadESNetModel_SET',
            'LoadRembgByBiRefNetModel_SET'
        ];

        if (!in_array($loader_class, $loaders_permitidos, true) || $model_name === '') {
            $loader_class = 'AutoDownloadBiRefNetModel_SET';
            $model_name   = 'General (424 MiB)';
        }

        $id_loader = $prefix . 'set_loader';
        $id_proc   = $prefix . 'set_proc';

        if ($loader_class === 'LoadRembgByBiRefNetModel_SET') {
            $workflow[$id_loader] = [
                'inputs' => [
                    'model'  => $model_name,
                    'device' => 'AUTO',
                    'dtype'  => $es_video ? 'float16' : 'AUTO'
                ],
                'class_type' => $loader_class
            ];
            $w_ref = 1024;
            $h_ref = 1024;
        } else {
            $workflow[$id_loader] = [
                'inputs' => [
                    'model_name' => $model_name,
                    'device'     => 'AUTO',
                    'dtype'      => $es_video ? 'float16' : 'AUTO'
                ],
                'class_type' => $loader_class
            ];
            // Puertos 1 y 2 son train_w y train_h nativos del modelo
            $w_ref = [$id_loader, 1];
            $h_ref = [$id_loader, 2];
        }

        $proc_inputs = [
            'model'          => [$id_loader, 0],
            'images'         => $input_img_ref,
            'width'          => $w_ref,
            'height'         => $h_ref,
            'upscale_method' => 'bicubic',
            'blur_size'      => $refine_edges ? 90 : 16,
            'blur_size_two'  => $refine_edges ? 6 : 2,
            'fill_color'     => ($bg_mode === 'color'),
            'color'          => $bg_color,
            'mask_threshold' => $mask_threshold,
            'batch_size'     => $es_video ? $batch_size : 1,
            'out_dtype'      => $es_video ? 'float16' : 'AUTO'
        ];

        if ($bg_mode === 'image' && $bg_filename !== '') {
            $id_bg = $prefix . 'set_bg';
            if ($bg_is_video) {
                $workflow[$id_bg] = [
                    'inputs' => [
                        'video' => $bg_filename, 'force_rate' => 0, 'force_size' => 'Disabled',
                        'custom_width' => 0, 'custom_height' => 0, 'frame_load_cap' => 0,
                        'skip_first_frames' => 0, 'select_every_nth' => 1
                    ],
                    'class_type' => 'VHS_LoadVideo'
                ];
            } else {
                $workflow[$id_bg] = [
                    'inputs' => ['image' => $bg_filename, 'upload' => 'image'],
                    'class_type' => 'LoadImage'
                ];
            }
            $proc_inputs['background'] = [$id_bg, 0];
        }

        $workflow[$id_proc] = [
            'inputs'     => $proc_inputs,
            'class_type' => 'RembgByBiRefNetAdvanced_SET'
        ];

        if ($bg_mode === 'mask') {
            $id_m2i = $prefix . 'set_m2i';
            $workflow[$id_m2i] = [
                'inputs'     => ['mask' => [$id_proc, 1]],
                'class_type' => 'MaskToImage'
            ];
            return [$id_m2i, 0];
        }

        return [$id_proc, 0];
    }

    // =========================================================================
    // MOTOR B: WAS Node Suite (Image Rembg) + Composición Nativa ComfyUI
    // =========================================================================
    $was_validos = ['isnet-general-use', 'isnet-anime', 'u2net_human_seg', 'u2net', 'u2netp', 'silueta'];
    $was_model = in_array($model, $was_validos, true) ? $model : 'isnet-general-use';
    $id_was = $prefix . 'was';

    // Transparente o Solo Máscara: salida directa del nodo WAS
    if ($bg_mode === 'transparent' || $bg_mode === 'mask') {
        $workflow[$id_was] = [
            'inputs' => [
                'images'                             => $input_img_ref,
                'transparency'                       => ($bg_mode === 'transparent'),
                'model'                              => $was_model,
                'post_processing'                    => $refine_edges,
                'only_mask'                          => ($bg_mode === 'mask'),
                'alpha_matting'                      => $refine_edges,
                'alpha_matting_foreground_threshold' => 240,
                'alpha_matting_background_threshold' => 10,
                'alpha_matting_erode_size'           => 10,
                'background_color'                   => 'none'
            ],
            'class_type' => 'Image Rembg (Remove Background)'
        ];
        return [$id_was, 0];
    }

    // Color Sólido (cualquier hex) o Sustitución por Imagen: máscara WAS + composición nativa
    $workflow[$id_was] = [
        'inputs' => [
            'images'                             => $input_img_ref,
            'transparency'                       => false,
            'model'                              => $was_model,
            'post_processing'                    => $refine_edges,
            'only_mask'                          => true,
            'alpha_matting'                      => $refine_edges,
            'alpha_matting_foreground_threshold' => 240,
            'alpha_matting_background_threshold' => 10,
            'alpha_matting_erode_size'           => 10,
            'background_color'                   => 'none'
        ],
        'class_type' => 'Image Rembg (Remove Background)'
    ];

    $id_i2m = $prefix . 'was_i2m';
    $id_sz  = $prefix . 'was_sz';
    $id_bg  = $prefix . 'was_bg';
    $id_cmp = $prefix . 'was_comp';

    $workflow[$id_i2m] = [
        'inputs'     => ['image' => [$id_was, 0], 'channel' => 'red'],
        'class_type' => 'ImageToMask'
    ];
    $workflow[$id_sz] = [
        'inputs'     => ['image' => $input_img_ref],
        'class_type' => 'GetImageSize'
    ];

    if ($bg_mode === 'image' && $bg_filename !== '') {
        $id_bg_load = $prefix . 'was_bg_load';
        $workflow[$id_bg_load] = [
            'inputs'     => ['image' => $bg_filename, 'upload' => 'image'],
            'class_type' => 'LoadImage'
        ];
        $workflow[$id_bg] = [
            'inputs' => [
                'upscale_method' => 'bicubic',
                'width'          => [$id_sz, 0],
                'height'         => [$id_sz, 1],
                'crop'           => 'center',
                'image'          => [$id_bg_load, 0]
            ],
            'class_type' => 'ImageScale'
        ];
    } else {
        $color_int = hexdec(ltrim($bg_color, '#'));
        $workflow[$id_bg] = [
            'inputs' => [
                'width'      => [$id_sz, 0],
                'height'     => [$id_sz, 1],
                'batch_size' => 1,
                'color'      => $color_int
            ],
            'class_type' => 'EmptyImage'
        ];
    }

    $workflow[$id_cmp] = [
        'inputs' => [
            'destination'   => [$id_bg, 0],
            'source'        => $input_img_ref,
            'x'             => 0,
            'y'             => 0,
            'resize_source' => false,
            'mask'          => [$id_i2m, 0]
        ],
        'class_type' => 'ImageCompositeMasked'
    ];

    return [$id_cmp, 0];
}

// ==============================================================================
// --- MÓDULO GPU: GENERACIÓN, EDICIÓN, VÍDEO Y ENSAMBLAJE DE WORKFLOWS ---
// ==============================================================================

if ($action === 'generar_imagen') {

    // Variables Post
    $selector = trim($_POST['selector'] ?? '[SDXL]'); 
    $posPrompt = $_POST['prompt'] ?? "";
	
	// ====================================================================
    // --- 🎵 INTERCEPTOR VIP OMNÍVORO: AUDIO AUTÓNOMO (STANDALONE) 🎵 ---
    // ====================================================================
    $audioConfigPro = !empty($_POST['audio_params']) ? json_decode($_POST['audio_params'], true) : [];

    $engine_pro   = $audioConfigPro['engine'] ?? ($_POST['engine'] ?? ($_POST['audio_pro_engine'] ?? 'sfx'));
    $prompt_audio = trim($audioConfigPro['prompt_text'] ?? ($_POST['prompt_text'] ?? ($_POST['audio_pro_prompt'] ?? ($_POST['sfx_prompt'] ?? ''))));
    $ref_file_pro = $audioConfigPro['ref_file'] ?? ($_POST['ref_file'] ?? ($_POST['audio_pro_file'] ?? ''));
    $ref_text_pro = trim($audioConfigPro['ref_text'] ?? ($_POST['ref_text'] ?? ($_POST['audio_pro_text'] ?? '')));
    $seconds_pro  = floatval($audioConfigPro['seconds'] ?? ($_POST['seconds'] ?? ($_POST['sfx_seconds'] ?? 5.0)));
    $steps_pro    = intval($audioConfigPro['steps'] ?? ($_POST['steps'] ?? ($_POST['sfx_steps'] ?? 20)));
    $speed_pro    = floatval($audioConfigPro['speed'] ?? ($_POST['speed'] ?? 1.0));
    
    $silence_raw  = $audioConfigPro['remove_silence'] ?? ($_POST['remove_silence'] ?? '1');
    $silence_pro  = ($silence_raw === '1' || $silence_raw === true || $silence_raw === 'true');

    // NUEVAS VARIABLES MULTI-MOTOR
    $tts_engine_pro  = $audioConfigPro['tts_engine'] ?? ($_POST['tts_engine'] ?? 'f5');
    $tts_emotion_pro = $audioConfigPro['tts_emotion'] ?? ($_POST['tts_emotion'] ?? 'calm');
    $idioma_tts 	 = $audioConfigPro['tts_language'] ?? ($_POST['tts_language'] ?? 'Spanish');
    $genero_pro      = $audioConfigPro['tts_gender'] ?? ($_POST['tts_gender'] ?? 'male');
    $edad_pro        = $audioConfigPro['tts_age'] ?? ($_POST['tts_age'] ?? 'None');

    // --- NUEVO: FILTRO BPE PARA AUDIO Y VÍDEO ---
    $acentos_mayus = ['Á', 'É', 'Í', 'Ó', 'Ú', 'Ñ', 'Ä', 'Ë', 'Ï', 'Ö', 'Ü'];
    $acentos_minus = ['á', 'é', 'í', 'ó', 'ú', 'ñ', 'ä', 'ë', 'ï', 'ö', 'ü'];
    if (isset($prompt_audio)) $prompt_audio = str_replace($acentos_mayus, $acentos_minus, $prompt_audio);
    // if (isset($posPrompt)) $posPrompt = str_replace($acentos_mayus, $acentos_minus, $posPrompt); // Comentat per a evitar canvis en text d'imatges 
    // --------------------------------------------

    // 2. ESCUDO CORTAFUEGOS: Detección inteligente de Audio Puro
    $is_audio_standalone = false;

    // Si NO viene empaquetado como vídeo (audio_params vacío), evaluamos de forma agresiva si es audio.
    if (empty($_POST['audio_params'])) {
        $flag_forzado = ($_POST['enable_audio_pro'] ?? '') === 'true' || ($_POST['audio_enabled'] ?? '') === 'true' || ($_POST['standalone'] ?? '') === '1';
        $selector_es_audio = (strpos(strtoupper($selector), '[AUDIO') !== false);
        $hay_texto_audio_exclusivo = (!empty($prompt_audio) && $prompt_audio !== $posPrompt);
        
        // Si hay cualquier mínima señal de que quiere audio, lo atrapamos
        if ($flag_forzado || $selector_es_audio || $hay_texto_audio_exclusivo || !empty($ref_file_pro)) {
            $is_audio_standalone = true;
        } elseif (empty(trim($posPrompt)) && (isset($_POST['engine']) || isset($_POST['tts_engine']))) {
            $is_audio_standalone = true;
        }
    }

    // 🛡️ ESCUDO FOLEY A PRUEBA DE BALAS
    if (!$is_audio_standalone && strtolower(trim($engine_pro)) === 'foley') {
        echo json_encode(['error' => __('err_empty_foley') ?? 'Hunyuan Foley necesita que cargues un vídeo en el visor principal para generar el sonido sincronizado.']);
        exit();
    }

    if ($is_audio_standalone) {
        
        // Rescatamos el texto si se quedó en el prompt principal por culpa del JS
        if (empty($prompt_audio) && !empty(trim($posPrompt))) {
            $prompt_audio = trim($posPrompt);
        }
        if (empty($prompt_audio)) {
            $prompt_audio = "Audio Standalone Generation";
        }
        
        $workflow = [];
        $output_port = 0; // 🛠️ CORRECCIÓN 5: Subimos el puerto
        
        if ($engine_pro === 'tts') {
           
            if ($tts_engine_pro === 'f5') {
                $workflow['1010'] = ['inputs' => ['audio' => $ref_file_pro], 'class_type' => 'LoadAudio'];
                $workflow['1011'] = [
                    'inputs' => [
                        'sample_audio' => ['1010', 0], 'sample_text' => $ref_text_pro, 'speech' => $prompt_audio,
                        'speed' => $speed_pro, 'seed' => mt_rand(1, 2147483647), 'model' => 'F5v1',
                        'vocoder' => 'auto', 'model_type' => 'F5TTS_v1_Base', 'remove_silence' => $silence_pro
                    ], 'class_type' => 'F5TTSAudioInputs'
                ];
                $output_node = '1011';
                
            } elseif ($tts_engine_pro === 'indextts') {
                $workflow['1125'] = [
                    'inputs' => [
                        'Happy' => ($tts_emotion_pro === 'happy') ? 0.85 : 0.1, 'Angry' => ($tts_emotion_pro === 'angry') ? 0.85 : 0.1,
                        'Sad' => ($tts_emotion_pro === 'sad') ? 0.85 : 0.1, 'Calm' => ($tts_emotion_pro === 'calm') ? 0.85 : 0.1,
                        'Surprised' => 0.1, 'Afraid' => 0.1, 'Disgusted' => 0.1, 'Melancholic' => 0.1, 'emotion_radar_canvas' => ""
                    ], 'class_type' => 'IndexTTSEmotionOptionsNode'
                ];
                $workflow['1065'] = ['inputs' => ['value' => $prompt_audio], 'class_type' => 'PrimitiveStringMultiline'];
                
                $workflow['1134'] = ['inputs' => ['audio' => $ref_file_pro], 'class_type' => 'LoadAudio'];
                $workflow['1130'] = ['inputs' => ['voice_name' => 'none', 'reference_text' => $ref_text_pro, 'trim_start' => 0, 'trim_end' => 0, 'customized' => true, 'opt_audio_input' => ['1134', 0]], 'class_type' => 'CharacterVoicesNode'];
                
                $workflow['1123'] = [
                    'inputs' => [
                        'language' => $idioma_tts,
                        'model_path' => 'IndexTTS-2', 'device' => 'auto', 'emotion_alpha' => 0.7, 'use_random' => false,
                        'max_text_tokens_per_segment' => 120, 'interval_silence' => 200, 'temperature' => 0.8, 'top_p' => 0.8,
                        'top_k' => 30, 'do_sample' => true, 'length_penalty' => 0, 'num_beams' => 3, 'repetition_penalty' => 9.5,
                        'max_mel_tokens' => 1500, 'use_fp16' => true, 'use_deepspeed' => true, 'use_cuda_kernel' => 'auto',
                        'use_torch_compile' => false, 'use_accel' => false, 'stream_return' => false, 'more_segment_before' => 0, 'low_vram' => false,
                        'emotion_control' => ['1125', 0]
                    ], 'class_type' => 'IndexTTSEngineNode'
                ];
                $workflow['1047'] = [
                    'inputs' => [
                        'text' => ['1065', 0], 'narrator_voice' => 'none', 'seed' => mt_rand(1, 2147483647), 'enable_chunking' => true,
                        'max_chars_per_chunk' => 400, 'chunk_combination_method' => 'auto', 'silence_between_chunks_ms' => 100,
                        'enable_audio_cache' => true, 'batch_size' => 0, 'TTS_engine' => ['1123', 0], 'opt_narrator' => ['1130', 0]
                    ], 'class_type' => 'UnifiedTTSTextNode'
                ];
                $output_node = '1047';
                
            } else {
                // OMNIVOICE
                // 🛠️ CORRECCIÓN 6
                $omni_style = ($tts_emotion_pro === 'whisper') ? 'whisper' : 'None';
                $omni_lang  = ($idioma_tts === 'Chinese') ? 'Chinese' : 'English';

                $workflow['1025'] = [
                    'inputs' => [
                        'gender' => $genero_pro, 'age' => $edad_pro, 'pitch' => 'None',
                        'style' => $omni_style, 'accent' => 'None', 'dialect' => 'None',
                        'output_language' => $omni_lang, 'instruct_text' => ''
                    ], 'class_type' => 'OmniVoiceInstructionBuilderNode'
                ];

                $workflow['1020'] = [
                    'inputs' => [
                        'model_variant' => 'OmniVoice', 'device' => 'auto', 'language' => 'Auto',
                        'num_step' => 32, 'guidance_scale' => 2, 't_shift' => 0.1, 'speed' => 1.0,
                        'duration' => 0, 'dtype' => 'auto', 'instruct' => '', 'layer_penalty_factor' => 5,
                        'position_temperature' => 5, 'class_temperature' => 0, 'denoise' => true,
                        'preprocess_prompt' => true, 'postprocess_output' => true, 'audio_chunk_duration' => 15,
                        'audio_chunk_threshold' => 30, 'mode' => 'Voice Design'
                    ], 'class_type' => 'OmniVoiceEngineNode'
                ];

                $workflow['1017'] = [
                    'inputs' => [
                        'reference_text' => $prompt_audio, 'seed' => mt_rand(1, 2147483647),
                        'voice_instruction' => ['1025', 0], 'TTS_engine' => ['1020', 0]
                    ], 'class_type' => 'UnifiedVoiceDesignerNode'
                ];
                
            $output_node = '1017';
                $output_port = 1;
            }
        } elseif ($engine_pro === 'foley') {
            // =======================================================
            // --- ESTRUCTURA HUNYUAN FOLEY (VIDEO TO AUDIO) ---
            // =======================================================
            $video_filename = "none";
            $media_base64 = $_POST['image_data'] ?? null;

            // 🛡️ ESCUDO ANTI-IMÁGENES ESTÁTICAS PARA FOLEY
            $es_video_real = (strpos($media_base64, 'data:video/') === 0);
            if (!$es_video_real) {
                echo json_encode(['error' => __('err_empty_foley') ?? 'Hunyuan Foley necesita que cargues un VÍDEO finalizado en el visor. No puede generar sonido a partir de una imagen estática.']);
                exit();
            }

            // Subimos el vídeo que hay en el visor a ComfyUI asegurando metadatos limpios
			if (!empty($media_base64)) {
				$vidData = strpos($media_base64, 'base64,') !== false ? explode('base64,', $media_base64)[1] : $media_base64;
				$raw_tmp = sys_get_temp_dir() . '/foley_raw_' . uniqid() . '.mp4';
				$tmp_vid = sys_get_temp_dir() . '/foley_api_' . uniqid() . '.mp4';
				file_put_contents($raw_tmp, base64_decode($vidData));

				// Forzamos a FFmpeg a reindexar los metadatos para que Decord los lea sin errores
				if (file_exists($raw_tmp)) {
					shell_exec("ffmpeg -y -i " . escapeshellarg($raw_tmp) . " -c:v libx264 -pix_fmt yuv420p -an " . escapeshellarg($tmp_vid));
					@unlink($raw_tmp);
					if (!file_exists($tmp_vid)) {
						// Si FFmpeg no está disponible en el entorno, usamos el crudo como fallback
						rename($raw_tmp, $tmp_vid);
					}
				}

				$cfile_vid = function_exists('curl_file_create') ? curl_file_create($tmp_vid, 'video/mp4', 'foley_ref.mp4') : '@' . realpath($tmp_vid);
				$ch_vid = curl_init(COMFY_URL . '/upload/image');
				curl_setopt($ch_vid, CURLOPT_POST, true);
				curl_setopt($ch_vid, CURLOPT_POSTFIELDS, ['image' => $cfile_vid]);
				curl_setopt($ch_vid, CURLOPT_RETURNTRANSFER, true);
				$res_vid = json_decode(curl_exec($ch_vid), true);
				@unlink($tmp_vid);

				if (isset($res_vid['name'])) $video_filename = $res_vid['name'];
			}

            if ($video_filename === "none") {
				echo json_encode(['error' => (__('err_foley_no_video') ?? 'Hunyuan Foley necesita que cargues un vídeo en el visor principal para sincronizar el sonido.')]);
				exit();
			}

            $ruta_json = __DIR__ . '/../workflows/Hunyuan_Foley.json';
            $reemplazos = [
                '__PROMPT__' => $prompt_audio,
                '__VIDEO_INPUT__' => $video_filename,
                '__STEPS__' => $steps_pro,
                '__SEED__' => mt_rand(1, 2147483647)
            ];

            $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);
			$output_node = '2'; // El nodo principal HunyuanVideoFoley
			$output_port = 2;   // El puerto que devuelve la pista de audio

        } elseif ($engine_pro === 'sfx') {
            // ESTRUCTURA STABLE AUDIO OPEN (SFX)
            $workflow['2020'] = ['inputs' => ['ckpt_name' => 'stable-audio-open-1.0.safetensors'], 'class_type' => 'CheckpointLoaderSimple'];
            $workflow['2021'] = ['inputs' => ['clip_name' => 't5-base.safetensors', 'type' => 'stable_audio'], 'class_type' => 'CLIPLoader'];
            $workflow['2022'] = ['inputs' => ['seconds' => $seconds_pro, 'batch_size' => 1], 'class_type' => 'EmptyLatentAudio'];
            $workflow['2023'] = ['inputs' => ['text' => $prompt_audio, 'clip' => ['2021', 0]], 'class_type' => 'CLIPTextEncode'];
            $workflow['2024'] = ['inputs' => ['text' => '', 'clip' => ['2021', 0]], 'class_type' => 'CLIPTextEncode'];
            $workflow['2025'] = [
                'inputs' => [
                    'seed' => mt_rand(1, 2147483647), 'steps' => $steps_pro, 'cfg' => 4.5, 'sampler_name' => 'euler', 'scheduler' => 'normal',
                    'denoise' => 1.0, 'model' => ['2020', 0], 'positive' => ['2023', 0], 'negative' => ['2024', 0], 'latent_image' => ['2022', 0]
                ], 'class_type' => 'KSampler'
            ];
            $workflow['2026'] = ['inputs' => ['samples' => ['2025', 0], 'vae' => ['2020', 2]], 'class_type' => 'VAEDecodeAudio'];
            
            $output_node = '2026';
        }

        // 3. Nodo de guardado de audio en ComfyUI
        $workflow['99'] = [
            'inputs' => [
                'filename_prefix' => 'byGarty_Audio_' . strtoupper($engine_pro),
                'audio' => [$output_node, $output_port]
            ],
            'class_type' => 'SaveAudio',
            '_meta' => ['title' => 'Save Output Audio']
        ];
        
        $posPrompt = $prompt_audio;
        $neg_prompt = "N/A (Audio Standalone)";
        $selector = "[AUDIO_" . strtoupper($engine_pro) . "]";
        $model_path = "Audio_" . strtoupper($engine_pro);
        $width = 0; $height = 0; $seed = mt_rand(1, 2147483647);
        $steps = $steps_pro; $cfg = 7.0; $sampler = "dpmpp_3m_sde"; $scheduler = "normal";
        $batch_size = 1; $lora_metadata_list = []; $use_adetailer = false;
        $historial_id = intval($_POST['historial_id'] ?? 0);

        goto EJECUTAR_COMFYUI;
    }
    // ====================================================================
    
    // --- 1.5 NUEVO: INTERCEPTOR DINÁMICO DE MODELOS COMFYUI ---
    $modelo_recibido = !empty($_POST['model_path']) ? $_POST['model_path'] : '';
    
    // Bloqueo de seguridad limpio si el JavaScript envía la orden vacía
    if (empty($modelo_recibido)) {
        echo json_encode(['error' => __('err_no_graphic_model')]);
        exit();
    }
    
    $info_modelo = obtener_info_modelo($modelo_recibido, $pdo, 'comfyui');
    
    // Reasignamos las variables para que el resto del código no se entere del cambio
    $model_path = $info_modelo['nombre_archivo'];
	
	// 👇 UNBUNDLED Y EXTRACCIÓN DE PARÁMETROS JSON 👇
    $es_unbundled_db = isset($info_modelo['es_unbundled']) && $info_modelo['es_unbundled'] == 1;
    
    $vae_requerido = $info_modelo['vae_requerido'] ?? null;
    $te_json = !empty($info_modelo['text_encoders']) ? json_decode($info_modelo['text_encoders'], true) : [];
    
    $te1 = !empty($te_json[0]) ? $te_json[0] : null;
    $te2 = !empty($te_json[1]) ? $te_json[1] : null;
    $te3 = !empty($te_json[2]) ? $te_json[2] : null;
    $te4 = !empty($te_json[3]) ? $te_json[3] : null;
    // 👆 ======================= 👆

    // Si en la base de datos has definido un VAE específico, lo guardamos para luego
    if (!empty($vae_requerido)) {
        $vae_name = $vae_requerido; 
    }
    
    $historial_id = intval($_POST['historial_id'] ?? 0); 
    $width = intval($_POST['width'] ?? 1024);
    $height = intval($_POST['height'] ?? 1024);
    $denoise_slider = floatval($_POST['denoise'] ?? 1.0);
    $batch_size = intval($_POST['batch_size'] ?? 1);
    $video_frames = intval($_POST['video_frames'] ?? 33);
    $video_fps = intval($_POST['video_fps'] ?? 16); 
    
    // --- NUEVOS PARÁMETROS INPAINT ---
    $mask_blur = isset($_POST['mask_blur']) ? intval($_POST['mask_blur']) : 4;
    $inpaint_fill = isset($_POST['inpaint_fill']) ? $_POST['inpaint_fill'] : 'original';
    $inpaint_area = isset($_POST['inpaint_area']) ? $_POST['inpaint_area'] : 'Only Masked';
    
    // --- NUEVOS PARÁMETROS AVANZADOS ---
    $user_steps = isset($_POST['steps']) ? intval($_POST['steps']) : 0;
    $user_cfg = isset($_POST['cfg']) ? floatval($_POST['cfg']) : 0.0;
	$clip_skip = isset($_POST['clip_skip']) ? intval($_POST['clip_skip']) : 1;
    $user_sampler = $_POST['sampler'] ?? "";
    $user_scheduler = $_POST['scheduler'] ?? "";
    $user_seed = (isset($_POST['seed']) && trim($_POST['seed']) !== '') ? intval($_POST['seed']) : -1;
	// Capturamos el Flow Shift (si el usuario lo ha dejado vacío, valdrá null)
    $user_shift = (isset($_POST['flow_shift']) && $_POST['flow_shift'] !== '') ? floatval($_POST['flow_shift']) : null;
    $dynamic_thresholding = filter_var($_POST['dynamic_thresholding'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    
    // Image2Image & Outpainting
    // --- 1. CAPTURA DE IMAGEN INICIAL (EXTRACTOR HÍBRIDO LTX CLIP / I2V FRAME) ---
    $previous_video       = $_POST['previous_video'] ?? null;
    $video_mode_req       = trim((string)($_POST['video_mode'] ?? 'continue'));
    if (!in_array($video_mode_req, ['continue', 'v2v', 'v2v_guide'], true)) {
        $video_mode_req = 'continue';
    }
    $v2v_denoise          = isset($_POST['v2v_denoise']) ? max(0.05, min(1.0, floatval($_POST['v2v_denoise']))) : 0.45;
    $v2v_source_info      = ['fps' => 0.0, 'frames' => 0];
    $v2v_frame_load_cap   = 0;
	
	$v2v_start_sec         = isset($_POST['v2v_start_sec']) ? max(0.0, floatval($_POST['v2v_start_sec'])) : 0.0;
	$v2v_end_sec           = isset($_POST['v2v_end_sec']) ? max(0.0, floatval($_POST['v2v_end_sec'])) : 0.0;
	$v2v_reinsert_req      = (($_POST['v2v_reinsert'] ?? '0') === '1' || ($_POST['v2v_reinsert'] ?? '') === 'true');
	$v2v_skip_first_frames = 0;
	$v2v_selected_frames   = 0;
	$v2v_orig_temp_path    = null;

    $is_chain_chunk       = false; // Bandera para saber si es clip MP4 autoregresivo (LTX 9f / MiniMax 5f / Wan 5f)
    $es_ltx_chain         = (stripos($model_path, 'ltx') !== false);
    $es_minimax_vid_chain = (stripos($model_path, 'minimax') !== false && stripos($model_path, 'image') === false && $selector === '[VIDEO]');
    $es_wan_vid_chain     = (stripos($model_path, 'wan') !== false && $selector === '[VIDEO]');
    $es_hunyuan_vid_chain = (stripos($model_path, 'hunyuan') !== false && $selector === '[VIDEO]');

    if (!empty($previous_video)) {
        $real_vid_path = __DIR__ . '/../galeria/' . basename($previous_video);
        if (file_exists($real_vid_path)) {
            if ($es_ltx_chain) {
                // 🌟 RUTA LTX: Extraemos los ÚLTIMOS 9 FOTOGRAMAS exactos (regla 8k+1) para LTXVImgToVideoInplace
                $tmp_clip = sys_get_temp_dir() . '/ltx_context9_' . uniqid() . '.mp4';
                if (extraerUltimosFotogramasClip($real_vid_path, $tmp_clip, 9)) {
                    $is_chain_chunk = true;
                    $init_image_base64 = base64_encode(file_get_contents($tmp_clip));
                    @unlink($tmp_clip);
                } else {
                    $is_chain_chunk = false;
                    $tmp_frame = sys_get_temp_dir() . '/chain_frame_' . uniqid() . '.png';
                    exec("ffmpeg -y -sseof -0.5 -i " . escapeshellarg($real_vid_path) . " -update 1 -q:v 1 " . escapeshellarg($tmp_frame) . " 2>&1");
                    if (file_exists($tmp_frame)) {
                        $init_image_base64 = base64_encode(file_get_contents($tmp_frame));
                        @unlink($tmp_frame);
                    }
                }
            } elseif ($es_minimax_vid_chain) {
                // 🌟 RUTA MINIMAX H3: Extraemos los ÚLTIMOS 5 FOTOGRAMAS exactos (regla 17k+5) para MiniMaxH3AddGuide
                $tmp_clip = sys_get_temp_dir() . '/mm_context5_' . uniqid() . '.mp4';
                if (extraerUltimosFotogramasClip($real_vid_path, $tmp_clip, 5)) {
                    $is_chain_chunk = true;
                    $init_image_base64 = base64_encode(file_get_contents($tmp_clip));
                    @unlink($tmp_clip);
                } else {
                    // Fallback seguro a 1 fotograma PNG si el clip tiene menos de 5 frames o falla FFmpeg
                    $is_chain_chunk = false;
                    $tmp_frame = sys_get_temp_dir() . '/chain_frame_' . uniqid() . '.png';
                    exec("ffmpeg -y -sseof -0.5 -i " . escapeshellarg($real_vid_path) . " -update 1 -q:v 1 " . escapeshellarg($tmp_frame) . " 2>&1");
                    if (file_exists($tmp_frame)) {
                        $init_image_base64 = base64_encode(file_get_contents($tmp_frame));
                        @unlink($tmp_frame);
                    }
                }
			} elseif ($es_wan_vid_chain || $es_hunyuan_vid_chain) {
                // 🌟 RUTA WAN / HUNYUAN 1.5: Extraemos los ÚLTIMOS 5 FOTOGRAMAS exactos (regla 4k+1) a sus FPS nativos
                $tmp_clip = sys_get_temp_dir() . '/wan_context5_' . uniqid() . '.mp4';
                if (extraerUltimosFotogramasClip($real_vid_path, $tmp_clip, 5, 0.0)) {
                    $is_chain_chunk = true;
                    $init_image_base64 = base64_encode(file_get_contents($tmp_clip));
                    @unlink($tmp_clip);
                } else {
                    $is_chain_chunk = false;
                    $tmp_frame = sys_get_temp_dir() . '/chain_frame_' . uniqid() . '.png';
                    exec("ffmpeg -y -sseof -0.5 -i " . escapeshellarg($real_vid_path) . " -update 1 -q:v 1 " . escapeshellarg($tmp_frame) . " 2>&1");
                    if (file_exists($tmp_frame)) {
                        $init_image_base64 = base64_encode(file_get_contents($tmp_frame));
                        @unlink($tmp_frame);
                    }
                }
            } else {
                // 🌟 RUTA WAN / COGVIDEO / HUNYUAN: Extraemos el ÚLTIMO FOTOGRAMA exacto en PNG para LoadImage
                $is_chain_chunk = false;
                $tmp_frame = sys_get_temp_dir() . '/chain_frame_' . uniqid() . '.png';
                exec("ffmpeg -y -sseof -0.5 -i " . escapeshellarg($real_vid_path) . " -update 1 -q:v 1 " . escapeshellarg($tmp_frame) . " 2>&1");

                if (file_exists($tmp_frame)) {
                    $init_image_base64 = base64_encode(file_get_contents($tmp_frame));
                    @unlink($tmp_frame);
                }
            }
        }
    } else {
        // Si no, leemos la imagen normal de la web
        $init_image_base64 = $_POST['init_image'] ?? null;
    }
	
	// ====================================================================
    // 🛡️ AUTO-ENRUTADOR INTELIGENTE PARA VLM (KREA-2 Y QWEN) 🛡️
    // ====================================================================
    $temp_mod_lower = strtolower($model_path);
    $es_modelo_vlm = (strpos($temp_mod_lower, 'qwen') !== false || strpos($temp_mod_lower, 'krea2') !== false || strpos($temp_mod_lower, 'krea-2') !== false || strpos($temp_mod_lower, 'fibo') !== false);

    // Si el modelo es Krea/Qwen/Fibo, el lienzo principal está vacío, pero el usuario subió foto al IP-Adapter...
    $primera_ipa = $_POST['ipadapter_images'][0] ?? ($_POST['ipadapter_image'] ?? null);
    if ($es_modelo_vlm && empty($init_image_base64) && empty($_POST['has_tray_images']) && !empty($primera_ipa)) {
        $init_image_base64 = $primera_ipa; // Trasvasamos la imagen internamente
        $_POST['ipadapter_enabled'] = 'false'; // Desactivamos la bandera para que no salte la alerta roja
    }
    // ====================================================================
    
    // ====================================================================
    // --- 2. SUBIR IMÁGENES A COMFYUI (MODO CLÁSICO Y MULTICARGA) ---
    // ====================================================================
    $comfy_image_filename = "none";
    $comfy_audio_filename = "none";
    $tray_comfy_filenames = [];

    // A. Subir imágenes de la Bandeja Multicarga al servidor de ComfyUI (CON CURL_MULTI)
    if (isset($_POST['has_tray_images']) && $_POST['has_tray_images'] === 'true') {
        $mh = curl_multi_init();
        $curl_handles = [];
        $temp_files = [];

        // 1. Preparamos todas las peticiones simultáneas
        for ($i = 1; $i <= 9; $i++) {
            if (!empty($_POST["tray_image_$i"])) {
                $tmp_tray = sys_get_temp_dir() . '/tray_img_' . $i . '_' . uniqid() . '.png';
                file_put_contents($tmp_tray, base64_decode($_POST["tray_image_$i"]));
                $temp_files[$i] = $tmp_tray;

                $cfile_tray = function_exists('curl_file_create') ? curl_file_create($tmp_tray, 'image/png', "tray_ref_$i.png") : '@' . realpath($tmp_tray);

                $ch = curl_init(COMFY_URL . '/upload/image');
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, ['image' => $cfile_tray]);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

                curl_multi_add_handle($mh, $ch);
                $curl_handles[$i] = $ch;
            }
        }

        // 2. Ejecutamos todas las subidas en paralelo
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            curl_multi_select($mh);
        } while ($running > 0);

        // 3. Recogemos las respuestas y limpiamos la memoria
        foreach ($curl_handles as $i => $ch) {
            $res_tray = json_decode(curl_multi_getcontent($ch), true);
            if (isset($res_tray['name'])) {
                $tray_comfy_filenames[$i] = $res_tray['name'];
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            @unlink($temp_files[$i]); // Borramos el archivo temporal del disco
        }
        curl_multi_close($mh);
    }

    // B. Subir Imagen Base Clásica o Contexto de Vídeo
    if (!empty($init_image_base64)) {
        $imgData = $init_image_base64;
        $es_video_manual = (strpos($imgData, 'data:video/') === 0);
        if (strpos($imgData, 'base64,') !== false) {
            $imgData = explode('base64,', $imgData)[1];
        }
        $is_video = ($is_chain_chunk || $es_video_manual);

        // Si se sube un MP4 manualmente en MiniMax/Wan/Hunyuan/CogVideo (no LTX, no SeedVR2, no Rembg puro),
        // extraemos su último fotograma exacto en PNG para continuar el vídeo sin reiniciar desde el frame 0
        $es_pure_rembg_pre  = filter_var($_POST['remove_background'] ?? 'false', FILTER_VALIDATE_BOOLEAN)
                              && filter_var($_POST['pure_rembg'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
        $es_seedvr2_pre     = (stripos($model_path, 'seedvr2') !== false);
        $es_v2v_completo    = ($es_video_manual && $selector === '[VIDEO]' && $video_mode_req !== 'continue' && !$es_seedvr2_pre && !$es_pure_rembg_pre);
        $extraer_ultimo_mp4 = ($es_video_manual && !$es_v2v_completo && !$es_seedvr2_pre && !$es_pure_rembg_pre);

        if ($extraer_ultimo_mp4) {
            $tmp_vid_in = sys_get_temp_dir() . '/upload_vid_in_' . uniqid() . '.mp4';
            file_put_contents($tmp_vid_in, base64_decode($imgData));

            if ($es_minimax_vid_chain || $es_ltx_chain || $es_wan_vid_chain || $es_hunyuan_vid_chain) {
                // MiniMax H3 (5f @ 24fps) / LTX (9f nativos: 8k+1) / Wan y Hunyuan 1.5 (5f nativos: 4k+1)
                $frames_guia = $es_ltx_chain ? 9 : 5;
                $fps_guia    = $es_minimax_vid_chain ? 24.0 : 0.0;
                $tmp_file = sys_get_temp_dir() . '/upload_media_' . uniqid() . '.mp4';
                if (extraerUltimosFotogramasClip($tmp_vid_in, $tmp_file, $frames_guia, $fps_guia)) {
                    $is_video  = true;
                    $extension = 'mp4';
                    $mime_type = 'video/mp4';
                } else {
                    @unlink($tmp_file);
                    $tmp_file = sys_get_temp_dir() . '/upload_media_' . uniqid() . '.png';
                    exec("ffmpeg -y -sseof -0.5 -i " . escapeshellarg($tmp_vid_in) . " -update 1 -q:v 1 " . escapeshellarg($tmp_file) . " 2>&1");
                    $is_video  = false;
                    $extension = 'png';
                    $mime_type = 'image/png';
                }
                @unlink($tmp_vid_in);
            } else {
                // Wan / Hunyuan / CogVideo: último fotograma en PNG
                $tmp_file = sys_get_temp_dir() . '/upload_media_' . uniqid() . '.png';
                exec("ffmpeg -y -sseof -0.5 -i " . escapeshellarg($tmp_vid_in) . " -update 1 -q:v 1 " . escapeshellarg($tmp_file) . " 2>&1");
                @unlink($tmp_vid_in);

                if (file_exists($tmp_file) && filesize($tmp_file) > 0) {
                    $is_video  = false;
                    $extension = 'png';
                    $mime_type = 'image/png';
                } else {
                    @unlink($tmp_file);
                    $extension = 'mp4';
                    $mime_type = 'video/mp4';
                    $tmp_file  = sys_get_temp_dir() . '/upload_media_' . uniqid() . '.mp4';
                    file_put_contents($tmp_file, base64_decode($imgData));
                }
            }
        } else {
            $extension = $is_video ? 'mp4' : 'png';
            $mime_type = $is_video ? 'video/mp4' : 'image/png';
            $tmp_file  = sys_get_temp_dir() . '/upload_media_' . uniqid() . '.' . $extension;
            file_put_contents($tmp_file, base64_decode($imgData));
            if ($es_v2v_completo && file_exists($tmp_file)) {
				$v2v_source_info = obtenerInfoVideoFFprobe($tmp_file);
				$src_fps_real = ($v2v_source_info['fps'] > 0) ? floatval($v2v_source_info['fps']) : 24.0;
				$src_total_f  = intval($v2v_source_info['frames'] ?? 0);
				if ($v2v_source_info['fps'] > 0) {
					$video_fps = intval(round($src_fps_real));
				}

				// Calculamos skip_first_frames y fotogramas dentro de la ventana [Inicio, Fin]
				$v2v_skip_first_frames = max(0, intval(round($v2v_start_sec * $src_fps_real)));
				if ($src_total_f > 0 && $v2v_skip_first_frames >= max(1, $src_total_f - 5)) {
					$v2v_skip_first_frames = max(0, $src_total_f - 9);
				}

				if ($v2v_end_sec > $v2v_start_sec) {
					$end_frame = intval(round($v2v_end_sec * $src_fps_real));
					if ($src_total_f > 0) $end_frame = min($src_total_f, $end_frame);
					$v2v_selected_frames = max(5, $end_frame - $v2v_skip_first_frames);
				} elseif ($src_total_f > 0) {
					$v2v_selected_frames = max(5, $src_total_f - $v2v_skip_first_frames);
				}

				// Si el usuario activó reinserción, guardamos una copia temporal del MP4 original
				if ($v2v_reinsert_req) {
					foreach (glob(sys_get_temp_dir() . '/garty_v2v_*') ?: [] as $oldTmp) {
						if (is_file($oldTmp) && (time() - filemtime($oldTmp)) > 7200) {
							@unlink($oldTmp);
						}
					}
					$v2v_orig_temp_path = sys_get_temp_dir() . '/garty_v2v_orig_' . uniqid() . '.mp4';
					@copy($tmp_file, $v2v_orig_temp_path);
				}
			}
        }
        $cfile = function_exists('curl_file_create') ? curl_file_create($tmp_file, $mime_type, 'init_media.' . $extension) : '@' . realpath($tmp_file);
        
        $ch_img = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_img, CURLOPT_POST, true);
        curl_setopt($ch_img, CURLOPT_POSTFIELDS, ['image' => $cfile]);
        curl_setopt($ch_img, CURLOPT_RETURNTRANSFER, true);
        $res_img = curl_exec($ch_img);
        @unlink($tmp_file);
        
        if ($res_img) {
            $img_data_res = json_decode($res_img, true);
            if (isset($img_data_res['name'])) {
                $comfy_image_filename = $img_data_res['name'];
            }
        }
    } elseif (!empty($tray_comfy_filenames[1])) {
        // Magia Retrocompatible...
        $comfy_image_filename = $tray_comfy_filenames[1];
        $init_image_base64 = "TRAY_IMAGE_USED";
    }
	
	// --- 2B. SUBIR FOTOGRAMA FINAL (FIRST-LAST FRAME) A COMFYUI ---
    $comfy_end_image_filename = "none";
    $end_image_base64 = $_POST['end_image'] ?? null;
    if (!empty($end_image_base64) && empty($is_video)) {
        $endData = $end_image_base64;
        if (strpos($endData, 'base64,') !== false) {
            $endData = explode('base64,', $endData)[1];
        }
        $endBin = base64_decode($endData);
        if ($endBin !== false && strlen($endBin) > 100) {
            $end_ext = 'png';
            $end_mime = 'image/png';
            if (substr($endBin, 0, 2) === "\xFF\xD8") { $end_ext = 'jpg'; $end_mime = 'image/jpeg'; }
            elseif (substr($endBin, 0, 4) === "RIFF") { $end_ext = 'webp'; $end_mime = 'image/webp'; }

            $tmp_end = sys_get_temp_dir() . '/end_frame_' . uniqid() . '.' . $end_ext;
            file_put_contents($tmp_end, $endBin);
            $cfile_end = function_exists('curl_file_create')
                ? curl_file_create($tmp_end, $end_mime, 'end_frame_' . time() . '.' . $end_ext)
                : '@' . realpath($tmp_end);

            $ch_end = curl_init(COMFY_URL . '/upload/image');
            curl_setopt($ch_end, CURLOPT_POST, true);
            curl_setopt($ch_end, CURLOPT_POSTFIELDS, ['image' => $cfile_end]);
            curl_setopt($ch_end, CURLOPT_RETURNTRANSFER, true);
            $res_end = curl_exec($ch_end);
            @unlink($tmp_end);

            if ($res_end) {
                $end_res_json = json_decode($res_end, true);
                if (isset($end_res_json['name'])) {
                    $comfy_end_image_filename = $end_res_json['name'];
                }
            }
        }
    }
    $tiene_end_image = ($comfy_end_image_filename !== "none" && !empty($comfy_end_image_filename) && empty($is_video));
    
    // ====================================================================
    // --- 3. SUBIR EL AUDIO A COMFYUI (NOMBRE ÚNICO, RAÍZ) ---
    // ====================================================================
    if (!empty($_POST['audio_data'])) {
        $audData = $_POST['audio_data'];
        if (strpos($audData, 'base64,') !== false) {
            $audData = explode('base64,', $audData)[1];
        }
        
        // 1. FORZAMOS UN NOMBRE ÚNICO PARA EVITAR CACHÉ Y RENOMBRES
        $nombre_unico_mp3 = 'aud_' . time() . '_' . mt_rand(100,999) . '.mp3';
        $tmp_audio = sys_get_temp_dir() . '/' . $nombre_unico_mp3;
        file_put_contents($tmp_audio, base64_decode($audData));
        
        $cfile_aud = function_exists('curl_file_create') ? curl_file_create($tmp_audio, 'audio/mpeg', $nombre_unico_mp3) : '@' . realpath($tmp_audio) . ';filename=' . $nombre_unico_mp3;
        
        $ch_aud = curl_init(COMFY_URL . '/upload/image'); 
        curl_setopt($ch_aud, CURLOPT_POST, true);
        curl_setopt($ch_aud, CURLOPT_POSTFIELDS, ['image' => $cfile_aud]);
        curl_setopt($ch_aud, CURLOPT_RETURNTRANSFER, true);
        $res_aud = curl_exec($ch_aud);
        
        @unlink($tmp_audio);
        
        if ($res_aud) {
            $aud_data_res = json_decode($res_aud, true);
            if (isset($aud_data_res['name'])) {
                // Capturamos el nombre exacto que ComfyUI ha guardado
                $comfy_audio_filename = $aud_data_res['name'];
            }
        }
    }
    // ====================================================================
   
    $mask_data_base64 = $_POST['mask_data'] ?? null; 
    
    $out_top = intval($_POST['outpaint_top'] ?? 0);
    $out_bottom = intval($_POST['outpaint_bottom'] ?? 0);
    $out_left = intval($_POST['outpaint_left'] ?? 0);
    $out_right = intval($_POST['outpaint_right'] ?? 0);
    $is_outpainting = ($out_top > 0 || $out_bottom > 0 || $out_left > 0 || $out_right > 0);
    
    // ====================================================================
    // --- CAPTURA DE EXTENSIONES Y PARÁMETROS (RESTAURADO) ---
    // ====================================================================
    
    // --- REACTOR ---
    $reactor_enabled = $_POST['reactor_enabled'] ?? 'false';
    $reactor_image_base64 = $_POST['reactor_image'] ?? null;
    $reactor_saved_face = $_POST['reactor_saved_face'] ?? null;
	$reactor_swap_model = $_POST['reactor_swap_model'] ?? "inswapper_128.onnx";
    $reactor_target_index = $_POST['reactor_target_index'] ?? "0";
    $reactor_source_index = $_POST['reactor_source_index'] ?? "0";
    $reactor_restore_model = $_POST['reactor_restore_model'] ?? "codeformer-v0.1.0.pth";
    if (strtolower($reactor_restore_model) === 'none') {
        $reactor_restore_model = "none"; // Forzamos minúsculas para Python
    }
    $reactor_gender = $_POST['reactor_gender'] ?? "no";
    $reactor_detector = $_POST['reactor_detector'] ?? "retinaface_resnet50";
    $reactor_fidelity = isset($_POST['reactor_fidelity']) ? floatval($_POST['reactor_fidelity']) : 0.75;
    $reactor_visibility = isset($_POST['reactor_visibility']) ? floatval($_POST['reactor_visibility']) : 1.0;
    $pure_faceswap = filter_var($_POST['pure_faceswap'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
	
	$reactor_weight = $_POST['reactor_weight'] ?? "100%";
    $reactor_face_boost = filter_var($_POST['reactor_face_boost'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    $reactor_lut = $_POST['reactor_lut'] ?? "none";
    $reactor_lut_strength = isset($_POST['reactor_lut_strength']) ? floatval($_POST['reactor_lut_strength']) : 0.50;
    $reactor_grain = isset($_POST['reactor_grain']) ? floatval($_POST['reactor_grain']) : 0.00;

    // --- IP-ADAPTER & FLUX REDUX ---
    $ipadapter_enabled = $_POST['ipadapter_enabled'] ?? 'false';
    $ipadapter_image_base64 = $_POST['ipadapter_image'] ?? null;
    $ipa_model = trim((string)($_POST['ipa_model'] ?? ''));
    $ipa_clip_vision = trim((string)($_POST['ipa_clip_vision'] ?? ''));
    $ipa_style_model = trim((string)($_POST['ipa_style_model'] ?? ''));
    $ipa_redux_strength_type = in_array($_POST['ipa_redux_strength_type'] ?? 'multiply', ['multiply', 'attn_bias'], true)
        ? $_POST['ipa_redux_strength_type']
        : 'multiply';
    $ipa_weight_type = $_POST['ipa_weight_type'] ?? "linear";
    $ipa_noise = isset($_POST['ipa_noise']) ? max(0.0, min(1.0, floatval($_POST['ipa_noise']))) : 0.0;
    $ipa_weight = isset($_POST['ipa_weight']) ? floatval($_POST['ipa_weight']) : 0.8;
    $ipa_start = isset($_POST['ipa_start']) ? floatval($_POST['ipa_start']) : 0.0;
    $ipa_end = isset($_POST['ipa_end']) ? floatval($_POST['ipa_end']) : 1.0;

    // --- CONTROLNET ---
    $controlnet_enabled = $_POST['controlnet_enabled'] ?? 'false';
    $controlnet_image_base64 = $_POST['controlnet_image'] ?? null;
    $controlnet_model = $_POST['controlnet_model'] ?? '';
    $controlnet_preprocessor = $_POST['controlnet_preprocessor'] ?? 'none';
    $controlnet_union_type = trim((string)($_POST['cn_union_type'] ?? 'auto'));
    $controlnet_weight = floatval($_POST['controlnet_weight'] ?? 1.0);
    $controlnet_start = isset($_POST['controlnet_start']) ? floatval($_POST['controlnet_start']) : 0.0;
    $controlnet_end = isset($_POST['controlnet_end']) ? floatval($_POST['controlnet_end']) : 1.0;

    // --- ADETAILER ---
    $use_adetailer = isset($_POST['adetailer']) && $_POST['adetailer'] === 'on';
    $adetailer_denoise = isset($_POST['adetailer_denoise']) ? floatval($_POST['adetailer_denoise']) : 0.4;
    // Capturamos el modelo o usamos el de caras por defecto si falla
    $adetailer_model = $_POST['adetailer_model'] ?? 'bbox/face_yolov8m.pt';

    // --- EXTRAS (UPSCALE Y REMBG) ---
    $hires_fix = filter_var($_POST['hires_fix'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    $upscale_model = $_POST['upscale_model'] ?? '';
    $upscale_factor = floatval($_POST['upscale_factor'] ?? 1.5);
    $aurasr_enabled = filter_var($_POST['aurasr_enabled'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
	
	$seedvr2_enabled = filter_var($_POST['seedvr2_enabled'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    $seedvr2_color   = $_POST['seedvr2_color_correction'] ?? 'lab';

    $remove_background    = filter_var($_POST['remove_background'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    $pure_rembg           = filter_var($_POST['pure_rembg'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    $rembg_model          = trim((string)($_POST['rembg_model'] ?? 'isnet-general-use'));
    $rembg_bg_mode        = trim((string)($_POST['rembg_bg_mode'] ?? 'transparent'));
    $rembg_bg_color       = trim((string)($_POST['rembg_bg_color'] ?? '#00b140'));
    $rembg_refine_edges   = filter_var($_POST['rembg_refine_edges'] ?? 'true', FILTER_VALIDATE_BOOLEAN);
    $rembg_mask_threshold = isset($_POST['rembg_mask_threshold']) ? floatval($_POST['rembg_mask_threshold']) : 0.0;
    $rembg_batch_size     = isset($_POST['rembg_batch_size']) ? intval($_POST['rembg_batch_size']) : 4;
    $rembg_bg_media       = $_POST['rembg_bg_media'] ?? null;
    $rembg_bg_uploaded    = ['filename' => '', 'is_video' => false];

    if ($remove_background && $rembg_bg_mode === 'image' && !empty($rembg_bg_media)) {
        $rembg_bg_uploaded = subirFondoRembgAComfy($rembg_bg_media);
        if (empty($rembg_bg_uploaded['filename'])) {
            echo json_encode(['error' => __('err_rembg_bg_upload') ?? 'Error subiendo la imagen o vídeo de fondo para Rembg.']);
            exit();
        }
    }

    $rembg_cfg = [
        'model'          => $rembg_model,
        'bg_mode'        => $rembg_bg_mode,
        'bg_color'       => $rembg_bg_color,
        'refine_edges'   => $rembg_refine_edges,
        'mask_threshold' => $rembg_mask_threshold,
        'batch_size'     => $rembg_batch_size,
        'bg_filename'    => $rembg_bg_uploaded['filename'],
        'bg_is_video'    => $rembg_bg_uploaded['is_video']
    ];
    $rembg_es_set   = str_starts_with($rembg_model, 'SET::');
    $pure_rembg_ran = false;
    
    // --- NUEVO: COLOREADO NEURAL (DDColor) ---
    $ddcolor_enabled = isset($_POST['ddcolor_enabled']) && ($_POST['ddcolor_enabled'] === '1' || $_POST['ddcolor_enabled'] === 'true' || $_POST['ddcolor_enabled'] === 'on');
    $ddcolor_model = $_POST['ddcolor_model'] ?? 'ddcolor_artistic.pth';
    $pure_ddcolor = filter_var($_POST['pure_ddcolor'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    
    // --- NUEVO: ILUMINACIÓN NEURAL (IC-Light) ---
    $iclight_enabled = isset($_POST['iclight_enabled']) && ($_POST['iclight_enabled'] === '1' || $_POST['iclight_enabled'] === 'true' || $_POST['iclight_enabled'] === 'on');
    $iclight_direction = $_POST['iclight_direction'] ?? 'Left Light';
    $iclight_prompt_panel = trim($_POST['iclight_prompt'] ?? '');
    
    // Captura del modelo y la imagen de fondo
    $iclight_model_type = $_POST['iclight_model'] ?? 'fc';
    $iclight_bg_base64 = $_POST['iclight_background'] ?? null;
    
    // Fallback de seguridad: Si pide fusión de fondo (FBC) pero olvidó subir la foto, lo bajamos a FC para evitar cuelgues
    if ($iclight_model_type === 'fbc' && empty($iclight_bg_base64)) {
        $iclight_model_type = 'fc';
    }
    
    // Bloqueo de seguridad contextual: si no es categoría fotográfica (SD1.5), anulamos IC-Light
    if (in_array($selector, ['[VIDEO]', '[LLM]', '[CHANT]', '[CHAT]', '[NATURAL_IMAGE]', '[SDXL]'])) {
        $iclight_enabled = false;
    }
	
	// --- NUEVO: BORRADO MÁGICO (LaMa) ---
    $lama_enabled = filter_var($_POST['lama_enabled'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    // -----------------------------------------

    $dynamic_thresholding = filter_var($_POST['dynamic_thresholding'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    // ====================================================================

    $neg_prompt_post = trim($_POST['negative_prompt'] ?? "");
    $neg_prompt = !empty($neg_prompt_post) ? $neg_prompt_post : "";
    
    // --- ACTIVACIÓN DEL MOTOR DE WILDCARDS ---
    $posPrompt = process_dynamic_prompts($posPrompt);
    $neg_prompt = process_dynamic_prompts($neg_prompt);
    
    // Array de LoRAs Avanzado (High/Low)
    $lora_names = $_POST['lora_names'] ?? [];
    $lora_strengths_high = $_POST['lora_strengths_high'] ?? [];
    $lora_strengths_low = $_POST['lora_strengths_low'] ?? [];
    $lora_metadata_list = []; 
    if (!is_array($lora_names) && !empty($lora_names)) {
        $lora_names = [$lora_names]; 
        $lora_strengths_high = [$_POST['lora_strength_high'] ?? 0.8];
        $lora_strengths_low = [$_POST['lora_strength_low'] ?? 0.8];
    }
	
	// Array de RefMods (MiniMax H3)
    $refmod_names         = $_POST['refmod_names'] ?? [];
    $refmod_strengths     = $_POST['refmod_strengths'] ?? [];
    $refmod_copies        = $_POST['refmod_copies'] ?? [];
    $refmod_components    = $_POST['refmod_components'] ?? [];
    $refmod_retention     = isset($_POST['refmod_retention']) ? floatval($_POST['refmod_retention']) : 1.0;
    $refmod_metadata_list = [];
    $refmods_activos      = [];

    if (is_array($refmod_names)) {
        foreach ($refmod_names as $idx_rm => $rm_name) {
            $rm_name = trim((string)$rm_name);
            if ($rm_name === '' || strtolower($rm_name) === '(none)') continue;
            if (!$is_admin && preg_match('/_C[\/\\\\]/i', $rm_name)) continue;
            $refmods_activos[] = [
                'name'       => $rm_name,
                'strength'   => floatval($refmod_strengths[$idx_rm] ?? 1.0),
                'copies'     => intval($refmod_copies[$idx_rm] ?? 1),
                'components' => $refmod_components[$idx_rm] ?? 'All'
            ];
        }
    }
    
    // Restricciones Especiales para Avanzado / Pro (Filtro de Carpetas Privadas)
    if (!$is_admin) {	
        if (preg_match('/_C[\/\\\\]/i', $model_path)) { 
            echo json_encode(['error' => __('err_unauthorized') ?? 'Acceso denegado.']);
            exit();
        }
        foreach ($lora_names as $k => $lname) {
            if (preg_match('/_C[\/\\\\]/i', $lname)) { 
                unset($lora_names[$k]); 
                unset($lora_strengths_high[$k]); 
                unset($lora_strengths_low[$k]);  
            }
        }
        $lora_names = array_values($lora_names); 
        $lora_strengths_high = array_values($lora_strengths_high); 
        $lora_strengths_low = array_values($lora_strengths_low);
    }
    
    // Parámetros Base
    $seed = ($user_seed > -1) ? $user_seed : mt_rand(1, 2147483647); 
    $steps = 30; 
    $cfg = 5.0; 
    $sampler = "euler_ancestral"; 
    $scheduler = "karras"; 
    $sampler_denoise = 1.0; 

    // --- DETECCIÓN DE ARQUITECTURA ---
    $model_lower = strtolower($model_path);
    
    // 1. Separamos Arquitecturas
    $is_flux3 = (strpos($model_lower, 'flux3') !== false || strpos($model_lower, 'flux-3') !== false || strpos($model_lower, 'flux_3') !== false || strpos($model_lower, 'flux.3') !== false);
    // En Flux 3 Klein, el archivo oficial sin la palabra "base" (ej. flux3-image-klein-int8-convrot) es el Destilado (16 steps, CFG 1.0)
    $is_flux3_distilled = ($is_flux3 && strpos($model_lower, 'base') === false);
    $is_flux = (strpos($model_lower, 'flux') !== false);
    $is_sd35 = (strpos($model_lower, 'sd35') !== false || strpos($model_lower, 'sd3.5') !== false);
    $is_qwen21 = (strpos($model_lower, 'qwen') !== false && (strpos($model_lower, '2.1') !== false || strpos($model_lower, '21') !== false));
    $is_qwen = (strpos($model_lower, 'qwen') !== false || $is_qwen21);
    $is_krea2 = (strpos($model_lower, 'krea2') !== false || strpos($model_lower, 'krea-2') !== false);
    $is_gguf = (strpos($model_lower, '.gguf') !== false);
    $is_chroma = (strpos($model_lower, 'chroma') !== false && strpos($model_lower, 'zavy') === false);
    $is_hunyuan = (strpos($model_lower, 'hunyuan') !== false && strpos($model_lower, 'video') === false);
    $is_hidream = (strpos($model_lower, 'hidream') !== false);
    $is_anima = (strpos($model_lower, 'anima') !== false);
    $is_moss = (strpos($model_lower, 'moss') !== false);
	$is_fibo2 = (strpos($model_lower, 'fibo') !== false);
	$is_seedvr2 = (strpos($model_lower, 'seedvr2') !== false);
	$is_minimax = (strpos($model_lower, 'minimax') !== false);
	$is_minimax_img = ($is_minimax && strpos($model_lower, 'image') !== false);
    
    // 2. Bandera exclusiva para Z-Image
    $is_zimage = (strpos($model_lower, 'z-image') !== false || strpos($model_lower, 'z_image') !== false || strpos($model_lower, 'zimage') !== false);
    
    // 3. Añadimos a la familia UNETs
    $is_unet = (stripos($model_path, 'unet/') !== false || stripos($model_path, 'unet\\') !== false || $is_flux || $is_chroma || $is_sd35 || $is_zimage || $is_qwen || $is_gguf || $is_krea2 || $is_hunyuan || $is_hidream || $is_anima || $is_moss) || $is_fibo2 || $is_minimax || $is_seedvr2;
    
    // 4. Turbo (Añadida también la versión sin guion)
    $is_turbo = (strpos($model_lower, 'turbo') !== false || strpos($model_lower, 'schnell') !== false);
    
    // --- SELECCIÓN INTELIGENTE DE VAE ---
    $vae_name = "ae.safetensors"; 
    
	if (strpos($model_lower, 'flux2') !== false || $is_flux3 || $is_moss || $is_fibo2) {
        $vae_name = "flux2_vae.safetensors";		
    } elseif ($is_flux) {
        $vae_name = "flux_vae.safetensors";
    } elseif ($is_sd35) {
        $vae_name = "sd35_vae.safetensors";
    } elseif ($is_qwen21) {
        $vae_name = "qwen_image_2.1_vae_bf16.safetensors";
    } elseif ($is_qwen || $is_krea2) {
        $vae_name = "qwen_image_vae.safetensors";
    } elseif ($is_chroma) {
        $vae_name = "flux_vae.safetensors";    
    } elseif ($is_hunyuan) {
        $vae_name = "hunyuan_image_2.1_vae_fp16.safetensors";
    } elseif ($is_hidream) {
        $vae_name = "ae.safetensors";
    } elseif ($is_anima) {
        $vae_name = "qwen_image_vae.safetensors";
    } elseif ($is_zimage) {
        if ($is_turbo) {
            $vae_name = "zImageTurbo_vae.safetensors";
        } else {
            $vae_name = "zImageClearVae_clear.safetensors";
        }
    }

    // --- CONFIGURACIÓN DE SAMPLER ---
    if ($is_fibo2) {
        $steps = 8; 
        $cfg = 1.0; 
        $sampler = "euler"; 
        $scheduler = "normal";
    } elseif ($is_turbo) {
        $steps = 6; 
        $cfg = 1.5; 
        $sampler = "euler"; 
        $scheduler = "simple";
    } elseif ($is_qwen21) {
        $steps = 25; 
        $cfg = 1.0; 
        $sampler = "euler"; 
        $scheduler = "simple";
    } elseif ($is_qwen) {
        $steps = 20; 
        $cfg = 1.0;
        $sampler = "euler"; 
        $scheduler = "simple";
    } elseif ($is_krea2) {
        $steps = 8; 
        $cfg = 1.0; 
        $sampler = "euler"; 
        $scheduler = "simple";
    } elseif ($is_chroma) {
        $steps = 10; 
        $cfg = 1.0; 
        $sampler = "euler"; 
        $scheduler = "simple";
    } elseif ($is_hunyuan) {
        $steps = 25; 
        $cfg = 6.0; 
        $sampler = "euler"; 
        $scheduler = "normal";
    } elseif ($is_hidream) {
        $steps = 30; 
        $cfg = 5.0; 
        $sampler = "ipndm"; 
        $scheduler = "beta"; 
    } elseif ($is_anima) {
        $steps = 30; 
        $cfg = 5.0; 
        $sampler = "euler"; 
        $scheduler = "normal"; 
    } elseif ($is_moss) {
        $steps = 35; 
        $cfg = 3.0; 
        $sampler = "euler"; 
        $scheduler = "simple"; 
    } elseif ($is_flux3_distilled) {
        $steps = 16; 
        $cfg = 1.0; 
        $sampler = "euler"; 
        $scheduler = "simple"; 
    } elseif ($is_flux3) {
        $steps = 28; 
        $cfg = 3.5; 
        $sampler = "euler"; 
        $scheduler = "simple"; 
    } elseif ($is_flux || $is_sd35 || $is_zimage) {
        $steps = 25; 
        $cfg = 4.0; 
        $sampler = "euler"; 
        $scheduler = "simple";
    }
    
	// ====================================================================
    // --- APLICAR CONFIGURACIÓN (INTERFAZ vs BENCHMARK) ---
    // ====================================================================
    $es_benchmark = filter_var($_POST['is_benchmark'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

    if ($es_benchmark) {
        // 🚀 MODO BENCHMARK: Consultamos directamente a la BD
        $ruta_limpia = str_replace('\\', '/', $model_path);
        $solo_nombre = basename($ruta_limpia); 
        
        $stmt_ajustes = $pdo->prepare("SELECT * FROM modelos_ia WHERE nombre_archivo LIKE ? LIMIT 1");
        $stmt_ajustes->execute(['%' . $solo_nombre]);
        $ajustes_bd = $stmt_ajustes->fetch(PDO::FETCH_ASSOC);

        if ($ajustes_bd) {
            // ¡Nombres de columnas extraídos de tu tabla real!
            if (!empty($ajustes_bd['default_steps']) && intval($ajustes_bd['default_steps']) > 0) {
                $steps = intval($ajustes_bd['default_steps']);
            }
            // 👇 SOLUCIÓN: Cambiado a is_numeric para aceptar el 0 de la BBDD
            if (isset($ajustes_bd['default_cfg']) && is_numeric($ajustes_bd['default_cfg'])) {
                $cfg = floatval($ajustes_bd['default_cfg']);
            }
            if (!empty($ajustes_bd['default_sampler'])) {
                $sampler = $ajustes_bd['default_sampler'];
            }
            if (!empty($ajustes_bd['default_scheduler'])) {
                $scheduler = $ajustes_bd['default_scheduler'];
            }
        }
    } else {
        // 🖱️ MODO NORMAL: Mandan las cajas de texto de la interfaz
        if (isset($_POST['steps']) && intval($_POST['steps']) > 0) {
            $steps = intval($_POST['steps']);
        }
        // 👇 SOLUCIÓN: Cambiado a is_numeric para aceptar el 0 de los deslizadores web
        if (isset($_POST['cfg']) && is_numeric($_POST['cfg'])) {
            $cfg = floatval($_POST['cfg']);
        }
        if (!empty($_POST['sampler'])) {
            $sampler = $_POST['sampler'];
        }
        if (!empty($_POST['scheduler'])) {
            $scheduler = $_POST['scheduler'];
        }
    }
	
	// =========================================================
    // 🛡️ ESCUDO ANTI-INTERFAZ (Protección FLUX/Chroma)🛡️
    // =========================================================
 
 // Añadimos excepciones a la lista permitida para no bloquear la carga
    if ($is_unet && !$is_flux && !$is_chroma && !$is_sd35 && !$is_zimage && !$is_qwen && !$is_gguf && !$is_krea2 && !$is_hunyuan && !$is_hidream && !$is_anima && !$is_moss && !$is_fibo2 && !$is_minimax && !$is_seedvr2 && strpos($model_lower, 'video') === false) {
    echo json_encode(['error' => __('err_pure_unet_load')]); 
    exit();
	}
    
    // Punteros de Enrutamiento Dinámico
    $current_positive = ["6", 0];
    $current_negative = ["7", 0];
    $current_model_node = "4"; 
    $current_image_node = "8"; 
    $base_clip_node = "4"; 
    $base_clip_index = 1; 
    $base_vae_node = "4"; 
    $base_vae_index = 2;

    $workflow = [];
    $modelo_seguro = $model_path; 
    $is_video_mode = ($selector === '[VIDEO]' || strpos(strtolower($modelo_seguro), 'ltx') !== false);
    
	// ==============================================================================
    // --- TUBERÍA DIRECTA: SEEDVR2 COMO MODELO SELECCIONADO (IMAGEN Y VÍDEO) ---
    // ==============================================================================
    if ($is_seedvr2) {
        if (empty($comfy_image_filename) || $comfy_image_filename === "none") {
            echo json_encode(['error' => 'SeedVR2 es un modelo de restauración/ampliación: sube una imagen o un vídeo al visor principal antes de ejecutar.']);
            exit();
        }
        $sv2_vae_db = !empty($vae_requerido) ? basename(str_replace('\\', '/', $vae_requerido)) : '';
        if (empty($sv2_vae_db)) {
            echo json_encode(['error' => 'Asigna el VAE de SeedVR2 (seedvr2_ema_vae_fp16.safetensors) en Administración → Editar Modelo.']);
            exit();
        }

        $sv2_factor = (isset($_POST['upscale_factor']) && floatval($_POST['upscale_factor']) > 0) ? floatval($_POST['upscale_factor']) : 2.0;
        $steps = 1; $cfg = 1.0; $sampler = "euler"; $scheduler = "simple";
        $es_vid_sv2 = (isset($is_video) && $is_video);

        if ($es_vid_sv2) {
            $workflow["10"] = [
                "inputs" => [
                    "video" => $comfy_image_filename, "force_rate" => 0,
                    "custom_width" => 0, "custom_height" => 0, "frame_load_cap" => 0,
                    "skip_first_frames" => 0, "select_every_nth" => 1
                ],
                "class_type" => "VHS_LoadVideo"
            ];
            $sv2_out = inyectarNodosSeedVR2($workflow, ["10", 0], $model_path, $sv2_vae_db, $sv2_factor, $seed, $seedvr2_color, 'sv2_', true);
            $workflow["99"] = [
                "inputs" => [
                    "frame_rate" => $video_fps, "loop_count" => 0, "filename_prefix" => "byGarty_SeedVR2",
                    "format" => "video/h264-mp4", "pix_fmt" => "yuv420p", "crf" => 19,
                    "save_metadata" => true, "pingpong" => false, "save_output" => true,
                    "images" => $sv2_out, "audio" => ["10", 2]
                ],
                "class_type" => "VHS_VideoCombine"
            ];
            $is_video_mode = true;
            $current_image_node = "99";
            $meta_modo = "SeedVR2 Video ({$sv2_factor}x, {$seedvr2_color})";
        } else {
            $workflow["10"] = ["inputs" => ["image" => $comfy_image_filename, "upload" => "image"], "class_type" => "LoadImage"];
            $sv2_out = inyectarNodosSeedVR2($workflow, ["10", 0], $model_path, $sv2_vae_db, $sv2_factor, $seed, $seedvr2_color, 'sv2_');
            $workflow["9"] = ["inputs" => ["images" => $sv2_out], "class_type" => "PreviewImage"];
            $is_video_mode = false;
            $current_image_node = "9";
            $meta_modo = "SeedVR2 Image ({$sv2_factor}x, {$seedvr2_color})";
        }
        goto EJECUTAR_COMFYUI;
    }
	
	// ==============================================================================
    // --- TUBERÍA DIRECTA: MODO PURO REMBG (IMAGEN Y VÍDEO — WAS + SET) ---
    // ==============================================================================
    if ($remove_background && $pure_rembg && !empty($comfy_image_filename) && $comfy_image_filename !== "none") {
        $es_vid_rembg = !empty($is_video);

        if ($es_vid_rembg && !$rembg_es_set) {
			echo json_encode(['error' => __('err_rembg_vid_needs_set') ?? 'Para eliminar o sustituir fondos en vídeos selecciona un modelo del grupo Avanzado (SET / BiRefNet).']);
			exit();
		}
		if ($rembg_bg_mode === 'image' && $rembg_bg_uploaded['is_video'] && !$rembg_es_set) {
			echo json_encode(['error' => __('err_rembg_bg_vid_needs_set') ?? 'Los fondos en vídeo requieren un modelo del grupo Avanzado (SET / BiRefNet).']);
			exit();
		}

        $pure_rembg_ran = true;

        if ($es_vid_rembg) {
            $workflow["10"] = [
                "inputs" => [
                    "video" => $comfy_image_filename, "force_rate" => 0, "force_size" => "Disabled",
                    "custom_width" => 0, "custom_height" => 0, "frame_load_cap" => 0,
                    "skip_first_frames" => 0, "select_every_nth" => 1
                ],
                "class_type" => "VHS_LoadVideo"
            ];
            $rmbg_out = inyectarNodosRembg($workflow, ["10", 0], $rembg_cfg, true, 'rmbg_');
            $workflow["99"] = [
                "inputs" => [
                    "frame_rate" => $video_fps, "loop_count" => 0, "filename_prefix" => "byGarty_RembgVid",
                    "format" => "video/h264-mp4", "pix_fmt" => "yuv420p", "crf" => 19,
                    "save_metadata" => true, "pingpong" => false, "save_output" => true,
                    "images" => $rmbg_out, "audio" => ["10", 2]
                ],
                "class_type" => "VHS_VideoCombine"
            ];
            $is_video_mode = true;
            $current_image_node = "99";
            $meta_modo = "Rembg Video (" . ($rembg_es_set ? explode('::', $rembg_model)[2] : $rembg_model) . " | {$rembg_bg_mode})";
        } else {
            $workflow["11"] = [
                "inputs" => ["image" => $comfy_image_filename, "upload" => "image"],
                "class_type" => "LoadImage"
            ];
            $rmbg_out = inyectarNodosRembg($workflow, ["11", 0], $rembg_cfg, false, 'rmbg_');
            $workflow["9"] = [
                "inputs" => ["filename_prefix" => "byGarty_Rembg", "images" => $rmbg_out],
                "class_type" => "SaveImage"
            ];
            $is_video_mode = false;
            $current_image_node = "9";
            $meta_modo = "Rembg Image (" . ($rembg_es_set ? explode('::', $rembg_model)[2] : $rembg_model) . " | {$rembg_bg_mode})";
        }

        goto EJECUTAR_COMFYUI;
    }
	
    // ====================================================================
    // --- NUEVO MOTOR HÍBRIDO BLINDADO (LTX VIA JSON) ---
    // ====================================================================
    if ($is_video_mode) { 
        
        $video_frames = isset($_POST['video_frames']) ? intval($_POST['video_frames']) : 33;
        
        $aspect = $_POST['video_aspect_ratio'] ?? '832x480';
        $parts = explode('x', $aspect);
        if (isset($parts[0]) && intval($parts[0]) > 0) $width = intval($parts[0]);
        if (isset($parts[1]) && intval($parts[1]) > 0) $height = intval($parts[1]);

        // ====================================================================
        // --- 1. BLOQUE LTX-VIDEO ---
        // ====================================================================
        if (strpos(strtolower($modelo_seguro), 'ltx') !== false) {
            
            $n = round(($video_frames - 1) / 8);
            $video_frames_ltx = max(9, ($n * 8) + 1);

            $nombre_modelo_limpio = strtolower(basename($modelo_seguro));
			
			// ==========================================================
            // 🌟 NUEVA RUTA: LTX 2.5 (Vía JSON Plantilla Estricta)
            // ==========================================================
            if (strpos($nombre_modelo_limpio, '25') !== false || strpos($nombre_modelo_limpio, '2.5') !== false) {
                
                // 🛡️ ESCUDO MATEMÁTICO LTX 2.5 🛡️
                $width  = floor($width / 32) * 32;
                $height = floor($height / 32) * 32;
                
                $n = round(($video_frames - 1) / 8);
                $video_frames_ltx = max(9, ($n * 8) + 1);

                $ruta_json = __DIR__ . '/../workflows/LTX2.5_Video.json';

                $reemplazos = [
                    '__SEED__' => $seed,
                    '__WIDTH__' => $width,
                    '__HEIGHT__' => $height,
                    '__VIDEO_FRAMES__' => $video_frames_ltx,
                    '__STEPS__' => $steps,
                    '__CFG__' => $cfg,
                    '__SAMPLER__' => $sampler,
                    '__SCHEDULER__' => $scheduler,
                    '__MODELO__' => $modelo_seguro,
                    '__PROMPT_POSITIVO__' => $posPrompt,
                    '__PROMPT_NEGATIVO__' => $neg_prompt,
                    '__INIT_IMAGE__' => $comfy_image_filename
                ];

                $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);

                // --- 🛡️ FIX 1: CARGADOR GGUF DINÁMICO ---
                if (strpos(strtolower($modelo_seguro), '.gguf') !== false) {
                    $workflow["434:422"]["class_type"] = "UnetLoaderGGUF";
                    unset($workflow["434:422"]["inputs"]["weight_dtype"]);
                }

                // --- 🛡️ FIX 2: RECONEXIÓN A CALIDAD MÁXIMA ---
                $workflow["451"]["inputs"]["images"] = ["435:430", 0]; 
                $workflow["451"]["inputs"]["audio"] = ["435:426", 0];
                
                unset($workflow["341"]);

// --- REPARACIÓN LTX 2.5: SOPORTE MULTI-LORA EN CADENA ---
                $lora_active = false;
                $last_lora_node_25 = "432";
                if (empty($lora_metadata_list) && is_array($lora_names)) {
                    $lora_idx_real = 0;
                    foreach ($lora_names as $index => $lname) {
                        $lname = trim($lname);
                        if (!empty($lname) && strtolower($lname) !== 'ninguno') {
                            $lstr = floatval($lora_strengths_high[$index] ?? 0.8);
                            $lora_metadata_list[] = basename($lname, '.safetensors') . " ($lstr)";

                            if ($lora_idx_real === 0) {
                                $workflow["432"]["inputs"]["lora_name"] = $lname;
                                $workflow["432"]["inputs"]["strength_model"] = $lstr;
                                $lora_active = true;
                                $last_lora_node_25 = "432";
                            } else {
                                $extra_lora_id = "432_lora_" . $lora_idx_real;
                                $workflow[$extra_lora_id] = [
                                    "inputs" => [
                                        "lora_name" => $lname,
                                        "strength_model" => $lstr,
                                        "model" => [$last_lora_node_25, 0]
                                    ],
                                    "class_type" => "LoraLoaderModelOnly"
                                ];
                                $last_lora_node_25 = $extra_lora_id;
                            }
                            $lora_idx_real++;
                        }
                    }
                }

                // 🛡️ RECONEXIÓN DE CABLES EN LTX 2.5 (CON O SIN MÚLTIPLES LORAS) 🛡️
                if (!$lora_active) {
                    $workflow["391"]["inputs"]["model"] = ["434:422", 0]; // CFG Guider 1
                    $workflow["442"]["inputs"]["model"] = ["434:422", 0]; // CFG Guider 2
                    $workflow["388"]["inputs"]["model"] = ["434:422", 0]; // Scheduler 1
                    $workflow["440"]["inputs"]["model"] = ["434:422", 0]; // Scheduler 2 (Upscale)
                    unset($workflow["432"]); // Destruimos el cargador de LoRAs si no se usa
                } elseif ($last_lora_node_25 !== "432") {
                    // Si hay 2 o más LoRAs, apuntamos los guiders y schedulers al último LoRA de la cadena
                    $workflow["391"]["inputs"]["model"] = [$last_lora_node_25, 0];
                    $workflow["442"]["inputs"]["model"] = [$last_lora_node_25, 0];
                    $workflow["388"]["inputs"]["model"] = [$last_lora_node_25, 0];
                    $workflow["440"]["inputs"]["model"] = [$last_lora_node_25, 0];
                }

                // --- ESCUDO TEXT-TO-VIDEO ---
                $tiene_imagen = ($comfy_image_filename !== "none" && !empty($comfy_image_filename));
                if (!$tiene_imagen) {
                    $workflow["269"] = [
                        "inputs" => ["width" => $width, "height" => $height, "batch_size" => 1, "color" => 0],
                        "class_type" => "EmptyImage"
                    ];
                    if (isset($workflow["434:386"])) {
                        $workflow["434:386"]["inputs"]["value"] = true; 
                    }
                }

                // Ajuste de FPS final
                if (isset($workflow["451"]["inputs"]["frame_rate"])) {
                    $workflow["451"]["inputs"]["frame_rate"] = $video_fps;
                }

                // 👇 FORZAR GUARDADO EN LA RAÍZ SIN SUBCARPETAS 👇
                if (isset($workflow["451"]["inputs"])) {
                    $workflow["451"]["inputs"]["filename_prefix"] = "byGartyVideo";
                }

                // 🎵 SOPORTE AUDIO PRO / MP3 SUBIDO EN LTX 2.5
                $tiene_audio_pro_ltx25 = (!empty($audioConfigPro) && !empty($audioConfigPro['sync_with_video']));
                $tiene_mp3_ltx25 = ($comfy_audio_filename !== "none" && !empty($comfy_audio_filename));

                if ($tiene_audio_pro_ltx25 || $tiene_mp3_ltx25) {
                    $audio_ltx25_node = null;
                    if ($tiene_audio_pro_ltx25) {
                        $guion_ltx25 = !empty($audioConfigPro['prompt_text']) ? $audioConfigPro['prompt_text'] : $posPrompt;
                        $dur_ltx25 = max(2.0, round($video_frames_ltx / max(1, $video_fps), 1));
                        $audio_ltx25_node = inyectarNodosAudioPro(
                            $workflow, $audioConfigPro['engine'] ?? 'tts', $tts_engine_pro, $guion_ltx25,
                            $audioConfigPro['ref_file'] ?? '', $audioConfigPro['ref_text'] ?? '', $idioma_tts,
                            $tts_emotion_pro, $genero_pro, $edad_pro, floatval($audioConfigPro['speed'] ?? 1.0),
                            ($audioConfigPro['remove_silence'] ?? '1') === '1' || ($audioConfigPro['remove_silence'] ?? false) === true,
                            floatval($audioConfigPro['seconds'] ?? $dur_ltx25), 50, $pdo, $dur_ltx25
                        );
                    } elseif ($tiene_mp3_ltx25) {
                        $workflow["1001_audio"] = ["inputs" => ["audio" => $comfy_audio_filename], "class_type" => "LoadAudio"];
                        $audio_ltx25_node = ["1001_audio", 0];
                    }

                    if ($audio_ltx25_node !== null && isset($workflow["451"]["inputs"])) {
                        $workflow["451"]["inputs"]["audio"] = $audio_ltx25_node;
                        unset($workflow["435:426"]);

                        $usar_w2l_25 = filter_var($_POST['wav2lip'] ?? 'false', FILTER_VALIDATE_BOOLEAN) || (!empty($audioConfigPro['wav2lip']) && filter_var($audioConfigPro['wav2lip'], FILTER_VALIDATE_BOOLEAN));
                        $es_sfx_25 = ($tiene_audio_pro_ltx25 && in_array(strtolower($audioConfigPro['engine'] ?? ''), ['sfx', 'foley']));
                        if ($usar_w2l_25 && !$es_sfx_25) {
                            $workflow["1002_wav2lip"] = [
                                "inputs" => [
                                    "mode" => "sequential",
                                    "face_detect_batch" => 8,
                                    "images" => ["435:430", 0],
                                    "audio" => $audio_ltx25_node
                                ],
                                "class_type" => "Wav2Lip"
                            ];
                            $workflow["451"]["inputs"]["images"] = ["1002_wav2lip", 0];
                        }
                    }
                }

                if ($tiene_imagen && !empty($is_video)) {
                    if ($video_mode_req === 'continue') {
                        $trim_overlap_frames = 9;
                    } else {
                        // V2V completo: alineamos duración real a 8k+1 (tope seguro 161f para 16GB VRAM)
                        $v2v_avail_frames = ($v2v_selected_frames > 0) ? $v2v_selected_frames : $v2v_source_info['frames'];
                        $frames_obj = ($v2v_avail_frames > 0) ? min(161, $v2v_avail_frames) : $video_frames_ltx;
                        $n_v2v = max(1, intval(floor(($frames_obj - 1) / 8)));
                        $video_frames_ltx = ($n_v2v * 8) + 1;
                        $v2v_frame_load_cap = $video_frames_ltx;

                        if (isset($workflow["434:393"]["inputs"]["values.a"])) {
                            $workflow["434:393"]["inputs"]["values.a"] = $video_frames_ltx;
                        }
                        if (isset($workflow["434:384"]["inputs"]["value"])) {
                            $workflow["434:384"]["inputs"]["value"] = $video_fps;
                        }
                        // Bypass de LTXVImgToVideoInplace en ambas pasadas (evita recorte en api_radar.php)
                        if (isset($workflow["434:386"])) {
                            $workflow["434:386"]["inputs"]["value"] = true;
                        }
                        // Conservamos audio original del MP4 si no se pidió Audio Pro ni MP3 externo
                        if (!$tiene_audio_pro_ltx25 && !$tiene_mp3_ltx25 && isset($workflow["451"]["inputs"])) {
                            $workflow["451"]["inputs"]["audio"] = ["269", 2];
                        }

                        if ($video_mode_req === 'v2v_guide') {
                            // 🧩 Modo Guía / Restaurar (IC-LoRA / Kiyo LTX)
                            $workflow["434_guide"] = [
                                "inputs" => [
                                    "positive"  => ["387", 0],
                                    "negative"  => ["387", 1],
                                    "vae"       => ["434:428", 0],
                                    "latent"    => ["434:381", 0],
                                    "image"     => ["434:379", 0],
                                    "frame_idx" => 0,
                                    "strength"  => 1.0
                                ],
                                "class_type" => "LTXVAddGuide"
                            ];
                            $workflow["391"]["inputs"]["positive"] = ["434_guide", 0];
                            $workflow["391"]["inputs"]["negative"] = ["434_guide", 1];
                            $workflow["434:392"]["inputs"]["video_latent"] = ["434_guide", 2];
                            $workflow["378"]["inputs"]["positive"] = ["434_guide", 0];
                            $workflow["378"]["inputs"]["negative"] = ["434_guide", 1];

                            // Perfil automático Kiyo LTX Mosaic Restoration (2 pasos con ManualSigmas)
                            $es_kiyo = false;
                            foreach ($lora_names as $ln_chk) {
                                if (stripos((string)$ln_chk, 'kiyo') !== false) { $es_kiyo = true; break; }
                            }
                            if ($es_kiyo) {
                                if (trim($posPrompt) === '') {
                                    $workflow["411"]["inputs"]["text"] = "restore";
                                }
                                $workflow["391"]["inputs"]["cfg"] = 1.0;
                                $workflow["380"]["inputs"]["sampler_name"] = "euler";
                                $workflow["388"] = [
                                    "inputs" => ["sigmas" => "1.0, 0.725, 0.0"],
                                    "class_type" => "ManualSigmas"
                                ];
                                $workflow["440"]["inputs"]["steps"] = 4;
                                $workflow["440"]["inputs"]["denoise"] = 0.25;
                            }
                            $meta_modo = 'LTX 2.5 V2V Guide (' . $video_frames_ltx . 'f)';
                        } else {
                            // ✨ Modo Editar / Mejorar por Denoise
                            $workflow["434_v2v_scale"] = [
                                "inputs" => [
                                    "upscale_method" => "lanczos",
                                    "width"          => ["434:405", 1],
                                    "height"         => ["434:404", 1],
                                    "crop"           => "center",
                                    "image"          => ["434:379", 0]
                                ],
                                "class_type" => "ImageScale"
                            ];
                            $workflow["434_v2v_enc"] = [
                                "inputs" => [
                                    "pixels"           => ["434_v2v_scale", 0],
                                    "vae"              => ["434:428", 0],
                                    "tile_size"        => 512,
                                    "overlap"          => 64,
                                    "temporal_size"    => 64,
                                    "temporal_overlap" => 8
                                ],
                                "class_type" => "VAEEncodeTiled"
                            ];
                            $workflow["434:392"]["inputs"]["video_latent"] = ["434_v2v_enc", 0];
                            $workflow["388"]["inputs"]["denoise"] = $v2v_denoise;
                            $workflow["440"]["inputs"]["denoise"] = max(0.15, min(0.25, round($v2v_denoise * 0.45, 2)));
                            $meta_modo = 'LTX 2.5 V2V (Denoise: ' . $v2v_denoise . ')';
                        }
                    }
				} elseif ($tiene_imagen && $tiene_end_image) {
                    // 🎯 FIRST-LAST FRAME EN LTX 2.5 (Ancla frame final con frame_idx = -1)
                    $workflow["434_end_load"] = [
                        "inputs" => ["image" => $comfy_end_image_filename, "upload" => "image"],
                        "class_type" => "LoadImage"
                    ];
                    $workflow["434_end_scale"] = [
                        "inputs" => [
                            "upscale_method" => "lanczos",
                            "width"          => ["434:405", 1],
                            "height"         => ["434:404", 1],
                            "crop"           => "center",
                            "image"          => ["434_end_load", 0]
                        ],
                        "class_type" => "ImageScale"
                    ];
                    $workflow["434_end_guide"] = [
                        "inputs" => [
                            "positive"  => ["387", 0],
                            "negative"  => ["387", 1],
                            "vae"       => ["434:428", 0],
                            "latent"    => ["434:382", 0],
                            "image"     => ["434_end_scale", 0],
                            "frame_idx" => -1,
                            "strength"  => 0.95
                        ],
                        "class_type" => "LTXVAddGuide"
                    ];
                    $workflow["391"]["inputs"]["positive"] = ["434_end_guide", 0];
                    $workflow["391"]["inputs"]["negative"] = ["434_end_guide", 1];
                    $workflow["434:392"]["inputs"]["video_latent"] = ["434_end_guide", 2];
                    $workflow["378"]["inputs"]["positive"] = ["434_end_guide", 0];
                    $workflow["378"]["inputs"]["negative"] = ["434_end_guide", 1];
                    $meta_modo = 'LTX 2.5 First-Last Frame (' . $video_frames_ltx . 'f)';
                }
        
                $current_image_node = "451";
                goto EJECUTAR_COMFYUI;
            }
            // ==========================================================
            // 🧱 FIN RUTA LTX 2.5 -> INICIO RUTA LTX 2.3 (DEV / DISTILLED)
            // ==========================================================
            
            if (strpos($nombre_modelo_limpio, 'dev') !== false || strpos($nombre_modelo_limpio, 'q4_') !== false || strpos($nombre_modelo_limpio, 'q5_') !== false) {
                $ruta_json = __DIR__ . '/../workflows/LTX_Video_Dev.json';
            } else {
                $ruta_json = __DIR__ . '/../workflows/LTX_Video_Distilled.json';
            }

            $reemplazos = [
                '__SEED__' => $seed,
                '__WIDTH__' => $width,
                '__HEIGHT__' => $height,
                '__VIDEO_FRAMES__' => $video_frames_ltx,
                '__STEPS__' => $steps,
                '__CFG__' => $cfg,
                '__SAMPLER__' => $sampler,
                '__SCHEDULER__' => $scheduler,
                '__MODELO__' => $modelo_seguro,
                '__PROMPT_POSITIVO__' => $posPrompt,
                '__PROMPT_NEGATIVO__' => $neg_prompt,
                '__INIT_IMAGE__' => $comfy_image_filename,
                '__INIT_AUDIO__' => $comfy_audio_filename
            ];

            $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);

            // --- 🌟 INYECTOR DINÁMICO DE LORAS Y GGUF PARA LTX 2.3 ---
            $id_loader_ltx = null;
            foreach ($workflow as $nid => $ndata) {
                $ct = $ndata['class_type'] ?? '';
                $in = $ndata['inputs'] ?? [];
                if (in_array($ct, ['CheckpointLoaderSimple', 'UNETLoader', 'UnetLoaderGGUF', 'LTXVLoader']) ||
                    (isset($in['ckpt_name']) && $in['ckpt_name'] === $modelo_seguro) ||
                    (isset($in['unet_name']) && $in['unet_name'] === $modelo_seguro)) {
                    $id_loader_ltx = (string)$nid;
                    // Si el modelo LTX 2.3 es .gguf, adaptamos el nodo cargador automáticamente
                    if (strpos(strtolower($modelo_seguro), '.gguf') !== false && $ct !== 'UnetLoaderGGUF') {
                        $workflow[$id_loader_ltx]['class_type'] = 'UnetLoaderGGUF';
                        $workflow[$id_loader_ltx]['inputs'] = ['unet_name' => $modelo_seguro];
                    }
                    break;
                }
            }

            if (empty($lora_metadata_list) && is_array($lora_names)) {
                // 1. Localizamos todos los cables que salen del puerto 0 (MODEL) del cargador base
                $nodos_conectados_al_modelo = [];
                if ($id_loader_ltx !== null) {
                    foreach ($workflow as $nid => $ndata) {
                        if (!empty($ndata['inputs']) && is_array($ndata['inputs'])) {
                            foreach ($ndata['inputs'] as $in_key => $in_val) {
                                if (is_array($in_val) && count($in_val) === 2 && (string)$in_val[0] === $id_loader_ltx && intval($in_val[1]) === 0) {
                                    $nodos_conectados_al_modelo[] = [$nid, $in_key];
                                }
                            }
                        }
                    }
                }

                // 2. Encadenamos todos los LoRAs seleccionados usando LoraLoaderModelOnly
                $ultimo_nodo_modelo_ltx = $id_loader_ltx;
                $lora_idx_23 = 0;
                foreach ($lora_names as $index => $lname) {
                    $lname = trim($lname);
                    if (!empty($lname) && strtolower($lname) !== 'ninguno') {
                        $lstr = floatval($lora_strengths_high[$index] ?? 0.8);
                        $lora_metadata_list[] = basename($lname, '.safetensors') . " ($lstr)";

                        if ($ultimo_nodo_modelo_ltx !== null) {
                            $lora_node_id = "700_ltx_lora_" . $lora_idx_23;
                            $workflow[$lora_node_id] = [
                                "inputs" => [
                                    "lora_name" => $lname,
                                    "strength_model" => $lstr,
                                    "model" => [(string)$ultimo_nodo_modelo_ltx, 0]
                                ],
                                "class_type" => "LoraLoaderModelOnly"
                            ];
                            $ultimo_nodo_modelo_ltx = $lora_node_id;
                            $lora_idx_23++;
                        }
                    }
                }

                // 3. Recableamos los consumidores de MODEL hacia la salida del último LoRA
                if ($ultimo_nodo_modelo_ltx !== null && $ultimo_nodo_modelo_ltx !== $id_loader_ltx) {
                    foreach ($nodos_conectados_al_modelo as [$target_nid, $target_input]) {
                        $workflow[$target_nid]['inputs'][$target_input] = [(string)$ultimo_nodo_modelo_ltx, 0];
                    }
                }
            }
            // -----------------------------------------------------------------

            // 🛡️ EL ESCUDO DE PHP 🛡️
            if (isset($workflow["302"]["inputs"]["type"])) { $workflow["302"]["inputs"]["type"] = "ltxv"; }
            
            if (isset($workflow["241"])) {
				$workflow["241"] = [
					"inputs" => ["upscale_method" => "lanczos", "width" => $width, "height" => $height, "crop" => "center", "image" => ["240", 0]],
					"class_type" => "ImageScale"
				];
			}

            if (isset($workflow["320"])) {
                $workflow["320"]["class_type"] = "VAELoader";
                unset($workflow["320"]["inputs"]["device"], $workflow["320"]["inputs"]["weight_dtype"]);
            }

            if (isset($workflow["162"]["inputs"])) { $workflow["162"]["inputs"]["width"] = $width; $workflow["162"]["inputs"]["height"] = $height; }
            if (isset($workflow["249"]["inputs"])) { $workflow["249"]["inputs"]["width"] = $width; $workflow["249"]["inputs"]["height"] = $height; }

            if (isset($workflow["302"]["inputs"]["type"]) && $workflow["302"]["inputs"]["type"] === "ltx") {
                $workflow["302"]["inputs"]["type"] = "ltxv";
            }

           // ==========================================================
           // ✂️ TIJERAS QUIRÚRGICAS PARA LTX DISTILLED (LEGACY RESTORED) ✂️
           // ==========================================================
           $tiene_imagen = ($comfy_image_filename !== "none" && !empty($comfy_image_filename));
           
           // --- NUEVO: CAPTURAR SI VENIMOS DEL PANEL PRO ---
           $tiene_audio_pro = (!empty($audioConfigPro) && $audioConfigPro['sync_with_video'] === true);

           // LA ÚNICA REGLA EXTRA: Si el vídeo es un tramo encadenado, apagamos el audio interno
           if (!empty($_POST['is_tramo']) || !empty($previous_video) || $video_frames > 241) {
               $comfy_audio_filename = "none";
               $tiene_audio_pro = false;
           }
           
           $tiene_audio = ($comfy_audio_filename !== "none" && !empty($comfy_audio_filename));

           // --- NUEVA LÓGICA DE FPS DINÁMICO ---
           // Si hay audio (viejo o nuevo), LTX necesita 24 FPS para la sincronización.
           $fps_final_ltx = ($tiene_audio || $tiene_audio_pro) ? 24 : $video_fps;

           if (isset($workflow["292"]["inputs"]["value"])) {
               $workflow["292"]["inputs"]["value"] = floatval($fps_final_ltx);
           }

           $video_origen = ["162", 0]; // Por defecto, lienzo vacío (Text-to-Video)

           if ($tiene_imagen) {
               $video_origen = ["239", 0]; // Lienzo con imagen (Image-to-Video)
           } else {
               // Borramos la rama de la imagen y la máscara paramétrica
               unset($workflow["240"], $workflow["241"], $workflow["269"], $workflow["239"], $workflow["249"]); 
           }

           // =======================================================
           // 🛑 1. ENRUTAMIENTO LTX-AV NATIVO (SÁNDWICH OBLIGATORIO)
           // =======================================================
           if (isset($workflow["166"])) {
               // 1. Conectamos siempre el lienzo de vídeo (vacío o con imagen) al fusionador
               $workflow["166"]["inputs"]["video_latent"] = $video_origen;

               // 2. Decidimos qué audio le damos de comer al modelo
               if ($tiene_audio && !$tiene_audio_pro) {
                   $workflow["166"]["inputs"]["audio_latent"] = ["248", 0];
               } else {
                   // INYECCIÓN DINÁMICA: Creamos el nodo de silencio desde PHP por si el JSON físico no lo tiene
                    $workflow["500"] = [
                        "inputs" => [
                            "frames_number" => $video_frames_ltx,
                            "frame_rate" => 24,
                            "batch_size" => 1,
                            "audio_vae" => ["320", 0] // <-- ¡Aquí está el cable obligatorio que me faltó poner!
                        ],
                        "class_type" => "LTXVEmptyLatentAudio"
                    ];
                   $workflow["166"]["inputs"]["audio_latent"] = ["500", 0];
                   
                   // Limpiamos los nodos de carga física para evitar fallos si el usuario no sube audio
                   unset($workflow["309"], $workflow["242"], $workflow["248"]);
               }

               // INYECCIÓN DINÁMICA: Aseguramos que exista el decodificador de audio para extraer el sonido al final
               if (!isset($workflow["501"])) {
                   $workflow["501"] = [
                       "inputs" => [
                           "samples" => ["245", 1],
                           "audio_vae" => ["320", 0]
                       ],
                       "class_type" => "LTXVAudioVAEDecode"
                   ];
               }
           }

            // =======================================================
            // 🎵 2. GESTIÓN UNIFICADA DE AUDIO (PRO + ANTIGUO) EN LTX
            // =======================================================
            $audio_source_node = null;

            if ($tiene_audio_pro) {
                $guion_locutar = !empty($audioConfigPro['prompt_text']) ? $audioConfigPro['prompt_text'] : $posPrompt;
                $dur_ltx = round($video_frames_ltx / 24, 1);
                $audio_source_node = inyectarNodosAudioPro(
                    $workflow, $audioConfigPro['engine'] ?? 'tts', $tts_engine_pro, $guion_locutar,
                    $audioConfigPro['ref_file'] ?? '', $audioConfigPro['ref_text'] ?? '', $idioma_tts,
                    $tts_emotion_pro, $genero_pro, $edad_pro, floatval($audioConfigPro['speed'] ?? 1.0),
                    ($audioConfigPro['remove_silence'] ?? '1') === '1' || ($audioConfigPro['remove_silence'] ?? false) === true,
                    floatval($audioConfigPro['seconds'] ?? $dur_ltx), 50, $pdo, $dur_ltx
                );
            } else {
                if (isset($workflow["501"])) {
                    $audio_source_node = ["501", 0]; 
                } elseif ($tiene_audio) {
                    $audio_source_node = ["309", 0]; 
                }
            }

            // =======================================================
            // 👄 3. APLICACIÓN DE WAV2LIP Y ENSAMBLAJE FINAL (VHS_VideoCombine)
            // =======================================================
            unset($workflow["290"]); // Eliminamos SaveVideo nativo para evitar doble salida en el visor
            $workflow["291"] = [
                "inputs" => [
                    "frame_rate" => floatval($fps_final_ltx),
                    "loop_count" => 0,
                    "filename_prefix" => "byGartyVideo",
                    "format" => "video/h264-mp4",
                    "pix_fmt" => "yuv420p",
                    "crf" => 19,
                    "save_metadata" => true,
                    "pingpong" => false,
                    "save_output" => true,
                    "images" => ["234", 0]
                ],
                "class_type" => "VHS_VideoCombine"
            ];

            if ($audio_source_node !== null) {
                $workflow["291"]["inputs"]["audio"] = $audio_source_node;

                // Wav2Lip solo se activa si el usuario marcó explícitamente Wav2Lip (NO por marcar sync_with_video)
                $usar_wav2lip_clasico = filter_var($_POST['wav2lip'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
                $usar_wav2lip_pro = (!empty($audioConfigPro['wav2lip']) && filter_var($audioConfigPro['wav2lip'], FILTER_VALIDATE_BOOLEAN));
                $usar_wav2lip = ($usar_wav2lip_clasico || $usar_wav2lip_pro);
                
                $es_sfx = ($tiene_audio_pro && isset($audioConfigPro['engine']) && in_array(strtolower($audioConfigPro['engine']), ['sfx', 'foley']));

                if ($usar_wav2lip && !$es_sfx) {
                    $workflow["1002_wav2lip"] = [
                        "inputs" => [
                            "mode" => "sequential",       
                            "face_detect_batch" => 8,     
                            "images" => ["234", 0],
                            "audio" => $audio_source_node                      
                        ],
                        "class_type" => "Wav2Lip"
                    ];
                    
                    $workflow["291"]["inputs"]["images"] = ["1002_wav2lip", 0]; 
                }
            }

            if ($tiene_imagen && !empty($is_video)) {
             if ($video_mode_req === 'continue') {
                 $trim_overlap_frames = 9;
             } else {
                 $v2v_avail_frames = ($v2v_selected_frames > 0) ? $v2v_selected_frames : $v2v_source_info['frames'];
                 $frames_obj = ($v2v_avail_frames > 0) ? min(193, $v2v_avail_frames) : $video_frames_ltx;
                 $n_v2v = max(1, intval(floor(($frames_obj - 1) / 8)));
                 $video_frames_ltx = ($n_v2v * 8) + 1;
                 $v2v_frame_load_cap = $video_frames_ltx;
                 if (isset($workflow["162"]["inputs"]["length"])) $workflow["162"]["inputs"]["length"] = $video_frames_ltx;
                 if (isset($workflow["500"]["inputs"]["frames_number"])) $workflow["500"]["inputs"]["frames_number"] = $video_frames_ltx;
                 if ($audio_source_node === null || ($audio_source_node[0] ?? '') === '501') {
                     $workflow["291"]["inputs"]["audio"] = ["240", 2];
                 }

                 if ($video_mode_req === 'v2v_guide') {
                     $workflow["239"] = [
                         "inputs" => [
                             "positive"  => ["164", 0],
                             "negative"  => ["164", 1],
                             "vae"       => ["318", 0],
                             "latent"    => ["162", 0],
                             "image"     => ["269", 0],
                             "frame_idx" => 0,
                             "strength"  => 1.0
                         ],
                         "class_type" => "LTXVAddGuide"
                     ];
                     $workflow["166"]["inputs"]["video_latent"] = ["239", 2];
                     $workflow["245_crop"] = [
                         "inputs" => [
                             "positive" => ["239", 0],
                             "negative" => ["239", 1],
                             "latent"   => ["245", 0]
                         ],
                         "class_type" => "LTXVCropGuides"
                     ];
                     if (isset($workflow["234"]["inputs"]["samples"])) {
                         $workflow["234"]["inputs"]["samples"] = ["245_crop", 2];
                     }
                     $meta_modo = 'LTX 2.3 V2V Guide (' . $video_frames_ltx . 'f)';
                 } else {
                     $workflow["239_v2v_enc"] = [
                         "inputs" => [
                             "pixels"           => ["269", 0],
                             "vae"              => ["318", 0],
                             "tile_size"        => 512,
                             "overlap"          => 64,
                             "temporal_size"    => 64,
                             "temporal_overlap" => 8
                         ],
                         "class_type" => "VAEEncodeTiled"
                     ];
                     $workflow["166"]["inputs"]["video_latent"] = ["239_v2v_enc", 0];
                     unset($workflow["239"]);
                     foreach ($workflow as &$n_ltx23) {
                         if (isset($n_ltx23['inputs']['denoise']) && in_array($n_ltx23['class_type'] ?? '', ['BasicScheduler', 'LTXVScheduler', 'KSampler', 'KSamplerAdvanced'], true)) {
                             $n_ltx23['inputs']['denoise'] = $v2v_denoise;
                         }
                     }
                     unset($n_ltx23);
                     $meta_modo = 'LTX 2.3 V2V (Denoise: ' . $v2v_denoise . ')';
                 }
             }
			} elseif ($tiene_imagen && $tiene_end_image) {
                // 🎯 FIRST-LAST FRAME EN LTX 2.3 (Dev / Distilled)
                $workflow["239_end_load"] = [
                    "inputs" => ["image" => $comfy_end_image_filename, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $workflow["239_end_scale"] = [
                    "inputs" => ["upscale_method" => "lanczos", "width" => $width, "height" => $height, "crop" => "center", "image" => ["239_end_load", 0]],
                    "class_type" => "ImageScale"
                ];
                $workflow["239_end_guide"] = [
                    "inputs" => [
                        "positive"  => ["164", 0],
                        "negative"  => ["164", 1],
                        "vae"       => ["318", 0],
                        "latent"    => ["239", 0],
                        "image"     => ["239_end_scale", 0],
                        "frame_idx" => -1,
                        "strength"  => 0.95
                    ],
                    "class_type" => "LTXVAddGuide"
                ];
                $workflow["153"]["inputs"]["positive"] = ["239_end_guide", 0];
                $workflow["153"]["inputs"]["negative"] = ["239_end_guide", 1];
                $workflow["166"]["inputs"]["video_latent"] = ["239_end_guide", 2];
                $workflow["245_end_crop"] = [
                    "inputs" => [
                        "positive" => ["239_end_guide", 0],
                        "negative" => ["239_end_guide", 1],
                        "latent"   => ["245", 0]
                    ],
                    "class_type" => "LTXVCropGuides"
                ];
                if (isset($workflow["234"]["inputs"]["samples"])) {
                    $workflow["234"]["inputs"]["samples"] = ["245_end_crop", 2];
                }
                $meta_modo = 'LTX 2.3 First-Last Frame (' . $video_frames_ltx . 'f)';
            }
        
         $current_image_node = "291";
         goto EJECUTAR_COMFYUI;
        }
		
		// ====================================================================
        // --- 1.5. BLOQUE MINIMAX H3 VIDEO (CON AUDIO NATIVO Y MULTIMODAL) ---
        // ====================================================================
        if (strpos(strtolower($modelo_seguro), 'minimax') !== false) {

            // Detectamos si el usuario ha activado el Panel de Audio Pro sincronizado con el vídeo
            $tiene_audio_pro_mm = (!empty($audioConfigPro) && !empty($audioConfigPro['sync_with_video']));
            $es_voz_nativa_mm   = ($tiene_audio_pro_mm && ($audioConfigPro['engine'] ?? 'tts') === 'tts' && ($tts_engine_pro === 'minimax'));

            // Calculamos los segundos a partir de los frames que manda la web (Asumiendo 24fps)
            $segundos = max(1.0, round($video_frames / 24, 1));

            // Si usa la clonación nativa de MiniMax, igualamos exactamente la duración del vídeo a la de la locución
            // para evitar que se corte la frase (si es corto) o que MiniMax invente una segunda voz/balbuceo (si sobra tiempo)
/*            if ($es_voz_nativa_mm && !empty($prompt_audio)) {
				$num_chars_mm = mb_strlen($prompt_audio, 'UTF-8');
				$segundos = max(1.5, min(15.0, round(($num_chars_mm / 14.5) + 0.2, 1)));
			}
*/
            $ruta_json = __DIR__ . '/../workflows/minimax_h3.json';

            $reemplazos = [
                '__SEED__' => $seed,
                '__WIDTH__' => $width,
                '__HEIGHT__' => $height,
                '__TIEMPO_SEGUNDOS__' => $segundos,
                '__STEPS__' => $steps,
                '__SAMPLER__' => $sampler,
                '__SCHEDULER__' => $scheduler,
                '__MODELO__' => $modelo_seguro,
                '__PROMPT_POSITIVO__' => $posPrompt
            ];

            $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);
            
            // --- FIX: CARGADOR GGUF DINÁMICO PARA MINIMAX ---
            if (strpos(strtolower($modelo_seguro), '.gguf') !== false) {
                if (isset($workflow["127"])) {
                    $workflow["127"]["class_type"] = "UnetLoaderGGUF";
                    unset($workflow["127"]["inputs"]["weight_dtype"]);
                }
            }
            
            // --- GESTIÓN MULTI-LORA EN CADENA Y PUENTEO INTELIGENTE ---
            $lora_active = false;
            $last_lora_mm = "137";
            if (empty($lora_metadata_list) && is_array($lora_names)) {
                $lora_idx_mm = 0;
                foreach ($lora_names as $index => $lname) {
                    $lname = trim($lname);
                    if (!empty($lname) && strtolower($lname) !== 'ninguno') {
                        $lstr = floatval($lora_strengths_high[$index] ?? 1.0);
                        $lora_metadata_list[] = basename($lname, '.safetensors') . " ($lstr)";

                        $ruta_lora = $lname;
                        if (strpos($ruta_lora, '\\') === false && strpos($ruta_lora, '/') === false) {
                            $ruta_lora = "minimax_h3/" . $ruta_lora;
                        }
                        if (!str_ends_with(strtolower($ruta_lora), '.safetensors')) {
                            $ruta_lora .= '.safetensors';
                        }

                        if ($lora_idx_mm === 0) {
                            $workflow["137"]["inputs"]["lora_name"] = $ruta_lora;
                            $workflow["137"]["inputs"]["strength_model"] = $lstr;
                            $lora_active = true;
                            $last_lora_mm = "137";
                        } else {
                            $extra_lora_id = "137_lora_" . $lora_idx_mm;
                            $workflow[$extra_lora_id] = [
                                "inputs" => [
                                    "lora_name" => $ruta_lora,
                                    "strength_model" => $lstr,
                                    "model" => [$last_lora_mm, 0]
                                ],
                                "class_type" => "LoraLoaderModelOnly"
                            ];
                            $last_lora_mm = $extra_lora_id;
                        }
                        $lora_idx_mm++;
                    }
                }
            }

            if (!$lora_active) {
                // PUENTEO: Si no hay LoRA, conectamos SigmaShift(149) directo a SageAttention(146)
                $workflow["149"]["inputs"]["model"][0] = "146";
                unset($workflow["137"]);
            } elseif ($last_lora_mm !== "137") {
                // Si hay 2 o más LoRAs, SigmaShift(149) toma la salida del último LoRA de la cadena
                $workflow["149"]["inputs"]["model"] = [$last_lora_mm, 0];
            }

            // --- INYECCIÓN MULTIMODAL E I2V REAL EN MINIMAX H3 ---
            unset($workflow["130"]); // Nodo CreateVideo sin uso (el guardado lo hace VHS_VideoCombine 142)

            // 1. ¿Hay imagen/fotograma principal en el visor que NO provenga de la bandeja? (I2V / Continuación)
            $foto_principal = null;
            if (!empty($comfy_image_filename) && $comfy_image_filename !== "none" && $init_image_base64 !== "TRAY_IMAGE_USED") {
                $foto_principal = $comfy_image_filename;
            }

            // 2. ¿Hay imágenes de referencia en la bandeja multicarga?
            $fotos_bandeja = !empty($tray_comfy_filenames) ? $tray_comfy_filenames : [];

            // 3. ¿Hay clonación de voz nativa con MiniMax H3 en el panel de Audio Pro?
            $ref_file_minimax_vid = '';
            if ($es_voz_nativa_mm && !empty($ref_file_pro)) {
                $ref_file_minimax_vid = $ref_file_pro;

                $ruta_origen_voz = __DIR__ . '/../voces/' . basename($ref_file_pro);
                if (!is_file($ruta_origen_voz)) {
                    $ruta_origen_voz = sys_get_temp_dir() . '/garty_ref_' . basename($ref_file_pro);
                }
                // Respaldo: si vino un ID o nombre de voces_guardadas, buscamos su archivo real
                if (!is_file($ruta_origen_voz) && isset($pdo)) {
                    $stmt_voz = $pdo->prepare("SELECT ref_audio_path FROM voces_guardadas WHERE (id = ? OR nombre_voz = ?) AND user_id = ? LIMIT 1");
                    $stmt_voz->execute([is_numeric($ref_file_pro) ? (int)$ref_file_pro : -1, $ref_file_pro, $_SESSION['user_id'] ?? 0]);
                    $row_voz = $stmt_voz->fetch(PDO::FETCH_ASSOC);
                    if (!empty($row_voz['ref_audio_path'])) {
                        $cand = __DIR__ . '/../voces/' . basename($row_voz['ref_audio_path']);
                        if (is_file($cand)) {
                            $ruta_origen_voz = $cand;
                        }
                    }
                }

                if (is_file($ruta_origen_voz)) {
                    $tmp_trim = sys_get_temp_dir() . '/mm_vid_trim_' . uniqid() . '.wav';
                    @shell_exec("ffmpeg -y -i " . escapeshellarg($ruta_origen_voz) . " -af silenceremove=start_periods=1:start_silence=0.1:start_threshold=-45dB -t 4.5 -acodec pcm_s16le -ar 24000 " . escapeshellarg($tmp_trim) . " 2>&1");

                    // Respaldo 1: si silenceremove dejó el audio vacío, recortamos 4.5s sin filtro de silencio
                    if (!is_file($tmp_trim) || filesize($tmp_trim) <= 1000) {
                        @unlink($tmp_trim);
                        @shell_exec("ffmpeg -y -i " . escapeshellarg($ruta_origen_voz) . " -t 4.5 -acodec pcm_s16le -ar 24000 " . escapeshellarg($tmp_trim) . " 2>&1");
                    }

                    // Respaldo 2: si ffmpeg no generó temporal válido, subimos el archivo original tal cual
                    $archivo_subir = (is_file($tmp_trim) && filesize($tmp_trim) > 1000) ? $tmp_trim : $ruta_origen_voz;
                    $nombre_subir  = ($archivo_subir === $tmp_trim) ? 'mm_voice_sample.wav' : basename($ruta_origen_voz);

                    $cfile_trim = function_exists('curl_file_create')
                        ? curl_file_create($archivo_subir, 'audio/wav', $nombre_subir)
                        : '@' . realpath($archivo_subir);

                    $ch_trim = curl_init(COMFY_URL . '/upload/image');
                    curl_setopt($ch_trim, CURLOPT_POST, true);
                    curl_setopt($ch_trim, CURLOPT_POSTFIELDS, [
                        'image' => $cfile_trim,
                        'type' => 'input',
                        'overwrite' => 'true'
                    ]);
                    curl_setopt($ch_trim, CURLOPT_RETURNTRANSFER, true);
                    $res_trim = json_decode(curl_exec($ch_trim), true);
                    curl_close($ch_trim);
                    @unlink($tmp_trim);

                    if (!empty($res_trim['name'])) {
                        $ref_file_minimax_vid = $res_trim['name'];
                    }
                }
            }

            $hay_dialogo_mm = !empty(trim($prompt_audio ?? ''))
                || strpos($posPrompt ?? '', '"') !== false
                || stripos($posPrompt ?? '', '<Voice') !== false
                || stripos($posPrompt ?? '', '(S1)') !== false;

            $necesita_ref_audio = (!empty($ref_file_minimax_vid) && $hay_dialogo_mm);
            $usa_reference_node = (!empty($fotos_bandeja) || $necesita_ref_audio);
            $anclar_con_guide   = false;

            if ($usa_reference_node) {
                // Hay referencias en bandeja o voz clonada: usamos ReferenceToVideo solo para esas referencias
                $workflow["131"]["class_type"] = "MiniMaxH3ReferenceToVideo";

                unset(
                    $workflow["131"]["inputs"]["image"],
                    $workflow["131"]["inputs"]["images"],
                    $workflow["131"]["inputs"]["first_frame"],
                    $workflow["131"]["inputs"]["last_frame"]
                );

                $workflow["131"]["inputs"]["audio_vae"] = ["120", 0];
                $workflow["131"]["inputs"]["ref_image_size"] = "max";

                // A) Si hay imagen/fotograma principal, la cargamos aparte para anclarla en frame_idx 0 con MiniMaxH3AddGuide
                if ($foto_principal) {
                    $workflow["131_prin_load"] = ["inputs" => ["image" => $foto_principal, "upload" => "image"], "class_type" => "LoadImage"];
                    $anclar_con_guide = true;
                }

                // B) Conectamos únicamente las fotos de la bandeja como referencias visuales
                $indice_conector = 0;
                foreach ($fotos_bandeja as $tray_filename) {
                    if ($indice_conector > 8) break;
                    $node_img_tray = "131_tray_load_" . $indice_conector;
                    $workflow[$node_img_tray] = ["inputs" => ["image" => $tray_filename, "upload" => "image"], "class_type" => "LoadImage"];
                    $workflow["131"]["inputs"]["ref_images.ref_image_" . $indice_conector] = [$node_img_tray, 0];
                    $indice_conector++;
                }

                // C) Conectamos la muestra de voz clonada si hay diálogo
                if ($necesita_ref_audio) {
                    $workflow["131_audio_load"] = [
                        "inputs" => ["audio" => $ref_file_minimax_vid],
                        "class_type" => "LoadAudio"
                    ];
                    $workflow["131"]["inputs"]["ref_audios.ref_audio_0"] = ["131_audio_load", 0];
                }
            } elseif ($foto_principal) {
                $workflow["131_prin_load"] = ["inputs" => ["image" => $foto_principal, "upload" => "image"], "class_type" => "LoadImage"];
                if (!empty($is_video)) {
                    // Continuación de vídeo (5 frames MP4 -> VHS_LoadVideo en EJECUTAR_COMFYUI): anclamos con MiniMaxH3AddGuide
                    $anclar_con_guide = true;
                } else {
                 // I2V clásico desde foto estática: mantenemos MiniMaxH3ImageToVideo y anclamos first_frame (+ last_frame si existe)
                 $workflow["131"]["inputs"]["first_frame"] = ["131_prin_load", 0];
                 if ($tiene_end_image) {
                     $workflow["131_end_load"] = ["inputs" => ["image" => $comfy_end_image_filename, "upload" => "image"], "class_type" => "LoadImage"];
                     $workflow["131"]["inputs"]["last_frame"] = ["131_end_load", 0];
                 }
				}
            }

            // 🗣️ INYECCIÓN RESPETUOSA DEL GUION (Control total del usuario)
            if ($es_voz_nativa_mm && !empty($prompt_audio)) {
                $prompt_audio_limpio = trim($prompt_audio);
                $prompt_usuario = trim($posPrompt);

                if (stripos($prompt_usuario, '{GUION}') !== false) {
                    $workflow["131"]["inputs"]["prompt"] = str_ireplace('{GUION}', "\"{$prompt_audio_limpio}\"", $prompt_usuario);
                } elseif (strpos($prompt_usuario, '"') !== false) {
                    $workflow["131"]["inputs"]["prompt"] = $prompt_usuario;
                } else {
                    $etiqueta_voz = !empty($ref_file_minimax_vid) ? "<Voice 1>" : "The character";
                    $instruccion_habla = "{$etiqueta_voz} says: \"{$prompt_audio_limpio}\".";
                    $workflow["131"]["inputs"]["prompt"] = !empty($prompt_usuario)
                        ? ($prompt_usuario . " " . $instruccion_habla)
                        : $instruccion_habla;
                }
            }

            // 🎵 SOPORTE PARA OTROS MOTORES DE AUDIO (F5, IndexTTS, OmniVoice, SFX o MP3 subido) EN MINIMAX
            $tiene_mp3_subido = ($comfy_audio_filename !== "none" && !empty($comfy_audio_filename));
            if (($tiene_audio_pro_mm && !$es_voz_nativa_mm) || (!$tiene_audio_pro_mm && $tiene_mp3_subido)) {
                $audio_ext_node = null;
                $guion_locutar = !empty($prompt_audio) ? $prompt_audio : $posPrompt;

                if ($tiene_audio_pro_mm) {
                    $audio_ext_node = inyectarNodosAudioPro(
                        $workflow, $engine_pro, $tts_engine_pro, $guion_locutar,
                        $ref_file_pro, $ref_text_pro, $idioma_tts,
                        $tts_emotion_pro, $genero_pro, $edad_pro, $speed_pro,
                        $silence_pro, $seconds_pro, $steps_pro, $pdo, $segundos
                    );
                } elseif ($tiene_mp3_subido) {
                    $workflow["1001_audio"] = ["inputs" => ["audio" => $comfy_audio_filename], "class_type" => "LoadAudio"];
                    $audio_ext_node = ["1001_audio", 0];
                }

                if ($audio_ext_node !== null && isset($workflow["142"]["inputs"])) {
                    $workflow["142"]["inputs"]["audio"] = $audio_ext_node;
                    unset($workflow["121"]); // Desconectamos el decodificador de audio nativo de MiniMax para no duplicar

                    $usar_wav2lip_clasico = filter_var($_POST['wav2lip'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
                    $usar_wav2lip_pro = (!empty($audioConfigPro['wav2lip']) && filter_var($audioConfigPro['wav2lip'], FILTER_VALIDATE_BOOLEAN));
                    $usar_wav2lip = ($usar_wav2lip_clasico || $usar_wav2lip_pro);
                    $es_sfx_mm = ($tiene_audio_pro_mm && in_array(strtolower($engine_pro), ['sfx', 'foley']));

                    if ($usar_wav2lip && !$es_sfx_mm) {
                        $workflow["1002_wav2lip"] = [
                            "inputs" => [
                                "mode" => "sequential",
                                "face_detect_batch" => 8,
                                "images" => ["122", 0],
                                "audio" => $audio_ext_node
                            ],
                            "class_type" => "Wav2Lip"
                        ];
                        $workflow["142"]["inputs"]["images"] = ["1002_wav2lip", 0];
                    }
                }
            }

            // 🧩 INYECCIÓN DE REFMODS (MiniMax H3 Vídeo)
            if (!empty($refmods_activos) && isset($workflow["126"]["inputs"]["conditioning"])) {
                $workflow["126"]["inputs"]["conditioning"] = inyectarNodosRefModsMiniMax(
                    $workflow,
                    $workflow["126"]["inputs"]["conditioning"],
                    $refmods_activos,
                    $refmod_retention,
                    $refmod_metadata_list,
                    'mm_vid_rm_'
                );
            }

            // 🎬 V2V POR TRAMO EN MINIMAX H3 (Editar por Denoise / Referencia nativa <Video 1>)
            if ($foto_principal && !empty($is_video) && $video_mode_req !== 'continue') {
                // Rejilla exacta de MiniMax H3: lienzo múltiplo de 32 y duración 17k+5 (tope seguro 158f para 16GB VRAM)
                $mm_w = max(64, intval(round($width / 32)) * 32);
                $mm_h = max(64, intval(round($height / 32)) * 32);
                $workflow["131"]["inputs"]["width"]  = $mm_w;
                $workflow["131"]["inputs"]["height"] = $mm_h;

                $v2v_avail_frames = ($v2v_selected_frames > 0) ? $v2v_selected_frames : intval($v2v_source_info['frames'] ?? 0);
                $frames_obj       = ($v2v_avail_frames > 0) ? min(158, $v2v_avail_frames) : min(158, max(22, intval($video_frames)));
                $k_v2v            = max(0, intval(floor(($frames_obj - 5) / 17)));
                $video_frames_mm  = ($k_v2v * 17) + 5;
                $v2v_frame_load_cap = $video_frames_mm;

                // Fijamos length entero exacto para evitar desajustes de redondeo con 132/133
                $workflow["131"]["inputs"]["length"] = $video_frames_mm;
                unset($workflow["132"], $workflow["133"]);

                if (isset($workflow["142"]["inputs"])) {
                    $workflow["142"]["inputs"]["frame_rate"] = ($v2v_source_info['fps'] > 0) ? floatval($v2v_source_info['fps']) : 24;
                }

                if ($video_mode_req === 'v2v_guide') {
                    // 🧩 Modo Guía: vídeo de referencia nativo (<Video 1>) en MiniMaxH3ReferenceToVideo
                    $workflow["131"]["class_type"] = "MiniMaxH3ReferenceToVideo";
                    unset(
                        $workflow["131"]["inputs"]["image"],
                        $workflow["131"]["inputs"]["images"],
                        $workflow["131"]["inputs"]["first_frame"],
                        $workflow["131"]["inputs"]["last_frame"]
                    );
                    $workflow["131"]["inputs"]["audio_vae"] = ["120", 0];
                    if (empty($workflow["131"]["inputs"]["ref_image_size"])) {
                        $workflow["131"]["inputs"]["ref_image_size"] = "match";
                    }
                    $workflow["131"]["inputs"]["ref_videos.ref_video_0"] = ["131_prin_load", 0];

                    $prompt_mm_ref = (string)($workflow["131"]["inputs"]["prompt"] ?? '');
                    if (stripos($prompt_mm_ref, '<Video') === false) {
                        $workflow["131"]["inputs"]["prompt"] = "Based on <Video 1>, " . trim($prompt_mm_ref);
                    }
                    $meta_modo = 'MiniMax H3 V2V Ref (' . $video_frames_mm . 'f)';
                } else {
                    // ✨ Modo Editar / Mejorar por Denoise sobre latente AV
                    $workflow["131_v2v_scale"] = [
                        "inputs" => [
                            "upscale_method" => "lanczos",
                            "width"          => $mm_w,
                            "height"         => $mm_h,
                            "crop"           => "center",
                            "image"          => ["131_prin_load", 0]
                        ],
                        "class_type" => "ImageScale"
                    ];
                    $workflow["131_v2v_enc"] = [
                        "inputs" => [
                            "pixels" => ["131_v2v_scale", 0],
                            "vae"    => ["119", 0]
                        ],
                        "class_type" => "VAEEncode"
                    ];
                    $workflow["131_v2v_sep"] = [
                        "inputs" => [
                            "av_latent" => ["131", 1]
                        ],
                        "class_type" => "LTXVSeparateAVLatent"
                    ];
                    $workflow["131_v2v_concat"] = [
                        "inputs" => [
                            "video_latent" => ["131_v2v_enc", 0],
                            "audio_latent" => ["131_v2v_sep", 1]
                        ],
                        "class_type" => "LTXVConcatAVLatent"
                    ];

                    $workflow["125"]["inputs"]["latent_image"] = ["131_v2v_concat", 0];
                    $workflow["124"]["inputs"]["denoise"]      = $v2v_denoise;

                    // Conservamos audio original del MP4 si no se pidió Audio Pro ni MP3 externo
                    if (!$tiene_audio_pro_mm && !$tiene_mp3_subido && isset($workflow["142"]["inputs"])) {
                        $workflow["142"]["inputs"]["audio"] = ["131_prin_load", 2];
                        unset($workflow["121"]);
                    }
                    $meta_modo = 'MiniMax H3 V2V (Denoise: ' . $v2v_denoise . ', ' . $video_frames_mm . 'f)';
                }
            } elseif ($anclar_con_guide && isset($workflow["126"]["inputs"]["conditioning"])) {
                // 📌 ANCLAJE REAL DEL FOTOGRAMA 0 (frame_idx = 0) CON MiniMaxH3AddGuide (Continuación 5f / I2V+Bandeja)
                $workflow["131_guide"] = [
                    "inputs" => [
                        "positive"  => $workflow["126"]["inputs"]["conditioning"],
                        "latent"    => ["131", 1],
                        "frame_idx" => 0,
                        "vae"       => ["119", 0],
                        "image"     => ["131_prin_load", 0]
                    ],
                    "class_type" => "MiniMaxH3AddGuide"
                ];
                $workflow["126"]["inputs"]["conditioning"] = ["131_guide", 0];
				
				if ($tiene_end_image) {
                 $workflow["131_end_load"] = ["inputs" => ["image" => $comfy_end_image_filename, "upload" => "image"], "class_type" => "LoadImage"];
                 $workflow["131_end_guide"] = [
                     "inputs" => [
                         "positive"  => ["131_guide", 0],
                         "latent"    => ["131", 1],
                         "frame_idx" => -1,
                         "vae"       => ["119", 0],
                         "image"     => ["131_end_load", 0]
                     ],
                     "class_type" => "MiniMaxH3AddGuide"
                 ];
                 $workflow["126"]["inputs"]["conditioning"] = ["131_end_guide", 0];
				}

                if (!empty($is_video)) {
                    $trim_overlap_frames = 5;
                }
            }

            if (isset($workflow["142"]["inputs"])) {
                $workflow["142"]["inputs"]["filename_prefix"] = "byGartyVideo";
            }

            $current_image_node = "142";
            goto EJECUTAR_COMFYUI;
        }
		
		// ====================================================================
        // --- 1.7. BLOQUE COGVIDEO X ---
        // ====================================================================
        if (strpos(strtolower($modelo_seguro), 'cogvideo') !== false) {

            $tiene_imagen = (!empty($init_image_base64) && $comfy_image_filename !== "none" && $init_image_base64 !== "TRAY_IMAGE_USED");

            // Calculamos los frames exactos: (N * 4) + 1
            $n = round(($video_frames - 1) / 4);
            $video_frames_cog = max(9, ($n * 4) + 1);

            $nombre_modelo_puro = basename($modelo_seguro);
            $modelo_lower = strtolower($nombre_modelo_puro);

            // 🛡️ MAPEO INTELIGENTE (Sin hardcodear en el frontend)
            // Kijai exige su string exacto, así que deducimos qué string necesita leyendo el archivo que el usuario haya seleccionado en la app
            $kijai_target = "THUDM/CogVideoX-5b-I2V"; // Fallback por defecto
            
            if (strpos($modelo_lower, '1.5') !== false || strpos($modelo_lower, '1_5') !== false) {
                $kijai_target = $tiene_imagen ? "kijai/CogVideoX-5b-1.5-I2V" : "kijai/CogVideoX-5b-1.5-T2V";
            } elseif (strpos($modelo_lower, 'fun') !== false) {
                $kijai_target = "kijai/CogVideoX-Fun-5b";
            } else {
                $kijai_target = $tiene_imagen ? "THUDM/CogVideoX-5b-I2V" : "THUDM/CogVideoX-5b";
            }

            if ($tiene_imagen) {
                $ruta_json = __DIR__ . '/../workflows/CogVideo_I2V.json';
            } else {
                $ruta_json = __DIR__ . '/../workflows/CogVideo_T2V.json';
            }

            $reemplazos = [
                '__SEED__' => $seed,
                '__WIDTH__' => $width,
                '__HEIGHT__' => $height,
                '__VIDEO_FRAMES__' => $video_frames_cog,
                '__FPS__' => $video_fps,
                '__STEPS__' => $steps,
                '__CFG__' => $cfg,
                '__MODELO_KIJAI__' => $kijai_target,
                '__PROMPT_POSITIVO__' => $posPrompt,
                '__PROMPT_NEGATIVO__' => $neg_prompt,
                '__INIT_IMAGE__' => $comfy_image_filename
            ];

            $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);

            // 👇 FORZAR GUARDADO EN LA RAÍZ SIN SUBCARPETAS 👇
            if (isset($workflow["44"]["inputs"])) {
                $workflow["44"]["inputs"]["filename_prefix"] = "byGartyVideo";
            }

		$current_image_node = "44"; 
            goto EJECUTAR_COMFYUI;
        }

        // ====================================================================
        // --- 1.8. BLOQUE HUNYUAN VIDEO 1.5 (T2V & I2V + AUDIO PRO) ---
        // ====================================================================
        if (strpos(strtolower($modelo_seguro), 'hunyuan') !== false) {

            $tiene_imagen_hy = (!empty($init_image_base64) && $comfy_image_filename !== "none" && $init_image_base64 !== "TRAY_IMAGE_USED");

            // Hunyuan exige frames en múltiplos de 4 + 1
            $n_hy = round(($video_frames - 1) / 4);
            $video_frames_hy = max(9, ($n_hy * 4) + 1);

            // Dimensiones divisibles por 16
            $width  = floor($width / 16) * 16;
            $height = floor($height / 16) * 16;

            $ruta_json = $tiene_imagen_hy 
                ? (__DIR__ . '/../workflows/Hunyuan_I2V.json') 
                : (__DIR__ . '/../workflows/Hunyuan_T2V.json');

            $reemplazos = [
                '__SEED__' => $seed,
                '__WIDTH__' => $width,
                '__HEIGHT__' => $height,
                '__VIDEO_FRAMES__' => $video_frames_hy,
                '__STEPS__' => $steps,
                '__CFG__' => $cfg,
                '__SAMPLER__' => $sampler,
                '__SCHEDULER__' => $scheduler,
                '__MODELO__' => $modelo_seguro,
                '__PROMPT_POSITIVO__' => $posPrompt,
                '__PROMPT_NEGATIVO__' => $neg_prompt,
                '__INIT_IMAGE__' => $comfy_image_filename
            ];

            $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);

            // 1. Soporte dinámico si el modelo Hunyuan es .gguf (Nodo 12)
            if (strpos(strtolower($modelo_seguro), '.gguf') !== false && isset($workflow["12"])) {
                $workflow["12"]["class_type"] = "UnetLoaderGGUF";
                unset($workflow["12"]["inputs"]["weight_dtype"]);
            }
			
			// 1.5. Soporte multi-LoRA dinámico para Hunyuan Video 1.5 (T2V e I2V)
            $id_loader_hy = isset($workflow["12"]) ? "12" : null;
            if ($id_loader_hy === null) {
                foreach ($workflow as $nid => $ndata) {
                    $ct = $ndata['class_type'] ?? '';
                    if (in_array($ct, ['UNETLoader', 'UnetLoaderGGUF'], true)) {
                        $id_loader_hy = (string)$nid;
                        break;
                    }
                }
            }

            if ($id_loader_hy !== null && empty($lora_metadata_list) && is_array($lora_names)) {
                $consumidores_modelo_hy = [];
                foreach ($workflow as $nid => $ndata) {
                    if (!empty($ndata['inputs']) && is_array($ndata['inputs'])) {
                        foreach ($ndata['inputs'] as $in_key => $in_val) {
                            if (is_array($in_val) && count($in_val) === 2 && (string)$in_val[0] === $id_loader_hy && intval($in_val[1]) === 0) {
                                $consumidores_modelo_hy[] = [$nid, $in_key];
                            }
                        }
                    }
                }

                $ultimo_nodo_modelo_hy = $id_loader_hy;
                $lora_idx_hy = 0;
                foreach ($lora_names as $index => $lname) {
                    $lname = trim($lname);
                    if (!empty($lname) && strtolower($lname) !== 'ninguno') {
                        $lstr = floatval($lora_strengths_high[$index] ?? 0.8);
                        $lora_metadata_list[] = basename($lname, '.safetensors') . " ($lstr)";

                        $lora_node_id = "700_hy_lora_" . $lora_idx_hy;
                        $workflow[$lora_node_id] = [
                            "inputs" => [
                                "lora_name" => $lname,
                                "strength_model" => $lstr,
                                "model" => [(string)$ultimo_nodo_modelo_hy, 0]
                            ],
                            "class_type" => "LoraLoaderModelOnly"
                        ];
                        $ultimo_nodo_modelo_hy = $lora_node_id;
                        $lora_idx_hy++;
                    }
                }

                if ($ultimo_nodo_modelo_hy !== $id_loader_hy) {
                    foreach ($consumidores_modelo_hy as [$target_nid, $target_input]) {
                        $workflow[$target_nid]['inputs'][$target_input] = [(string)$ultimo_nodo_modelo_hy, 0];
                    }
                }
            }

            // 2. Flow Shift personalizado si el usuario lo ajustó en el panel (Nodo 130 en I2V, 132 en T2V)
            if ($user_shift !== null) {
                if (isset($workflow["130"]["inputs"]["shift"])) $workflow["130"]["inputs"]["shift"] = $user_shift;
                if (isset($workflow["132"]["inputs"]["shift"])) $workflow["132"]["inputs"]["shift"] = $user_shift;
            }

            // 3. Sustituimos CreateVideo (101) y SaveVideo (102) por VHS_VideoCombine conectado al VAEDecode (8)
            // Esto evita el fallo de códec al final y habilita Audio Pro, Wav2Lip y ReActor
            unset($workflow["101"]);
            $workflow["102"] = [
                "inputs" => [
                    "frame_rate" => $video_fps,
                    "loop_count" => 0,
                    "filename_prefix" => "byGartyVideo",
                    "format" => "video/h264-mp4",
                    "pix_fmt" => "yuv420p",
                    "crf" => 19,
                    "save_metadata" => true,
                    "pingpong" => false,
                    "save_output" => true,
                    "images" => ["8", 0]
                ],
                "class_type" => "VHS_VideoCombine"
            ];

            // 4. Soporte Audio Pro / MP3 subido y Wav2Lip para Hunyuan Video
            $tiene_audio_pro_hy = (!empty($audioConfigPro) && !empty($audioConfigPro['sync_with_video']));
            $tiene_mp3_hy = ($comfy_audio_filename !== "none" && !empty($comfy_audio_filename));

            if ($tiene_audio_pro_hy || $tiene_mp3_hy) {
                $audio_hy_node = null;
                if ($tiene_audio_pro_hy) {
                    $guion_hy = !empty($audioConfigPro['prompt_text']) ? $audioConfigPro['prompt_text'] : $posPrompt;
                    $dur_hy = max(2.0, round($video_frames_hy / max(1, $video_fps), 1));
                    $audio_hy_node = inyectarNodosAudioPro(
                        $workflow, $audioConfigPro['engine'] ?? 'tts', $tts_engine_pro, $guion_hy,
                        $audioConfigPro['ref_file'] ?? '', $audioConfigPro['ref_text'] ?? '', $idioma_tts,
                        $tts_emotion_pro, $genero_pro, $edad_pro, floatval($audioConfigPro['speed'] ?? 1.0),
                        ($audioConfigPro['remove_silence'] ?? '1') === '1' || ($audioConfigPro['remove_silence'] ?? false) === true,
                        floatval($audioConfigPro['seconds'] ?? $dur_hy), 50, $pdo, $dur_hy
                    );
                } elseif ($tiene_mp3_hy) {
                    $workflow["1001_audio"] = ["inputs" => ["audio" => $comfy_audio_filename], "class_type" => "LoadAudio"];
                    $audio_hy_node = ["1001_audio", 0];
                }

                if ($audio_hy_node !== null) {
                    $workflow["102"]["inputs"]["audio"] = $audio_hy_node;

                    $usar_w2l_hy = filter_var($_POST['wav2lip'] ?? 'false', FILTER_VALIDATE_BOOLEAN) || (!empty($audioConfigPro['wav2lip']) && filter_var($audioConfigPro['wav2lip'], FILTER_VALIDATE_BOOLEAN));
                    $es_sfx_hy = ($tiene_audio_pro_hy && in_array(strtolower($audioConfigPro['engine'] ?? ''), ['sfx', 'foley']));
                    if ($usar_w2l_hy && !$es_sfx_hy) {
                        $workflow["1002_wav2lip"] = [
                            "inputs" => [
                                "mode" => "sequential",
                                "face_detect_batch" => 8,
                                "images" => ["8", 0],
                                "audio" => $audio_hy_node
                            ],
                            "class_type" => "Wav2Lip"
                        ];
                        $workflow["102"]["inputs"]["images"] = ["1002_wav2lip", 0];
                    }
                }
            }

           if ($tiene_imagen_hy && !empty($is_video)) {
             if ($video_mode_req === 'continue') {
                 // Protegemos CLIPVisionEncode (79): le pasamos solo el último frame (índice 4) del bloque de 5
                 if (isset($workflow["79"]["inputs"]["image"])) {
                     $workflow["79_last_frame"] = [
                         "inputs" => [
                             "image" => ["80", 0],
                             "batch_index" => 4,
                             "length" => 1
                         ],
                         "class_type" => "ImageFromBatch"
                     ];
                     $workflow["79"]["inputs"]["image"] = ["79_last_frame", 0];
                 }
                 $trim_overlap_frames = 5;
             } else {
                 // V2V completo en Hunyuan 1.5
                 $v2v_avail_frames = ($v2v_selected_frames > 0) ? $v2v_selected_frames : $v2v_source_info['frames'];
                 $frames_obj = ($v2v_avail_frames > 0) ? min(129, $v2v_avail_frames) : $video_frames_hy;
                 $n_v2v = max(1, intval(floor(($frames_obj - 1) / 4)));
                 $video_frames_hy = ($n_v2v * 4) + 1;
                 $v2v_frame_load_cap = $video_frames_hy;

                 $workflow["80_v2v_scale"] = [
                     "inputs" => ["upscale_method" => "bilinear", "width" => $width, "height" => $height, "crop" => "center", "image" => ["80", 0]],
                     "class_type" => "ImageScale"
                 ];
                 $workflow["80_v2v_enc"] = [
                     "inputs" => [
                         "pixels"           => ["80_v2v_scale", 0],
                         "vae"              => ["10", 0],
                         "tile_size"        => 512,
                         "overlap"          => 64,
                         "temporal_size"    => 64,
                         "temporal_overlap" => 8
                     ],
                     "class_type" => "VAEEncodeTiled"
                 ];
                 $workflow["129"]["inputs"]["positive"] = ["44", 0];
                 $workflow["129"]["inputs"]["negative"] = ["93", 0];
                 $workflow["125"]["inputs"]["latent_image"] = ["80_v2v_enc", 0];
                 $workflow["126"]["inputs"]["denoise"] = $v2v_denoise;
                 unset($workflow["78"], $workflow["79"], $workflow["81"]);

                 if (!$tiene_audio_pro_hy && !$tiene_mp3_hy) {
                     $workflow["102"]["inputs"]["audio"] = ["80", 2];
                 }
                 $meta_modo = 'Hunyuan 1.5 V2V (Denoise: ' . $v2v_denoise . ')';
             }
         }

         $current_image_node = "102";
         goto EJECUTAR_COMFYUI;
        }

        // ====================================================================
        // --- 2. BLOQUE WAN VIDEO ---
        // ====================================================================

        $high_noise_model = $model_path;
        
        $find_high = ['high_noise', 'HIGH_NOISE', 'High_Noise', 'High_noise', '_high_', '_HIGH_', '_High_', 'High.gguf', 'high.gguf', 'High.safetensors', 'high.safetensors'];
        $repl_low  = ['low_noise',  'LOW_NOISE',  'Low_Noise',  'Low_noise',  '_low_',  '_LOW_',  '_Low_',  'Low.gguf', 'low.gguf', 'Low.safetensors', 'low.safetensors'];
        
        $low_noise_model = str_replace($find_high, $repl_low, $model_path);
        $wan_vae = (strpos(strtolower($model_path), '5b') !== false) ? "Wan2.2_VAE.safetensors" : "wan_2.1_VAE.safetensors";

        // 1. Cargadores UNET y VAE
        if (strpos(strtolower($model_path), '.gguf') !== false) {
            $workflow["95"] = ["inputs" => ["unet_name" => $high_noise_model], "class_type" => "UnetLoaderGGUF"];
            $workflow["96"] = ["inputs" => ["unet_name" => $low_noise_model], "class_type" => "UnetLoaderGGUF"];
        } else {
            $workflow["95"] = ["inputs" => ["unet_name" => $high_noise_model, "weight_dtype" => "default"], "class_type" => "UNETLoader"];
            $workflow["96"] = ["inputs" => ["unet_name" => $low_noise_model, "weight_dtype" => "default"], "class_type" => "UNETLoader"];
        }

        $workflow["90"] = ["inputs" => ["vae_name" => $wan_vae], "class_type" => "VAELoader"];

        // 2. Cargador de Texto (Dinámico: GGUF o Safetensors según el modelo base)
        if (strpos(strtolower($model_path), '.gguf') !== false) {
            $workflow["84"] = [
                "inputs" => ["clip_name" => "umt5-xxl-encoder-Q5_K_M.gguf", "type" => "wan"], 
                "class_type" => "CLIPLoaderGGUF"
            ];
        } else {
            $workflow["84"] = [
                "inputs" => ["clip_name" => "umt5_xxl_fp8_e4m3fn_scaled.safetensors", "type" => "wan", "device" => "default"], 
                "class_type" => "CLIPLoader"
            ];
        }

        // 3. Inyección Inteligente de LoRAs
        $current_hn = ["95", 0];
        $current_ln = ["96", 0];
        $current_clip = ["84", 0];

        if (!empty($lora_names)) {
            $v_lora_id = 200;
            $processed_loras = []; 

            for ($j = 0; $j < count($lora_names); $j++) {
                if (in_array($j, $processed_loras)) continue;

                $lname = trim($lora_names[$j]);
                if (empty($lname)) continue;
                
                $lstr_high = floatval($lora_strengths_high[$j] ?? 0.8);
                $lstr_low = floatval($lora_strengths_low[$j] ?? $lstr_high);

                $is_high_by_name = preg_match('/(high_noise|_high_|High\.gguf|High\.safetensors)/i', $lname);
                $is_low_by_name  = preg_match('/(low_noise|_low_|Low\.gguf|Low\.safetensors)/i', $lname);

                $actual_high = $lname;
                $actual_low  = $lname;

                if ($is_high_by_name) {
                    $actual_low = str_replace($find_high, $repl_low, $lname);
                } elseif ($is_low_by_name) {
                    $actual_high = str_replace($repl_low, $find_high, $lname);
                }

                $prefix_parts = preg_split('/(high_noise|low_noise|_high_|_low_|High\.gguf|Low\.gguf)/i', $lname);
                $prefix = $prefix_parts[0] ?? ''; 

                if (($is_high_by_name || $is_low_by_name) && !empty($prefix)) {
                    for ($k = 0; $k < count($lora_names); $k++) {
                        if ($j === $k || in_array($k, $processed_loras)) continue;
                        
                        $lname2 = trim($lora_names[$k]);
                        if (empty($lname2)) continue;

                        $prefix_parts2 = preg_split('/(high_noise|low_noise|_high_|_low_|High\.gguf|Low\.gguf)/i', $lname2);
                        $prefix2 = $prefix_parts2[0] ?? '';

                        if ($prefix === $prefix2) {
                            $is_lname2_low = preg_match('/(low_noise|_low_|Low\.gguf|Low\.safetensors)/i', $lname2);
                            $is_lname2_high = preg_match('/(high_noise|_high_|High\.gguf|High\.safetensors)/i', $lname2);

                            if ($is_high_by_name && $is_lname2_low) {
                                $actual_low = $lname2;
                                $lstr_low = floatval($lora_strengths_high[$k] ?? $lstr_low);
                                $processed_loras[] = $k; 
                                break;
                            } elseif ($is_low_by_name && $is_lname2_high) {
                                $actual_high = $lname2;
                                $lstr_high = floatval($lora_strengths_high[$k] ?? $lstr_high);
                                $processed_loras[] = $k;
                                break;
                            }
                        }
                    }
                }

                $processed_loras[] = $j;

                $workflow[(string)$v_lora_id] = ["inputs" => ["lora_name" => $actual_high, "strength_model" => $lstr_high, "strength_clip" => $lstr_high, "model" => $current_hn, "clip" => $current_clip], "class_type" => "LoraLoader"];
                $current_hn = [(string)$v_lora_id, 0]; 
                $current_clip = [(string)$v_lora_id, 1]; 
                $v_lora_id++;

                $workflow[(string)$v_lora_id] = ["inputs" => ["lora_name" => $actual_low, "strength_model" => $lstr_low, "strength_clip" => 0.0, "model" => $current_ln, "clip" => $current_clip], "class_type" => "LoraLoader"];
                $current_ln = [(string)$v_lora_id, 0]; 
                $v_lora_id++;

                $nombre_h = basename($actual_high);
                $nombre_l = basename($actual_low);
                if ($nombre_h === $nombre_l) {
                    $lora_metadata_list[] = "$nombre_h (High: $lstr_high / Low: $lstr_low)";
                } else {
                    $lora_metadata_list[] = "$nombre_h ($lstr_high) + $nombre_l ($lstr_low)";
                }
            }
        }

        // 3. Text Encoders y Muestreo
        $wan_shift = ($user_shift !== null) ? $user_shift : 5.0; // Si el usuario lo cambió, lo usamos
        
        $workflow["93"] = ["inputs" => ["text" => $posPrompt, "clip" => $current_clip], "class_type" => "CLIPTextEncode"];
        $workflow["89"] = ["inputs" => ["text" => $neg_prompt, "clip" => $current_clip], "class_type" => "CLIPTextEncode"];
        $workflow["104"] = ["inputs" => ["shift" => $wan_shift, "model" => $current_hn], "class_type" => "ModelSamplingSD3"];
        $workflow["103"] = ["inputs" => ["shift" => $wan_shift, "model" => $current_ln], "class_type" => "ModelSamplingSD3"];

        // 4. Preparación del Latente Blindada (Truco de la imagen negra)
        $split_step = max(1, round($steps / 2));
        $latent_source = "";
        $positive_source = ["93", 0]; 
        $negative_source = ["89", 0]; 

        // ✅ PON ESTO EN SU LUGAR:
        if (!empty($comfy_image_filename) && $comfy_image_filename !== "none") {
            // Reutilizamos la imagen (de visor, bandeja o fotograma del tramo anterior) ya subida en el Paso 2
            $workflow["97"] = ["inputs" => ["image" => $comfy_image_filename, "upload" => "image"], "class_type" => "LoadImage"];
        } else {
            // TRUCO: Creamos una imagen negra al vuelo para T2V
            $workflow["97"] = ["inputs" => ["width" => $width, "height" => $height, "batch_size" => 1, "color" => 0], "class_type" => "EmptyImage"];
        }
        
        $workflow["97_scale"] = [
            "inputs" => ["upscale_method" => "bilinear", "width" => $width, "height" => $height, "crop" => "center", "image" => ["97", 0]], 
            "class_type" => "ImageScale"
        ];

        $n_wan = round(($video_frames - 1) / 4);
        $video_frames_wan = max(9, ($n_wan * 4) + 1);

        if (!empty($comfy_image_filename) && $comfy_image_filename !== "none" && $tiene_end_image) {
            $workflow["97_end"] = ["inputs" => ["image" => $comfy_end_image_filename, "upload" => "image"], "class_type" => "LoadImage"];
            $workflow["97_end_scale"] = [
                "inputs" => ["upscale_method" => "bilinear", "width" => $width, "height" => $height, "crop" => "center", "image" => ["97_end", 0]],
                "class_type" => "ImageScale"
            ];
            $workflow["98"] = [
                "inputs" => [
                    "width"       => $width,
                    "height"      => $height,
                    "length"      => $video_frames_wan,
                    "batch_size"  => 1,
                    "positive"    => ["93", 0],
                    "negative"    => ["89", 0],
                    "vae"         => ["90", 0],
                    "start_image" => ["97_scale", 0],
                    "end_image"   => ["97_end_scale", 0]
                ],
                "class_type" => "WanFirstLastFrameToVideo"
            ];
        } else {
            $workflow["98"] = [
                "inputs" => ["width" => $width, "height" => $height, "length" => $video_frames_wan, "batch_size" => 1, "positive" => ["93", 0], "negative" => ["89", 0], "vae" => ["90", 0], "start_image" => ["97_scale", 0]],
                "class_type" => "WanImageToVideo"
            ];
        }
        
        $positive_source = ["98", 0];
        $negative_source = ["98", 1];
        $latent_source = ["98", 2];

        // 5. El Corazón de Wan: Doble KSampler
        $workflow["86"] = [
            "inputs" => ["add_noise" => "enable", "noise_seed" => $seed, "steps" => $steps, "cfg" => $cfg, "sampler_name" => $sampler, "scheduler" => $scheduler, "start_at_step" => 0, "end_at_step" => $split_step, "return_with_leftover_noise" => "enable", "model" => ["104", 0], "positive" => $positive_source, "negative" => $negative_source, "latent_image" => $latent_source],
            "class_type" => "KSamplerAdvanced"
        ];
        
        $workflow["85"] = [
            "inputs" => ["add_noise" => "disable", "noise_seed" => $seed, "steps" => $steps, "cfg" => $cfg, "sampler_name" => $sampler, "scheduler" => $scheduler, "start_at_step" => $split_step, "end_at_step" => $steps, "return_with_leftover_noise" => "disable", "model" => ["103", 0], "positive" => $positive_source, "negative" => $negative_source, "latent_image" => ["86", 0]],
            "class_type" => "KSamplerAdvanced"
        ];

        // 6. Decodificador y Salida Dinámica (MP4 por defecto para máxima estabilidad en vídeos largos y con audio)
            $workflow["87"] = ["inputs" => ["samples" => ["85", 0], "vae" => ["90", 0]], "class_type" => "VAEDecode"];
            
            $video_format = $_POST['video_format'] ?? 'video/h264-mp4';
            if (!empty($_POST['is_tramo']) || !empty($previous_video) || !empty($is_video)) {
                $video_format = 'video/h264-mp4';
            }
            
            $tiene_audio = ($comfy_audio_filename !== "none" && !empty($comfy_audio_filename));
            $audioConfigPro = !empty($_POST['audio_params']) ? json_decode($_POST['audio_params'], true) : false;
            $tiene_audio_pro = ($audioConfigPro && !empty($audioConfigPro['sync_with_video']));

            if ($video_format === 'video/h264-mp4' || $tiene_audio || $tiene_audio_pro) {
                
                $workflow["99"] = [
                    "inputs" => [
                        "frame_rate" => $video_fps,
                        "loop_count" => 0,
                        "filename_prefix" => "byGartyVideo",
                        "format" => "video/h264-mp4", 
                        "pix_fmt" => "yuv420p", 
                        "crf" => 19,                
                        "save_metadata" => true,
                        "pingpong" => false,
                        "save_output" => true,
                        "images" => ["87", 0]
                    ],
                    "class_type" => "VHS_VideoCombine"
                ];

                $audio_source_node = null;

                if ($tiene_audio_pro) {
                    $guion_locutar = !empty($audioConfigPro['prompt_text']) ? $audioConfigPro['prompt_text'] : $posPrompt;
                    $dur_wan = max(2.0, round($video_frames / max(1, $video_fps), 1));
                    $audio_source_node = inyectarNodosAudioPro(
                        $workflow, $audioConfigPro['engine'] ?? 'tts', $tts_engine_pro, $guion_locutar,
                        $audioConfigPro['ref_file'] ?? '', $audioConfigPro['ref_text'] ?? '', $idioma_tts,
                        $tts_emotion_pro, $genero_pro, $edad_pro, floatval($audioConfigPro['speed'] ?? 1.0),
                        ($audioConfigPro['remove_silence'] ?? '1') === '1' || ($audioConfigPro['remove_silence'] ?? false) === true,
                        floatval($audioConfigPro['seconds'] ?? $dur_wan), 50, $pdo, $dur_wan
                    );
                } elseif ($tiene_audio) {
                    $workflow["1001_audio"] = [
                        "inputs" => ["audio" => $comfy_audio_filename],
                        "class_type" => "LoadAudio"
                    ];
                    $audio_source_node = ["1001_audio", 0];
                }

                if ($audio_source_node !== null) {
                    // Wav2Lip solo si el usuario marcó explícitamente Wav2Lip
                    $usar_wav2lip_clasico = filter_var($_POST['wav2lip'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
                    $usar_wav2lip_pro = (!empty($audioConfigPro['wav2lip']) && filter_var($audioConfigPro['wav2lip'], FILTER_VALIDATE_BOOLEAN));
                    $usar_wav2lip = ($usar_wav2lip_clasico || $usar_wav2lip_pro);
                    
                    $es_sfx = ($tiene_audio_pro && isset($audioConfigPro['engine']) && in_array(strtolower($audioConfigPro['engine']), ['sfx', 'foley']));

                    if ($usar_wav2lip && !$es_sfx) {
                        $workflow["1002_wav2lip"] = [
                            "inputs" => [
                                "mode" => "sequential",       
                                "face_detect_batch" => 8,     
                                "images" => ["87", 0],
                                "audio" => $audio_source_node                      
                            ],
                            "class_type" => "Wav2Lip"
                        ];
                        
                        $workflow["99"]["inputs"]["images"] = ["1002_wav2lip", 0]; 
                        // Conservamos $video_fps original para que los fotogramas de Wan no vayan a cámara rápida
                        $workflow["99"]["inputs"]["frame_rate"] = $video_fps;
                    }

                    $workflow["99"]["inputs"]["audio"] = $audio_source_node;
                    $workflow["99"]["inputs"]["format"] = "video/h264-mp4";
                }
                
            } else {
                $workflow["99"] = [
                    "inputs" => ["filename_prefix" => "byGartyVideo", "fps" => $video_fps, "lossless" => false, "quality" => 95, "method" => "default", "images" => ["87", 0]],
                    "class_type" => "SaveAnimatedWEBP"
                ];
            }

            if (!empty($comfy_image_filename) && $comfy_image_filename !== "none" && !empty($is_video)) {
             if ($video_mode_req === 'continue') {
                 $trim_overlap_frames = 5;
             } else {
                 // V2V completo en Wan Vídeo (con reparto exacto entre High-Noise 86 y Low-Noise 85)
                 $v2v_avail_frames = ($v2v_selected_frames > 0) ? $v2v_selected_frames : $v2v_source_info['frames'];
                 $frames_obj = ($v2v_avail_frames > 0) ? min(129, $v2v_avail_frames) : $video_frames_wan;
                 $n_v2v = max(1, intval(floor(($frames_obj - 1) / 4)));
                 $video_frames_wan = ($n_v2v * 4) + 1;
                 $v2v_frame_load_cap = $video_frames_wan;

                 $workflow["98_v2v_enc"] = [
                     "inputs" => [
                         "pixels"           => ["97_scale", 0],
                         "vae"              => ["90", 0],
                         "tile_size"        => 512,
                         "overlap"          => 64,
                         "temporal_size"    => 64,
                         "temporal_overlap" => 8
                     ],
                     "class_type" => "VAEEncodeTiled"
                 ];
                 unset($workflow["98"]);

                 $start_step_wan = max(0, min($steps - 1, intval(round($steps * (1.0 - $v2v_denoise)))));
                 if ($start_step_wan >= $split_step) {
                     unset($workflow["86"]);
                     $workflow["85"]["inputs"]["add_noise"] = "enable";
                     $workflow["85"]["inputs"]["start_at_step"] = $start_step_wan;
                     $workflow["85"]["inputs"]["positive"] = ["93", 0];
                     $workflow["85"]["inputs"]["negative"] = ["89", 0];
                     $workflow["85"]["inputs"]["latent_image"] = ["98_v2v_enc", 0];
                 } else {
                     $workflow["86"]["inputs"]["start_at_step"] = $start_step_wan;
                     $workflow["86"]["inputs"]["positive"] = ["93", 0];
                     $workflow["86"]["inputs"]["negative"] = ["89", 0];
                     $workflow["86"]["inputs"]["latent_image"] = ["98_v2v_enc", 0];
                     $workflow["85"]["inputs"]["positive"] = ["93", 0];
                     $workflow["85"]["inputs"]["negative"] = ["89", 0];
                 }

                 if (!isset($workflow["99"]["inputs"]["audio"])) {
                     $workflow["99"]["inputs"]["audio"] = ["97", 2];
                 }
                 $meta_modo = 'Wan V2V (Denoise: ' . $v2v_denoise . ')';
             }
         }

         $current_image_node = "99";
         goto EJECUTAR_COMFYUI;
    }
    
    // ==============================================================================
    // --- TUBERÍA EXCLUSIVA: MODO PURO FACESWAP (BYPASS KSAMPLER) ---
    // ==============================================================================
    if ($reactor_enabled === 'true' && $pure_faceswap && !empty($init_image_base64) && (!empty($reactor_image_base64) || !empty($reactor_saved_face))) {
        // 1. Subimos la imagen original (Base/Destino)
        $tmp_base = sys_get_temp_dir() . '/base_' . uniqid() . '.png';
        file_put_contents($tmp_base, base64_decode($init_image_base64));
        $cfile_base = function_exists('curl_file_create') ? curl_file_create($tmp_base, 'image/png', 'base.png') : '@' . realpath($tmp_base);
        $ch_base = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_base, CURLOPT_POST, true); curl_setopt($ch_base, CURLOPT_POSTFIELDS, ['image' => $cfile_base]); curl_setopt($ch_base, CURLOPT_RETURNTRANSFER, true);
        $res_base = json_decode(curl_exec($ch_base), true);
        @unlink($tmp_base);

        if (isset($res_base['name'])) {
            // ELIMINAMOS $use_adetailer = false; para permitir que ADetailer trabaje
            $pure_faceswap_ran = true;     // Bandera para no duplicar ReActor abajo
            $es_modo_puro_activo = true;   // Bandera para avisar a ADetailer
            
            $workflow["10"] = ["inputs" => ["image" => $res_base['name'], "upload" => "image"], "class_type" => "LoadImage"];

            // 2. Lógica Híbrida: ¿Foto temporal o modelo .safetensors guardado?
            $es_modelo_guardado = false;
            
            if (!empty($reactor_saved_face)) {
                $workflow["11"] = [
                    "inputs" => ["face_model" => $reactor_saved_face], 
                    "class_type" => "ReActorLoadFaceModel"
                ];
                $es_modelo_guardado = true;
            } else {
                $tmp_face = sys_get_temp_dir() . '/face_' . uniqid() . '.png';
                file_put_contents($tmp_face, base64_decode($reactor_image_base64));
                $cfile_face = function_exists('curl_file_create') ? curl_file_create($tmp_face, 'image/png', 'face.png') : '@' . realpath($tmp_face);
                $ch_face = curl_init(COMFY_URL . '/upload/image');
                curl_setopt($ch_face, CURLOPT_POST, true); curl_setopt($ch_face, CURLOPT_POSTFIELDS, ['image' => $cfile_face]); curl_setopt($ch_face, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch_face, CURLOPT_TIMEOUT, 30);
                $res_face = json_decode(curl_exec($ch_face), true);
                @unlink($tmp_face);
                
                if (!isset($res_face['name'])) {
                    echo json_encode(['error' => __('err_faceswap_upload')]); exit();
                }
                $workflow["11"] = ["inputs" => ["image" => $res_face['name'], "upload" => "image"], "class_type" => "LoadImage"];
            }
            
            // 3. Nodo de ReActor Adaptativo (Limpio para >= 0.5.1)
            $inputs_reactor = [ 
                "enabled" => true,  
                "swap_model" => $reactor_swap_model,  
                "facedetection" => $reactor_detector,
                "face_restore_model" => $reactor_restore_model,
                "face_restore_visibility" => $reactor_visibility,
                "codeformer_weight" => $reactor_fidelity,
                "detect_gender_input" => $reactor_gender,
                "detect_gender_source" => "no", 
                "input_faces_index" => $reactor_target_index,
                "source_faces_index" => $reactor_source_index,
                "console_log_level" => 1, 
                "input_image" => ["10", 0]
            ];
            
            // 👇 El enrutamiento PERFECTO (Sin enviar textos trampa a Python) 👇
            if ($es_modelo_guardado) {
                $inputs_reactor["face_model"] = ["11", 0];
            } else {
                $inputs_reactor["source_image"] = ["11", 0];
            }

            // A) Si el usuario eligió un Peso menor al 100%, intercalamos ReActorSetWeight
            if ($reactor_weight !== "100%" && !empty($reactor_weight)) {
                $inputs_weight = [
                    "input_image" => $inputs_reactor["input_image"],
                    "faceswap_weight" => $reactor_weight
                ];
                if ($es_modelo_guardado) {
                    $inputs_weight["face_model"] = $inputs_reactor["face_model"];
                } else {
                    $inputs_weight["source_image"] = $inputs_reactor["source_image"];
                }
                $workflow["100_set_weight"] = [
                    "inputs" => $inputs_weight,
                    "class_type" => "ReActorSetWeight"
                ];
                $inputs_reactor["input_image"] = ["100_set_weight", 0];
                $inputs_reactor["face_model"]  = ["100_set_weight", 1];
                unset($inputs_reactor["source_image"]);
            }

            // B) Si el usuario activó Face Boost y hay un modelo de restauración activo
            if ($reactor_face_boost && $reactor_restore_model !== "none") {
                $workflow["100_face_boost"] = [
                    "inputs" => [
                        "enabled" => true,
                        "boost_model" => $reactor_restore_model,
                        "interpolation" => "Bicubic",
                        "visibility" => $reactor_visibility,
                        "codeformer_weight" => $reactor_fidelity,
                        "restore_with_main_after" => false
                    ],
                    "class_type" => "ReActorFaceBoost"
                ];
                $inputs_reactor["face_boost"] = ["100_face_boost", 0];
            }

            $workflow["101"] = [ 
                "inputs" => $inputs_reactor, 
                "class_type" => "ReActorFaceSwap" 
            ];

            $salida_final_reactor = ["101", 0];

            // C) Si el usuario eligió un filtro LUT (.cube) O activó el Grano de Película (> 0)
            $tiene_lut = (!empty($reactor_lut) && strtolower($reactor_lut) !== "none");
            if ($tiene_lut || $reactor_grain > 0.0) {
                $workflow["102_lut"] = [
                    "inputs" => [
                        "enabled" => true,
                        "intensity" => 1.0,
                        "lut_file" => $tiene_lut ? $reactor_lut : "none",
                        "lut_gamma_correction" => true,
                        "lut_strength" => $tiene_lut ? $reactor_lut_strength : 0.0,
                        // Corrección de Color (Neutro)
                        "cc_temperature" => 0.0,
                        "cc_hue" => 0.0,
                        "cc_brightness" => 0.0,
                        "cc_contrast" => 0.0,
                        "cc_saturation" => 0.0,
                        "cc_gamma" => 1.0,
                        // Efecto HDR (Apagado = 0.0)
                        "hdr_intensity" => 0.0,
                        "hdr_shadow_intensity" => 0.0,
                        "hdr_highlight_intensity" => 0.0,
                        "hdr_gamma" => 1.0,
                        "hdr_contrast" => 0.0,
                        "hdr_enhance_color" => 0.0,
                        // Grano de Película y Lente
                        "film_grain_method" => "fast",
                        "film_grain_power" => $reactor_grain,
                        "film_grain_scale" => 0.7, // 0.7 hace el grano más fino y fotográfico que 1.0
                        "film_grain_sat" => 0.3,   // Un poco menos de saturación en el grano evita motas de colores
                        "film_grain_shadows" => 0.2,
                        "film_grain_highs" => 0.2,
                        "film_blur_strength" => 0,
                        "film_focal_depth" => 0.5,
                        "film_focus_spread" => 0.5,
                        "film_vignette_intensity" => 0.0,
                        "image" => $salida_final_reactor
                    ],
                    "class_type" => "ReActorCinematicEnhancer"
                ];
                $salida_final_reactor = ["102_lut", 0];
            }

            $workflow["9"] = [ "inputs" => ["images" => $salida_final_reactor], "class_type" => "PreviewImage" ];
            goto EJECUTAR_COMFYUI; 
        } else {
            echo json_encode(['error' => __('err_faceswap_upload')]);
            exit();
        }
    }
    
    // ==============================================================================
    // --- NUEVO: TUBERÍA EXCLUSIVA MODO PURO COLOREADO (DDColor) ---
    // ==============================================================================
    if ($ddcolor_enabled && $pure_ddcolor && !empty($init_image_base64)) {
        // 1. Subimos la imagen en B/N al servidor temporal de ComfyUI
        $tmp_dd = sys_get_temp_dir() . '/init_dd_' . uniqid() . '.png';
        file_put_contents($tmp_dd, base64_decode($init_image_base64));
        $cfile_dd = function_exists('curl_file_create') ? curl_file_create($tmp_dd, 'image/png', 'init_dd.png') : '@' . realpath($tmp_dd);
        
        $ch_up = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_up, CURLOPT_POST, true); 
        curl_setopt($ch_up, CURLOPT_POSTFIELDS, ['image' => $cfile_dd]); 
        curl_setopt($ch_up, CURLOPT_RETURNTRANSFER, true);
        $res_up = json_decode(curl_exec($ch_up), true); 
        @unlink($tmp_dd);

        if (isset($res_up['name'])) {
            // 2. Cargamos la imagen en el nodo de entrada
            $workflow["10"] = [
                "inputs" => ["image" => $res_up['name'], "upload" => "image"], 
                "class_type" => "LoadImage"
            ];

            // 3. Aplicamos el modelo neural DDColor (Sintaxis exacta de tu nodo)
            $workflow["501"] = [
                "inputs" => [
                    "image" => ["10", 0],
                    "model_input_size" => 512,
                    "checkpoint" => $ddcolor_model 
                ], 
                "class_type" => "DDColor_Colorize" 
            ];

            // 4. Salida directa al visor
            $workflow["9"] = [
                "inputs" => [
                    "filename_prefix" => "byGarty_DDColor", 
                    "images" => ["501", 0]
                ], 
                "class_type" => "SaveImage" 
            ];
            
            // Bypass total del KSampler, vamos directos a la ejecución
            goto EJECUTAR_COMFYUI; 
        } else {
            echo json_encode(['error' => __('err_ddcolor_upload') ?? 'Error subiendo la imagen para colorear.']);
            exit();
        }
    }
    
	// ==============================================================================
    // --- NUEVO: TUBERÍA EXCLUSIVA BORRADO MÁGICO (LaMa Remover - Faxuan Cai) ---
    // ==============================================================================
    if ($lama_enabled) {
        if (empty($_POST['init_image']) || empty($_POST['mask_data'])) {
            echo json_encode(['error' => __('err_lama_no_mask') ?? 'Pinta con el pincel sobre la imagen la zona que quieres borrar con LaMa.']);
            exit();
        }
        
        // 0.1 SUBIR IMAGEN BASE A LA API DE COMFYUI
        $tmp_img = sys_get_temp_dir() . '/lama_init_' . uniqid() . '.png';
        file_put_contents($tmp_img, base64_decode($_POST['init_image']));
        $cfile_img = function_exists('curl_file_create') ? curl_file_create($tmp_img, 'image/png', 'lama_init.png') : '@' . realpath($tmp_img);
        
        $ch_img = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_img, CURLOPT_POST, true); 
        curl_setopt($ch_img, CURLOPT_POSTFIELDS, ['image' => $cfile_img]); 
        curl_setopt($ch_img, CURLOPT_RETURNTRANSFER, true);
        $res_img = json_decode(curl_exec($ch_img), true); 
        @unlink($tmp_img);

        // 0.2 SUBIR MÁSCARA ROJA A LA API DE COMFYUI
        $tmp_mask = sys_get_temp_dir() . '/lama_mask_' . uniqid() . '.png';
        file_put_contents($tmp_mask, base64_decode($_POST['mask_data']));
        $cfile_mask = function_exists('curl_file_create') ? curl_file_create($tmp_mask, 'image/png', 'lama_mask.png') : '@' . realpath($tmp_mask);
        
        $ch_mask = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_mask, CURLOPT_POST, true); 
        curl_setopt($ch_mask, CURLOPT_POSTFIELDS, ['image' => $cfile_mask]); 
        curl_setopt($ch_mask, CURLOPT_RETURNTRANSFER, true);
        $res_mask = json_decode(curl_exec($ch_mask), true); 
        @unlink($tmp_mask);

        // Si ComfyUI nos devuelve el OK de que ha recibido las imágenes
        if (isset($res_img['name']) && isset($res_mask['name'])) {
            
            // 1. Cargar imagen base devuelta por la API (Nodo 10)
            $workflow["10"] = [
                "inputs" => ["image" => $res_img['name'], "upload" => "image"], 
                "class_type" => "LoadImage"
            ];
            
            // 2. Cargar máscara roja devuelta por la API (Nodo 11)
            $workflow["11"] = [
                "inputs" => ["image" => $res_mask['name'], "channel" => "red"], 
                "class_type" => "LoadImageMask"
            ];

            // 3. Nodo neural de borrado mágico LaMa (Sintaxis Faxuan Cai)
            $workflow["502"] = [
                "inputs" => [
                    "images" => ["10", 0],
                    "masks" => ["11", 0],
                    "invert_mask" => false,
                    "mask_threshold" => 0,
                    "gaussblur_radius" => intval($_POST['mask_blur'] ?? 4)
                ],
                "class_type" => "LamaRemover"
            ];

            // 4. Salida directa al visor (Preview)
            $workflow["9"] = [
                "inputs" => ["images" => ["502", 0]],
                "class_type" => "PreviewImage"
            ];

            goto EJECUTAR_COMFYUI;
            
        } else {
            echo json_encode(['error' => __('err_lama_upload') ?? 'Error al transferir las imágenes a la GPU para el Borrado Mágico.']);
            exit();
        }
    }
	
	// ==============================================================================
    // --- INTERCEPCIÓN: MODO ILUMINACIÓN NEURAL (IC-Light KIJAI - DEFINITIVO) ---
    // ==============================================================================
    if ($iclight_enabled && !empty($init_image_base64)) {
        
        // 1. Lógica de herencia para el prompt de luz
        $prompt_iluminacion = !empty($iclight_prompt_panel) ? $iclight_prompt_panel : ($posPrompt ?? '');
        if (empty(trim($prompt_iluminacion))) {
            $prompt_iluminacion = "detailed cinematic lighting, realistic shadows, ambient illumination, 8k resolution, photorealistic";
        }

        $dir_limpia = strtolower(str_replace(' Light', '', $iclight_direction));
        if ($dir_limpia === 'detail / ambient') $dir_limpia = 'ambient';
        $prompt_iluminacion = "light from " . $dir_limpia . ", " . $prompt_iluminacion;

        // 2. Subimos la imagen base (Foreground) a la API de ComfyUI
        $tmp_ic = sys_get_temp_dir() . '/init_ic_' . uniqid() . '.png';
        file_put_contents($tmp_ic, base64_decode($init_image_base64));
        $cfile_ic = function_exists('curl_file_create') ? curl_file_create($tmp_ic, 'image/png', 'init_ic.png') : '@' . realpath($tmp_ic);
        
        $ch_up = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_up, CURLOPT_POST, true); 
        curl_setopt($ch_up, CURLOPT_POSTFIELDS, ['image' => $cfile_ic]); 
        curl_setopt($ch_up, CURLOPT_RETURNTRANSFER, true);
        $res_up = json_decode(curl_exec($ch_up), true); 
        @unlink($tmp_ic);

        // 2.5. Subimos la imagen de Fondo (Background) si el usuario seleccionó FBC
        $res_bg_name = null;
        if ($iclight_model_type === 'fbc' && !empty($iclight_bg_base64)) {
            $tmp_bg = sys_get_temp_dir() . '/bg_ic_' . uniqid() . '.png';
            file_put_contents($tmp_bg, base64_decode($iclight_bg_base64));
            $cfile_bg = function_exists('curl_file_create') ? curl_file_create($tmp_bg, 'image/png', 'bg_ic.png') : '@' . realpath($tmp_bg);
            
            $ch_bg = curl_init(COMFY_URL . '/upload/image');
            curl_setopt($ch_bg, CURLOPT_POST, true); 
            curl_setopt($ch_bg, CURLOPT_POSTFIELDS, ['image' => $cfile_bg]); 
            curl_setopt($ch_bg, CURLOPT_RETURNTRANSFER, true);
            $res_bg = json_decode(curl_exec($ch_bg), true); 
            @unlink($tmp_bg);
            if (isset($res_bg['name'])) {
                $res_bg_name = $res_bg['name'];
            }
        }

        if (isset($res_up['name'])) {
            // 3. Cargamos la imagen subida en el nodo 10 (Foreground)
            $workflow["10"] = [
                "inputs" => ["image" => $res_up['name'], "upload" => "image"], 
                "class_type" => "LoadImage"
            ];

            // 4. Cargamos tu modelo base SD1.5 seleccionado en la web (Nodo 4)
            $workflow["4"] = [
                "inputs" => ["ckpt_name" => $model_path], 
                "class_type" => "CheckpointLoaderSimple"
            ];

            // 4.5. Convertimos la imagen a LATENTE usando el VAE del modelo base
            $workflow["10_latent"] = [
                "inputs" => [
                    "pixels" => ["10", 0],
                    "vae" => ["4", 2]
                ],
                "class_type" => "VAEEncode"
            ];

            // 5. Cargador de UNET de Kijai Dinámico
            $ic_model_name = "iclight_sd15_fc.safetensors";
            if ($iclight_model_type === 'fcon') $ic_model_name = "iclight_sd15_fcon.safetensors";
            elseif ($iclight_model_type === 'fbc') $ic_model_name = "iclight_sd15_fbc.safetensors";

            $workflow["11"] = [
                "inputs" => [
                    "model" => ["4", 0], // UNET base del Checkpoint
                    "model_path" => $ic_model_name 
                ], 
                "class_type" => "LoadAndApplyICLightUnet"
            ];

            // 6. Text Encoders (Usando el CLIP del modelo base: Nodo 4, salida 1)
            $workflow["12"] = ["inputs" => ["text" => $prompt_iluminacion, "clip" => ["4", 1]], "class_type" => "CLIPTextEncode"];
            $workflow["16"] = ["inputs" => ["text" => $neg_prompt, "clip" => ["4", 1]], "class_type" => "CLIPTextEncode"];

            // 6.5. Captura de la fuerza de la luz (Multiplicador) desde el panel
            $iclight_mult = isset($_POST['iclight_multiplier']) ? floatval($_POST['iclight_multiplier']) : 0.18;

            // 7. El Nodo Mágico de Kijai: IC-Light Conditioning
            $cond_inputs = [
                "positive" => ["12", 0],
                "negative" => ["16", 0],
                "vae" => ["4", 2],
                "foreground" => ["10_latent", 0], // Imagen latente
                "multiplier" => $iclight_mult 
            ];

            // Si es FBC y tenemos fondo, lo procesamos para que coincida en tamaño y lo inyectamos
            if ($iclight_model_type === 'fbc' && $res_bg_name) {
                // Cargamos el fondo
                $workflow["10_bg"] = [
                    "inputs" => ["image" => $res_bg_name, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                // Obtenemos el tamaño de la imagen principal
                $workflow["10_size"] = [
                    "inputs" => ["image" => ["10", 0]],
                    "class_type" => "GetImageSize"
                ];
                // Escalamos el fondo al tamaño exacto de la imagen principal para evitar error de tensores
                $workflow["10_bg_scale"] = [
                    "inputs" => [
                        "upscale_method" => "bicubic", 
                        "width" => ["10_size", 0], 
                        "height" => ["10_size", 1], 
                        "crop" => "center", 
                        "image" => ["10_bg", 0]
                    ],
                    "class_type" => "ImageScale"
                ];
                // Convertimos el fondo escalado a latente
                $workflow["10_bg_latent"] = [
                    "inputs" => [
                        "pixels" => ["10_bg_scale", 0],
                        "vae" => ["4", 2]
                    ],
                    "class_type" => "VAEEncode"
                ];
                $cond_inputs["opt_background"] = ["10_bg_latent", 0];
            }

            $workflow["17"] = [
                "inputs" => $cond_inputs,
                "class_type" => "ICLightConditioning"
            ];

            // 8. KSampler
            $workflow["19"] = [
                "inputs" => [
                    "seed" => $seed,
                    "steps" => intval($steps ?? 25),
                    "cfg" => floatval($cfg ?? 2.0),
                    "sampler_name" => $sampler,
                    "scheduler" => $scheduler,
                    "denoise" => 1.0,
                    "model" => ["11", 0],        
                    "positive" => ["17", 0],    
                    "negative" => ["17", 1],    
                    "latent_image" => ["17", 2] 
                ],
                "class_type" => "KSampler"
            ];

            // 9. VAEDecode: Traduce el latente del KSampler a píxeles visibles
            $workflow["20"] = [
                "inputs" => [
                    "samples" => ["19", 0],
                    "vae" => ["4", 2]
                ],
                "class_type" => "VAEDecode"
            ];

            // 10. Salida directa al visor
            $workflow["21"] = [
                "inputs" => [
                    "filename_prefix" => "byGarty_ICLight_", 
                    "images" => ["20", 0]
                ], 
                "class_type" => "SaveImage" 
            ];
            
            goto EJECUTAR_COMFYUI; 
        } else {
            echo json_encode(['error' => __('err_iclight_upload') ?? 'Error subiendo la imagen para iluminación neural.']);
            exit();
        }
    }

    // ==============================================================================
    // --- TUBERÍA EXCLUSIVA: MODO PURO ADETAILER (RESTAURACIÓN DE ROSTROS) ---
    // ==============================================================================
    $pure_adetailer = filter_var($_POST['pure_adetailer'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

    if ($use_adetailer && $pure_adetailer && !empty($init_image_base64)) {
        // 1. Subimos la imagen base al servidor de ComfyUI
        $tmp_file = sys_get_temp_dir() . '/init_ad_' . uniqid() . '.png';
        file_put_contents($tmp_file, base64_decode($init_image_base64));
        $cfile = function_exists('curl_file_create') ? curl_file_create($tmp_file, 'image/png', 'init_ad.png') : '@' . realpath($tmp_file);
        
        $ch_up = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_up, CURLOPT_POST, true);
        curl_setopt($ch_up, CURLOPT_POSTFIELDS, ['image' => $cfile]);
        curl_setopt($ch_up, CURLOPT_RETURNTRANSFER, true);
        $res_up = json_decode(curl_exec($ch_up), true);
        @unlink($tmp_file);

        if (isset($res_up['name'])) {
            // 2. Cargamos la imagen y el detector YOLO
            $workflow["10"] = ["inputs" => ["image" => $res_up['name'], "upload" => "image"], "class_type" => "LoadImage"];
            $workflow["900"] = ["inputs" => ["model_name" => $adetailer_model], "class_type" => "UltralyticsDetectorProvider"];

            // 3. Selección Inteligente del Modelo de Restauración
            $modelo_restauracion = $model_path;
            $usando_refiner_puro = false;
            
            // Si el modelo activo es un DiT avanzado o carece de CLIP integrado (como Krea-2),
            // delegamos la restauración facial a un modelo rápido y robusto (SD1.5 / SDXL)
            if ($is_flux || $is_chroma || $is_krea2 || $is_qwen || $is_zimage || $is_hunyuan || $is_hidream || $is_anima || $is_moss || $is_fibo2 || $is_seedvr2 || $is_minimax || !modeloTieneClipIntegrado($model_path)) {
                $usando_refiner_puro = true;	
                $stmt_ref = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE categoria = 'sys_refiner' LIMIT 1");
                $row_ref = $stmt_ref->fetch();
                
                if ($row_ref && !empty(trim($row_ref['nombre_archivo']))) {
                    $modelo_restauracion = trim($row_ref['nombre_archivo']);
                } else {
                    // Fallback: Si no hay refiner explícito, busca cualquier SD1.5 o SDXL
                    $stmt_auto = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE categoria IN ('sd15', 'sdxl') OR (nombre_archivo NOT LIKE '%flux%' AND nombre_archivo NOT LIKE '%chroma%') LIMIT 1");
                    $row_auto = $stmt_auto->fetch();
                    if ($row_auto) {
                        $modelo_restauracion = $row_auto['nombre_archivo'];
                    } else {
                        echo json_encode(['error' => __('err_pure_mode_refiner')]);
                        exit();
                    }
                }
            }

            $workflow["4"] = [
                "inputs" => ["ckpt_name" => $modelo_restauracion], 
                "class_type" => "CheckpointLoaderSimple"
            ];
            
            // 4. Prompts específicos y dinámicos según el modelo de detección elegido
            if (!empty(trim($posPrompt))) {
                $ad_pos_prompt = $posPrompt;
            } else {
                $ad_model_low = strtolower($adetailer_model);
                if (strpos($ad_model_low, 'hand') !== false) {
                    $ad_pos_prompt = "high quality, detailed hand, realistic proportions, flawless, 8k";
                } elseif (strpos($ad_model_low, 'person') !== false || strpos($ad_model_low, 'body') !== false) {
                    $ad_pos_prompt = "high quality, highly detailed person, realistic human body, masterpiece, 8k";
                } else {
                    $ad_pos_prompt = "high quality, highly detailed face, sharp focus, detailed eyes, 8k";
                }
            }
            $workflow["6"] = ["inputs" => ["text" => $ad_pos_prompt, "clip" => ["4", 1]], "class_type" => "CLIPTextEncode"];
            $workflow["7"] = ["inputs" => ["text" => $neg_prompt, "clip" => ["4", 1]], "class_type" => "CLIPTextEncode"];

            // 5. Aplicamos FaceDetailer con el diccionario 100% completo (Impact Pack)
            $workflow["901"] = [
                "inputs" => [
                    "guide_size" => 384,
                    "guide_size_for" => "bbox",
                    "max_size" => 1024,
                    "seed" => $seed,
                    "steps" => $steps,
                    "cfg" => ($usando_refiner_puro && $cfg <= 1.5) ? 5.5 : $cfg,
                    "sampler_name" => $sampler,
                    "scheduler" => $scheduler,
                    "denoise" => isset($adetailer_denoise) ? floatval($adetailer_denoise) : 0.35,
                    "feather" => 5,
                    "noise_mask" => true,
                    "force_inpaint" => true,
                    "bbox_threshold" => 0.5,
                    "bbox_dilation" => 10,
                    "bbox_margin" => 15,
                    "bbox_crop_factor" => 3.0,
                    "drop_size" => 10,
                    "sam_detection_hint" => "center-1",
                    "sam_dilation" => 0,
                    "sam_threshold" => 0.93,
                    "sam_bbox_expansion" => 0,
                    "sam_mask_hint_threshold" => 0.7,
                    "sam_mask_hint_use_negative" => "False",
                    "refiner_ratio" => 0.2,
                    "cycle" => 1,
                    "wildcard" => "",
                    "image" => ["10", 0],
                    "model" => ["4", 0],
                    "clip" => ["4", 1],
                    "vae" => ["4", 2],
                    "positive" => ["6", 0],
                    "negative" => ["7", 0],
                    "bbox_detector" => ["900", 0]
                ],
                "class_type" => "FaceDetailer"
            ];

            $workflow["9"] = ["inputs" => ["images" => ["901", 0]], "class_type" => "PreviewImage"];
            $current_image_node = "901";
            
            // CRÍTICO: Apagamos la variable para evitar que al saltar abajo intente volver a procesarse
            $use_adetailer = false; 
            
            goto EJECUTAR_COMFYUI;
        } else {
            echo json_encode(['error' => __('err_adetailer_upload')]);
            exit();
        }
    }
	
	// ==============================================================================
    // --- TUBERÍA EXCLUSIVA: MODO PURO UPSCALE (Sin Prompt, Directo a píxel) ---
    // ==============================================================================
    $pure_upscale = filter_var($_POST['pure_upscale'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
	if ($hires_fix && $pure_upscale && empty($upscale_model) && !$aurasr_enabled && !$seedvr2_enabled) {
    echo json_encode(['error' => __('err_pure_upscale_no_model') ?? 'Selecciona un modelo de Upscale o activa AuraSR / SeedVR2 para usar el Modo Escalado Puro.']);
    exit();
	}

    if ($hires_fix && $pure_upscale && !empty($init_image_base64) && $init_image_base64 !== "TRAY_IMAGE_USED" && empty($tray_comfy_filenames) && (!empty($upscale_model) || $aurasr_enabled || $seedvr2_enabled)) {		
        
        // 1. Limpiamos la cadena base64 y guardamos archivo temporal en disco
        $clean_img_data = $init_image_base64;
        if (strpos($clean_img_data, 'base64,') !== false) {
            $clean_img_data = explode('base64,', $clean_img_data)[1];
        }
        
        $tmp_up = sys_get_temp_dir() . '/upscale_' . uniqid() . '.png';
        file_put_contents($tmp_up, base64_decode($clean_img_data));
        unset($clean_img_data); // Liberamos RAM inmediatamente
        
        // 2. LEEMOS DIMENSIONES REALES DESDE EL ARCHIVO EN DISCO (Cero consumo de RAM)
        $orig_w = $width;
        $orig_h = $height;
        $img_info = @getimagesize($tmp_up);
        if ($img_info !== false && isset($img_info[0], $img_info[1])) {
            $orig_w = $img_info[0];
            $orig_h = $img_info[1];
        }
        
        // 3. Subimos la imagen a la API de ComfyUI mediante cURL nativo
        $cfile_up = function_exists('curl_file_create') ? curl_file_create($tmp_up, 'image/png', 'upscale_ref.png') : '@' . realpath($tmp_up);
        $ch_up = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_up, CURLOPT_POST, true);
        curl_setopt($ch_up, CURLOPT_POSTFIELDS, ['image' => $cfile_up]);
        curl_setopt($ch_up, CURLOPT_RETURNTRANSFER, true);
        $res_up_raw = curl_exec($ch_up);
        @unlink($tmp_up); // Borramos el archivo temporal del servidor web
        
        $res_up = json_decode($res_up_raw, true);

        // 4. Calcular resolución final matemática sobre los píxeles reales de tu foto
        $target_w = intval($orig_w * $upscale_factor);
        $target_h = intval($orig_h * $upscale_factor);

        if (isset($res_up['name'])) {
            $workflow["10"] = ["inputs" => ["image" => $res_up['name'], "upload" => "image"], "class_type" => "LoadImage"];
            
            if ($aurasr_enabled) {
                // Ruta VIP: AuraSR GigaGAN
                $workflow["11"] = ["inputs" => ["model" => "AuraSR-v2.safetensors"], "class_type" => "LoadAuraSR"];
                $workflow["12"] = ["inputs" => ["avoid_seams" => true, "AURASR_MODEL" => ["11", 0], "IMAGE" => ["10", 0]], "class_type" => "RunAuraSR"];
            } elseif ($seedvr2_enabled) {
                $sv2_cfg = obtenerConfigSeedVR2DesdeBD($pdo);
                if (!$sv2_cfg || empty($sv2_cfg['vae'])) {
                    echo json_encode(['error' => 'Registra el modelo SeedVR2 y su VAE en Administración para usarlo como Upscaler.']);
                    exit();
                }
                $sv2_out = inyectarNodosSeedVR2($workflow, ["10", 0], $sv2_cfg['model'], $sv2_cfg['vae'], $upscale_factor, $seed, $seedvr2_color, 'sv2_');
                $workflow["9"] = ["inputs" => ["images" => $sv2_out], "class_type" => "PreviewImage"];
                goto EJECUTAR_COMFYUI;
            } else {
                // Ruta Clásica: UltraSharp / ESRGAN
                $workflow["11"] = ["inputs" => ["model_name" => $upscale_model], "class_type" => "UpscaleModelLoader"];
                $workflow["12"] = ["inputs" => ["upscale_model" => ["11", 0], "image" => ["10", 0]], "class_type" => "ImageUpscaleWithModel"];
            }
            
            // Re-escalamos con precisión matemática sobre el objetivo real
            $workflow["13"] = [
                "inputs" => ["upscale_method" => "bicubic", "width" => $target_w, "height" => $target_h, "crop" => "disabled", "image" => ["12", 0]],
                "class_type" => "ImageScale"
            ];
            
            $workflow["9"] = ["inputs" => ["images" => ["13", 0]], "class_type" => "PreviewImage"];
            goto EJECUTAR_COMFYUI; 
        } else {
            echo json_encode(['error' => __('err_upscale_upload') ?? 'Error subiendo la imagen para Upscale.']);
            exit();
        }
    }

    // ==============================================================================
    // --- TUBERÍA ORIGINAL DE IMAGEN ESTÁTICA ---
    // ==============================================================================
    $prueba_json_activada = false;

    if ($prueba_json_activada) {
        $reemplazos = [
            '__SEED__'            => intval($seed),
            '__STEPS__'           => intval($steps),
            '__CFG__'             => floatval($cfg),
            '__SAMPLER__'         => $sampler,
            '__SCHEDULER__'       => $scheduler,
            '__MODELO__'          => $model_path, 
            '__WIDTH__'           => intval($width),
            '__HEIGHT__'          => intval($height),
            '__PROMPT_POSITIVO__' => $posPrompt, 
            '__PROMPT_NEGATIVO__' => $neg_prompt
        ];

        $ruta_json = __DIR__ . '/../workflows/base_txt2img.json';
        $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);

    } else { 
        if (!$is_fibo2) {
            if ($is_moss || $is_flux3 || strpos($model_lower, 'flux2') !== false) {
                $workflow["5"] = [ "inputs" => ["width" => $width, "height" => $height, "batch_size" => $batch_size], "class_type" => "EmptyFlux2LatentImage" ];
            } elseif ($is_chroma) {
                $workflow["5"] = [ "inputs" => ["width" => $width, "height" => $height, "batch_size" => $batch_size], "class_type" => "EmptySD3LatentImage" ];
            } else {
                $workflow["5"] = [ "inputs" => ["width" => $width, "height" => $height, "batch_size" => $batch_size], "class_type" => "EmptyLatentImage" ];
            }
        }
        
        // 🌟 INYECCIÓN QWEN 2.1 Y FIBO 2.0 (Reemplaza los CLIPTextEncode estándar)
        if ($is_qwen21) {
            $workflow["6"] = [
                "inputs" => [
                    "prompt" => $posPrompt,
                    "negative_prompt" => $neg_prompt,
                    "resolution" => 1024,
                    "clip" => [$base_clip_node, $base_clip_index]
                ],
                "class_type" => "TextEncodeQwenImage21"
            ];
            
            // Nodo fantasma para que PHP no rompa los cables si luego hay edición
            $workflow["7"] = [ 
                "inputs" => ["text" => "", "clip" => [$base_clip_node, $base_clip_index]], 
                "class_type" => "CLIPTextEncode" 
            ];
            
           $current_positive = ["6", 0];
            $current_negative = ["6", 1];
        } elseif ($is_fibo2) {
            // 1. Inyectar el nodo TextEncodeFibo2 en la posición 6
            $workflow["6"] = [
                "inputs" => [
                    "prompt" => $posPrompt,
                    "negative_prompt" => $neg_prompt,
                    "width" => $width,
                    "height" => $height,
                    "batch_size" => $batch_size,
                    "clip" => [$base_clip_node, $base_clip_index],
                    "vae" => [$base_vae_node, $base_vae_index]
                ],
                "class_type" => "TextEncodeFibo2"
            ];
            
            // 2. Nodo fantasma en la 7 por seguridad de estructura
            $workflow["7"] = [ 
                "inputs" => ["text" => "", "clip" => [$base_clip_node, $base_clip_index]], 
                "class_type" => "CLIPTextEncode" 
            ];
            
            $current_positive = ["6", 0];
            $current_negative = ["6", 1];
            $current_latent   = ["6", 2];
        } else {
            $workflow["6"] = [ "inputs" => ["text" => $posPrompt, "clip" => [$base_clip_node, $base_clip_index]], "class_type" => "CLIPTextEncode" ];
            $workflow["7"] = [ "inputs" => ["text" => $neg_prompt, "clip" => [$base_clip_node, $base_clip_index]], "class_type" => "CLIPTextEncode" ];
        }
    
    // --- CARGADOR DE MODELO (ARCHITECTURE AWARE) ---
    $ruta_minusculas = strtolower($model_path);
    
    $esta_en_carpeta_unet = (strpos($ruta_minusculas, 'unet') !== false || strpos($ruta_minusculas, 'diffusion_models') !== false);
    
    // El control absoluto lo tiene la BD ($es_unbundled_db). 
    // Pero MANTENEMOS las heurísticas como salvavidas automático
    $es_arquitectura_nueva = ($es_unbundled_db || $esta_en_carpeta_unet || $is_flux || $is_chroma || $is_zimage || $is_gguf || $is_qwen || $is_krea2 || $is_hunyuan || $is_hidream || $is_anima || $is_moss) || $is_fibo2;

    if ($es_arquitectura_nueva) {
        // Dejamos la ruta absolutamente intacta para que coincida 100% con Windows/ComfyUI
        $unet_filename = $model_path;
        
        // 1. CARGAMOS EL UNET (100% Nativos para que ComfyUI no sature)
        if ($is_gguf) {
            $workflow["4"] = [ "inputs" => ["unet_name" => $unet_filename], "class_type" => "UnetLoaderGGUF" ];
        } else {
            $workflow["4"] = [ "inputs" => ["unet_name" => $unet_filename, "weight_dtype" => "default"], "class_type" => "UNETLoader" ];
        }
        $current_model_node = "4";
        
		// 2. TEXT ENCODERS (HÍBRIDO: BD Custom + Salvavidas)
        if ($is_sd35) {
            $workflow["90"] = [ "inputs" => ["clip_name1" => $te1 ?: "clip_l.safetensors", "clip_name2" => $te2 ?: "clip_g.safetensors", "clip_name3" => $te3 ?: "t5xxl_fp16.safetensors"], "class_type" => "TripleCLIPLoader" ];
        } elseif ($is_qwen21) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen3vl_8b_int8_convrot.safetensors", "type" => "qwen_image", "device" => "default"], "class_type" => "CLIPLoader" ];
        } elseif ($is_qwen) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen_2.5_vl_7b_fp8_scaled.safetensors", "type" => "qwen_image"], "class_type" => "CLIPLoader" ];
        } elseif ($is_krea2) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen3vl_4b_fp8_scaled.safetensors", "type" => "krea2", "device" => "default"], "class_type" => "CLIPLoader" ];
        } elseif ($is_zimage) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen_3_4b.safetensors", "type" => "lumina2"], "class_type" => "CLIPLoader" ];
        } elseif ($is_hunyuan) {
            $workflow["90"] = [ 
                "inputs" => [
                    "clip_name1" => $te1 ?: "qwen_2.5_vl_7b_fp8_scaled.safetensors", 
                    "clip_name2" => $te2 ?: "byt5_small_glyphxl_fp16.safetensors",    
                    "type" => "hunyuan_image" 
                ],
                "class_type" => "DualCLIPLoader" 
            ];
        } elseif ($is_hidream) {
            $workflow["90"] = [ 
                "inputs" => [
                    "clip_name1" => $te1 ?: "clip_l_hidream.safetensors", 
                    "clip_name2" => $te2 ?: "clip_g_hidream.safetensors", 
                    "clip_name3" => $te3 ?: "t5xxl_fp8_e4m3fn.safetensors", 
                    "clip_name4" => $te4 ?: "llama_3.1_8b_instruct_fp8_scaled.safetensors" 
                ], 
                "class_type" => "QuadrupleCLIPLoader" 
            ];
        } elseif ($is_anima) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen_3_06b_base.safetensors", "type" => "stable_diffusion"], "class_type" => "CLIPLoader" ];
        } elseif ($is_moss) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen3.5_9b_int8_convrot.safetensors", "type" => "moss_image", "device" => "default"], "class_type" => "CLIPLoader" ];
		} elseif ($is_fibo2) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen3vl_4b_bf16.safetensors", "type" => "fibo2", "device" => "default"], "class_type" => "CLIPLoader" ];	
        } elseif ($is_flux3) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen3vl_4b_int8_convrot.safetensors", "type" => "flux3", "device" => "default"], "class_type" => "CLIPLoader" ];
        } elseif (strpos($model_lower, 'flux2') !== false) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "qwen_3_8b.safetensors", "type" => "flux2"], "class_type" => "CLIPLoader" ];
        } elseif ($is_chroma) {
            $workflow["90"] = [ "inputs" => ["clip_name" => $te1 ?: "t5xxl_fp8_e4m3fn.safetensors", "type" => "chroma", "device" => "default"], "class_type" => "CLIPLoader" ];
            $workflow["90_opt"] = [ "inputs" => ["min_padding" => 0, "min_length" => 0, "clip" => ["90", 0]], "class_type" => "T5TokenizerOptions" ];
        } else {
            // FLUX NORMAL (Dual)
            $workflow["90"] = [ 
                "inputs" => [
                    "clip_name1" => $te1 ?: "t5xxl_fp16.safetensors", 
                    "clip_name2" => $te2 ?: "clip_l.safetensors", 
                    "type" => "flux"
                ], 
                "class_type" => "DualCLIPLoader"
            ];
        }
        
        // VAE Loader (Aplicando el Custom si viene de la BD)
        if (empty($vae_requerido)) {
            // Si no hay VAE en la BD, calculamos el automático que ya tenías
            $vae_filename = basename(str_replace('\\', '/', $vae_name));
        } else {
            // Si el usuario especificó uno, manda el suyo
            $vae_filename = basename(str_replace('\\', '/', $vae_requerido));
        }
        
        $workflow["91"] = [ "inputs" => ["vae_name" => $vae_filename], "class_type" => "VAELoader" ];

        // Si es Chroma, el clip principal pasa a ser el Tokenizer (90_opt). Si no, el 90 normal.
        $base_clip_node = $is_chroma ? "90_opt" : "90"; 
        $base_clip_index = 0;
        $workflow["6"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index]; 
        $workflow["7"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index]; 
        
        $base_vae_node = "91"; $base_vae_index = 0;
        if ($is_fibo2) { $workflow["6"]["inputs"]["vae"] = [$base_vae_node, $base_vae_index]; }

        foreach ($workflow as $id_nodo => &$nodo) {
            if (isset($nodo['class_type']) && $nodo['class_type'] === 'VAEDecode') {
                $nodo['inputs']['vae'] = [$base_vae_node, $base_vae_index];
            }
            if (isset($nodo['class_type']) && $nodo['class_type'] === 'CLIPTextEncode') {
                $nodo['inputs']['clip'] = [$base_clip_node, $base_clip_index];
            }
        }

    } else { 
        $workflow["4"] = [ "inputs" => ["ckpt_name" => $model_path], "class_type" => "CheckpointLoaderSimple" ]; 
    }

    // ==============================================================================
    // 🛡️ RESCATE AUTOMÁTICO DE CLIP (Para modelos sin CLIP en el archivo físico) 🛡️
    // ==============================================================================
    if (!$es_arquitectura_nueva && !modeloTieneClipIntegrado($model_path)) {
        // Al detectar en 2ms que el archivo físico en F:/ no lleva CLIP integrado,
        // inyectamos un cargador externo para evitar el error "clip input is invalid: None"
        $workflow["100_auto_clip"] = [
            "inputs" => [
                "clip_name1" => "t5xxl_fp8_e4m3fn.safetensors",
                "clip_name2" => "clip_l.safetensors",
                "type" => "flux"
            ],
            "class_type" => "DualCLIPLoader"
        ];
        $base_clip_node = "100_auto_clip";
        $base_clip_index = 0;
        
        $workflow["6"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index];
        $workflow["7"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index];
    }
	
	// ==============================================================================
    // ✂️ CLIP SKIP (Aplicado de forma segura solo a arquitecturas clásicas SD1.5/SDXL)
    // ==============================================================================
    $is_classic_architecture = !$is_flux && !$is_chroma && !$is_sd35 && !$is_qwen && !$is_krea2 && !$is_hunyuan && !$is_hidream && !$is_anima && !$is_video_mode && !$is_zimage && !$is_moss && !$is_fibo2;

    if ($clip_skip > 1 && $is_classic_architecture) {
        $workflow["200_clip_skip"] = [
            "inputs" => [
                "stop_at_clip_layer" => -$clip_skip, 
                "clip" => [$base_clip_node, $base_clip_index]
            ],
            "class_type" => "CLIPSetLastLayer"
        ];
        
        $base_clip_node = "200_clip_skip";
        $base_clip_index = 0;
        
        if (isset($workflow["6"]["inputs"]["clip"])) $workflow["6"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index];
        if (isset($workflow["7"]["inputs"]["clip"])) $workflow["7"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index];
    }
	
    // --- FIX GUIDANCE FLUX (Excluimos Flux 3 porque usa CFG nativo y ConditioningZeroOut) ---
    $is_flux_fill = ($is_flux && (strpos($model_lower, 'fill') !== false || strpos($model_lower, 'inpaint') !== false));
    $flux_guidance = null;
    if ($is_flux && !$is_chroma && !$is_flux3) { 
        if (isset($_POST['flux_guidance']) && floatval($_POST['flux_guidance']) > 0) {
            $flux_guidance = floatval($_POST['flux_guidance']);
        } else {
            $flux_guidance = $is_flux_fill ? 30.0 : 3.5;
        }
        
        $workflow["600"] = [
            "inputs" => [
                "guidance" => $flux_guidance,
                "conditioning" => $current_positive
            ],
            "class_type" => "FluxGuidance"
        ];
        $current_positive = ["600", 0]; 
    } elseif ($is_flux3 && (empty($neg_prompt_post) || $cfg <= 1.0)) {
        // En Flux 3 sin negativo explícito o en versión Distilled (CFG 1.0), usamos ConditioningZeroOut
        $workflow["600_flux3_zero"] = [
            "inputs" => ["conditioning" => ["6", 0]],
            "class_type" => "ConditioningZeroOut"
        ];
        $current_negative = ["600_flux3_zero", 0];
    }
    
    // ==============================================================================
    // --- FASE 5: CONTROLNET STUDIO (SD1.5 / SDXL / FLUX / SD3.5 / Z-IMAGE / QWEN) ---
    // ==============================================================================
    $temp_mod_lower = strtolower($model_path);
    $es_flux2_local = !$is_flux3 && (strpos($temp_mod_lower, 'flux2') !== false || strpos($temp_mod_lower, 'klein') !== false || strpos($temp_mod_lower, 'kontext') !== false);
    $is_ideogram_local = (strpos($temp_mod_lower, 'ideogram') !== false);

    if ($controlnet_enabled === 'true' && !empty($controlnet_image_base64) && !empty($controlnet_model)) {
        // Escudo para arquitecturas con grafo cerrado o edición contextual incompatible
        if ($is_minimax || $is_ideogram_local || $is_fibo2 || $es_flux2_local || $is_flux3 || ($is_krea2 && $comfy_image_filename !== "none")) {
            echo json_encode(['error' => __('err_cn_incompatible_arch') ?? 'ControlNet no es compatible con este modelo o modo de edición contextual. Desactiva ControlNet para renderizar.']);
            exit();
        }

        $tmp_cn = sys_get_temp_dir() . '/cn_' . uniqid() . '.png';
        file_put_contents($tmp_cn, base64_decode($controlnet_image_base64));
        $cfile_cn = function_exists('curl_file_create') ? curl_file_create($tmp_cn, 'image/png', 'cn_ref.png') : '@' . realpath($tmp_cn);

        $ch_cn = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_cn, CURLOPT_POST, true);
        curl_setopt($ch_cn, CURLOPT_POSTFIELDS, ['image' => $cfile_cn]);
        curl_setopt($ch_cn, CURLOPT_RETURNTRANSFER, true);
        $res_cn = json_decode(curl_exec($ch_cn), true);
        curl_close($ch_cn);
        @unlink($tmp_cn);

        if (isset($res_cn['name'])) {
            $workflow["300"] = ["inputs" => ["image" => $res_cn['name'], "upload" => "image"], "class_type" => "LoadImage"];
            $final_cn_image_node = ["300", 0];
            $prep_res = min(1024, max(512, max($width, $height)));

            $usa_diffsynth_cn = (!empty($is_zimage))
                || (!empty($is_qwen) && (stripos($controlnet_model, 'diffsynth') !== false || stripos($controlnet_model, 'qwen') !== false));

            if ($usa_diffsynth_cn) {
                $workflow["300_scale"] = [
                    "inputs" => [
                        "upscale_method" => "lanczos",
                        "width" => $width,
                        "height" => $height,
                        "crop" => "center",
                        "image" => ["300", 0]
                    ],
                    "class_type" => "ImageScale"
                ];
                $final_cn_image_node = ["300_scale", 0];
            }

            if ($controlnet_preprocessor !== 'none') {
                $inputs_preprocesador = [
                    "image" => $final_cn_image_node,
                    "resolution" => $prep_res
                ];
                $prep_low = strtolower($controlnet_preprocessor);

                if (strpos($prep_low, 'canny') !== false) {
                    $inputs_preprocesador["low_threshold"] = 100;
                    $inputs_preprocesador["high_threshold"] = 200;
                } elseif (strpos($prep_low, 'lineart') !== false) {
                    $inputs_preprocesador["coarse"] = "disable";
                } elseif (strpos($prep_low, 'dwpose') !== false || strpos($prep_low, 'dw preprocessor') !== false) {
                    $controlnet_preprocessor = "DWPreprocessor";
                    $inputs_preprocesador["detect_body"] = ($_POST['dw_body'] ?? 'true') === 'true' ? "enable" : "disable";
                    $inputs_preprocesador["detect_face"] = ($_POST['dw_face'] ?? 'true') === 'true' ? "enable" : "disable";
                    $inputs_preprocesador["detect_hand"] = ($_POST['dw_hand'] ?? 'true') === 'true' ? "enable" : "disable";
                    $inputs_preprocesador["bbox_detector"] = "yolox_l.onnx";
                    $inputs_preprocesador["pose_estimator"] = "dw-ll_ucoco_384.onnx";
                }

                $workflow["301"] = ["inputs" => $inputs_preprocesador, "class_type" => $controlnet_preprocessor];
                $final_cn_image_node = ["301", 0];
            }

            if ($usa_diffsynth_cn) {
                $workflow["302"] = [
                    "inputs" => ["name" => $controlnet_model],
                    "class_type" => "ModelPatchLoader"
                ];
                $workflow["303"] = [
                    "inputs" => [
                        "model" => [$current_model_node, 0],
                        "model_patch" => ["302", 0],
                        "vae" => [$base_vae_node, $base_vae_index],
                        "image" => $final_cn_image_node,
                        "strength" => $controlnet_weight
                    ],
                    "class_type" => "QwenImageDiffsynthControlnet"
                ];
                $current_model_node = "303";
            } else {
                $workflow["302"] = ["inputs" => ["control_net_name" => $controlnet_model], "class_type" => "ControlNetLoader"];
                $cn_ref = ["302", 0];

                // Soporte automático para modelos ControlNet Union (SDXL / Flux)
                $es_cn_union = (stripos($controlnet_model, 'union') !== false)
                    || ($controlnet_union_type !== '' && $controlnet_union_type !== 'auto');

                if ($es_cn_union) {
                    $union_final = $controlnet_union_type;
                    if ($union_final === '' || $union_final === 'auto') {
                        $p_low = strtolower($controlnet_preprocessor);
                        if (strpos($p_low, 'canny') !== false || strpos($p_low, 'lineart') !== false) {
                            $union_final = 'canny/lineart/anime_lineart/mlsd';
                        } elseif (strpos($p_low, 'depth') !== false) {
                            $union_final = 'depth';
                        } elseif (strpos($p_low, 'dw') !== false || strpos($p_low, 'pose') !== false) {
                            $union_final = 'openpose';
                        } else {
                            $union_final = 'auto';
                        }
                    }
                    $workflow["302_union"] = [
                        "inputs" => [
                            "control_net" => ["302", 0],
                            "type" => $union_final
                        ],
                        "class_type" => "SetUnionControlNetType"
                    ];
                    $cn_ref = ["302_union", 0];
                }

                $workflow["303"] = [
                    "inputs" => [
                        "positive" => $current_positive,
                        "negative" => $current_negative,
                        "control_net" => $cn_ref,
                        "image" => $final_cn_image_node,
                        "strength" => $controlnet_weight,
                        "start_percent" => $controlnet_start,
                        "end_percent" => $controlnet_end,
                        "vae" => [$base_vae_node, $base_vae_index]
                    ],
                    "class_type" => "ControlNetApplyAdvanced"
                ];
                $current_positive = ["303", 0];
                $current_negative = ["303", 1];
            }
        }
    }

    // ==============================================================================
    // --- FASE 6: IP-ADAPTER AVANZADO Y FLUX REDUX (MULTI-IMAGE BATCH) ---
    // ==============================================================================
    $ipadapter_images = $_POST['ipadapter_images'] ?? [];

    if ($ipadapter_enabled === 'true' && !empty($ipadapter_images)) {
        if ((isset($is_qwen) && $is_qwen) || (isset($is_krea2) && $is_krea2) || (isset($is_fibo2) && $is_fibo2) || (isset($is_minimax) && $is_minimax)) {
            echo json_encode(['error' => __('err_ipa_vlm') ?? 'Este modelo utiliza su propia referencia multimodal nativa. Apaga IP-Adapter y usa la Bandeja Multicarga.']);
            exit();
        }

        if ($is_flux3 || $es_flux2_local) {
            echo json_encode(['error' => __('err_ipa_flux_kontext') ?? 'Flux 2 Klein / Flux 3 utiliza su propio sistema multicarga nativo. Apaga IP-Adapter y sube las fotos a la Bandeja Multicarga.']);
            exit();
        }

        if ((isset($is_zimage) && $is_zimage) || (isset($is_sd35) && $is_sd35) || (isset($is_hunyuan) && $is_hunyuan) || (isset($is_hidream) && $is_hidream) || (isset($is_anima) && $is_anima) || (isset($is_moss) && $is_moss) || $is_ideogram_local) {
            echo json_encode(['error' => __('err_ipa_incompatible_dit') ?? 'La herramienta IP-Adapter / Referencia de Estilo no es compatible con la arquitectura de este modelo. Desactívala en el panel para renderizar.']);
            exit();
        }

        $ipa_uploaded_names = [];
        foreach ($ipadapter_images as $idx => $b64) {
            if ($idx >= 4) break;

            $tmp_ipa = sys_get_temp_dir() . '/ipa_' . uniqid() . "_{$idx}.png";
            file_put_contents($tmp_ipa, base64_decode($b64));

            $cfile_ipa = function_exists('curl_file_create') ? curl_file_create($tmp_ipa, 'image/png', "ipa_ref_{$idx}.png") : '@' . realpath($tmp_ipa);

            $ch_ipa = curl_init(COMFY_URL . '/upload/image');
            curl_setopt($ch_ipa, CURLOPT_POST, true);
            curl_setopt($ch_ipa, CURLOPT_POSTFIELDS, ['image' => $cfile_ipa]);
            curl_setopt($ch_ipa, CURLOPT_RETURNTRANSFER, true);
            $res_ipa = json_decode(curl_exec($ch_ipa), true);
            curl_close($ch_ipa);
            @unlink($tmp_ipa);

            if (isset($res_ipa['name'])) {
                $ipa_uploaded_names[] = $res_ipa['name'];
            }
        }

        if (!empty($ipa_uploaded_names)) {
            $last_image_node = null;
            foreach ($ipa_uploaded_names as $idx => $name) {
                $node_id = "200_" . $idx;
                $workflow[$node_id] = [
                    "inputs" => ["image" => $name, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];

                if ($idx === 0) {
                    $last_image_node = [$node_id, 0];
                } else {
                    $batch_id = "200_batch_" . $idx;
                    $workflow[$batch_id] = [
                        "inputs" => [
                            "image1" => $last_image_node,
                            "image2" => [$node_id, 0]
                        ],
                        "class_type" => "ImageBatch"
                    ];
                    $last_image_node = [$batch_id, 0];
                }
            }

            if ((isset($is_flux) && $is_flux) || (isset($is_chroma) && $is_chroma)) {
                // FLUX REDUX (Flux 1 / Chroma)
                $clip_vis_redux = $ipa_clip_vision !== '' ? $ipa_clip_vision : 'sigclip_vision_patch14_384.safetensors';
                $style_mod_redux = $ipa_style_model !== '' ? $ipa_style_model : 'flux1-redux-dev.safetensors';
                $redux_strength = max(0.0, min(1.0, floatval($ipa_weight)));

                $workflow["201"] = [
                    "inputs" => ["clip_name" => $clip_vis_redux],
                    "class_type" => "CLIPVisionLoader"
                ];
                $workflow["202"] = [
                    "inputs" => ["crop" => "center", "clip_vision" => ["201", 0], "image" => $last_image_node],
                    "class_type" => "CLIPVisionEncode"
                ];
                $workflow["203"] = [
                    "inputs" => ["style_model_name" => $style_mod_redux],
                    "class_type" => "StyleModelLoader"
                ];
                $workflow["204"] = [
                    "inputs" => [
                        "conditioning" => $current_positive,
                        "style_model" => ["203", 0],
                        "clip_vision_output" => ["202", 0],
                        "strength" => $redux_strength,
                        "strength_type" => $ipa_redux_strength_type
                    ],
                    "class_type" => "StyleModelApply"
                ];
                $current_positive = ["204", 0];
            } else {
                // IP-ADAPTER CLÁSICO (SDXL / SD 1.5)
                if ($ipa_model === '') {
                    echo json_encode(['error' => __('err_ipa_no_model') ?? 'Selecciona un modelo IP-Adapter instalado en ComfyUI.']);
                    exit();
                }

                $clip_vis_classic = $ipa_clip_vision !== ''
                    ? $ipa_clip_vision
                    : (stripos($ipa_model, 'bigg') !== false
                        ? 'CLIP-ViT-bigG-14-laion2B-39B-b160k.safetensors'
                        : 'CLIP-ViT-H-14-laion2B-s32B-b79K.safetensors');

                $workflow["201"] = [
                    "inputs" => ["ipadapter_file" => $ipa_model],
                    "class_type" => "IPAdapterModelLoader"
                ];
                $workflow["202"] = [
                    "inputs" => ["clip_name" => $clip_vis_classic],
                    "class_type" => "CLIPVisionLoader"
                ];

                $ipa_adv_inputs = [
                    "weight" => $ipa_weight,
                    "weight_type" => $ipa_weight_type,
                    "combine_embeds" => "concat",
                    "start_at" => $ipa_start,
                    "end_at" => $ipa_end,
                    "embeds_scaling" => "V only",
                    "model" => [$current_model_node, 0],
                    "ipadapter" => ["201", 0],
                    "image" => $last_image_node,
                    "clip_vision" => ["202", 0]
                ];

                // Si el deslizador de ruido > 0, conectamos IPAdapterNoise como image_negative
                if ($ipa_noise > 0.0) {
                    $workflow["202_noise"] = [
                        "inputs" => [
                            "type" => "fade",
                            "strength" => $ipa_noise,
                            "blur" => 2,
                            "image_optional" => $last_image_node
                        ],
                        "class_type" => "IPAdapterNoise"
                    ];
                    $ipa_adv_inputs["image_negative"] = ["202_noise", 0];
                }

                $workflow["203"] = [
                    "inputs" => $ipa_adv_inputs,
                    "class_type" => "IPAdapterAdvanced"
                ];
                $current_model_node = "203";
            }
        } else {
            echo json_encode(['error' => __('err_ipadapter_upload') ?? 'Error subiendo imágenes al IP-Adapter.']);
            exit();
        }
    }

    // ==============================================================================
    // --- FASE 7: INPAINTING & OUTPAINTING ---
    // ==============================================================================
    if (!$is_fibo2) {
        $current_latent = ["5", 0];
    }
    
    if (!empty($init_image_base64)) {
        
        $comfy_filename = null;

        // Si ya se subió en el Paso 2 (tanto desde el visor como desde la bandeja), reutilizamos su nombre directamente
        if (!empty($comfy_image_filename) && $comfy_image_filename !== "none") {
            $comfy_filename = $comfy_image_filename;
        } else {
            $clean_b64 = strpos($init_image_base64, 'base64,') !== false ? explode('base64,', $init_image_base64)[1] : $init_image_base64;
            $tmp_file = sys_get_temp_dir() . '/init_' . uniqid() . '.png';
            file_put_contents($tmp_file, base64_decode($clean_b64));
            $cfile = function_exists('curl_file_create') ? curl_file_create($tmp_file, 'image/png', 'init_image.png') : '@' . realpath($tmp_file);
            
            $ch_up = curl_init(COMFY_URL . '/upload/image');
            curl_setopt($ch_up, CURLOPT_POST, true); curl_setopt($ch_up, CURLOPT_POSTFIELDS, ['image' => $cfile]); curl_setopt($ch_up, CURLOPT_RETURNTRANSFER, true);
            $res_up = json_decode(curl_exec($ch_up), true); @unlink($tmp_file);

            if (isset($res_up['name'])) {
                $comfy_filename = $res_up['name'];
            }
        }

        if ($comfy_filename && $comfy_filename !== "none") {
            $workflow["11"] = ["inputs" => ["image" => $comfy_filename, "upload" => "image"], "class_type" => "LoadImage"];

            $flux_fill_pixels = null;
            $flux_fill_mask = null;
            $flux_noise_mask = false;
            
            if ($is_outpainting) {
                $sampler_denoise = 1.0; 
                $workflow["111"] = [
                    "inputs" => [
                        "left" => $out_left, "top" => $out_top, "right" => $out_right, "bottom" => $out_bottom,
                        "feathering" => 40, "image" => ["11", 0]
                    ],
                    "class_type" => "ImagePadForOutpaint"
                ];

                if ($is_flux_fill) {
                    $flux_fill_pixels = ["111", 0];
                    $flux_fill_mask = ["111", 1];
                    $flux_noise_mask = false;
                } else {
                    $workflow["12"] = [
                        "inputs" => [
                            "grow_mask_by" => 12, "pixels" => ["111", 0], "vae" => [$base_vae_node, $base_vae_index], "mask" => ["111", 1]
                        ],
                        "class_type" => "VAEEncodeForInpaint"
                    ];
                    unset($workflow["5"]); 
                    $workflow["14"] = ["inputs" => ["amount" => $batch_size, "samples" => ["12", 0]], "class_type" => "RepeatLatentBatch"];
                    $current_latent = ["14", 0];
                }

            } else {
                $sampler_denoise = $denoise_slider;
                $workflow["13"] = ["inputs" => ["upscale_method" => "bilinear", "width" => $width, "height" => $height, "crop" => "center", "image" => ["11", 0]], "class_type" => "ImageScale"];

                if (!empty($mask_data_base64)) {
                    $tmp_mask = sys_get_temp_dir() . '/mask_' . uniqid() . '.png';
                    file_put_contents($tmp_mask, base64_decode($mask_data_base64));
                    $cfile_mask = function_exists('curl_file_create') ? curl_file_create($tmp_mask, 'image/png', 'mask.png') : '@' . realpath($tmp_mask);
                    
                    $ch_mask = curl_init(COMFY_URL . '/upload/image');
                    curl_setopt($ch_mask, CURLOPT_POST, true); curl_setopt($ch_mask, CURLOPT_POSTFIELDS, ['image' => $cfile_mask]); curl_setopt($ch_mask, CURLOPT_RETURNTRANSFER, true);
                    $res_mask = json_decode(curl_exec($ch_mask), true); @unlink($tmp_mask);

                    if (isset($res_mask['name'])) {
                        $workflow["21"] = ["inputs" => ["image" => $res_mask['name'], "upload" => "image"], "class_type" => "LoadImage"];
                        $workflow["22"] = ["inputs" => ["upscale_method" => "bilinear", "width" => $width, "height" => $height, "crop" => "center", "image" => ["21", 0]], "class_type" => "ImageScale"];
                        $workflow["23"] = ["inputs" => ["channel" => "red", "image" => ["22", 0]], "class_type" => "ImageToMask"];
                        
                        if ($is_flux_fill) {
                            $flux_fill_pixels = ["13", 0];
                            $flux_fill_mask = ["23", 0];
                            $flux_noise_mask = true;
                        } else {
                            $workflow["12"] = ["inputs" => ["grow_mask_by" => $mask_blur, "pixels" => ["13", 0], "vae" => [$base_vae_node, $base_vae_index], "mask" => ["23", 0]], "class_type" => "VAEEncodeForInpaint"];
                            
                            $latent_source = ["12", 0];
                            if ($inpaint_fill === 'latent_noise') {
                                $workflow["12_noise"] = ["inputs" => ["samples" => ["12", 0], "mask" => ["23", 0]], "class_type" => "SetLatentNoiseMask"];
                                $latent_source = ["12_noise", 0];
                            }
                        }
                    }
                }
                
                if (!isset($workflow["12"]) && !$is_flux_fill) {
                    $workflow["12"] = ["inputs" => ["pixels" => ["13", 0], "vae" => [$base_vae_node, $base_vae_index]], "class_type" => "VAEEncode"];
                    $latent_source = ["12", 0];
                }

                if (!$is_flux_fill) {
                    unset($workflow["5"]);
                    $workflow["14"] = ["inputs" => ["amount" => $batch_size, "samples" => $latent_source], "class_type" => "RepeatLatentBatch"];
                    $current_latent = ["14", 0];
                }
            }
            
            // 🌟 ENSAMBLAJE FINAL PARA FLUX FILL 🌟
            if ($is_flux_fill && isset($flux_fill_pixels) && isset($flux_fill_mask)) {
                
/*              // 🚀 FIX CRÍTICO: Flux Fill requiere Guidance 30. Si se queda en 3.5, produce el ruido marrón.
                if (isset($workflow["600"]["inputs"]["guidance"])) {
                    $workflow["600"]["inputs"]["guidance"] = 30.0;
                }
*/
                // 1. Conditioning Zero Out (Reutiliza el prompt positivo base sin guiar)
                $workflow["800_zero"] = [
                    "inputs" => ["conditioning" => ["6", 0]], 
                    "class_type" => "ConditioningZeroOut"
                ];
                $current_negative = ["800_zero", 0];

                // 2. Differential Diffusion en el modelo
                $workflow["801_diff"] = [
                    "inputs" => ["strength" => 1.0, "model" => [$current_model_node, 0]],
                    "class_type" => "DifferentialDiffusion"
                ];
                $current_model_node = "801_diff";

                // 3. Inpaint Model Conditioning
                $workflow["802_inpaint_cond"] = [
                    "inputs" => [
                        "noise_mask" => $flux_noise_mask,
                        "positive" => $current_positive, 
                        "negative" => $current_negative,
                        "vae" => [$base_vae_node, $base_vae_index],
                        "pixels" => $flux_fill_pixels,
                        "mask" => $flux_fill_mask
                    ],
                    "class_type" => "InpaintModelConditioning"
                ];

                // Redirigir el KSampler para que tome todo del InpaintConditioning
                $current_positive = ["802_inpaint_cond", 0];
                $current_negative = ["802_inpaint_cond", 1];
                $current_latent   = ["802_inpaint_cond", 2];
                
/*              // Forzamos parámetros óptimos
                $sampler_denoise = 1.0;
                $sampler = "euler";
                $scheduler = "normal";
*/
                unset($workflow["5"]); // Matamos el EmptyLatentImage
                
                // 🚀 EXTRA: Blindaje por si al usuario le da por poner Batch Size > 1 en la interfaz
                if ($batch_size > 1) {
                    $workflow["803_batch"] = [
                        "inputs" => ["amount" => $batch_size, "samples" => $current_latent],
                        "class_type" => "RepeatLatentBatch"
                    ];
                    $current_latent = ["803_batch", 0];
                }
            }
        }
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN QWEN EDIT Y QWEN 2.1 I2I (Nativa VLM)
    // ==============================================================================
    
    // 1. RUTA QWEN 2 CLÁSICO (Asumimos 2511 Edit si hay imagen base)
    if ($is_qwen && !$is_qwen21 && !empty($init_image_base64)) {
        $qwen_image_source = ["11", 0]; 
        if ($is_outpainting && isset($workflow["111"])) {
            $qwen_image_source = ["111", 0]; 
        } elseif (isset($workflow["13"])) {
            $qwen_image_source = ["13", 0]; 
        }

        // NODO POSITIVO (Simétrico)
        $workflow["6"] = [
            "inputs" => [
                "prompt" => $posPrompt, 
                "clip" => [$base_clip_node, $base_clip_index],
                "vae" => [$base_vae_node, $base_vae_index],
                "image" => $qwen_image_source 
            ],
            "class_type" => "TextEncodeQwenImageEdit"
        ];
        
        // NODO NEGATIVO (Simétrico y con imagen)
        $workflow["7"] = [
            "inputs" => [
                "prompt" => $neg_prompt,
                "clip" => [$base_clip_node, $base_clip_index],
                "vae" => [$base_vae_node, $base_vae_index],
                "image" => $qwen_image_source
            ],
            "class_type" => "TextEncodeQwenImageEdit"
        ];
        
        $current_positive = ["6", 0];
        $current_negative = ["7", 0];
        
        // 🎚️ EL USUARIO MANDA: Respetamos el slider de la interfaz
        $sampler_denoise = $denoise_slider; 
		
		// Si hay máscara (sin outpainting), usamos VAEEncode limpio y delegamos el recorte a ImageCompositeMasked
        if (!empty($mask_data_base64) && !$is_outpainting && isset($workflow["13"])) {
            $workflow["12"] = [
                "inputs" => ["pixels" => ["13", 0], "vae" => [$base_vae_node, $base_vae_index]],
                "class_type" => "VAEEncode"
            ];
            if (isset($workflow["12_noise"])) unset($workflow["12_noise"]);
            if (isset($workflow["14"])) {
                $workflow["14"]["inputs"]["samples"] = ["12", 0];
            }
            $meta_modo = 'Qwen 2 Edit (Mask)';
        }
    }

    // 2. RUTA QWEN 2.1 (Edición Simple, Outpaint y Multicarga hasta 9 imágenes)
    if ($is_qwen21 && (!empty($init_image_base64) || !empty($tray_comfy_filenames))) {
        
        $qwen_raw_nodes = [];

        // A) Si hay una imagen en el visor principal que NO sea el eco de la bandeja, va como imagen 1
        if (isset($workflow["11"]) && $init_image_base64 !== "TRAY_IMAGE_USED") {
            if ($is_outpainting && isset($workflow["111"])) {
                $qwen_raw_nodes[] = ["111", 0];
            } else {
                $qwen_raw_nodes[] = ["11", 0];
            }
        } else {
            // Si el nodo 11 era solo un duplicado de la bandeja creado por Fase 7, lo limpiamos
            unset($workflow["11"]);
        }

        // B) Añadimos todas las imágenes de la bandeja multicarga en orden
        if (!empty($tray_comfy_filenames)) {
            foreach ($tray_comfy_filenames as $index => $filename) {
                if (count($qwen_raw_nodes) >= 9) break;
                $node_load = "11_qwen_tray_" . $index;
                $workflow[$node_load] = [
                    "inputs" => ["image" => $filename, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $qwen_raw_nodes[] = [$node_load, 0];
            }
        }

        // C) Normalizamos etiquetas <|image_X|> de la bandeja a <image X> e inyectamos las que falten
        $prompt_qwen21 = preg_replace('/<\|image_(\d+)\|>/i', '<image $1>', $posPrompt);
        $etiquetas_faltantes = [];
        for ($i = 1; $i <= count($qwen_raw_nodes); $i++) {
            if (stripos($prompt_qwen21, "<image $i>") === false && stripos($prompt_qwen21, "<image_$i>") === false) {
                $etiquetas_faltantes[] = "<image $i>";
            }
        }
        if (!empty($etiquetas_faltantes)) {
            $prompt_qwen21 = implode(' ', $etiquetas_faltantes) . " " . $prompt_qwen21;
        }

        // D) Construimos el nodo TextEncodeQwenImage21 con todas las entradas dinámicas
        $qwen21_inputs = [
            "prompt" => $prompt_qwen21,
            "negative_prompt" => $neg_prompt,
            "resolution" => 1024,
            "clip" => [$base_clip_node, $base_clip_index],
            "vae" => [$base_vae_node, $base_vae_index]
        ];

        foreach ($qwen_raw_nodes as $idx => $raw_source) {
            $num_img = $idx + 1;
            $qwen21_inputs["images.image_" . $num_img] = $raw_source;
        }

        $workflow["6"] = [
            "inputs" => $qwen21_inputs,
            "class_type" => "TextEncodeQwenImage21"
        ];
        
        $current_positive = ["6", 0];
        $current_negative = ["6", 1];
        $current_latent   = ["6", 2];
        
        // 🎚️ Con 1 imagen manda el deslizador Denoise (I2I); con varias imágenes forzamos 1.0 para componer libremente
        $sampler_denoise = (count($qwen_raw_nodes) === 1) ? $denoise_slider : 1.0;
        
        // Si hay máscara (sin outpainting) y la imagen vino de la bandeja (nodo 11 borrado), reconectamos "13"
        if (!empty($mask_data_base64) && !$is_outpainting && !isset($workflow["11"]) && isset($workflow["13"]) && !empty($qwen_raw_nodes)) {
            $workflow["13"]["inputs"]["image"] = $qwen_raw_nodes[0];
        }

        // Limpiamos los nodos clásicos residuales de Fase 7 (conservando "13" si hay máscara)
        unset($workflow["5"], $workflow["12"], $workflow["14"]);
        if (empty($mask_data_base64) || $is_outpainting) {
            unset($workflow["13"]);
        }
        if (isset($workflow["12_noise"])) unset($workflow["12_noise"]);

        $meta_modo = 'Qwen 2.1 Edit (' . count($qwen_raw_nodes) . ' img' . (!empty($mask_data_base64) && !$is_outpainting ? ' + Mask' : '') . ')';
    }
	
	if (isset($workflow["303"]) && ($workflow["303"]["class_type"] ?? '') === 'ControlNetApplyAdvanced') {
        $workflow["303"]["inputs"]["positive"] = $current_positive;
        $workflow["303"]["inputs"]["negative"] = $current_negative;
        $current_positive = ["303", 0];
        $current_negative = ["303", 1];
    }
	
	// 3. RUTA FIBO 2.0 (Edición Simple y Multicarga hasta 9 imágenes)
    if ($is_fibo2 && (!empty($init_image_base64) || !empty($tray_comfy_filenames)) && !$is_outpainting) {	
        $fibo_inputs = [
            "prompt" => $posPrompt,
            "negative_prompt" => $neg_prompt,
            "width" => $width,
            "height" => $height,
            "batch_size" => $batch_size,
            "clip" => [$base_clip_node, $base_clip_index],
            "vae" => [$base_vae_node, $base_vae_index]
        ];

        $fibo_raw_nodes = [];

        // A) Si hay una imagen en el visor principal que NO sea el eco de la bandeja, va como imagen 1
        if (isset($workflow["11"]) && $init_image_base64 !== "TRAY_IMAGE_USED") {
            $fibo_raw_nodes[] = ["11", 0];
        } else {
            // Si el nodo 11 era solo un duplicado de la bandeja creado por Fase 7, lo limpiamos
            unset($workflow["11"]);
        }

        // B) Añadimos todas las imágenes de la bandeja multicarga en orden
        if (!empty($tray_comfy_filenames)) {
            foreach ($tray_comfy_filenames as $index => $filename) {
                if (count($fibo_raw_nodes) >= 9) break;
                $node_load = "11_fibo_tray_" . $index;
                $workflow[$node_load] = [
                    "inputs" => ["image" => $filename, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $fibo_raw_nodes[] = [$node_load, 0];
            }
        }

        // C) Escalamos cada imagen con FluxKontextImageScale (~1MP óptimo) antes de meterla en TextEncodeFibo2
        foreach ($fibo_raw_nodes as $idx => $raw_source) {
            $num_img = $idx + 1;
            $scale_node_id = "11_fibo_scale_" . $num_img;
            $workflow[$scale_node_id] = [
                "inputs" => ["image" => $raw_source],
                "class_type" => "FluxKontextImageScale"
            ];
            $fibo_inputs["images.image_" . $num_img] = [$scale_node_id, 0];
        }

        $workflow["6"] = [
            "inputs" => $fibo_inputs,
            "class_type" => "TextEncodeFibo2"
        ];

        $current_positive = ["6", 0];
        $current_negative = ["6", 1];

        // 🎚️ Con 1 imagen sin máscara manda Denoise (I2I); con máscara o varias refs, 1.0 y lienzo limpio de TextEncodeFibo2
        $sampler_denoise = (count($fibo_raw_nodes) === 1 && empty($mask_data_base64)) ? $denoise_slider : 1.0;

        if ((!empty($mask_data_base64) || $sampler_denoise < 1.0) && !isset($workflow["11"]) && isset($workflow["13"]) && !empty($fibo_raw_nodes)) {
            $workflow["13"]["inputs"]["image"] = $fibo_raw_nodes[0];
        }

        if ($sampler_denoise >= 1.0 || !isset($workflow["14"])) {
            unset($workflow["5"], $workflow["12"], $workflow["14"]);
            if (empty($mask_data_base64)) {
                unset($workflow["13"]);
            }
            if (isset($workflow["12_noise"])) unset($workflow["12_noise"]);

            $current_latent  = ["6", 2];
            $sampler_denoise = 1.0;
        }

        $meta_modo = 'Fibo 2.0 Edit (' . count($fibo_raw_nodes) . ' img' . (!empty($mask_data_base64) ? ' + Mask' : '') . ')';
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN FLUX 2 KLEIN EDIT & MULTICARGA (Kontext Conditioner)
    // ==============================================================================
    $is_flux2 = !$is_flux3 && (strpos($model_lower, 'flux2') !== false || strpos($model_lower, 'klein') !== false || strpos($model_lower, 'kontext') !== false);

    if ($is_flux2 && (!empty($init_image_base64) || !empty($tray_comfy_filenames)) && !$is_outpainting) {
        
        // 1. Agrupar Imágenes unificando Visor Principal + Bandeja Multicarga
        $kontext_images = [];
        
        // A) Si hay una imagen real en el visor principal (que no sea el eco de la bandeja), va la primera
        if (isset($workflow["11"]) && $init_image_base64 !== "TRAY_IMAGE_USED") {
            $kontext_images[] = ["11", 0];
        } else {
            unset($workflow["11"]);
        }

        // B) Añadimos las imágenes de la bandeja en orden
        if (!empty($tray_comfy_filenames)) {
            foreach ($tray_comfy_filenames as $index => $filename) {
                $node_id = "11_tray_" . $index;
                $workflow[$node_id] = [
                    "inputs" => ["image" => $filename, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $kontext_images[] = [$node_id, 0];
            }
        }

        // 👇 FRENO CON AVISO AL USUARIO (MÁXIMO 3 IMÁGENES EN FLUX 2 KLEIN) 👇
        if (count($kontext_images) > 3) {
            echo json_encode(['error' => __('err_flux2_max_images') ?? 'Flux 2 Klein solo admite un máximo de 3 imágenes simultáneas. Por favor, elimina alguna de la bandeja.']);
            exit();
        }
        // 👆 ----------------------------------------------------------------- 👆

        // 2. Construimos la estructura base del Conditioner
        $inputs_pos = [
            "prompt" => $posPrompt, 
            "target_resolution" => 1024,
            "alignment" => 16,
            "upscale_method" => "lanczos",
            "guidance" => $flux_guidance ?? 3.5,
            "system_prompt_mode" => "none",
            "vae_tiling" => false,
            "custom_system_prompt" => "",
            "clip" => [$base_clip_node, $base_clip_index],
            "vae" => [$base_vae_node, $base_vae_index] 
        ];
        
        // 3. Inyectamos dinámicamente image1, image2, image3...
        $contador = 1;
        foreach ($kontext_images as $node_ref) {
            $inputs_pos["image" . $contador] = $node_ref;
            $inputs_pos["image" . $contador . "_strength"] = 1.0;
            $inputs_pos["image" . $contador . "_resolution"] = 1024;
            $contador++;
        }
        
        // 4. Replicamos todo exactamente igual para el Negativo
        $inputs_neg = $inputs_pos;
        $inputs_neg["prompt"] = $neg_prompt;

        $workflow["6"] = [
            "inputs" => $inputs_pos,
            "class_type" => "Flux2KontextConditioner"
        ];
        
        $workflow["7"] = [
            "inputs" => $inputs_neg,
            "class_type" => "Flux2KontextConditioner" 
        ];
        
        // 5. Matamos el FluxGuidance estándar para evitar conflictos
        if (isset($workflow["600"])) {
            $current_positive = ["6", 0]; 
            unset($workflow["600"]);
        }
        
       // 6. Modo edición dinámico: Con 1 imagen sin máscara manda Denoise (I2I); con máscara o varias, 1.0 y lienzo limpio
        $panel_denoise = isset($_POST['denoise']) ? (float)$_POST['denoise'] : 1.0;
        $sampler_denoise = (count($kontext_images) === 1 && empty($mask_data_base64)) ? $panel_denoise : 1.0;

        if ((!empty($mask_data_base64) || $sampler_denoise < 1.0) && !isset($workflow["11"]) && isset($workflow["13"])) {
            $workflow["13"]["inputs"]["image"] = $kontext_images[0];
        }

        if ($sampler_denoise >= 1.0 || !isset($workflow["14"])) {
            unset($workflow["12"], $workflow["14"]);
            if (empty($mask_data_base64)) {
                unset($workflow["13"]);
            }
            if (isset($workflow["12_noise"])) unset($workflow["12_noise"]);

            $workflow["5"] = [
                "inputs" => ["width" => $width, "height" => $height, "batch_size" => $batch_size],
                "class_type" => "EmptyFlux2LatentImage"
            ];
            $current_latent = ["5", 0];
            $sampler_denoise = 1.0;
        }

        $meta_modo = 'Flux 2 Klein Edit (' . count($kontext_images) . ' img' . (!empty($mask_data_base64) ? ' + Mask' : '') . ')';
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN NATIVA FLUX 3 & FLUX 3 KLEIN (SINGLE & MULTI-IMAGE EDIT HASTA 9 FOTOS)
    // ==============================================================================
    if ($is_flux3 && (!empty($init_image_base64) || !empty($tray_comfy_filenames)) && !$is_outpainting) {	
        
        // 1. Recolectamos todas las imágenes unificando Visor Principal + Bandeja Multicarga (hasta 9)
        $flux3_ref_nodes = [];

        // A) Si hay una imagen en el visor principal que NO sea el eco de la bandeja, va como imagen 1
        if (isset($workflow["11"]) && $init_image_base64 !== "TRAY_IMAGE_USED") {
            $flux3_ref_nodes[] = ["11", 0];
        } else {
            unset($workflow["11"]);
        }

        // B) Añadimos las imágenes de la Bandeja Multicarga en orden
        if (!empty($tray_comfy_filenames)) {
            foreach ($tray_comfy_filenames as $index => $filename) {
                if (count($flux3_ref_nodes) >= 9) break;
                $node_load = "11_f3_tray_" . $index;
                $workflow[$node_load] = [
                    "inputs" => ["image" => $filename, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $flux3_ref_nodes[] = [$node_load, 0];
            }
        }

        // 2. Codificamos cada referencia con el VAE y la encadenamos con ReferenceLatent (100% Nativo ComfyUI)
        foreach ($flux3_ref_nodes as $idx => $img_source) {
            $num = $idx + 1;
            $scale_id = "610_f3_scale_" . $num;
            $vae_id   = "611_f3_vae_" . $num;
            $ref_pos  = "612_f3_refpos_" . $num;
            $ref_neg  = "613_f3_refneg_" . $num;

            // Escalamos suavemente la referencia a ~1MP conservando su aspecto mediante FluxKontextImageScale
            $workflow[$scale_id] = [
                "inputs" => ["image" => $img_source],
                "class_type" => "FluxKontextImageScale"
            ];

            $workflow[$vae_id] = [
                "inputs" => [
                    "pixels" => [$scale_id, 0],
                    "vae" => [$base_vae_node, $base_vae_index]
                ],
                "class_type" => "VAEEncode"
            ];

            $workflow[$ref_pos] = [
                "inputs" => [
                    "conditioning" => $current_positive,
                    "latent" => [$vae_id, 0]
                ],
                "class_type" => "ReferenceLatent"
            ];
            $current_positive = [$ref_pos, 0];

            $workflow[$ref_neg] = [
                "inputs" => [
                    "conditioning" => $current_negative,
                    "latent" => [$vae_id, 0]
                ],
                "class_type" => "ReferenceLatent"
            ];
            $current_negative = [$ref_neg, 0];
        }

        // 3. Con 1 imagen sin máscara manda Denoise (I2I); con máscara o varias refs, 1.0 y lienzo limpio
        $sampler_denoise = (count($flux3_ref_nodes) === 1 && empty($mask_data_base64)) ? $denoise_slider : 1.0;

        if ((!empty($mask_data_base64) || $sampler_denoise < 1.0) && !isset($workflow["11"]) && isset($workflow["13"]) && !empty($flux3_ref_nodes)) {
            $workflow["13"]["inputs"]["image"] = $flux3_ref_nodes[0];
        }

        if ($sampler_denoise >= 1.0 || !isset($workflow["14"])) {
            unset($workflow["12"], $workflow["14"]);
            if (empty($mask_data_base64)) {
                unset($workflow["13"]);
            }
            if (isset($workflow["12_noise"])) unset($workflow["12_noise"]);

            $workflow["5"] = [
                "inputs" => ["width" => $width, "height" => $height, "batch_size" => $batch_size],
                "class_type" => "EmptyFlux2LatentImage"
            ];
            $current_latent = ["5", 0];
            $sampler_denoise = 1.0;
        }

        $meta_modo = 'Flux 3 Multi-Ref Edit (' . count($flux3_ref_nodes) . ' img' . (!empty($mask_data_base64) ? ' + Mask' : '') . ')';
    }

    // ==============================================================================
    // 🌟 LORAS
    // ==============================================================================
    $lora_node_id = 700; 

    if (is_array($lora_names) && count($lora_names) > 0) {
        for ($j = 0; $j < count($lora_names); $j++) {
            $lname = trim($lora_names[$j]); if (empty($lname)) continue; 
            
            // AUTOMATIZACIÓN CARPETA CHROMA (Solo si no trae ruta manual)
            if ($is_chroma && strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                $lname = "Chroma\\" . $lname;
            }
			
			// AUTOMATIZACIÓN CARPETA FIBO (Solo si no trae ruta manual)
			if ($is_fibo2 && strpos($lname, '\\') === false && strpos($lname, '/') === false) { 
				$lname = "Fibo\\" . $lname; 
			}
            
            // AUTOMATIZACIÓN CARPETA KREA2 (Solo si no trae ruta manual)
            if (isset($is_krea2) && $is_krea2 && strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                $lname = "Krea2\\" . $lname;
            }
			
			// =========================================================
            // --- NUEVO: AUTOMATIZACIÓN CARPETAS HUNYUAN, HIDREAM y ANIMA ---
            // =========================================================
            if ($is_hunyuan && strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                $lname = "Hunyuan\\" . $lname; // (o "HunyuanImage\\" si prefieres ese nombre en tu disco)
            }
            
            if ($is_hidream && strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                $lname = "HiDream\\" . $lname;
            }
			
			if ($is_anima && strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                $lname = "Anima\\" . $lname;
            }
            // =========================================================
            
            $lstr = floatval($lora_strengths_high[$j] ?? 0.8); $curr_node = (string)$lora_node_id;
            
            if (isset($is_krea2) && $is_krea2) {
                // Krea-2 exige cargar LoRAs solo al modelo (bypass del CLIP)
                $workflow[$curr_node] = [ 
                    "inputs" => [ 
                        "lora_name" => $lname, "strength_model" => $lstr, 
                        "model" => [$current_model_node, 0] 
                    ], 
                    "class_type" => "LoraLoaderModelOnly" 
                ];
                $current_model_node = $curr_node; 
            } else {
                // Comportamiento Universal para el resto de Modelos
                $workflow[$curr_node] = [ 
                    "inputs" => [ 
                        "lora_name" => $lname, "strength_model" => $lstr, "strength_clip" => $lstr, 
                        "model" => [$current_model_node, 0], "clip" => [$base_clip_node, $base_clip_index] 
                    ], 
                    "class_type" => "LoraLoader" 
                ];
                $current_model_node = $curr_node; 
                $base_clip_node = $curr_node; $base_clip_index = 1; 
            }
            
            $lora_node_id++;
            $lora_metadata_list[] = basename($lname, '.safetensors') . " ($lstr)";
        }
        $workflow["6"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index];
        $workflow["7"]["inputs"]["clip"] = [$base_clip_node, $base_clip_index];
    }
    
    // --- SHIFT DE CHROMA (CLONADO DEL JSON: Va DESPUÉS de los LoRAs) ---
    if ($is_chroma) {
        $workflow["850_shift"] = [
            "inputs" => [
                "max_shift" => ($user_shift !== null) ? $user_shift : 1.15,
                "base_shift" => 0.50,
                "width" => $width,
                "height" => $height,
                "model" => [$current_model_node, 0]
            ],
            "class_type" => "ModelSamplingFlux"
        ];
        $current_model_node = "850_shift"; 
    }
    
    // =========================================================================
    // --- NUEVO: SHIFT DE HIDREAM (ModelSamplingSD3 con Shift 3.0) ---
    // =========================================================================
    if ($is_hidream) {
        $hidream_shift = ($user_shift !== null) ? $user_shift : 3.0; // Si el usuario lo cambió, lo usamos
        
        $workflow["850_hidream_shift"] = [
            "inputs" => [
                "shift" => $hidream_shift,
                "model" => [$current_model_node, 0]
            ],
            "class_type" => "ModelSamplingSD3" 
        ];
        // Actualizamos el puntero para que el KSampler reciba este nodo automáticamente
        $current_model_node = "850_hidream_shift"; 
    }
    // =========================================================================
	
	// =========================================================================
    // --- NUEVO: SKIP LAYER GUIDANCE PARA MOSS-IMAGE (Capa 22 Oficial) ---
    // =========================================================================
    if ($is_moss) {
        if ($user_shift !== null) {
            $workflow["849_moss_shift"] = [
                "inputs" => [
                    "shift" => $user_shift,
                    "model" => [$current_model_node, 0]
                ],
                "class_type" => "ModelSamplingAuraFlow"
            ];
            $current_model_node = "849_moss_shift";
        }

   // Si usamos CFG > 1.0 (modelo base/SFT), activamos el SkipLayerGuidance en la capa 22
        if ($cfg > 1.2) {
            $workflow["850_moss_slg"] = [
                "inputs" => [
                    "double_layers" => "",
                    "single_layers" => "22",
                    "start_percent" => 0.0,
                    "end_percent" => 1.0,
                    "model" => [$current_model_node, 0]
                ],
                "class_type" => "SkipLayerGuidanceDiTSimple"
            ];
            $current_model_node = "850_moss_slg";
        }
    }
    // =========================================================================

    // =========================================================================
    // --- SAGE ATTENTION PARA FIBO 2.0 (Evita desborde de VRAM en Edición) ---
    // =========================================================================
    if ($is_fibo2) {
        $workflow["850_fibo_sage"] = [
            "inputs" => [
                "sage_attention" => "auto",
                "allow_compile" => false,
                "model" => [$current_model_node, 0]
            ],
            "class_type" => "PathchSageAttentionKJ"
        ];
        $current_model_node = "850_fibo_sage";
    }

    // --- WRAPPERS OBLIGATORIOS PARA QWEN 2 CLÁSICO (2511 Edit) ---
    if ($is_qwen && !$is_qwen21 && !empty($init_image_base64)) {
        $workflow["850_qwen_aura"] = [
            "inputs" => [
                "shift" => ($user_shift !== null) ? $user_shift : 3.0,
                "model" => [$current_model_node, 0]
            ],
            "class_type" => "ModelSamplingAuraFlow"
        ];
        $workflow["851_qwen_cfg"] = [
            "inputs" => [
                "strength" => 1.0,
                "pre_cfg" => false,
                "model" => ["850_qwen_aura", 0]
            ],
            "class_type" => "CFGNorm"
        ];
        $current_model_node = "851_qwen_cfg"; 
    }
	
	// --- FLOW SHIFT UNIVERSAL BAJO DEMANDA (Solo si el usuario escribió un valor en la UI) ---
    $ya_tiene_shift = isset($workflow["850_shift"])
        || isset($workflow["850_hidream_shift"])
        || isset($workflow["849_moss_shift"])
        || isset($workflow["850_qwen_aura"]);

    if ($user_shift !== null && !$ya_tiene_shift) {
        if ($is_flux || $is_fibo2) {
            $workflow["852_user_shift"] = [
                "inputs" => [
                    "max_shift" => $user_shift,
                    "base_shift" => 0.50,
                    "width" => $width,
                    "height" => $height,
                    "model" => [$current_model_node, 0]
                ],
                "class_type" => "ModelSamplingFlux"
            ];
            $current_model_node = "852_user_shift";
        } elseif ($is_sd35 || $is_hunyuan) {
            $workflow["852_user_shift"] = [
                "inputs" => [
                    "shift" => $user_shift,
                    "model" => [$current_model_node, 0]
                ],
                "class_type" => "ModelSamplingSD3"
            ];
            $current_model_node = "852_user_shift";
        } elseif ($is_zimage || $is_qwen || $is_anima || $is_krea2) {
            $workflow["852_user_shift"] = [
                "inputs" => [
                    "shift" => $user_shift,
                    "model" => [$current_model_node, 0]
                ],
                "class_type" => "ModelSamplingAuraFlow"
            ];
            $current_model_node = "852_user_shift";
        }
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN KREA-2 NATIVA (IMG2IMG SIMPLE Y REFERENCIA MÚLTIPLE)
    // ==============================================================================
    if ($is_krea2 && $comfy_image_filename !== "none") {
        
        // 1. Calculamos cuántas imágenes reales ha subido el usuario (Visor + Bandeja)
        if ($init_image_base64 === "TRAY_IMAGE_USED") {
            // El visor principal estaba vacío y tomó la foto 1 de la bandeja
            $total_imgs_krea = count($tray_comfy_filenames);
            $segunda_imagen_krea = $tray_comfy_filenames[2] ?? null;
        } else {
            // Hay 1 foto en el visor principal + las que haya en la bandeja
            $total_imgs_krea = 1 + count($tray_comfy_filenames);
            $segunda_imagen_krea = $tray_comfy_filenames[1] ?? null;
        }

        // 👇 FRENO CON AVISO AL USUARIO (MÁXIMO 2 IMÁGENES EN KREA-2) 👇
        if ($total_imgs_krea > 2) {
            echo json_encode([
                'error' => __('err_krea2_max_images') ?? 'Krea-2 solo admite un máximo de 2 imágenes simultáneas (Imagen A + Imagen B). Por favor, elimina alguna de la bandeja.'
            ]);
            exit();
        }
        // 👆 ---------------------------------------------------------- 👆

        $doble_imagen = !empty($segunda_imagen_krea);
        $prompt_texto = trim($posPrompt);

        // Gestión de LoRA estrictamente a través de la UI (Cero rutas fijadas a fuego)
        $lora_krea = (!empty($lora_names[0]) && strtolower(trim($lora_names[0])) !== 'ninguno') ? trim($lora_names[0]) : "";
        $lora_fuerza = isset($lora_strengths_high[0]) ? floatval($lora_strengths_high[0]) : 1.0;

        // 🎚️ CAPTURAMOS EL DESLIZADOR DE LA INTERFAZ (En modo de 2 imágenes forzamos 1.0 para que cree en lienzo limpio)
        $panel_denoise = isset($_POST['denoise']) ? floatval($_POST['denoise']) : 1.0;
        $slider_denoise_final = (!$doble_imagen) ? $panel_denoise : 1.0;

        // Nodos Base de la arquitectura Krea-2
        $workflow = [
            "57" => [ "class_type" => "VAELoader", "inputs" => [ "vae_name" => "qwen_image_vae.safetensors" ] ],
            "56" => [ "class_type" => "CLIPLoader", "inputs" => [ "clip_name" => "qwen3vl_4b_fp8_scaled.safetensors", "type" => "krea2", "device" => "default" ] ],
            "55" => [ "class_type" => "UNETLoader", "inputs" => [ "unet_name" => $model_path, "weight_dtype" => "default" ] ]
        ];
        
        $current_model_node = "55";
        
       // Si el usuario seleccionó un LoRA en la web, lo aplicamos
		if (!empty($lora_krea)) {
			$workflow["127"] = [ "class_type" => "LoraLoaderModelOnly", "inputs" => [ "lora_name" => $lora_krea, "strength_model" => $lora_fuerza, "model" => ["55", 0] ] ];
			$current_model_node = "127";
			$lora_metadata_list[] = basename($lora_krea, '.safetensors') . " ($lora_fuerza)";
		}
		
		if ($user_shift !== null) {
			$workflow["128_krea_shift"] = [
				"class_type" => "ModelSamplingAuraFlow",
				"inputs" => [
					"shift" => $user_shift,
					"model" => [$current_model_node, 0]
				]
			];
			$current_model_node = "128_krea_shift";
		}
        
        // Preparación Imagen Principal (Sirve para ambos modos)
        $workflow["72"]  = [ "class_type" => "LoadImage", "inputs" => [ "image" => $comfy_image_filename ] ];
        $workflow["123"] = [ "class_type" => "ImageResizeKJv2", "inputs" => [ "width" => 1024, "height" => 1024, "upscale_method" => "lanczos", "keep_proportion" => "resize", "pad_color" => "0, 0, 0", "crop_position" => "center", "divisible_by" => 2, "device" => "cpu", "image" => ["72", 0] ] ];
        
        // Nodo 73: Imagen real codificada (Imprescindible para usar el deslizador Denoise en Img2Img)
        $workflow["73"]  = [ "class_type" => "VAEEncode", "inputs" => [ "pixels" => ["123", 0], "vae" => ["57", 0] ] ];
        
        // Nodo 135: Lienzo vacío (Para reconstrucciones completas)
        $workflow["121"] = [ "class_type" => "GetImageSize", "inputs" => [ "image" => ["123", 0] ] ];
        $workflow["135"] = [ "class_type" => "EmptySD3LatentImage", "inputs" => [ "width" => ["121", 0], "height" => ["121", 1], "batch_size" => 1 ] ];
        
        // Arrays de conexión VLM
        $encode_inputs_pos = [ "prompt" => $prompt_texto, "grounding_px" => 0, "system_prompt" => "", "clip" => ["56", 0], "image" => ["123", 0] ];
        $encode_inputs_neg = [ "prompt" => $neg_prompt, "grounding_px" => 0, "system_prompt" => "", "clip" => ["56", 0], "image" => ["123", 0] ];
        $patch_inputs = [ "ref_boost" => 1.0, "fit_mode" => "fit", "model" => [$current_model_node, 0], "source_latent" => ["73", 0], "ref_boost_mask" => ["123", 3], "vae" => ["57", 0], "source_image" => ["123", 0] ];
        
        if ($doble_imagen) {
            // Cargamos la verdadera segunda imagen (ya sea la 2ª de la bandeja o la 1ª si había foto en el visor)
            $workflow["139"] = [ "class_type" => "LoadImage", "inputs" => [ "image" => $segunda_imagen_krea ] ];
            $workflow["140"] = [ "class_type" => "ImageResizeKJv2", "inputs" => [ "width" => 1024, "height" => 1024, "upscale_method" => "lanczos", "keep_proportion" => "resize", "pad_color" => "0, 0, 0", "crop_position" => "center", "divisible_by" => 2, "device" => "cpu", "image" => ["139", 0] ] ];
            $workflow["117"] = [ "class_type" => "VAEEncode", "inputs" => [ "pixels" => ["140", 0], "vae" => ["57", 0] ] ];
            
            $encode_inputs_pos["image_b"] = ["140", 0];
            $encode_inputs_neg["image_b"] = ["140", 0];
            
            // Bajamos ligeramente el boost de 1.0 a 0.75 en modo dual para que no bloquee la creatividad del prompt
            $patch_inputs["ref_boost"]   = 0.75;
            $patch_inputs["ref_boost_a"] = 0.75;
            $patch_inputs["source_latent_b"] = ["117", 0];
            $patch_inputs["source_image_b"] = ["140", 0];
            
            $meta_modo = 'Krea-2 Dual Image';
            
            // Decisión inteligente de Latente:
            // Si el usuario deja el Denoise a 1.0, le damos un lienzo vacío para crear desde cero guiado por 2 imágenes.
            // Si baja el Denoise (< 1.0), le pasamos el latente de su foto base para que la modifique sutilmente.
            $latent_final = ($slider_denoise_final >= 1.0) ? ["135", 0] : ["73", 0];
            
        } else {
            // Img2Img Normal (1 sola imagen)
            $meta_modo = 'Krea-2 Img2Img';
            $latent_final = ["73", 0];
        }
        
        $workflow["119"] = [ "class_type" => "Krea2EditGroundedEncode", "inputs" => $encode_inputs_pos ];
        $workflow["85"]  = [ "class_type" => "Krea2EditGroundedEncode", "inputs" => $encode_inputs_neg ];
        $workflow["120"] = [ "class_type" => "Krea2EditModelPatch", "inputs" => $patch_inputs ];
        
        // 🚀 KSampler completamente gobernado por el slider de la interfaz
        $workflow["53"] = [ "class_type" => "KSampler", "inputs" => [ "seed" => $seed, "steps" => $steps, "cfg" => $cfg, "sampler_name" => $sampler, "scheduler" => $scheduler, "denoise" => $slider_denoise_final, "model" => ["120", 0], "positive" => ["119", 0], "negative" => ["85", 0], "latent_image" => $latent_final ] ];
        
        $workflow["54"] = [ "class_type" => "VAEDecode", "inputs" => [ "samples" => ["53", 0], "vae" => ["57", 0] ] ];
        $krea_output_img = ["54", 0];

        if (!empty($mask_data_base64) && !$is_outpainting && !empty($res_mask['name'])) {
            $workflow["150_krea_mask_load"] = [
                "class_type" => "LoadImage",
                "inputs" => ["image" => $res_mask['name'], "upload" => "image"]
            ];
            $workflow["151_krea_mask_scale"] = [
                "class_type" => "ImageScale",
                "inputs" => [
                    "upscale_method" => "bilinear",
                    "width" => ["121", 0],
                    "height" => ["121", 1],
                    "crop" => "disabled",
                    "image" => ["150_krea_mask_load", 0]
                ]
            ];
            $workflow["152_krea_mask_i2m"] = [
                "class_type" => "ImageToMask",
                "inputs" => ["channel" => "red", "image" => ["151_krea_mask_scale", 0]]
            ];
            $krea_output_img = inyectarComposicionMascaraNativa(
                $workflow, ["123", 0], ["54", 0], ["152_krea_mask_i2m", 0], $mask_blur, '153_krea_m_'
            );
            $meta_modo .= ' + Mask';
        }

        $workflow["9"] = [ "class_type" => "PreviewImage", "inputs" => [ "images" => $krea_output_img ] ];

        $current_image_node = "9";
        goto EJECUTAR_COMFYUI;
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN MINIMAX H3 IMAGE (T2I & R2I MULTICARGA HASTA 9 IMÁGENES)
    // ==============================================================================
    if ($is_minimax && !$is_video_mode) {
        
        // 1. Múltiplos de 32 obligatorios para la malla latente de MiniMax
        $width  = max(256, intval(floor($width / 32) * 32));
        $height = max(256, intval(floor($height / 32) * 32));

        // 2. Nombres directos de componentes (con soporte a personalización desde la BD)
        $clip_mm_name = $te1 ?: "qwen3vl_32b_minimax_h3_nvfp4_awq.safetensors";
        $aud_vae_mm   = "minimax_h3_audio_vae_fp32.safetensors";
        $img_vae_mm   = (!empty($vae_requerido) && stripos($vae_requerido, 'image') !== false)
            ? basename(str_replace('\\', '/', $vae_requerido))
            : ($is_minimax_img ? "minimax_h3_image_vae_fp16.safetensors" : "minimax_h3_t1_image_vae_step1597.safetensors");

        // 3. Recolectamos las imágenes de referencia (Visor Principal + Bandeja Multicarga hasta 9 fotos)
        $mm_ref_files = [];
        if (!empty($comfy_image_filename) && $comfy_image_filename !== "none" && $init_image_base64 !== "TRAY_IMAGE_USED") {
            $mm_ref_files[] = $comfy_image_filename;
        }
        if (!empty($tray_comfy_filenames)) {
            foreach ($tray_comfy_filenames as $t_file) {
                if (count($mm_ref_files) >= 9) break;
                $mm_ref_files[] = $t_file;
            }
        }

        // 4. Normalización técnica de etiquetas de la UI (<|image_1|> -> <Picture 1> y [S1] -> <S1>)
        $prompt_mm_img = preg_replace('/<\|image_(\d+)\|>/i', '<Picture $1>', $posPrompt);
        $prompt_mm_img = preg_replace('/<image[\s_](\d+)>/i', '<Picture $1>', $prompt_mm_img);
        $prompt_mm_img = preg_replace('/\[S(\d+)\]/i', '<S$1>', $prompt_mm_img);

        if (!empty($mm_ref_files)) {
            $etiquetas_faltantes = [];
            for ($i = 1; $i <= count($mm_ref_files); $i++) {
                if (stripos($prompt_mm_img, "<Picture $i>") === false) {
                    $etiquetas_faltantes[] = "<Picture $i>";
                }
            }
            if (!empty($etiquetas_faltantes)) {
                $prompt_mm_img = implode(' ', $etiquetas_faltantes) . " " . $prompt_mm_img;
            }
        }

        // 5. Construcción base (MiniMax-H3-Image no usa Audio VAE)
        $workflow = [
            "119" => [
                "inputs" => ["vae_name" => $img_vae_mm],
                "class_type" => "VAELoader"
            ],
            "128" => [
                "inputs" => ["clip_name" => $clip_mm_name, "type" => "minimax", "device" => "default"],
                "class_type" => "CLIPLoader"
            ],
            "127" => $is_gguf
                ? ["inputs" => ["unet_name" => $model_path], "class_type" => "UnetLoaderGGUF"]
                : ["inputs" => ["unet_name" => $model_path, "weight_dtype" => "default"], "class_type" => "UNETLoader"]
        ];
        if (!$is_minimax_img) {
            $workflow["151"] = [
                "inputs" => ["vae_name" => $aud_vae_mm],
                "class_type" => "VAELoader"
            ];
        }

        $mm_model_out = ["127", 0];

        // 6. Encadenado nativo de múltiples LoRAs (LoraLoaderModelOnly)
        if (!empty($lora_names) && is_array($lora_names)) {
            $mm_lora_id = 700;
            foreach ($lora_names as $idx => $lname) {
                $lname = trim($lname);
                if (empty($lname) || strtolower($lname) === 'ninguno') continue;
                $lstr = floatval($lora_strengths_high[$idx] ?? 0.8);

                if (strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                    $lname = "minimax_h3/" . $lname;
                }
                if (!str_ends_with(strtolower($lname), '.safetensors')) {
                    $lname .= '.safetensors';
                }

                $node_l = (string)$mm_lora_id;
                $workflow[$node_l] = [
                    "inputs" => [
                        "lora_name" => $lname,
                        "strength_model" => $lstr,
                        "model" => $mm_model_out
                    ],
                    "class_type" => "LoraLoaderModelOnly"
                ];
                $mm_model_out = [$node_l, 0];
                $mm_lora_id++;
                $lora_metadata_list[] = basename($lname, '.safetensors') . " ($lstr)";
            }
        }

        if ($is_minimax_img) {
            // 7A. Condicionador Nativo MiniMaxH3ImageConditioning (T2I + Edición hasta 9 refs, 1-indexed)
            $mm_cond_inputs = [
                "prompt" => $prompt_mm_img,
                "width"  => $width,
                "height" => $height,
                "clip"   => ["128", 0],
                "vae"    => ["119", 0]
            ];

            foreach ($mm_ref_files as $idx => $r_file) {
                $num_img = $idx + 1;
                $load_id = "175_mm_ref_" . $num_img;
                $workflow[$load_id] = [
                    "inputs" => ["image" => $r_file, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $mm_cond_inputs["images.image_" . $num_img] = [$load_id, 0];
            }

            $workflow["136"] = [
                "inputs" => $mm_cond_inputs,
                "class_type" => "MiniMaxH3ImageConditioning"
            ];
            $workflow["136_neg"] = [
                "inputs" => ["conditioning" => ["136", 0]],
                "class_type" => "ConditioningZeroOut"
            ];

            $mm_latent_out = ["136", 1];
            if ($batch_size > 1) {
                $workflow["199_batch"] = [
                    "inputs" => ["amount" => $batch_size, "samples" => ["136", 1]],
                    "class_type" => "RepeatLatentBatch"
                ];
                $mm_latent_out = ["199_batch", 0];
            }

            // 8A. KSampler Destilado (6 pasos, CFG 1.0, euler / simple) + VAEDecodeTiled (protección 16 GB VRAM)
            $steps     = ($user_steps > 0) ? $steps : 6;
            $cfg       = (isset($_POST['cfg']) && is_numeric($_POST['cfg'])) ? floatval($_POST['cfg']) : 1.0;
            $sampler   = !empty($_POST['sampler']) ? $sampler : 'euler';
            $scheduler = !empty($_POST['scheduler']) ? $scheduler : 'simple';

            $mm_pos_cond = ["136", 0];
			if (!empty($refmods_activos)) {
				$mm_pos_cond = inyectarNodosRefModsMiniMax(
					  $workflow, $mm_pos_cond, $refmods_activos, $refmod_retention, $refmod_metadata_list, 'mm_img_rm_'
				);
			}
			
			$workflow["198"] = [
                "inputs" => [
                    "seed"         => $seed,
                    "steps"        => $steps,
                    "cfg"          => $cfg,
                    "sampler_name" => $sampler,
                    "scheduler"    => $scheduler,
                    "denoise"      => 1.0,
                    "model"        => $mm_model_out,
                    "positive" => $mm_pos_cond,
                    "negative"     => ["136_neg", 0],
                    "latent_image" => $mm_latent_out
                ],
                "class_type" => "KSampler"
            ];
            $workflow["122"] = [
                "inputs" => [
                    "samples"          => ["198", 0],
                    "vae"              => ["119", 0],
                    "tile_size"        => 512,
                    "overlap"          => 64,
                    "temporal_size"    => 64,
                    "temporal_overlap" => 8
                ],
                "class_type" => "VAEDecodeTiled"
            ];
        } else {
            // 7B. Condicionador Multimodal MiniMaxH3ReferenceToVideo (Modelo vídeo usado en Modo Imagen)
            $mm_cond_inputs = [
                "prompt" => $prompt_mm_img,
                "width" => $width,
                "height" => $height,
                "length" => 5,
                "ref_image_size" => "match",
                "clip" => ["128", 0],
                "vae" => ["119", 0],
                "audio_vae" => ["151", 0]
            ];

            foreach ($mm_ref_files as $idx => $r_file) {
                $load_id = "175_mm_ref_" . $idx;
                $workflow[$load_id] = [
                    "inputs" => ["image" => $r_file, "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $mm_cond_inputs["ref_images.ref_image_" . $idx] = [$load_id, 0];
            }

            $workflow["136"] = [
                "inputs" => $mm_cond_inputs,
                "class_type" => "MiniMaxH3ReferenceToVideo"
            ];

            // 8B. Muestreo 2D de 1 Frame (EmptyLatentImage + SamplerCustomAdvanced)
            $mm_sampler   = !empty($_POST['sampler']) ? $sampler : 'res_multistep';
            $mm_scheduler = !empty($_POST['scheduler']) ? $scheduler : 'simple';
            $mm_steps = ($user_steps > 0) ? $steps : 20;

            $workflow["199"] = [
                "inputs" => ["width" => $width, "height" => $height, "batch_size" => $batch_size],
                "class_type" => "EmptyLatentImage"
            ];
            $workflow["129"] = [
                "inputs" => ["noise_seed" => $seed],
                "class_type" => "RandomNoise"
            ];
            $workflow["123"] = [
                "inputs" => ["sampler_name" => $mm_sampler],
                "class_type" => "KSamplerSelect"
            ];
            $workflow["124"] = [
                "inputs" => ["scheduler" => $mm_scheduler, "steps" => $mm_steps, "denoise" => 1.0, "model" => $mm_model_out],
                "class_type" => "BasicScheduler"
            ];
            $mm_pos_cond = ["136", 0];
			if (!empty($refmods_activos)) {
				$mm_pos_cond = inyectarNodosRefModsMiniMax(
					$workflow, $mm_pos_cond, $refmods_activos, $refmod_retention, $refmod_metadata_list, 'mm_r2i_rm_'
				);
			}
			$workflow["126"] = [
                "inputs" => ["model" => $mm_model_out, "conditioning" => $mm_pos_cond],
                "class_type" => "BasicGuider"
            ];
            $workflow["198"] = [
                "inputs" => [
                    "noise" => ["129", 0],
                    "guider" => ["126", 0],
                    "sampler" => ["123", 0],
                    "sigmas" => ["124", 0],
                    "latent_image" => ["199", 0]
                ],
                "class_type" => "SamplerCustomAdvanced"
            ];
            $workflow["122"] = [
                "inputs" => ["samples" => ["198", 0], "vae" => ["119", 0]],
                "class_type" => "VAEDecode"
            ];
        }

        $current_image_node = "122";
		
		$current_image_node = "122";
        $mm_mask_applied = false;

        // Composición nativa por máscara en MiniMax H3 R2I (antes de Hi-Res Fix, Rembg y DDColor)
        if (!empty($mm_ref_files) && !empty($mask_data_base64) && !$is_outpainting && !empty($res_mask['name'])) {
            $mm_base_ref_id = $is_minimax_img ? "175_mm_ref_1" : "175_mm_ref_0";
            if (isset($workflow[$mm_base_ref_id])) {
                $workflow["180_mm_base_scale"] = [
                    "inputs" => [
                        "upscale_method" => "bilinear",
                        "width" => $width,
                        "height" => $height,
                        "crop" => "center",
                        "image" => [$mm_base_ref_id, 0]
                    ],
                    "class_type" => "ImageScale"
                ];
                $workflow["181_mm_mask_load"] = [
                    "inputs" => ["image" => $res_mask['name'], "upload" => "image"],
                    "class_type" => "LoadImage"
                ];
                $workflow["182_mm_mask_scale"] = [
                    "inputs" => [
                        "upscale_method" => "bilinear",
                        "width" => $width,
                        "height" => $height,
                        "crop" => "center",
                        "image" => ["181_mm_mask_load", 0]
                    ],
                    "class_type" => "ImageScale"
                ];
                $workflow["183_mm_mask_i2m"] = [
                    "inputs" => ["channel" => "red", "image" => ["182_mm_mask_scale", 0]],
                    "class_type" => "ImageToMask"
                ];
                $mm_comp_out = inyectarComposicionMascaraNativa(
                    $workflow, ["180_mm_base_scale", 0], [$current_image_node, 0], ["183_mm_mask_i2m", 0], $mask_blur, '184_mm_m_'
                );
                $current_image_node = $mm_comp_out[0];
                $mm_mask_applied = true;
            }
        }

        // 9. Escalado de Alta Resolución (AuraSR GigaGAN o Modelo de Escalado Directo)
        if ($hires_fix) {
            $target_w = intval($width * $upscale_factor);
            $target_h = intval($height * $upscale_factor);

            if ($aurasr_enabled) {
                $workflow["400"] = [
                    "inputs" => ["model" => "AuraSR-v2.safetensors"],
                    "class_type" => "LoadAuraSR"
                ];
                $workflow["401"] = [
                    "inputs" => [
                        "avoid_seams" => true,
                        "AURASR_MODEL" => ["400", 0],
                        "IMAGE" => [$current_image_node, 0]
                    ],
                    "class_type" => "RunAuraSR"
                ];
                $workflow["402"] = [
                    "inputs" => [
                        "upscale_method" => "bicubic",
                        "width" => $target_w,
                        "height" => $target_h,
                        "crop" => "disabled",
                        "image" => ["401", 0]
                    ],
                    "class_type" => "ImageScale"
                ];
                $current_image_node = "402";
            } elseif ($seedvr2_enabled) {
                $sv2_cfg = obtenerConfigSeedVR2DesdeBD($pdo);
                if (!$sv2_cfg || empty($sv2_cfg['vae'])) {
                    echo json_encode(['error' => 'Registra el modelo SeedVR2 y su VAE en Administración para usarlo como Upscaler.']);
                    exit();
                }
                $sv2_out = inyectarNodosSeedVR2($workflow, [$current_image_node, 0], $sv2_cfg['model'], $sv2_cfg['vae'], $upscale_factor, $seed, $seedvr2_color, 'sv2_');
                $current_image_node = $sv2_out[0];
            } elseif (!empty($upscale_model)) {
                $workflow["400"] = [
                    "inputs" => ["model_name" => $upscale_model],
                    "class_type" => "UpscaleModelLoader"
                ];
                $workflow["401"] = [
                    "inputs" => [
                        "upscale_model" => ["400", 0],
                        "image" => [$current_image_node, 0]
                    ],
                    "class_type" => "ImageUpscaleWithModel"
                ];
                $workflow["402"] = [
                    "inputs" => [
                        "upscale_method" => "bicubic",
                        "width" => $target_w,
                        "height" => $target_h,
                        "crop" => "disabled",
                        "image" => ["401", 0]
                    ],
                    "class_type" => "ImageScale"
                ];
                $current_image_node = "402";
            }
        }

        if ($remove_background) {
            $rmbg_out = inyectarNodosRembg($workflow, [$current_image_node, 0], $rembg_cfg, false, 'rmbg_');
            $current_image_node = $rmbg_out[0];
        }
		
        if ($ddcolor_enabled && !$pure_ddcolor) {
            $workflow["501"] = [
                "inputs" => ["image" => [$current_image_node, 0], "model_input_size" => 512, "checkpoint" => $ddcolor_model],
                "class_type" => "DDColor_Colorize"
            ];
            $current_image_node = "501";
        }

        $workflow["9"] = [
            "inputs" => ["images" => [$current_image_node, 0]],
            "class_type" => "PreviewImage"
        ];
		
		$meta_modo = !empty($mm_ref_files)
            ? ('MiniMax H3 R2I (' . count($mm_ref_files) . ' img' . ($mm_mask_applied ? ' + Mask' : '') . ')')
            : 'MiniMax H3 T2I';
		
        goto EJECUTAR_COMFYUI;
    } // <-- ESTA LLAVE CIERRA EL BLOQUE DE MINIMAX IMAGE
	
	// ==============================================================================
    // 🌟 INYECCIÓN IDEOGRAM 4 (Vía JSON Plantilla Estricta)
    // ==============================================================================
    $is_ideogram = (strpos($model_lower, 'ideogram') !== false);
    
    // 👇 Fíjate que el IF ahora solo pregunta si es ideogram. Lo atrapa SIEMPRE.
    if ($is_ideogram) {
        
        // 🛑 ESCUDO ANTI-CRASH: Si el usuario intenta usar Img2Img con Ideogram, 
        // lo frenamos aquí mismo y le mostramos un aviso en la web.
       if (!empty($init_image_base64) || $is_outpainting) {
            echo json_encode(['error' => __('err_ideogram_t2i_only')]);
            exit();
        }
        
        $ruta_json = __DIR__ . '/../workflows/Ideogram4.json';
        
        $reemplazos = [
            '__SEED__' => $seed,
            '__WIDTH__' => $width,
            '__HEIGHT__' => $height,
            '__SAMPLER__' => $sampler,
            '__MODELO__' => $model_path,
            '__PROMPT_POSITIVO__' => $posPrompt
        ];

        // Cargamos el JSON e inyectamos los valores del usuario
        $workflow = cargarWorkflowJSON($ruta_json, $reemplazos);
        
        // --- 1. Lógica interna de calidad Ideogram ---
        // Ideogram no usa "steps" directos en el UI, usa 3 modos (Quality, Default, Turbo)
        // Convertimos los steps de Garty's Architect a esos modos para no romper la matemática
        $modo_calidad = "Quality";
        if ($steps <= 15) {
            $modo_calidad = "Turbo";
        } elseif ($steps > 15 && $steps <= 25) {
            $modo_calidad = "Default";
        }
        $workflow["98:156"]["inputs"]["choice"] = $modo_calidad;
        
        // --- 2. Inyección de LoRAs ---
        // Convertimos los punteros en arrays completos [nodo, puerto]
        $current_model_ideo = ["98:23", 0];
        $current_clip_ideo  = ["98:177", 0];
        
        if (!empty($lora_names)) {
            $l_id = 500;
            foreach ($lora_names as $j => $lname) {
                if (empty(trim($lname))) continue;
                $lstr = floatval($lora_strengths_high[$j] ?? 0.8);
                
                // Formateamos la ruta para Ideogram (Ajustado a ideogram4)
                if (strpos($lname, '\\') === false && strpos($lname, '/') === false) {
                    $lname = "ideogram4\\" . $lname;
                }
                
                $workflow[(string)$l_id] = [
                    "inputs" => [
                        "lora_name" => $lname,
                        "strength_model" => $lstr,
                        "strength_clip" => $lstr,
                        "model" => $current_model_ideo,
                        "clip" => $current_clip_ideo
                    ],
                    "class_type" => "LoraLoader"
                ];
                
                // ACTUALIZAMOS LOS PUNTEROS: 
                // El modelo sale por el puerto 0 y el CLIP por el puerto 1 del LoraLoader
                $current_model_ideo = [(string)$l_id, 0];
                $current_clip_ideo  = [(string)$l_id, 1];
                
                $l_id++;
            }
            
            // Actualizamos los nodos principales para que recojan la salida con los LoRAs
            $workflow["98:157"]["inputs"]["model"] = $current_model_ideo;
            $workflow["98:24"]["inputs"]["clip"] = $current_clip_ideo;
        }

        $current_image_node = "184"; // El nodo SaveImage
        goto EJECUTAR_COMFYUI;
    }
    
    // --- FASE EXTRA: DYNAMIC THRESHOLDING ---
    if ($dynamic_thresholding) {
        $mimic_value = $is_video_mode ? 3.5 : 7.0; 

        $workflow["800_dyn_thresh"] = [
            "class_type" => "DynamicThresholdingSimple",
            "inputs" => [
                "model" => [$current_model_node, 0],
                "mimic_scale" => $mimic_value, 
                "threshold_percentile" => 0.999
            ]
        ];
        $current_model_node = "800_dyn_thresh"; 
    }
    
	// Modelos de edición contextual que usan composición nativa por máscara (sin DetailerForEach)
    $usa_mascara_nativa = ($is_flux2 || $is_flux3 || $is_qwen || $is_fibo2);

    // --- ENSAMBLAJE DEL GENERADOR PRINCIPAL ---
    if ($inpaint_area === 'Only Masked' && !empty($mask_data_base64) && isset($workflow["23"]) && !$is_flux_fill && !$usa_mascara_nativa) {
	
	    $workflow["800"] = [
            "inputs" => [
                "mask" => ["23", 0],
                "combined" => false,
                "crop_factor" => 3.0,
                "bbox_fill" => false,
                "drop_size" => 10,
                "contour_fill" => false
            ],
            "class_type" => "MaskToSEGS"
        ];
        
        $workflow["801"] = [
            "inputs" => [
                "image" => ["13", 0], 
                "segs" => ["800", 0],
                "model" => [$current_model_node, 0],
                "clip" => [$base_clip_node, $base_clip_index],
                "vae" => [$base_vae_node, $base_vae_index],
                "positive" => $current_positive,
                "negative" => $current_negative,
                "guide_size" => 1024,
                "guide_size_for" => true,
                "max_size" => 1024,
                "seed" => $seed,
                "steps" => $steps,
                "cfg" => $cfg,
                "sampler_name" => $sampler,
                "scheduler" => $scheduler,
                "denoise" => $sampler_denoise,
                "feather" => $mask_blur, 
                "noise_mask" => ($inpaint_fill === 'latent_noise') ? true : false, 
                "force_inpaint" => true,
                "bbox_margin" => 10,
                "drop_size" => 10,
                "wildcard" => "",
                "cycle" => 1
            ],
            "class_type" => "DetailerForEach"
        ];
        
        $current_image_node = "801"; 
        
        unset($workflow["12"]);
        if (isset($workflow["12_noise"])) unset($workflow["12_noise"]);
        unset($workflow["14"]);
        
    } else { 
        
        // ==============================================================================
        // 🌟 INYECCIÓN DYNAMIC PROMPTS (Soporte YAML y Sintaxis Avanzada ComfyUI)
        // ==============================================================================
        
        // Comprobamos si el prompt positivo o negativo tienen sintaxis de wildcards viva
        if (strpos($posPrompt, '{') !== false || strpos($posPrompt, '__') !== false || strpos($neg_prompt, '{') !== false || strpos($neg_prompt, '__') !== false) {
            
            // Inyectamos el nodo Random Prompts para el Positivo
            $workflow["9000_dynamic_pos"] = [
                "inputs" => [
                    "text" => $posPrompt, 
                    "seed" => $seed, 
                    "autorefresh" => "No"
                ],
                "class_type" => "DPRandomGenerator"
            ];
            
            // Inyectamos el nodo Random Prompts para el Negativo
            $workflow["9001_dynamic_neg"] = [
                "inputs" => [
                    "text" => $neg_prompt, 
                    "seed" => $seed, 
                    "autorefresh" => "No"
                ],
                "class_type" => "DPRandomGenerator"
            ];
            
            $nodo_pos = $current_positive[0]; 
            $nodo_neg = $current_negative[0];
            
            // Reconectamos el TextEncode Positivo
            if (isset($workflow[$nodo_pos])) {
                if (isset($workflow[$nodo_pos]["inputs"]["text"])) {
                    unset($workflow[$nodo_pos]["inputs"]["text"]);
                    $workflow[$nodo_pos]["inputs"]["text"] = ["9000_dynamic_pos", 0];
                } elseif (isset($workflow[$nodo_pos]["inputs"]["prompt"])) {
                    unset($workflow[$nodo_pos]["inputs"]["prompt"]);
                    $workflow[$nodo_pos]["inputs"]["prompt"] = ["9000_dynamic_pos", 0];
                }
            }
            
            // Reconectamos el TextEncode Negativo
            if (isset($workflow[$nodo_neg])) {
                if (isset($workflow[$nodo_neg]["inputs"]["text"])) {
                    unset($workflow[$nodo_neg]["inputs"]["text"]);
                    $workflow[$nodo_neg]["inputs"]["text"] = ["9001_dynamic_neg", 0];
                } elseif (isset($workflow[$nodo_neg]["inputs"]["negative_prompt"])) {
                    unset($workflow[$nodo_neg]["inputs"]["negative_prompt"]);
                    $workflow[$nodo_neg]["inputs"]["negative_prompt"] = ["9001_dynamic_neg", 0];
                }
            }
        }
        
        // ==============================================================================

        // Generación Text2Img o Img2Img NORMAL (Garantiza que el LoRA se aplique antes de escalar)
		$workflow["3"] = [
			"inputs" => [
				"seed" => $seed,
				"steps" => $steps,
				"cfg" => $cfg,
				"sampler_name" => $sampler,
				"scheduler" => $scheduler,
				"denoise" => $sampler_denoise,
				"model" => [$current_model_node, 0],
				"positive" => $current_positive,
				"negative" => $current_negative,
				"latent_image" => $current_latent
			],
			"class_type" => "KSampler"
		];

		$workflow["8"] = [
			"inputs" => [
				"samples" => ["3", 0],
				"vae" => [$base_vae_node, $base_vae_index]
			],
			"class_type" => "VAEDecode"
		];

		$current_image_node = "8";

		// Composición nativa por máscara (Flux 2 Klein, Flux 3, Qwen 2/2.1 y Fibo 2.0)
		if ($usa_mascara_nativa && !empty($mask_data_base64) && !$is_outpainting && isset($workflow["13"], $workflow["23"])) {
			$comp_out = inyectarComposicionMascaraNativa($workflow, ["13", 0], [$current_image_node, 0], ["23", 0], $mask_blur, '805_mask_');
			$current_image_node = $comp_out[0];
		}
	}	

    // --- FASE 5: UPSCALE ---
    if ($hires_fix) {
        if ($aurasr_enabled) {
            // RUTA VIP: AuraSR toma el latente decodificado (current_image_node) y lo escala a píxel puro
            $workflow["400"] = ["inputs" => ["model" => "AuraSR-v2.safetensors"], "class_type" => "LoadAuraSR"];
            $workflow["401"] = ["inputs" => ["avoid_seams" => true, "AURASR_MODEL" => ["400", 0], "IMAGE" => [$current_image_node, 0]], "class_type" => "RunAuraSR"];
            
            // Calculamos el tamaño final exacto
            $target_w = intval($width * $upscale_factor);
            $target_h = intval($height * $upscale_factor);
            
            // Ajustamos el monstruo 4x a lo que ha pedido el usuario
            $workflow["402"] = [
                "inputs" => ["upscale_method" => "bicubic", "width" => $target_w, "height" => $target_h, "crop" => "disabled", "image" => ["401", 0]],
                "class_type" => "ImageScale"
            ];
            $current_image_node = "402";

        } elseif ($seedvr2_enabled) {
            $sv2_cfg = obtenerConfigSeedVR2DesdeBD($pdo);
            if (!$sv2_cfg || empty($sv2_cfg['vae'])) {
                echo json_encode(['error' => 'Registra el modelo SeedVR2 y su VAE en Administración para usarlo como Upscaler.']);
                exit();
            }
            $sv2_out = inyectarNodosSeedVR2($workflow, [$current_image_node, 0], $sv2_cfg['model'], $sv2_cfg['vae'], $upscale_factor, $seed, $seedvr2_color, 'sv2_');
            $current_image_node = $sv2_out[0];

        } elseif (!empty($upscale_model)) {
            // RUTA CLÁSICA: Ultimate SD Upscale con modelo estándar
            $workflow["400"] = ["inputs" => ["model_name" => $upscale_model], "class_type" => "UpscaleModelLoader"];
            $workflow["401"] = [
                "inputs" => [
                    "image" => [$current_image_node, 0],
                    "model" => [$current_model_node, 0], 
                    "positive" => $current_positive,
                    "negative" => $current_negative,
                    "vae" => [$base_vae_node, $base_vae_index],
                    "upscale_model" => ["400", 0],
                    "upscale_by" => $upscale_factor,
                    "seed" => $seed,
                    "steps" => $steps,
                    "cfg" => $cfg,
                    "sampler_name" => $sampler,
                    "scheduler" => $scheduler,
                    "denoise" => isset($_POST['upscale_denoise']) ? floatval($_POST['upscale_denoise']) : 0.25, 
                    "mode_type" => "Linear",
                    "tile_width" => 512,
                    "tile_height" => 512,
                    "mask_blur" => 8,
                    "tile_padding" => 32,
                    "seam_fix_mode" => "None",
					"seam_fix_denoise" => 1.0,               
					"seam_fix_width" => 64,                  
					"seam_fix_mask_blur" => 8,               
					"seam_fix_padding" => 16,
					"force_uniform_tiles" => true,
                    "tiled_decode" => false,
                    "batch_size" => 1                   
                ],
                "class_type" => "UltimateSDUpscale"
            ];
            $current_image_node = "401";
        }
    }

    // --- FASE 7: REMBG (ELIMINACIÓN DE FONDO) ---
    if ($remove_background) {
            $rmbg_out = inyectarNodosRembg($workflow, [$current_image_node, 0], $rembg_cfg, false, 'rmbg_');
            $current_image_node = $rmbg_out[0];
        }

    // --- FASE 8: DDCOLOR INTEGRADO (CON PROMPT) ---
    if ($ddcolor_enabled && !$pure_ddcolor) {
        $workflow["501"] = [
            "inputs" => [
                "image" => [$current_image_node, 0],
                "model_input_size" => 512,
                "checkpoint" => $ddcolor_model 
            ], 
            "class_type" => "DDColor_Colorize" 
        ];
        $current_image_node = "501";
    }

    if (!$is_video_mode) {
        $workflow["9"] = [ "inputs" => ["images" => [$current_image_node, 0]], "class_type" => "PreviewImage" ];
    }
    
    } // 🚨 <--- CIERRE DEL IF (PRUEBA_JSON_ACTIVADA)

    EJECUTAR_COMFYUI:

	// 🛡️ ADAPTADOR AUTOMÁTICO DE TEXT ENCODERS (Safetensors <-> GGUF)
	normalizarCargadoresClipGGUF($workflow);

	// 🛡️ NORMALIZADOR UNIVERSAL DE RUTAS Y MAYÚSCULAS DE LORAS PARA DISTRIBUCIÓN
	if (isset($workflow) && is_array($workflow)) {
		foreach ($workflow as $nid => &$ndata) {
			if (!empty($ndata['inputs']['lora_name']) && is_string($ndata['inputs']['lora_name'])) {
				$ndata['inputs']['lora_name'] = resolverRutaRealLoraComfy($ndata['inputs']['lora_name']);
			}
		}
		unset($ndata);
	}
	
	// 🛡️ PING-PONG VRAM: Si quedó algún modelo de Ollama vivo (ej. del Chat), lo sacamos de la GPU
    liberarOllamaSiOcupaVram();
	
    // ==============================================================================
    // 🌟 INYECCIÓN AUTOREGRESIVA: VIDEO-TO-VIDEO UNIVERSAL (LTX / WAN)
    // ==============================================================================
	if (isset($is_video) && $is_video && $comfy_image_filename !== "none") {
        foreach ($workflow as $id_nodo => $nodo) {
            if (isset($nodo['class_type']) && $nodo['class_type'] === 'LoadImage') {
                if (isset($nodo['inputs']['image']) && $nodo['inputs']['image'] === $comfy_image_filename) {
                    $workflow[$id_nodo] = [
                        "class_type" => "VHS_LoadVideo",
                        "inputs" => [
                            "video" => $comfy_image_filename,
                            "force_rate" => 0,
                            "force_size" => "Disabled",
                            "custom_width" => 0,
							"custom_height" => 0,
							"frame_load_cap" => intval($v2v_frame_load_cap ?? 0),
                            "skip_first_frames" => intval($v2v_skip_first_frames ?? 0),
                            "select_every_nth" => 1
                        ]
                    ];
                }
            }
        }
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN UNIVERSAL DE REACTOR (FACE SWAP PARA IMAGEN Y VÍDEO)
    // ==============================================================================
    if (isset($_POST['reactor_enabled']) && $_POST['reactor_enabled'] === 'true' && empty($pure_faceswap_ran) && (!empty($_POST['reactor_image']) || !empty($_POST['reactor_saved_face']))) {
        
        $reactor_saved_face = $_POST['reactor_saved_face'] ?? null;
        $reactor_image_base64 = $_POST['reactor_image'] ?? null;

        $es_modelo_guardado_univ = false;
        $carga_exitosa = false;

        // 1. Carga de la cara de origen (Híbrida: Temporal o Guardada)
        if (!empty($reactor_saved_face)) {
            $workflow["100_reactor_face"] = [
                "inputs" => ["face_model" => $reactor_saved_face], 
                "class_type" => "ReActorLoadFaceModel"
            ];
            $es_modelo_guardado_univ = true;
            $carga_exitosa = true;
        } else {
            $tmp_face = sys_get_temp_dir() . '/face_' . uniqid() . '.png'; 
            file_put_contents($tmp_face, base64_decode($reactor_image_base64)); 
            $cfile_face = function_exists('curl_file_create') ? curl_file_create($tmp_face, 'image/png', 'face_ref.png') : '@' . realpath($tmp_face); 
            
            $ch_face = curl_init(COMFY_URL . '/upload/image'); 
            curl_setopt($ch_face, CURLOPT_POST, true); 
            curl_setopt($ch_face, CURLOPT_POSTFIELDS, ['image' => $cfile_face]); 
            curl_setopt($ch_face, CURLOPT_RETURNTRANSFER, true); 
            curl_setopt($ch_face, CURLOPT_TIMEOUT, 30);
            
            $res_face = json_decode(curl_exec($ch_face), true); @unlink($tmp_face);

            if (isset($res_face['name'])) { 
                $workflow["100_reactor_face"] = ["inputs" => ["image" => $res_face['name'], "upload" => "image"], "class_type" => "LoadImage"]; 
                $es_modelo_guardado_univ = false;
                $carga_exitosa = true;
            }
        }

        if ($carga_exitosa) {
            $nodo_empaquetador = null;

            // 2. RADAR INTELIGENTE
            foreach ($workflow as $id_nodo => $n_temp) {
                if (isset($n_temp['class_type']) && in_array($n_temp['class_type'], ['PreviewImage', 'SaveImage', 'SaveAnimatedWEBP', 'VHS_VideoCombine'])) {
                    $nodo_empaquetador = $id_nodo;
                    break;
                }
            }

            if ($nodo_empaquetador !== null && isset($workflow[$nodo_empaquetador]["inputs"]["images"])) {
                
                // 3. Desconectamos las imágenes/frames del empaquetador
                $nodo_origen_imagenes = $workflow[$nodo_empaquetador]["inputs"]["images"];

                // 4. Inyectamos ReActor en medio (Actualizado para >= 0.5.1)
                $inputs_reactor = [ 
                    "enabled" => true,  
                    "swap_model" => $reactor_swap_model,  
                    "facedetection" => $_POST['reactor_detector'] ?? "retinaface_resnet50",             
                    "face_restore_model" => $_POST['reactor_restore_model'] ?? "none",   
                    "face_restore_visibility" => isset($_POST['reactor_visibility']) ? max(0.1, floatval($_POST['reactor_visibility'])) : 1.0, 
                    "codeformer_weight" => isset($_POST['reactor_fidelity']) ? max(0.0, floatval($_POST['reactor_fidelity'])) : 0.75,         
                    "detect_gender_input" => $_POST['reactor_gender'] ?? "no",         
                    "detect_gender_source" => "no", 
                    "input_faces_index" => $_POST['reactor_target_index'] ?? "0",      
                    "source_faces_index" => $_POST['reactor_source_index'] ?? "0",    
                    "console_log_level" => 1, 
                    "input_image" => $nodo_origen_imagenes // Toma el cable original
                ];
                
                // 👇 Enrutamiento PERFECTO 👇
                if ($es_modelo_guardado_univ) {
                    $inputs_reactor["face_model"] = ["100_reactor_face", 0];
                } else {
                    $inputs_reactor["source_image"] = ["100_reactor_face", 0];
                }

                // A) Si el usuario eligió un Peso menor al 100%, intercalamos ReActorSetWeight
                if ($reactor_weight !== "100%" && !empty($reactor_weight)) {
                    $inputs_weight = [
                        "input_image" => $inputs_reactor["input_image"],
                        "faceswap_weight" => $reactor_weight
                    ];
                    if ($es_modelo_guardado_univ) {
                        $inputs_weight["face_model"] = $inputs_reactor["face_model"];
                    } else {
                        $inputs_weight["source_image"] = $inputs_reactor["source_image"];
                    }
                    $workflow["100_set_weight"] = [
                        "inputs" => $inputs_weight,
                        "class_type" => "ReActorSetWeight"
                    ];
                    $inputs_reactor["input_image"] = ["100_set_weight", 0];
                    $inputs_reactor["face_model"]  = ["100_set_weight", 1];
                    unset($inputs_reactor["source_image"]);
                }

                // B) Si el usuario activó Face Boost y hay un modelo de restauración activo
                $rest_mod_univ = $_POST['reactor_restore_model'] ?? "none";
                if ($reactor_face_boost && strtolower($rest_mod_univ) !== "none") {
                    $workflow["100_face_boost"] = [
                        "inputs" => [
                            "enabled" => true,
                            "boost_model" => $rest_mod_univ,
                            "interpolation" => "Bicubic",
                            "visibility" => isset($_POST['reactor_visibility']) ? max(0.1, floatval($_POST['reactor_visibility'])) : 1.0,
                            "codeformer_weight" => isset($_POST['reactor_fidelity']) ? max(0.0, floatval($_POST['reactor_fidelity'])) : 0.75,
                            "restore_with_main_after" => false
                        ],
                        "class_type" => "ReActorFaceBoost"
                    ];
                    $inputs_reactor["face_boost"] = ["100_face_boost", 0];
                }

                $workflow["101_reactor_swap"] = [ 
                    "inputs" => $inputs_reactor, 
                    "class_type" => "ReActorFaceSwap" 
                ]; 

                $salida_univ_reactor = ["101_reactor_swap", 0];

                // C) Si el usuario eligió un filtro LUT (.cube) O activó el Grano de Película (> 0)
                $tiene_lut = (!empty($reactor_lut) && strtolower($reactor_lut) !== "none");
                if ($tiene_lut || $reactor_grain > 0.0) {
                    $workflow["102_lut_univ"] = [
                        "inputs" => [
                            "enabled" => true,
                            "intensity" => 1.0,
                            "lut_file" => $tiene_lut ? $reactor_lut : "none",
                            "lut_gamma_correction" => true,
                            "lut_strength" => $tiene_lut ? $reactor_lut_strength : 0.0,
                            // Corrección de Color (Neutro)
                            "cc_temperature" => 0.0,
                            "cc_hue" => 0.0,
                            "cc_brightness" => 0.0,
                            "cc_contrast" => 0.0,
                            "cc_saturation" => 0.0,
                            "cc_gamma" => 1.0,
                            // Efecto HDR (Apagado = 0.0)
                            "hdr_intensity" => 0.0,
                            "hdr_shadow_intensity" => 0.0,
                            "hdr_highlight_intensity" => 0.0,
                            "hdr_gamma" => 1.0,
                            "hdr_contrast" => 0.0,
                            "hdr_enhance_color" => 0.0,
                            // Grano de Película y Lente
                            "film_grain_method" => "fast",
                            "film_grain_power" => $reactor_grain,
                            "film_grain_scale" => 0.7,
                            "film_grain_sat" => 0.3,
                            "film_grain_shadows" => 0.2,
                            "film_grain_highs" => 0.2,
                            "film_blur_strength" => 0,
                            "film_focal_depth" => 0.5,
                            "film_focus_spread" => 0.5,
                            "film_vignette_intensity" => 0.0,
                            "image" => $salida_univ_reactor
                        ],
                        "class_type" => "ReActorCinematicEnhancer"
                    ];
                    $salida_univ_reactor = ["102_lut_univ", 0];
                }

                // 5. Conectamos la salida de ReActor (o del LUT) al empaquetador
                $workflow[$nodo_empaquetador]["inputs"]["images"] = $salida_univ_reactor;
            }
        } 
    }
	
	// ==============================================================================
    // 🌟 INYECCIÓN UNIVERSAL DE REMBG PARA VÍDEOS GENERADOS (MOTOR SET)
    // ==============================================================================
    if ($remove_background && $is_video_mode && empty($pure_rembg_ran)) {
        if (!$rembg_es_set) {
			echo json_encode(['error' => __('err_rembg_vid_needs_set') ?? 'Para eliminar o sustituir fondos en vídeos selecciona un modelo del grupo Avanzado (SET / BiRefNet).']);
			exit();
		}
        foreach ($workflow as $id_nodo => $n_temp) {
            if (isset($n_temp['class_type']) && in_array($n_temp['class_type'], ['VHS_VideoCombine', 'SaveAnimatedWEBP'], true)) {
                if (isset($workflow[$id_nodo]['inputs']['images'])) {
                    $orig_vid_imgs = $workflow[$id_nodo]['inputs']['images'];
                    $rmbg_vid_out = inyectarNodosRembg($workflow, $orig_vid_imgs, $rembg_cfg, true, 'rmbg_vid_');
                    $workflow[$id_nodo]['inputs']['images'] = $rmbg_vid_out;
                }
                break;
            }
        }
    }

    // ==============================================================================
    // --- INYECCIÓN DE ADETAILER (Reparador con alineación de tensores DiT) ---
    // ==============================================================================
    if (isset($use_adetailer) && $use_adetailer) {
        if (isset($workflow["9"]["inputs"]["images"])) {
            
            // 1. ENRUTAMIENTO INTELIGENTE (ADETAILER ANTES QUE REACTOR)
            $nodo_origen_imagen = $workflow["9"]["inputs"]["images"]; 
            $nodo_reactor_entrada = null;

            if (isset($workflow["100_set_weight"])) {
                $nodo_reactor_entrada = "100_set_weight";
            } elseif (isset($workflow["101_reactor_swap"])) {
                $nodo_reactor_entrada = "101_reactor_swap";
            } elseif (isset($workflow["101"]) && $workflow["101"]["class_type"] === "ReActorFaceSwap") {
                $nodo_reactor_entrada = "101";
            }

            if ($nodo_reactor_entrada !== null) {
                $nodo_origen_imagen = $workflow[$nodo_reactor_entrada]["inputs"]["input_image"];
            }

            $workflow["900"] = ["inputs" => ["model_name" => $adetailer_model], "class_type" => "UltralyticsDetectorProvider"];

            // Enrutamiento por defecto (Si la imagen base ya es SD1.5 o SDXL)
            $face_model_source = [$current_model_node, 0];
            $face_clip_source  = [$base_clip_node, $base_clip_index];
            $face_vae_source   = [$base_vae_node, $base_vae_index];
            $face_pos_source   = $current_positive;
            $face_neg_source   = $current_negative;
            $adetailer_cfg     = $cfg;
            $adetailer_steps   = $steps;

            // 🛡️ ESTRATEGIA ANTI-COLLISION PARA DiT O MODO PURO
            if (!empty($es_modo_puro_activo) || $is_flux || $is_chroma || $is_krea2 || $is_qwen || $is_zimage || $is_hunyuan || $is_hidream || $is_anima || $is_moss || $is_fibo2 || $is_seedvr2 || $is_minimax) {	
                $modelo_rostros = "";

                $stmt_ref = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE categoria = 'sys_refiner' LIMIT 1");
                $row_ref = $stmt_ref->fetch();
                
                if ($row_ref && !empty(trim($row_ref['nombre_archivo']))) {
                    $modelo_rostros = trim($row_ref['nombre_archivo']);
                } else {
                    $stmt_auto = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE categoria IN ('sd15', 'sdxl') OR (nombre_archivo NOT LIKE '%flux%' AND nombre_archivo NOT LIKE '%chroma%') LIMIT 1");
                    $row_auto = $stmt_auto->fetch();
                    if ($row_auto) $modelo_rostros = $row_auto['nombre_archivo'];
                }

                if (!empty($modelo_rostros)) {
                    // 1. Cargamos el modelo de apoyo (SD1.5 / SDXL)
                    $workflow["902"] = [
                        "inputs" => ["ckpt_name" => $modelo_rostros],
                        "class_type" => "CheckpointLoaderSimple"
                    ];
                    
                    // 2. CRÍTICO: Creamos nodos CLIPTextEncode dedicados con el CLIP del modelo 902
                    $workflow["903_pos"] = [
                        "inputs" => ["text" => $posPrompt, "clip" => ["902", 1]],
                        "class_type" => "CLIPTextEncode"
                    ];
                    $workflow["903_neg"] = [
                        "inputs" => ["text" => $neg_prompt, "clip" => ["902", 1]],
                        "class_type" => "CLIPTextEncode"
                    ];

                    $face_model_source = ["902", 0];
                    $face_clip_source  = ["902", 1];
                    $face_vae_source   = ["902", 2];
                    $face_pos_source   = ["903_pos", 0]; 
                    $face_neg_source   = ["903_neg", 0]; 
                    
                    // Respetamos el deslizador $adetailer_denoise de la interfaz; solo protegemos el CFG si el modelo DiT venía a ~1.0
                    $adetailer_cfg     = ($cfg <= 1.5) ? 5.5 : $cfg; 
                } else {
                    // Si no hay refiner en la BD, apagamos ADetailer o avisamos para no romper Flux
                    echo json_encode(['error' => __('err_adetailer_needs_refiner')]);
                    exit();
                }
            }

            // Nodo principal FaceDetailer
            $workflow["901"] = [
                "inputs" => [
                    "guide_size" => 384, 
                    "guide_size_for" => "bbox", 
                    "max_size" => 1024,
                    "seed" => $seed, 
                    "steps" => $adetailer_steps,
                    "cfg" => $adetailer_cfg, 
                    "sampler_name" => $sampler, 
                    "scheduler" => $scheduler,
                    "denoise" => isset($adetailer_denoise) ? floatval($adetailer_denoise) : 0.35,
                    "feather" => 5, 
                    "noise_mask" => true, 
                    "force_inpaint" => true,
                    "bbox_threshold" => 0.5,
                    "bbox_dilation" => 10,
                    "bbox_margin" => 15,
                    "bbox_crop_factor" => 3.0,
                    "drop_size" => 10,
                    "sam_detection_hint" => "center-1",
                    "sam_dilation" => 0,
                    "sam_threshold" => 0.93,
                    "sam_bbox_expansion" => 0,
                    "sam_mask_hint_threshold" => 0.7,
                    "sam_mask_hint_use_negative" => "False",
                    "refiner_ratio" => 0.2,
                    "cycle" => 1,
                    "wildcard" => "",
                    "image" => $nodo_origen_imagen, // <--- Bug arreglado (antes anidaba arrays)
                    "model" => $face_model_source,
                    "clip" => $face_clip_source,
                    "vae" => $face_vae_source,
                    "positive" => $face_pos_source, 
                    "negative" => $face_neg_source, 
                    "bbox_detector" => ["900", 0]
                ],
                "class_type" => "FaceDetailer"
            ];

            // 2. RECONECTAMOS LOS CABLES SEGÚN EL ORDEN
            if ($nodo_reactor_entrada !== null) {
                // ReActor (y su nodo de peso si existe) toma la cara ya restaurada por ADetailer
                $workflow[$nodo_reactor_entrada]["inputs"]["input_image"] = ["901", 0];
            } else {
                // Comportamiento normal: salida directa al visor
                $workflow["9"]["inputs"]["images"] = ["901", 0]; 
            }
        }
    }
    
    // --- EJECUCIÓN COMFYUI ---
    $ch = curl_init(COMFY_URL . "/prompt");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 600); // 10 Minutos
    
    // Capturamos el pasaporte del WebSocket (con fallback al ID de sesión de PHP por si acaso)
    $client_id_ws = $_POST['client_id'] ?? session_id();
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        "prompt" => $workflow, 
        "client_id" => $client_id_ws
    ]));
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $res = json_decode(curl_exec($ch), true);
    
    if (!isset($res['prompt_id'])) { 
        $err_msg = __('err_gpu_saturated');
        
        $archivo_faltante = "";
        $nodos_faltantes = [];

        // 1. Buscamos errores específicos en los nodos
        if (isset($res['node_errors']) && is_array($res['node_errors']) && !empty($res['node_errors'])) {
            foreach ($res['node_errors'] as $id => $nodo) {
                if (isset($nodo['errors']) && is_array($nodo['errors'])) {
                    foreach ($nodo['errors'] as $err) {
                        $msg_err = $err['message'] ?? '';
                        $det_err = $err['details'] ?? '';
                        
                        // Capturamos tanto 'not found' como 'not in list' (archivos faltantes)
                        if (strpos($msg_err, 'not found') !== false || strpos($msg_err, 'not in list') !== false || strpos($det_err, 'not in list') !== false || stripos($msg_err, 'invalid audio') !== false || stripos($msg_err, 'invalid image') !== false) {	
                            if (preg_match("/['\"](.*?\.(safetensors|gguf|pth|onnx|pt|bin))['\"]/i", $det_err . ' ' . $msg_err, $coincidencias)) {	
                                $archivo_faltante = $coincidencias[1];
                            } elseif (preg_match("/:\s*['\"](.*?)['\"]/i", $det_err, $coincidencias)) {
                                $archivo_faltante = $coincidencias[1];
                            } else {
                                $archivo_faltante = $det_err ?: $msg_err;
                            }
                            break 2; 
                        }
                    }
                }
                if (isset($nodo['class_type'])) {
                    $nodos_faltantes[] = $nodo['class_type'] . " (ID: $id)";
                }
            }
        }

        // 2. Formateamos el mensaje usando estrictamente variables multi-idioma
        if (!empty($archivo_faltante)) {
            $err_msg = "<div style='text-align: left; font-size: 0.95em;'>"
                     . __('err_comfy_file_missing') . "<br><br>"
                     . "<div class='bg-dark text-warning border border-warning rounded p-2 mb-2' style='font-family: monospace; word-break: break-all;'>"
                     . __('lbl_file_detail') . "<b>" . htmlspecialchars($archivo_faltante) . "</b>"
                     . "</div>" . __('err_check_models_folder') . "</div>";
        } elseif (!empty($nodos_faltantes)) {
            $lista_nodos = implode('<br>⭐ ', array_unique($nodos_faltantes));
            $details = $res['error']['details'] ?? ($res['error']['message'] ?? '');
            $err_msg = "<div style='text-align: left; font-size: 0.95em;'>"
                     . __('err_missing_nodes_1') . "<br><br>"
                     . "<div class='bg-dark text-warning border border-secondary rounded p-2 mb-2' style='font-family: monospace;'>"
                     . __('lbl_missing_nodes') . $lista_nodos . "<br>" . __('lbl_error_detail') . htmlspecialchars($details)
                     . "</div>"
                     . __('err_missing_nodes_2')
                     . "</div>";
        } elseif (isset($res['error']['message'])) { 
            $details = $res['error']['details'] ?? '';
            $err_msg = "<div style='text-align: left; font-size: 0.95em;'>" . __('err_comfyui_reported') . ' <b>' . htmlspecialchars($res['error']['message']) . "</b>";
            if (!empty($details)) {
                $err_msg .= "<div class='bg-dark text-warning border border-secondary rounded p-2 mt-2 small' style='font-family: monospace;'>" . htmlspecialchars($details) . "</div>";
            }
            $err_msg .= "</div>";
        } elseif (curl_error($ch)) { 
            $err_msg = __('err_gpu_conn') . ' ' . curl_error($ch); 
        }
        
        echo json_encode(['error' => $err_msg]); 
        exit(); 
    }
    
    $prompt_id = $res['prompt_id'];
    
    // ====================================================================
    // --- PREPARAR METADATA Y GUARDAR ESTADO 'PENDIENTE' EN LA BD ---
    // ====================================================================
    $final_w = $width; 
    $final_h = $height;
    
    if ($hires_fix && ($aurasr_enabled || $seedvr2_enabled || !empty($upscale_model))) {	
        if (!empty($target_w) && !empty($target_h)) {
            $final_w = $target_w;
            $final_h = $target_h;
        } else {
            $final_w = intval($width * $upscale_factor); 
            $final_h = intval($height * $upscale_factor); 
        }
    } elseif ($is_outpainting) {
        $final_w = "Auto (" . __('lbl_expanded') . ")"; 
        $final_h = "Auto (" . __('lbl_expanded') . ")";
    }

    $meta_json_array = [
        'Model' => basename($model_path), 
        'Resolution' => $final_w . 'x' . $final_h, 
        'Seed' => $seed, 
        'Steps' => $steps, 
        'CFG Scale' => $cfg,
        'Sampler' => ucfirst($sampler) . ' (' . ucfirst($scheduler) . ')', 
        'Batch Size' => $batch_size, 
        'LoRAs' => empty($lora_metadata_list) ? __('lbl_none') : implode(', ', $lora_metadata_list)
    ];
	
	if (!empty($refmod_metadata_list)) {
        $meta_json_array['RefMods'] = implode(', ', $refmod_metadata_list) . " (Ret: {$refmod_retention})";
    }

    if ($is_video_mode) {
        $meta_json_array['Duration'] = isset($segundos) ? ($segundos . 's') : (($video_frames_ltx ?? $video_frames_cog ?? $video_frames) . ' frames');
    }
    if (!empty($meta_modo)) {
        $meta_json_array['Modo'] = $meta_modo;
    }

    if ($flux_guidance !== null) {
        $meta_json_array['Guidance (Flux)'] = $flux_guidance;
    }

    // SIEMPRE guardamos el Clip Skip y el Denoise (Imprescindibles para depurar)
    if (isset($clip_skip)) $meta_json_array['CLIP Skip'] = $clip_skip;
    if (isset($denoise_slider)) $meta_json_array['Denoise (I2I)'] = $denoise_slider;

    if ($sampler_denoise < 1.0 && !$is_outpainting) {
        if (!empty($mask_data_base64)) { 
            $meta_json_array['Modo Inpainting'] = __('lbl_activated') . ' (Denoise: ' . $sampler_denoise . ')'; 
        }
    }
    
    if ($is_outpainting) {
        $meta_json_array['Modo Outpaint'] = __('lbl_up') . ":$out_top, " . __('lbl_down') . ":$out_bottom, " . __('lbl_left') . ":$out_left, " . __('lbl_right') . ":$out_right";
    }
    
    if ($hires_fix) { 
        if ($aurasr_enabled) {
            $meta_json_array['Hi-Res Fix'] = 'AuraSR GigaGAN (' . $upscale_factor . 'x)';
        } elseif ($seedvr2_enabled) {
            $meta_json_array['Hi-Res Fix'] = 'SeedVR2 (' . $upscale_factor . 'x, ' . $seedvr2_color . ')';
        } elseif (!empty($upscale_model)) {
            $meta_json_array['Hi-Res Fix'] = 'Tiled Upscale (' . $upscale_factor . 'x, ' . basename($upscale_model) . ')';
        }
    }

    if ($reactor_enabled === 'true' && (!empty($reactor_image_base64) || !empty($reactor_saved_face))) $meta_json_array['Face Swap (ReActor)'] = __('lbl_activated'); 
	if ($ipadapter_enabled === 'true' && !empty($ipadapter_images)) $meta_json_array['IP-Adapter'] = __('lbl_activated'); 
    if ($controlnet_enabled === 'true' && !empty($controlnet_model)) $meta_json_array['ControlNet'] = basename($controlnet_model);
    if ($remove_background) $meta_json_array['Fondo Transparente'] = __('lbl_activated') . ' (' . $rembg_model . ')';
	if ($ddcolor_enabled) $meta_json_array['Coloreado Neural'] = __('lbl_activated') . ' (DDColor: ' . basename($ddcolor_model) . ')';
    if ($iclight_enabled) {
        $modo_ic = strtoupper($iclight_model_type);
        $meta_json_array['IC-Light (Relighting)'] = __('lbl_activated') . " ($modo_ic | " . $iclight_direction . ')';
    }

    if (isset($user_shift) && $user_shift !== null) {
        $meta_json_array['Flow Shift'] = $user_shift;
    }
    $meta_json = json_encode($meta_json_array, JSON_UNESCAPED_UNICODE);

    $user_id = $_SESSION['user_id'] ?? 1;
    $desc_original = $_POST['descripcion_original'] ?? __('lbl_direct_gen_edit');
    $safe_desc_direct = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$desc_original);
    $safe_pos_db      = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$posPrompt);
    $safe_neg_db      = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$neg_prompt);

    if ($historial_id > 0) {
        $stmt_check = $pdo->prepare("SELECT imagen_path, descripcion_original FROM historial_prompts WHERE id = ?");
        $stmt_check->execute([$historial_id]);
        $row_hist = $stmt_check->fetch();

        if ($row_hist) {
            $ya_reclamado = !empty($row_hist['imagen_path'])
                || is_file(__DIR__ . '/../galeria/workflow_' . $historial_id . '.json');

            if ($ya_reclamado) {
                $safe_desc = !empty($row_hist['descripcion_original'])
                    ? preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$row_hist['descripcion_original'])
                    : $safe_desc_direct;
                $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt_ins->execute([$user_id, $selector, $safe_desc, $safe_pos_db, $safe_neg_db, $meta_json]);
                $historial_id = $pdo->lastInsertId();
            } else {
                $stmt_upd = $pdo->prepare("UPDATE historial_prompts SET prompt_positivo = ?, prompt_negativo = ?, metadata = ? WHERE id = ?");
                $stmt_upd->execute([$safe_pos_db, $safe_neg_db, $meta_json, $historial_id]);
            }
        } else {
            $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt_ins->execute([$user_id, $selector, $safe_desc_direct, $safe_pos_db, $safe_neg_db, $meta_json]);
            $historial_id = $pdo->lastInsertId();
        }
    } else {
        $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt_ins->execute([$user_id, $selector, $safe_desc_direct, $safe_pos_db, $safe_neg_db, $meta_json]);
        $historial_id = $pdo->lastInsertId();
    }

    // 🧲 VECTORIZACIÓN SEMÁNTICA AL VUELO
    if (function_exists('guardarEmbeddingHistorial') && $historial_id > 0) {
        guardarEmbeddingHistorial($historial_id, $pdo);
    }
	
	// ====================================================================
    // --- NUEVO: GUARDAR WORKFLOW JSON (Infalible para Asíncrono) ---
    // ====================================================================
    if ($historial_id > 0) {
        $galeria_dir = __DIR__ . '/../galeria';
        if (!is_dir($galeria_dir)) @mkdir($galeria_dir, 0777, true);
        @file_put_contents($galeria_dir . '/workflow_' . $historial_id . '.json', json_encode($workflow, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
    // ====================================================================

   // ====================================================================
   // --- 2. INTERCEPTOR MODO ASÍNCRONO (TICKETS Y ÁNGEL) ---
   // ====================================================================
   if (!empty($v2v_orig_temp_path) && !empty($historial_id)) {
       registrarTrabajoReinsercionV2V(
           intval($historial_id),
           $v2v_orig_temp_path,
           intval($v2v_skip_first_frames ?? 0),
           intval($v2v_frame_load_cap ?? 0),
           floatval($v2v_source_info['fps'] ?: $video_fps ?: 24.0),
           intval($v2v_source_info['frames'] ?? 0)
       );
   }
   
   if (isset($_POST['async_mode']) && $_POST['async_mode'] === 'true') {
       
       $url_angel = "http://" . $_SERVER['HTTP_HOST'] . $_SERVER['SCRIPT_NAME'];
       
	   $formato_angel = $_POST['image_format'] ?? 'png';
       if (!empty($remove_background) && $rembg_bg_mode === 'transparent' && $formato_angel === 'jpg') {
			$formato_angel = 'webp';
		}

       $post_fields = http_build_query([
           'action' => 'angel_guardia',
           'prompt_id' => $prompt_id,
           'historial_id' => $historial_id,
           'user_id' => $user_id,
           'image_format' => $formato_angel,
           'trim_frames' => intval($trim_overlap_frames ?? 0)
       ]);
       
       $ch_angel = curl_init();
       curl_setopt($ch_angel, CURLOPT_URL, $url_angel);
       curl_setopt($ch_angel, CURLOPT_POST, true);
       curl_setopt($ch_angel, CURLOPT_POSTFIELDS, $post_fields);
       
       // 🛡️ DISPARO SEGURO: Usamos MS y prohibimos reuso para no matar al proceso hijo
       curl_setopt($ch_angel, CURLOPT_TIMEOUT_MS, 200); 
       curl_setopt($ch_angel, CURLOPT_NOSIGNAL, 1);
       curl_setopt($ch_angel, CURLOPT_RETURNTRANSFER, true);
       curl_setopt($ch_angel, CURLOPT_FORBID_REUSE, true);
       curl_setopt($ch_angel, CURLOPT_FRESH_CONNECT, true);
       
       curl_setopt($ch_angel, CURLOPT_COOKIE, session_name() . '=' . session_id()); 
       @curl_exec($ch_angel);
       curl_close($ch_angel);
       
       echo json_encode(['status' => 'ticket_issued', 'prompt_id' => $prompt_id, 'historial_id' => $historial_id]);
       exit();
   }

    // --- GUARDADO DE IMÁGENES (SINCRÓNICO) ---
    $final_base64_responses = [];
    $filenames_for_db = []; 
    $is_first_image = true;

    $fetched_images_raw = [];
    $max_retries = 600; 
    for ($i = 0; $i < $max_retries; $i++) {
        sleep(2);
        $ch_hist = curl_init(COMFY_URL . '/history/' . $prompt_id);
        curl_setopt($ch_hist, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch_hist, CURLOPT_TIMEOUT, 5);
        $res_hist = curl_exec($ch_hist);
        
        $history = json_decode($res_hist, true);
        
        if (isset($history[$prompt_id])) {
            if (isset($history[$prompt_id]['error']) || (isset($history[$prompt_id]['status']['status_str']) && $history[$prompt_id]['status']['status_str'] === 'error')) {
                
                $node_fail = $history[$prompt_id]['error']['node_type'] ?? __('err_unknown_node');
                $exception = $history[$prompt_id]['error']['exception_message'] ?? __('err_vram_gpu_fail');

                $historial_raw = json_encode($history[$prompt_id] ?? []);
                file_put_contents(__DIR__ . '/../debug_comfy.txt', $historial_raw);

                if (strpos($historial_raw, 'mat1 and mat2') !== false) {
                    $exception = __('err_mat_mismatch');
                    $node_fail = "ControlNet";
                }
                
                // Formateamos el error para que tu JS (core.js/herramientas.js) lo atrape y dispare tu SwalDark
                $err_msg = "<b>" . __('err_gen_node_fail') . "</b><br>"
                         . "<span class='badge bg-danger mt-2 mb-1'>Nodo: " . htmlspecialchars($node_fail) . "</span><br>"
                         . "<span class='text-warning small'>" . htmlspecialchars($exception) . "</span>";

                echo json_encode(['error' => $err_msg]);
                exit();
            }

            $outputs = $history[$prompt_id]['outputs'] ?? [];
            
            // 🔍 RAYOS X: Guardamos la respuesta real del historial para auditar qué envía ComfyUI
            file_put_contents(__DIR__ . '/../debug_comfy.txt', json_encode($history[$prompt_id], JSON_PRETTY_PRINT));

            foreach ($outputs as $node_id => $output) {
                $files = [];
                
                // 1. ESCÁNER TOTAL (Caza arrays estándar, listas de strings y nombres sueltos)
                if (is_array($output)) {
                    // Caso A: El nodo devuelve directamente el array del archivo {"filename": "..."}
                    if (!empty($output['filename'])) {
                        $files[] = $output;
                    } else {
                        // Caso B: El nodo devuelve listas bajo claves como "images", "audio", "files", "gifs", etc.
                        foreach ($output as $key => $file_list) {
                            if (is_array($file_list)) {
                                foreach ($file_list as $item) {
                                    if (is_array($item) && !empty($item['filename'])) {
                                        $files[] = $item;
                                    } elseif (is_string($item) && preg_match('/\.(wav|mp3|flac|ogg|m4a|png|jpg|webp|mp4)$/i', $item)) {
                                        $files[] = ['filename' => $item, 'subfolder' => '', 'type' => 'output'];
                                    }
                                }
                            } elseif (is_string($file_list) && preg_match('/\.(wav|mp3|flac|ogg|m4a|png|jpg|webp|mp4)$/i', $file_list)) {
                                $files[] = ['filename' => $file_list, 'subfolder' => '', 'type' => 'output'];
                            }
                        }
                    }
                }
                
                foreach ($files as $file_info) {
                    $filename = $file_info['filename'] ?? '';
                    $subfolder = $file_info['subfolder'] ?? '';
                    $type = $file_info['type'] ?? 'output';
                    if (empty($filename)) continue;
                    
                    $file_url = COMFY_URL . '/view?filename=' . urlencode($filename) . '&subfolder=' . urlencode($subfolder) . '&type=' . urlencode($type);
                    $ch_file = curl_init($file_url);
                    curl_setopt($ch_file, CURLOPT_RETURNTRANSFER, true);
                    $file_data = curl_exec($ch_file);
                    
                    if ($file_data) {
                        $ext = pathinfo($filename, PATHINFO_EXTENSION);
                        if (empty($ext)) $ext = 'png';
                        $fetched_images_raw[] = ['data' => $file_data, 'ext' => $ext];
                    }
                }
            }
            break; 
        }
    }

    foreach ($fetched_images_raw as $index => $item) { 
        $img_binary = $item['data'];
        $ext = $item['ext'];
        
        // --- MOTOR DE CONVERSIÓN DE FORMATOS (PNG -> WEBP/JPG) ---
        $formato_salida = $_POST['image_format'] ?? 'png';
        
        if (isset($remove_background) && $remove_background && $rembg_bg_mode === 'transparent' && $formato_salida === 'jpg') {
			$formato_salida = 'webp';
		}	

        // No tocamos archivos .webp ni .mp4 con GD para no romper animaciones ni vídeos
        if ($formato_salida !== 'png' && strtolower($ext) !== 'webp' && in_array(strtolower($ext), ['png', 'jpg', 'jpeg']) && !empty($img_binary)) {
            $im = @imagecreatefromstring($img_binary);
            if ($im !== false) {
                ob_start();
                
                if ($formato_salida === 'webp') {
                    imagesavealpha($im, true);
                    imagewebp($im, null, 90);
                } elseif ($formato_salida === 'jpg') {
                    $bg = imagecreatetruecolor(imagesx($im), imagesy($im));
                    $blanco = imagecolorallocate($bg, 255, 255, 255);
                    imagefill($bg, 0, 0, $blanco);
                    imagecopy($bg, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
                    imagejpeg($bg, null, 90);
                    imagedestroy($bg);
                    $im = $bg;
                }
                
                $img_convertida = ob_get_clean();
                imagedestroy($im);
                
                if (!empty($img_convertida)) {
                    $img_binary = $img_convertida;
                    $ext = $formato_salida;
                }
            }
        }
        // ------------------------------------------------------------------

        // Bloque unificado y limpio
        $meta_json_array = [
            'Model' => basename($model_path), 
            'Resolution' => $final_w . 'x' . $final_h, 
            'Seed' => $seed, 
            'Steps' => $steps, 
            'CFG Scale' => $cfg,
            'Sampler' => ucfirst($sampler) . ' (' . ucfirst($scheduler) . ')', 
            'Batch Index' => ($index + 1) . ' / ' . $batch_size, 
            'LoRAs' => empty($lora_metadata_list) ? __('lbl_none') : implode(', ', $lora_metadata_list)
        ];
		
		if (!empty($refmod_metadata_list)) {
			$meta_json_array['RefMods'] = implode(', ', $refmod_metadata_list) . " (Ret: {$refmod_retention})";
		}

        if ($is_video_mode) {
            $meta_json_array['Duration'] = isset($segundos) ? ($segundos . 's') : (($video_frames_ltx ?? $video_frames_cog ?? $video_frames) . ' frames');
        }
        if (!empty($meta_modo)) {
            $meta_json_array['Modo'] = $meta_modo;
        }

        if ($flux_guidance !== null) {
            $meta_json_array['Guidance (Flux)'] = $flux_guidance;
        }
        
        if (isset($clip_skip)) $meta_json_array['CLIP Skip'] = $clip_skip;
        if (isset($denoise_slider)) $meta_json_array['Denoise (I2I)'] = $denoise_slider;

        if ($sampler_denoise < 1.0 && !$is_outpainting) {
            if (!empty($mask_data_base64)) { 
                $meta_json_array['Modo Inpainting'] = __('lbl_activated') . ' (Denoise: ' . $sampler_denoise . ')'; 
            }
        }
        
        if ($is_outpainting) {
            $meta_json_array['Modo Outpaint'] = __('lbl_up') . ":$out_top, " . __('lbl_down') . ":$out_bottom, " . __('lbl_left') . ":$out_left, " . __('lbl_right') . ":$out_right";
        }
        
        if ($hires_fix) { 
            if ($aurasr_enabled) {
                $meta_json_array['Hi-Res Fix'] = 'AuraSR GigaGAN (' . $upscale_factor . 'x)';
            } elseif ($seedvr2_enabled) {
                $meta_json_array['Hi-Res Fix'] = 'SeedVR2 (' . $upscale_factor . 'x, ' . $seedvr2_color . ')';
            } elseif (!empty($upscale_model)) {
                $meta_json_array['Hi-Res Fix'] = 'Tiled Upscale (' . $upscale_factor . 'x, ' . basename($upscale_model) . ')';
            }
        }
        
        if ($reactor_enabled === 'true' && !empty($reactor_image_base64)) { $meta_json_array['Face Swap (ReActor)'] = __('lbl_activated'); }
        if ($ipadapter_enabled === 'true' && !empty($ipadapter_image_base64)) { $meta_json_array['IP-Adapter (Estilo)'] = __('lbl_activated') . ' (' . __('lbl_strength') . ': ' . $ipa_weight . ')'; }
        if ($controlnet_enabled === 'true' && !empty($controlnet_model)) {
            $meta_json_array['ControlNet'] = basename($controlnet_model) . ' (' . $controlnet_preprocessor . ', ' . __('lbl_strength') . ': ' . $controlnet_weight . ')';
        }
        if ($remove_background) {
            $meta_json_array['Fondo Transparente'] = __('lbl_activated') . ' (Rembg)';
        }
        if ($ddcolor_enabled) {
            $meta_json_array['Coloreado Neural'] = __('lbl_activated') . ' (DDColor: ' . basename($ddcolor_model) . ')';
        }
        if ($iclight_enabled) {
            $modo_ic = strtoupper($iclight_model_type);
            $meta_json_array['IC-Light (Relighting)'] = __('lbl_activated') . " ($modo_ic | " . $iclight_direction . ')';
        }

        if (isset($user_shift) && $user_shift !== null) {
            $meta_json_array['Flow Shift'] = $user_shift;
        }
        $meta_json = json_encode($meta_json_array, JSON_UNESCAPED_UNICODE);
        
        // ✂️ AUTO-RECORTE DE SOLAPAMIENTO EN CONTINUACIONES (MiniMax 5f / LTX 9f / Wan 5f)
        $ext_low = strtolower($ext);
        if ($ext_low === 'mp4' && !empty($trim_overlap_frames) && intval($trim_overlap_frames) > 0) {
            $img_binary = recortarSolapamientoVideoBinario($img_binary, intval($trim_overlap_frames), floatval($video_fps ?: 24.0));
        }
		
		if ($ext_low === 'mp4' && function_exists('reinsertarTramoV2VEnOriginal')) {
            $img_binary = reinsertarTramoV2VEnOriginal($img_binary, intval($historial_id ?? 0));
        }

        // 🌟 INYECCIÓN UNIFICADA DE METADATOS CIVITAI (PNG, WEBP y MP4)
        if ($ext_low === 'png' && function_exists('inyectarMetadatosCivitaiPNG')) {
            $img_binary = inyectarMetadatosCivitaiPNG($img_binary, $historial_id, $pdo);
        } elseif ($ext_low === 'webp' && function_exists('inyectarMetadatosCivitaiWebP')) {
            $img_binary = inyectarMetadatosCivitaiWebP($img_binary, $historial_id, $pdo);
        } elseif ($ext_low === 'mp4' && function_exists('inyectarMetadatosCivitaiMP4')) {
            $img_binary = inyectarMetadatosCivitaiMP4($img_binary, $historial_id, $pdo);
        }

        if ($historial_id > 0) {
            $galeria_dir = __DIR__ . '/../galeria';
            if (!is_dir($galeria_dir)) @mkdir($galeria_dir, 0777, true);
            if (is_dir($galeria_dir)) {
                $filename = 'img_' . $historial_id . '_' . mt_rand(1000, 9999) . '_' . time() . '_' . $index . '.' . $ext;
                if (@file_put_contents($galeria_dir . '/' . $filename, $img_binary)) {
                    
                    $stmt_check = $pdo->prepare("SELECT imagen_path, user_id, modelo, descripcion_original, prompt_negativo FROM historial_prompts WHERE id = ?");
                    $stmt_check->execute([$historial_id]);
                    $row = $stmt_check->fetch();
                    
                    $current_row_id = $historial_id;

                    if ($row) {
                        $safe_desc = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$row['descripcion_original']);
                        $safe_pos = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$posPrompt);
                        $safe_neg = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)$row['prompt_negativo']);

                        if ($is_first_image && empty($row['imagen_path'])) {
                            $stmt_upd = $pdo->prepare("UPDATE historial_prompts SET imagen_path = ?, prompt_positivo = ?, metadata = ? WHERE id = ?");
                            $stmt_upd->execute([$filename, $safe_pos, $meta_json, $historial_id]);
                            $current_row_id = $historial_id;
                        } else {
                            $stmt_ins = $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, imagen_path, metadata) VALUES (?, ?, ?, ?, ?, ?, ?)");
                            $stmt_ins->execute([$row['user_id'], $row['modelo'], $safe_desc, $safe_pos, $safe_neg, $filename, $meta_json]);
                            $current_row_id = $pdo->lastInsertId();
                        }
                    }
                    
                    // --- GUARDAR WORKFLOW JSON VINCULADO EXACTAMENTE A SU ID EN BD ---
                    $ruta_json = $galeria_dir . '/workflow_' . $current_row_id . '.json';
                    @file_put_contents($ruta_json, json_encode($workflow, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    // -----------------------------------------------------------------
                    $is_first_image = false;
                }
            }
        }
        $final_base64_responses[] = base64_encode($img_binary);
        $filenames_for_db[] = $filename ?? '';
    }
    
    echo json_encode(['status' => 'completed', 'images' => $final_base64_responses, 'filenames' => $filenames_for_db]);
    exit();
}

// ==============================================================================
// --- ACCIÓN: LIBERAR VRAM ---
// ==============================================================================
if ($action === 'liberar_vram') {
    $ollama_unloaded = [];

    // 1. Descargar modelos activos de Ollama respetando SYS_EMBED (funcione o no abierto el monitor)
    if (defined('LLM_IP') && defined('LLM_PORT')) {
        $embedModels = [];
        try {
            $stmtEmb = $pdo->query("SELECT nombre_archivo FROM modelos_ia WHERE LOWER(motor) = 'ollama' AND LOWER(categoria) = 'sys_embed'");
            if ($stmtEmb) {
                foreach ($stmtEmb->fetchAll(PDO::FETCH_COLUMN) as $em) {
                    $embedModels[] = strtolower(trim((string)$em));
                }
            }
        } catch (Throwable $e) {}

        $chPs = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/ps");
        curl_setopt($chPs, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chPs, CURLOPT_TIMEOUT, 2);
        $psRes = curl_exec($chPs);
        curl_close($chPs);

        if ($psRes) {
            $psData = json_decode($psRes, true);
            if (!empty($psData['models']) && is_array($psData['models'])) {
                foreach ($psData['models'] as $mod) {
                    $rawName = trim((string)($mod['name'] ?? ''));
                    if ($rawName === '') continue;

                    $lowName = strtolower($rawName);
                    $baseName = explode(':', $lowName)[0];
                    $isEmbed = false;
                    foreach ($embedModels as $em) {
                        if ($em === $lowName || explode(':', $em)[0] === $baseName) {
                            $isEmbed = true;
                            break;
                        }
                    }
                    if ($isEmbed) continue;

                    $chUnload = curl_init("http://" . LLM_IP . ":" . LLM_PORT . "/api/generate");
                    curl_setopt($chUnload, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($chUnload, CURLOPT_POST, true);
                    curl_setopt($chUnload, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                    curl_setopt($chUnload, CURLOPT_POSTFIELDS, json_encode(['model' => $rawName, 'keep_alive' => 0]));
                    curl_setopt($chUnload, CURLOPT_TIMEOUT, 3);
                    curl_exec($chUnload);
                    curl_close($chUnload);
                    $ollama_unloaded[] = $rawName;
                }
            }
        }
    }

    // 2. Descargar modelos y memoria en ComfyUI
    $comfy_url = rtrim(COMFY_URL, '/') . "/free";
    $payload = json_encode([
        "unload_models" => true,
        "free_memory" => true
    ]);

    $ch = curl_init($comfy_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 4);

    $resultado = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code === 200) {
        echo json_encode([
            'success' => true,
            'mensaje' => __('msg_vram_freed'),
            'ollama_unloaded' => $ollama_unloaded
        ]);
    } else {
        echo json_encode(['error' => __('err_vram_free_failed')]);
    }
    exit();
}

// ==============================================================================
// --- ACCIÓN: AUTODETECCIÓN DE MODELOS REMOVEBACKGROUND_SET EN COMFYUI ---
// ==============================================================================
if ($action === 'get_rembg_models') {
    $nodos_consulta = [
        'RembgByBiRefNetAdvanced_SET'   => null,
        'AutoDownloadBiRefNetModel_SET' => 'BiRefNet / BRIA 2.0 (SET)',
        'AutoDownloadBENModel_SET'      => 'BEN2 / MVANet (SET)',
        'AutoDownloadInSPyReNetModel_SET' => 'InSPyReNet (SET)',
        'AutoDownloadRMFormerModel_SET' => 'RMFormer (SET)',
        'AutoDownloadISNetModel_SET'    => 'ISNet / BRIA 1.4 (SET)',
        'AutoDownloadMODNetModel_SET'  => __('rembg_grp_modnet') ?? 'MODNet Retrato (SET)',
		'LoadRembgByBiRefNetModel_SET' => __('rembg_grp_local') ?? 'Modelos Locales /models/rembg (SET)'
    ];

    $mh = curl_multi_init();
    $handles = [];
    foreach (array_keys($nodos_consulta) as $cls) {
        $ch = curl_init(rtrim(COMFY_URL, '/') . '/object_info/' . rawurlencode($cls));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_multi_add_handle($mh, $ch);
        $handles[$cls] = $ch;
    }

    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running > 0);

    $info = [];
    foreach ($handles as $cls => $ch) {
        $raw = curl_multi_getcontent($ch);
        $dec = $raw ? json_decode($raw, true) : null;
        if (is_array($dec) && isset($dec[$cls])) {
            $info[$cls] = $dec[$cls];
        }
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    if (!isset($info['RembgByBiRefNetAdvanced_SET'])) {
        echo json_encode(['installed' => false, 'groups' => []]);
        exit();
    }

    $groups = [];
    foreach ($nodos_consulta as $cls => $label) {
        if ($label === null || !isset($info[$cls])) continue;
        $req = $info[$cls]['input']['required'] ?? [];
        $campo = ($cls === 'LoadRembgByBiRefNetModel_SET') ? 'model' : 'model_name';
        if (!isset($req[$campo])) continue;

        $opts = [];
        if (isset($req[$campo][1]['options']) && is_array($req[$campo][1]['options'])) {
            $opts = $req[$campo][1]['options'];
        } elseif (is_array($req[$campo][0])) {
            $opts = $req[$campo][0];
        }

        if (!empty($opts)) {
            $items = [];
            foreach ($opts as $opt_name) {
                $items[] = [
                    'value' => "SET::{$cls}::{$opt_name}",
                    'label' => $opt_name
                ];
            }
            $groups[] = ['label' => $label, 'items' => $items];
        }
    }

    echo json_encode(['installed' => true, 'groups' => $groups]);
    exit();
}

// ==============================================================================
// --- ACCIÓN: AUTODETECCIÓN DE MODELOS IP-ADAPTER, CLIP VISION Y FLUX REDUX ---
// ==============================================================================
if ($action === 'get_ipa_models') {
    $nodos = [
        'IPAdapterModelLoader' => 'ipadapter_file',
        'CLIPVisionLoader'     => 'clip_name',
        'StyleModelLoader'     => 'style_model_name'
    ];

    $mh = curl_multi_init();
    $handles = [];
    foreach (array_keys($nodos) as $cls) {
        $ch = curl_init(rtrim(COMFY_URL, '/') . '/object_info/' . rawurlencode($cls));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_multi_add_handle($mh, $ch);
        $handles[$cls] = $ch;
    }

    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.2);
    } while ($running > 0);

    $res_out = [
        'ipadapter_models'   => [],
        'clip_vision_models' => [],
        'style_models'       => []
    ];

    $mapa_claves = [
        'IPAdapterModelLoader' => 'ipadapter_models',
        'CLIPVisionLoader'     => 'clip_vision_models',
        'StyleModelLoader'     => 'style_models'
    ];

    foreach ($handles as $cls => $ch) {
        $raw = curl_multi_getcontent($ch);
        $dec = $raw ? json_decode($raw, true) : null;
        $campo = $nodos[$cls];
        $req = $dec[$cls]['input']['required'] ?? [];

        if (isset($req[$campo])) {
            if (isset($req[$campo][1]['options']) && is_array($req[$campo][1]['options'])) {
                $res_out[$mapa_claves[$cls]] = $req[$campo][1]['options'];
            } elseif (is_array($req[$campo][0])) {
                $res_out[$mapa_claves[$cls]] = $req[$campo][0];
            }
        }
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    echo json_encode($res_out);
    exit();
}
?>