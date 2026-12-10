<?php
// ==============================================================================
// --- ESCÁNER DINÁMICO DE MODELOS PARA REACTOR ---
// ==============================================================================

$ruta_raiz_modelos = defined('COMFY_MODELS_DIR') && !empty(COMFY_MODELS_DIR)
    ? rtrim(COMFY_MODELS_DIR, '/\\')
    : ((defined('COMFY_MODEL_PATH') && !empty(COMFY_MODEL_PATH)) ? dirname(rtrim(COMFY_MODEL_PATH, '/\\')) : '');

// 1. Escanear Modelos de Restauración
$dir_facerestore = !empty($ruta_raiz_modelos) ? $ruta_raiz_modelos . '/facerestore_models' : '';
$facerestore_options = '<option value="none">' . __('reac_rest_none') . '</option>';
$facerestore_fallback = true;

if (!empty($dir_facerestore) && is_dir($dir_facerestore)) {
    $archivos_fr = @scandir($dir_facerestore);
    if ($archivos_fr !== false) {
        $archivos_fr = array_values(array_diff($archivos_fr, ['.', '..']));
        sort($archivos_fr);
        $ya_seleccionado = false;
        foreach ($archivos_fr as $archivo) {
            if (is_file($dir_facerestore . '/' . $archivo) && preg_match('/\.(pth|onnx|pt|bin)$/i', $archivo)) {
                $selected = '';
                if (!$ya_seleccionado && stripos($archivo, 'codeformer') !== false) {
                    $selected = 'selected';
                    $ya_seleccionado = true;
                }
                $safe_fr = htmlspecialchars($archivo, ENT_QUOTES, 'UTF-8');
                $facerestore_options .= "<option value=\"{$safe_fr}\" {$selected}>{$safe_fr}</option>";
                $facerestore_fallback = false;
            }
        }
    }
}

if ($facerestore_fallback) {
    $facerestore_options .= '<option value="codeformer-v0.1.0.pth" selected>CodeFormer</option><option value="GFPGANv1.4.pth">GFPGAN</option>';
}

// 1.5. Escanear Modelos de Swapping (inswapper, reswapper, hyperswap)
$swap_options = '';
$modelos_swap_encontrados = [];

if (!empty($ruta_raiz_modelos)) {
    $rutas_swap = [
        $ruta_raiz_modelos . '/insightface',
        $ruta_raiz_modelos . '/reswapper',
        $ruta_raiz_modelos . '/hyperswap'
    ];

    foreach ($rutas_swap as $dir_swap) {
        if (is_dir($dir_swap)) {
            $archivos_sw = @scandir($dir_swap);
            if ($archivos_sw !== false) {
                foreach ($archivos_sw as $archivo) {
                    if ($archivo !== '.' && $archivo !== '..') {
                        if (is_file($dir_swap . '/' . $archivo) && preg_match('/\.onnx$/i', $archivo) && stripos($archivo, 'swap') !== false) {
                            $modelos_swap_encontrados[] = $archivo;
                        }
                    }
                }
            }
        }
    }
}

// 1.8. Escanear Archivos LUT (.cube) para ReActor Cinematic Enhancer
$lut_options = '<option value="none">' . (__('reac_lut_none') ?? 'Sin LUT (Color Original)') . '</option>';
if (!empty($ruta_raiz_modelos)) {
    $dir_luts = $ruta_raiz_modelos . '/luts';
    if (is_dir($dir_luts)) {
        $archivos_lut = @scandir($dir_luts);
        if ($archivos_lut !== false) {
            $archivos_lut = array_values(array_diff($archivos_lut, ['.', '..']));
            sort($archivos_lut);
            foreach ($archivos_lut as $archivo) {
                if (is_file($dir_luts . '/' . $archivo) && preg_match('/\.cube$/i', $archivo)) {
                    $safe_lut = htmlspecialchars($archivo, ENT_QUOTES, 'UTF-8');
                    $nombre_limpio = htmlspecialchars(pathinfo($archivo, PATHINFO_FILENAME), ENT_QUOTES, 'UTF-8');
                    $lut_options .= "<option value=\"{$safe_lut}\">{$nombre_limpio}</option>";
                }
            }
        }
    }
}

$modelos_swap_encontrados = array_unique($modelos_swap_encontrados);
if (!empty($modelos_swap_encontrados)) {
    sort($modelos_swap_encontrados);
    foreach ($modelos_swap_encontrados as $modelo) {
        $selected = (stripos($modelo, 'inswapper_128.onnx') !== false) ? 'selected' : '';
        $safe_sw = htmlspecialchars($modelo, ENT_QUOTES, 'UTF-8');
        $swap_options .= "<option value=\"{$safe_sw}\" {$selected}>{$safe_sw}</option>";
    }
} else {
    $swap_options .= '<option value="inswapper_128.onnx" selected>inswapper_128.onnx (Revisa config.php)</option>';
}

// 2. Modelos de Detección (Core de ReActor)
$facedetect_options = '
    <option value="retinaface_resnet50" selected>RetinaFace ResNet50</option>
    <option value="retinaface_mobile0.25">RetinaFace Mobile 0.25</option>
    <option value="YOLOv5l">YOLOv5l</option>
    <option value="YOLOv5n">YOLOv5n</option>
';
?>

<div class="param-group shadow-sm border-warning mb-3" id="reactorBlock" style="display: none; border-color: rgba(255, 193, 7, 0.4) !important; background: rgba(255, 193, 7, 0.05);">
    <div class="d-flex justify-content-between align-items-center">
        <label class="small text-warning fw-bold mb-0"><i class="bi bi-person-bounding-box me-1"></i> <?= __('tit_reactor') ?></label>
        <div class="form-check form-switch m-0">
            <input class="form-check-input pref-track" style="cursor: pointer;" type="checkbox" id="reactorToggle" onchange="onReactorToggleChange(this.checked)">
        </div>
    </div>

    <div id="reactorUI" class="d-none mt-3 text-center">

        <!-- SELECTOR DE ROSTROS GUARDADOS + BOTONES ACCIÓN -->
        <div class="mb-3 text-start">
            <label class="small text-secondary fw-bold mb-1"><?= __('tit_reac_saved_faces') ?></label>
            <div class="input-group input-group-sm">
                <select class="form-select bg-dark text-light border-warning" id="reactorSavedFaces" onchange="handleSavedFaceSelection()">
                    <option value="">-- <?= __('opt_reac_temporal') ?> --</option>
                </select>

                <button class="btn btn-outline-danger d-none" type="button" id="btnDeleteSavedFace" onclick="eliminarModeloRostro()" title="<?= __('btn_delete_face') ?>">
                    <i class="bi bi-trash"></i>
                </button>

                <button class="btn btn-outline-warning" type="button" id="btnToggleSaveFace" onclick="toggleSaveFaceForm()" title="<?= __('btn_title_new_face') ?>">
                    <i class="bi bi-person-plus-fill"></i>
                </button>

                <button class="btn btn-outline-info" type="button" id="btnToggleBlendFace" onclick="toggleBlendFaceForm()" title="<?= __('btn_title_blend_face') ?>">
                    <i class="bi bi-intersect"></i>
                </button>
            </div>
        </div>

        <!-- FORMULARIO OCULTO PARA EXTRAER MODELO -->
        <div id="saveFaceFormContainer" class="d-none text-start border border-warning rounded p-2 mb-3 shadow-sm" style="background-color: rgba(255, 193, 7, 0.05);">
            <label class="small text-warning fw-bold mb-1"><i class="bi bi-box-arrow-in-down"></i> <?= __('tit_reac_new_face') ?></label>
            <input type="text" id="newFaceName" class="form-control form-control-sm bg-dark text-light border-warning mb-2" placeholder="<?= __('ph_reac_face_name') ?>" autocomplete="off">
            <button type="button" class="btn btn-sm btn-warning w-100 fw-bold shadow-sm" id="btnSaveFaceModel" onclick="guardarModeloRostro()"><i class="bi bi-save"></i> <?= __('btn_save_face_model') ?></button>
        </div>

        <!-- FORMULARIO OCULTO PARA FUSIONAR 2 ROSTROS -->
        <div id="blendFaceFormContainer" class="d-none text-start border border-info rounded p-2 mb-3 shadow-sm" style="background-color: rgba(13, 202, 240, 0.05);">
            <label class="small text-info fw-bold mb-2"><i class="bi bi-intersect me-1"></i> <?= __('tit_reac_blend_faces') ?></label>
            <div class="row g-1 mb-2">
                <div class="col-6">
                    <select id="blendFace1" class="form-select form-select-sm bg-dark text-light border-info"></select>
                </div>
                <div class="col-6">
                    <select id="blendFace2" class="form-select form-select-sm bg-dark text-light border-info"></select>
                </div>
            </div>
            <input type="text" id="blendFaceName" class="form-control form-control-sm bg-dark text-light border-info mb-2" placeholder="<?= __('ph_reac_blend_name') ?>" autocomplete="off">
            <button type="button" class="btn btn-sm btn-info w-100 fw-bold text-dark shadow-sm" id="btnBlendFaceModel" onclick="fusionarModelosRostro()">
                <i class="bi bi-magic"></i> <?= __('btn_blend_face_model') ?>
            </button>
        </div>

        <!-- BOTÓN DE SUBIDA Y GALERÍA -->
        <div id="reactorUploadWrapper">
            <div class="d-flex gap-2 mb-2 w-100">
                <button type="button" class="btn btn-sm btn-outline-warning flex-grow-1" onclick="document.getElementById('faceInput').click()">
                    <i class="bi bi-upload"></i> <?= __('btn_selfrostro') ?>
                </button>
                <button type="button" class="btn btn-sm btn-outline-info" onclick="window.destinoGaleriaModal = 'reactor'; abrirModalGaleria();" title="<?= __('btn_cargaleria') ?>">
                    <i class="bi bi-images"></i> <?= __('btn_cargaleria') ?>
                </button>
            </div>
            <input type="file" id="faceInput" accept="image/*" class="d-none">
        </div>

        <!-- PREVIEW -->
        <div id="facePreviewContainer" class="d-none mt-2">
            <img id="facePreview" src="" class="img-fluid rounded border border-warning shadow-sm" style="max-height: 120px;">
            <div class="mt-2"><button type="button" class="btn btn-sm btn-danger" onclick="clearFace()"><i class="bi bi-trash"></i> <?= __('btn_quitar') ?></button></div>
        </div>

        <div class="form-check form-switch mt-3 text-start" id="pureFaceSwapBlock">
            <input class="form-check-input border-warning" style="cursor: pointer;" type="checkbox" id="pureFaceSwapToggle" onchange="if(typeof toggleFaceSwapPuro === 'function') toggleFaceSwapPuro(this.checked)">
            <label class="form-check-label small text-warning fw-bold" for="pureFaceSwapToggle" style="cursor: pointer;">
                <i class="bi bi-person-check me-1"></i> <?= __('ctrl_reac_puro') ?>
            </label>
        </div>

        <div class="row g-2 mt-3 text-start border-top border-warning pt-3" style="border-color: rgba(255, 193, 7, 0.2) !important;">
            <div class="col-md-6">
                <label class="small text-secondary fw-bold" title="<?= __('reac_ph_target') ?>"><?= __('tit_reac_destino') ?></label>
                <input type="text" class="form-control form-control-sm bg-dark text-light border-warning pref-track" id="reactorTargetIndex" value="0" placeholder="<?= __('reac_ph_target') ?>">
            </div>
            <div class="col-md-6">
                <label class="small text-secondary fw-bold"><?= __('tit_reac_origen') ?></label>
                <input type="text" class="form-control form-control-sm bg-dark text-light border-warning pref-track" id="reactorSourceIndex" value="0" placeholder="<?= __('reac_ph_source') ?>">
            </div>

            <!-- Selector de Modelo de Swapping + Peso de Fusión -->
            <div class="col-md-8 mt-2">
                <label class="small text-secondary fw-bold"><?= __('tit_reac_modelo_swap') ?? 'Modelo Swap (Base)' ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-warning pref-track" id="reactorSwapModel">
                    <?= $swap_options ?>
                </select>
            </div>
            <div class="col-md-4 mt-2">
                <label class="small text-secondary fw-bold" title="<?= __('hlp_reac_weight') ?>"><?= __('tit_reac_weight') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-warning pref-track" id="reactorWeight">
                    <option value="100%" selected>100% (<?= __('opt_reac_w_total') ?>)</option>
                    <option value="87.5%">87.5%</option>
                    <option value="75%">75% (<?= __('opt_reac_w_fusion') ?>)</option>
                    <option value="62.5%">62.5%</option>
                    <option value="50%">50% (<?= __('opt_reac_w_hybrid') ?>)</option>
                    <option value="37.5%">37.5%</option>
                    <option value="25%">25%</option>
                </select>
            </div>

            <div class="col-md-4 mt-2">
                <label class="small text-secondary fw-bold"><?= __('tit_reac_restau') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-warning pref-track" id="reactorRestoreModel">
                    <?= $facerestore_options ?>
                </select>
            </div>
            <div class="col-md-4 mt-2">
                <label class="small text-secondary fw-bold"><?= __('tit_reac_fgen') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-warning pref-track" id="reactorGender">
                    <option value="no"><?= __('reac_gen_ignore') ?></option>
                    <option value="female"><?= __('reac_gen_female') ?></option>
                    <option value="male"><?= __('reac_gen_male') ?></option>
                </select>
            </div>
            <div class="col-md-4 mt-2">
                <label class="small text-secondary fw-bold"><?= __('tit_reac_detec') ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-warning pref-track" id="reactorDetector">
                    <?= $facedetect_options ?>
                </select>
            </div>

            <div class="col-md-6 mt-3">
                <label class="text-secondary small fw-bold"><?= __('ctrl_fidelidad') ?>: <span id="reactorFidelityLabel" class="text-light">0.75</span></label>
                <input type="range" class="form-range pref-track" id="reactorFidelity" min="0.0" max="1.0" step="0.05" value="0.75" oninput="document.getElementById('reactorFidelityLabel').innerText = this.value;">
            </div>
            <div class="col-md-6 mt-3">
                <label class="text-secondary small fw-bold"><?= __('ctrl_vis_restaur') ?>: <span id="reactorVisLabel" class="text-light">1.0</span></label>
                <input type="range" class="form-range pref-track" id="reactorVisibility" min="0.0" max="1.0" step="0.05" value="1.0" oninput="document.getElementById('reactorVisLabel').innerText = this.value;">
            </div>

            <!-- Switch Face Boost -->
            <div class="col-md-12 mt-2">
                <div class="form-check form-switch">
                    <input class="form-check-input border-warning pref-track" style="cursor: pointer;" type="checkbox" id="reactorFaceBoost">
                    <label class="form-check-label small text-light" for="reactorFaceBoost" title="<?= __('hlp_reac_boost') ?>" style="cursor: pointer;">
                        <i class="bi bi-stars text-warning me-1"></i> <?= __('ctrl_reac_boost') ?? 'Activar Face Boost (Pre-escalado nítido)' ?>
                    </label>
                </div>
            </div>

            <!-- Selector de LUT Cinematográfico y Grano -->
            <div class="col-md-7 mt-2">
                <label class="small text-secondary fw-bold"><i class="bi bi-film me-1"></i><?= __('tit_reac_lut') ?? 'Filtro LUT (.cube)' ?></label>
                <select class="form-select form-select-sm bg-dark text-light border-warning pref-track" id="reactorLut">
                    <?= $lut_options ?>
                </select>
            </div>
            <div class="col-md-5 mt-2">
                <label class="text-secondary small fw-bold"><?= __('ctrl_reac_lut_str') ?? 'Fuerza LUT' ?>: <span id="reactorLutLabel" class="text-light">0.50</span></label>
                <input type="range" class="form-range pref-track" id="reactorLutStrength" min="0.1" max="1.0" step="0.05" value="0.50" oninput="document.getElementById('reactorLutLabel').innerText = this.value;">
            </div>

            <!-- Deslizador de Grano de Película -->
            <div class="col-md-12 mt-2">
                <label class="text-secondary small fw-bold" title="<?= __('hlp_reac_grain') ?>">
                    <i class="bi bi-grip-horizontal me-1"></i><?= __('ctrl_reac_grain') ?>: <span id="reactorGrainLabel" class="text-light">0.00</span>
                </label>
                <input type="range" class="form-range pref-track" id="reactorGrain" min="0.00" max="0.50" step="0.01" value="0.00" oninput="document.getElementById('reactorGrainLabel').innerText = parseFloat(this.value).toFixed(2);">
            </div>
        </div>
    </div>
</div>

<script>
    function onReactorToggleChange(checked) {
        if (!checked) {
            const pureEl = document.getElementById('pureFaceSwapToggle');
            if (pureEl && pureEl.checked) {
                pureEl.checked = false;
                if (typeof toggleFaceSwapPuro === 'function') toggleFaceSwapPuro(false);
            }
        }
        if (typeof toggleReactorUI === 'function') toggleReactorUI();
    }

    document.addEventListener('DOMContentLoaded', () => {
        setTimeout(() => {
            const fid = document.getElementById('reactorFidelity');
            const fidLbl = document.getElementById('reactorFidelityLabel');
            if (fid && fidLbl) fidLbl.innerText = fid.value;

            const vis = document.getElementById('reactorVisibility');
            const visLbl = document.getElementById('reactorVisLabel');
            if (vis && visLbl) visLbl.innerText = vis.value;

            const lut = document.getElementById('reactorLutStrength');
            const lutLbl = document.getElementById('reactorLutLabel');
            if (lut && lutLbl) lutLbl.innerText = lut.value;

            const grain = document.getElementById('reactorGrain');
            const grainLbl = document.getElementById('reactorGrainLabel');
            if (grain && grainLbl) grainLbl.innerText = parseFloat(grain.value).toFixed(2);

            const reacToggle = document.getElementById('reactorToggle');
            if (reacToggle && reacToggle.checked && typeof toggleReactorUI === 'function') {
                toggleReactorUI();
            }
        }, 120);
    });
</script>