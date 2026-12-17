<div class="param-group shadow-sm border-secondary mb-3" id="estilosContainer" style="border-color: rgba(255,255,255,0.2) !important; overflow: visible;">
        <div class="d-flex justify-content-between align-items-center">
            <label class="small text-light fw-bold mb-0"><i class="bi bi-aspect-ratio me-1"></i> <?= __('tit_presets') ?></label>
            <div class="form-check form-switch m-0">
                <input class="form-check-input pref-track" style="cursor: pointer;" type="checkbox" id="formatToggle" onchange="document.getElementById('formatUI').classList.toggle('d-none', !this.checked)">
            </div>
        </div>

        <div id="formatUI" class="d-none mt-3 pt-3 border-top border-secondary" style="border-color: rgba(255,255,255,0.05) !important; overflow: visible;">
            <!-- ESTILOS GLOBALES (ACUMULABLES) -->
            <div class="row g-3">
                <div class="col-md-12" id="presetBlock">
                    <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                        <label class="small text-secondary fw-bold mb-0 d-flex align-items-center gap-2">
                            <span><?= __('tit_presets_global') ?></span>
                            <span id="activeStylesCountBadge" class="badge bg-info text-dark d-none">0</span>
                        </label>
                        <div class="d-flex align-items-center gap-1">
                            <button type="button" id="btnClearActiveStyles" class="btn btn-sm btn-outline-danger py-0 d-none" onclick="limpiarEstilosSeleccionados()" title="<?= __('btn_limpiar') ?>">
                                <i class="bi bi-x-lg"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-info py-0" onclick="abrirModalEstilos()">
                                <i class="bi bi-sliders me-1"></i><?= __('btn_gestionar_estilos') ?? 'Gestionar' ?>
                            </button>
                        </div>
                    </div>

                    <div id="styleComboWrap" class="garty-combo-wrap mb-2">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-dark border-info text-info"><i class="bi bi-search"></i></span>
                            <input type="text" id="styleSearchInput" class="form-control border-info" placeholder="<?= __('ph_buscar_estilo') ?? 'Buscar estilo para añadir (nombre, grupo, etiqueta)...' ?>" autocomplete="off">
                        </div>
                        <div id="styleSearchDropdown" class="garty-combo-dropdown d-none"></div>
                    </div>

                    <div id="selectedStylesChips" class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="small text-secondary fst-italic" style="font-size: 0.78rem;"><?= __('opt_no_style') ?></span>
                    </div>
                </div>
            </div>

            <!-- MIS PRESETS PERSONALES -->
            <div class="row g-3 mt-1 pt-3 border-top border-secondary" style="border-color: rgba(255,255,255,0.05) !important;">
                <div class="col-12">
                    <label class="small text-warning fw-bold mb-1"><i class="bi bi-star-fill"></i> <?= __('tit_presets_person') ?></label>
                    <select class="d-none" id="personalPresetSelector">
                        <option value=""><?= __('opt_loading_presets') ?></option>
                    </select>
                    <div class="d-flex flex-wrap flex-sm-nowrap gap-1 align-items-stretch">
                        <div id="personalPresetComboWrap" class="garty-combo-wrap flex-grow-1">
                            <div class="input-group input-group-sm shadow-sm">
                                <span class="input-group-text bg-dark border-warning text-warning"><i class="bi bi-search"></i></span>
                                <input type="text" id="personalPresetSearch" class="form-control border-warning" placeholder="<?= __('ph_buscar_preset') ?? 'Buscar preset personal...' ?>" autocomplete="off">
                            </div>
                            <div id="personalPresetDropdown" class="garty-combo-dropdown d-none"></div>
                        </div>
                        <div class="btn-group btn-group-sm shadow-sm flex-shrink-0">
                            <button class="btn btn-outline-warning" type="button" onclick="loadPersonalPreset()" title="<?= __('btn_title_apply') ?>"><i class="bi bi-upload"></i> <?= __('btn_aplicar') ?></button>
                            <button class="btn btn-outline-success" type="button" onclick="savePersonalPreset()" title="<?= __('btn_title_save') ?>"><i class="bi bi-floppy"></i> <?= __('btn_guardactual') ?></button>
                            <button class="btn btn-outline-info" type="button" onclick="renamePersonalPreset()" title="<?= __('btn_title_rename_preset') ?? 'Renombrar preset seleccionado' ?>"><i class="bi bi-pencil"></i></button>
                            <button class="btn btn-outline-danger" type="button" onclick="deletePersonalPreset()" title="<?= __('btn_title_delete') ?>"><i class="bi bi-trash"></i></button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>