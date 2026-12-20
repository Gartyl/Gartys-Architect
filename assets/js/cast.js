// ==============================================================================
// --- CAST.JS: GESTOR UNIFICADO DE FICHAS DE PERSONAJE (CAST) ---
// ==============================================================================

window.castPersonajes = [];
let castAvatarNewB64 = '';
let castAvatarRemoved = false;
let castExistingRefs = [];
let castNewRefsB64 = [];
let castCatalogCache = { loras: [], refmods: [] };

function _cLang(key, fallback = '') {
    if (typeof window.CastLang !== 'undefined' && window.CastLang[key]) return window.CastLang[key];
    if (typeof GartyLang !== 'undefined' && GartyLang[key]) return GartyLang[key];
    return fallback;
}

function _escCast(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function _redimensionarImagenCast(file, maxDim = 1280, quality = 0.88) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onerror = () => reject(new Error('File read error'));
        reader.onload = (e) => {
            const img = new Image();
            img.onerror = () => reject(new Error('Invalid image'));
            img.onload = () => {
                let w = img.width, h = img.height;
                if (w > h && w > maxDim) { h = Math.round(h * (maxDim / w)); w = maxDim; }
                else if (h >= w && h > maxDim) { w = Math.round(w * (maxDim / h)); h = maxDim; }
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                resolve(canvas.toDataURL('image/jpeg', quality));
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });
}

async function _obtenerCatalogoLorasYRefmods() {
    let loras = (typeof loadedLoras !== 'undefined' && Array.isArray(loadedLoras)) ? loadedLoras : [];
    let refmods = (typeof loadedRefMods !== 'undefined' && Array.isArray(loadedRefMods)) ? loadedRefMods : [];

    // Respaldo: si aún no se han cargado en memoria, los pedimos directamente al backend
    if (loras.length === 0 && refmods.length === 0) {
        try {
            const fd = new FormData();
            fd.append('action', 'get_loras');
            const res = await fetch('procesar.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (Array.isArray(data.loras)) loras = data.loras;
            if (Array.isArray(data.refmods)) refmods = data.refmods;
        } catch (e) {}
    }

    const normLoras = Array.from(new Set(
        loras.map(x => typeof x === 'string' ? x : (x?.filename || x?.name || '')).filter(Boolean)
    ));
    const normRefmods = Array.from(new Set(
        refmods.map(x => typeof x === 'string' ? x : (x?.filename || x?.name || '')).filter(Boolean)
    ));

    castCatalogCache = { loras: normLoras, refmods: normRefmods };
    return castCatalogCache;
}

function _construirOpcionesLoraRefmodHtml(selectedValue = '') {
    const noneTxt = _escCast(_cLang('cast_opt_none', '-- Ninguno --'));
    const rootLbl = _cLang('cast_grp_root', 'General / Raíz');
    const refLbl  = _cLang('cast_grp_refmods', 'MiniMax RefMods');
    let html = `<option value="">${noneTxt}</option>`;

    // 1. Grupo de RefMods de MiniMax (arriba para acceso rápido)
    if (castCatalogCache.refmods.length > 0) {
        const sortedRefs = [...castCatalogCache.refmods].sort((a, b) => a.localeCompare(b));
        html += `<optgroup label="⚡ ${_escCast(refLbl)}">`;
        sortedRefs.forEach(rm => {
            const val = 'REFMOD::' + rm;
            const clean = rm.split(/[\\/]/).pop();
            const sel = (val === selectedValue) ? ' selected' : '';
            html += `<option value="${_escCast(val)}"${sel}>⚡ ${_escCast(clean)}</option>`;
        });
        html += `</optgroup>`;
    }

    // 2. Todos los LoRAs agrupados por subcarpeta
    const grupos = {};
    castCatalogCache.loras.forEach(ruta => {
        const norm = ruta.replace(/\\/g, '/');
        const parts = norm.split('/');
        const clean = parts.pop();
        const carpeta = parts.length > 0 ? parts.join(' / ') : rootLbl;
        if (!grupos[carpeta]) grupos[carpeta] = [];
        grupos[carpeta].push({ ruta, clean });
    });

    Object.keys(grupos).sort((a, b) => a.localeCompare(b)).forEach(carpeta => {
        html += `<optgroup label="📁 ${_escCast(carpeta)}">`;
        grupos[carpeta].sort((a, b) => a.clean.localeCompare(b.clean)).forEach(item => {
            const sel = (item.ruta === selectedValue) ? ' selected' : '';
            html += `<option value="${_escCast(item.ruta)}"${sel}>${_escCast(item.clean)}</option>`;
        });
        html += `</optgroup>`;
    });

    // 3. Si la ficha tiene un valor que ya no está en disco, lo preservamos para no perderlo al editar
    if (selectedValue) {
        const existe = (selectedValue.startsWith('REFMOD::')
            ? castCatalogCache.refmods.includes(selectedValue.slice(8))
            : castCatalogCache.loras.includes(selectedValue));
        if (!existe) {
            const cleanMiss = selectedValue.replace(/^REFMOD::/, '').split(/[\\/]/).pop();
            html += `<option value="${_escCast(selectedValue)}" selected>${_escCast(cleanMiss)}</option>`;
        }
    }

    return html;
}

window.agregarFilaLoraCast = function(item = null) {
    const wrapper = document.getElementById('castLorasWrapper');
    if (!wrapper) return;

    const val = item && item.name
        ? (item.type === 'refmod' ? 'REFMOD::' + item.name : item.name)
        : '';
    const peso = item && item.weight !== undefined
        ? Number(item.weight).toFixed(2)
        : (item && item.type === 'refmod' ? '1.00' : '0.80');

    const row = document.createElement('div');
    row.className = 'd-flex align-items-center gap-2 cast-lora-row';
    row.innerHTML = `
        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="this.closest('.cast-lora-row').remove()" title="${_escCast(_cLang('btn_quitar', 'Quitar'))}">
            <i class="bi bi-x"></i>
        </button>
        <select class="form-select form-select-sm bg-dark text-light border-secondary cast-lora-select flex-grow-1">
            ${_construirOpcionesLoraRefmodHtml(val)}
        </select>
        <input type="number" class="form-control form-control-sm bg-dark text-light border-secondary cast-lora-weight" style="width: 82px;" value="${peso}" min="-5.0" max="5.0" step="0.05">
    `;

    const selEl = row.querySelector('.cast-lora-select');
    const wEl   = row.querySelector('.cast-lora-weight');
    wEl.addEventListener('input', () => { wEl.dataset.edited = '1'; });
    selEl.addEventListener('change', () => {
        if (wEl.dataset.edited !== '1') {
            wEl.value = selEl.value.startsWith('REFMOD::') ? '1.00' : '0.80';
        }
    });

    wrapper.appendChild(row);
};

window.abrirModalCast = async function() {
    const modalEl = document.getElementById('modalCast');
    if (!modalEl || typeof bootstrap === 'undefined') return;
    ocultarFormularioCast();
    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();
    await cargarListaCast();
};

window.cargarListaCast = async function() {
    const grid = document.getElementById('castCardsGrid');
    if (grid) {
        grid.innerHTML = `<div class="col-12 text-center py-4 text-info"><span class="spinner-border spinner-border-sm me-2"></span></div>`;
    }
    try {
        const fd = new FormData();
        fd.append('action', 'obtener_cast');
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        window.castPersonajes = Array.isArray(data.personajes) ? data.personajes : [];
        renderizarGridCast();
    } catch (e) {
        if (grid) grid.innerHTML = `<div class="col-12 text-center text-danger py-3">${_escCast(e.message)}</div>`;
    }
};

window.renderizarGridCast = function() {
    const grid = document.getElementById('castCardsGrid');
    if (!grid) return;

    const q = (document.getElementById('castSearchInput')?.value || '').trim().toLowerCase();
    const lista = window.castPersonajes.filter(p => {
        if (!q) return true;
        return (p.nombre || '').toLowerCase().includes(q) || (p.trigger_prompt || '').toLowerCase().includes(q);
    });

    if (lista.length === 0) {
        grid.innerHTML = `<div class="col-12 text-center text-secondary py-5"><i class="bi bi-people fs-1 d-block mb-2 opacity-50"></i>${_escCast(_cLang('cast_empty'))}</div>`;
        return;
    }

    grid.innerHTML = lista.map(p => {
        const thumbFile = p.avatar_path || (p.ref_images && p.ref_images[0]) || '';
        const thumbHtml = thumbFile
            ? `<img src="cast/${encodeURIComponent(thumbFile)}" class="w-100 h-100" style="object-fit: cover;">`
            : `<i class="bi bi-person-circle text-secondary" style="font-size: 3rem;"></i>`;

        const lorasArr = Array.isArray(p.loras) ? p.loras : [];
        const numLoras = lorasArr.filter(x => x.type !== 'refmod').length;
        const numRefmods = lorasArr.filter(x => x.type === 'refmod').length;

        const bStyle = 'style="font-size: 0.7rem;"';
        const badges = [];
        if (p.trigger_prompt) badges.push(`<span class="badge bg-secondary" ${bStyle}>${_escCast(_cLang('cast_tag_trigger', 'Trigger'))}</span>`);
        if (p.reactor_face)   badges.push(`<span class="badge bg-warning text-dark" ${bStyle}><i class="bi bi-person-bounding-box me-1"></i>${_escCast(_cLang('cast_tag_reactor', 'ReActor'))}</span>`);
        if (numLoras > 0)     badges.push(`<span class="badge bg-success" ${bStyle}><i class="bi bi-layers me-1"></i>${numLoras > 1 ? numLoras + ' ' : ''}${_escCast(_cLang('cast_tag_lora', 'LoRA'))}</span>`);
        if (numRefmods > 0)   badges.push(`<span class="badge text-light" style="background-color:#6f42c1; font-size: 0.7rem;"><i class="bi bi-lightning-fill me-1"></i>${numRefmods > 1 ? numRefmods + ' ' : ''}${_escCast(_cLang('cast_tag_refmod', 'RefMod'))}</span>`);
        if (p.ref_images && p.ref_images.length > 0) badges.push(`<span class="badge bg-info text-dark" ${bStyle}><i class="bi bi-images me-1"></i>${p.ref_images.length} ${_escCast(_cLang('cast_tag_refs', 'Refs'))}</span>`);
        if (p.voice_file)     badges.push(`<span class="badge bg-primary" ${bStyle}><i class="bi bi-mic-fill me-1"></i>${_escCast(_cLang('cast_tag_voice', 'Voz'))}</span>`);

        const triggerPreview = p.trigger_prompt
            ? `<div class="small text-secondary text-truncate mb-2" style="max-width: 100%;" title="${_escCast(p.trigger_prompt)}">${_escCast(p.trigger_prompt)}</div>`
            : '';

        return `
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card bg-black bg-opacity-50 border border-secondary h-100 shadow-sm overflow-hidden">
                <div class="card-body d-flex flex-column p-3">
                    <div class="d-flex gap-3 align-items-start mb-2">
                        <div class="rounded border border-info overflow-hidden d-flex align-items-center justify-content-center bg-dark flex-shrink-0" style="width: 72px; height: 72px;">
                            ${thumbHtml}
                        </div>
                        <div class="flex-grow-1" style="min-width: 0;">
                            <h6 class="text-light fw-bold text-truncate mb-1" title="${_escCast(p.nombre)}">${_escCast(p.nombre)}</h6>
                            <div class="d-flex flex-wrap gap-1">${badges.join('')}</div>
                        </div>
                    </div>
                    ${triggerPreview}
                    <div class="mt-auto pt-2 border-top border-secondary d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-info text-dark fw-bold flex-grow-1" onclick="aplicarPersonajeCast(${p.id})">
                            <i class="bi bi-magic me-1"></i>${_escCast(_cLang('cast_btn_apply', 'Aplicar'))}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-warning" onclick="mostrarFormularioCast(${p.id})" title="${_escCast(_cLang('cast_btn_edit', 'Editar'))}">
                            <i class="bi bi-pencil-fill"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="eliminarPersonajeCast(${p.id})" title="${_escCast(_cLang('cast_btn_delete', 'Eliminar'))}">
                            <i class="bi bi-trash3-fill"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>`;
    }).join('');
};

async function _poblarSelectoresCast(valores = {}) {
    const noneTxt = _cLang('cast_opt_none', '-- Ninguno --');

    // 1. Rostros ReActor
    if (typeof cargarRostrosGuardados === 'function') {
        await cargarRostrosGuardados();
    }
    const selReacSrc = document.getElementById('reactorSavedFaces');
    const selReacDst = document.getElementById('castReactorFace');
    if (selReacDst) {
        selReacDst.innerHTML = `<option value="">${_escCast(noneTxt)}</option>`;
        if (selReacSrc) {
            Array.from(selReacSrc.options).forEach(opt => {
                if (opt.value) selReacDst.add(new Option(opt.text, opt.value));
            });
        }
        if (valores.reactor_face && !Array.from(selReacDst.options).some(o => o.value === valores.reactor_face)) {
            selReacDst.add(new Option(valores.reactor_face, valores.reactor_face));
        }
        selReacDst.value = valores.reactor_face || '';
    }

    // 2. Voces Audio Pro
    if (typeof window.cargarVocesGuardadas === 'function') {
        const selVozCheck = document.getElementById('ttsSavedVoices');
        if (selVozCheck && selVozCheck.options.length <= 1) {
            await window.cargarVocesGuardadas();
        }
    }
    const selVozSrc = document.getElementById('ttsSavedVoices');
    const selVozDst = document.getElementById('castVoiceFile');
    if (selVozDst) {
        selVozDst.innerHTML = `<option value="">${_escCast(noneTxt)}</option>`;
        if (selVozSrc) {
            Array.from(selVozSrc.options).forEach(opt => {
                if (opt.value) selVozDst.add(new Option(opt.text, opt.value));
            });
        }
        if (valores.voice_file && !Array.from(selVozDst.options).some(o => o.value === valores.voice_file)) {
            selVozDst.add(new Option(valores.voice_file, valores.voice_file));
        }
        selVozDst.value = valores.voice_file || '';
    }

    // 3. Catálogo completo de LoRAs (por carpeta) y RefMods de MiniMax
    await _obtenerCatalogoLorasYRefmods();
    const wrapper = document.getElementById('castLorasWrapper');
    if (wrapper) {
        wrapper.innerHTML = '';
        const lista = Array.isArray(valores.loras) ? valores.loras : [];
        if (lista.length > 0) {
            lista.forEach(item => agregarFilaLoraCast(item));
        } else {
            agregarFilaLoraCast();
        }
    }
}

window.mostrarFormularioCast = async function(id = 0) {
    const p = id > 0 ? window.castPersonajes.find(x => x.id === id) : null;

    document.getElementById('castEditId').value = p ? p.id : 0;
    document.getElementById('castFormHeading').textContent = p
        ? _cLang('cast_form_edit', 'Editar ficha de personaje')
        : _cLang('cast_form_new', 'Nueva ficha de personaje');
    document.getElementById('castNombre').value = p ? (p.nombre || '') : '';
    document.getElementById('castTrigger').value = p ? (p.trigger_prompt || '') : '';

    castAvatarNewB64 = '';
    castAvatarRemoved = false;
    document.getElementById('castAvatarInput').value = '';
    _pintarAvatarForm(p && p.avatar_path ? `cast/${encodeURIComponent(p.avatar_path)}` : '');

    castExistingRefs = p && Array.isArray(p.ref_images) ? [...p.ref_images] : [];
    castNewRefsB64 = [];
    document.getElementById('castRefsInput').value = '';
    renderizarRefsFormCast();

    await _poblarSelectoresCast(p || {});

    document.getElementById('castListView').classList.add('d-none');
    document.getElementById('castFormView').classList.remove('d-none');
};

window.ocultarFormularioCast = function() {
    document.getElementById('castFormView')?.classList.add('d-none');
    document.getElementById('castListView')?.classList.remove('d-none');
};

function _pintarAvatarForm(src) {
    const img = document.getElementById('castAvatarPreview');
    const ph  = document.getElementById('castAvatarPlaceholder');
    const btn = document.getElementById('castBtnClearAvatar');
    if (src) {
        img.src = src;
        img.classList.remove('d-none');
        ph.classList.add('d-none');
        btn.classList.remove('d-none');
    } else {
        img.removeAttribute('src');
        img.classList.add('d-none');
        ph.classList.remove('d-none');
        btn.classList.add('d-none');
    }
}

window.limpiarAvatarCast = function() {
    castAvatarNewB64 = '';
    castAvatarRemoved = true;
    const inp = document.getElementById('castAvatarInput');
    if (inp) inp.value = '';
    _pintarAvatarForm('');
};

function renderizarRefsFormCast() {
    const grid = document.getElementById('castRefsPreviewGrid');
    if (!grid) return;
    const txtQuitar = _escCast(_cLang('btn_quitar', 'Quitar'));
    let html = '';

    castExistingRefs.forEach((fname, idx) => {
        html += `
        <div class="position-relative" style="width: 68px; height: 68px;">
            <img src="cast/${encodeURIComponent(fname)}" class="rounded border border-info w-100 h-100" style="object-fit: cover;">
            <button type="button" class="btn btn-danger position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center border border-dark" style="width: 20px; height: 20px; font-size: 10px;" onclick="quitarRefCast('existing', ${idx})" title="${txtQuitar}"><i class="bi bi-x-lg"></i></button>
        </div>`;
    });

    castNewRefsB64.forEach((b64, idx) => {
        html += `
        <div class="position-relative" style="width: 68px; height: 68px;">
            <img src="${b64}" class="rounded border border-success w-100 h-100" style="object-fit: cover;">
            <button type="button" class="btn btn-danger position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center border border-dark" style="width: 20px; height: 20px; font-size: 10px;" onclick="quitarRefCast('new', ${idx})" title="${txtQuitar}"><i class="bi bi-x-lg"></i></button>
        </div>`;
    });

    grid.innerHTML = html;
}

window.quitarRefCast = function(tipo, idx) {
    if (tipo === 'existing') castExistingRefs.splice(idx, 1);
    else castNewRefsB64.splice(idx, 1);
    renderizarRefsFormCast();
};

window.guardarPersonajeCast = async function() {
    const nombre = (document.getElementById('castNombre')?.value || '').trim();
    if (!nombre) {
        SwalDark.fire({ icon: 'warning', title: _cLang('swal_err_title', 'Error'), text: _cLang('cast_err_no_name') });
        return;
    }

    const lorasPayload = [];
    document.querySelectorAll('#castLorasWrapper .cast-lora-row').forEach(row => {
        const rawVal = row.querySelector('.cast-lora-select')?.value || '';
        const wVal = parseFloat(row.querySelector('.cast-lora-weight')?.value || '0.80');
        if (!rawVal) return;
        if (rawVal.startsWith('REFMOD::')) {
            lorasPayload.push({ type: 'refmod', name: rawVal.slice(8), weight: isNaN(wVal) ? 1.00 : wVal });
        } else {
            lorasPayload.push({ type: 'lora', name: rawVal, weight: isNaN(wVal) ? 0.80 : wVal });
        }
    });

    const btn = document.getElementById('btnGuardarCast');
    const oldHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span>${_escCast(_cLang('btn_saving', 'Guardando...'))}`;

    try {
        const fd = new FormData();
        fd.append('action', 'guardar_cast');
        fd.append('id', document.getElementById('castEditId').value || '0');
        fd.append('nombre', nombre);
        fd.append('trigger_prompt', document.getElementById('castTrigger').value.trim());
        fd.append('reactor_face', document.getElementById('castReactorFace').value);
        fd.append('loras_json', JSON.stringify(lorasPayload));
        fd.append('voice_file', document.getElementById('castVoiceFile').value);
        fd.append('remove_avatar', castAvatarRemoved ? '1' : '0');
        if (castAvatarNewB64) fd.append('avatar_base64', castAvatarNewB64);
        fd.append('existing_refs', JSON.stringify(castExistingRefs));
        fd.append('new_refs', JSON.stringify(castNewRefsB64));

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        SwalDark.fire({ toast: true, position: 'top-end', icon: 'success', title: _cLang('cast_msg_saved'), showConfirmButton: false, timer: 2000 });
        await cargarListaCast();
        ocultarFormularioCast();
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: _cLang('swal_err_title', 'Error'), text: e.message });
    } finally {
        btn.disabled = false;
        btn.innerHTML = oldHtml;
    }
};

window.eliminarPersonajeCast = async function(id) {
    const p = window.castPersonajes.find(x => x.id === id);
    if (!p) return;

    const txtConfirm = _cLang('cast_del_confirm_txt', 'Se borrará la ficha de "{name}".').replace('{name}', p.nombre);
    const conf = await SwalDark.fire({
        icon: 'warning',
        title: _cLang('cast_del_confirm_tit', '¿Eliminar personaje?'),
        text: txtConfirm,
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#495057',
        confirmButtonText: _cLang('btn_yes_delete', 'Sí, eliminar'),
        cancelButtonText: _cLang('btn_cancelar', 'Cancelar')
    });
    if (!conf.isConfirmed) return;

    try {
        const fd = new FormData();
        fd.append('action', 'eliminar_cast');
        fd.append('id', id);
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        window.castPersonajes = window.castPersonajes.filter(x => x.id !== id);
        renderizarGridCast();
        SwalDark.fire({ toast: true, position: 'top-end', icon: 'success', title: _cLang('cast_msg_deleted'), showConfirmButton: false, timer: 1800 });
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: _cLang('swal_err_title', 'Error'), text: e.message });
    }
};

window.aplicarPersonajeCast = async function(id) {
    const p = window.castPersonajes.find(x => x.id === id);
    if (!p) return;

    const selCat = document.getElementById('selector')?.value || '';
    const isVideo = (selCat === '[VIDEO]');
    const aplicados = [];
    const avisos = [];

    const abrirPanelSwitch = (toggleEl, uiEl) => {
        if (toggleEl && !toggleEl.checked) {
            toggleEl.checked = true;
            toggleEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (uiEl) uiEl.classList.remove('d-none');
    };

    const cerrarPanelSwitch = (toggleEl, uiEl) => {
        if (toggleEl && toggleEl.checked) {
            toggleEl.checked = false;
            toggleEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (uiEl) uiEl.classList.add('d-none');
    };

    // 0. Detectar qué piezas de la ficha son aplicables al modo y motor actuales
    const hasTrigger = Boolean(p.trigger_prompt && p.trigger_prompt.trim() !== '');

    const lorasLista = Array.isArray(p.loras) ? p.loras : [];
    const soloLoras = lorasLista.filter(x => x.type !== 'refmod');
    const soloRefmods = lorasLista.filter(x => x.type === 'refmod');

    const refmodCont = document.getElementById('refmodContainer');
    const refmodToggle = document.getElementById('refmodToggle');
    const refmodUI = document.getElementById('refmodUI');
    const canRefmod = Boolean(soloRefmods.length > 0 && refmodCont && refmodCont.style.display !== 'none' && refmodToggle);

    const loraContainer = document.getElementById('loraContainer');
    const loraToggle = document.getElementById('loraToggle');
    const loraUI = document.getElementById('loraUI');
    let compatibleLoras = [];
    if (soloLoras.length > 0 && loraContainer && loraContainer.style.display !== 'none') {
        const disponibles = (typeof filteredLoras !== 'undefined' && Array.isArray(filteredLoras)) ? filteredLoras : [];
        const firstSel = document.querySelector('.lora-row .lora-selector');
        compatibleLoras = soloLoras.filter(item =>
            disponibles.includes(item.name) ||
            (firstSel && Array.from(firstSel.options).some(o => o.value === item.name))
        );
    }
    const canLora = compatibleLoras.length > 0;

    const multiWrap = document.getElementById('multiInputWrapper');
    const canRefs = Boolean(Array.isArray(p.ref_images) && p.ref_images.length > 0 && multiWrap && multiWrap.style.display !== 'none');

    const reactorBlock = document.getElementById('reactorBlock');
    const reactorToggle = document.getElementById('reactorToggle');
    const reactorUI = document.getElementById('reactorUI');
    let canReactor = false;
    if (p.reactor_face && reactorBlock && reactorBlock.style.display !== 'none' && reactorToggle) {
        if (typeof cargarRostrosGuardados === 'function') await cargarRostrosGuardados();
        const selFaceCheck = document.getElementById('reactorSavedFaces');
        if (selFaceCheck && Array.from(selFaceCheck.options).some(o => o.value === p.reactor_face)) {
            canReactor = true;
        }
    }

    const audioToggle = document.getElementById('audioToggle');
    const audioBlock = audioToggle ? (audioToggle.closest('[id$="Block"], [id$="Container"]') || audioToggle.parentElement) : null;
    let canVoice = false;
    if (p.voice_file && audioToggle && (!audioBlock || audioBlock.style.display !== 'none')) {
        if (typeof window.cargarVocesGuardadas === 'function') {
            const selVozCheck = document.getElementById('ttsSavedVoices');
            if (selVozCheck && selVozCheck.options.length <= 1) await window.cargarVocesGuardadas();
        }
        const selVozCheck = document.getElementById('ttsSavedVoices');
        if (selVozCheck && Array.from(selVozCheck.options).some(o => o.value === p.voice_file)) {
            canVoice = true;
        }
    }

    // Prioridad inteligente por defecto (evita solapar RefMod + Refs + ReActor)
    const defRefmod  = canRefmod;
    const defLora    = canLora && !defRefmod;
    const defRefs    = canRefs && !defRefmod && !defLora;
    const defReactor = canReactor && !isVideo && !defRefmod && !defLora && !defRefs;
    const defVoice   = canVoice && Boolean(audioToggle?.checked);

    const opciones = [];
    if (hasTrigger) {
        opciones.push({
            key: 'trigger',
            checked: true,
            badge: 'bg-secondary',
            icon: 'bi-chat-quote',
            label: _cLang('cast_tag_trigger'),
            detail: p.trigger_prompt.trim(),
            hint: _cLang('cast_opt_recommended')
        });
    }
    if (canRefmod) {
        opciones.push({
            key: 'refmod',
            checked: defRefmod,
            badge: 'text-light',
            badgeStyle: 'background-color:#6f42c1;',
            icon: 'bi-lightning-fill',
            label: soloRefmods.length > 1 ? `${soloRefmods.length} ${_cLang('cast_tag_refmod')}` : _cLang('cast_tag_refmod'),
            detail: soloRefmods.map(x => x.name.split(/[\\/]/).pop()).join(', '),
            hint: defRefmod ? _cLang('cast_opt_recommended') : _cLang('cast_opt_optional')
        });
    }
    if (canLora) {
        opciones.push({
            key: 'lora',
            checked: defLora,
            badge: 'bg-success',
            icon: 'bi-layers',
            label: compatibleLoras.length > 1 ? `${compatibleLoras.length} ${_cLang('cast_tag_lora')}` : _cLang('cast_tag_lora'),
            detail: compatibleLoras.map(x => x.name.split(/[\\/]/).pop()).join(', '),
            hint: defLora ? _cLang('cast_opt_recommended') : _cLang('cast_opt_optional')
        });
    }
    if (canRefs) {
        opciones.push({
            key: 'refs',
            checked: defRefs,
            badge: 'bg-info text-dark',
            icon: 'bi-images',
            label: `${p.ref_images.length} ${_cLang('cast_tag_refs')}`,
            detail: '',
            hint: defRefs ? _cLang('cast_opt_recommended') : _cLang('cast_opt_optional')
        });
    }
    if (canReactor) {
        opciones.push({
            key: 'reactor',
            checked: defReactor,
            badge: 'bg-warning text-dark',
            icon: 'bi-person-bounding-box',
            label: _cLang('cast_tag_reactor'),
            detail: p.reactor_face,
            hint: isVideo ? _cLang('cast_opt_slow_video') : (defReactor ? _cLang('cast_opt_recommended') : _cLang('cast_opt_optional'))
        });
    }
    if (canVoice) {
        opciones.push({
            key: 'voice',
            checked: defVoice,
            badge: 'bg-primary',
            icon: 'bi-mic-fill',
            label: _cLang('cast_tag_voice'),
            detail: p.voice_file,
            hint: _cLang('cast_opt_optional')
        });
    }

    // Selección final: si hay 2+ opciones disponibles, dejamos elegir al usuario con los recomendados ya marcados
    const seleccion = {};
    opciones.forEach(o => { seleccion[o.key] = o.checked; });

    if (opciones.length >= 2) {
        const htmlChecks = `
            <p class="small text-secondary text-start mb-2">${_escCast(_cLang('cast_apply_modal_hint'))}</p>
            <div class="d-flex flex-column gap-2 text-start">
                ${opciones.map(o => `
                    <label class="d-flex align-items-center justify-content-between gap-2 p-2 rounded border border-secondary bg-black bg-opacity-25" style="cursor:pointer;">
                        <div class="d-flex align-items-center gap-2 overflow-hidden">
                            <input class="form-check-input m-0 flex-shrink-0 cast-apply-opt" type="checkbox" data-opt-key="${o.key}" ${o.checked ? 'checked' : ''}>
                            <span class="badge ${o.badge} flex-shrink-0" ${o.badgeStyle ? `style="${o.badgeStyle}"` : ''}>
                                <i class="bi ${o.icon} me-1"></i>${_escCast(o.label)}
                            </span>
                            ${o.detail ? `<small class="text-light text-truncate">${_escCast(o.detail)}</small>` : ''}
                        </div>
                        <small class="text-nowrap ${o.checked ? 'text-info' : 'text-secondary'}">${_escCast(o.hint)}</small>
                    </label>
                `).join('')}
            </div>
            <div class="small text-secondary text-start mt-2"><i class="bi bi-info-circle me-1"></i>${_escCast(_cLang('cast_apply_off_note'))}</div>
        `;

        const resSwal = await SwalDark.fire({
            title: _cLang('cast_apply_modal_title').replace('{name}', p.nombre),
            html: htmlChecks,
            showCancelButton: true,
            confirmButtonText: `<i class="bi bi-check2-circle me-1"></i>${_escCast(_cLang('cast_apply_btn_confirm'))}`,
            cancelButtonText: _escCast(_cLang('btn_cancelar')),
            width: '560px',
            preConfirm: () => {
                const elegidos = {};
                document.querySelectorAll('.cast-apply-opt').forEach(chk => {
                    elegidos[chk.dataset.optKey] = chk.checked;
                });
                return elegidos;
            }
        });

        if (!resSwal.isConfirmed || !resSwal.value) return;
        Object.assign(seleccion, resSwal.value);
    }

    // 1. Trigger / Descripción base
    if (hasTrigger && seleccion.trigger) {
        const trig = p.trigger_prompt.trim();
        const isDirect = Boolean(document.getElementById('modoDirectoToggle')?.checked);
        if (isDirect) {
            const pos = document.getElementById('posContent');
            if (pos) {
                const cur = pos.innerText.trim();
                if (!cur.toLowerCase().includes(trig.toLowerCase())) {
                    pos.innerText = cur ? `${trig}, ${cur}` : trig;
                }
                aplicados.push(_cLang('cast_tag_trigger'));
            }
        } else {
            const desc = document.getElementById('descripcion');
            if (desc) {
                const cur = desc.value.trim();
                if (!cur.toLowerCase().includes(trig.toLowerCase())) {
                    desc.value = cur ? `${trig}, ${cur}` : trig;
                }
                aplicados.push(_cLang('cast_tag_trigger'));
            }
        }
    }

    // 2. Rostro ReActor (abre el panel si se aplica; si queda desmarcado, apaga el interruptor para evitar caras ocultas)
    if (canReactor && seleccion.reactor) {
        abrirPanelSwitch(reactorToggle, reactorUI);
        const selFace = document.getElementById('reactorSavedFaces');
        if (selFace) {
            selFace.value = p.reactor_face;
            if (typeof handleSavedFaceSelection === 'function') handleSavedFaceSelection();
            aplicados.push(_cLang('cast_tag_reactor'));
        }
    } else if (reactorToggle && reactorToggle.checked) {
        cerrarPanelSwitch(reactorToggle, reactorUI);
        if (typeof clearFace === 'function') clearFace();
    }

    // 3A. LoRAs compatibles (abre siempre el panel LoRA para que sea visible)
    let lorasAplicados = 0;
    if (canLora && seleccion.lora) {
        abrirPanelSwitch(loraToggle, loraUI);
        let filas = Array.from(document.querySelectorAll('.lora-row'));
        if (filas.length === 0 && typeof addLoraRow === 'function') {
            addLoraRow();
            filas = Array.from(document.querySelectorAll('.lora-row'));
        }

        compatibleLoras.forEach(item => {
            filas = Array.from(document.querySelectorAll('.lora-row'));
            let targetRow = filas.find(r => r.querySelector('.lora-selector')?.value === item.name)
                         || filas.find(r => r.querySelector('.lora-selector')?.value === '');
            if (!targetRow && typeof addLoraRow === 'function') {
                addLoraRow();
                const allRows = document.querySelectorAll('.lora-row');
                targetRow = allRows[allRows.length - 1];
            }
            if (targetRow) {
                const lSel = targetRow.querySelector('.lora-selector');
                const lH   = targetRow.querySelector('.lora-strength-high');
                const lL   = targetRow.querySelector('.lora-strength-low');
                const wVal = Number(item.weight ?? 0.8).toFixed(2);
                if (lSel) {
                    lSel.value = item.name;
                    lSel.dispatchEvent(new Event('change'));
                }
                if (lH) lH.value = wVal;
                if (lL) lL.value = wVal;
                lorasAplicados++;
            }
        });

        if (lorasAplicados > 0) {
            aplicados.push(lorasAplicados > 1 ? `${lorasAplicados} ${_cLang('cast_tag_lora')}` : _cLang('cast_tag_lora'));
        }
    }

    // 3B. RefMods de MiniMax (abre el panel si se aplica; si queda desmarcado, lo apaga)
    let refmodsAplicados = 0;
    if (canRefmod && seleccion.refmod) {
        abrirPanelSwitch(refmodToggle, refmodUI);

        const btnAddRef = refmodCont.querySelector('button[onclick*="RefMod"], button[onclick*="refmod"]');
        const crearFilaRefmod = () => {
            if (typeof window.addRefModRow === 'function') window.addRefModRow();
            else if (typeof window.addRefmodRow === 'function') window.addRefmodRow();
            else if (btnAddRef) btnAddRef.click();
        };

        soloRefmods.forEach(item => {
            let filas = Array.from(refmodCont.querySelectorAll('.refmod-row'));
            if (filas.length === 0) {
                crearFilaRefmod();
                filas = Array.from(refmodCont.querySelectorAll('.refmod-row'));
            }
            let targetRow = filas.find(r => r.querySelector('.refmod-selector')?.value === item.name)
                         || filas.find(r => r.querySelector('.refmod-selector')?.value === '');
            if (!targetRow) {
                crearFilaRefmod();
                const allRows = refmodCont.querySelectorAll('.refmod-row');
                targetRow = allRows[allRows.length - 1];
            }
            if (targetRow) {
                const rmSel = targetRow.querySelector('.refmod-selector');
                const rmStr = targetRow.querySelector('.refmod-strength');
                if (rmSel) {
                    const matchOpt = Array.from(rmSel.options).find(o => o.value === item.name || o.value.endsWith('/' + item.name) || o.value.endsWith('\\' + item.name));
                    if (matchOpt) {
                        rmSel.value = matchOpt.value;
                        rmSel.dispatchEvent(new Event('change'));
                        if (rmStr) rmStr.value = Number(item.weight ?? 1.0).toFixed(2);
                        refmodsAplicados++;
                    }
                }
            }
        });

        if (refmodsAplicados > 0) {
            aplicados.push(refmodsAplicados > 1 ? `${refmodsAplicados} ${_cLang('cast_tag_refmod')}` : _cLang('cast_tag_refmod'));
        }
    } else if (refmodToggle && refmodToggle.checked) {
        cerrarPanelSwitch(refmodToggle, refmodUI);
    }

    if (soloLoras.length > 0 && !canLora && refmodsAplicados === 0) {
        avisos.push(_cLang('cast_skip_lora'));
    }

    // 4. Imágenes de referencia -> Bandeja Multicarga
    if (canRefs && seleccion.refs) {
        const limite = typeof window.obtenerLimiteBandeja === 'function' ? window.obtenerLimiteBandeja() : { max: 9 };
        const aCargar = p.ref_images.slice(0, limite.max);
        const dataUrls = [];

        for (const fname of aCargar) {
            try {
                const r = await fetch(`cast/${encodeURIComponent(fname)}`);
                if (!r.ok) continue;
                const blob = await r.blob();
                const b64 = await new Promise(res => {
                    const fr = new FileReader();
                    fr.onloadend = () => res(fr.result);
                    fr.readAsDataURL(blob);
                });
                if (b64) dataUrls.push(b64);
            } catch (e) {}
        }

        if (dataUrls.length > 0) {
            const multiToggle = document.getElementById('multiInputToggle');
            abrirPanelSwitch(multiToggle, null);
            window.bandejaArchivos = dataUrls;
            if (typeof window.renderizarBandeja === 'function') window.renderizarBandeja();
            aplicados.push(`${dataUrls.length} ${_cLang('cast_tag_refs')}`);
        }
    }

    // 5. Voz clonada Audio Pro (si el usuario la marca, despliega también el panel de audio)
    if (canVoice && seleccion.voice) {
        abrirPanelSwitch(audioToggle, document.getElementById('audioUI'));
        const selVoz = document.getElementById('ttsSavedVoices');
        if (selVoz) {
            selVoz.value = p.voice_file;
            if (typeof window.handleSavedVoiceSelection === 'function') window.handleSavedVoiceSelection();
            aplicados.push(_cLang('cast_tag_voice'));
        }
    }

    if (typeof savePreferences === 'function') savePreferences();

    // Cerrar modal y confirmar
    const modalEl = document.getElementById('modalCast');
    const inst = modalEl && typeof bootstrap !== 'undefined' ? bootstrap.Modal.getInstance(modalEl) : null;
    if (inst) inst.hide();

    if (aplicados.length > 0) {
        const tit = _cLang('cast_applied_ok').replace('{name}', p.nombre);
        const detalle = aplicados.join(' · ') + (avisos.length ? ` (${avisos.join(', ')})` : '');
        SwalDark.fire({ toast: true, position: 'top-end', icon: 'success', title: tit, text: detalle, showConfirmButton: false, timer: 3200 });
    } else {
        const msg = _cLang('cast_applied_empty').replace('{name}', p.nombre);
        SwalDark.fire({ toast: true, position: 'top-end', icon: 'info', title: msg, text: avisos.join(', '), showConfirmButton: false, timer: 3000 });
    }
};

// Listeners de subida de avatar y referencias del formulario
document.addEventListener('DOMContentLoaded', () => {
    const avInp = document.getElementById('castAvatarInput');
    if (avInp) {
        avInp.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            try {
                castAvatarNewB64 = await _redimensionarImagenCast(file, 512, 0.88);
                castAvatarRemoved = false;
                _pintarAvatarForm(castAvatarNewB64);
            } catch (err) {
                console.warn('Error cargando avatar Cast:', err);
            }
        });
    }

    const refsInp = document.getElementById('castRefsInput');
    if (refsInp) {
        refsInp.addEventListener('change', async (e) => {
            const files = Array.from(e.target.files).filter(f => f.type.startsWith('image/'));
            if (!files.length) return;
            const totalActual = castExistingRefs.length + castNewRefsB64.length;
            const libres = Math.max(0, 6 - totalActual);
            if (files.length > libres) {
                SwalDark.fire({ icon: 'info', title: _cLang('swal_err_title', 'Aviso'), text: _cLang('cast_err_max_refs') });
            }
            for (const f of files.slice(0, libres)) {
                try {
                    const b64 = await _redimensionarImagenCast(f, 1280, 0.88);
                    castNewRefsB64.push(b64);
                } catch (err) {}
            }
            refsInp.value = '';
            renderizarRefsFormCast();
        });
    }
});