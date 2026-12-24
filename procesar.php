<?php
// ==============================================================================
// --- PROCESAR.PHP: ENRUTADOR PRINCIPAL (FRONT CONTROLLER) ---
// ==============================================================================
ini_set('max_execution_time', '0'); 
set_time_limit(0); 
ini_set('memory_limit', '2048M');
error_reporting(0); 

session_start();
require_once 'db.php';
require_once 'config.php';

// --- SISTEMA DE IDIOMAS ---
if (isset($_POST['idioma']) && in_array(strtolower($_POST['idioma']), ['es', 'en', 'ca'])) {
    $lang = strtolower($_POST['idioma']);
} elseif (isset($_SESSION['lang']) && in_array($_SESSION['lang'], ['es', 'en', 'ca'])) {
    $lang = $_SESSION['lang'];
} elseif (isset($_COOKIE['user_lang']) && in_array($_COOKIE['user_lang'], ['es', 'en', 'ca'])) {
    $lang = $_COOKIE['user_lang'];
} else {
    $lang = 'es';
}

$diccionario = [];
$ruta_idioma = __DIR__ . "/lang/{$lang}.php";
if (file_exists($ruta_idioma)) {
    $diccionario = include $ruta_idioma;
}

if (!function_exists('__')) {
    function __($clave) {
        global $diccionario;
        return isset($diccionario[$clave]) ? $diccionario[$clave] : $clave;
    }
}

// Salida JSON limpia
while (ob_get_level()) ob_end_clean();
ob_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => __('err_session_expired')]);
    exit();
}

// --- SERVIR MINIATURAS DE WILDCARDS DESDE COMFYUI (GET) ---
if (($_GET['action'] ?? '') === 'get_wildcard_thumb') {
    session_write_close();
    $rel = ltrim(str_replace('\\', '/', (string)($_GET['f'] ?? '')), '/');
    if ($rel === '' || strpos($rel, '..') !== false) { http_response_code(400); exit(); }

    $comfy_base = defined('COMFY_MODELS_DIR') ? dirname(rtrim(COMFY_MODELS_DIR, '/\\')) : 'C:/ComfyUI';
    $base_dir = realpath($comfy_base . '/custom_nodes/comfyui-dynamicprompts/wildcards');
    $full = $base_dir ? realpath($base_dir . DIRECTORY_SEPARATOR . $rel) : false;

    if (!$full || !$base_dir || strpos($full, $base_dir) !== 0 || !is_file($full)) {
        http_response_code(404); exit();
    }
    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
    $mimes = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
    if (!isset($mimes[$ext])) { http_response_code(403); exit(); }

    if (ob_get_length()) ob_end_clean();
    header('Content-Type: ' . $mimes[$ext]);
    header('Cache-Control: public, max-age=86400');
    readfile($full);
    exit();
}

try {
    // ¡LA VACUNA CONTRA EL ERROR 502!
    session_write_close(); 

    // CARGAMOS FUNCIONES GLOBALES
    require_once __DIR__ . '/modulos/core_funciones.php';

    // IDENTIFICAMOS LA ACCIÓN
    $action = $_POST['action'] ?? '';

    // Excepción: Ejecución directa del LLM
    if (isset($_POST['ejecutar_llm']) && $_POST['ejecutar_llm'] === 'true') {
        require_once __DIR__ . '/modulos/api_llm.php';
        exit();
    }

    // ==========================================================================
    // --- ENRUTADOR (SWITCH) ---
    // ==========================================================================
    switch ($action) {
        // --- GPU Y COMFYUI ---
        case 'liberar_vram':
        case 'generar_imagen':
        case 'get_rembg_models':
        case 'get_ipa_models':
            require_once __DIR__ . '/modulos/api_gpu.php';
            break;
        case 'angel_guardia':
        case 'check_ticket':
        case 'check_queue':
		case 'cancelar_tarea':
		case 'gestionar_cola_comfy':
            require_once __DIR__ . '/modulos/api_radar.php';
            break;
	    case 'get_checkpoints':
        case 'get_loras':
        case 'get_lora_trigger':
            require_once __DIR__ . '/modulos/api_nodos.php';
            break;
			
		// --- NUEVO: REACTOR FACESWAP ---
        case 'obtener_caras_reactor':
        case 'guardar_cara_reactor':
        case 'eliminar_cara_reactor':
		case 'fusionar_caras_reactor':
            require_once __DIR__ . '/modulos/api_reactor.php';
            break;
			
		// --- FICHAS DE PERSONAJE (CAST) ---
        case 'obtener_cast':
        case 'guardar_cast':
        case 'eliminar_cast':
            require_once __DIR__ . '/modulos/api_cast.php';
            break;	
			
		// --- ESTUDIO DE PERSONAJE (FASE 1, 2 Y 3) ---
        case 'estudio_modelos':
        case 'estudio_medir_audio':
        case 'estudio_listar_escenas':
        case 'estudio_guardar_escena':
        case 'estudio_borrar_escena':
        case 'estudio_generar_guion':
        case 'estudio_extraer_frame':
        case 'estudio_montar_escena':
        case 'estudio_adoptar_frame0':
        case 'estudio_animatic':
        case 'estudio_cancelar_render':
		case 'estudio_listar_audios':
		case 'estudio_traducir_direccion':
            require_once __DIR__ . '/modulos/api_estudio.php';
            break;
			
		// --- NUEVO: AUDIO Y CLONACIÓN DE VOZ ---
        case 'generar_audio':
        case 'clonar_audio':
        case 'subir_audio_referencia':
        case 'obtener_voces':        
        case 'guardar_voz':          
        case 'eliminar_voz':         
        case 'optimizar_prompt_sfx': // <-- NUEVO: Maestro Musical IA
            require_once __DIR__ . '/modulos/api_audio.php';
            break;

        // --- LLM Y VISIÓN ---
		case 'procesar_auto_arquitecto':
            require_once __DIR__ . '/modulos/api_auto_arquitecto.php';
            break;
        case 'vision_extract':
        case 'describir_imagen':
            require_once __DIR__ . '/modulos/api_vision.php';
            break;
        case 'amplificar_prompt':
		case 'generar_storyboard':
        case 'traducir_rapido':
        case 'generar_prompt_sorpresa':
        case 'get_wildcards':
        case 'generar_thumb_wildcard':
        case 'get_embeddings':
		case 'liberar_modelo_ollama':
        case 'get_ollama_models':
		case 'get_system_stats':
            require_once __DIR__ . '/modulos/api_utilidades.php';
            break;

        // --- GALERÍA Y VÍDEO ---
        case 'toggle_public':
        case 'toggle_favorito':
        case 'get_recent_images':
        case 'eliminar_prompt':
        case 'get_single_image_data':
        case 'concatenar_videos':
        case 'subir_video_externo':
		    require_once __DIR__ . '/modulos/api_galeria.php';
            break;

        // --- ADMINISTRACIÓN Y ONBOARDING ---
        case 'descargar_civitai':
        case 'leer_progreso_descarga':
        case 'ping_servicios':
		case 'guardar_ruta_comfy':
        case 'instalar_basico':
        case 'get_modelos_bd':
        case 'get_active_models':
        case 'save_modelo_bd':
		case 'update_modelo_bd':
        case 'delete_modelo_bd':
        case 'toggle_modelo_bd':
        case 'duplicar_prompt':
        case 'get_prompts_bd':
        case 'save_prompt_bd':
        case 'update_prompt_bd':
        case 'delete_prompt_bd':
        case 'toggle_prompt_bd':
        case 'admin_get_idiomas':
        case 'admin_leer_idioma':
        case 'admin_guardar_idioma':
		    require_once __DIR__ . '/modulos/api_admin.php';
            break;

        default:
            // Si no hay 'action', pero hay 'selector', es el Arquitecto generando un prompt JSON
            if (isset($_POST['selector'])) {
                require_once __DIR__ . '/modulos/api_llm.php';
           } else {
                echo json_encode(['error' => __('err_invalid_router_action')]);
            }
            break;
    }

} catch (\Throwable $e) { 
    if (ob_get_length()) ob_clean();
    echo json_encode(['error' => __('err_backend_general') . ' ' . $e->getMessage()]); 
}
?>