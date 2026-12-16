<div class="param-group shadow-sm border-info mb-3" id="advancedSettingsBlock" style="display: none; border-color: rgba(13, 202, 240, 0.4) !important; background: rgba(13, 202, 240, 0.05);">
    <div class="d-flex justify-content-between align-items-center py-1">
        <label class="small text-info fw-bold mb-0"><i class="bi bi-sliders me-1"></i> <?= __('tit_ajus_motor') ?></label>
        
        <div class="d-flex align-items-center gap-2">
            <!-- BOTÓN STATS -->
            <button type="button" class="btn btn-sm btn-outline-warning border-0 py-1 px-2 fw-bold" style="font-size: 0.75rem; background: rgba(255,193,7,0.1);" onclick="abrirMonitorSistema()" title="<?= __('btn_sys_stats') ?? 'Monitor de Rendimiento' ?>">
                <i class="bi bi-activity"></i> STATS
            </button>
             
            <!-- BOTÓN DE VRAM -->
            <button type="button" class="btn btn-sm btn-outline-info border-0 py-1 px-2 fw-bold" style="font-size: 0.75rem; background: rgba(13,202,240,0.1);" onclick="vaciarVramComfy(); setTimeout(actualizarDatosMonitor, 1000);" title="<?= __('btn_free_vram') ?? 'Forzar vaciado de VRAM' ?>">
                <i class="bi bi-memory"></i> VRAM
            </button>
            
            <div class="form-check form-switch m-0 ms-1 d-flex align-items-center">
                <input class="form-check-input pref-track shadow-none m-0" style="cursor: pointer;" type="checkbox" id="engineToggle" onchange="document.getElementById('engineUI').classList.toggle('d-none', !this.checked)">
            </div>
        </div>
    </div>
    
    <div id="engineUI" class="d-none mt-3 pt-3 border-top border-info" style="border-color: rgba(13, 202, 240, 0.2) !important;">
        <div class="row g-2">
            <div class="col-md-2 mb-2">
                <label class="small text-secondary fw-bold mb-1">STEPS</label>
                <input type="number" class="form-control form-control-sm bg-dark text-light border-secondary pref-track" id="stepsInput" value="30" min="1" max="150">
            </div>
           
            <div class="col-md-3 mb-2">
                <div class="row g-1">
                    <div class="col-6">
                        <label class="small text-secondary fw-bold mb-1" id="cfgLabel">CFG</label>
                        <input type="number" class="form-control form-control-sm bg-dark text-light border-secondary pref-track" id="cfgInput" value="5.0" min="0.1" max="99.9" step="0.1" title="CFG Scale (SD / SDXL / Cascade)">
                    </div>
                    <div class="col-6">
                        <label class="small text-info fw-bold mb-1" title="Flux Guidance">GUIDANCE</label>
                        <input type="number" class="form-control form-control-sm bg-dark text-info border-info pref-track" id="fluxGuidanceInput" value="3.5" min="0.1" max="50.0" step="0.1">
                    </div>
                </div>
            </div>
            
            <div class="col-md-3 mb-2" id="manualResBoxesBlock">
                <label class="small text-secondary fw-bold mb-1"><?= __('tit_proporcion') ?> (W x H)</label>
                <div class="input-group input-group-sm shadow-sm">
                    <input type="number" class="form-control bg-dark text-light border-secondary text-center px-1" id="imgWidth" min="256" step="1" title="<?= __('tit_ancho') ?? 'Ancho' ?>" oninput="if(typeof desmarcarProp==='function') desmarcarProp()">
                    <span class="input-group-text bg-dark border-secondary text-secondary px-1 border-start-0 border-end-0">x</span>
                    <input type="number" class="form-control bg-dark text-light border-secondary text-center px-1" id="imgHeight" min="256" step="1" title="<?= __('tit_alto') ?? 'Alto' ?>" oninput="if(typeof desmarcarProp==='function') desmarcarProp()">
                </div>
            </div>

            <div class="col-md-2 mb-2" id="formatoImagenBlock">
                <label class="small text-secondary fw-bold mb-1"><?= __('tit_formato') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-secondary pref-track" id="imageFormatInput">
                    <option value="png" selected>PNG</option>
                    <option value="webp">WEBP</option>
                    <option value="jpg">JPG</option>
                </select>
            </div>

            <div class="col-md-2 mb-2">
                <label class="small text-secondary fw-bold mb-1"><?= __('tit_clip_skip') ?? 'CLIP SKIP' ?></label>
                <input type="number" class="form-control form-control-sm bg-dark text-light border-secondary pref-track" id="clipSkipInput" name="clip_skip" min="1" max="4" value="1" title="<?= __('msg_clip_skip_info') ?? '1 = Por defecto (SDXL/Flux). 2 = Recomendado para SD1.5 Anime.' ?>">
            </div>
            
            <div class="w-100 d-none d-md-block m-0"></div>

            <div class="col-md-3 mb-2">
                <label class="small text-secondary fw-bold mb-1"><?= __('tit_sampler') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-secondary pref-track" id="samplerInput">
                    <optgroup label="<?= __('adm_opt_estandar') ?? 'Estándar' ?>">
                        <option value="euler">euler</option> <!-- Default Option -->
                        <option value="euler_ancestral">euler_ancestral</option>
                        <option value="dpmpp_2m">dpmpp_2m</option>
                        <option value="dpmpp_2m_sde_gpu">dpmpp_2m_sde_gpu</option>
                        <option value="dpmpp_3m_sde_gpu">dpmpp_3m_sde_gpu</option>
                        <option value="lcm">lcm</option>
                    </optgroup>
                    <optgroup label="<?= __('adm_opt_avanzados') ?? 'Avanzados' ?>" class="adv-sampler d-none">
                        <option value="euler_cfg_pp">euler_cfg_pp</option>
                        <option value="euler_ancestral_cfg_pp">euler_ancestral_cfg_pp</option>
                        <option value="heun">heun</option>
                        <option value="heunpp2">heunpp2</option>
                        <option value="exp_heun_2_x0">exp_heun_2_x0</option>
                        <option value="exp_heun_2_x0_sde">exp_heun_2_x0_sde</option>
                        <option value="dpm_2">dpm_2</option>
                        <option value="dpm_2_ancestral">dpm_2_ancestral</option>
                        <option value="lms">lms</option>
                        <option value="dpm_fast">dpm_fast</option>
                        <option value="dpm_adaptive">dpm_adaptive</option>
                        <option value="dpmpp_2s_ancestral">dpmpp_2s_ancestral</option>
                        <option value="dpmpp_2s_ancestral_cfg_pp">dpmpp_2s_ancestral_cfg_pp</option>
                        <option value="dpmpp_sde">dpmpp_sde</option>
                        <option value="dpmpp_sde_gpu">dpmpp_sde_gpu</option>
                        <option value="dpmpp_2m_cfg_pp">dpmpp_2m_cfg_pp</option>
                        <option value="dpmpp_2m_sde">dpmpp_2m_sde</option>
                        <option value="dpmpp_2m_sde_heun">dpmpp_2m_sde_heun</option>
                        <option value="dpmpp_2m_sde_heun_gpu">dpmpp_2m_sde_heun_gpu</option>
                        <option value="dpmpp_3m_sde">dpmpp_3m_sde</option>
                        <option value="ddpm">ddpm</option>
                        <option value="ipndm">ipndm</option>
                        <option value="ipndm_v">ipndm_v</option>
                        <option value="deis">deis</option>
                        <option value="res_multistep">res_multistep</option>
                        <option value="res_multistep_cfg_pp">res_multistep_cfg_pp</option>
                        <option value="res_multistep_ancestral">res_multistep_ancestral</option>
                        <option value="res_multistep_ancestral_cfg_pp">res_multistep_ancestral_cfg_pp</option>
                        <option value="gradient_estimation">gradient_estimation</option>
                        <option value="gradient_estimation_cfg_pp">gradient_estimation_cfg_pp</option>
                        <option value="er_sde">er_sde</option>
                        <option value="seeds_2">seeds_2</option>
                        <option value="seeds_3">seeds_3</option>
                        <option value="sa_solver">sa_solver</option>
                        <option value="sa_solver_pece">sa_solver_pece</option>
                        <option value="ddim">ddim</option>
                        <option value="uni_pc">uni_pc</option>
                        <option value="uni_pc_bh2">uni_pc_bh2</option>
                        <option value="legacy_rk">legacy_rk</option>
                        <option value="rk">rk</option>
                        <option value="rk_beta">rk_beta</option>
                        <option value="deis_3m_ode">deis_3m_ode</option>
                        <option value="deis_2m_ode">deis_2m_ode</option>
                        <option value="deis_3m">deis_3m</option>
                        <option value="deis_2m">deis_2m</option>
                        <option value="res_6s_ode">res_6s_ode</option>
                        <option value="res_5s_ode">res_5s_ode</option>
                        <option value="res_3s_ode">res_3s_ode</option>
                        <option value="res_2s_ode">res_2s_ode</option>
                        <option value="res_3m_ode">res_3m_ode</option>
                        <option value="res_2m_ode">res_2m_ode</option>
                        <option value="res_6s">res_6s</option>
                        <option value="res_5s">res_5s</option>
                        <option value="res_3s">res_3s</option>
                        <option value="res_2s">res_2s</option>
                        <option value="res_3m">res_3m</option>
                        <option value="res_2m">res_2m</option>
                    </optgroup>
                </select>
            </div>
           
            <div class="col-md-3 mb-2">
                <label class="small text-secondary fw-bold mb-1"><?= __('tit_scheduler') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-secondary pref-track" id="schedulerInput">
                    <optgroup label="<?= __('adm_opt_estandar') ?? 'Estándar' ?>">
                        <option value="beta">beta</option> <!-- Default Option -->
                        <option value="exponential">exponential</option>
                        <option value="karras">karras</option>
                        <option value="simple">simple</option>
                        <option value="sgm_uniform">sgm_uniform</option>
                    </optgroup>
                    <optgroup label="<?= __('adm_opt_avanzados') ?? 'Avanzados' ?>" class="adv-scheduler d-none">
                        <option value="linear_quadratic">linear_quadratic</option>
                        <option value="beta57">beta57</option>
                        <option value="bong_tangent">bong_tangent</option>
                        <option value="kl_optimal">kl_optimal</option>
                        <option value="normal">normal</option>
                        <option value="ddim_uniform">ddim_uniform</option>
                    </optgroup>
                </select>
            </div>
           
            <div class="col-md-2 mb-2">
                <label class="small text-secondary fw-bold mb-1"><?= __('tit_semilla') ?></label>
                <input type="number" class="form-control form-control-sm bg-dark text-light border-secondary pref-track" id="seedInput" value="-1" title="<?= __('tit_semilla') ?> (-1 = Auto)">
            </div>

            <div class="col-md-2 mb-2">
                <label class="small text-secondary fw-bold mb-1" id="shiftLabel" title="<?= __('tit_shift_info') ?? 'Control de fluidez vs detalles' ?>">FLOW SHIFT</label>
                <input type="number" class="form-control form-control-sm bg-dark text-warning border-secondary pref-track" id="shiftInput" value="" min="0.1" max="15.0" step="0.1" placeholder="Auto">
            </div>

            <div class="col-md-2 mb-2" id="globalDenoiseBlock">
                <label class="small text-secondary fw-bold mb-1" for="globalDenoiseSlider">DENOISE (I2I)</label>
                <input type="number" class="form-control form-control-sm bg-dark text-info border-secondary pref-track" id="globalDenoiseSlider" step="0.01" min="0.0" max="1.0" value="0.75" title="<?= __('adm_hlp_denoise') ?? 'Fuerza de alteración' ?>">
            </div>

            <div class="col-12 mt-1 pt-2 pb-1 d-flex justify-content-between align-items-center border-top border-info" style="border-color: rgba(13, 202, 240, 0.2) !important;">
                <div class="d-flex gap-4">
                    <div class="form-check form-switch m-0 d-flex align-items-center">
                        <input class="form-check-input mt-0 me-2 border-secondary" style="cursor: pointer;" type="checkbox" id="toggleSamplers" onchange="document.querySelectorAll('.adv-sampler').forEach(el => this.checked ? el.classList.remove('d-none') : el.classList.add('d-none'))">
                        <label class="form-check-label text-secondary small" style="margin-top: 1px;" for="toggleSamplers"><?= __('lbl_show_all') ?? 'Mostrar todos' ?> (Sampler)</label>
                    </div>
                    <div class="form-check form-switch m-0 d-flex align-items-center">
                        <input class="form-check-input mt-0 me-2 border-secondary" style="cursor: pointer;" type="checkbox" id="toggleSchedulers" onchange="document.querySelectorAll('.adv-scheduler').forEach(el => this.checked ? el.classList.remove('d-none') : el.classList.add('d-none'))">
                        <label class="form-check-label text-secondary small" style="margin-top: 1px;" for="toggleSchedulers"><?= __('lbl_show_all') ?? 'Mostrar todos' ?> (Scheduler)</label>
                    </div>
                </div>
                <div class="form-check form-switch m-0 d-flex align-items-center">
                    <input class="form-check-input pref-track border-info mt-0 me-2" style="cursor: pointer;" type="checkbox" id="dynThreshToggle">
                    <label class="form-check-label small text-info fw-bold" style="margin-top: 1px;" for="dynThreshToggle">
                        <i class="bi bi-speedometer"></i> <?= __('vid_dyn_thresh') ?? 'Dyn. Thresholding' ?>
                    </label>
                </div>
            </div>

            <div class="col-md-12 mt-2" id="videoFramesBlock" style="display:none;">
                <div class="row g-2">
                    <div class="col-md-6">
                        <div class="d-flex align-items-center gap-2">
                            <div class="input-group input-group-sm shadow-sm flex-grow-1">
                                <span class="input-group-text bg-dark border-info text-info fw-bold" title="<?= __('vid_format_label') ?>"><i class="bi bi-aspect-ratio"></i></span>
                                <select name="video_aspect_ratio" id="video_aspect_ratio" class="form-select bg-dark text-light border-info pref-track" onchange="if(typeof sincResVid==='function') sincResVid()">
                                    <option value="832x480" selected><?= __('vid_fmt_landscape') ?></option>
                                    <option value="480x832"><?= __('vid_fmt_portrait') ?></option>
                                    <option value="640x640"><?= __('vid_fmt_square') ?></option>
                                </select>
                            </div>
                            <div class="input-group input-group-sm shadow-sm" style="width: 140px; flex-shrink: 0;">
                                <input type="number" class="form-control bg-dark text-light border-info text-center px-1" id="vidWidth" value="832" step="16" title="<?= __('tit_ancho') ?? 'Ancho' ?>" oninput="if(typeof desmarcarPropVid==='function') desmarcarPropVid()">
                                <span class="input-group-text bg-dark border-info text-info px-1">x</span>
                                <input type="number" class="form-control bg-dark text-light border-info text-center px-1" id="vidHeight" value="480" step="16" title="<?= __('tit_alto') ?? 'Alto' ?>" oninput="if(typeof desmarcarPropVid==='function') desmarcarPropVid()">
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="input-group input-group-sm shadow-sm" title="FPS">
                            <span class="input-group-text bg-dark border-info text-info fw-bold"><i class="bi bi-film"></i> FPS</span>
                            <select id="videoFpsSelector" class="form-select bg-dark text-light border-info pref-track" onchange="recalcularTiempoVideo()">
                                <option value="8">8 (<?= __('vid_fps_8') ?? 'Stop-Motion' ?>)</option>
                                <option value="16" selected>16 (<?= __('vid_fps_16') ?? 'Fluido' ?>)</option>
                                <option value="24">24 (<?= __('vid_fps_24') ?? 'Cine' ?>)</option>
                                <option value="30">30 (<?= __('vid_fps_30') ?? 'TV' ?>)</option>
                                <option value="60">60 (<?= __('vid_fps_60') ?? 'Slow-Mo / Real' ?>)</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="input-group input-group-sm shadow-sm">
                            <span class="input-group-text bg-dark border-info text-info fw-bold" title="<?= __('vid_duration_label') ?>">
                                <i class="bi bi-stopwatch"></i> <span id="videoTimeLabel" class="text-warning ms-1" style="font-size: 0.85rem;">(~2.1s)</span>
                            </span>
                            <input type="number" class="form-control bg-dark text-light border-info pref-track" id="videoFramesInput" value="33" min="16" max="960" step="1" oninput="recalcularTiempoVideo()">
                        </div>
                    </div>
                   
                    <div class="col-md-4 mt-2">
                        <div class="input-group input-group-sm shadow-sm">
                            <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-file-earmark-play-fill"></i></span>
                            <select id="videoFormat" class="form-select form-select-sm bg-dark text-light border-secondary">
                                <option value="image/webp"><?= __('vid_out_webp') ?></option>
                                <option value="video/h264-mp4" selected><?= __('vid_out_mp4') ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-8 mt-2" id="videoOptimizeBlock" style="display: none;">
                        <div class="d-flex align-items-center h-100">
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input border-info" type="checkbox" id="videoOptimizeToggle" onchange="recalcularImagenVideo()">
                                <label class="form-check-label text-info fw-bold small mt-1 ms-1" for="videoOptimizeToggle">
                                    <i class="bi bi-aspect-ratio"></i> <?= __('lbl_video_ajuste') ?? 'Auto-Ajustar (Letterbox)' ?>
                                </label>
                            </div>
                        </div>
                    </div>
					
					<!-- STORYBOARD MULTI-TRAMO -->
                    <div class="col-12 mt-2 pt-2 border-top border-secondary" style="border-color: rgba(255,255,255,0.1) !important;" id="videoStoryboardBar">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input border-warning" style="cursor: pointer;" type="checkbox" id="storyboardActiveToggle" onchange="if(typeof toggleStoryboardActivo === 'function') toggleStoryboardActivo(this.checked)">
                                <label class="form-check-label small text-warning fw-bold" for="storyboardActiveToggle" style="cursor: pointer;">
                                    <i class="bi bi-film me-1"></i><?= __('vid_sb_toggle') ?? 'Modo Storyboard (Escenas encadenadas)' ?>
                                </label>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span id="storyboardSummaryBadge" class="badge bg-dark border border-warning text-warning d-none" style="font-size: 0.75rem;">0 escenas</span>
                                <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2 fw-bold" id="btnOpenStoryboard" onclick="if(typeof abrirModalStoryboard === 'function') abrirModalStoryboard()">
                                    <i class="bi bi-collection-play me-1"></i><?= __('vid_sb_btn_edit') ?? 'Editar Storyboard' ?>
                                </button>
                            </div>
                        </div>
                    </div>
					
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================= -->
<!-- PANEL LATERAL: MONITOR DE SISTEMA EN TIEMPO REAL -->
<!-- ======================================================= -->
<div class="offcanvas offcanvas-end bg-dark text-light border-start border-secondary" tabindex="-1" id="monitorSistemaOffcanvas" data-bs-scroll="true" data-bs-backdrop="false" style="width: 380px; box-shadow: -5px 0 25px rgba(0,0,0,0.8);">
    <div class="offcanvas-header border-bottom border-secondary" style="border-color: rgba(255,255,255,0.1) !important;">
        <h5 class="offcanvas-title text-warning fw-bold"><i class="bi bi-activity"></i> <?= __('tit_sys_monitor') ?? 'Monitor de Hardware' ?></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" onclick="detenerMonitorSistema()"></button>
    </div>
    
    <div class="offcanvas-body" style="font-family: monospace; font-size: 0.85rem;">
        
        <!-- SECCIÓN 1: VRAM Y RAM (HARDWARE) -->
        <h6 class="text-success fw-bold mb-2"><i class="bi bi-gpu-card"></i> <?= __('mon_tit_vram') ?></h6>
        <div class="p-2 mb-3 rounded border border-success" style="background-color: rgba(25, 135, 84, 0.1);" id="monHardwareData">
            <div class="d-flex justify-content-center py-2"><span class="spinner-border spinner-border-sm text-success"></span></div>
        </div>

        <h6 class="text-warning fw-bold mb-2"><i class="bi bi-memory"></i> <?= __('mon_tit_ram') ?></h6>
        <div class="p-2 mb-4 rounded border border-warning" style="background-color: rgba(255, 193, 7, 0.1);" id="monRamData">
            <div class="d-flex justify-content-center py-2"><span class="spinner-border spinner-border-sm text-warning"></span></div>
        </div>

        <!-- SECCIÓN 2: OLLAMA (LLM) -->
        <h6 class="text-info fw-bold mb-2"><i class="bi bi-cpu-fill"></i> <?= __('mon_tit_ollama') ?></h6>
        <div class="p-2 mb-4 rounded border border-info" style="background-color: rgba(13, 202, 240, 0.1);" id="monOllamaData">
            <div class="d-flex justify-content-center py-2"><span class="spinner-border spinner-border-sm text-info"></span></div>
        </div>

        <!-- SECCIÓN 3: COMFYUI -->
        <h6 class="text-primary fw-bold mb-2"><i class="bi bi-layers-fill"></i> <?= __('mon_tit_comfyui') ?></h6>
        <div class="p-2 rounded border border-primary" style="background-color: rgba(13, 110, 253, 0.1);" id="monComfyData">
            <div class="d-flex justify-content-center py-2"><span class="spinner-border spinner-border-sm text-primary"></span></div>
        </div>

    </div>
</div>

<script>
window.MonitorLang = {
    mon_lbl_model_active: <?= json_encode(__('mon_lbl_model_active')) ?>,
    mon_lbl_model_vram: <?= json_encode(__('mon_lbl_model_vram')) ?>,
    mon_btn_stop_current: <?= json_encode(__('mon_btn_stop_current')) ?>,
    mon_pending_list_tit: <?= json_encode(__('mon_pending_list_tit')) ?>,
    mon_btn_clear_pending: <?= json_encode(__('mon_btn_clear_pending')) ?>,
    mon_btn_clear_pend_tit: <?= json_encode(__('mon_btn_clear_pend_tit')) ?>,
    mon_btn_del_ticket: <?= json_encode(__('mon_btn_del_ticket')) ?>,
    mon_toast_ticket_del: <?= json_encode(__('mon_toast_ticket_del')) ?>,
    mon_toast_pend_cleared: <?= json_encode(__('mon_toast_pend_cleared')) ?>,
    mon_toast_interrupted: <?= json_encode(__('mon_toast_interrupted')) ?>,
    mon_err_queue_action: <?= json_encode(__('mon_err_queue_action')) ?>
};

document.addEventListener('DOMContentLoaded', () => {
    const monOffcanvas = document.getElementById('monitorSistemaOffcanvas');
    if (monOffcanvas) {
        monOffcanvas.addEventListener('hidden.bs.offcanvas', () => {
            if (typeof detenerMonitorSistema === 'function') detenerMonitorSistema();
        });
    }
});
</script>