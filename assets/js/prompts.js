// ==============================================================================
// --- PROMPTS.JS: GESTOR DE BBDD DE PROMPTS Y WILDCARDS ---
// ==============================================================================

// --- MÓDULO: WILDCARDS (COMODINES + GALERÍA VISUAL + AUTO-MINIATURAS) ---
let todosLosWildcards = []; // [{ name, group, thumb, sample, source }]
let wildcardsVisiblesActuales = [];
let wcThumbsModelos = [];
let wcGenActivo = false;
let wcRenderLimit = 120;

function _escAttrWc(str) {
    return String(str || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
}

async function abrirModalWildcards(forceReload = false) {
    const modalEl = document.getElementById('modalWildcards');
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    modal.show();

    if (todosLosWildcards.length === 0 || forceReload) {
        const cont = document.getElementById('listaWildcards');
        if (cont) cont.innerHTML = `<div class="text-center w-100 text-warning"><span class="spinner-border spinner-border-sm"></span> ${GartyLang.wild_loading || 'Cargando...'}</div>`;

        const fd = new FormData();
        fd.append('action', 'get_wildcards');
        try {
            const res = await fetch('procesar.php', { method: 'POST', body: fd });
            const data = await res.json();

            if (data.error) {
                SwalDark.fire({
                    icon: 'error',
                    title: GartyLang.swal_err_wildcards_title,
                    text: data.error,
                    confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}`
                });
                cont.innerHTML = `<span class="text-muted"><i class="bi bi-x-circle"></i> ${GartyLang.err_load_wildcards}</span>`;
                return;
            }

            if (Array.isArray(data.items)) {
                todosLosWildcards = data.items;
            } else if (Array.isArray(data.wildcards)) {
                todosLosWildcards = data.wildcards.map(w => ({ name: w, group: 'General', thumb: '', sample: '', source: 'local' }));
            }

            // Rellenar selector de grupos/packs
            const selGrupo = document.getElementById('filtroGrupoWildcards');
            if (selGrupo) {
                const prev = selGrupo.value;
                const grupos = [...new Set(todosLosWildcards.map(i => i.group))].sort((a, b) => a.localeCompare(b));
                selGrupo.innerHTML = `<option value="">${GartyLang.wild_all_groups || 'Todas las carpetas / packs'}</option>` +
                    grupos.map(g => `<option value="${_escAttrWc(g)}">${g}</option>`).join('');
                if (prev && grupos.includes(prev)) selGrupo.value = prev;
            }

            // Rellenar modelos rápidos del generador de miniaturas (SYS_REFINER primero)
            wcThumbsModelos = Array.isArray(data.thumb_models) ? data.thumb_models : [];
            const selMod = document.getElementById('wcThumbModelSel');
            if (selMod) {
                if (wcThumbsModelos.length > 0) {
                    selMod.innerHTML = wcThumbsModelos.map(m => `<option value="${_escAttrWc(m.file)}">${m.label}</option>`).join('');
                } else {
                    const txtNoCkpt = (typeof GartyLang !== 'undefined' && GartyLang.wild_gen_no_ckpt) ? GartyLang.wild_gen_no_ckpt : '(Sin checkpoint SD15/SDXL activo)';
					selMod.innerHTML = `<option value="">${txtNoCkpt}</option>`;
                }
            }

            filtrarWildcards();
        } catch (e) {
            SwalDark.fire({
                icon: 'error',
                title: GartyLang.swal_net_err_title,
                text: `${GartyLang.swal_err_comm}${e.message}`,
                confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}`
            });
            document.getElementById('listaWildcards').innerHTML = `<span class="text-muted"><i class="bi bi-wifi-off"></i> ${GartyLang.err_conn_wildcards}</span>`;
        }
    } else {
        filtrarWildcards();
    }

    setTimeout(() => document.getElementById('buscadorWildcards')?.focus(), 400);
}

function recargarWildcards() {
    abrirModalWildcards(true);
}

function togglePanelGeneradorThumbs() {
    const panel = document.getElementById('wcThumbGenPanel');
    if (panel) panel.classList.toggle('d-none');
}

function filtrarWildcards(resetLimit = true) {
    if (resetLimit) wcRenderLimit = 120;
    const texto = (document.getElementById('buscadorWildcards')?.value || '').toLowerCase().trim();
    const grupo = document.getElementById('filtroGrupoWildcards')?.value || '';
    const soloThumbs = Boolean(document.getElementById('soloThumbsWildcards')?.checked);

    wildcardsVisiblesActuales = todosLosWildcards.filter(item => {
        if (grupo && item.group !== grupo) return false;
        if (soloThumbs && !item.thumb) return false;
        if (texto && !item.name.toLowerCase().includes(texto) && !(item.sample || '').toLowerCase().includes(texto)) return false;
        return true;
    });

    const badge = document.getElementById('wildcardsCountBadge');
    if (badge) badge.innerText = `${wildcardsVisiblesActuales.length} / ${todosLosWildcards.length}`;

    renderizarWildcards(wildcardsVisiblesActuales);
}

function renderizarWildcards(lista) {
    const contenedor = document.getElementById('listaWildcards');
    if (!contenedor) return;

    if (lista.length === 0) {
        contenedor.innerHTML = `<span class="text-muted w-100 text-center mt-3"><i class="bi bi-search"></i> ${GartyLang.msg_no_wildcards || 'Sin resultados'}</span>`;
        return;
    }

    const slice = lista.slice(0, wcRenderLimit);
    const conImg = slice.filter(i => i.thumb);
    const sinImg = slice.filter(i => !i.thumb);
    let html = '';

    const txtRegen = (typeof GartyLang !== 'undefined' && GartyLang.wild_regen_thumb_title) ? GartyLang.wild_regen_thumb_title : 'Regenerar miniatura';
    const txtGenIa = (typeof GartyLang !== 'undefined' && GartyLang.wild_gen_thumb_ia_title) ? GartyLang.wild_gen_thumb_ia_title : 'Generar miniatura con IA';

    // 1. BLOQUE VISUAL (Tarjetas con miniatura)
    if (conImg.length > 0) {
        html += `<div class="w-100 d-grid gap-2 mb-2" style="grid-template-columns: repeat(auto-fill, minmax(132px, 1fr));">`;
        html += conImg.map(item => {
            const safeName = _escAttrWc(item.name);
            const tituloCorto = item.name.split('/').pop();
            const subRuta = item.name.includes('/') ? item.name.slice(0, item.name.lastIndexOf('/')) : item.group;
            return `
            <div class="card bg-dark border-warning border-opacity-50 shadow-sm position-relative overflow-hidden"
                 style="cursor: pointer; transition: transform .12s ease;"
                 onmouseover="this.style.transform='scale(1.03)'" onmouseout="this.style.transform='scale(1)'"
                 onclick="insertarWildcard('${safeName}')" title="${safeName}\n${_escAttrWc(item.sample)}">
                <img src="${item.thumb}" loading="lazy" class="w-100" style="height: 118px; object-fit: cover; background: #0d1117;">
                <button type="button" class="btn btn-dark btn-sm position-absolute top-0 end-0 m-1 p-0 d-flex align-items-center justify-content-center border border-info opacity-75"
                        style="width: 22px; height: 22px; font-size: 11px;"
                        onclick="event.stopPropagation(); generarThumbIndividual('${safeName}', this)"
                        title="${txtRegen}">
                    <i class="bi bi-camera-fill text-info"></i>
                </button>
                <div class="p-1 text-center">
                    <div class="small fw-bold text-warning text-truncate" style="font-size: 0.75rem;">${tituloCorto}</div>
                    <div class="text-secondary text-truncate" style="font-size: 0.64rem;">${subRuta}</div>
                </div>
            </div>`;
        }).join('');
        html += `</div>`;
    }

    // 2. BLOQUE CLÁSICO (Píldoras de texto + botón rápido para crear su miniatura)
    if (sinImg.length > 0) {
        html += `<div class="w-100 d-flex flex-wrap gap-2">`;
        html += sinImg.map(item => {
            const safeName = _escAttrWc(item.name);
            return `
            <div class="btn-group btn-group-sm shadow-sm">
                <button type="button" class="btn btn-outline-warning" onclick="insertarWildcard('${safeName}')" title="${_escAttrWc(item.sample)}">
                    <i class="bi bi-file-text"></i> ${item.name}
                </button>
                <button type="button" class="btn btn-outline-secondary px-2" onclick="generarThumbIndividual('${safeName}', this)" title="${txtGenIa}">
                    <i class="bi bi-image text-info"></i>
                </button>
            </div>`;
        }).join('');
        html += `</div>`;
    }

    // 3. PAGINACIÓN LIGERA SI HAY MUCHOS ELEMENTOS
    if (lista.length > wcRenderLimit) {
        const restantes = lista.length - wcRenderLimit;
        const txtMore = ((typeof GartyLang !== 'undefined' && GartyLang.wild_show_more) ? GartyLang.wild_show_more : 'Mostrar más (REPLACE_N restantes)').replace('REPLACE_N', restantes);
        html += `
        <div class="w-100 text-center mt-2">
            <button type="button" class="btn btn-sm btn-outline-warning" onclick="wcRenderLimit += 120; renderizarWildcards(wildcardsVisiblesActuales);">
                <i class="bi bi-plus-circle me-1"></i> ${txtMore}
            </button>
        </div>`;
    }

    contenedor.innerHTML = html;
}

function insertarWildcard(nombre) {
    if (typeof window.insertarTagEnPrompt === 'function') {
        window.insertarTagEnPrompt(`__${nombre}__`);
    }
}

async function _pedirThumbWildcard(item) {
    const fd = new FormData();
    fd.append('action', 'generar_thumb_wildcard');
    fd.append('wildcard', item.name);
    fd.append('sample', item.sample || '');
    fd.append('template', document.getElementById('wcThumbTemplate')?.value || '{item}');
    fd.append('model_file', document.getElementById('wcThumbModelSel')?.value || '');

    const res = await fetch('procesar.php', { method: 'POST', body: fd });
    return await res.json();
}

async function generarThumbIndividual(nombre, btnEl) {
    const item = todosLosWildcards.find(w => w.name === nombre);
    if (!item) return;

    const oldHtml = btnEl ? btnEl.innerHTML : '';
    if (btnEl) { btnEl.disabled = true; btnEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }

    try {
        const data = await _pedirThumbWildcard(item);
        if (data.error) throw new Error(data.error);
        if (data.success && data.thumb) {
            item.thumb = data.thumb;
            filtrarWildcards(false);
        }
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message });
        if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = oldHtml; }
    }
}

function detenerLoteThumbsWildcards() {
    wcGenActivo = false;
}

async function iniciarLoteThumbsWildcards() {
    if (wcGenActivo) return;
    const overwrite = Boolean(document.getElementById('wcThumbOverwrite')?.checked);
    const cola = wildcardsVisiblesActuales.filter(item => overwrite || !item.thumb);

    if (cola.length === 0) {
        SwalDark.fire({
            icon: 'info',
            title: GartyLang.wild_gen_all_done_title || 'Todo listo',
            text: GartyLang.wild_gen_all_done_text || 'Todos los wildcards de este filtro ya tienen miniatura.'
        });
        return;
    }

    const htmlConfirm = (GartyLang.wild_gen_confirm_html || 'Se van a generar <b>REPLACE_N</b> miniaturas en <code>wildcards_thumbs/</code>.<br><small class="text-secondary">Puedes detener el proceso en cualquier momento y retomarlo después.</small>').replace('REPLACE_N', cola.length);

    const confirm = await SwalDark.fire({
        title: GartyLang.wild_gen_confirm_title || 'Generar miniaturas',
        html: htmlConfirm,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: GartyLang.wild_gen_btn_start || 'Iniciar',
        cancelButtonText: GartyLang.btn_cancelar || 'Cancelar'
    });
    if (!confirm.isConfirmed) return;

    wcGenActivo = true;
    const btnStart = document.getElementById('btnStartWcThumbs');
    const btnStop  = document.getElementById('btnStopWcThumbs');
    const statusEl = document.getElementById('wcThumbGenStatus');
    const progWrap = document.getElementById('wcThumbProgressWrap');
    const progBar  = document.getElementById('wcThumbProgressBar');

    if (btnStart) btnStart.disabled = true;
    if (btnStop) btnStop.classList.remove('d-none');
    if (progWrap) progWrap.classList.remove('d-none');

    let okCount = 0;
    for (let i = 0; i < cola.length; i++) {
        if (!wcGenActivo) break;
        const item = cola[i];
        if (statusEl) statusEl.innerText = `${i + 1} / ${cola.length} — ${item.name}`;
        if (progBar) progBar.style.width = Math.round(((i) / cola.length) * 100) + '%';

        try {
            const data = await _pedirThumbWildcard(item);
			if (data.error) {
                SwalDark.fire({ icon: 'warning', title: GartyLang.wild_gen_stopped_title || 'Lote detenido', text: `${item.name}: ${data.error}` });
                break;
            }
            if (data.success && data.thumb) {
                item.thumb = data.thumb;
                okCount++;
                renderizarWildcards(wildcardsVisiblesActuales);
            }
        } catch (e) {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_net_err_title || 'Error de red', text: e.message });
            break;
        }
    }

    wcGenActivo = false;
    if (btnStart) btnStart.disabled = false;
    if (btnStop) btnStop.classList.add('d-none');
    if (progBar) progBar.style.width = '100%';
    if (statusEl) statusEl.innerText = `${GartyLang.wild_gen_completed || 'Completado'} (${okCount}/${cola.length})`;
}

// --- MÓDULO: GESTOR DE PROMPTS BBDD ---
let idPromptEditando = null;

async function cargarTablaPrompts() {
    const tbody = document.getElementById('tablaPromptsBody');
    if(!tbody) return; // Parche de seguridad
    tbody.innerHTML = `<tr><td colspan="7" class="text-info"><span class="spinner-border spinner-border-sm"></span> ${GartyLang.adm_msg_load_prompts}</td></tr>`;
    
    try {
        let fd = new FormData();
        fd.append('action', 'get_prompts_bd');
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();
        
        window.promptsDBSistema = data.prompts || []; 
        
        if (data.prompts && data.prompts.length > 0) {
            const etiquetasTipos = {
                'seed_image': '🌱 ' + GartyLang.adm_pr_sd_img,
                'seed_video': '🌱 ' + GartyLang.adm_pr_sd_vid,
                'random_prompt': '🎲 ' + GartyLang.adm_pr_rnd_char,
                'chat_personality': '🗣️ ' + GartyLang.adm_pr_chat_pers,
                'chat_default': '🤖 ' + GartyLang.adm_pr_chat_def,
                'sys_prompt_chat': '💬 ' + GartyLang.adm_pr_chat_sys,
                'enhance_prompt': '✨ ' + GartyLang.adm_pr_amp_trad,
                'vision_analyst': '👁️ ' + GartyLang.adm_pr_vis_ana,
                'core_architect': '⚙️ ' + GartyLang.adm_pr_core_arq,
                'estilo_llm': '📝 ' + GartyLang.adm_pr_sty_txt,
                'estilo_sd15': '🎨 ' + GartyLang.adm_pr_sty_sd15,
                'estilo_sdxl': '⚡ ' + GartyLang.adm_pr_sty_sdxl,
                'estilo_flux': '💎 ' + GartyLang.adm_pr_sty_flux,
                'estilo_video': '🎬 ' + GartyLang.adm_pr_sty_vid
            };

            const esProPrompts = typeof APP_ENV !== 'undefined' && Boolean(APP_ENV.isPro || APP_ENV.isAdmin || APP_ENV.userRole === 'pro' || APP_ENV.userRole === 'admin');

            tbody.innerHTML = data.prompts.map(p => {
                let candado = (!esProPrompts && ['seed_video', 'estilo_video'].includes(p.tipo))
                              ? ` <span class="text-warning small fw-bold" title="${GartyLang.adm_lbl_pro_exc}">🔒 (Pro)</span>` 
                              : '';
                
                let tipoVisual = etiquetasTipos[p.tipo] || p.tipo.toUpperCase();

                return `
                <tr>
                    <td class="text-secondary">${p.id}</td>
                    <td class="fw-bold text-light text-wrap text-start" style="max-width: 350px;">${p.titulo}${candado}</td>
                    <td class="text-nowrap"><span class="badge bg-secondary text-light">${tipoVisual}</span></td>
                    <td><span class="badge border border-info text-info">${p.idioma.toUpperCase()}</span></td>
                    <td class="small text-muted text-nowrap">${p.parametros ? '⚙️ ' + GartyLang.lbl_yes : '-'}</td>
                    <td>
                        <div class="form-check form-switch d-flex justify-content-center m-0">
                            <input class="form-check-input border-info" type="checkbox" ${p.activo == 1 ? 'checked' : ''} onchange="cambiarEstadoPrompt(${p.id}, this.checked)">
                        </div>
                    </td>
					<td class="text-nowrap">
                        <button class="btn btn-sm btn-info shadow-sm me-1" onclick="duplicarRegistro(${p.id})" title="${GartyLang.btn_duplicar}"><i class="bi bi-copy"></i></button>
                        <button class="btn btn-sm btn-warning me-1" onclick="cargarPromptEnFormulario(${p.id})" title="${GartyLang.btn_editar}"><i class="bi bi-pencil-fill"></i></button>
                        <button class="btn btn-sm btn-outline-danger shadow-sm" onclick="borrarPromptBD(${p.id})" title="${GartyLang.btn_eliminar}"><i class="bi bi-trash3-fill"></i></button>
                    </td>
                </tr>
                `;
            }).join('');
        } else {
            tbody.innerHTML = `<tr><td colspan="7" class="text-warning fw-bold py-4">${GartyLang.adm_msg_empty_prompts}</td></tr>`;
        }
		
		// 👇 NUEVO: Reaplicar los filtros dobles (Tipo e Idioma) tras reconstruir la tabla 👇
        setTimeout(() => {
            const filtroTipo = document.getElementById('filtroTipoPrompt');
            const filtroIdioma = document.getElementById('filtroIdiomaPrompt');
            
            // Si existe la función (debería estar en modelos.js) y algún filtro está activo, la lanzamos
            if (typeof window.filtrarPromptsAvanzado === 'function') {
                if ((filtroTipo && filtroTipo.value !== "") || (filtroIdioma && filtroIdioma.value !== "")) {
                    window.filtrarPromptsAvanzado();
                }
            }
        }, 50);
        // 👆 HASTA AQUÍ 👆
		
    } catch(e) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-danger py-4">${GartyLang.err_conexion}</td></tr>`;
    }
}

function cargarPromptEnFormulario(id) {
    const prompt = window.promptsDBSistema.find(p => p.id == id);
    if (!prompt) return;
	
	const esProPrompts = typeof APP_ENV !== 'undefined' && Boolean(APP_ENV.isPro || APP_ENV.isAdmin || APP_ENV.userRole === 'pro' || APP_ENV.userRole === 'admin');
    if (!esProPrompts && ['seed_video', 'estilo_video'].includes(prompt.tipo)) {
        SwalDark.fire({ icon: 'info', title: 'PRO', text: GartyLang.err_pro_video || 'Los prompts del Estudio de Vídeo son exclusivos para usuarios PRO.' });
        return;
    }

    idPromptEditando = id;

    // Blindaje: Comprobamos que cada caja existe antes de inyectar datos
    const elTitulo = document.getElementById('prTitulo');
    if (elTitulo) elTitulo.value = prompt.titulo || '';

    const elTipo = document.getElementById('prTipo');
    if (elTipo) elTipo.value = prompt.tipo || '';

    const elParams = document.getElementById('prParams');
    if (elParams) elParams.value = prompt.parametros || ''; 

    const elTexto = document.getElementById('prTexto');
    if (elTexto) elTexto.value = prompt.prompt_texto || '';

    // --- BLINDAJE ABSOLUTO DEL DESPLEGABLE DE IDIOMA ---
    const selIdioma = document.getElementById('prIdioma');
    if (selIdioma) {
        selIdioma.disabled = false; // Forzamos que se despierte
        let idiomaBD = String(prompt.idioma || 'es').trim().toLowerCase();
        
        // 1. Intento directo normal
        selIdioma.value = idiomaBD;
        
        // 2. Si se ha quedado tonto, buscamos la opción a lo bruto
        if (selIdioma.selectedIndex === -1 || selIdioma.value === "") {
            for (let i = 0; i < selIdioma.options.length; i++) {
                let valorOpcion = selIdioma.options[i].value.trim().toLowerCase();
                let textoOpcion = selIdioma.options[i].text.trim().toLowerCase();
                
                if (valorOpcion === idiomaBD || textoOpcion === idiomaBD || valorOpcion.includes(idiomaBD)) {
                    selIdioma.selectedIndex = i;
                    break;
                }
            }
        }
        
        // 3. ¡EL MARTILLAZO PARA PLUGINS VISUALES!
        // A) Disparo nativo para JS moderno
        selIdioma.dispatchEvent(new Event('change', { bubbles: true }));
        
        // B) Disparo jQuery para Select2 / Bootstrap Select
        if (typeof window.jQuery !== 'undefined') {
            window.jQuery(selIdioma).trigger('change');
            
            // Si por casualidad usa Bootstrap-Select (selectpicker), lo forzamos a redibujarse
            if (typeof window.jQuery.fn.selectpicker !== 'undefined') {
                window.jQuery(selIdioma).selectpicker('refresh');
            }
        }
    }
    // --------------------------------------------------

    const btnGuardar = document.querySelector('button[onclick="guardarPromptBD()"]');
    if (btnGuardar) {
        btnGuardar.innerHTML = '<i class="bi bi-pencil-square"></i> Actualizar Prompt';
        btnGuardar.classList.remove('btn-info', 'text-dark');
        btnGuardar.classList.add('btn-warning', 'text-dark');
    }

    const formEl = document.getElementById('formNuevoPrompt');
    if (formEl) formEl.scrollIntoView({ behavior: 'smooth' });
}

async function guardarPromptBD() {
    const titulo = document.getElementById('prTitulo') ? document.getElementById('prTitulo').value.trim() : '';
    const tipo = document.getElementById('prTipo') ? document.getElementById('prTipo').value : '';
    const parametros = document.getElementById('prParams') ? document.getElementById('prParams').value.trim() : '';
    const texto = document.getElementById('prTexto') ? document.getElementById('prTexto').value.trim() : '';
    
    // Captura segura del idioma
    const selIdioma = document.getElementById('prIdioma');
    const idioma = selIdioma ? selIdioma.value : 'es';

    if(!titulo || !texto) {
        SwalDark.fire({icon: 'error', title: GartyLang.swal_miss_data_title, text: GartyLang.swal_prompt_req_text});
        return;
    }

    let fd = new FormData();
    if (idPromptEditando !== null) {
        fd.append('action', 'update_prompt_bd');
        fd.append('id', idPromptEditando);
    } else {
        fd.append('action', 'save_prompt_bd');
    }

    fd.append('titulo', titulo); 
    fd.append('tipo', tipo);
    fd.append('idioma', idioma); 
    fd.append('parametros', parametros);
    fd.append('prompt_texto', texto);

    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();
        
        if(data.success) {
            const formEl = document.getElementById('formNuevoPrompt');
            if (formEl) formEl.reset();
            
            idPromptEditando = null;
            
            const btnGuardar = document.querySelector('button[onclick="guardarPromptBD()"]');
            if (btnGuardar) {
                btnGuardar.innerHTML = `<i class="bi bi-save"></i> ${GartyLang.btn_save_prompt}`;
                btnGuardar.classList.remove('btn-warning');
                btnGuardar.classList.add('btn-info');
            }

            cargarTablaPrompts();
            SwalDark.fire({icon: 'success', title: GartyLang.swal_op_completed, timer: 1500, showConfirmButton: false});
        } else if (data.error) {
            SwalDark.fire({icon: 'warning', title: GartyLang.swal_err_title || 'Atención', text: data.error});
        }
    } catch(e) {
        SwalDark.fire({icon: 'error', title: GartyLang.swal_err_title, text: GartyLang.swal_err_conn_prob});
    }
}

async function borrarPromptBD(id) {
    // 🛡️ BLINDAJE: Buscamos el título en memoria para evitar errores de comillas
    const prompt = window.promptsDBSistema.find(p => p.id == id);
    const titulo = prompt ? prompt.titulo : 'este prompt';

    const confirm = await SwalDark.fire({ 
        title: GartyLang.swal_del_prompt_title, 
        text: `${GartyLang.swal_del_prompt_text1} "${titulo}" ${GartyLang.swal_del_prompt_text2}`, 
        icon: 'warning', 
        showCancelButton: true, 
        confirmButtonColor: '#d33', 
        cancelButtonColor: '#6c757d',
        confirmButtonText: GartyLang.btn_siborrar,
        cancelButtonText: GartyLang.btn_cancelar
    });
    
    if (confirm.isConfirmed) {
        let fd = new FormData(); 
        fd.append('action', 'delete_prompt_bd'); 
        fd.append('id', id);
        
        try { 
            let res = await fetch('procesar.php', { method: 'POST', body: fd }); 
            let data = await res.json();
            if(data.success || data.mensaje) {
                cargarTablaPrompts();
                SwalDark.fire({icon: 'success', title: GartyLang.swal_deleted_title, timer: 1000, showConfirmButton: false});
            }
        } catch(e) {
            console.error(GartyLang.log_err_delete, e);
        }
    }
}

async function duplicarRegistro(id) {
    // 🛡️ BLINDAJE: Buscamos el título en memoria
    const prompt = window.promptsDBSistema.find(p => p.id == id);
    const titulo = prompt ? prompt.titulo : 'este prompt';

    const confirm = await SwalDark.fire({
        title: GartyLang.swal_dup_title,
        text: `${GartyLang.swal_dup_text1} "${titulo}" ${GartyLang.swal_dup_text2}`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: GartyLang.btn_si_duplicar,
        cancelButtonText: GartyLang.btn_cancelar
    });
    
    if (confirm.isConfirmed) {
        let fd = new FormData();
        fd.append('action', 'duplicar_prompt');
        fd.append('id', id);

        try {
            let res = await fetch('procesar.php', { method: 'POST', body: fd });
            let data = await res.json();
            if (data.success || data.mensaje) {
                cargarTablaPrompts();
                SwalDark.fire({icon: 'success', title: GartyLang.swal_duplicated, timer: 1000, showConfirmButton: false});
            }    
        } catch(e) {
            console.error(GartyLang.log_err_duplicate, e);
        }
    }
}

async function cambiarEstadoPrompt(id, estado) {
    let fd = new FormData(); 
    fd.append('action', 'toggle_prompt_bd'); 
    fd.append('id', id); 
    fd.append('estado', estado ? 1 : 0);
    
    try {
        await fetch('procesar.php', { method: 'POST', body: fd });
    } catch(e) {
        console.error(GartyLang.log_err_toggle_state, e);
    }
}

// ==============================================================================
// --- MÓDULO: EMBEDDINGS (TEXTUAL INVERSION) ---
// ==============================================================================
let todosLosEmbeddings = {};

async function abrirModalEmbeddings() {
    const modal = new bootstrap.Modal(document.getElementById('modalEmbeddings'));
    modal.show();
    
    // Solo cargamos del servidor la primera vez, luego usamos la memoria
    if (Object.keys(todosLosEmbeddings).length === 0) {
        const fd = new FormData();
        fd.append('action', 'get_embeddings');
        try {
            const res = await fetch('procesar.php', { method: 'POST', body: fd });
            const data = await res.json();
            
            if (data.error) {
                document.getElementById('listaEmbeddings').innerHTML = `<span class="text-danger"><i class="bi bi-x-circle"></i> ${data.error}</span>`;
                return;
            }

            if (data.embeddings) {
                todosLosEmbeddings = data.embeddings;
                renderizarEmbeddings(todosLosEmbeddings);
            }
        } catch(e) {
            const txtErrConn = typeof GartyLang !== 'undefined' && GartyLang.emb_err_conn ? GartyLang.emb_err_conn : 'Error de conexión';
			document.getElementById('listaEmbeddings').innerHTML = `<span class="text-muted"><i class="bi bi-wifi-off"></i> ${txtErrConn}</span>`;
        }
    } else {
        document.getElementById('buscadorEmbeddings').value = "";
        renderizarEmbeddings(todosLosEmbeddings);
    }
    
    setTimeout(() => document.getElementById('buscadorEmbeddings').focus(), 500);
}

function renderizarEmbeddings(listaAgrupada) {
    const contenedor = document.getElementById('listaEmbeddings');
    
    if (Object.keys(listaAgrupada).length === 0) {
        const txtNotFound = typeof GartyLang !== 'undefined' && GartyLang.emb_not_found ? GartyLang.emb_not_found : 'No se encontraron embeddings.';
		contenedor.innerHTML = `<span class="text-muted w-100 text-center mt-3"><i class="bi bi-search"></i> ${txtNotFound}</span>`;
        return;
    }

    let htmlFinal = '';

    for (const [carpeta, archivos] of Object.entries(listaAgrupada)) {
        if (archivos.length === 0) continue;

        htmlFinal += `
            <div class="embedding-group mb-2">
                <h6 class="text-secondary fw-bold border-bottom border-secondary pb-1 mb-2" style="font-size: 0.85rem; text-transform: uppercase;">
                    <i class="bi bi-folder2-open"></i> ${carpeta}
                </h6>
                <div class="d-flex flex-wrap gap-2">
                    ${archivos.map(e => `
                        <button class="btn btn-sm btn-outline-danger rounded-pill shadow-sm" onclick="insertarEmbedding('${e}')">
                            <i class="bi bi-gem"></i> ${e}
                        </button>
                    `).join('')}
                </div>
            </div>
        `;
    }

    contenedor.innerHTML = htmlFinal;
}

function filtrarEmbeddings() {
    const texto = document.getElementById('buscadorEmbeddings').value.toLowerCase();
    const filtrados = {};

    for (const [carpeta, archivos] of Object.entries(todosLosEmbeddings)) {
        const archivosFiltrados = archivos.filter(e => e.toLowerCase().includes(texto));
        if (archivosFiltrados.length > 0) {
            filtrados[carpeta] = archivosFiltrados;
        }
    }
    
    renderizarEmbeddings(filtrados);
}

function insertarEmbedding(nombre) {
    if (typeof window.insertarTagEnPrompt === 'function') {
        window.insertarTagEnPrompt(`embedding:${nombre}`);
    }
}