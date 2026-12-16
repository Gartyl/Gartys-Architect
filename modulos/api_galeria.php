<?php
// ==============================================================================
// --- MÓDULO GALERÍA: FAVORITOS, VISIBILIDAD, FFMPEG Y GESTIÓN DE ARCHIVOS ---
// ==============================================================================

if ($action === 'toggle_public') {
    $prompt_id = intval($_POST['prompt_id'] ?? 0);
    $estado = intval($_POST['estado'] ?? 0);
    if (!empty($is_admin)) {
        $stmt = $pdo->prepare("UPDATE historial_prompts SET is_public = ? WHERE id = ?");
        $success = $stmt->execute([$estado, $prompt_id]);
    } else {
        $stmt = $pdo->prepare("UPDATE historial_prompts SET is_public = ? WHERE id = ? AND user_id = ?");
        $success = $stmt->execute([$estado, $prompt_id, $user_id]);
    }
    echo json_encode(['success' => $success]);
    exit();
}

if ($action === 'toggle_favorito') {
    $prompt_id = intval($_POST['prompt_id'] ?? 0);
    $estado = intval($_POST['estado'] ?? 0);
    $stmt = $pdo->prepare("UPDATE historial_prompts SET favorito = ? WHERE id = ? AND user_id = ?");
    $success = $stmt->execute([$estado, $prompt_id, $user_id]);
    echo json_encode(['success' => $success]);
    exit();
}

if ($action === 'get_recent_images') {
    $page = max(1, intval($_POST['page'] ?? 1));
    $limit = 24;
    $offset = ($page - 1) * $limit;
    
    $stmt_total = $pdo->prepare("SELECT COUNT(*) FROM historial_prompts WHERE user_id = ? AND imagen_path IS NOT NULL");
    $stmt_total->execute([$user_id]);
    $total = $stmt_total->fetchColumn();
    
    $total_pages = ceil($total / $limit);
    if ($total_pages < 1) $total_pages = 1;

    $stmt = $pdo->prepare("SELECT id, imagen_path FROM historial_prompts WHERE user_id = ? AND imagen_path IS NOT NULL ORDER BY id DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $user_id, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->bindValue(3, $offset, PDO::PARAM_INT);
    $stmt->execute();
    
    echo json_encode(['images' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'current_page' => $page, 'total_pages' => $total_pages]);
    exit();
}

if ($action === 'eliminar_prompt') {
    $prompt_id = intval($_POST['prompt_id'] ?? 0);
    $galeria_dir = __DIR__ . '/../galeria/';

    // 1. Obtenemos los datos vitales ANTES de borrar
    $stmt = $pdo->prepare("SELECT imagen_path, descripcion_original, fecha_hora FROM historial_prompts WHERE id = ? AND user_id = ?");
    $stmt->execute([$prompt_id, $user_id]);
    $row = $stmt->fetch();
    
    if ($row) {
        $img_path = $row['imagen_path'];
        $desc = $row['descripcion_original'];
        
        // 2. Borrar el archivo multimedia y posibles JSON con su nombre
        if (!empty($img_path)) {
            $filepath = $galeria_dir . $img_path;
            if (file_exists($filepath)) { 
                @unlink($filepath); 
            }
            
            $json_alt = $galeria_dir . pathinfo($img_path, PATHINFO_FILENAME) . '.json';
            if (file_exists($json_alt)) { 
                @unlink($json_alt); 
            }
        }
        
        // 3. Borrar el JSON vinculado a este ID directo
        $json_file = $galeria_dir . 'workflow_' . $prompt_id . '.json';
        if (file_exists($json_file)) {
            @unlink($json_file);
        }

        // 4. Comprobar si quedan variantes vivas de esta misma sesión (100% compatible con MySQL y SQLite)
        $fecha_limite = date('Y-m-d H:i:s', strtotime($row['fecha_hora']) - 3600);
        $stmt_check = $pdo->prepare("SELECT COUNT(id) FROM historial_prompts WHERE user_id = ? AND descripcion_original = ? AND id != ? AND fecha_hora >= ?");
        $stmt_check->execute([$user_id, $desc, $prompt_id, $fecha_limite]);
        $variantes_vivas = (int)$stmt_check->fetchColumn();
        
        if ($variantes_vivas === 0) {
            $stmt_old = $pdo->prepare("SELECT id FROM historial_prompts WHERE user_id = ? AND descripcion_original = ? ORDER BY id ASC LIMIT 1");
            $stmt_old->execute([$user_id, $desc]);
            $row_old = $stmt_old->fetch();
            
            if ($row_old) {
                $json_padre = $galeria_dir . 'workflow_' . $row_old['id'] . '.json';
                if (file_exists($json_padre)) {
                    @unlink($json_padre);
                }
            }
        }
    }
    
    // 5. Borrar el registro de la BBDD
    $stmt = $pdo->prepare("DELETE FROM historial_prompts WHERE id = ? AND user_id = ?");
    $success = $stmt->execute([$prompt_id, $user_id]);

    // 6. 🧹 BARREDORA AUTOMÁTICA DE WORKFLOW_*.JSON HUÉRFANOS
    // Limpia cualquier .json cuyo ID ya no exista en la tabla historial_prompts
    try {
        $archivos_json = glob($galeria_dir . 'workflow_*.json');
        if (!empty($archivos_json)) {
            $ids_en_bd = $pdo->query("SELECT id FROM historial_prompts")->fetchAll(PDO::FETCH_COLUMN);
            $mapa_ids = array_flip($ids_en_bd);
            $ahora = time();

            foreach ($archivos_json as $ruta_wf) {
                if (preg_match('/workflow_(\d+)\.json$/', basename($ruta_wf), $matches)) {
                    $wf_id = (int)$matches[1];
                    // Si el ID no existe en la BBDD y el archivo tiene más de 15 min (para no tocar renders activos)
                    if (!isset($mapa_ids[$wf_id]) && ($ahora - @filemtime($ruta_wf) > 900)) {
                        @unlink($ruta_wf);
                    }
                }
            }
        }
    } catch (Exception $e) {}

    echo json_encode(['success' => $success]);
    exit();
}

// ==============================================================================
// --- OBTENER PROMPT PARA REUTILIZAR EN PORTADA ---
// ==============================================================================

if ($action === 'get_single_image_data') {
    $img_id = intval($_POST['img_id']);
    // Permitimos cargar el prompt si es del usuario O si está puesto como público en la Galería
    $stmt = $pdo->prepare("SELECT modelo, metadata, descripcion_original, prompt_positivo, prompt_negativo, imagen_path FROM historial_prompts WHERE id = ? AND (user_id = ? OR is_public = 1)");
    $stmt->execute([$img_id, $user_id]);
    echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
    exit();
}

if ($action === 'concatenar_videos') {
    @set_time_limit(300);
    $videos_json = $_POST['videos_array'] ?? '[]';
    $audio_data  = $_POST['audio_data'] ?? null;
    $tramos      = json_decode($videos_json, true);

    $merge_post_ui   = (($_POST['merge_post_ui'] ?? '0') === '1');
    $merge_fps_mode  = trim((string)($_POST['merge_fps_mode'] ?? 'native'));
    $merge_fps_blend = (($_POST['merge_fps_blend'] ?? '1') === '1');
    $merge_speed     = isset($_POST['merge_speed']) ? max(0.5, min(2.0, floatval($_POST['merge_speed']))) : 1.0;
    $merge_orig_vol  = isset($_POST['merge_orig_vol']) ? max(0.0, min(2.0, floatval($_POST['merge_orig_vol']))) : 1.0;
    $merge_extra_vol = isset($_POST['merge_extra_vol']) ? max(0.0, min(2.0, floatval($_POST['merge_extra_vol']))) : 1.0;

    $has_extra_upload = (!empty($_FILES['extra_audio']['tmp_name']) && is_uploaded_file($_FILES['extra_audio']['tmp_name']));
    $post_activo = ($merge_fps_mode !== 'native')
                || (abs($merge_speed - 1.0) > 0.01)
                || (abs($merge_orig_vol - 1.0) > 0.01)
                || $has_extra_upload;

    if (empty($tramos) || (count($tramos) < 2 && !$post_activo)) {
        echo json_encode(['error' => __('err_ffmpeg_not_enough_clips')]);
        exit();
    }

    $tmp_dir = sys_get_temp_dir();
    $lista_txt_path = $tmp_dir . '/lista_concat_' . uniqid() . '.txt';
    $lista_content = "";

    foreach ($tramos as $tramo) {
        $path = __DIR__ . '/../galeria/' . basename($tramo);
        if (file_exists($path)) { $lista_content .= "file '" . str_replace('\\', '/', $path) . "'\n"; }
    }
    file_put_contents($lista_txt_path, $lista_content);

    $primer_video   = __DIR__ . '/../galeria/' . basename($tramos[0]);
    $lienzo_w       = 1280;
    $lienzo_h       = 720;
    $fps_nativo     = 0;
    $orig_has_audio = false;

    if (file_exists($primer_video)) {
        $probe_cmd = "ffprobe -v error -select_streams v:0 -show_entries stream=width,height,r_frame_rate -of default=noprint_wrappers=1 " . escapeshellarg($primer_video);
        $probe_lines = [];
        exec($probe_cmd, $probe_lines);
        foreach ($probe_lines as $linea) {
            if (strpos($linea, '=') === false) continue;
            [$k, $v] = explode('=', trim($linea), 2);
            if ($k === 'width' && intval($v) > 0)  $lienzo_w = intval($v);
            if ($k === 'height' && intval($v) > 0) $lienzo_h = intval($v);
            if ($k === 'r_frame_rate' && !empty($v)) {
                if (strpos($v, '/') !== false) {
                    [$num, $den] = explode('/', $v, 2);
                    if (floatval($den) > 0) $fps_nativo = (int)round(floatval($num) / floatval($den));
                } else {
                    $fps_nativo = (int)round(floatval($v));
                }
            }
        }
        $probe_aud = trim((string)exec("ffprobe -v error -select_streams a:0 -show_entries stream=codec_type -of csv=p=0 " . escapeshellarg($primer_video)));
        $orig_has_audio = (stripos($probe_aud, 'audio') !== false);
    }

    if ($lienzo_w % 2 !== 0) $lienzo_w++;
    if ($lienzo_h % 2 !== 0) $lienzo_h++;

    // Priorizamos los FPS nativos del primer clip (24 en MiniMax/LTX, 16 en Wan)
    $base_fps = ($fps_nativo > 0) ? $fps_nativo : (isset($_POST['video_fps']) ? intval($_POST['video_fps']) : 16);
    if ($base_fps <= 0) $base_fps = 16;

    if ($merge_fps_mode === 'double') {
        $video_fps = min(60, $base_fps * 2);
    } elseif (in_array($merge_fps_mode, ['24', '30', '60'], true)) {
        $video_fps = intval($merge_fps_mode);
    } else {
        $video_fps = $base_fps;
    }

    $nombre_final = 'byGarty_LTX_Epic_' . time() . '.mp4';
    $ruta_final   = __DIR__ . '/../galeria/' . $nombre_final;

    // Cadena de filtros de vídeo: lienzo + velocidad + FPS / blend
    $vf_steps = [
        "scale={$lienzo_w}:{$lienzo_h}:force_original_aspect_ratio=decrease",
        "pad={$lienzo_w}:{$lienzo_h}:(ow-iw)/2:(oh-ih)/2",
        "setsar=1"
    ];

    $speed_changed = (abs($merge_speed - 1.0) > 0.01);
    if ($speed_changed) {
        $pts_mult = rtrim(rtrim(number_format(1.0 / $merge_speed, 6, '.', ''), '0'), '.');
        $vf_steps[] = "setpts={$pts_mult}*PTS";
    }

    if ($merge_fps_blend && ($video_fps > $base_fps || $merge_speed < 0.99)) {
        $vf_steps[] = "framerate=fps={$video_fps}:interp_start=0:interp_end=255:scene=8.2";
    } else {
        $vf_steps[] = "fps={$video_fps}";
    }
    $vf_chain = implode(',', $vf_steps);

    // Preparación de pista de audio externa (archivo subido en mesa de mezclas o base64 legado)
    $tmp_audio = null;
    if ($has_extra_upload) {
        $ext_aud = strtolower(pathinfo($_FILES['extra_audio']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext_aud, ['mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac'], true)) $ext_aud = 'mp3';
        $tmp_audio = $tmp_dir . '/audio_extra_' . uniqid() . '.' . $ext_aud;
        @move_uploaded_file($_FILES['extra_audio']['tmp_name'], $tmp_audio);
    } elseif (!empty($audio_data)) {
        $tmp_audio = $tmp_dir . '/audio_concat_' . uniqid() . '.mp3';
        file_put_contents($tmp_audio, base64_decode($audio_data));
    }

    if (!$merge_post_ui && !$post_activo) {
        // Flujo rápido original (multi-tramo automático sin cambios de post-proceso)
        if ($tmp_audio !== null) {
            $cmd = "ffmpeg -y -f concat -safe 0 -i " . escapeshellarg($lista_txt_path) . " -i " . escapeshellarg($tmp_audio)
                 . " -vf \"{$vf_chain}\" -c:v libx265 -preset fast -crf 12 -pix_fmt yuv420p10le -tag:v hvc1 -c:a aac -b:a 192k -movflags +faststart -map 0:v:0 -map 1:a:0 -shortest "
                 . escapeshellarg($ruta_final) . " 2>&1";
        } else {
            $cmd = "ffmpeg -y -f concat -safe 0 -i " . escapeshellarg($lista_txt_path)
                 . " -vf \"{$vf_chain}\" -c:v libx265 -preset fast -crf 12 -pix_fmt yuv420p10le -tag:v hvc1 -c:a aac -b:a 192k -movflags +faststart "
                 . escapeshellarg($ruta_final) . " 2>&1";
        }
    } else {
        // Flujo con post-procesado y mezcla de audio controlada
        $use_orig_audio  = ($orig_has_audio && $merge_orig_vol > 0.005);
        $use_extra_audio = ($tmp_audio !== null && is_file($tmp_audio) && $merge_extra_vol > 0.005);

        $fc_parts  = ["[0:v]{$vf_chain}[vout]"];
        $spd_str   = number_format($merge_speed, 2, '.', '');
        $orig_vstr = number_format($merge_orig_vol, 2, '.', '');
        $ext_vstr  = number_format($merge_extra_vol, 2, '.', '');
        $atempo    = $speed_changed ? "atempo={$spd_str}," : "";

        $inputs_cmd = "-f concat -safe 0 -i " . escapeshellarg($lista_txt_path);
        if ($use_extra_audio) {
            $inputs_cmd .= " -i " . escapeshellarg($tmp_audio);
        }

        if ($use_orig_audio && $use_extra_audio) {
            $fc_parts[] = "[0:a]{$atempo}volume={$orig_vstr}[a0]";
            $fc_parts[] = "[1:a]volume={$ext_vstr}[a1]";
            $fc_parts[] = "[a0][a1]amix=inputs=2:duration=first:dropout_transition=2:normalize=0[aout]";
            $map_audio  = '-map "[aout]" -c:a aac -b:a 192k';
        } elseif ($use_extra_audio) {
            $fc_parts[] = "[1:a]volume={$ext_vstr}[aout]";
            $map_audio  = '-map "[aout]" -c:a aac -b:a 192k -shortest';
        } elseif ($use_orig_audio) {
            $fc_parts[] = "[0:a]{$atempo}volume={$orig_vstr}[aout]";
            $map_audio  = '-map "[aout]" -c:a aac -b:a 192k';
        } else {
            $map_audio  = '-an';
        }

        $filter_complex = implode(';', $fc_parts);
        $cmd = "ffmpeg -y {$inputs_cmd} -filter_complex " . escapeshellarg($filter_complex)
             . " -map \"[vout]\" {$map_audio} -c:v libx265 -preset fast -crf 12 -pix_fmt yuv420p10le -tag:v hvc1 -movflags +faststart "
             . escapeshellarg($ruta_final) . " 2>&1";
    }

    $output = [];
    exec($cmd, $output, $return_var);
    @unlink($lista_txt_path);
    if ($tmp_audio !== null) @unlink($tmp_audio);

    if ($return_var === 0 && file_exists($ruta_final)) {
        $video_base64 = base64_encode(file_get_contents($ruta_final));

        try {
            global $pdo; 
            $nombre_primer_tramo = basename($tramos[0]);
            $stmt = $pdo->prepare("SELECT user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, metadata, embedding FROM historial_prompts WHERE imagen_path = ?");
            $stmt->execute([$nombre_primer_tramo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                $row = [
                    'user_id' => $_SESSION['user_id'] ?? 1, 'modelo' => __('lbl_manual_fusion'), 'descripcion_original' => __('lbl_fusion_description'),
                    'prompt_positivo' => '', 'prompt_negativo' => '', 'metadata' => '{"Nota":"' . __('lbl_fusion_metadata') . '"}', 'embedding' => null
                ];
            }

            $pdo->prepare("INSERT INTO historial_prompts (user_id, modelo, descripcion_original, prompt_positivo, prompt_negativo, imagen_path, metadata, embedding) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$row['user_id'], $row['modelo'], $row['descripcion_original'], $row['prompt_positivo'], $row['prompt_negativo'], $nombre_final, $row['metadata'], $row['embedding'] ?? null]);
            
            $borrar_origenes = filter_var($_POST['borrar_origenes'] ?? 'true', FILTER_VALIDATE_BOOLEAN);
            if ($borrar_origenes) {
                $nombres_limpios = array_map('basename', $tramos);
                $inQuery = implode(',', array_fill(0, count($nombres_limpios), '?'));
                
                // Obtenemos los IDs antes de borrarlos para eliminar también sus workflow_X.json
                $stmt_ids = $pdo->prepare("SELECT id FROM historial_prompts WHERE imagen_path IN ($inQuery)");
                $stmt_ids->execute($nombres_limpios);
                $ids_tramos = $stmt_ids->fetchAll(PDO::FETCH_COLUMN);
                foreach ($ids_tramos as $id_tramo) {
                    @unlink(__DIR__ . '/../galeria/workflow_' . intval($id_tramo) . '.json');
                }

                $pdo->prepare("DELETE FROM historial_prompts WHERE imagen_path IN ($inQuery)")->execute($nombres_limpios);
                foreach ($tramos as $tramo) { @unlink(__DIR__ . '/../galeria/' . basename($tramo)); }
            }
        } catch (Exception $e) { error_log(__('log_err_gallery_sync') . ": " . $e->getMessage()); }

        echo json_encode(['status' => 'completed', 'images' => [$video_base64], 'final_filename' => $nombre_final]);
    } else {
        echo json_encode(['error' => __('err_ffmpeg_assembly'), 'log' => $output]);
    }
    exit();
}

if ($action === 'subir_video_externo') {
    if (isset($_FILES['video_file'])) {
        $ext = strtolower(pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['mp4', 'webm'])) {
            $new_name = 'byGarty_Externo_' . uniqid() . '.' . $ext;
            move_uploaded_file($_FILES['video_file']['tmp_name'], __DIR__ . '/../galeria/' . $new_name);
            echo json_encode(['status' => 'completed', 'filename' => $new_name]);
        } else {
            echo json_encode(['error' => __('err_unsupported_format')]);
        }
    }
    exit();
}
?>