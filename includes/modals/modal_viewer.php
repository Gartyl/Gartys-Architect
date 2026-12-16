<script>
window.VisorLang = {
    vis_del_shortcut: <?= json_encode(__('vis_del_shortcut')) ?>,
    vis_hide_shortcut: <?= json_encode(__('vis_hide_shortcut')) ?>,
    vis_toast_fav_on: <?= json_encode(__('vis_toast_fav_on')) ?>,
    vis_toast_fav_off: <?= json_encode(__('vis_toast_fav_off')) ?>,
    vis_toast_pub_on: <?= json_encode(__('vis_toast_pub_on')) ?>,
    vis_toast_pub_off: <?= json_encode(__('vis_toast_pub_off')) ?>,
    vis_toast_deleted: <?= json_encode(__('vis_toast_deleted')) ?>,
    vis_err_delete: <?= json_encode(__('vis_err_delete')) ?>,
    avis_borrareg1: <?= json_encode(__('avis_borrareg1')) ?>,
    avis_borrareg2: <?= json_encode(__('avis_borrareg2')) ?>,
    btn_siborrar: <?= json_encode(__('btn_siborrar')) ?>,
    btn_cancelar: <?= json_encode(__('btn_cancelar')) ?>,
    swal_remove_gal_tit: <?= json_encode(__('swal_remove_gal_tit')) ?>,
    swal_remove_gal_txt: <?= json_encode(__('swal_remove_gal_txt')) ?>,
    btn_yes_hide: <?= json_encode(__('btn_yes_hide')) ?>,
    swal_img_removed: <?= json_encode(__('swal_img_removed')) ?>,
    err_hide_img: <?= json_encode(__('err_hide_img')) ?>
};
</script>

<div id="visorPantallaCompleta" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background-color: rgba(0,0,0,0.92); z-index: 999999; justify-content: center; align-items: center; overflow: hidden; backdrop-filter: blur(5px);">

    <!-- Barra HUD superior izquierda: Contador y acciones rápidas -->
    <div id="visorHudTop" class="position-absolute top-0 start-0 m-3 m-md-4 d-flex flex-wrap align-items-center gap-2" style="z-index: 1000000;">
        <span id="visorCounter" class="badge bg-dark border border-secondary text-light px-3 py-2 fs-6 shadow d-none">1 / 1</span>

        <button type="button" id="visorBtnFav" onclick="visorToggleFav(); this.blur();" class="btn btn-dark border border-secondary shadow d-none" style="border-radius: 50%; width: 44px; height: 44px;" title="<?= __('vis_fav_shortcut') ?>">
            <i class="bi bi-heart"></i>
        </button>

        <button type="button" id="visorBtnPub" onclick="visorTogglePub(); this.blur();" class="btn btn-dark border border-secondary shadow d-none" style="border-radius: 50%; width: 44px; height: 44px;" title="<?= __('vis_pub_shortcut') ?>">
            <i class="bi bi-globe"></i>
        </button>

        <button type="button" id="visorBtnDel" onclick="visorEliminarActual(); this.blur();" class="btn btn-dark border border-danger text-danger shadow d-none" style="border-radius: 50%; width: 44px; height: 44px;" title="<?= __('vis_del_shortcut') ?>">
            <i class="bi bi-trash3"></i>
        </button>

        <label id="visorFastDelWrap" class="d-none align-items-center gap-2 bg-dark border border-secondary rounded-pill px-3 py-1 text-light small shadow mb-0" style="cursor: pointer; user-select: none;" title="<?= __('vis_fast_del_title') ?>">
            <input type="checkbox" id="visorFastDelete" class="form-check-input m-0 border-danger" onchange="this.blur();" style="cursor: pointer;">
            <span><i class="bi bi-lightning-charge-fill text-warning me-1"></i><?= __('vis_fast_del') ?></span>
        </label>
    </div>

    <!-- Botón cerrar -->
    <button type="button" onclick="cerrarVisor()" class="btn btn-dark border border-secondary shadow-lg position-absolute top-0 end-0 m-3 m-md-4" style="z-index: 1000000; border-radius: 50%; width: 48px; height: 48px; opacity: 0.85;"><i class="bi bi-x-lg"></i></button>

    <!-- Flechas laterales (ratón) -->
    <button type="button" id="visorBtnPrev" onclick="visorNavegar(-1); this.blur();" class="btn btn-dark border border-secondary shadow-lg position-absolute top-50 start-0 translate-middle-y ms-3 d-none" style="z-index: 1000000; border-radius: 50%; width: 48px; height: 48px; opacity: 0.75;" title="<?= __('vis_prev') ?>">
        <i class="bi bi-chevron-left fs-5"></i>
    </button>
    <button type="button" id="visorBtnNext" onclick="visorNavegar(1); this.blur();" class="btn btn-dark border border-secondary shadow-lg position-absolute top-50 end-0 translate-middle-y me-3 d-none" style="z-index: 1000000; border-radius: 50%; width: 48px; height: 48px; opacity: 0.75;" title="<?= __('vis_next') ?>">
        <i class="bi bi-chevron-right fs-5"></i>
    </button>

    <!-- Leyenda inferior -->
    <div id="visorHudBottom" class="position-absolute bottom-0 start-50 translate-middle-x mb-3 text-white px-3 py-2 rounded bg-dark border border-secondary small text-center" style="opacity: 0.78; z-index: 1000000; pointer-events: none; max-width: 92vw;">
        <span class="me-2"><i class="bi bi-mouse3 me-1"></i><?= __('vis_zoom_hint') ?></span>
        <span id="visorKeysHint" class="text-info border-start border-secondary ps-2 d-none d-md-inline"><?= __('vis_keys_hint') ?></span>
    </div>

    <img id="imagenVisor" style="max-width: 95%; max-height: 95vh; object-fit: contain; border-radius: 4px; box-shadow: 0 10px 40px rgba(0,0,0,0.9); transition: transform 0.1s ease-out; cursor: grab; transform-origin: center center;" draggable="false" alt="">
    <video id="videoVisor" style="max-width: 95%; max-height: 95vh; object-fit: contain; border-radius: 4px; box-shadow: 0 10px 40px rgba(0,0,0,0.9); display: none;" controls loop autoplay></video>
</div>