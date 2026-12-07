<div class="modal fade" id="modalWildcards" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-warning" style="background-color: #161b22; color: #c9d1d9;">
            <div class="modal-header border-0 bg-dark">
                <h5 class="modal-title fw-bold text-warning">
                    <i class="bi bi-suit-spade-fill me-2"></i> <?= __('wild_title') ?>
                    <span id="wildcardsCountBadge" class="badge bg-warning bg-opacity-25 text-warning border border-warning ms-2" style="font-size: 0.72rem;"></span>
                </h5>
                <div class="ms-auto d-flex align-items-center gap-2 me-2">
                    <button type="button" class="btn btn-sm btn-outline-info" id="btnToggleWcGenPanel" onclick="togglePanelGeneradorThumbs()" title="<?= __('wild_gen_thumbs_title') ?? 'Generar miniaturas automáticas' ?>">
                        <i class="bi bi-magic me-1"></i> <?= __('wild_gen_thumbs_btn') ?? 'Auto-Miniaturas' ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="recargarWildcards()" title="<?= __('btn_recargar') ?? 'Recargar' ?>">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body py-3">
                <!-- PANEL GENERADOR AUTOMÁTICO DE MINIATURAS (OCULTO POR DEFECTO) -->
                <div id="wcThumbGenPanel" class="d-none mb-3 p-3 rounded border border-info bg-dark shadow-sm">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-info">
                            <i class="bi bi-stars me-1"></i> <?= __('wild_gen_panel_title') ?? 'Generador de Miniaturas para Wildcards (256×256 WebP)' ?>
                        </span>
                        <span id="wcThumbGenStatus" class="small text-warning fw-bold"></span>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4">
                            <label class="small text-secondary mb-1"><?= __('wild_gen_model_lbl') ?? 'Modelo Rápido (por defecto SYS_REFINER)' ?></label>
                            <select id="wcThumbModelSel" class="form-select form-select-sm bg-dark text-light border-secondary"></select>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="small text-secondary mb-1"><?= __('wild_gen_tpl_lbl') ?? 'Plantilla base ({item} = línea del wildcard)' ?></label>
                            <input type="text" id="wcThumbTemplate" class="form-control form-control-sm bg-dark text-light border-secondary"
                                   value="photorealistic scene, {item}, high quality" placeholder="{item}">
                        </div>
                        <div class="col-12 col-md-3 d-flex gap-2">
                            <button type="button" id="btnStartWcThumbs" class="btn btn-sm btn-info fw-bold flex-grow-1" onclick="iniciarLoteThumbsWildcards()">
                                <i class="bi bi-play-fill"></i> <?= __('wild_gen_start') ?? 'Generar faltantes' ?>
                            </button>
                            <button type="button" id="btnStopWcThumbs" class="btn btn-sm btn-danger fw-bold d-none" onclick="detenerLoteThumbsWildcards()">
                                <i class="bi bi-stop-fill"></i>
                            </button>
                        </div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between mt-2">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input border-info" type="checkbox" id="wcThumbOverwrite">
                            <label class="form-check-label small text-secondary" for="wcThumbOverwrite">
                                <?= __('wild_gen_overwrite') ?? 'Sobrescribir miniaturas existentes en el filtro actual' ?>
                            </label>
                        </div>
                        <small class="text-secondary"><?= __('wild_gen_scope_hint') ?? 'Se aplica solo a los wildcards visibles según tu filtro/carpeta actual.' ?></small>
                    </div>
                    <div id="wcThumbProgressWrap" class="progress mt-2 d-none" style="height: 6px; background: #0d1117;">
                        <div id="wcThumbProgressBar" class="progress-bar bg-info progress-bar-striped progress-bar-animated" style="width: 0%;"></div>
                    </div>
                </div>

                <!-- BARRA DE BÚSQUEDA + FILTRO POR PACK/CARPETA -->
                <div class="row g-2 mb-3">
                    <div class="col-12 col-md-6">
                        <input type="text" id="buscadorWildcards" class="form-control bg-dark text-light border-warning shadow-sm"
                               placeholder="<?= __('wild_search') ?>" onkeyup="filtrarWildcards()">
                    </div>
                    <div class="col-8 col-md-4">
                        <select id="filtroGrupoWildcards" class="form-select bg-dark text-light border-secondary" onchange="filtrarWildcards()">
                            <option value=""><?= __('wild_all_groups') ?? 'Todas las carpetas / packs' ?></option>
                        </select>
                    </div>
                    <div class="col-4 col-md-2 d-flex align-items-center justify-content-end">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input border-warning" type="checkbox" id="soloThumbsWildcards" onchange="filtrarWildcards()">
                            <label class="form-check-label small text-warning" for="soloThumbsWildcards" title="<?= __('wild_only_thumbs') ?? 'Solo con imagen' ?>">
                                <i class="bi bi-images"></i>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- CONTENEDOR HÍBRIDO (TARJETAS VISUALES + PÍLDORAS DE TEXTO) -->
                <div id="listaWildcards" class="d-flex flex-wrap gap-2">
                    <div class="text-center w-100 text-warning"><span class="spinner-border spinner-border-sm"></span> <?= __('wild_loading') ?></div>
                </div>
            </div>
        </div>
    </div>
</div>