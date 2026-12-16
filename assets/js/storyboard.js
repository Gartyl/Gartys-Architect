// ==============================================================================
// --- STORYBOARD.JS: EDITOR MULTI-TRAMO Y GUIONISTA IA (OLLAMA) ---
// ==============================================================================

const SB_STORAGE_KEY = 'garty_storyboard_state_v1';

window.storyboardState = {
    activo: false,
    unirFinal: true,
    traducirEscenas: false,
    idea: '',
    escenas: []
};

function _sbLang(key, fallback = '') {
    if (typeof window.StoryboardLang !== 'undefined' && window.StoryboardLang[key]) return window.StoryboardLang[key];
    if (typeof GartyLang !== 'undefined' && GartyLang[key]) return GartyLang[key];
    return fallback;
}

function _sbEsc(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function _sbGetFps() {
    const fpsEl = document.getElementById('videoFpsSelector');
    const val = fpsEl ? parseFloat(fpsEl.value) : 24;
    return (!isNaN(val) && val > 0) ? val : 24;
}

function _sbGetMaxFramesMotor() {
    return (typeof window.obtenerLimiteFramesVideo === 'function')
        ? window.obtenerLimiteFramesVideo()
        : 81;
}

function _sbGetDefaultFrames() {
    const maxF = _sbGetMaxFramesMotor();
    const curF = parseInt(document.getElementById('videoFramesInput')?.value) || maxF;
    return Math.max(17, Math.min(maxF, curF));
}

function _cargarStoryboardStorage() {
    try {
        const raw = localStorage.getItem(SB_STORAGE_KEY);
        if (raw) {
            const data = JSON.parse(raw);
            if (data && Array.isArray(data.escenas)) {
                window.storyboardState = {
                    activo: Boolean(data.activo),
                    unirFinal: data.unirFinal !== false,
                    traducirEscenas: Boolean(data.traducirEscenas),
                    idea: String(data.idea || ''),
                    escenas: data.escenas
                };
            }
        }
    } catch (e) {}
}

window.guardarEstadoStoryboard = function() {
    const concatEl = document.getElementById('sbConcatFinalCheck');
    const transEl  = document.getElementById('sbAutoTranslateCheck');
    const ideaEl   = document.getElementById('sbIdeaInput');
    if (concatEl) window.storyboardState.unirFinal = concatEl.checked;
    if (transEl)  window.storyboardState.traducirEscenas = transEl.checked;
    if (ideaEl)   window.storyboardState.idea = ideaEl.value;

    try {
        localStorage.setItem(SB_STORAGE_KEY, JSON.stringify(window.storyboardState));
    } catch (e) {}
    actualizarIndicadorStoryboard();
};

window.actualizarIndicadorStoryboard = function() {
    const toggle = document.getElementById('storyboardActiveToggle');
    const badge  = document.getElementById('storyboardSummaryBadge');
    const validas = (window.storyboardState.escenas || []).filter(s => (s.prompt || '').trim() !== '');
    const fps = _sbGetFps();
    const totalFrames = validas.reduce((acc, s) => acc + (parseInt(s.frames) || _sbGetDefaultFrames()), 0);
    const totalSec = (totalFrames / fps).toFixed(1);

    if (toggle) toggle.checked = Boolean(window.storyboardState.activo && validas.length > 0);
    if (badge) {
        if (validas.length > 0) {
            badge.classList.remove('d-none');
            badge.textContent = `${validas.length} ${_sbLang('vid_sb_badge_short', 'esc.')} · ~${totalSec}s`;
            badge.className = window.storyboardState.activo
                ? 'badge bg-warning text-dark fw-bold'
                : 'badge bg-dark border border-secondary text-secondary';
        } else {
            badge.classList.add('d-none');
        }
    }

    const statsEl = document.getElementById('sbTotalStats');
    if (statsEl) {
        statsEl.textContent = `${validas.length} ${_sbLang('vid_sb_stats_valid', 'escenas válidas')} · ${totalFrames} frames (~${totalSec}s @ ${fps} fps)`;
    }

    const limEl = document.getElementById('sbLimitLabel');
    if (limEl) {
        limEl.textContent = `${_sbLang('vid_sb_limit_prefix', 'Tope motor')}: ${_sbGetMaxFramesMotor()}f`;
    }
};

window.toggleStoryboardActivo = function(checked) {
    const validas = (window.storyboardState.escenas || []).filter(s => (s.prompt || '').trim() !== '');
    if (checked && validas.length === 0) {
        window.storyboardState.activo = false;
        abrirModalStoryboard();
        return;
    }
    window.storyboardState.activo = Boolean(checked);
    guardarEstadoStoryboard();
};

window.abrirModalStoryboard = function() {
    const modalEl = document.getElementById('modalStoryboard');
    if (!modalEl || typeof bootstrap === 'undefined') return;

    const ideaInput = document.getElementById('sbIdeaInput');
    const mainDesc  = document.getElementById('descripcion')?.value?.trim() || '';
    if (ideaInput && !ideaInput.value.trim()) {
        ideaInput.value = window.storyboardState.idea || mainDesc;
    }

    const concatEl = document.getElementById('sbConcatFinalCheck');
    const transEl  = document.getElementById('sbAutoTranslateCheck');
    if (concatEl) concatEl.checked = window.storyboardState.unirFinal !== false;
    if (transEl)  transEl.checked  = Boolean(window.storyboardState.traducirEscenas);

    if (!window.storyboardState.escenas || window.storyboardState.escenas.length === 0) {
        const defF = _sbGetDefaultFrames();
        const pref = _sbLang('vid_sb_scene_prefix', 'Escena');
        window.storyboardState.escenas = [
            { titulo: `${pref} 1`, prompt: mainDesc, frames: defF },
            { titulo: `${pref} 2`, prompt: '', frames: defF }
        ];
    }

    renderizarEscenasStoryboard();
    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();
};

window.renderizarEscenasStoryboard = function() {
    const listEl = document.getElementById('storyboardScenesList');
    if (!listEl) return;

    const maxF = _sbGetMaxFramesMotor();
    const fps  = _sbGetFps();
    const escenas = window.storyboardState.escenas || [];
    const pref = _sbLang('vid_sb_scene_prefix', 'Escena');

    if (escenas.length === 0) {
        listEl.innerHTML = `<div class="text-center text-secondary py-4 border border-secondary border-dashed rounded">${_sbLang('vid_sb_empty_list', 'Pulsa <strong>Añadir Escena</strong> o usa el <strong>Guionista IA</strong> para empezar.')}</div>`;
        actualizarIndicadorStoryboard();
        return;
    }

    const framesTip = _sbLang('vid_sb_frames_title', 'Fotogramas de esta escena (máx. recomendado {max}f)').replace(/\{max\}/g, maxF);
    const overWarn  = _sbLang('vid_sb_overcap_warn', 'Supera el tope seguro del motor ({max}f); se limitará a {max}f al renderizar.').replace(/\{max\}/g, maxF);

    listEl.innerHTML = escenas.map((esc, idx) => {
        const fr = parseInt(esc.frames) || _sbGetDefaultFrames();
        const sec = (fr / fps).toFixed(1);
        const overCap = fr > maxF;
        const promptPh = _sbLang('vid_sb_ph_prompt', 'Describe la acción, cámara e iluminación de la escena {n}...').replace(/\{n\}/g, idx + 1);

        return `
        <div class="card bg-black bg-opacity-50 border ${overCap ? 'border-danger' : 'border-secondary'} shadow-sm">
            <div class="card-body p-2">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="d-flex align-items-center gap-2 flex-grow-1" style="min-width: 200px;">
                        <span class="badge bg-warning text-dark fw-bold">#${idx + 1}</span>
                        <input type="text" class="form-control form-control-sm bg-dark text-light border-secondary"
                               value="${_sbEsc(esc.titulo || (pref + ' ' + (idx + 1)))}"
                               placeholder="${_sbEsc(_sbLang('vid_sb_ph_title', 'Título corto...'))}"
                               oninput="actualizarCampoEscenaSB(${idx}, 'titulo', this.value)">
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <div class="input-group input-group-sm" style="width: 155px;" title="${_sbEsc(framesTip)}">
                            <span class="input-group-text bg-dark border-secondary text-info py-0 px-2" style="font-size:0.75rem;">${sec}s</span>
                            <input type="number" class="form-control form-control-sm bg-dark text-light ${overCap ? 'border-danger text-danger' : 'border-secondary'}"
                                   min="17" max="${Math.max(maxF, 360)}" step="1" value="${fr}"
                                   oninput="actualizarCampoEscenaSB(${idx}, 'frames', parseInt(this.value) || ${maxF}); this.previousElementSibling.textContent = ((parseInt(this.value) || ${maxF}) / ${fps}).toFixed(1) + 's';">
                            <span class="input-group-text bg-dark border-secondary text-secondary py-0 px-1" style="font-size:0.72rem;">f</span>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="moverEscenaStoryboard(${idx}, -1)" ${idx === 0 ? 'disabled' : ''} title="${_sbEsc(_sbLang('vid_sb_btn_up', 'Subir'))}"><i class="bi bi-arrow-up"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="moverEscenaStoryboard(${idx}, 1)" ${idx === escenas.length - 1 ? 'disabled' : ''} title="${_sbEsc(_sbLang('vid_sb_btn_down', 'Bajar'))}"><i class="bi bi-arrow-down"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="eliminarEscenaStoryboard(${idx})" title="${_sbEsc(_sbLang('vid_sb_btn_del', 'Eliminar'))}"><i class="bi bi-trash3"></i></button>
                    </div>
                </div>
                <textarea class="form-control form-control-sm bg-dark text-light border-secondary" rows="2"
                          placeholder="${_sbEsc(promptPh)}"
                          oninput="actualizarCampoEscenaSB(${idx}, 'prompt', this.value)">${_sbEsc(esc.prompt || '')}</textarea>
                ${overCap ? `<div class="text-danger mt-1" style="font-size:0.73rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i>${_sbEsc(overWarn)}</div>` : ''}
            </div>
        </div>`;
    }).join('');

    actualizarIndicadorStoryboard();
};

window.actualizarCampoEscenaSB = function(idx, campo, valor) {
    if (!window.storyboardState.escenas[idx]) return;
    window.storyboardState.escenas[idx][campo] = valor;
    guardarEstadoStoryboard();
};

window.agregarEscenaStoryboard = function(datos = null) {
    const num = (window.storyboardState.escenas?.length || 0) + 1;
    const pref = _sbLang('vid_sb_scene_prefix', 'Escena');
    window.storyboardState.escenas.push({
        titulo: datos?.titulo || `${pref} ${num}`,
        prompt: datos?.prompt || '',
        frames: datos?.frames || _sbGetDefaultFrames()
    });
    guardarEstadoStoryboard();
    renderizarEscenasStoryboard();
};

window.eliminarEscenaStoryboard = function(idx) {
    window.storyboardState.escenas.splice(idx, 1);
    guardarEstadoStoryboard();
    renderizarEscenasStoryboard();
};

window.moverEscenaStoryboard = function(idx, delta) {
    const arr = window.storyboardState.escenas;
    const dest = idx + delta;
    if (dest < 0 || dest >= arr.length) return;
    const tmp = arr[idx];
    arr[idx] = arr[dest];
    arr[dest] = tmp;
    guardarEstadoStoryboard();
    renderizarEscenasStoryboard();
};

window.ajustarFramesStoryboardAlMotor = function() {
    const maxF = _sbGetMaxFramesMotor();
    (window.storyboardState.escenas || []).forEach(s => { s.frames = maxF; });
    guardarEstadoStoryboard();
    renderizarEscenasStoryboard();
};

window.limpiarStoryboard = function() {
    window.storyboardState.escenas = [];
    window.storyboardState.activo = false;
    guardarEstadoStoryboard();
    renderizarEscenasStoryboard();
};

window.generarGuionStoryboardIA = async function() {
    const ideaEl = document.getElementById('sbIdeaInput');
    const numEl  = document.getElementById('sbNumScenes');
    const btn    = document.getElementById('btnGenerarGuionSB');
    const idea   = (ideaEl?.value || '').trim();

    if (!idea) {
        if (typeof SwalDark !== 'undefined') {
            SwalDark.fire({
                icon: 'info',
                title: _sbLang('vid_sb_err_empty_idea_tit', 'Idea vacía'),
                text: _sbLang('vid_sb_err_empty_idea_txt', 'Escribe primero la idea general de la secuencia.')
            });
        }
        return;
    }

    const origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> ${_sbEsc(_sbLang('vid_sb_ai_loading', 'Guionizando...'))}`;
    }

    try {
        const fd = new FormData();
        fd.append('action', 'generar_storyboard');
        fd.append('idea', idea);
        fd.append('num_escenas', numEl ? numEl.value : '3');

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        if (!Array.isArray(data.escenas) || data.escenas.length === 0) {
            throw new Error(_sbLang('vid_sb_err_ai_empty', 'Ollama no devolvió escenas utilizables.'));
        }

        const defF = _sbGetDefaultFrames();
        const pref = _sbLang('vid_sb_scene_prefix', 'Escena');
        window.storyboardState.idea = idea;
        window.storyboardState.escenas = data.escenas.map((e, i) => ({
            titulo: e.titulo || `${pref} ${i + 1}`,
            prompt: e.prompt || '',
            frames: defF
        }));
        window.storyboardState.activo = true;
        guardarEstadoStoryboard();
        renderizarEscenasStoryboard();
    } catch (err) {
        if (typeof SwalDark !== 'undefined') {
            SwalDark.fire({ icon: 'error', title: _sbLang('vid_sb_err_ai_tit', 'Error del Guionista IA'), text: err.message });
        } else {
            alert(err.message);
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
};

window.guardarYCerrarStoryboard = function(lanzarAhora = false) {
    const validas = (window.storyboardState.escenas || []).filter(s => (s.prompt || '').trim() !== '');
    if (validas.length === 0) {
        if (typeof SwalDark !== 'undefined') {
            SwalDark.fire({
                icon: 'warning',
                title: _sbLang('vid_sb_err_empty_sb_tit', 'Storyboard vacío'),
                text: _sbLang('vid_sb_err_empty_sb_txt', 'Añade al menos una escena con prompt.')
            });
        }
        return;
    }

    window.storyboardState.activo = true;
    guardarEstadoStoryboard();

    const descEl = document.getElementById('descripcion');
    if (descEl && !descEl.value.trim()) {
        descEl.value = validas[0].prompt;
    }

    const modalEl = document.getElementById('modalStoryboard');
    const modal = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
    if (modal) modal.hide();

    if (lanzarAhora && typeof runGpu === 'function') {
        setTimeout(() => runGpu('directo'), 200);
    }
};

window.obtenerConfigStoryboardActiva = function() {
    if (!window.storyboardState.activo) return null;
    const pref = _sbLang('vid_sb_scene_prefix', 'Escena');
    const validas = (window.storyboardState.escenas || [])
        .filter(s => (s.prompt || '').trim() !== '')
        .map((s, idx) => ({
            titulo: (s.titulo || `${pref} ${idx + 1}`).trim(),
            prompt: s.prompt.trim(),
            frames: parseInt(s.frames) || _sbGetDefaultFrames()
        }));
    if (validas.length === 0) return null;
    return {
        escenas: validas,
        unirFinal: window.storyboardState.unirFinal !== false,
        traducirEscenas: Boolean(window.storyboardState.traducirEscenas)
    };
};

document.addEventListener('DOMContentLoaded', () => {
    _cargarStoryboardStorage();
    setTimeout(actualizarIndicadorStoryboard, 400);
});