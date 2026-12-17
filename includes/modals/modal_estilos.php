<!-- MODAL GESTOR DE ESTILOS GLOBALES -->
<div class="modal fade" id="modalEstilos" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content bg-dark text-light border-secondary shadow-lg">
            <div class="modal-header border-secondary py-2">
                <h6 class="modal-title fw-bold text-info mb-0">
                    <i class="bi bi-palette2 me-2"></i><?= __('tit_gestor_estilos') ?? 'Gestor de Estilos Globales' ?>
                    <span class="badge bg-secondary ms-2" id="estilosTotalBadge">0</span>
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="<?= __('btn_cerrar') ?? 'Cerrar' ?>"></button>
            </div>

            <div class="modal-body p-3">
                <div class="row g-3">
                    <!-- COLUMNA IZQUIERDA: Listado y filtros -->
                    <div class="col-lg-5 d-flex flex-column">
                        <div class="d-flex gap-2 mb-2">
                            <div class="input-group input-group-sm flex-grow-1">
                                <span class="input-group-text bg-dark border-secondary text-secondary"><i class="bi bi-search"></i></span>
                                <input type="text" id="estiloModalSearch" class="form-control border-secondary" placeholder="<?= __('ph_buscar_estilo') ?? 'Buscar estilo...' ?>" autocomplete="off">
                            </div>
                            <button type="button" id="estiloModalFavFilter" class="btn btn-sm btn-outline-warning" title="<?= __('btn_solo_favoritos') ?? 'Solo favoritos' ?>">
                                <i class="bi bi-star-fill"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-info text-dark fw-bold text-nowrap" onclick="nuevoEstiloForm()">
                                <i class="bi bi-plus-lg"></i> <?= __('btn_nuevo') ?? 'Nuevo' ?>
                            </button>
                        </div>

                        <select id="estiloModalGroupFilter" class="form-select form-select-sm border-secondary mb-2">
                            <option value=""><?= __('opt_todos_grupos') ?? 'Todos los grupos' ?></option>
                        </select>

                        <div id="estilosModalList" class="border border-secondary rounded p-1 flex-grow-1" style="background: #0d1117; height: 420px; overflow-y: auto;"></div>
                        <div class="d-flex justify-content-end mt-2">
                            <button type="button" id="estiloBtnRestore" class="btn btn-sm btn-outline-secondary" onclick="restaurarEstilosFabrica()">
                                <i class="bi bi-arrow-counterclockwise me-1"></i><?= __('btn_restaurar_estilos') ?? 'Restaurar predeterminados' ?>
                            </button>
                        </div>
                    </div>

                    <!-- COLUMNA DERECHA: Formulario CRUD -->
                    <div class="col-lg-7">
                        <div class="border border-secondary rounded p-3 h-100 d-flex flex-column" style="background: #0d1117;">
                            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                                <span class="fw-bold text-info small" id="estiloFormTitle">
                                    <i class="bi bi-plus-circle me-1"></i><?= __('tit_nuevo_estilo') ?? 'Nuevo estilo' ?>
                                </span>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input border-warning" type="checkbox" id="estiloFormStarred" style="cursor:pointer;">
                                    <label class="form-check-label small text-warning fw-bold" for="estiloFormStarred" style="cursor:pointer;">
                                        <i class="bi bi-star-fill me-1"></i><?= __('lbl_favorito') ?? 'Favorito' ?>
                                    </label>
                                </div>
                            </div>

                            <input type="hidden" id="estiloFormId" value="">

                            <div class="row g-2 mb-2">
                                <div class="col-md-5">
                                    <label class="form-label small text-secondary fw-bold mb-1"><?= __('lbl_grupo') ?? 'Grupo' ?></label>
                                    <input type="text" id="estiloFormGrupo" list="estilosGruposDatalist" class="form-control form-control-sm border-secondary" placeholder="Personal" autocomplete="off">
                                    <datalist id="estilosGruposDatalist"></datalist>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small text-secondary fw-bold mb-1"><?= __('lbl_nombre') ?? 'Nombre' ?></label>
                                    <input type="text" id="estiloFormNombre" class="form-control form-control-sm border-secondary" placeholder="Cine Noir 35mm" autocomplete="off">
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small text-secondary fw-bold mb-1"><?= __('lbl_descripcion') ?? 'Descripción (opcional)' ?></label>
                                <input type="text" id="estiloFormDesc" class="form-control form-control-sm border-secondary" autocomplete="off">
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small text-success fw-bold mb-0"><?= __('tit_promptp') ?></label>
                                    <span class="small text-secondary" style="font-size: 0.72rem;"><?= __('hint_estilo_value') ?? 'Usa {value} donde debe insertarse tu prompt' ?></span>
                                </div>
                                <textarea id="estiloFormPrompt" class="form-control form-control-sm border-secondary" rows="4" placeholder="cinematic photo {value}, 35mm film, dramatic lighting"></textarea>
                            </div>

                            <div class="mb-3 flex-grow-1">
                                <label class="form-label small text-danger fw-bold mb-1"><?= __('tit_promptn') ?></label>
                                <textarea id="estiloFormNeg" class="form-control form-control-sm border-secondary" rows="3" placeholder="{value} blurry, low quality, deformed"></textarea>
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-2 border-top border-secondary gap-2">
                                <div class="d-flex gap-2">
                                    <button type="button" id="estiloBtnDelete" class="btn btn-sm btn-outline-danger d-none" onclick="eliminarEstiloActual()">
                                        <i class="bi bi-trash me-1"></i><?= __('btn_eliminar') ?? 'Eliminar' ?>
                                    </button>
                                    <button type="button" id="estiloBtnDuplicate" class="btn btn-sm btn-outline-secondary d-none" onclick="duplicarEstiloActual()">
                                        <i class="bi bi-copy me-1"></i><?= __('btn_duplicar') ?? 'Duplicar' ?>
                                    </button>
                                </div>
                                <button type="button" id="estiloBtnSave" class="btn btn-sm btn-success px-4 fw-bold" onclick="guardarEstiloActual()">
                                    <i class="bi bi-floppy me-1"></i><?= __('btn_guardar') ?? 'Guardar' ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>