<!-- ======================================================= -->
<!-- 5.7. ELIMINADOR Y SUSTITUIDOR DE FONDOS (WAS + SET) -->
<!-- ======================================================= -->

<div class="param-group shadow-sm border-success mb-3" id="rembgBlock" style="display: none; border-color: rgba(46, 160, 67, 0.4) !important; background: rgba(46, 160, 67, 0.05);">
    <div class="d-flex justify-content-between align-items-center">
        <label class="small text-success fw-bold mb-0" style="cursor: pointer;" for="rembgToggle">
            <i class="bi bi-scissors"></i> <?= __('tit_rembg') ?>
            <span id="rembgSetBadge" class="badge bg-success bg-opacity-25 text-success border border-success ms-1 d-none" style="font-size: 0.65rem;">SET</span>
        </label>
        <div class="form-check form-switch m-0">
            <input class="form-check-input pref-track" type="checkbox" id="rembgToggle" style="cursor: pointer;"
                   onchange="onRembgToggleChange(this.checked)">
        </div>
    </div>

    <div id="rembgSubOptions" class="d-none mt-3 pt-3 border-top border-success" style="border-color: rgba(46, 160, 67, 0.2) !important;">

        <!-- 1. SELECTOR DE MODELO (WAS + SET AUTODETECTADO) -->
        <div class="mb-3">
            <label class="small text-secondary fw-bold mb-1"><?= __('rembg_model_lbl') ?? 'Modelo de Recorte' ?></label>
            <select class="form-select form-select-sm bg-dark text-light border-secondary pref-track" id="rembg_model" name="rembg_model"
                    onchange="if(typeof window.actualizarUxRembg === 'function') window.actualizarUxRembg();">
                <optgroup label="<?= __('rembg_grp_was') ?? 'Clásico (WAS Node Suite)' ?>" id="rembgOptGroupWas">
                    <option value="isnet-general-use" selected><?= __('rembg_mod_isnet') ?? 'ISNet General (Alta Precisión)' ?></option>
                    <option value="isnet-anime"><?= __('rembg_mod_isnet_anime') ?? 'ISNet Anime (Ilustraciones)' ?></option>
                    <option value="u2net_human_seg"><?= __('rembg_mod_u2net_human') ?? 'U2Net (Solo Humanos)' ?></option>
                    <option value="u2net"><?= __('rembg_mod_u2net') ?? 'U2Net (Clásico / Rápido)' ?></option>
                    <option value="u2netp"><?= __('rembg_mod_u2netp') ?? 'U2Net Lite (Muy Rápido)' ?></option>
                    <option value="silueta"><?= __('rembg_mod_silueta') ?? 'Silueta (Ultra Rápido)' ?></option>
                </optgroup>
            </select>
        </div>

        <!-- 2. MODO DE FONDO / SALIDA -->
        <div class="mb-3">
            <label class="small text-secondary fw-bold mb-1"><?= __('rembg_bg_mode_lbl') ?? 'Modo de Fondo / Salida' ?></label>
            <select class="form-select form-select-sm bg-dark text-light border-secondary pref-track" id="rembg_bg_mode" name="rembg_bg_mode"
                    onchange="if(typeof window.actualizarUxRembg === 'function') window.actualizarUxRembg();">
                <option value="transparent" selected><?= __('rembg_mode_transparent') ?? 'Transparente (Alpha PNG / WebP)' ?></option>
                <option value="color"><?= __('rembg_mode_color') ?? 'Color Sólido (Estudio / Croma)' ?></option>
                <option value="image"><?= __('rembg_mode_image') ?? 'Sustituir por Imagen o Vídeo' ?></option>
                <option value="mask"><?= __('rembg_mode_mask') ?? 'Solo Máscara (Blanco y Negro)' ?></option>
            </select>
        </div>

        <!-- 2A. SELECTOR DE COLOR SÓLIDO -->
        <div id="rembgColorBox" class="mb-3 d-none p-2 rounded border border-secondary bg-dark bg-opacity-50">
            <label class="small text-secondary fw-bold mb-1 d-block"><?= __('rembg_color_lbl') ?? 'Color de Fondo' ?></label>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="color" id="rembg_bg_color" value="#00b140"
                       class="form-control form-control-color bg-dark border-secondary p-1" style="width: 46px; height: 32px; cursor: pointer;">
                <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" onclick="document.getElementById('rembg_bg_color').value='#ffffff'" title="<?= __('rembg_col_white') ?? 'Blanco' ?>"><?= __('rembg_col_white') ?? 'Blanco' ?></button>
                <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="document.getElementById('rembg_bg_color').value='#000000'" title="<?= __('rembg_col_black') ?? 'Negro' ?>"><?= __('rembg_col_black') ?? 'Negro' ?></button>
                <button type="button" class="btn btn-sm btn-outline-success py-0 px-2" onclick="document.getElementById('rembg_bg_color').value='#00b140'" title="<?= __('rembg_col_chroma_green_title') ?? 'Croma Verde' ?>"><?= __('rembg_col_chroma_green') ?? 'Croma V' ?></button>
                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" onclick="document.getElementById('rembg_bg_color').value='#0047bb'" title="<?= __('rembg_col_chroma_blue_title') ?? 'Croma Azul' ?>"><?= __('rembg_col_chroma_blue') ?? 'Croma A' ?></button>
            </div>
        </div>

        <!-- 2B. SUBIDA DE IMAGEN O VÍDEO DE FONDO -->
        <div id="rembgBgFileBox" class="mb-3 d-none p-2 rounded border border-secondary bg-dark bg-opacity-50">
            <label class="small text-secondary fw-bold mb-1 d-block">
                <i class="bi bi-image-fill text-success me-1"></i><?= __('rembg_bg_upload_lbl') ?? 'Imagen o Vídeo de Fondo' ?>
            </label>
            <input type="file" id="rembg_bg_input" class="form-control form-control-sm bg-dark text-light border-secondary" accept="image/*,video/*">
            <div id="rembg_bg_preview_box" class="d-none mt-2 position-relative d-inline-block">
                <img id="rembg_bg_preview_img" src="" class="img-fluid rounded border border-success d-none" style="max-height: 110px; object-fit: cover;">
                <div id="rembg_bg_preview_vid" class="badge bg-success text-dark p-2 d-none">
                    <i class="bi bi-film me-1"></i> <span id="rembg_bg_vid_name">video.mp4</span>
                </div>
                <button type="button" class="btn btn-danger btn-sm position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center"
                        style="width: 20px; height: 20px; font-size: 10px;" onclick="window.clearRembgBg()" title="<?= __('rembg_remove_bg_title') ?? 'Quitar fondo' ?>">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </div>

        <!-- 3. REFINADO DE BORDES Y CONTROLES AVANZADOS SET -->
        <div class="mb-2 d-flex align-items-center justify-content-between">
            <div class="form-check form-switch m-0">
                <input class="form-check-input border-success pref-track" style="cursor: pointer;" type="checkbox" id="rembg_refine_edges" checked>
                <label class="form-check-label small text-light" for="rembg_refine_edges" style="cursor: pointer;">
                    <?= __('rembg_refine_lbl') ?? 'Refinar bordes / cabello' ?>
                </label>
            </div>
        </div>

        <div id="rembgSetAdvancedBox" class="mb-3 d-none p-2 rounded border border-secondary bg-dark bg-opacity-50">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <label class="small text-secondary fw-bold mb-0" for="rembg_mask_threshold">
                    <?= __('rembg_threshold_lbl') ?? 'Umbral de máscara (0 = alfa suave)' ?>
                </label>
                <span id="rembgThresholdVal" class="badge bg-secondary">0.00</span>
            </div>
            <input type="range" class="form-range" id="rembg_mask_threshold" min="0" max="0.95" step="0.05" value="0"
                   oninput="document.getElementById('rembgThresholdVal').innerText = parseFloat(this.value).toFixed(2)">

            <div id="rembgVideoBatchRow" class="d-none mt-2 pt-2 border-top border-secondary">
                <div class="d-flex justify-content-between align-items-center">
                    <label class="small text-secondary fw-bold mb-0" for="rembg_batch_size"><?= __('rembg_vid_batch_lbl') ?? 'Batch Vídeo (VRAM)' ?></label>
                    <select class="form-select form-select-sm bg-dark text-light border-secondary w-auto" id="rembg_batch_size">
                        <option value="2"><?= __('rembg_batch_safe') ?? '2 frames (Seguro)' ?></option>
                        <option value="4" selected><?= __('rembg_batch_balanced') ?? '4 frames (Equilibrado)' ?></option>
                        <option value="8"><?= __('rembg_batch_fast') ?? '8 frames (Rápido)' ?></option>
                    </select>
                </div>
            </div>
        </div>

        <!-- AVISO CONTEXTUAL PARA VÍDEO -->
        <div id="rembgVideoHint" class="alert alert-warning py-1 px-2 small d-none mb-3" style="font-size: 0.75rem;"></div>

        <!-- 4. MODO PURO (BYPASS KSAMPLER PARA IMAGEN O VÍDEO) -->
        <div class="form-check form-switch m-0 pt-2 border-top border-success" style="border-color: rgba(46, 160, 67, 0.2) !important;">
            <input class="form-check-input border-success" style="cursor: pointer;" type="checkbox" id="pureRembgToggle" onchange="if(typeof toggleRembgPuro === 'function') toggleRembgPuro(this.checked)">
            <label class="form-check-label small text-success fw-bold" for="pureRembgToggle" style="cursor: pointer;">
                <i class="bi bi-scissors me-1"></i> <?= __('ctrl_rembg_puro') ?>
            </label>
        </div>
    </div>
</div>

<script>
    function onRembgToggleChange(checked) {
        const sub = document.getElementById('rembgSubOptions');
        if (sub) sub.classList.toggle('d-none', !checked);
        if (!checked) {
            const pureEl = document.getElementById('pureRembgToggle');
            if (pureEl && pureEl.checked) {
                pureEl.checked = false;
                if (typeof toggleRembgPuro === 'function') toggleRembgPuro(false);
            }
        }
        if (typeof window.actualizarUxRembg === 'function') window.actualizarUxRembg();
    }

    document.addEventListener('DOMContentLoaded', () => {
        setTimeout(() => {
            const rembg = document.getElementById('rembgToggle');
            const thresh = document.getElementById('rembg_mask_threshold');
            const threshLbl = document.getElementById('rembgThresholdVal');
            if (rembg) document.getElementById('rembgSubOptions')?.classList.toggle('d-none', !rembg.checked);
            if (thresh && threshLbl) threshLbl.innerText = parseFloat(thresh.value).toFixed(2);
            if (typeof window.actualizarUxRembg === 'function') window.actualizarUxRembg();
        }, 120);
    });
</script>