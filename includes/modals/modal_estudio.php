<?php
$_estTxt = function ($key, $fallback = '') {
    return htmlspecialchars(__($key) ?? $fallback, ENT_QUOTES, 'UTF-8');
};
$_estJsDict = [
    // Fase 1
    'est_btn_shoot_with_voice'      => __('est_btn_shoot_with_voice') ?? '2. Rodar Vídeo con esta Voz',
    'est_btn_shoot_active'          => __('est_btn_shoot_active') ?? 'Rodar Toma Activa',
    'est_status_loading'            => __('est_status_loading') ?? 'Cargando personajes de Cast y motores...',
    'est_status_ready'              => __('est_status_ready') ?? 'Listo para rodar tu primera toma.',
    'est_status_queued'             => __('est_status_queued') ?? '(en cola / renderizando)...',
    'est_status_gen_voice'          => __('est_status_gen_voice') ?? 'Generando voz del personaje...',
    'est_status_synth_voice'        => __('est_status_synth_voice') ?? 'Sintetizando voz',
    'est_status_measure_audio'      => __('est_status_measure_audio') ?? 'Midiendo duración exacta del audio...',
    'est_status_voice_ok'           => __('est_status_voice_ok') ?? 'Voz lista ({dur}s). Escúchala y pulsa <b>2. Rodar Vídeo</b> cuando te convenza.',
    'est_status_prep_refs'          => __('est_status_prep_refs') ?? 'Preparando referencias del personaje...',
    'est_status_sending_take_dyn'   => __('est_status_sending_take_dyn') ?? 'Enviando toma ({frames}f @ {fps}fps) a ComfyUI...',
    'est_status_shooting_take'      => __('est_status_shooting_take') ?? 'Rodando toma ({frames}f)',
    'est_status_take_done'          => __('est_status_take_done') ?? 'Toma completada: ',
    'est_opt_no_cast'               => __('est_opt_no_cast') ?? '— Crea primero un personaje en Cast —',
    'est_opt_no_models_free'        => __('est_opt_no_models_free') ?? '— Sin modelos activos en BD —',
    'est_badge_no_voice'            => __('est_badge_no_voice') ?? 'Sin voz en Cast',
    'est_badge_refs'                => __('est_badge_refs') ?? 'ref(s)',
    'est_badge_loras'               => __('est_badge_loras') ?? 'LoRA/RefMod',
    'est_badge_trigger'             => __('est_badge_trigger') ?? 'Trigger activo',
    'est_frame0_set'                => __('est_frame0_set') ?? 'Frame 0 fijado: ',
    'est_lbl_frames_fps_dyn'        => __('est_lbl_frames_fps_dyn') ?? 'frames @ {fps}fps',
    'est_warn_select_cast'          => __('est_warn_select_cast') ?? 'Selecciona un personaje de Cast.',
    'est_warn_empty_dialogue'       => __('est_warn_empty_dialogue') ?? 'Escribe el diálogo del personaje antes de generar la voz.',
    'est_warn_no_voice'             => __('est_warn_no_voice') ?? 'Este personaje no tiene voz asignada en Cast (o cambia el motor TTS a OmniVoice).',
    'est_warn_no_model_free'        => __('est_warn_no_model_free') ?? 'Selecciona un modelo activo de la base de datos.',
    'est_warn_need_voice'           => __('est_warn_need_voice') ?? "En modo 'Voz primero', pulsa antes '1. Generar Voz' para aprobar el audio.",
    'est_warn_empty_take'           => __('est_warn_empty_take') ?? 'Escribe un diálogo o una acción para rodar la toma.',
    'est_err_read_file'             => __('est_err_read_file') ?? 'No se pudo leer ',
    'est_err_loading'               => __('est_err_loading') ?? 'Error cargando datos: ',
    'est_err_no_audio_ticket'       => __('est_err_no_audio_ticket') ?? 'No se recibió ticket de audio.',
    'est_err_measure_audio'         => __('est_err_measure_audio') ?? 'No se pudo analizar el audio generado.',
    'est_err_no_video_ticket'       => __('est_err_no_video_ticket') ?? 'ComfyUI no devolvió ticket para la toma.',
    'est_swal_err_title'            => __('est_swal_err_title') ?? 'Error en Estudio',
    'est_swal_warn_title'           => __('est_swal_warn_title') ?? 'Atención',
    'est_status_take_err_short'     => __('est_status_take_err_short') ?? 'Error al rodar la toma. Revisa el aviso.',
    'est_status_voice_err_short'    => __('est_status_voice_err_short') ?? 'Error al generar la voz. Revisa el aviso.',
    // Fase 2
    'est_scene_new_opt'             => __('est_scene_new_opt') ?? '— Nueva escena sin guardar —',
    'est_opt_no_llm'                => __('est_opt_no_llm') ?? '— Sin modelos Ollama detectados —',
    'est_lbl_active_shot'           => __('est_lbl_active_shot') ?? 'Editando Toma #{num}',
    'est_btn_shoot_all'             => __('est_btn_shoot_all') ?? 'Rodar Pendientes',
    'est_btn_stop_queue'            => __('est_btn_stop_queue') ?? 'Detener Cola',
    'est_shot_badge_pending'        => __('est_shot_badge_pending') ?? 'Pendiente',
    'est_shot_badge_ready'          => __('est_shot_badge_ready') ?? 'Lista',
    'est_shot_no_dialogue'          => __('est_shot_no_dialogue') ?? '(Sin diálogo)',
    'est_shot_move_left'            => __('est_shot_move_left') ?? 'Mover antes',
    'est_shot_move_right'           => __('est_shot_move_right') ?? 'Mover después',
    'est_shot_dup'                  => __('est_shot_dup') ?? 'Duplicar toma',
    'est_shot_del'                  => __('est_shot_del') ?? 'Quitar toma',
    'est_shot_clear'                => __('est_shot_clear') ?? 'Limpiar toma',
    'est_confirm_del_scene_title'   => __('est_confirm_del_scene_title') ?? '¿Eliminar escena?',
    'est_confirm_del_scene_txt'     => __('est_confirm_del_scene_txt') ?? 'Se borrará de la base de datos. Los vídeos ya renderizados seguirán en tu galería.',
    'est_btn_confirm_yes'           => __('est_btn_confirm_yes') ?? 'Sí, eliminar',
    'est_btn_confirm_cancel'        => __('est_btn_confirm_cancel') ?? 'Cancelar',
    'est_msg_scene_saved'           => __('est_msg_scene_saved') ?? 'Escena guardada en la base de datos.',
    'est_msg_scene_deleted'         => __('est_msg_scene_deleted') ?? 'Escena eliminada.',
    'est_msg_script_gen'            => __('est_msg_script_gen') ?? 'Ollama está escribiendo el guion ({num} tomas)...',
    'est_msg_script_ok'             => __('est_msg_script_ok') ?? 'Guion generado: {num} tomas listas en el timeline.',
    'est_msg_extracting_frame'      => __('est_msg_extracting_frame') ?? 'Extrayendo último fotograma para continuidad...',
    'est_msg_cont_ok'               => __('est_msg_cont_ok') ?? 'Último fotograma fijado como Frame 0 de la Toma #{num}.',
    'est_msg_queue_step'            => __('est_msg_queue_step') ?? 'Cola: rodando Toma #{cur} de {total}...',
    'est_msg_queue_done'            => __('est_msg_queue_done') ?? 'Secuencia completada ({total} tomas procesadas).',
    'est_msg_queue_stopped'         => __('est_msg_queue_stopped') ?? 'Cola detenida por el usuario.',
    'est_msg_assembling_dyn'        => __('est_msg_assembling_dyn') ?? 'Uniendo {num} tomas con FFmpeg ({fps}fps + audio sincronizado)...',
    'est_msg_assemble_ok'           => __('est_msg_assemble_ok') ?? 'Montaje final guardado en galería: ',
    'est_warn_no_idea'              => __('est_warn_no_idea') ?? 'Escribe primero una breve idea o sinopsis para el guion.',
    'est_warn_no_llm'               => __('est_warn_no_llm') ?? 'Selecciona un modelo de texto Ollama para escribir el guion.',
    'est_warn_no_cast_script'       => __('est_warn_no_cast_script') ?? 'Marca al menos un personaje de Cast para la escena.',
    'est_warn_need_video_cont'      => __('est_warn_need_video_cont') ?? 'Rueda primero esta toma antes de extraer su último fotograma.',
    'est_warn_need_2_videos'        => __('est_warn_need_2_videos') ?? 'Necesitas al menos 2 tomas renderizadas para montar la escena.',
    'est_warn_no_pending'           => __('est_warn_no_pending') ?? 'Todas las tomas ya tienen vídeo renderizado.',
    'est_default_scene_title'       => __('est_default_scene_title') ?? 'Escena sin título',
    'est_lbl_version_n'             => __('est_lbl_version_n') ?? 'v{num}',
    'est_badge_frame0_short'        => __('est_badge_frame0_short') ?? 'F0',
    'est_lbl_master_preview'        => __('est_lbl_master_preview') ?? 'Reproduciendo montaje final: ',
    'est_warn_diff_char_f0_title'   => __('est_warn_diff_char_f0_title') ?? 'Personaje distinto en la siguiente toma',
    'est_warn_diff_char_f0_txt'     => __('est_warn_diff_char_f0_txt') ?? 'La toma siguiente es de otro personaje. Usar el último fotograma de esta toma como Frame 0 puede mezclar caras. ¿Aplicarlo igualmente?',
    'est_btn_apply_anyway'          => __('est_btn_apply_anyway') ?? 'Sí, aplicar Frame 0',
    // Fase 3A + 3B + Storyboard / Animatic + Live Preview
    'est_ph_db_default'             => __('est_ph_db_default') ?? 'BD: {val}',
    'est_ph_model_default'          => __('est_ph_model_default') ?? 'Defecto BD',
    'est_ph_neg_prompt'             => __('est_ph_neg_prompt') ?? 'Opcional: deja vacío para usar el de BD del modelo...',
    'est_msg_scene_duplicated'      => __('est_msg_scene_duplicated') ?? 'Escena duplicada como nueva plantilla sin guardar.',
    'est_msg_shot_cleared'          => __('est_msg_shot_cleared') ?? 'Toma #1 reiniciada.',
    'est_msg_queue_auto_f0'         => __('est_msg_queue_auto_f0') ?? 'Cola: extrayendo Frame 0 automático para Toma #{num}...',
    'est_cat_other'                 => __('est_cat_other') ?? 'Otros',
    'est_cat_dit'                   => __('est_cat_dit') ?? 'DiT',
    'est_cat_video'                 => __('est_cat_video') ?? 'Vídeo',
    'est_lbl_local_img'             => __('est_lbl_local_img') ?? 'imagen local',
    'est_copy_suffix'               => __('est_copy_suffix') ?? ' (copia)',
    'est_confirm_clear_shot_title'  => __('est_confirm_clear_shot_title') ?? '¿Limpiar la Toma #1?',
    'est_confirm_clear_shot_txt'    => __('est_confirm_clear_shot_txt') ?? 'Se vaciarán el diálogo, la dirección, el Frame 0 y las referencias de vídeo de esta toma.',
    'est_btn_confirm_clear'         => __('est_btn_confirm_clear') ?? 'Sí, limpiar',
    'est_err_ollama_json'           => __('est_err_ollama_json') ?? 'Ollama no devolvió un guion JSON válido. Prueba de nuevo o cambia de modelo.',
    'est_opt_no_img_models'         => __('est_opt_no_img_models') ?? '— Sin modelos de imagen activos en BD —',
    'est_warn_no_img_model'         => __('est_warn_no_img_model') ?? 'Selecciona un modelo de imagen activo de la base de datos.',
    'est_warn_need_frame0'          => __('est_warn_need_frame0') ?? 'Primero genera o sube un Frame 0 para esta toma.',
    'est_status_gen_f0'             => __('est_status_gen_f0') ?? 'Generando Frame 0 con {model}...',
    'est_status_render_f0'          => __('est_status_render_f0') ?? 'Renderizando Frame 0',
    'est_status_f0_ready'           => __('est_status_f0_ready') ?? 'Frame 0 generado y fijado en la toma: ',
    'est_status_animatic_run'       => __('est_status_animatic_run') ?? 'Creando vídeo Animatic ({dur}s @ {fps}fps) con FFmpeg...',
    'est_status_animatic_ok'        => __('est_status_animatic_ok') ?? 'Animatic completado y añadido al timeline: ',
    'est_err_no_img_ticket'         => __('est_err_no_img_ticket') ?? 'ComfyUI no devolvió ticket para el Frame 0.',
    'est_live_revealing'            => __('est_live_revealing') ?? 'Revelando en directo...',
    'est_live_step'                 => __('est_live_step') ?? 'Paso {val}/{max}',
    // Cancelar + Fase 3C Postproducción
    'est_status_cancelling'         => __('est_status_cancelling') ?? 'Cancelando renderizado en ComfyUI...',
    'est_status_cancelled'          => __('est_status_cancelled') ?? 'Renderizado cancelado.',
    'est_err_cancel_comfy'          => __('est_err_cancel_comfy') ?? 'No se pudo contactar con ComfyUI para cancelar.',
    'est_badge_trim_short'          => __('est_badge_trim_short') ?? 'Recorte',
    'est_pp_opt_no_bgm'             => __('est_pp_opt_no_bgm') ?? '— Sin música de fondo —',
    'est_pp_bgm_local_set'          => __('est_pp_bgm_local_set') ?? 'Audio local: ',
    'est_warn_need_1_video'         => __('est_warn_need_1_video') ?? 'Necesitas al menos 1 toma renderizada para montar la escena.',
    // Selector LoRAs/RefMods + Traducción + Preescucha BGM
    'est_loras_weight_title'        => __('est_loras_weight_title') ?? 'Peso / fuerza en esta toma',
    'est_status_translating'        => __('est_status_translating') ?? 'Traduciendo dirección al inglés con {model}...',
    'est_status_translated'         => __('est_status_translated') ?? 'Dirección traducida al inglés.',
    'est_warn_empty_action'         => __('est_warn_empty_action') ?? 'Escribe primero la dirección de escena antes de traducir.',
    'est_err_translate_empty'       => __('est_err_translate_empty') ?? 'Ollama no devolvió ninguna traducción.',
    'est_pp_btn_play_bgm_title'     => __('est_pp_btn_play_bgm_title') ?? 'Preescuchar música seleccionada',
    'est_pp_btn_stop_bgm_title'     => __('est_pp_btn_stop_bgm_title') ?? 'Detener preescucha',
    'est_pp_warn_no_bgm_play'       => __('est_pp_warn_no_bgm_play') ?? 'Selecciona una pista de galería o sube un audio local para preescucharlo.',
    // Multi-personaje por toma
    'est_extra_cast_opt'            => __('est_extra_cast_opt') ?? '+ Añadir otro personaje...',
    'est_extra_cast_remove'         => __('est_extra_cast_remove') ?? 'Quitar personaje de esta toma',
    // Bloque A v1.2.9
    'est_btn_preview_seq'           => __('est_btn_preview_seq') ?? 'Previa',
    'est_btn_stop_seq'              => __('est_btn_stop_seq') ?? 'Detener',
    'est_seq_warn_no_videos'        => __('est_seq_warn_no_videos') ?? 'No hay tomas con vídeo renderizado para previsualizar en secuencia.',
    'est_seq_status_playing'        => __('est_seq_status_playing') ?? 'Previsualizando secuencia: Toma #{shot} ({cur}/{total})...',
    'est_seq_status_done'           => __('est_seq_status_done') ?? 'Previsualización de secuencia completada ({total} tomas).',
    'est_seq_status_stopped'        => __('est_seq_status_stopped') ?? 'Previsualización de secuencia detenida.',
    'est_confirm_dirty_title'       => __('est_confirm_dirty_title') ?? 'Tienes cambios sin guardar',
    'est_confirm_dirty_txt'         => __('est_confirm_dirty_txt') ?? 'Hay modificaciones sin guardar en la escena actual que se perderán. ¿Continuar igualmente?',
    'est_btn_confirm_discard'       => __('est_btn_confirm_discard') ?? 'Sí, descartar cambios',
    'est_extra_cast_swap_title'     => __('est_extra_cast_swap_title') ?? 'Convertir en hablante principal (intercambiar voz)',
    'est_msg_speaker_swapped'       => __('est_msg_speaker_swapped') ?? 'Hablante principal cambiado a {name} (referencias y LoRAs conservados).',
    'est_auto_scene_prefix'         => __('est_auto_scene_prefix') ?? 'Escena',
    // Bloque C v1.2.9
    'est_msg_json_exported'         => __('est_msg_json_exported') ?? 'Escena exportada como {file}.',
    'est_msg_json_imported'         => __('est_msg_json_imported') ?? 'Escena importada ({num} tomas) lista para editar o guardar.',
    'est_msg_json_cast_fallback'    => __('est_msg_json_cast_fallback') ?? ' ({count} asignación(es) de Cast no existían en este equipo y se reasignaron).',
    'est_err_json_invalid'          => __('est_err_json_invalid') ?? 'El archivo no es una escena válida de Garty\'s Architect.',
    'est_msg_script_copied'         => __('est_msg_script_copied') ?? 'Guion copiado al portapapeles en texto limpio.',
    'est_msg_script_downloaded'     => __('est_msg_script_downloaded') ?? 'Guion descargado como {file}.',
    'est_txt_synopsis'              => __('est_txt_synopsis') ?? 'Sinopsis',
    'est_txt_shot_label'            => __('est_txt_shot_label') ?? 'TOMA #{num}',
    'est_txt_emotion_label'         => __('est_txt_emotion_label') ?? 'Emoción',
    'est_txt_with_cast'             => __('est_txt_with_cast') ?? 'Con',
    'est_txt_direction_label'       => __('est_txt_direction_label') ?? 'Dirección',
    'est_txt_dialogue_label'        => __('est_txt_dialogue_label') ?? 'Diálogo'
	
];
?>
<!-- MODAL ESTUDIO DE PERSONAJE Y ESCENAS (FASE 3 COMPLETA) -->
<div class="modal fade" id="modalEstudio" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 1340px;">
        <div class="modal-content bg-dark text-light border border-secondary shadow-lg">
            <div class="modal-header border-secondary py-2 gap-2 flex-wrap">
                <h5 class="modal-title d-flex align-items-center gap-2 fs-6 fw-bold me-auto">
                    <i class="bi bi-camera-reels-fill text-warning"></i>
                    <span><?= $_estTxt('est_modal_title', 'Estudio de Personaje') ?></span>
                    <span class="badge bg-warning text-dark" style="font-size: 0.7rem;"><?= $_estTxt('est_badge_phase3', 'Fase 3') ?></span>
                </h5>

                <!-- Barra rápida de Escenas (BD) -->
                <div class="d-flex align-items-center gap-1 flex-wrap">
                    <select id="estSelectEscena" class="form-select form-select-sm bg-black text-light border-secondary" style="width: 195px;" onchange="EstudioMVP.onSelectEscena()"></select>
                    <input type="text" id="estTituloEscena" class="form-control form-control-sm bg-black text-light border-secondary" style="width: 185px;" placeholder="<?= $_estTxt('est_scene_title_ph', 'Título de la escena...') ?>" oninput="EstudioMVP.marcarCambios()">
                    <button type="button" id="estBtnGuardarEscena" class="btn btn-sm btn-outline-success text-nowrap" onclick="EstudioMVP.guardarEscena(false)">
                        <i class="bi bi-floppy-fill"></i> <?= $_estTxt('est_btn_save_scene', 'Guardar') ?>
                    </button>
                    <button type="button" id="estBtnDuplicarEscena" class="btn btn-sm btn-outline-secondary" onclick="EstudioMVP.duplicarEscena()" title="<?= $_estTxt('est_btn_dup_scene_title', 'Duplicar escena como nueva plantilla') ?>">
                        <i class="bi bi-copy"></i>
                    </button>
                    <button type="button" id="estBtnBorrarEscena" class="btn btn-sm btn-outline-danger d-none" onclick="EstudioMVP.borrarEscena()" title="<?= $_estTxt('est_btn_del_scene_title', 'Eliminar escena guardada') ?>">
                        <i class="bi bi-trash"></i>
                    </button>
					<button type="button" id="estBtnExportJson" class="btn btn-sm btn-outline-secondary" onclick="EstudioMVP.exportarEscenaJson()" title="<?= $_estTxt('est_btn_export_json_title', 'Exportar escena como archivo .JSON') ?>">
                        <i class="bi bi-filetype-json"></i>
                    </button>
                    <button type="button" id="estBtnImportJson" class="btn btn-sm btn-outline-secondary" onclick="EstudioMVP.abrirImportarJson()" title="<?= $_estTxt('est_btn_import_json_title', 'Importar escena desde un archivo .JSON') ?>">
                        <i class="bi bi-upload"></i>
                    </button>
                    <input type="file" id="estImportJsonInput" accept=".json,application/json" class="d-none" onchange="EstudioMVP.importarEscenaJson(this)">
                    <button type="button" id="estBtnCopyScript" class="btn btn-sm btn-outline-secondary" onclick="EstudioMVP.copiarGuionTexto()" title="<?= $_estTxt('est_btn_copy_script_title', 'Copiar guion completo en texto limpio') ?>">
                        <i class="bi bi-file-earmark-text"></i>
                    </button>
                    <button type="button" id="estBtnToggleGuion" class="btn btn-sm btn-outline-info text-nowrap" aria-expanded="false" onclick="EstudioMVP.togglePanelGuion()">
                        <i class="bi bi-stars"></i> <?= $_estTxt('est_btn_script_ai', 'Guionista IA') ?>
                    </button>
                    <button type="button" class="btn-close btn-close-white ms-1" data-bs-dismiss="modal" aria-label="<?= $_estTxt('est_btn_close', 'Cerrar') ?>"></button>
                </div>
            </div>

            <div class="modal-body p-3 d-flex flex-column gap-2">

                <!-- PANEL PLEGABLE: GUIONISTA IA (OLLAMA) -->
                <div id="estPanelGuion" class="p-2 rounded border border-info bg-black bg-opacity-50 d-none">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-info"><i class="bi bi-stars"></i> <?= $_estTxt('est_script_panel_title', 'Guionista de Escenas (Ollama)') ?></span>
                        <button type="button" class="btn-close btn-close-white btn-sm" style="font-size:0.65rem;" onclick="EstudioMVP.togglePanelGuion(false)"></button>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-lg-6">
                            <textarea id="estIdeaEscena" rows="2" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_script_idea_ph', 'Describe tu escena en 1 o 2 frases...') ?>"></textarea>
                        </div>
                        <div class="col-md-5 col-lg-3">
                            <label class="form-label small text-secondary mb-1"><?= $_estTxt('est_script_lbl_llm', 'Modelo LLM') ?></label>
                            <select id="estSelectLlm" class="form-select form-select-sm bg-dark text-light border-secondary"></select>
                        </div>
                        <div class="col-md-3 col-lg-1">
                            <label class="form-label small text-secondary mb-1"><?= $_estTxt('est_script_lbl_shots', 'Tomas') ?></label>
                            <input type="number" id="estNumTomasGuion" class="form-control form-control-sm bg-dark text-light border-secondary" value="3" min="1">
                        </div>
                        <div class="col-md-4 col-lg-2">
                            <button type="button" id="estBtnGenerarGuion" class="btn btn-sm btn-info text-dark fw-bold w-100" onclick="EstudioMVP.generarGuionOllama()">
                                <i class="bi bi-magic"></i> <?= $_estTxt('est_btn_gen_script', 'Generar Guion') ?>
                            </button>
                        </div>
                    </div>
                   <div class="mt-2 d-flex align-items-center flex-wrap gap-2">
                        <span class="small text-secondary"><?= $_estTxt('est_script_lbl_cast', 'Personajes en escena:') ?></span>
                        <div id="estGuionCastChecks" class="d-flex flex-wrap gap-2"></div>
                        <div class="form-check form-switch ms-auto mb-0 small" title="<?= $_estTxt('est_guion_multi_actor_title', 'Permite que Ollama combine planos individuales y planos con 2 o más personajes juntos en la misma toma (desmárcalo para plano-contraplano estricto)') ?>">
                            <input class="form-check-input" type="checkbox" id="estGuionMultiActor" checked>
                            <label class="form-check-label text-secondary" for="estGuionMultiActor">
                                <i class="bi bi-people-fill text-info"></i> <?= $_estTxt('est_guion_multi_actor_lbl', 'Permitir planos compartidos (multi-actor)') ?>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- ESPACIO DE TRABAJO PRINCIPAL -->
                <div class="row g-3">
                    <!-- COLUMNA IZQUIERDA: MOTOR + PARÁMETROS LIBRES + EDITOR DE LA TOMA ACTIVA -->
                    <div class="col-lg-5 d-flex flex-column gap-2">

                        <!-- Motor y Flujo de la Escena -->
                        <div class="p-2 rounded border border-secondary bg-black bg-opacity-25">
                            <div class="d-flex justify-content-between align-items-center mb-1 gap-1 flex-wrap">
                                <label class="form-label small fw-bold text-warning mb-0"><i class="bi bi-cpu"></i> <?= $_estTxt('est_sec_engine', 'Motor y Flujo') ?></label>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="form-check form-switch mb-0" title="<?= $_estTxt('est_chk_show_all_models_title', 'Muestra todos los modelos activos de la BD (vídeo, imagen y otros)') ?>">
                                        <input class="form-check-input" type="checkbox" id="estShowAllModels" onchange="EstudioMVP.onToggleShowAllModels()">
                                        <label class="form-check-label text-secondary" for="estShowAllModels" style="font-size:0.72rem;"><?= $_estTxt('est_chk_show_all_models', 'Todos') ?></label>
                                    </div>
                                    <button type="button" id="estBtnAdvParams" class="btn btn-sm btn-outline-secondary py-0 px-2" aria-expanded="false" onclick="EstudioMVP.togglePanelAvanzado()">
                                        <i class="bi bi-sliders"></i> <?= $_estTxt('est_btn_adv_params', 'Parámetros avanzados') ?>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="EstudioMVP.cargarDatos(true)" title="<?= $_estTxt('est_btn_reload_title', 'Recargar Cast y modelos') ?>">
                                        <i class="bi bi-arrow-clockwise"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="row g-2">
                                <div class="col-md-7">
                                    <select id="estSelectModelo" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="EstudioMVP.onSelectModelo()"></select>
                                </div>
                                <div class="col-md-5">
                                    <select id="estSelectRatio" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="EstudioMVP.onSelectRatio()">
                                        <option value="768x512"><?= $_estTxt('est_ratio_16_9', '16:9 / 3:2 (768×512)') ?></option>
                                        <option value="512x768"><?= $_estTxt('est_ratio_vertical', 'Vertical (512×768)') ?></option>
                                        <option value="832x480"><?= $_estTxt('est_ratio_wide', 'Panorámico (832×480)') ?></option>
                                        <option value="480x832"><?= $_estTxt('est_ratio_mobile', 'Móvil 9:16 (480×832)') ?></option>
                                        <option value="640x640"><?= $_estTxt('est_ratio_square', 'Cuadrado (640×640)') ?></option>
                                        <option value="custom"><?= $_estTxt('est_ratio_custom', 'Personalizada') ?></option>
                                    </select>
                                </div>
                            </div>

                            <!-- Acordeón de Parámetros Avanzados (100% libres y editables) -->
                            <div id="estPanelAvanzado" class="mt-2 pt-2 border-top border-secondary d-none">
                                <div class="row g-2">
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_width', 'Ancho') ?></label>
                                        <input type="number" id="estWidth" class="form-control form-control-sm bg-dark text-light border-secondary" value="768" oninput="EstudioMVP.onEditDimensiones()">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_height', 'Alto') ?></label>
                                        <input type="number" id="estHeight" class="form-control form-control-sm bg-dark text-light border-secondary" value="512" oninput="EstudioMVP.onEditDimensiones()">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_fps', 'FPS') ?></label>
                                        <input type="number" id="estFps" class="form-control form-control-sm bg-dark text-light border-secondary" value="24" oninput="EstudioMVP.marcarCambios()">
                                    </div>

                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_frames_opt', 'Frames (toma)') ?></label>
                                        <input type="number" id="estFramesCustom" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_frames_auto', 'Auto') ?>" oninput="EstudioMVP.onEditToma()">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_steps', 'Steps') ?></label>
                                        <input type="number" id="estSteps" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_model_default', 'Defecto BD') ?>" oninput="EstudioMVP.marcarCambios()">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_cfg', 'CFG') ?></label>
                                        <input type="number" step="0.1" id="estCfg" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_model_default', 'Defecto BD') ?>" oninput="EstudioMVP.marcarCambios()">
                                    </div>

                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_seed', 'Seed (toma)') ?></label>
                                        <input type="number" id="estSeed" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_seed_rand', '-1 (aleatoria)') ?>" oninput="EstudioMVP.onEditToma()">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_sampler', 'Sampler') ?></label>
                                        <input type="text" id="estSampler" list="estSamplersList" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_model_default', 'Defecto BD') ?>" oninput="EstudioMVP.marcarCambios()">
                                    </div>
                                    <div class="col-4">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_scheduler', 'Scheduler') ?></label>
                                        <input type="text" id="estScheduler" list="estSchedulersList" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_model_default', 'Defecto BD') ?>" oninput="EstudioMVP.marcarCambios()">
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_lbl_neg_prompt', 'Prompt negativo') ?></label>
                                        <textarea id="estNegPrompt" rows="2" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_neg_prompt', 'Opcional: deja vacío para usar el de BD del modelo...') ?>" oninput="EstudioMVP.marcarCambios()"></textarea>
                                    </div>
                                </div>
                                <div class="form-text text-secondary mt-1" style="font-size:0.68rem;">
                                    <i class="bi bi-info-circle"></i> <?= $_estTxt('est_lbl_adv_shot_note', 'Frames y Seed aplican a la toma activa; el resto a toda la escena.') ?>
                                </div>
                                <datalist id="estSamplersList">
                                    <option value="euler"></option>
                                    <option value="euler_ancestral"></option>
                                    <option value="res_multistep"></option>
                                    <option value="dpmpp_2m"></option>
                                    <option value="dpmpp_2m_sde"></option>
                                    <option value="uni_pc"></option>
                                    <option value="lcm"></option>
                                </datalist>
                                <datalist id="estSchedulersList">
                                    <option value="simple"></option>
                                    <option value="normal"></option>
                                    <option value="karras"></option>
                                    <option value="beta"></option>
                                    <option value="sgm_uniform"></option>
                                    <option value="ddim_uniform"></option>
                                </datalist>
                            </div>

                            <div class="btn-group btn-group-sm w-100 mt-2" role="group">
                                <input type="radio" class="btn-check" name="estModo" id="estModoNativo" value="nativo" checked onchange="EstudioMVP.onChangeModo()">
                                <label class="btn btn-outline-warning" for="estModoNativo"><i class="bi bi-lightning-charge-fill"></i> <?= $_estTxt('est_mode_native_free', 'Audio Nativo (1 paso)') ?></label>

                                <input type="radio" class="btn-check" name="estModo" id="estModoVozPrimero" value="voz_primero" onchange="EstudioMVP.onChangeModo()">
                                <label class="btn btn-outline-info" for="estModoVozPrimero"><i class="bi bi-mic-fill"></i> <?= $_estTxt('est_mode_voice_first', 'Voz primero + Vídeo') ?></label>
                            </div>

                            <div id="estWrapOpcionesVoz" class="mt-2 d-none">
                                <div class="row g-2">
                                    <div class="col-6">
                                        <select id="estTtsEngine" class="form-select form-select-sm bg-dark text-light border-secondary" title="<?= $_estTxt('est_tts_engine_title', 'Motor TTS') ?>" onchange="EstudioMVP.marcarCambios()">
                                            <option value="minimax">MiniMax TTS</option>
                                            <option value="indextts">IndexTTS</option>
                                            <option value="f5">F5-TTS</option>
                                            <option value="omnivoice">OmniVoice</option>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <select id="estIdioma" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="EstudioMVP.marcarCambios()">
                                            <option value="Spanish" selected><?= $_estTxt('est_lang_es', 'Español') ?></option>
                                            <option value="English"><?= $_estTxt('est_lang_en', 'Inglés') ?></option>
                                            <option value="French"><?= $_estTxt('est_lang_fr', 'Francés') ?></option>
                                            <option value="Italian"><?= $_estTxt('est_lang_it', 'Italiano') ?></option>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-check form-switch mt-2 mb-0" id="estWrapWav2Lip">
                                    <input class="form-check-input" type="checkbox" id="estCheckWav2Lip" checked onchange="EstudioMVP.marcarCambios()">
                                    <label class="form-check-label small text-secondary" for="estCheckWav2Lip"><?= $_estTxt('est_lbl_wav2lip', 'Aplicar sincronización labial Wav2Lip sobre el vídeo') ?></label>
                                </div>
                            </div>
                        </div>

                        <!-- Editor de la Toma Activa -->
                        <div class="p-2 rounded border border-secondary bg-black bg-opacity-25 d-flex flex-column gap-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <span id="estLblActiveShot" class="badge bg-info text-dark"></span>
                                <div class="d-flex align-items-center gap-2">
                                    <select id="estEmocion" class="form-select form-select-sm bg-dark text-light border-secondary py-0" title="<?= $_estTxt('est_lbl_emotion', 'Emoción') ?>" onchange="EstudioMVP.onEditToma()">
                                        <option value="calm" selected><?= $_estTxt('est_emo_calm', 'Natural / Calma') ?></option>
                                        <option value="happy"><?= $_estTxt('est_emo_happy', 'Alegre') ?></option>
                                        <option value="sad"><?= $_estTxt('est_emo_sad', 'Triste') ?></option>
                                        <option value="angry"><?= $_estTxt('est_emo_angry', 'Enfadado') ?></option>
                                        <option value="surprised"><?= $_estTxt('est_emo_surprised', 'Sorprendido') ?></option>
                                    </select>
                                    <div id="estWrapDuracionNativa">
                                        <select id="estDuracionNativa" class="form-select form-select-sm bg-dark text-light border-secondary py-0" title="<?= $_estTxt('est_lbl_est_duration', 'Duración estimada:') ?>" onchange="EstudioMVP.onEditToma()">
                                            <option value="auto" selected><?= $_estTxt('est_dur_auto', 'Automática según diálogo') ?></option>
                                            <option value="56"><?= $_estTxt('est_dur_short', 'Corta (~2.3 s · 56f)') ?></option>
                                            <option value="90"><?= $_estTxt('est_dur_medium', 'Media (~3.8 s · 90f)') ?></option>
                                            <option value="124"><?= $_estTxt('est_dur_long', 'Larga (~5.2 s · 124f)') ?></option>
                                            <option value="158"><?= $_estTxt('est_dur_max', 'Máxima (~6.5 s · 158f)') ?></option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Personaje de esta toma -->
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <img id="estAvatarPreview" src="" alt="" class="rounded border border-secondary d-none" style="width:40px;height:40px;object-fit:cover;">
                                    <select id="estSelectCast" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="EstudioMVP.onSelectCast()"></select>
                                </div>
                                <div id="estCastBadges" class="d-flex flex-wrap gap-1 mt-1"></div>

                                <!-- Personajes extra en esta misma toma -->
                                <div id="estExtraCastWrap" class="mt-2 pt-2 border-top border-secondary border-opacity-50 d-none">
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        <span class="text-secondary text-nowrap" style="font-size:0.72rem;" title="<?= $_estTxt('est_extra_cast_voice_hint', 'El personaje principal aporta la voz si hay diálogo.') ?>">
                                            <i class="bi bi-people-fill text-info"></i> <?= $_estTxt('est_extra_cast_lbl', 'En escena también:') ?>
                                        </span>
                                        <select id="estSelectCastExtra" class="form-select form-select-sm bg-dark text-light border-secondary py-0 flex-grow-1" style="min-width:140px; font-size:0.76rem;"></select>
                                        <button type="button" id="estBtnAddCastExtra" class="btn btn-sm btn-outline-info py-0 px-2 text-nowrap" style="font-size:0.74rem;" onclick="EstudioMVP.agregarCastExtra()">
                                            <i class="bi bi-person-plus-fill"></i> <?= $_estTxt('est_extra_cast_btn_add', 'Añadir') ?>
                                        </button>
                                    </div>
                                    <div id="estExtraCastChips" class="d-flex flex-wrap gap-1 mt-1"></div>
                                </div>
                            </div>

                            <!-- Diálogo y Dirección -->
                            <div>
                                <label class="form-label small fw-bold text-light mb-1"><i class="bi bi-chat-quote-fill text-info"></i> <?= $_estTxt('est_sec_dialogue', 'Diálogo del personaje') ?></label>
                                <textarea id="estDialogo" rows="2" class="form-control form-control-sm bg-dark text-light border-secondary mb-2" placeholder="<?= $_estTxt('est_ph_dialogue', 'Escribe exactamente lo que dice el personaje...') ?>" oninput="EstudioMVP.onEditToma()"></textarea>

                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small fw-bold text-light mb-0"><i class="bi bi-film text-warning"></i> <?= $_estTxt('est_sec_action', 'Dirección de escena / plano / gesto') ?></label>
                                    <button type="button" id="estBtnTraducirAccion" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size:0.7rem;" onclick="EstudioMVP.traducirDireccionOllama()" title="<?= $_estTxt('est_btn_translate_action_title', 'Traducir la dirección de escena al inglés con Ollama') ?>">
                                        <i class="bi bi-translate"></i> <?= $_estTxt('est_btn_translate_action', 'Traducir EN') ?>
                                    </button>
                                </div>
								<textarea id="estAccion" rows="2" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_ph_action', 'Ej: Plano medio en una cafetería luminosa...') ?>" oninput="EstudioMVP.onEditToma()"></textarea>
                                <div class="form-text text-secondary" style="font-size: 0.7rem;"><?= $_estTxt('est_help_trigger', 'Se antepone automáticamente la descripción base del personaje de Cast.') ?></div>

                                <!-- Refuerzo de habla explícito y opcional -->
                                <div class="form-check mt-1 mb-0" id="estWrapLipSyncCue">
                                    <input class="form-check-input" type="checkbox" id="estCheckLipSyncCue" onchange="EstudioMVP.marcarCambios()">
                                    <label class="form-check-label text-secondary" style="font-size:0.74rem;" for="estCheckLipSyncCue" title="<?= $_estTxt('est_chk_lipsync_cue_title', 'Opcional: añade una indicación visual en inglés para reducir el modo voz en off') ?>">
                                        <?= $_estTxt('est_chk_lipsync_cue', 'Añadir refuerzo de habla al prompt (si hay diálogo)') ?>
                                    </label>
                                </div>
                            </div>

                            <!-- Recorte inicio/fin por toma (Fase 3C) -->
                            <div class="row g-2 pt-1 border-top border-secondary" title="<?= $_estTxt('est_trim_title', 'Segundos a recortar de esta toma en el montaje final') ?>">
                                <div class="col-6">
                                    <label class="form-label text-secondary mb-0" style="font-size:0.7rem;"><i class="bi bi-scissors"></i> <?= $_estTxt('est_trim_lbl_start', 'Recorte inicio (s)') ?></label>
                                    <input type="number" step="0.1" min="0" id="estTrimStart" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="0.0" oninput="EstudioMVP.onEditToma()">
                                </div>
                                <div class="col-6">
                                    <label class="form-label text-secondary mb-0" style="font-size:0.7rem;"><i class="bi bi-scissors"></i> <?= $_estTxt('est_trim_lbl_end', 'Recorte fin (s)') ?></label>
                                    <input type="number" step="0.1" min="0" id="estTrimEnd" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="0.0" oninput="EstudioMVP.onEditToma()">
                                </div>
                            </div>

                            <!-- Refs, LoRAs, Frame 0 y Storyboard/Animatic -->
                            <div class="d-flex flex-wrap gap-2 align-items-center small pt-1 border-top border-secondary">
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" id="estUsarRefs" checked onchange="EstudioMVP.onEditToma()">
                                    <label class="form-check-label" for="estUsarRefs"><?= $_estTxt('est_chk_refs', 'Usar fotos de referencia') ?> <span id="estRefsCountBadge" class="badge bg-primary ms-1 d-none" style="font-size:0.65rem;"></span></label>
                                </div>
                                <div class="form-check mb-0">
                                    <input class="form-check-input" type="checkbox" id="estUsarLoras" checked onchange="EstudioMVP.onEditToma()">
                                    <label class="form-check-label" for="estUsarLoras"><?= $_estTxt('est_chk_loras', 'Usar LoRAs / RefMods') ?> <span id="estLorasCountBadge" class="badge bg-warning text-dark ms-1 d-none" style="font-size:0.65rem;"></span></label>
                                </div>
                                <div class="ms-auto d-flex align-items-center gap-1 flex-wrap">
                                    <button type="button" id="estBtnToggleStoryboard" class="btn btn-sm btn-outline-info py-0 px-2" aria-expanded="false" onclick="EstudioMVP.togglePanelStoryboard()" title="<?= $_estTxt('est_btn_storyboard_title', 'Generar Frame 0 con un modelo de imagen o crear un vídeo Animatic desde Frame 0') ?>">
                                        <i class="bi bi-easel2"></i> <?= $_estTxt('est_btn_storyboard', 'Storyboard / Animatic') ?>
                                    </button>
                                    <label class="btn btn-sm btn-outline-secondary py-0 px-2 mb-0" for="estStartFrameInput" title="<?= $_estTxt('est_btn_frame0_title', 'Opcional: fotograma inicial fijo (I2V)') ?>">
                                        <i class="bi bi-image"></i> <?= $_estTxt('est_btn_frame0', 'Frame 0') ?>
                                    </label>
                                    <input type="file" id="estStartFrameInput" accept="image/*" class="d-none" onchange="EstudioMVP.onUploadStartFrame(this)">
                                    <button type="button" id="estBtnClearFrame" class="btn btn-sm btn-outline-danger py-0 px-1 d-none" onclick="EstudioMVP.clearStartFrame()" title="<?= $_estTxt('est_btn_clear_frame0', 'Quitar Frame 0') ?>">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- Selector granular de fotos de referencia de Cast para esta toma -->
                            <div id="estRefsPickerWrap" class="p-2 rounded border border-secondary bg-dark bg-opacity-75 d-none">
                                <div class="d-flex justify-content-between align-items-center mb-1 gap-1 flex-wrap">
                                    <span class="text-secondary" style="font-size:0.72rem;"><?= $_estTxt('est_refs_picker_hint', 'Elige qué fotos enviar en esta toma:') ?></span>
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-info py-0 px-2" style="font-size:0.68rem;" onclick="EstudioMVP.setModoRefsToma('first')"><?= $_estTxt('est_refs_btn_first', 'Solo 1ª') ?></button>
                                        <button type="button" id="estBtnRefsFirstEach" class="btn btn-outline-warning py-0 px-2 d-none" style="font-size:0.68rem;" onclick="EstudioMVP.setModoRefsToma('first_each')" title="<?= $_estTxt('est_refs_btn_first_each_title', 'Seleccionar solo la 1ª foto de cada personaje en la toma') ?>"><?= $_estTxt('est_refs_btn_first_each', '1ª de c/u') ?></button>
                                        <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size:0.68rem;" onclick="EstudioMVP.setModoRefsToma('all')"><?= $_estTxt('est_refs_btn_all', 'Todas') ?></button>
                                        <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size:0.68rem;" onclick="EstudioMVP.setModoRefsToma('none')"><?= $_estTxt('est_refs_btn_none', 'Ninguna') ?></button>
                                    </div>
                                </div>
                                <div id="estRefsPickerGrid" class="d-flex flex-wrap gap-1"></div>
                            </div>
							
							<!-- Selector granular de LoRAs / RefMods de Cast para esta toma -->
                            <div id="estLorasPickerWrap" class="p-2 rounded border border-secondary bg-dark bg-opacity-75 d-none">
                                <div class="d-flex justify-content-between align-items-center mb-1 gap-1 flex-wrap">
                                    <span class="text-secondary" style="font-size:0.72rem;"><?= $_estTxt('est_loras_picker_hint', 'Activa o ajusta el peso de cada LoRA / RefMod en esta toma:') ?></span>
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-warning py-0 px-2" style="font-size:0.68rem;" onclick="EstudioMVP.setModoLorasToma('all')"><?= $_estTxt('est_loras_btn_all', 'Todos') ?></button>
                                        <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size:0.68rem;" onclick="EstudioMVP.setModoLorasToma('none')"><?= $_estTxt('est_loras_btn_none', 'Ninguno') ?></button>
                                    </div>
                                </div>
                                <div id="estLorasPickerList" class="d-flex flex-column gap-1"></div>
                            </div>

                            <div id="estStartFrameInfo" class="small text-info d-none"></div>

                            <!-- PANEL PLEGABLE: STORYBOARD (IMAGEN IA -> FRAME 0) + ANIMATIC (FRAME 0 -> MP4) -->
                            <div id="estPanelStoryboard" class="p-2 rounded border border-info bg-black bg-opacity-50 d-none d-flex flex-column gap-2">
                                <div>
                                    <div class="small fw-bold text-info mb-1"><i class="bi bi-palette"></i> <?= $_estTxt('est_sb_title_img', 'Generar Frame 0 (Imagen IA)') ?></div>
                                    <div class="d-flex gap-1">
                                        <select id="estSelectModeloImg" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="EstudioMVP.marcarCambios()"></select>
                                        <button type="button" id="estBtnGenFrame0" class="btn btn-sm btn-info text-dark fw-bold text-nowrap" onclick="EstudioMVP.generarFrame0Imagen()">
                                            <i class="bi bi-image"></i> <?= $_estTxt('est_sb_btn_gen_f0', 'Generar Frame 0') ?>
                                        </button>
                                    </div>
                                </div>

                                <div class="pt-2 border-top border-secondary">
                                    <div class="small fw-bold text-warning mb-1"><i class="bi bi-film"></i> <?= $_estTxt('est_sb_title_animatic', 'Animatic (Frame 0 → Vídeo MP4)') ?></div>
                                    <div class="row g-1 align-items-end">
                                        <div class="col-5">
                                            <label class="form-label text-secondary mb-0" style="font-size:0.7rem;"><?= $_estTxt('est_sb_lbl_motion', 'Movimiento') ?></label>
                                            <select id="estAnimaticMotion" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="EstudioMVP.marcarCambios()">
                                                <option value="zoom_in" selected><?= $_estTxt('est_motion_zoom_in', 'Zoom acercar') ?></option>
                                                <option value="zoom_out"><?= $_estTxt('est_motion_zoom_out', 'Zoom alejar') ?></option>
                                                <option value="pan_right"><?= $_estTxt('est_motion_pan_right', 'Paneo derecha') ?></option>
                                                <option value="pan_left"><?= $_estTxt('est_motion_pan_left', 'Paneo izquierda') ?></option>
                                                <option value="static"><?= $_estTxt('est_motion_static', 'Estático') ?></option>
                                            </select>
                                        </div>
                                        <div class="col-3">
                                            <label class="form-label text-secondary mb-0" style="font-size:0.7rem;"><?= $_estTxt('est_sb_lbl_dur', 'Segundos') ?></label>
                                            <input type="number" step="0.5" min="0.5" id="estAnimaticDur" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= $_estTxt('est_sb_ph_dur_auto', 'Auto (voz / 3.5s)') ?>" oninput="EstudioMVP.marcarCambios()">
                                        </div>
                                        <div class="col-4">
                                            <button type="button" id="estBtnAnimatic" class="btn btn-sm btn-outline-warning fw-bold w-100 text-nowrap" onclick="EstudioMVP.crearAnimatic()">
                                                <i class="bi bi-play-btn"></i> <?= $_estTxt('est_sb_btn_animatic', 'Crear Animatic') ?>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Botonera de la toma activa -->
                        <div class="d-flex gap-2">
                            <button type="button" id="estBtnGenerarVoz" class="btn btn-info text-dark fw-bold flex-grow-1 d-none" onclick="EstudioMVP.generarSoloVoz()">
                                <i class="bi bi-mic-fill"></i> <?= $_estTxt('est_btn_gen_voice', '1. Generar Voz') ?>
                            </button>
                            <button type="button" id="estBtnLanzarVideo" class="btn btn-warning text-dark fw-bold flex-grow-1" onclick="EstudioMVP.lanzarTomaVideo()">
                                <i class="bi bi-play-circle-fill"></i> <?= $_estTxt('est_btn_shoot_active', 'Rodar Toma Activa') ?>
                            </button>
                        </div>
                    </div>

                    <!-- COLUMNA DERECHA: MONITOR DE TOMA Y MONTAJE -->
                    <div class="col-lg-7 d-flex flex-column gap-2">
                        <!-- Estado en vivo + botón Cancelar render -->
                        <div id="estStatusBox" class="alert alert-secondary py-2 px-3 mb-0 small d-flex align-items-center justify-content-between gap-2">
                            <span id="estStatusText" class="flex-grow-1"><i class="bi bi-info-circle"></i> <?= $_estTxt('est_status_init', 'Selecciona un personaje y escribe su diálogo.') ?></span>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <span id="estTimer" class="badge bg-dark text-warning d-none">00:00</span>
                                <button type="button" id="estBtnCancelarRender" class="btn btn-sm btn-danger py-0 px-2 fw-bold d-none" onclick="EstudioMVP.cancelarRender()" title="<?= $_estTxt('est_btn_cancel_render_title', 'Interrumpir el renderizado actual en ComfyUI') ?>">
                                    <i class="bi bi-stop-circle-fill"></i> <?= $_estTxt('est_btn_cancel_render', 'Cancelar') ?>
                                </button>
                            </div>
                        </div>

                        <!-- Caja de Voz Aprobada -->
                        <div id="estAudioBox" class="p-2 rounded border border-info bg-black bg-opacity-50 d-none">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small fw-bold text-info"><i class="bi bi-soundwave"></i> <?= $_estTxt('est_audio_ready_title', 'Voz lista para la toma') ?></span>
                                <span id="estAudioMeta" class="badge bg-info text-dark"></span>
                            </div>
                            <audio id="estAudioPlayer" controls class="w-100" style="height: 34px;"></audio>
                        </div>

                        <!-- Visor principal -->
                        <div class="flex-grow-1 rounded border border-secondary bg-black d-flex align-items-center justify-content-center position-relative overflow-hidden" style="min-height: 315px;">
                            <span id="estMasterBadge" class="badge bg-success position-absolute top-0 start-0 m-2 d-none" style="z-index: 3;">
                                <i class="bi bi-collection-play-fill"></i> <?= $_estTxt('est_badge_master_ready', 'Montaje final') ?>
                            </span>
                            <div id="estPlaceholder" class="text-center text-secondary p-4">
                                <i class="bi bi-camera-reels fs-1 d-block mb-2 opacity-50"></i>
                                <div class="small"><?= $_estTxt('est_placeholder_video', 'Aquí aparecerá la toma renderizada') ?></div>
                            </div>
                            <img id="estPreviewImg" src="" alt="" class="img-fluid d-none" style="max-height: 390px; object-fit: contain; opacity: 0.95;">
                            <video id="estVideoPlayer" controls playsinline loop class="w-100 d-none" style="max-height: 390px;"></video>
                            <div id="estLiveOverlay" class="position-absolute bottom-0 start-0 end-0 p-2 d-none" style="z-index: 4; background: linear-gradient(transparent, rgba(0,0,0,0.85));">
                                <div class="d-flex justify-content-between align-items-center small mb-1">
                                    <span class="badge bg-warning text-dark">
                                        <span class="spinner-grow spinner-grow-sm me-1"></span>
                                        <span id="estLiveLabel"><?= $_estTxt('est_live_revealing', 'Revelando en directo...') ?></span>
                                    </span>
                                    <span id="estLiveProgressText" class="badge bg-dark border border-warning text-warning">0%</span>
                                </div>
                                <div class="progress bg-dark border border-secondary" style="height: 5px;">
                                    <div id="estLiveProgressBar" class="progress-bar bg-warning" role="progressbar" style="width: 0%;"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Historial de versiones (Retakes) de la toma activa -->
                        <div id="estVersionsBar" class="d-flex align-items-center flex-wrap gap-1 d-none">
                            <span class="small text-secondary me-1"><?= $_estTxt('est_lbl_takes_hist', 'Versiones:') ?></span>
                            <div id="estVersionsBtns" class="d-flex flex-wrap gap-1"></div>
                        </div>

                        <!-- Acciones sobre el resultado -->
                        <div id="estResultActions" class="d-flex flex-wrap gap-2 d-none">
                            <a id="estBtnDescargar" href="#" download class="btn btn-sm btn-outline-light flex-grow-1">
                                <i class="bi bi-download"></i> <?= $_estTxt('est_btn_download', 'Descargar MP4') ?>
                            </a>
                            <a id="estBtnDescargarSrt" href="#" download class="btn btn-sm btn-outline-info d-none">
                                <i class="bi bi-badge-cc"></i> <?= $_estTxt('est_btn_download_srt', 'Descargar SRT') ?>
                            </a>
                            <button type="button" id="estBtnContFrame" class="btn btn-sm btn-outline-info flex-grow-1" onclick="EstudioMVP.extraerUltimoFrameSiguiente()" title="<?= $_estTxt('est_btn_cont_frame_title', 'Extrae el último fotograma y lo fija como Frame 0 de la siguiente toma') ?>">
                                <i class="bi bi-skip-end-btn-fill"></i> <?= $_estTxt('est_btn_cont_frame', 'Frame 0 → Siguiente') ?>
                            </button>
                            <button type="button" id="estBtnRetake" class="btn btn-sm btn-outline-warning flex-grow-1" onclick="EstudioMVP.lanzarTomaVideo()">
                                <i class="bi bi-arrow-repeat"></i> <?= $_estTxt('est_btn_retake', 'Repetir toma (Retake)') ?>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- TIMELINE INFERIOR DE TOMAS DE LA ESCENA -->
                <div class="p-2 rounded border border-secondary bg-black bg-opacity-50">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="small fw-bold text-light">
                            <i class="bi bi-film text-warning"></i> <?= $_estTxt('est_tl_title', 'Timeline de la Escena') ?>
                            <span id="estTlCounter" class="badge bg-secondary ms-1">1</span>
                        </span>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="form-check form-switch mb-0 small" title="<?= $_estTxt('est_chk_auto_f0_queue_title', 'Al rodar pendientes, extrae automáticamente el último fotograma como Frame 0 cuando la toma siguiente es del mismo personaje') ?>">
                                <input class="form-check-input" type="checkbox" id="estCheckAutoF0Queue" onchange="EstudioMVP.marcarCambios()">
                                <label class="form-check-label text-secondary" for="estCheckAutoF0Queue" style="font-size:0.75rem;"><?= $_estTxt('est_chk_auto_f0_queue', 'Auto F0 (mismo actor)') ?></label>
                            </div>
                            <div class="d-flex flex-wrap gap-1">
                                <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" onclick="EstudioMVP.agregarToma()">
                                    <i class="bi bi-plus-lg"></i> <?= $_estTxt('est_btn_add_shot', 'Añadir Toma') ?>
                                </button>
                                <button type="button" id="estBtnRodarCola" class="btn btn-sm btn-outline-warning py-0 px-2" onclick="EstudioMVP.toggleRodarCola()">
                                    <i class="bi bi-collection-play"></i> <?= $_estTxt('est_btn_shoot_all', 'Rodar Pendientes') ?>
                                </button>
								<button type="button" id="estBtnPreviewSeq" class="btn btn-sm btn-outline-light py-0 px-2" onclick="EstudioMVP.togglePreviewSecuencia()" title="<?= $_estTxt('est_btn_preview_seq_title', 'Reproducir en cadena todas las tomas ya rodadas (respetando recortes)') ?>">
                                    <i class="bi bi-play-btn"></i> <?= $_estTxt('est_btn_preview_seq', 'Previa') ?>
                                </button>
                                <button type="button" id="estBtnTogglePostpro" class="btn btn-sm btn-outline-info py-0 px-2" aria-expanded="false" onclick="EstudioMVP.togglePanelPostpro()" title="<?= $_estTxt('est_btn_postpro_title', 'Transiciones, música de fondo con ducking y subtítulos para el montaje final') ?>">
                                    <i class="bi bi-sliders2-vertical"></i> <?= $_estTxt('est_btn_postpro', 'Postpro') ?>
                                </button>
                                <button type="button" id="estBtnMontar" class="btn btn-sm btn-success py-0 px-2 fw-bold" onclick="EstudioMVP.montarEscena()">
                                    <i class="bi bi-scissors"></i> <?= $_estTxt('est_btn_assemble', 'Montar Escena (MP4)') ?>
                                </button>
                                <button type="button" id="estBtnVerMaster" class="btn btn-sm btn-outline-success py-0 px-2 d-none" onclick="EstudioMVP.verMontajeFinal()">
                                    <i class="bi bi-play-btn-fill"></i> <?= $_estTxt('est_btn_view_master', 'Ver Montaje Final') ?>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- PANEL PLEGABLE: POSTPRODUCCIÓN FFMPEG (FASE 3C) -->
                    <div id="estPanelPostpro" class="p-2 mb-2 rounded border border-info bg-dark bg-opacity-75 d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-info"><i class="bi bi-sliders2-vertical"></i> <?= $_estTxt('est_pp_title', 'Postproducción FFmpeg (Montaje Final)') ?></span>
                            <button type="button" class="btn-close btn-close-white btn-sm" style="font-size:0.65rem;" onclick="EstudioMVP.togglePanelPostpro(false)"></button>
                        </div>
                        <div class="row g-2 align-items-end">
                            <!-- Transición -->
                            <div class="col-md-3">
                                <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_pp_lbl_trans', 'Transición entre tomas') ?></label>
                                <select id="estPpTrans" class="form-select form-select-sm bg-black text-light border-secondary" onchange="EstudioMVP.marcarCambios()">
                                    <option value="none" selected><?= $_estTxt('est_pp_trans_none', 'Corte seco (sin transición)') ?></option>
                                    <option value="fade"><?= $_estTxt('est_pp_trans_fade', 'Fundido cruzado (Fade)') ?></option>
                                    <option value="fadeblack"><?= $_estTxt('est_pp_trans_fadeblack', 'Fundido a negro') ?></option>
                                    <option value="dissolve"><?= $_estTxt('est_pp_trans_dissolve', 'Disolver (Dissolve)') ?></option>
                                    <option value="wipeleft"><?= $_estTxt('est_pp_trans_wipeleft', 'Barrido izquierda') ?></option>
                                    <option value="wiperight"><?= $_estTxt('est_pp_trans_wiperight', 'Barrido derecha') ?></option>
                                    <option value="slideleft"><?= $_estTxt('est_pp_trans_slideleft', 'Deslizar izquierda') ?></option>
                                    <option value="smoothleft"><?= $_estTxt('est_pp_trans_smoothleft', 'Barrido suave') ?></option>
                                </select>
                            </div>
                            <div class="col-md-1">
                                <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_pp_lbl_trans_dur', 'Duración (s)') ?></label>
                                <input type="number" step="0.1" min="0.1" id="estPpTransDur" class="form-control form-control-sm bg-black text-light border-secondary" value="0.4" oninput="EstudioMVP.marcarCambios()">
                            </div>

                            <!-- Música / ambiente -->
                            <div class="col-md-4">
                                <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_pp_lbl_bgm', 'Música / ambiente (galería)') ?></label>
                                <div class="d-flex gap-1">
                                    <select id="estPpBgmSelect" class="form-select form-select-sm bg-black text-light border-secondary" onchange="EstudioMVP.onSelectBgm()">
                                        <option value=""><?= $_estTxt('est_pp_opt_no_bgm', '— Sin música de fondo —') ?></option>
                                    </select>
                                    <button type="button" id="estPpBtnPlayBgm" class="btn btn-sm btn-outline-warning py-0 px-2" onclick="EstudioMVP.togglePreviewBgm()" title="<?= $_estTxt('est_pp_btn_play_bgm_title', 'Preescuchar música seleccionada') ?>">
                                        <i class="bi bi-play-fill"></i>
                                    </button>
                                    <label class="btn btn-sm btn-outline-info text-nowrap mb-0" for="estPpBgmUpload">
                                        <i class="bi bi-upload"></i> <?= $_estTxt('est_pp_btn_upload_bgm', 'Subir audio') ?>
                                    </label>
                                    <input type="file" id="estPpBgmUpload" accept="audio/*" class="d-none" onchange="EstudioMVP.onUploadBgm(this)">
                                    <button type="button" id="estPpBtnClearBgm" class="btn btn-sm btn-outline-danger py-0 px-2 d-none" onclick="EstudioMVP.clearUploadBgm()" title="<?= $_estTxt('est_pp_btn_clear_bgm', 'Quitar audio local') ?>">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </div>
                                <audio id="estPpBgmPreviewAudio" class="d-none"></audio>
                                <div id="estPpBgmLocalInfo" class="text-info d-none mt-1" style="font-size:0.7rem;"></div>
                            </div>

                            <!-- Subtítulos -->
                            <div class="col-md-3">
                                <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_pp_lbl_subs', 'Subtítulos del guion') ?></label>
                                <select id="estPpSubsMode" class="form-select form-select-sm bg-black text-light border-secondary" onchange="EstudioMVP.marcarCambios()">
                                    <option value="none" selected><?= $_estTxt('est_pp_subs_none', 'Sin subtítulos') ?></option>
                                    <option value="srt"><?= $_estTxt('est_pp_subs_srt', 'Solo archivo .SRT aparte') ?></option>
                                    <option value="burn"><?= $_estTxt('est_pp_subs_burn', 'Incrustar en vídeo + .SRT') ?></option>
                                </select>
                            </div>
                            <div class="col-md-1">
                                <label class="form-label text-secondary mb-0" style="font-size:0.72rem;"><?= $_estTxt('est_pp_lbl_subs_size', 'Tamaño fuente') ?></label>
                                <input type="number" min="8" id="estPpSubsSize" class="form-control form-control-sm bg-black text-light border-secondary" value="20" oninput="EstudioMVP.marcarCambios()">
                            </div>

                            <!-- Volumen música + Ducking -->
                            <div class="col-md-5 d-flex align-items-center gap-2 pt-1">
                                <label class="form-label text-secondary mb-0 text-nowrap" style="font-size:0.72rem;" for="estPpBgmVol"><?= $_estTxt('est_pp_lbl_bgm_vol', 'Volumen música') ?>:</label>
                                <input type="range" min="0" max="1" step="0.02" id="estPpBgmVol" class="form-range flex-grow-1" value="0.22" oninput="EstudioMVP.onChangeBgmVol()">
                                <span id="estPpBgmVolVal" class="badge bg-black border border-secondary text-light" style="min-width:42px;">22%</span>
                            </div>
                            <div class="col-md-7 pt-1">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="estPpDucking" checked onchange="EstudioMVP.marcarCambios()">
                                    <label class="form-check-label small text-secondary" for="estPpDucking"><?= $_estTxt('est_pp_chk_ducking', 'Ducking (bajar música al hablar)') ?></label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="estTimelineStrip" class="d-flex gap-2 overflow-auto pb-1"></div>
                </div>

            </div>
        </div>
    </div>
</div>
<script>
window.ESTUDIO_I18N = <?= json_encode($_estJsDict, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>