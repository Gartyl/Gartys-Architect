<script>
window.CastLang = {
    cast_empty: <?= json_encode(__('cast_empty')) ?>,
    cast_btn_apply: <?= json_encode(__('cast_btn_apply')) ?>,
    cast_btn_edit: <?= json_encode(__('cast_btn_edit')) ?>,
    cast_btn_delete: <?= json_encode(__('cast_btn_delete')) ?>,
    cast_form_new: <?= json_encode(__('cast_form_new')) ?>,
    cast_form_edit: <?= json_encode(__('cast_form_edit')) ?>,
    cast_opt_none: <?= json_encode(__('cast_opt_none')) ?>,
    cast_err_no_name: <?= json_encode(__('cast_err_no_name')) ?>,
    cast_err_max_refs: <?= json_encode(__('cast_err_max_refs')) ?>,
    cast_msg_saved: <?= json_encode(__('cast_msg_saved')) ?>,
    cast_msg_deleted: <?= json_encode(__('cast_msg_deleted')) ?>,
    cast_del_confirm_tit: <?= json_encode(__('cast_del_confirm_tit')) ?>,
    cast_del_confirm_txt: <?= json_encode(__('cast_del_confirm_txt')) ?>,
    cast_applied_ok: <?= json_encode(__('cast_applied_ok')) ?>,
    cast_applied_empty: <?= json_encode(__('cast_applied_empty')) ?>,
    cast_tag_trigger: <?= json_encode(__('cast_tag_trigger')) ?>,
    cast_tag_reactor: <?= json_encode(__('cast_tag_reactor')) ?>,
    cast_tag_lora: <?= json_encode(__('cast_tag_lora')) ?>,
    cast_tag_refmod: <?= json_encode(__('cast_tag_refmod')) ?>,
    cast_tag_refs: <?= json_encode(__('cast_tag_refs')) ?>,
    cast_tag_voice: <?= json_encode(__('cast_tag_voice')) ?>,
    cast_skip_lora: <?= json_encode(__('cast_skip_lora')) ?>,
    cast_grp_root: <?= json_encode(__('cast_grp_root')) ?>,
    cast_grp_refmods: <?= json_encode(__('cast_grp_refmods')) ?>,
    btn_saving: <?= json_encode(__('btn_saving')) ?>,
    btn_yes_delete: <?= json_encode(__('btn_yes_delete')) ?>,
    btn_cancelar: <?= json_encode(__('btn_cancelar')) ?>,
    btn_quitar: <?= json_encode(__('btn_quitar')) ?>,
    swal_err_title: <?= json_encode(__('swal_err_title')) ?>,
    cast_apply_modal_title: <?= json_encode(__('cast_apply_modal_title')) ?>,
    cast_apply_modal_hint: <?= json_encode(__('cast_apply_modal_hint')) ?>,
    cast_apply_btn_confirm: <?= json_encode(__('cast_apply_btn_confirm')) ?>,
    cast_opt_recommended: <?= json_encode(__('cast_opt_recommended')) ?>,
    cast_opt_slow_video: <?= json_encode(__('cast_opt_slow_video')) ?>,
    cast_opt_optional: <?= json_encode(__('cast_opt_optional')) ?>,
    cast_apply_off_note: <?= json_encode(__('cast_apply_off_note')) ?>
};
</script>

<div class="modal fade" id="modalCast" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content bg-dark text-light border border-info shadow-lg">
            <div class="modal-header border-secondary">
                <h5 class="modal-title text-info fw-bold">
                    <i class="bi bi-people-fill me-2"></i><?= __('cast_modal_title') ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <!-- VISTA 1: LISTADO DEL REPARTO -->
                <div id="castListView">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <div class="input-group input-group-sm" style="max-width: 320px;">
                            <span class="input-group-text bg-dark border-secondary text-info"><i class="bi bi-search"></i></span>
                            <input type="text" id="castSearchInput" class="form-control bg-dark text-light border-secondary" placeholder="<?= __('cast_ph_search') ?>" oninput="renderizarGridCast()">
                        </div>
                        <button type="button" class="btn btn-sm btn-info text-dark fw-bold" onclick="mostrarFormularioCast()">
                            <i class="bi bi-person-plus-fill me-1"></i><?= __('cast_btn_new') ?>
                        </button>
                    </div>

                    <div id="castCardsGrid" class="row g-3"></div>
                </div>

                <!-- VISTA 2: FORMULARIO CREAR / EDITAR PERSONAJE -->
                <div id="castFormView" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom border-secondary">
                        <h6 id="castFormHeading" class="text-warning fw-bold m-0"><?= __('cast_form_new') ?></h6>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="ocultarFormularioCast()">
                            <i class="bi bi-arrow-left me-1"></i><?= __('cast_btn_back') ?>
                        </button>
                    </div>

                    <input type="hidden" id="castEditId" value="0">

                    <div class="row g-3">
                        <!-- Columna izquierda: Avatar y Nombre -->
                        <div class="col-md-4">
                            <label class="form-label small text-info fw-bold"><?= __('cast_lbl_name') ?></label>
                            <input type="text" id="castNombre" class="form-control form-control-sm bg-dark text-light border-secondary mb-3" placeholder="<?= __('cast_ph_name') ?>" maxlength="120">

                            <label class="form-label small text-secondary fw-bold"><?= __('cast_lbl_avatar') ?></label>
                            <div class="p-2 rounded border border-secondary bg-black bg-opacity-25 text-center">
                                <div id="castAvatarPreviewBox" class="mb-2 d-flex justify-content-center align-items-center" style="height: 150px;">
                                    <i id="castAvatarPlaceholder" class="bi bi-person-square text-secondary" style="font-size: 4rem;"></i>
                                    <img id="castAvatarPreview" src="" class="img-fluid rounded d-none" style="max-height: 145px; object-fit: cover;">
                                </div>
                                <div class="d-flex gap-1 justify-content-center">
                                    <input type="file" id="castAvatarInput" accept="image/*" class="form-control form-control-sm bg-dark text-light border-secondary">
                                    <button type="button" id="castBtnClearAvatar" class="btn btn-sm btn-outline-danger d-none" onclick="limpiarAvatarCast()" title="<?= __('btn_quitar') ?>">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Columna derecha: Piezas vinculadas -->
                        <div class="col-md-8">
                            <div class="mb-3">
                                <label class="form-label small text-info fw-bold"><i class="bi bi-chat-square-text me-1"></i><?= __('cast_lbl_trigger') ?></label>
                                <textarea id="castTrigger" rows="2" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="<?= __('cast_ph_trigger') ?>"></textarea>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small text-warning fw-bold"><i class="bi bi-person-bounding-box me-1"></i><?= __('cast_lbl_reactor') ?></label>
                                    <select id="castReactorFace" class="form-select form-select-sm bg-dark text-light border-secondary">
                                        <option value=""><?= __('cast_opt_none') ?></option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small text-info fw-bold"><i class="bi bi-mic-fill me-1"></i><?= __('cast_lbl_voice') ?></label>
                                    <select id="castVoiceFile" class="form-select form-select-sm bg-dark text-light border-secondary">
                                        <option value=""><?= __('cast_opt_none') ?></option>
                                    </select>
                                </div>
                            </div>

                            <!-- BLOQUE MULTI-LORA + MINIMAX REFMOD -->
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small text-success fw-bold mb-0">
                                        <i class="bi bi-layers me-1"></i><?= __('cast_lbl_loras_refmods') ?>
                                    </label>
                                    <button type="button" class="btn btn-xs btn-outline-success py-0 px-2" style="font-size: 0.78rem;" onclick="agregarFilaLoraCast()">
                                        <i class="bi bi-plus-lg me-1"></i><?= __('cast_btn_add_lora') ?>
                                    </button>
                                </div>
                                <div id="castLorasWrapper" class="d-flex flex-column gap-2"></div>
                                <div class="text-secondary mt-1" style="font-size: 0.75rem;">
                                    <i class="bi bi-info-circle me-1"></i><?= __('cast_hint_multiarch') ?>
                                </div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small text-info fw-bold"><i class="bi bi-images me-1"></i><?= __('cast_lbl_refs') ?></label>
                                <input type="file" id="castRefsInput" accept="image/*" multiple class="form-control form-control-sm bg-dark text-light border-secondary mb-2">
                                <div id="castRefsPreviewGrid" class="d-flex flex-wrap gap-2"></div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top border-secondary">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="ocultarFormularioCast()"><?= __('btn_cancelar') ?></button>
                        <button type="button" id="btnGuardarCast" class="btn btn-sm btn-success fw-bold px-4" onclick="guardarPersonajeCast()">
                            <i class="bi bi-check2-circle me-1"></i><?= __('cast_btn_save') ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>