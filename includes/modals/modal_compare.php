<style>
    #modalComparador .comp-stage {
        position: relative;
        width: 100%;
        height: calc(92vh - 140px);
        min-height: 460px;
        overflow: hidden;
        background: #010409;
        user-select: none;
        -webkit-user-select: none;
    }
    #modalComparador .comp-viewport {
        position: relative;
        width: 100%;
        height: 100%;
        overflow: hidden;
        cursor: grab;
    }
    #modalComparador .comp-viewport.is-panning {
        cursor: grabbing;
    }
    #modalComparador .comp-transform-layer {
        width: 100%;
        height: 100%;
        transform-origin: 0 0;
        will-change: transform;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    #modalComparador .comp-media {
        width: 100%;
        height: 100%;
        object-fit: contain;
        pointer-events: none;
        -webkit-user-drag: none;
        display: block;
    }
    #modalComparador .comp-split-layer {
        position: absolute;
        inset: 0;
        overflow: hidden;
    }
    #modalComparador .comp-split-handle {
        position: absolute;
        top: 0;
        bottom: 0;
        left: 50%;
        width: 28px;
        transform: translateX(-50%);
        cursor: ew-resize;
        z-index: 15;
        display: flex;
        align-items: center;
        justify-content: center;
        touch-action: none;
    }
    #modalComparador .comp-split-handle::before {
        content: '';
        position: absolute;
        top: 0;
        bottom: 0;
        left: 50%;
        width: 2px;
        transform: translateX(-50%);
        background: rgba(255, 255, 255, 0.92);
        box-shadow: 0 0 10px rgba(0, 0, 0, 0.9);
    }
    #modalComparador .comp-split-knob {
        position: relative;
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: #ffffff;
        color: #0d1117;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        box-shadow: 0 0 14px rgba(0, 0, 0, 0.85);
        border: 2px solid #58a6ff;
        transition: transform 0.12s ease;
    }
    #modalComparador .comp-split-handle:hover .comp-split-knob,
    #modalComparador .comp-split-handle.is-dragging .comp-split-knob {
        transform: scale(1.1);
    }
    #modalComparador .comp-label-badge {
        position: absolute;
        top: 10px;
        z-index: 12;
        max-width: 42%;
        background: rgba(13, 17, 23, 0.78);
        border: 1px solid rgba(255, 255, 255, 0.18);
        color: #e6edf3;
        font-size: 0.75rem;
        padding: 3px 8px;
        border-radius: 6px;
        pointer-events: none;
        backdrop-filter: blur(4px);
    }
    #modalComparador .comp-grid {
        width: 100%;
        height: 100%;
        display: grid;
        gap: 6px;
        padding: 6px;
        background: #010409;
    }
    #modalComparador .comp-grid-cell {
        position: relative;
        overflow: hidden;
        background: #0d1117;
        border: 1px solid #30363d;
        border-radius: 6px;
        cursor: grab;
    }
    #modalComparador .comp-grid-cell.is-panning {
        cursor: grabbing;
    }
    #compareDock {
        position: fixed;
        bottom: 16px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 1040;
        background: rgba(22, 27, 34, 0.96);
        border: 1px solid #58a6ff;
        border-radius: 12px;
        padding: 8px 12px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.75);
        backdrop-filter: blur(8px);
        max-width: 95vw;
    }
    #compareDock .comp-dock-thumb {
        position: relative;
        width: 46px;
        height: 46px;
        border-radius: 6px;
        overflow: hidden;
        border: 1px solid #30363d;
        background: #010409;
        flex-shrink: 0;
    }
    #compareDock .comp-dock-thumb img,
    #compareDock .comp-dock-thumb video {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    #compareDock .comp-dock-num {
        position: absolute;
        bottom: 2px;
        left: 2px;
        font-size: 10px;
        line-height: 1;
        padding: 2px 4px;
        border-radius: 4px;
        background: rgba(13, 17, 23, 0.85);
        color: #58a6ff;
        font-weight: 700;
    }
    #compareDock .comp-dock-del {
        position: absolute;
        top: 1px;
        right: 1px;
        width: 16px;
        height: 16px;
        border: 0;
        border-radius: 50%;
        background: rgba(220, 53, 69, 0.9);
        color: #fff;
        font-size: 10px;
        line-height: 1;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
	:where(.btn-compare-fab) {
        background-color: #495057;
        color: #ffffff;
    }
    :where(.btn-compare-fab:hover) {
        background-color: #0dcaf0;
        color: #0d1117;
    }
    .btn-fab.btn-success {
        background-color: #198754 !important;
        border-color: #198754 !important;
        color: #ffffff !important;
    }
</style>

<div class="modal fade" id="modalComparador" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 96vw; width: 96vw;">
        <div class="modal-content" style="background-color: #161b22; color: #c9d1d9; border: 1px solid #58a6ff;">
            <div class="modal-header border-secondary py-2 px-3 bg-dark d-flex flex-wrap align-items-center justify-content-between gap-2" style="border-color: rgba(255,255,255,0.1) !important;">
                <h5 class="modal-title fw-bold text-info fs-6 m-0">
                    <i class="bi bi-symmetry-vertical me-2"></i><?= __('tit_comparador') ?>
                </h5>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" id="btnCompModeSplit" class="btn btn-info text-dark fw-semibold" onclick="setCompareMode('split')">
                            <i class="bi bi-layout-split me-1"></i><?= __('comp_mode_split') ?>
                        </button>
                        <button type="button" id="btnCompModeGrid" class="btn btn-outline-info" onclick="setCompareMode('grid')">
                            <i class="bi bi-grid-fill me-1"></i><?= __('comp_mode_grid') ?>
                        </button>
                    </div>

                    <div class="btn-group btn-group-sm" role="group">
                        <button type="button" class="btn btn-outline-secondary text-light" onclick="zoomComparadorBoton(1 / 1.25)" title="<?= __('comp_zoom_out') ?>">
                            <i class="bi bi-zoom-out"></i>
                        </button>
                        <button type="button" id="compZoomLabel" class="btn btn-outline-secondary text-info fw-semibold" style="min-width: 58px;" onclick="resetComparadorVista()" title="<?= __('comp_zoom_reset') ?>">
                            100%
                        </button>
                        <button type="button" class="btn btn-outline-secondary text-light" onclick="zoomComparadorBoton(1.25)" title="<?= __('comp_zoom_in') ?>">
                            <i class="bi bi-zoom-in"></i>
                        </button>
                    </div>

                    <button type="button" class="btn-close btn-close-white ms-1" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body p-0">
                <div id="compareStageBody" class="comp-stage">
                    <!-- MODO 1: CORTINILLA A/B -->
                    <div id="compareSplitView" class="comp-viewport">
                        <div id="compareLayerB" class="comp-split-layer">
                            <div id="compareTransformB" class="comp-transform-layer">
                                <img id="compareImgB" src="" class="comp-media" draggable="false" alt="">
                            </div>
                        </div>

                        <div id="compareLayerA" class="comp-split-layer" style="clip-path: inset(0 50% 0 0);">
                            <div id="compareTransformA" class="comp-transform-layer">
                                <img id="compareImgA" src="" class="comp-media" draggable="false" alt="">
                            </div>
                        </div>

                        <div id="compareBadgeA" class="comp-label-badge text-truncate" style="left: 10px;">
                            <span class="badge bg-primary me-1">A</span><span class="comp-badge-name"></span>
                        </div>
                        <div id="compareBadgeB" class="comp-label-badge text-truncate" style="right: 10px;">
                            <span class="comp-badge-name"></span><span class="badge bg-success ms-1">B</span>
                        </div>

                        <div id="compareLine" class="comp-split-handle" title="<?= __('comp_drag_split_hint') ?>">
                            <div class="comp-split-knob">
                                <i class="bi bi-arrow-left-right"></i>
                            </div>
                        </div>
                    </div>

                    <!-- MODO 2: CUADRÍCULA SINCRONIZADA -->
                    <div id="compareGridView" class="comp-grid d-none"></div>
                </div>
            </div>

            <!-- BARRA SINCRONIZADA DE VÍDEO -->
            <div id="compareVideoBar" class="d-none px-3 py-2 bg-dark border-top border-secondary d-flex align-items-center gap-2" style="border-color: rgba(255,255,255,0.1) !important;">
                <button type="button" id="compVidPlayBtn" class="btn btn-sm btn-info text-dark fw-bold" onclick="toggleCompareVideosPlay()" title="<?= __('comp_vid_play_pause') ?>">
                    <i class="bi bi-pause-fill"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary text-light" onclick="restartCompareVideos()" title="<?= __('comp_vid_restart') ?>">
                    <i class="bi bi-skip-backward-fill"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary text-light" onclick="stepCompareVideos(-1)" title="<?= __('comp_vid_prev_frame') ?>">
                    -1f
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary text-light" onclick="stepCompareVideos(1)" title="<?= __('comp_vid_next_frame') ?>">
                    +1f
                </button>
                <input type="range" id="compVidSeek" class="form-range flex-grow-1 mx-2" min="0" max="1000" value="0" step="1">
                <span id="compVidTimeLabel" class="small text-info font-monospace text-nowrap" style="min-width: 96px; text-align: right;">00:00 / 00:00</span>
            </div>

            <div class="modal-footer border-secondary py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2" style="border-color: rgba(255,255,255,0.1) !important;">
                <div id="compareSplitFooter" class="w-100 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <span class="badge bg-primary me-1">A</span>
                        <div id="compSlotBtnsA" class="btn-group btn-group-sm"></div>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary text-light py-0 px-2" onclick="swapCompareAB()" title="<?= __('comp_swap_ab') ?>">
                            <i class="bi bi-arrow-left-right me-1"></i>A ↔ B
                        </button>
                        <span class="small text-white-50 d-none d-lg-inline"><?= __('comp_hint_split') ?></span>
                    </div>

                    <div class="d-flex align-items-center gap-1 flex-wrap">
                        <div id="compSlotBtnsB" class="btn-group btn-group-sm"></div>
                        <span class="badge bg-success ms-1">B</span>
                    </div>
                </div>

                <div id="compareGridFooter" class="w-100 d-none d-flex justify-content-between align-items-center gap-2">
                    <span class="small text-white-50"><i class="bi bi-arrows-move me-1 text-info"></i><?= __('comp_hint_grid') ?></span>
                    <span id="compGridCountBadge" class="badge bg-info text-dark"></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- BANDEJA FLOTANTE DE SELECCIÓN PARA EL COMPARADOR -->
<div id="compareDock" class="d-none">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="small fw-bold text-info text-nowrap">
            <i class="bi bi-symmetry-vertical me-1"></i><span id="compareDockCount">0</span>/6
        </span>
        <div id="compareDockThumbs" class="d-flex align-items-center gap-1"></div>
        <div class="d-flex align-items-center gap-1 ms-1">
            <button type="button" id="btnDockOpenSplit" class="btn btn-sm btn-info text-dark fw-semibold" onclick="abrirComparador('split')" disabled>
                <i class="bi bi-layout-split me-1"></i>A/B
            </button>
            <button type="button" id="btnDockOpenGrid" class="btn btn-sm btn-outline-info" onclick="abrirComparador('grid')" disabled>
                <i class="bi bi-grid-fill me-1"></i><?= __('comp_mode_grid') ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="cancelarComparacion()" title="<?= __('comp_dock_clear') ?>">
                <i class="bi bi-trash3"></i>
            </button>
        </div>
    </div>
</div>

<script>
    window.VisorLang = Object.assign(window.VisorLang || {}, <?= json_encode([
        'comp_media_video' => __('comp_media_video'),
        'comp_media_image' => __('comp_media_image'),
        'comp_dock_remove' => __('comp_dock_remove'),
        'comp_grid_items'  => __('comp_grid_items'),
        'comp_max_items'   => __('comp_max_items'),
    ], JSON_UNESCAPED_UNICODE) ?>);
</script>