<!-- ======================================================= -->
<!-- 5.8. COLOREADO NEURAL (DDColor) -->
<!-- ======================================================= -->
<div class="param-group shadow-sm border-danger mb-3" id="ddcolorBlock" style="display: none; border-color: rgba(220, 53, 69, 0.4) !important; background: rgba(220, 53, 69, 0.05);">
    <div class="d-flex justify-content-between align-items-center">
        <label class="small text-danger fw-bold mb-0">
            <i class="bi bi-palette-fill"></i> <?= __('tit_ddcolor') ?? 'COLOREADO NEURAL (DDColor)' ?>
        </label>
        <div class="form-check form-switch m-0">
            <input class="form-check-input pref-track border-danger" type="checkbox" id="toggleDDColor" name="ddcolor_enabled" value="1"
                   style="cursor: pointer;"
                   onchange="onDDColorToggleChange(this.checked)">
        </div>
    </div>

    <div id="ddcolorSubOptions" class="d-none mt-3 pt-3 border-top border-danger" style="border-color: rgba(220, 53, 69, 0.2) !important;">
        <!-- Selector de Modelo -->
        <div class="mb-3">
            <label class="form-label text-danger small fw-bold mb-1"><?= __('lbl_ddcolor_model') ?? 'Modelo de Color' ?></label>
            <select class="form-select form-select-sm bg-dark text-light border-danger pref-track" name="ddcolor_model" id="ddcolor_model">
                <option value="ddcolor_artistic.pth"><?= __('opt_ddcolor_art') ?? 'DDColor Artístico (Alta Calidad)' ?></option>
                <option value="ddcolor_paper_tiny.pth"><?= __('opt_ddcolor_tiny') ?? 'DDColor Tiny (Ultra Rápido)' ?></option>
            </select>
        </div>

        <!-- Modo Puro -->
        <div class="form-check form-switch m-0">
            <input class="form-check-input border-danger" style="cursor: pointer;" type="checkbox" id="pureDDColorToggle" onchange="if(typeof toggleDDColorPuro === 'function') toggleDDColorPuro(this.checked)">
            <label class="form-check-label small text-danger fw-bold" for="pureDDColorToggle" style="cursor: pointer;">
                <i class="bi bi-palette2 me-1"></i> <?= __('ctrl_ddcolor_puro') ?? 'Modo Puro (DDColor)' ?>
            </label>
        </div>
    </div>
</div>

<script>
    function onDDColorToggleChange(checked) {
        const sub = document.getElementById('ddcolorSubOptions');
        if (sub) sub.classList.toggle('d-none', !checked);
        if (!checked) {
            const pureEl = document.getElementById('pureDDColorToggle');
            if (pureEl && pureEl.checked) {
                pureEl.checked = false;
                if (typeof toggleDDColorPuro === 'function') toggleDDColorPuro(false);
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        setTimeout(() => {
            const dd = document.getElementById('toggleDDColor');
            if (dd) document.getElementById('ddcolorSubOptions')?.classList.toggle('d-none', !dd.checked);
        }, 120);
    });
</script>