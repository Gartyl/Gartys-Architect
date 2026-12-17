// ==============================================================================
// --- ESTILOS.JS: Buscadores modernos (Estilos + Presets) y Gestor CRUD ---
// ==============================================================================

window.stylePresets = window.stylePresets || {};
window.estilosCatalogo = [];
window.estilosSeleccionados = [];
window.estilosCanDelete = true;

(function () {
    let modalFavOnly = false;
    let activeStyleFocusIdx = -1;
    let activePresetFocusIdx = -1;

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function lang(key, fallback) {
        return (typeof GartyLang !== 'undefined' && GartyLang[key]) ? GartyLang[key] : fallback;
    }

    // --------------------------------------------------------------------------
    // 1. CARGA DEL CATÁLOGO DESDE BD
    // --------------------------------------------------------------------------
    window.cargarEstilosDesdeBD = async function () {
        try {
            const res = await fetch('/modulos/api_estilos.php');
            const data = await res.json();
            if (!data || data.status !== 'ok' || !Array.isArray(data.styles)) {
                console.error('Error cargando estilos:', data);
                return;
            }

            window.estilosCanDelete = (data.can_delete !== false);
            document.getElementById('estiloBtnRestore')?.classList.toggle('d-none', !window.estilosCanDelete);
            window.estilosCatalogo = data.styles;
            reconstruirMapaEstilos();
            renderizarChipsEstilos();
            renderizarDropdownEstilos(document.getElementById('styleSearchInput')?.value || '');
            refrescarModalEstilos();
        } catch (err) {
            console.error('Error de red cargando estilos:', err);
        }
    };

    function reconstruirMapaEstilos() {
        const mapa = {};
        const clavesValidas = new Set();

        window.estilosCatalogo.forEach(st => {
            clavesValidas.add(st.clave);
            mapa[st.clave] = {
                id: st.id,
                author: st.autor || 'local',
                title: st.clave,
                grupo: st.grupo,
                nombre: st.nombre,
                description: st.descripcion || '',
                is_starred: Boolean(st.is_starred),
                param_map: {
                    prompt: st.prompt || '',
                    negativeprompt: st.negative_prompt || ''
                }
            };
        });

        window.stylePresets = mapa;
        // Limpiar chips si se borró algún estilo que estaba seleccionado
        window.estilosSeleccionados = window.estilosSeleccionados.filter(k => clavesValidas.has(k));
    }

    // --------------------------------------------------------------------------
    // 2. BUSCADOR DESPLEGABLE + CHIPS DE ESTILOS
    // --------------------------------------------------------------------------
    function renderizarChipsEstilos() {
        const cont = document.getElementById('selectedStylesChips');
        const badge = document.getElementById('activeStylesCountBadge');
        const btnClear = document.getElementById('btnClearActiveStyles');
        if (!cont) return;

        const total = window.estilosSeleccionados.length;
        if (badge) {
            badge.textContent = total;
            badge.classList.toggle('d-none', total === 0);
        }
        if (btnClear) {
            btnClear.classList.toggle('d-none', total === 0);
        }

        if (total === 0) {
            cont.innerHTML = `<span class="small text-secondary fst-italic" style="font-size: 0.78rem;">${esc(lang('opt_no_style', 'Libre (Sin Estilo)'))}</span>`;
            return;
        }

        cont.innerHTML = window.estilosSeleccionados.map(clave => {
            const st = window.stylePresets[clave];
            if (!st) return '';
            const grpLabel = (st.grupo || '').replace(/_/g, ' ');
            const tip = (st.param_map?.prompt || '').slice(0, 140);
            return `
                <span class="style-chip" title="${esc(tip)}">
                    <input type="hidden" class="preset-selector" value="${esc(clave)}">
                    ${st.is_starred ? '<i class="bi bi-star-fill text-warning me-1" style="font-size:0.7rem;"></i>' : ''}
                    <span class="style-chip-group">${esc(grpLabel)}</span>
                    <span class="style-chip-name">${esc(st.nombre)}</span>
                    <button type="button" class="style-chip-remove" data-remove-style="${esc(clave)}" title="${esc(lang('btn_rmv_style', 'Quitar estilo'))}">
                        <i class="bi bi-x"></i>
                    </button>
                </span>`;
        }).join('');
    }

    window.toggleEstiloSeleccionado = function (clave) {
        if (!clave || !window.stylePresets[clave]) return;
        const idx = window.estilosSeleccionados.indexOf(clave);
        if (idx >= 0) {
            window.estilosSeleccionados.splice(idx, 1);
        } else {
            window.estilosSeleccionados.push(clave);
        }
        renderizarChipsEstilos();
        if (typeof window.recalculatePrompts === 'function') window.recalculatePrompts();

        const inp = document.getElementById('styleSearchInput');
        if (inp) inp.value = '';
        renderizarDropdownEstilos('');
    };

    window.limpiarEstilosSeleccionados = function () {
        window.estilosSeleccionados = [];
        renderizarChipsEstilos();
        if (typeof window.recalculatePrompts === 'function') window.recalculatePrompts();
        renderizarDropdownEstilos(document.getElementById('styleSearchInput')?.value || '');
    };

    window.aplicarEstilosDesdePreset = function (claves, recalcular = false) {
        const lista = Array.isArray(claves) ? claves : [];
        const unicas = [...new Set(lista.filter(k => typeof k === 'string' && k.trim() !== ''))];
        const hayCatalogo = Object.keys(window.stylePresets || {}).length > 0;

        window.estilosSeleccionados = hayCatalogo
            ? unicas.filter(k => Boolean(window.stylePresets[k]))
            : unicas;

        renderizarChipsEstilos();
        renderizarDropdownEstilos(document.getElementById('styleSearchInput')?.value || '');
        if (recalcular && typeof window.recalculatePrompts === 'function') {
            window.recalculatePrompts();
        }
    };

    function renderizarDropdownEstilos(query) {
        const dd = document.getElementById('styleSearchDropdown');
        if (!dd) return;

        const q = (query || '').trim().toLowerCase();
        const terms = q ? q.split(/\s+/) : [];

        const filtrados = window.estilosCatalogo.filter(st => {
            if (!terms.length) return true;
            const hay = `${st.grupo} ${st.nombre} ${st.descripcion || ''} ${st.prompt || ''}`.toLowerCase();
            return terms.every(t => hay.includes(t));
        });

        if (filtrados.length === 0) {
            dd.innerHTML = `<div class="p-3 text-center small text-secondary">${esc(lang('msg_sin_resultados', 'Sin resultados'))}</div>`;
            activeStyleFocusIdx = -1;
            return;
        }

        const favoritos = filtrados.filter(s => s.is_starred);
        const grupos = {};
        filtrados.forEach(s => {
            if (!grupos[s.grupo]) grupos[s.grupo] = [];
            grupos[s.grupo].push(s);
        });

        let html = '';
        const pintarItem = (st, mostrarGrupo) => {
            const sel = window.estilosSeleccionados.includes(st.clave);
            const grpClean = st.grupo.replace(/_/g, ' ');
            return `
                <div class="garty-combo-item ${sel ? 'is-selected' : ''}" data-style-key="${esc(st.clave)}">
                    <button type="button" class="garty-star-btn ${st.is_starred ? 'is-fav' : ''}" data-star-id="${st.id}" title="${esc(lang('lbl_favorito', 'Favorito'))}">
                        <i class="bi ${st.is_starred ? 'bi-star-fill' : 'bi-star'}"></i>
                    </button>
                    <div class="flex-grow-1 text-truncate">
                        <span class="fw-semibold">${esc(st.nombre)}</span>
                        ${mostrarGrupo ? `<span class="badge bg-secondary bg-opacity-25 text-secondary ms-1 fw-normal" style="font-size:0.68rem;">${esc(grpClean)}</span>` : ''}
                    </div>
                    ${sel ? '<i class="bi bi-check-circle-fill text-info ms-2"></i>' : '<i class="bi bi-plus-circle text-secondary ms-2 opacity-50"></i>'}
                </div>`;
        };

        if (favoritos.length > 0) {
            html += `<div class="garty-combo-group text-warning"><i class="bi bi-star-fill me-1"></i>${esc(lang('lbl_favoritos', 'Favoritos'))}</div>`;
            favoritos.forEach(st => { html += pintarItem(st, true); });
        }

        Object.keys(grupos).sort((a, b) => a.localeCompare(b)).forEach(grp => {
            html += `<div class="garty-combo-group">${esc(grp.replace(/_/g, ' '))}</div>`;
            grupos[grp].sort((a, b) => a.nombre.localeCompare(b.nombre)).forEach(st => {
                html += pintarItem(st, false);
            });
        });

        dd.innerHTML = html;
        activeStyleFocusIdx = -1;
    }

    window.toggleFavoritoEstilo = async function (id) {
        try {
            const res = await fetch('/modulos/api_estilos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'toggle_star', id })
            });
            const data = await res.json();
            if (data.status === 'ok') {
                const item = window.estilosCatalogo.find(s => s.id === id);
                if (item) item.is_starred = Boolean(data.is_starred);
                reconstruirMapaEstilos();
                renderizarChipsEstilos();
                renderizarDropdownEstilos(document.getElementById('styleSearchInput')?.value || '');
                refrescarModalEstilos();
                if (Number(document.getElementById('estiloFormId')?.value) === id) {
                    const chk = document.getElementById('estiloFormStarred');
                    if (chk) chk.checked = Boolean(data.is_starred);
                }
            }
        } catch (err) {
            console.error('Error alternando favorito:', err);
        }
    };

    // --------------------------------------------------------------------------
    // 3. BUSCADOR DESPLEGABLE DE PRESETS PERSONALES (sincronizado con #personalPresetSelector)
    // --------------------------------------------------------------------------
    window.syncPersonalPresetCombobox = function () {
        const sel = document.getElementById('personalPresetSelector');
        const inp = document.getElementById('personalPresetSearch');
        if (!sel || !inp) return;

        if (sel.value && !Array.from(sel.options).some(o => o.value === sel.value)) {
            sel.value = '';
        }
        inp.value = sel.value || '';
        renderizarDropdownPresetsPersonales('');
    };

    function renderizarDropdownPresetsPersonales(query) {
        const sel = document.getElementById('personalPresetSelector');
        const dd = document.getElementById('personalPresetDropdown');
        if (!sel || !dd) return;

        const q = (query || '').trim().toLowerCase();
        const nombres = Array.from(sel.options)
            .map(o => o.value)
            .filter(v => v !== '')
            .filter(v => !q || v.toLowerCase().includes(q));

        if (nombres.length === 0) {
            dd.innerHTML = `<div class="p-2 text-center small text-secondary">${esc(lang('msg_sin_resultados', 'Sin resultados'))}</div>`;
            activePresetFocusIdx = -1;
            return;
        }

        const actual = sel.value;
        dd.innerHTML = nombres.map(name => `
            <div class="garty-combo-item ${name === actual ? 'is-selected' : ''}" data-preset-name="${esc(name)}">
                <i class="bi bi-sliders2 text-warning me-2"></i>
                <span class="flex-grow-1 text-truncate">${esc(name)}</span>
                ${name === actual ? '<i class="bi bi-check-lg text-warning ms-2"></i>' : ''}
            </div>`).join('');
        activePresetFocusIdx = -1;
    }

    function seleccionarPresetPersonal(name) {
        const sel = document.getElementById('personalPresetSelector');
        const inp = document.getElementById('personalPresetSearch');
        const dd = document.getElementById('personalPresetDropdown');
        if (sel) sel.value = name;
        if (inp) inp.value = name;
        if (dd) dd.classList.add('d-none');
    }

    // --------------------------------------------------------------------------
    // 4. MODAL GESTOR CRUD DE ESTILOS
    // --------------------------------------------------------------------------
    window.abrirModalEstilos = function () {
        const modalEl = document.getElementById('modalEstilos');
        if (!modalEl) return;
        refrescarModalEstilos();
        if (!document.getElementById('estiloFormId')?.value) {
            window.nuevoEstiloForm();
        }
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
    };

    function refrescarModalEstilos() {
        const listEl = document.getElementById('estilosModalList');
        const grpSelect = document.getElementById('estiloModalGroupFilter');
        const datalist = document.getElementById('estilosGruposDatalist');
        const totalBadge = document.getElementById('estilosTotalBadge');
        if (!listEl) return;

        if (totalBadge) totalBadge.textContent = window.estilosCatalogo.length;

        const gruposUnicos = [...new Set(window.estilosCatalogo.map(s => s.grupo))].sort((a, b) => a.localeCompare(b));

        if (grpSelect) {
            const curGrp = grpSelect.value;
            grpSelect.innerHTML = `<option value="">${esc(lang('opt_todos_grupos', 'Todos los grupos'))}</option>` +
                gruposUnicos.map(g => `<option value="${esc(g)}">${esc(g.replace(/_/g, ' '))}</option>`).join('');
            grpSelect.value = gruposUnicos.includes(curGrp) ? curGrp : '';
        }

        if (datalist) {
            datalist.innerHTML = gruposUnicos.map(g => `<option value="${esc(g)}"></option>`).join('');
        }

        pintarListaModalEstilos();
    }

    function pintarListaModalEstilos() {
        const listEl = document.getElementById('estilosModalList');
        if (!listEl) return;

        const q = (document.getElementById('estiloModalSearch')?.value || '').trim().toLowerCase();
        const grp = document.getElementById('estiloModalGroupFilter')?.value || '';
        const editingId = Number(document.getElementById('estiloFormId')?.value || 0);

        const filtrados = window.estilosCatalogo.filter(st => {
            if (modalFavOnly && !st.is_starred) return false;
            if (grp && st.grupo !== grp) return false;
            if (q) {
                const hay = `${st.grupo} ${st.nombre} ${st.descripcion || ''} ${st.prompt || ''}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        if (filtrados.length === 0) {
            listEl.innerHTML = `<div class="p-3 text-center small text-secondary">${esc(lang('msg_sin_resultados', 'Sin resultados'))}</div>`;
            return;
        }

        listEl.innerHTML = filtrados.map(st => `
            <div class="garty-combo-item rounded mb-1 ${st.id === editingId ? 'is-selected' : ''}" data-edit-style-id="${st.id}">
                <button type="button" class="garty-star-btn ${st.is_starred ? 'is-fav' : ''}" data-modal-star-id="${st.id}">
                    <i class="bi ${st.is_starred ? 'bi-star-fill' : 'bi-star'}"></i>
                </button>
                <div class="flex-grow-1 text-truncate">
                    <div class="small fw-semibold text-truncate">${esc(st.nombre)}</div>
                    <div class="text-secondary text-truncate" style="font-size: 0.7rem;">${esc(st.grupo.replace(/_/g, ' '))}</div>
                </div>
                <i class="bi bi-chevron-right text-secondary small opacity-50"></i>
            </div>`).join('');
    }

    window.nuevoEstiloForm = function () {
        const fTitle = document.getElementById('estiloFormTitle');
        if (fTitle) fTitle.innerHTML = `<i class="bi bi-plus-circle me-1"></i>${esc(lang('tit_nuevo_estilo', 'Nuevo estilo'))}`;
        document.getElementById('estiloFormId').value = '';
        document.getElementById('estiloFormGrupo').value = 'Personal';
        document.getElementById('estiloFormNombre').value = '';
        document.getElementById('estiloFormDesc').value = '';
        document.getElementById('estiloFormPrompt').value = '{value}';
        document.getElementById('estiloFormNeg').value = '';
        document.getElementById('estiloFormStarred').checked = false;
        document.getElementById('estiloBtnDelete')?.classList.add('d-none');
        document.getElementById('estiloBtnDuplicate')?.classList.add('d-none');
        pintarListaModalEstilos();
        document.getElementById('estiloFormNombre')?.focus();
    };

    window.cargarEstiloEnFormulario = function (id) {
        const st = window.estilosCatalogo.find(s => s.id === Number(id));
        if (!st) return;

        const fTitle = document.getElementById('estiloFormTitle');
        if (fTitle) fTitle.innerHTML = `<i class="bi bi-pencil-square me-1"></i>${esc(lang('tit_editar_estilo', 'Editar estilo'))}`;
        document.getElementById('estiloFormId').value = st.id;
        document.getElementById('estiloFormGrupo').value = st.grupo;
        document.getElementById('estiloFormNombre').value = st.nombre;
        document.getElementById('estiloFormDesc').value = st.descripcion || '';
        document.getElementById('estiloFormPrompt').value = st.prompt || '';
        document.getElementById('estiloFormNeg').value = st.negative_prompt || '';
        document.getElementById('estiloFormStarred').checked = Boolean(st.is_starred);
        document.getElementById('estiloBtnDelete')?.classList.toggle('d-none', !window.estilosCanDelete);
        document.getElementById('estiloBtnDuplicate')?.classList.remove('d-none');
        pintarListaModalEstilos();
    };

    window.duplicarEstiloActual = function () {
        const nombreEl = document.getElementById('estiloFormNombre');
        const fTitle = document.getElementById('estiloFormTitle');
        document.getElementById('estiloFormId').value = '';
        if (nombreEl) nombreEl.value = (nombreEl.value.trim() || 'Estilo') + ' (Copia)';
        if (fTitle) fTitle.innerHTML = `<i class="bi bi-copy me-1"></i>${esc(lang('tit_nuevo_estilo', 'Nuevo estilo'))}`;
        document.getElementById('estiloBtnDelete')?.classList.add('d-none');
        document.getElementById('estiloBtnDuplicate')?.classList.add('d-none');
        nombreEl?.focus();
    };

    window.guardarEstiloActual = async function () {
        const payload = {
            action: 'save',
            id: document.getElementById('estiloFormId')?.value || '',
            grupo: document.getElementById('estiloFormGrupo')?.value || 'Personal',
            nombre: document.getElementById('estiloFormNombre')?.value || '',
            descripcion: document.getElementById('estiloFormDesc')?.value || '',
            prompt: document.getElementById('estiloFormPrompt')?.value || '',
            negative_prompt: document.getElementById('estiloFormNeg')?.value || '',
            is_starred: document.getElementById('estiloFormStarred')?.checked || false
        };

        try {
            const res = await fetch('/modulos/api_estilos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (data.error) {
                SwalDark.fire({ icon: 'warning', title: lang('avis_atencio', 'Atención'), text: data.error });
                return;
            }

            const oldId = Number(payload.id || 0);
            const oldObj = oldId ? window.estilosCatalogo.find(s => s.id === oldId) : null;
            const oldKey = oldObj ? oldObj.clave : null;

            await window.cargarEstilosDesdeBD();

            // Si cambió la clave de un estilo que estaba activo como chip, actualizarla
            if (oldKey && data.style && oldKey !== data.style.clave) {
                const idx = window.estilosSeleccionados.indexOf(oldKey);
                if (idx >= 0) {
                    window.estilosSeleccionados[idx] = data.style.clave;
                    renderizarChipsEstilos();
                }
            }

            if (data.style?.id) window.cargarEstiloEnFormulario(data.style.id);
            if (typeof window.recalculatePrompts === 'function') window.recalculatePrompts();

            SwalDark.fire({
                toast: true, position: 'top-end', icon: 'success',
                title: lang('msg_estilo_guardado', 'Estilo guardado'),
                showConfirmButton: false, timer: 1800
            });
        } catch (err) {
            SwalDark.fire({ icon: 'error', title: 'Error', text: err.message });
        }
    };

    window.eliminarEstiloActual = async function () {
        const id = Number(document.getElementById('estiloFormId')?.value || 0);
        if (!id) return;

        const nombre = document.getElementById('estiloFormNombre')?.value || '';
        const confirm = await SwalDark.fire({
            icon: 'warning',
            title: lang('swal_del_estilo_title', '¿Eliminar estilo?'),
            text: nombre,
            showCancelButton: true,
            confirmButtonText: lang('btn_eliminar', 'Eliminar'),
            cancelButtonText: lang('btn_cancelar', 'Cancelar'),
            confirmButtonColor: '#d33'
        });
        if (!confirm.isConfirmed) return;

        try {
            const res = await fetch('/modulos/api_estilos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', id })
            });
            const data = await res.json();
            if (data.error) {
                SwalDark.fire({ icon: 'error', title: 'Error', text: data.error });
                return;
            }

            await window.cargarEstilosDesdeBD();
            window.nuevoEstiloForm();
            if (typeof window.recalculatePrompts === 'function') window.recalculatePrompts();
        } catch (err) {
            SwalDark.fire({ icon: 'error', title: 'Error', text: err.message });
        }
    };
	
	window.restaurarEstilosFabrica = async function () {
        const confirm = await SwalDark.fire({
            icon: 'question',
            title: lang('swal_restore_estilos_title', '¿Restaurar estilos predeterminados?'),
            text: lang('swal_restore_estilos_text', 'Se volverán a importar los estilos de fábrica que falten sin sobrescribir los actuales.'),
            showCancelButton: true,
            confirmButtonText: lang('btn_restaurar_estilos', 'Restaurar predeterminados'),
            cancelButtonText: lang('btn_cancelar', 'Cancelar')
        });
        if (!confirm.isConfirmed) return;

        try {
            const res = await fetch('/modulos/api_estilos.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'restore_defaults' })
            });
            const data = await res.json();
            if (data.error) {
                SwalDark.fire({ icon: 'error', title: 'Error', text: data.error });
                return;
            }

            await window.cargarEstilosDesdeBD();
            SwalDark.fire({
                toast: true, position: 'top-end', icon: 'success',
                title: `${lang('msg_estilos_restaurados', 'Estilos restaurados')}: ${data.imported ?? 0}`,
                showConfirmButton: false, timer: 2400
            });
        } catch (err) {
            SwalDark.fire({ icon: 'error', title: 'Error', text: err.message });
        }
    };

    // --------------------------------------------------------------------------
    // 5. EVENTOS Y NAVEGACIÓN POR TECLADO
    // --------------------------------------------------------------------------
    function manejarTecladoDropdown(e, ddEl, idxGetter, idxSetter, onEnterItem) {
        const items = Array.from(ddEl.querySelectorAll('.garty-combo-item'));
        if (!items.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            ddEl.classList.remove('d-none');
            const next = (idxGetter() + 1) % items.length;
            idxSetter(next);
            items.forEach((it, i) => it.classList.toggle('is-kbd-focus', i === next));
            items[next].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            ddEl.classList.remove('d-none');
            const prev = (idxGetter() <= 0) ? items.length - 1 : idxGetter() - 1;
            idxSetter(prev);
            items.forEach((it, i) => it.classList.toggle('is-kbd-focus', i === prev));
            items[prev].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
            if (!ddEl.classList.contains('d-none')) {
                e.preventDefault();
                const target = items[idxGetter() >= 0 ? idxGetter() : 0];
                if (target) onEnterItem(target);
            }
        } else if (e.key === 'Escape') {
            ddEl.classList.add('d-none');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        // --- Eventos Buscador de Estilos ---
        const styleInp = document.getElementById('styleSearchInput');
        const styleDd = document.getElementById('styleSearchDropdown');
        const styleWrap = document.getElementById('styleComboWrap');
        const chipsCont = document.getElementById('selectedStylesChips');

        if (styleInp && styleDd) {
            styleInp.addEventListener('focus', () => {
                renderizarDropdownEstilos(styleInp.value);
                styleDd.classList.remove('d-none');
            });
            styleInp.addEventListener('input', () => {
                renderizarDropdownEstilos(styleInp.value);
                styleDd.classList.remove('d-none');
            });
            styleInp.addEventListener('keydown', (e) => {
                manejarTecladoDropdown(
                    e, styleDd,
                    () => activeStyleFocusIdx,
                    v => { activeStyleFocusIdx = v; },
                    item => {
                        const key = item.getAttribute('data-style-key');
                        if (key) {
                            window.toggleEstiloSeleccionado(key);
                            styleDd.classList.add('d-none');
                        }
                    }
                );
            });

            styleDd.addEventListener('mousedown', (e) => {
                e.preventDefault(); // evita perder el foco antes de ejecutar el clic
                const starBtn = e.target.closest('[data-star-id]');
                if (starBtn) {
                    window.toggleFavoritoEstilo(Number(starBtn.getAttribute('data-star-id')));
                    return;
                }
                const item = e.target.closest('[data-style-key]');
                if (item) {
                    window.toggleEstiloSeleccionado(item.getAttribute('data-style-key'));
                    styleDd.classList.add('d-none');
                }
            });
        }

        if (chipsCont) {
            chipsCont.addEventListener('click', (e) => {
                const rmv = e.target.closest('[data-remove-style]');
                if (rmv) window.toggleEstiloSeleccionado(rmv.getAttribute('data-remove-style'));
            });
        }

        // --- Eventos Buscador de Presets Personales ---
        const presetInp = document.getElementById('personalPresetSearch');
        const presetDd = document.getElementById('personalPresetDropdown');
        const presetWrap = document.getElementById('personalPresetComboWrap');

        if (presetInp && presetDd) {
            presetInp.addEventListener('focus', () => {
                renderizarDropdownPresetsPersonales('');
                presetDd.classList.remove('d-none');
            });
            presetInp.addEventListener('input', () => {
                const sel = document.getElementById('personalPresetSelector');
                if (sel && presetInp.value.trim() === '') sel.value = '';
                renderizarDropdownPresetsPersonales(presetInp.value);
                presetDd.classList.remove('d-none');
            });
            presetInp.addEventListener('keydown', (e) => {
                manejarTecladoDropdown(
                    e, presetDd,
                    () => activePresetFocusIdx,
                    v => { activePresetFocusIdx = v; },
                    item => {
                        const name = item.getAttribute('data-preset-name');
                        if (name) seleccionarPresetPersonal(name);
                    }
                );
            });

            presetDd.addEventListener('mousedown', (e) => {
                e.preventDefault();
                const item = e.target.closest('[data-preset-name]');
                if (item) seleccionarPresetPersonal(item.getAttribute('data-preset-name'));
            });
        }

        // Cerrar desplegables al hacer clic fuera
        document.addEventListener('click', (e) => {
            if (styleDd && styleWrap && !styleWrap.contains(e.target)) styleDd.classList.add('d-none');
            if (presetDd && presetWrap && !presetWrap.contains(e.target)) presetDd.classList.add('d-none');
        });

        // --- Eventos Modal Gestor ---
        document.getElementById('estiloModalSearch')?.addEventListener('input', pintarListaModalEstilos);
        document.getElementById('estiloModalGroupFilter')?.addEventListener('change', pintarListaModalEstilos);
        document.getElementById('estiloModalFavFilter')?.addEventListener('click', (e) => {
            modalFavOnly = !modalFavOnly;
            const btn = e.currentTarget;
            btn.classList.toggle('btn-warning', modalFavOnly);
            btn.classList.toggle('text-dark', modalFavOnly);
            btn.classList.toggle('btn-outline-warning', !modalFavOnly);
            pintarListaModalEstilos();
        });

        document.getElementById('estilosModalList')?.addEventListener('click', (e) => {
            const starBtn = e.target.closest('[data-modal-star-id]');
            if (starBtn) {
                e.stopPropagation();
                window.toggleFavoritoEstilo(Number(starBtn.getAttribute('data-modal-star-id')));
                return;
            }
            const row = e.target.closest('[data-edit-style-id]');
            if (row) {
                window.cargarEstiloEnFormulario(Number(row.getAttribute('data-edit-style-id')));
            }
        });

        // Arranque inicial
        window.cargarEstilosDesdeBD();
        window.syncPersonalPresetCombobox();
    });
})();