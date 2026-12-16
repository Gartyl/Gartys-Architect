<div id="barraFusionFlotante" class="bg-dark text-white p-3 rounded shadow-lg border border-info" style="display: none; position: fixed; bottom: 24px; left: 0; right: 0; margin: 0 auto; z-index: 10050; flex-direction: column; align-items: stretch; gap: 10px; width: fit-content; max-width: 95vw;">

    <!-- CAJÓN DESPLEGABLE DE POST-PROCESADO FFMPEG -->
    <div id="panelMergePost" class="d-none pb-2 mb-1 border-bottom border-secondary text-start" style="width: min(640px, 90vw);">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small text-info fw-bold"><i class="bi bi-sliders2 me-1"></i><?= __('merge_btn_post') ?> (FFmpeg)</span>
            <div class="d-flex align-items-center gap-1">
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" onclick="resetearPostProcesoFusion()">
                    <i class="bi bi-arrow-counterclockwise me-1"></i><?= __('merge_btn_reset') ?>
                </button>
                <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1" style="font-size: 0.72rem;" onclick="togglePanelPostFusion()" title="<?= __('btn_cancelar') ?? 'Cerrar' ?>">
                    <i class="bi bi-chevron-down"></i>
                </button>
            </div>
        </div>

        <div class="row g-2 align-items-start small">
            <!-- FPS -->
            <div class="col-12 col-sm-6 col-md-4">
                <label for="mergeFpsMode" class="form-label mb-1 text-secondary fw-semibold"><?= __('merge_lbl_fps') ?></label>
                <select id="mergeFpsMode" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="actualizarEstadoPostFusion()">
                    <option value="native" selected><?= __('merge_fps_native') ?></option>
                    <option value="double"><?= __('merge_fps_double') ?></option>
                    <option value="24">24 fps</option>
                    <option value="30">30 fps</option>
                    <option value="60">60 fps</option>
                </select>
                <div class="form-check form-switch mt-1">
                    <input class="form-check-input" type="checkbox" id="mergeFpsBlend" checked onchange="actualizarEstadoPostFusion()" style="cursor:pointer;">
                    <label class="form-check-label text-secondary" for="mergeFpsBlend" style="font-size: 0.74rem; cursor:pointer;"><?= __('merge_fps_blend') ?></label>
                </div>
            </div>

            <!-- VELOCIDAD -->
            <div class="col-12 col-sm-6 col-md-3">
                <label for="mergeSpeed" class="form-label mb-1 text-secondary fw-semibold"><?= __('merge_lbl_speed') ?></label>
                <select id="mergeSpeed" class="form-select form-select-sm bg-dark text-light border-secondary" onchange="actualizarEstadoPostFusion()">
                    <option value="0.5"><?= __('merge_spd_050') ?></option>
                    <option value="0.75"><?= __('merge_spd_075') ?></option>
                    <option value="1.0" selected><?= __('merge_spd_100') ?></option>
                    <option value="1.25"><?= __('merge_spd_125') ?></option>
                    <option value="1.5"><?= __('merge_spd_150') ?></option>
                    <option value="2.0"><?= __('merge_spd_200') ?></option>
                </select>
            </div>

            <!-- MEZCLA DE AUDIO -->
            <div class="col-12 col-md-5">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label for="mergeOrigVol" class="form-label mb-0 text-secondary fw-semibold"><?= __('merge_lbl_orig_vol') ?></label>
                    <span id="mergeOrigVolLbl" class="badge bg-secondary" style="min-width: 82px; text-align: center;">100%</span>
                </div>
                <input type="range" id="mergeOrigVol" class="form-range mb-2" min="0" max="200" step="1" value="100" oninput="actualizarEstadoPostFusion()">

                <label for="mergeExtraAudioInput" class="form-label mb-1 text-secondary fw-semibold"><?= __('merge_lbl_extra_audio') ?></label>
                <div class="input-group input-group-sm mb-1">
                    <input type="file" id="mergeExtraAudioInput" class="form-control bg-dark text-light border-secondary" accept="audio/*,.mp3,.wav,.ogg,.m4a,.flac" onchange="actualizarEstadoPostFusion()">
                    <button type="button" id="btnClearMergeAudio" class="btn btn-outline-danger d-none" onclick="limpiarAudioExtraFusion()" title="<?= __('btn_quitar') ?>">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <div id="mergeExtraVolBox" class="d-none mt-1">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="mergeExtraVol" class="form-label mb-0 text-info fw-semibold"><?= __('merge_lbl_extra_vol') ?></label>
                        <span id="mergeExtraVolLbl" class="badge bg-info text-dark" style="min-width: 82px; text-align: center;">100%</span>
                    </div>
                    <input type="range" id="mergeExtraVol" class="form-range" min="0" max="200" step="1" value="100" oninput="actualizarEstadoPostFusion()">
                </div>
            </div>
        </div>
    </div>

    <!-- BARRA PRINCIPAL DE ACCIÓN -->
    <div class="d-flex flex-wrap align-items-center justify-content-center gap-2">
        <span id="textoContadorFusion" class="fw-bold me-1"><?= __('msg_0_vid_sel') ?? '0 vídeos seleccionados' ?></span>

        <button type="button" class="btn btn-sm btn-outline-light" onclick="document.getElementById('inputFusionExterno').click()" title="<?= __('btn_add_ext_vid_title') ?? 'Añadir vídeo de tu PC al empalme' ?>">
            <i class="bi bi-upload"></i> <?= __('btn_add_ext') ?? 'Añadir Externo' ?>
        </button>
        <input type="file" id="inputFusionExterno" accept="video/mp4,video/webm" style="display: none;" onchange="subirExternoParaFusion(this)">

        <button type="button" id="btnToggleMergePost" class="btn btn-sm btn-outline-warning position-relative" onclick="togglePanelPostFusion()" title="<?= __('merge_btn_post_title') ?>">
            <i class="bi bi-sliders2"></i> <?= __('merge_btn_post') ?>
            <span id="badgeMergePostActivo" class="position-absolute top-0 start-100 translate-middle p-1 bg-warning border border-dark rounded-circle d-none"></span>
        </button>

        <button type="button" id="btnEjecutarFusion" class="btn btn-sm btn-info fw-bold" onclick="ejecutarMesaDeMezclas()">
            <i class="bi bi-film"></i> <?= __('btn_join_vid') ?? '¡Unir Vídeos!' ?>
        </button>

        <button type="button" id="btnCerrarBarraFusion" class="btn btn-sm btn-outline-danger ms-1" onclick="cerrarYVaciarBarraFusion()" title="<?= __('btn_cancelar') ?? 'Cancelar' ?>">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
</div>

<script>
window.MergePostLang = {
    merge_muted: <?= json_encode(__('merge_muted')) ?>,
    btn_apply_single: <?= json_encode(__('merge_btn_apply_single')) ?>,
    btn_join_vid: <?= json_encode(__('btn_join_vid') ?? '¡Unir Vídeos!') ?>,
    warn_single_no_post: <?= json_encode(__('merge_warn_single_no_post')) ?>
};

// Escudo contra el FocusTrap de Bootstrap 5 + cierre con Escape
document.addEventListener('DOMContentLoaded', () => {
    const barra = document.getElementById('barraFusionFlotante');
    if (!barra) return;

    ['focusin', 'mousedown'].forEach(evt => {
        barra.addEventListener(evt, (e) => {
            e.stopPropagation();
        });
    });

    barra.addEventListener('keydown', (e) => {
        e.stopPropagation();
        if (e.key === 'Escape') {
            const panel = document.getElementById('panelMergePost');
            if (panel && !panel.classList.contains('d-none')) {
                panel.classList.add('d-none');
            } else {
                window.cerrarYVaciarBarraFusion();
            }
        }
    });
});

window.togglePanelPostFusion = function() {
    const panel = document.getElementById('panelMergePost');
    if (panel) panel.classList.toggle('d-none');
};

window.cerrarYVaciarBarraFusion = function() {
    if (typeof listaVideosFusion !== 'undefined' && Array.isArray(listaVideosFusion)) {
        listaVideosFusion.length = 0;
    }
    document.querySelectorAll('.merge-checkbox').forEach(cb => { cb.checked = false; });
    if (typeof window.resetearPostProcesoFusion === 'function') {
        window.resetearPostProcesoFusion();
    }
    document.getElementById('panelMergePost')?.classList.add('d-none');
    if (typeof actualizarBarraFusion === 'function') {
        actualizarBarraFusion();
    }
    const barra = document.getElementById('barraFusionFlotante');
    if (barra) barra.style.display = 'none';
};

window.limpiarAudioExtraFusion = function() {
    const inp = document.getElementById('mergeExtraAudioInput');
    if (inp) inp.value = '';
    window.actualizarEstadoPostFusion();
};

window.resetearPostProcesoFusion = function() {
    const fpsEl  = document.getElementById('mergeFpsMode');
    const bldEl  = document.getElementById('mergeFpsBlend');
    const spdEl  = document.getElementById('mergeSpeed');
    const origEl = document.getElementById('mergeOrigVol');
    const extEl  = document.getElementById('mergeExtraVol');
    const audInp = document.getElementById('mergeExtraAudioInput');

    if (fpsEl)  fpsEl.value = 'native';
    if (bldEl)  bldEl.checked = true;
    if (spdEl)  spdEl.value = '1.0';
    if (origEl) origEl.value = '100';
    if (extEl)  extEl.value = '100';
    if (audInp) audInp.value = '';

    window.actualizarEstadoPostFusion();
};

window.actualizarEstadoPostFusion = function() {
    const fpsVal  = document.getElementById('mergeFpsMode')?.value || 'native';
    const spdVal  = parseFloat(document.getElementById('mergeSpeed')?.value || '1.0');
    const origVal = parseInt(document.getElementById('mergeOrigVol')?.value || '100', 10);
    const extVal  = parseInt(document.getElementById('mergeExtraVol')?.value || '100', 10);
    const audInp  = document.getElementById('mergeExtraAudioInput');
    const hasAud  = Boolean(audInp && audInp.files && audInp.files.length > 0);

    const origLbl = document.getElementById('mergeOrigVolLbl');
    if (origLbl) {
        origLbl.textContent = origVal === 0 ? ('🔇 ' + (window.MergePostLang?.merge_muted || '0%')) : (origVal + '%');
        origLbl.className = origVal === 0 ? 'badge bg-danger' : (origVal !== 100 ? 'badge bg-warning text-dark' : 'badge bg-secondary');
    }

    const extLbl = document.getElementById('mergeExtraVolLbl');
    if (extLbl) extLbl.textContent = extVal + '%';

    document.getElementById('btnClearMergeAudio')?.classList.toggle('d-none', !hasAud);
    document.getElementById('mergeExtraVolBox')?.classList.toggle('d-none', !hasAud);

    const activo = (fpsVal !== 'native') || (Math.abs(spdVal - 1.0) > 0.01) || (origVal !== 100) || hasAud;
    document.getElementById('badgeMergePostActivo')?.classList.toggle('d-none', !activo);
    window.sincronizarBotonFusion();
};

window.hayPostProcesoFusionActivo = function() {
    const fpsVal  = document.getElementById('mergeFpsMode')?.value || 'native';
    const spdVal  = parseFloat(document.getElementById('mergeSpeed')?.value || '1.0');
    const origVal = parseInt(document.getElementById('mergeOrigVol')?.value || '100', 10);
    const audInp  = document.getElementById('mergeExtraAudioInput');
    const hasAud  = Boolean(audInp && audInp.files && audInp.files.length > 0);
    return (fpsVal !== 'native') || (Math.abs(spdVal - 1.0) > 0.01) || (origVal !== 100) || hasAud;
};

window.sincronizarBotonFusion = function() {
    const btn = document.getElementById('btnEjecutarFusion');
    if (!btn || btn.disabled) return;
    const count = (typeof listaVideosFusion !== 'undefined' && Array.isArray(listaVideosFusion)) ? listaVideosFusion.length : 0;
    const postActivo = window.hayPostProcesoFusionActivo();

    if (count === 1 && postActivo) {
        btn.className = 'btn btn-sm btn-warning text-dark fw-bold';
        btn.innerHTML = `<i class="bi bi-magic"></i> ${window.MergePostLang?.btn_apply_single || 'Aplicar Post-proceso'}`;
    } else {
        btn.className = 'btn btn-sm btn-info fw-bold';
        btn.innerHTML = `<i class="bi bi-film"></i> ${window.MergePostLang?.btn_join_vid || '¡Unir Vídeos!'}`;
    }
};
</script>