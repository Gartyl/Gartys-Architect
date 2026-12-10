<?php
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => __('err_session_expired')]);
    exit();
}

$user_id =$_SESSION['user_id'];

// ---------------------------------------------------------
// OBTENER CARAS DEL USUARIO
// ---------------------------------------------------------
if ($action === 'obtener_caras_reactor') {
    try {
        $stmt =$pdo->prepare("SELECT id, face_name, filename FROM reactor_faces WHERE user_id = ? ORDER BY face_name ASC");
        $stmt->execute([$user_id]);
        $caras =$stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'caras' => $caras]);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// ---------------------------------------------------------
// GUARDAR NUEVA CARA (.SAFETENSORS) EN COMFYUI
// ---------------------------------------------------------
if ($action === 'guardar_cara_reactor') {
    $face_name = trim($_POST['face_name'] ?? '');
    $image_base64 =$_POST['image'] ?? '';

    if (empty($face_name) \vert{}\vert{} empty($image_base64)) {
        echo json_encode(['error' => __('err_missing_data') ?? 'Faltan datos.']);
        exit();
    }

    try {
        // 1. Subir la imagen temporal a ComfyUI
        $img_data = strpos($image_base64, 'base64,') !== false ? explode('base64,', $image_base64)[1] :$image_base64;
        $tmp_file = sys_get_temp_dir() . '/reactor_new_' . uniqid() . '.png';
        file_put_contents($tmp_file, base64_decode($img_data));

        $cfile = function_exists('curl_file_create') ? curl_file_create($tmp_file, 'image/png', 'reactor_new.png') : '@' . realpath($tmp_file);$ch_up = curl_init(COMFY_URL . '/upload/image');
        curl_setopt($ch_up, CURLOPT_POST, true);
        curl_setopt($ch_up, CURLOPT_POSTFIELDS, ['image' =>$cfile]);
        curl_setopt($ch_up, CURLOPT_RETURNTRANSFER, true);$res_up = json_decode(curl_exec($ch_up), true);$ch_up = null;
        @unlink($tmp_file);

        if (!isset($res_up['name'])) {
            throw new Exception(__('err_upload_reference_failed'));
        }

        // 2. Crear workflow m¨ªnimo para aislar el rostro y guardarlo
        $safe_name = preg_replace('/[^a-zA-Z0-9_-]/', '', str_replace(' ', '_',$face_name));
        if ($safe_name === '') $safe_name = 'face';$safe_filename = "usr_" . $user_id . "_" . $safe_name . "_" . time();

        $workflow = [
            "1" => [
                "inputs" => ["image" => $res_up['name'], "upload" => "image"],
                "class_type" => "LoadImage"
            ],
            "2" => [
                "inputs" => [
                    "save_mode" => true,
                    "face_model_name" => $safe_filename,
                    "select_face_index" => 0,
                    "image" => ["1", 0]
                ],
                "class_type" => "ReActorSaveFaceModel"
            ]
        ];

        // 3. Enviar a la cola de ComfyUI
        $ch = curl_init(COMFY_URL . "/prompt");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["prompt" => $workflow]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);$res = json_decode(curl_exec($ch), true);$ch = null;

        if (!isset($res['prompt_id'])) {
            throw new Exception(__('err_extractor_node_failed'));
        }

        // 4. Guardar registro en base de datos local
        // Guardamos el original ($face_name) para la interfaz
        // y el sanitizado con la extensi¨®n ($safe_filename) para el sistema de archivos
        $archivo_final =$safe_filename . ".safetensors";

        $stmt =$pdo->prepare("INSERT INTO reactor_faces (user_id, face_name, filename) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $face_name,$archivo_final]);

        echo json_encode([
            'success' => true,
            'cara' => [
                'id' => $pdo->lastInsertId(),
                'face_name' => $face_name,
                'filename' => $archivo_final
            ]
        ]);

    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// ---------------------------------------------------------
// ELIMINAR CARA (.SAFETENSORS)
// ---------------------------------------------------------
if ($action === 'eliminar_cara_reactor') {
    $filename =$_POST['filename'] ?? '';

    if (empty($filename)) {
        echo json_encode(['error' => __('err_missing_data') ?? 'Falta el nombre del archivo.']);
        exit();
    }

    try {
        // 1. CONSTRUIR LA RUTA F¨ªSICA A COMFYUI
        $base_models_dir = defined('COMFY_MODELS_DIR') ? rtrim(COMFY_MODELS_DIR, '/\\') : 'C:/ComfyUI/models';
        $ruta_fisica = $base_models_dir . '/reactor/faces/' . basename($filename);
        $ruta_fisica = str_replace(['\\', '/'], DIRECTORY_SEPARATOR,$ruta_fisica);

        $mensaje_debug = "";

        // 2. ELIMINAR EL ARCHIVO F¨ªSICO DIRECTAMENTE
        if (file_exists($ruta_fisica)) {
            if (!@unlink($ruta_fisica)) {$mensaje_debug = " No se ha podido borrar el archivo f¨ªsico (Windows deneg¨® el permiso o est¨¢ en uso por ComfyUI): " . $ruta_fisica;
            }
        } else {
            $mensaje_debug = " El archivo f¨ªsico no exist¨ªa en esta ruta: " . $ruta_fisica;
        }

        // 3. ELIMINAR EL REGISTRO DE LA BASE DE DATOS
        $stmt =$pdo->prepare("DELETE FROM reactor_faces WHERE user_id = ? AND filename = ?");
        $stmt->execute([$user_id,$filename]);

        // Si hubo alg¨²n problema f¨ªsico, mostramos la alerta para diagnosticar, pero la BD ya est¨¢ limpia
        if ($mensaje_debug !== "") {
            echo json_encode(['error' => 'Registro borrado de la interfaz, pero:' . $mensaje_debug]);
        } else {
            echo json_encode(['success' => true]);
        }

    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
    exit();
}

// ---------------------------------------------------------
// FUSIONAR DOS CARAS GUARDADAS (.SAFETENSORS) EN COMFYUI
// ---------------------------------------------------------
if ($action === 'fusionar_caras_reactor') {

    $cara1 = trim($_POST['face_1'] ?? '');
    $cara2 = trim($_POST['face_2'] ?? '');
    $nuevo_nombre = trim($_POST['nuevo_nombre'] ?? '');

    if (empty($cara1) || empty($cara2) \vert{}\vert{} empty($nuevo_nombre)) {
        echo json_encode([
            'error' => __('err_missing_data') ?? 'Faltan datos o rostros a seleccionar.'
        ]);
        exit();
    }

    if ($cara1 ===$cara2) {
        echo json_encode([
            'error' => __('err_reac_same_face') ?? 'Selecciona dos rostros diferentes para fusionar.'
        ]);
        exit();
    }

    try {
        // 1. Validar que los dos modelos pertenecen al usuario
        $stmt_check =$pdo->prepare(
            "SELECT filename
             FROM reactor_faces
             WHERE user_id = ? AND filename IN (?, ?)"
        );
        $stmt_check->execute([$user_id, $cara1,$cara2]);
        $caras_validas =$stmt_check->fetchAll(PDO::FETCH_COLUMN);

        if (
            count($caras_validas) !== 2 ||
            !in_array($cara1,$caras_validas, true) ||
            !in_array($cara2,$caras_validas, true)
        ) {
            throw new Exception(
                __('err_reac_invalid_models') ?? 'Uno o ambos modelos faciales no existen o no pertenecen al usuario.'
            );
        }

        // 2. Preparar el nombre del nuevo archivo
        $safe_name = preg_replace(
            '/[^a-zA-Z0-9_-]/',
            '',
            str_replace(' ', '_', $nuevo_nombre)
        );

        if ($safe_name === '') {
            throw new Exception(__('err_reac_invalid_name') ?? 'El nombre del nuevo modelo no es v¨¢lido.');
        }

        $safe_filename_no_ext = "usr_" . $user_id . "_blend_" . $safe_name . "_" . time();
        $archivo_final =$safe_filename_no_ext . ".safetensors";

        // 3. Workflow: cargar ambos modelos y fusionarlos con ReActorBuildFaceModel
        $workflow = [
            "1" => [
                "inputs" => ["face_model" => $cara1],
                "class_type" => "ReActorLoadFaceModel"
            ],
            "2" => [
                "inputs" => ["face_model" => $cara2],
                "class_type" => "ReActorLoadFaceModel"
            ],
            "3" => [
                "inputs" => [
                    "face_model1" => ["1", 0],
                    "face_model2" => ["2", 0]
                ],
                "class_type" => "ReActorMakeFaceModelBatch"
            ],
            "4" => [
                "inputs" => [
                    "save_mode" => true,
                    "send_only" => false,
                    "face_model_name" => $safe_filename_no_ext,
                    "compute_method" => "Mean",
                    "face_models" => ["3", 0]
                ],
                "class_type" => "ReActorBuildFaceModel"
            ]
        ];

        // 4. Enviar el workflow a ComfyUI
        $ch = curl_init(COMFY_URL . "/prompt");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(["prompt" => $workflow]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30
        ]);

        $respuesta = curl_exec($ch);$curl_error = curl_error($ch);$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);$ch = null;

        if ($respuesta === false) {
            throw new Exception('Error de conexi¨®n con ComfyUI: ' . $curl_error);
        }

        $res = json_decode($respuesta, true);

        if ($http_code < 200 || $http_code >= 300 \vert{}\vert{} !isset($res['prompt_id'])) {
            $detalle =$res['error']['message'] ?? $res['error'] ?? $respuesta;
            throw new Exception(
                'ComfyUI rechaz¨® la fusi¨®n: ' . (is_string($detalle) ? $detalle : json_encode($detalle))
            );
        }

        // 4.5. Esperar hasta 2 segundos a que ComfyUI escriba el .safetensors en disco
        $base_models_dir = defined('COMFY_MODELS_DIR') ? rtrim(COMFY_MODELS_DIR, '/\\') : '';
        if (!empty($base_models_dir)) {
            $ruta_esperada = str_replace(['\\', '/'], DIRECTORY_SEPARATOR,$base_models_dir . '/reactor/faces/' . $archivo_final);$intentos = 0;
            while (!file_exists($ruta_esperada) &&$intentos < 20) {
                usleep(100000); // Espera 0.1s por intento (m¨¢x. 2 segundos)
                clearstatcache(true, $ruta_esperada);$intentos++;
            }
        }

        // 5. Registrar la fusi¨®n en la base de datos
        // ComfyUI ha aceptado el trabajo, pero todav¨ªa puede estar terminando en segundo plano
        $stmt_ins =$pdo->prepare(
            "INSERT INTO reactor_faces (user_id, face_name, filename) VALUES (?, ?, ?)"
        );
        $stmt_ins->execute([$user_id, $nuevo_nombre,$archivo_final]);

        echo json_encode([
            'success' => true,
            'pending' => true,
            'prompt_id' => $res['prompt_id'],
            'cara' => [
                'id' => $pdo->lastInsertId(),
                'face_name' => $nuevo_nombre,
                'filename' => $archivo_final
            ]
        ]);

    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }

    exit();
}
?>