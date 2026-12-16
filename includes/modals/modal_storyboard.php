<script>
window.StoryboardLang = {
    vid_sb_limit_prefix: <?= json_encode(__('vid_sb_limit_prefix') ?? 'Tope motor') ?>,
    vid_sb_scene_prefix: <?= json_encode(__('vid_sb_scene_prefix') ?? 'Escena') ?>,
    vid_sb_badge_short: <?= json_encode(__('vid_sb_badge_short') ?? 'esc.') ?>,
    vid_sb_stats_valid: <?= json_encode(__('vid_sb_stats_valid') ?? 'escenas válidas') ?>,
    vid_sb_empty_list: <?= json_encode(__('vid_sb_empty_list') ?? 'Pulsa <strong>Añadir Escena</strong> o usa el <strong>Guionista IA</strong> para empezar.') ?>,
    vid_sb_ph_title: <?= json_encode(__('vid_sb_ph_title') ?? 'Título corto...') ?>,
    vid_sb_frames_title: <?= json_encode(__('vid_sb_frames_title') ?? 'Fotogramas de esta escena (máx. recomendado {max}f)') ?>,
    vid_sb_btn_up: <?= json_encode(__('vid_sb_btn_up') ?? 'Subir') ?>,
    vid_sb_btn_down: <?= json_encode(__('vid_sb_btn_down') ?? 'Bajar') ?>,
    vid_sb_btn_del: <?= json_encode(__('vid_sb_btn_del') ?? 'Eliminar') ?>,
    vid_sb_ph_prompt: <?= json_encode(__('vid_sb_ph_prompt') ?? 'Describe la acción, cámara e iluminación de la escena {n}...') ?>,
    vid_sb_overcap_warn: <?= json_encode(__('vid_sb_overcap_warn') ?? 'Supera el tope seguro del motor ({max}f); se limitará a {max}f al renderizar.') ?>,
    vid_sb_err_empty_idea_tit: <?= json_encode(__('vid_sb_err_empty_idea_tit') ?? 'Idea vacía') ?>,
    vid_sb_err_empty_idea_txt: <?= json_encode(__('vid_sb_err_empty_idea_txt') ?? 'Escribe primero la idea general de la secuencia.') ?>,
    vid_sb_ai_loading: <?= json_encode(__('vid_sb_ai_loading') ?? 'Guionizando...') ?>,
    vid_sb_err_ai_empty: <?= json_encode(__('vid_sb_err_ai_empty') ?? 'Ollama no devolvió escenas utilizables.') ?>,
    vid_sb_err_ai_tit: <?= json_encode(__('vid_sb_err_ai_tit') ?? 'Error del Guionista IA') ?>,
    vid_sb_err_empty_sb_tit: <?= json_encode(__('vid_sb_err_empty_sb_tit') ?? 'Storyboard vacío') ?>,
    vid_sb_err_empty_sb_txt: <?= json_encode(__('vid_sb_err_empty_sb_txt') ?? 'Añade al menos una escena con prompt.') ?>,
    vid_sb_btn_stop_queue: <?= json_encode(__('vid_sb_btn_stop_queue') ?? 'Detener cola') ?>,
    vid_sb_stopping_queue: <?= json_encode(__('vid_sb_stopping_queue') ?? 'Deteniendo tras este tramo...') ?>,
    vid_sb_translating_scene: <?= json_encode(__('vid_sb_translating_scene') ?? 'Traduciendo escena {cur} de {tot}...') ?>
};
</script>
<div class="modal fade" id="modalStoryboard" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content bg-dark text-light border border-warning shadow-lg">
            <div class="modal-header border-secondary">
                <div>
                    <h5 class="modal-title text-warning fw-bold mb-0">
                        <i class="bi bi-film me-2"></i><?= __('vid_sb_modal_title') ?? 'Storyboard Multi-Tramo' ?>
                    </h5>
                    <small class="text-secondary">
                        <?= __('vid_sb_modal_sub') ?? 'Cada escena se encadena automáticamente con los últimos fotogramas de la anterior y se ensambla en un único MP4.' ?>
                    </small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <!-- GUIONISTA IA (OLLAMA) -->
                <div class="p-3 rounded border border-info bg-black bg-opacity-50 mb-3">
                    <label class="form-label small text-info fw-bold mb-1">
                        <i class="bi bi-stars me-1"></i><?= __('vid_sb_ai_lbl') ?? 'Guionista IA (Ollama) — Idea general de la secuencia' ?>
                    </label>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-7">
                            <textarea id="sbIdeaInput" class="form-control form-control-sm bg-dark text-light border-secondary" rows="2" placeholder="<?= __('vid_sb_ai_ph') ?? 'Ej.: Un astronauta camina por un desierto rojo al atardecer, encuentra una puerta iluminada y entra en ella...' ?>"></textarea>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label small text-secondary mb-1"><?= __('vid_sb_num_scenes') ?? 'Nº Escenas' ?></label>
                            <select id="sbNumScenes" class="form-select form-select-sm bg-dark text-light border-secondary">
                                <option value="2">2</option>
                                <option value="3" selected>3</option>
                                <option value="4">4</option>
                                <option value="5">5</option>
                                <option value="6">6</option>
                                <option value="8">8</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <button type="button" id="btnGenerarGuionSB" class="btn btn-sm btn-info text-dark fw-bold w-100" onclick="generarGuionStoryboardIA()">
                                <i class="bi bi-magic me-1"></i><?= __('vid_sb_btn_ai') ?? 'Guionizar con IA' ?>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- CONTROLES DE LISTA Y OPCIONES -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input border-success" type="checkbox" id="sbConcatFinalCheck" checked onchange="guardarEstadoStoryboard()">
                            <label class="form-check-label small text-light" for="sbConcatFinalCheck">
                                <?= __('vid_sb_concat_lbl') ?? 'Unir película final automáticamente (FFmpeg)' ?>
                            </label>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input border-info" type="checkbox" id="sbAutoTranslateCheck" onchange="guardarEstadoStoryboard()">
                            <label class="form-check-label small text-info" for="sbAutoTranslateCheck">
                                <i class="bi bi-translate me-1"></i><?= __('vid_sb_translate_lbl') ?? 'Traducir escenas al inglés antes de renderizar' ?>
                            </label>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="ajustarFramesStoryboardAlMotor()" title="<?= __('vid_sb_btn_fit_title') ?? 'Ajusta los frames de todas las escenas al límite actual del modelo' ?>">
                            <i class="bi bi-speedometer2 me-1"></i><span id="sbLimitLabel"><?= __('vid_sb_limit_prefix') ?? 'Tope motor' ?>: --f</span>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-warning fw-bold" onclick="agregarEscenaStoryboard()">
                            <i class="bi bi-plus-lg me-1"></i><?= __('vid_sb_btn_add') ?? 'Añadir Escena' ?>
                        </button>
                    </div>
                </div>

                <!-- TARJETAS DE ESCENAS -->
                <div id="storyboardScenesList" class="d-flex flex-column gap-2"></div>
            </div>

            <div class="modal-footer border-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-secondary">
                    <i class="bi bi-clock-history text-warning me-1"></i>
                    <span id="sbTotalStats">0 escenas · ~0.0s</span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="limpiarStoryboard()">
                        <i class="bi bi-trash3 me-1"></i><?= __('btn_limpiar') ?? 'Limpiar' ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-light" onclick="guardarYCerrarStoryboard(false)">
                        <i class="bi bi-check2 me-1"></i><?= __('vid_sb_btn_save') ?? 'Activar y Cerrar' ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-warning text-dark fw-bold" onclick="guardarYCerrarStoryboard(true)">
                        <i class="bi bi-lightning-fill me-1"></i><?= __('vid_sb_btn_render') ?? 'Renderizar Storyboard' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>