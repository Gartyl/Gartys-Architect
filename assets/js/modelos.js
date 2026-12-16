// ==============================================================================
// --- MODELOS.JS: GESTIÓN DE MODELOS, OLLAMA, LORAS, CIVITAI E IDIOMAS ---
// ==============================================================================

window.misModelosOllama = []; 
window.modelosDBSistema = []; 
let allCheckpoints = [];
let allUnets = [];
let allControlNets = [];
let allUpscalers = [];
let allAdetailers = [];
let loadedLoras = []; 
let filteredLoras = [];
let loadedRefMods = []; 

// --- MÓDULO: OLLAMA ---
async function cargarModelosOllama() {
    try {
        let fd = new FormData();
        fd.append('action', 'get_ollama_models');
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.error) {
            SwalDark.fire({
                icon: 'error',
                title: GartyLang.swal_ollama_err_title,
                text: data.error,
                confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}`
            });
            return; 
        }
        
        if (data.models && data.models.length > 0) {
            window.misModelosOllama = data.models;
            inyectarModelosOllama();
        } else {
            console.warn(GartyLang.log_ollama_warn_empty);
        }
    } catch (e) { 
        console.error(GartyLang.log_ollama_err_conn, e); 
    }
}

function inyectarModelosOllama() {
    const llmSel = document.getElementById('llmModelSelector'); 
    if (!llmSel) return;

    const modeloPrevio = llmSel.value;
    
    // 👇 LIMPIO: Como ya no existe la pestaña [VISION], el desplegable siempre carga los modelos de chat
    const catDB = 'chat';
    
    const llmsDB = window.modelosDBSistema ? window.modelosDBSistema.filter(m => m.categoria === catDB && m.motor === 'ollama') : [];

    if (llmsDB.length > 0) {
        llmSel.innerHTML = '';
        llmsDB.forEach((m, index) => {
            const opt = document.createElement('option');
            opt.value = m.id; 
            opt.innerText = m.nombre_visual;
            if (modeloPrevio && modeloPrevio == m.id) opt.selected = true;
            else if (!modeloPrevio && index === 0) opt.selected = true;
            llmSel.appendChild(opt);
        });
    } else {
        // --- CIRUGÍA: FALLBACK DE OLLAMA ELIMINADO ---
        llmSel.innerHTML = '<option value="" disabled selected>⚠️ ' + (GartyLang.opt_no_compat_models || 'Registra un modelo en Administración') + '</option>';
    }
}

// --- MÓDULO: SELECCIÓN Y FILTRADO DE MODELOS GRÁFICOS ---
window.autoSelectModelByTag = function(tag) {
    const sel = document.getElementById('modelSelector');
    if (!sel) return;

    let keyword = '';
    switch(tag) {
        case '[SD15]': keyword = 'sd15'; break;
		case '[SDXL]': keyword = 'sdxl'; break;
		case '[NATURAL_IMAGE]': keyword = 'flux'; break;
		case '[VIDEO]': keyword = 'video'; break; 
        default: return; 
    }

    for (let i = 0; i < sel.options.length; i++) {
        let optionText = sel.options[i].text.toLowerCase();
        let optionValue = sel.options[i].value.toLowerCase();
        if (optionText.includes(keyword) || optionValue.includes(keyword)) {
            sel.selectedIndex = i;
            sel.dispatchEvent(new Event('change')); 
            break; 
        }
    }
};

function getFilteredItems(itemsList, category) {
    const graphCategories = ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[CHAT]', '[VIDEO]'];
    if (!graphCategories.includes(category)) return [];

    let filtered = [];
    if (category === '[SD15]') {
        filtered = itemsList.filter(m => m.toLowerCase().includes('sd15') || m.toLowerCase().includes('v15'));
    } else if (category === '[SDXL]') { 
        filtered = itemsList.filter(m => {
            const low = m.toLowerCase();
            return low.includes('sdxl') || low.includes('illustrious') || low.includes('zavy') || low.includes('sdxl_c') || low.includes('xl');
        });
    } else if (category === '[NATURAL_IMAGE]') {
        filtered = itemsList.filter(m => {
            const low = m.toLowerCase();
            // AÑADIDO: moss, anima y chroma a la lista de arquitecturas naturales permitidas
            const isNatural = low.includes('flux') || low.includes('klein') || low.includes('kontext') || low.includes('sd35') || low.includes('sd3.5') || low.includes('sd3_5') || low.includes('z-image') || low.includes('zimage') || low.includes('z_image') || low.includes('qwen') || low.includes('krea2') || low.includes('krea-2') || low.includes('hunyuan') || low.includes('hidream') || low.includes('anima') || low.includes('chroma') || low.includes('moss') || low.includes('fibo');
			const isNotSdxl = !low.includes('sdxl') && !low.includes('sdxl_c');
            return isNatural && isNotSdxl;
        });
    } else if (category === '[VIDEO]') {
        filtered = itemsList.filter(m => {
            const low = m.toLowerCase();
            return low.includes('video') || low.includes('wan') || low.includes('ltx') || low.includes('qwen') || low.includes('minimax');
        });
    // 👇 LIMPIO: Solo queda [CHAT]
    } else if (category === '[CHAT]') {
        filtered = itemsList;
    } else {
        filtered = itemsList;
    }

    if (typeof APP_ENV.isAdmin !== 'undefined' && !APP_ENV.isAdmin) {
    filtered = filtered.filter(m => !/_c[\/\\]/i.test(m));
	}
    return filtered;
}

async function loadModelsAndLoras() {
    try {
        const fdModels = new FormData();
        fdModels.append('action', 'get_checkpoints');
        const resModels = await fetch('procesar.php', { method: 'POST', body: fdModels });
        const textModels = await resModels.text();
        
        try {
            const dataModels = JSON.parse(textModels);
            allCheckpoints = dataModels.checkpoints || [];
            allUnets = dataModels.unets || [];
            allControlNets = dataModels.controlnets || [];
            allUpscalers = dataModels.upscalers || [];
            allAdetailers = dataModels.adetailers || []; // <-- NUEVO
        } catch(err) { }
        
        updateModelFilter(document.getElementById('selector').value);
        
        const upsel = document.getElementById('upscaleModelSelector');
        if(upsel) {
            upsel.innerHTML = '<option value="">' + GartyLang.opt_select_model + '</option>';
            if(allUpscalers.length > 0) {
                allUpscalers.forEach(m => {
                    const opt = document.createElement('option'); opt.value = m; opt.textContent = m.split(/[\\/]/).pop();
                    upsel.appendChild(opt);
                });
            } else {
                const popularUpscalers = ['4x-UltraSharp.pth', 'RealESRGAN_x4plus.pth', '4x_NMKD-Siax_200k.pth', '8x_NMKD-Superscale_150000_G.pth'];
                popularUpscalers.forEach(m => {
                    const opt = document.createElement('option'); opt.value = m; opt.textContent = m; upsel.appendChild(opt);
                });
            }
        }
		
		// --- NUEVO: RELLENAR DESPLEGABLE DE ADETAILER ---
        const adSel = document.getElementById('adetailer_model');
        if (adSel) {
            adSel.innerHTML = '';
            if (allAdetailers.length > 0) {
                allAdetailers.forEach(m => {
                    const opt = document.createElement('option'); 
                    opt.value = m; 
                    // Limpiamos la ruta para que en el menú se vea bonito solo el nombre (ej. "hand_yolov8s.pt")
                    opt.textContent = m.split(/[\\/]/).pop(); 
                    adSel.appendChild(opt);
                });
            } else {
                // Fallback de seguridad si no detecta la carpeta o está vacía
                adSel.innerHTML = '<option value="bbox/face_yolov8m.pt">face_yolov8m.pt</option>';
            }
        }
        // ------------------------------------------------
		
    } catch(e) {}

    try {
        const fdLoras = new FormData();
        fdLoras.append('action', 'get_loras');
        const resLoras = await fetch('procesar.php', { method: 'POST', body: fdLoras });
        const dataLoras = await resLoras.json();
		if (Array.isArray(dataLoras.refmods)) {
			loadedRefMods = dataLoras.refmods;
			if (typeof refreshRefModSelects === 'function') refreshRefModSelects();
		}
        if (dataLoras.loras && dataLoras.loras.length > 0) {
            loadedLoras = dataLoras.loras;
            updateLoraFilter(document.getElementById('selector').value); 
        }
    } catch(e) {}   
}

function updateModelFilter(category) {
    const modelSel = document.getElementById('modelSelector');
    const modelBlock = document.getElementById('modelBlock');
    if (!modelSel || !modelBlock) return;
    
    const graphCategories = ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[CHAT]', '[VIDEO]'];
    if (!graphCategories.includes(category)) { modelBlock.style.display = "none"; return; }
    
    // 👇 1. NUEVO: Guardamos el modelo seleccionado antes de borrar la lista
    const valorActual = modelSel.value;
    
    modelBlock.style.display = "block";
    modelSel.innerHTML = "";

    const mapaCategorias = { '[SD15]': 'sd15', '[SDXL]': 'sdxl', '[NATURAL_IMAGE]': 'flux', '[VIDEO]': 'video' };
    const catDB = mapaCategorias[category] || '';
    
   const modelosFiltradosDB = window.modelosDBSistema ? window.modelosDBSistema.filter(m => {
        if (m.categoria && m.categoria.toLowerCase().startsWith('sys_')) return false;
        const esMinimax = (m.nombre_archivo || '').toLowerCase().includes('minimax') || (m.nombre_visual || '').toLowerCase().includes('minimax');
        const esMinimaxImg = esMinimax && ((m.nombre_archivo || '').toLowerCase().includes('image') || (m.nombre_visual || '').toLowerCase().includes('image'));
        const esSeedVR2 = (m.nombre_archivo || '').toLowerCase().includes('seedvr2') || (m.nombre_visual || '').toLowerCase().includes('seedvr2');

        if (category === '[CHAT]') return m.motor === 'comfyui' && !esSeedVR2 && (m.categoria.toLowerCase() !== 'video' || esMinimax);
        if (category === '[NATURAL_IMAGE]' && (esMinimax || esSeedVR2) && m.motor === 'comfyui') return true;
        if (category === '[VIDEO]' && ((esMinimax && !esMinimaxImg) || esSeedVR2) && m.motor === 'comfyui') return true;

        return (m.categoria && m.categoria.toLowerCase() === catDB) && m.motor === 'comfyui';
    }) : [];

    if (modelosFiltradosDB.length > 0) {
        // Si estamos en el Chat, agrupamos por familias para mantener el orden visual
        if (category === '[CHAT]') {
            const grupos = {};
            const etiquetasGrupos = {
                'sd15': '🎨 SD 1.5 (Estándar)',
                'sdxl': '⚡ SDXL / Illustrious',
                'flux': '💎 DiT (Flux / Krea / Anima / Qwen / MOSS)'
            };

            // Clasificamos los modelos en sus grupos
            modelosFiltradosDB.forEach(m => {
                const catKey = m.categoria ? m.categoria.toLowerCase() : 'otros';
                if (!grupos[catKey]) grupos[catKey] = [];
                grupos[catKey].push(m);
            });

            // Creamos los OptGroups y metemos las opciones dentro
            for (const cat in grupos) {
                const optGroup = document.createElement('optgroup');
                optGroup.label = etiquetasGrupos[cat] || cat.toUpperCase();
                
                grupos[cat].forEach(m => {
                    const opt = document.createElement('option');
					opt.value = m.id;
					if (m.categoria) opt.dataset.categoria = m.categoria;
					if (m.nombre_archivo) opt.dataset.archivo = m.nombre_archivo;
					opt.textContent = m.nombre_visual;
                    optGroup.appendChild(opt);
                });
                modelSel.appendChild(optGroup);
            }
        } else {
            // Comportamiento normal (sin grupos) para las pestañas de generación dedicadas
            modelosFiltradosDB.forEach(m => {
                const opt = document.createElement('option');
                opt.value = m.id;
                if (m.categoria) opt.dataset.categoria = m.categoria;
                if (m.nombre_archivo) opt.dataset.archivo = m.nombre_archivo;
                opt.textContent = m.nombre_visual;
                modelSel.appendChild(opt);
            });
        }
    } else {
        // --- CIRUGÍA: FALLBACK ELIMINADO ---
        // Si no hay modelos en la Base de Datos para esta categoría, forzamos a que lo registren.
        modelSel.innerHTML = '<option value="" disabled selected>⚠️ ' + (GartyLang.opt_no_compat_models || 'Registra un modelo en Administración') + '</option>';
    }
	
	// 👇 2. NUEVO: Restauramos el valor si el modelo sigue existiendo tras refrescar
    if (valorActual) {
        const existe = Array.from(modelSel.options).some(opt => opt.value === valorActual);
        if (existe) {
            modelSel.value = valorActual;
        }
    }
	
	if (modelSel.selectedIndex !== -1 && modelSel.options[modelSel.selectedIndex].disabled) {
        const primeraLibre = Array.from(modelSel.options).find(opt => !opt.disabled && opt.value !== '');
        if (primeraLibre) modelSel.value = primeraLibre.value;
    }

    const cnSel = document.getElementById('cnModelSelector');
    if(cnSel) {
        if(allControlNets.length > 0) {
            cnSel.innerHTML = '<option value="">' + GartyLang.opt_select_model + '</option>';
            let filteredCn = allControlNets; 
            if (!APP_ENV.isAdmin) {
				filteredCn = filteredCn.filter(m => !/_c[\/\\]/i.test(m));
			}
            filteredCn.forEach(m => {
                const opt = document.createElement('option'); opt.value = m; opt.textContent = m.split(/[\\/]/).pop();
                cnSel.appendChild(opt);
            });
        } else {
            cnSel.innerHTML = '<option value="">' + GartyLang.opt_empty_cn_folder + '</option>';
        }
    }
    if (typeof syncLorasWithSelectedModel === 'function') syncLorasWithSelectedModel();
}

function updateLoraFilter(category) {
    const graphCategories = ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[CHAT]', '[VIDEO]'];
    
    // --- CERROJO INTELIGENTE DE MODELOS ---
    const modelSel = document.getElementById('modelSelector');
    let modeloSeleccionado = "";
    let esModeloValido = true;

    if (modelSel && modelSel.selectedIndex !== -1) {
        let opcion = modelSel.options[modelSel.selectedIndex];
        if (opcion.disabled || opcion.value === "" || opcion.text.includes('⚠️')) {
            esModeloValido = false;
        } else {
            modeloSeleccionado = (opcion.text + " " + opcion.value + " " + (opcion.dataset.archivo || "")).toLowerCase();
        }
    } else {
        esModeloValido = false;
    }

    if (!graphCategories.includes(category) || !esModeloValido) { 
        filteredLoras = []; 
    } else { 
        let tempLoras = [];
        
        // Helper: Detecta si el LoRA está dentro de una carpeta base o en cualquiera de sus subcarpetas
        const estaEnCarpeta = (ruta, carpetas) => {
            const norm = ruta.toLowerCase().replace(/\\/g, '/');
            const lista = Array.isArray(carpetas) ? carpetas : [carpetas];
            return lista.some(c => {
                const base = c.toLowerCase();
                return norm.startsWith(base + '/') || norm.includes('/' + base + '/');
            });
        };

        // Helper: Detecta si un archivo o ruta pertenece a Qwen 2.1
        const esRutaQwen21 = (ruta) => {
            const low = ruta.toLowerCase();
            const fileName = low.split(/[\\/]/).pop();
            return estaEnCarpeta(ruta, ['qwen21', 'qwen2.1', 'qwen-2.1', 'qwen_2.1']) ||
                   fileName.startsWith('q21_') ||
                   low.includes('qwen21') || low.includes('qwen2.1') || low.includes('qwen-2.1') || low.includes('qwen_2.1');
        };
        
        // Helper: Detecta si un archivo o ruta pertenece a LTX 2.3 o LTX 2.5 (Arquitectura 22B)
        const esRutaLtx23_25 = (ruta) => {
            const low = ruta.toLowerCase();
            const fileName = low.split(/[\\/]/).pop();
            return estaEnCarpeta(ruta, ['ltx23', 'ltx2.3', 'ltx-2.3', 'ltx_2.3', 'ltx25', 'ltx2.5', 'ltx-2.5', 'ltx_2.5']) ||
                   fileName.startsWith('ltx23_') || fileName.startsWith('ltx25_') ||
                   low.includes('ltx23') || low.includes('ltx2.3') || low.includes('ltx-2.3') || low.includes('ltx_2.3') ||
                   low.includes('ltx25') || low.includes('ltx2.5') || low.includes('ltx-2.5') || low.includes('ltx_2.5');
        };

        // --- DETERMINAR LA ARQUITECTURA ---
        let targetArch = category; 
        
        if (category === '[CHAT]') {
            if (modeloSeleccionado.includes('sd15') || modeloSeleccionado.includes('v15')) targetArch = '[SD15]';
            else if (modeloSeleccionado.includes('sdxl') || modeloSeleccionado.includes('xl')) targetArch = '[SDXL]';
            else if (modeloSeleccionado.includes('video') || modeloSeleccionado.includes('wan') || modeloSeleccionado.includes('ltx') || modeloSeleccionado.includes('minimax') || (modeloSeleccionado.includes('hunyuan') && modeloSeleccionado.includes('video'))) targetArch = '[VIDEO]';
            else targetArch = '[NATURAL_IMAGE]';
        }

        // 2. Filtramos la lista maestra de LoRAs (loadedLoras) según la arquitectura exacta
        if (targetArch === '[SD15]') {
            tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, ['sd15', 'v15', 'sd1.5']) || m.toLowerCase().includes('sd15') || m.toLowerCase().includes('v15'));
        } else if (targetArch === '[SDXL]') {
            tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, ['sdxl', 'xl', 'illustrious', 'pony']) || m.toLowerCase().includes('sdxl') || m.toLowerCase().includes('xl'));
        } else if (targetArch === '[NATURAL_IMAGE]') {
            // === FILTRO AISLADO POR ARQUITECTURAS DiT / VLM ===
            const esModeloQwen21 = modeloSeleccionado.includes('qwen') && (modeloSeleccionado.includes('2.1') || modeloSeleccionado.includes('21') || modeloSeleccionado.includes('2_1'));

            if (modeloSeleccionado.includes('seedvr2')) {
                tempLoras = [];
            } else if (modeloSeleccionado.includes('chroma') && !modeloSeleccionado.includes('zavy')) {
			    tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, 'chroma'));
            } else if (modeloSeleccionado.includes('ideogram')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, ['ideogram4', 'ideogram']) || m.toLowerCase().includes('ideogram4'));
            } else if (modeloSeleccionado.includes('minimax')) {
                // MINIMAX H3 (Cuando se usa en la pestaña de Imagen Estática / R2I)
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, ['minimax_h3', 'minimax']) || m.toLowerCase().includes('minimax'));
            } else if (modeloSeleccionado.includes('flux3') || modeloSeleccionado.includes('flux-3') || modeloSeleccionado.includes('flux_3') || modeloSeleccionado.includes('flux.3')) {
                // FLUX 3 y FLUX 3 KLEIN
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    let fileName = low.split(/[\\/]/).pop();
                    return estaEnCarpeta(m, ['flux3', 'flux-3', 'flux_3']) || fileName.startsWith('f3_') || low.includes('flux3') || low.includes('flux-3') || low.includes('flux_3');
                });
            } else if (modeloSeleccionado.includes('flux2') || modeloSeleccionado.includes('flux-2') || modeloSeleccionado.includes('flux_2') || modeloSeleccionado.includes('klein')) {
                // FLUX 2 y FLUX 2 KLEIN (Excluyendo Flux 3)
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    let fileName = low.split(/[\\/]/).pop();
                    const esF3 = estaEnCarpeta(m, ['flux3', 'flux-3', 'flux_3']) || fileName.startsWith('f3_') || low.includes('flux3') || low.includes('flux-3') || low.includes('flux_3');
                    return (estaEnCarpeta(m, ['flux2', 'flux-2', 'flux_2', 'klein']) || fileName.startsWith('f2_') || low.includes('flux2') || low.includes('flux-2')) && !esF3;
                });
            } else if (modeloSeleccionado.includes('flux') || modeloSeleccionado.includes('kontext')) {
                // FLUX 1 y KONTEXT (Excluyendo estrictamente Flux 2, Flux 3 y Klein)
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    let fileName = low.split(/[\\/]/).pop();
                    const esF2oF3 = estaEnCarpeta(m, ['flux2', 'flux-2', 'flux_2', 'flux3', 'flux-3', 'flux_3', 'klein']) ||
                                    fileName.startsWith('f2_') || fileName.startsWith('f3_') ||
                                    low.includes('flux2') || low.includes('flux-2') || low.includes('flux3') || low.includes('flux-3') || low.includes('klein');
                    return (estaEnCarpeta(m, ['flux', 'flux1', 'kontext']) || fileName.startsWith('f1_') || low.includes('flux')) && !esF2oF3;
                });
            } else if (esModeloQwen21) {
                // QWEN-IMAGE 2.1 (Aislado de Qwen 2.0 / 2511)
                tempLoras = loadedLoras.filter(m => esRutaQwen21(m));
            } else if (modeloSeleccionado.includes('qwen')) {
                // QWEN-IMAGE 2.0 / 2511 (Excluyendo estrictamente los de Qwen 2.1)
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    let fileName = low.split(/[\\/]/).pop();
                    return (estaEnCarpeta(m, ['qwen', 'qwen2', 'qwen2.0', 'qwen_2']) || fileName.startsWith('q2_') || low.includes('qwen')) && !esRutaQwen21(m);
                });
            } else if (modeloSeleccionado.includes('z-image') || modeloSeleccionado.includes('zimage') || modeloSeleccionado.includes('z_image')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, ['zimage', 'z-image', 'z_image']) || m.toLowerCase().includes('zimage') || m.toLowerCase().includes('z-image'));
            } else if (modeloSeleccionado.includes('krea2') || modeloSeleccionado.includes('krea-2') || modeloSeleccionado.includes('krea 2')) {
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    return estaEnCarpeta(m, ['krea2', 'krea-2', 'krea']) || low.includes('krea2') || low.includes('krea-2');
                });
            } else if (modeloSeleccionado.includes('sd3') || modeloSeleccionado.includes('3.5')) {
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    return estaEnCarpeta(m, ['sd3', 'sd35', 'sd3.5', 'sd3_5']) || low.includes('sd3') || low.includes('3.5');
                });
            } else if (modeloSeleccionado.includes('hunyuan') && !modeloSeleccionado.includes('video')) {
                // HUNYUAN IMAGE 2.1 (Excluyendo LoRAs de Hunyuan Video)
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    const esHunyuanVideo = estaEnCarpeta(m, ['hunyuan_video', 'hunyuanvideo', 'hunyuan_vid']) || low.includes('video') || low.includes('t2v') || low.includes('i2v');
                    return (estaEnCarpeta(m, ['hunyuan', 'hunyuan_image', 'hunyuanimage']) || low.includes('hunyuan')) && !esHunyuanVideo;
                });
            } else if (modeloSeleccionado.includes('hidream')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, 'hidream') || m.toLowerCase().includes('hidream'));
            } else if (modeloSeleccionado.includes('anima')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, 'anima') || m.toLowerCase().includes('anima'));
            } else if (modeloSeleccionado.includes('moss')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, 'moss') || m.toLowerCase().includes('moss'));
            } else if (modeloSeleccionado.includes('fibo')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, 'fibo') || m.toLowerCase().includes('fibo'));
            } else {
                tempLoras = loadedLoras.filter(m => {
                    const low = m.toLowerCase();
                    return low.includes('flux') || low.includes('sd35') || low.includes('sd3.5') || low.includes('sd3_5') || low.includes('zimage') || low.includes('z_image') || low.includes('z-image') || low.includes('qwen') || low.includes('krea2') || low.includes('krea-2') || low.includes('hunyuan') || low.includes('hidream') || low.includes('ideogram4') || low.includes('anima') || low.includes('moss') || low.includes('fibo') || low.includes('minimax');
                });
            }
        } else if (targetArch === '[VIDEO]') {
            const esModeloLtx23_25 = modeloSeleccionado.includes('ltx') && (
                modeloSeleccionado.includes('23') || modeloSeleccionado.includes('2.3') || modeloSeleccionado.includes('2_3') ||
                modeloSeleccionado.includes('25') || modeloSeleccionado.includes('2.5') || modeloSeleccionado.includes('2_5')
            );
			
			if (modeloSeleccionado.includes('seedvr2')) {
                tempLoras = [];
            } else if (modeloSeleccionado.includes('wan')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, 'wan') || m.toLowerCase().includes('wan'));
            } else if (esModeloLtx23_25) {
                // LTX 2.3 y LTX 2.5 (Arquitectura 22B - Carpeta ltx25 / ltx23)
                tempLoras = loadedLoras.filter(m => esRutaLtx23_25(m));
            } else if (modeloSeleccionado.includes('ltx')) {
                // LTX hasta v2.0 (Carpeta ltx / ltx2 - Excluyendo 2.3 y 2.5)
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    return (estaEnCarpeta(m, ['ltx', 'ltx1', 'ltx2', 'ltx2.0', 'ltxv']) || low.includes('ltx')) && !esRutaLtx23_25(m);
                });
            } else if (modeloSeleccionado.includes('minimax')) {
                tempLoras = loadedLoras.filter(m => estaEnCarpeta(m, ['minimax_h3', 'minimax']) || m.toLowerCase().includes('minimax'));
            } else if (modeloSeleccionado.includes('hunyuan')) {
                // HUNYUAN VIDEO 1.5 (Excluyendo LoRAs de Hunyuan Image estático)
                tempLoras = loadedLoras.filter(m => {
                    let low = m.toLowerCase();
                    return estaEnCarpeta(m, ['hunyuan_video', 'hunyuanvideo', 'hunyuan_vid']) || (low.includes('hunyuan') && (low.includes('video') || low.includes('t2v') || low.includes('i2v')));
                });
            } else {
                tempLoras = loadedLoras.filter(m => m.toLowerCase().includes('wan') || m.toLowerCase().includes('ltx') || m.toLowerCase().includes('minimax') || m.toLowerCase().includes('hunyuan'));
            }
        } else {
            tempLoras = [...loadedLoras];
        }

        // 3. Filtrado de Admin (Ocultamos las carpetas _C a los que no son admin)
        if (!APP_ENV.isAdmin) {
			filteredLoras = tempLoras.filter(m => !/_c[\/\\]/i.test(m));
		} else {
			filteredLoras = tempLoras;
		}
    }

    // 4. Actualizamos visualmente todos los desplegables de LoRAs de la interfaz
	if (typeof syncRefModsWithSelectedModel === 'function') syncRefModsWithSelectedModel();
    const selects = document.querySelectorAll('.lora-selector');
    if (!selects.length) return;

    selects.forEach(select => {
        const currentVal = select.value;
        select.innerHTML = '<option value="">' + (GartyLang.opt_no_lora || 'Sin LoRA') + '</option>';
        filteredLoras.forEach(lora => {
            const opt = document.createElement('option');
            opt.value = lora;
            opt.textContent = lora.split(/[\\/]/).pop();
            select.appendChild(opt);
        });
        
        if (currentVal && filteredLoras.includes(currentVal)) { 
            select.value = currentVal; 
        } else {
            select.value = "";
        }
    });
}

// ==============================================================================
// --- NUEVO: ACTUALIZACIÓN SILENCIOSA DE LORAS EN SEGUNDO PLANO ---
// ==============================================================================
async function actualizarLorasSilenciosamente() {
    try {
        const fdLoras = new FormData();
        fdLoras.append('action', 'get_loras');
        const resLoras = await fetch('procesar.php', { method: 'POST', body: fdLoras });
        const dataLoras = await resLoras.json();
		
		if (Array.isArray(dataLoras.refmods)) {
			loadedRefMods = dataLoras.refmods;
			if (typeof refreshRefModSelects === 'function') refreshRefModSelects();
		}
        
        if (dataLoras.loras && dataLoras.loras.length > 0) {
            // 1. Actualizamos tu array maestro global
            loadedLoras = dataLoras.loras;
            
            // 2. Disparamos TU propia función de filtrado para que actualice la UI
            // Usando la categoría actual del selector principal
            const selectorGeneral = document.getElementById('selector');
            if (selectorGeneral) {
                updateLoraFilter(selectorGeneral.value);
            }
        }
    } catch(e) {
        // Falla en silencio absoluto. Si ComfyUI está apagado, el usuario no verá errores molestos.
    }
}

function addLoraRow() {
    const wrapper = document.getElementById('lorasWrapper');
    if (!wrapper) return;
    const row = document.createElement('div');
    row.className = 'row mb-2 lora-row';
    let optionsHtml = '<option value="">' + GartyLang.opt_no_lora + '</option>';
    filteredLoras.forEach(lora => { 
        const cleanName = lora.split(/[\\/]/).pop();
        optionsHtml += `<option value="${lora}">${cleanName}</option>`; 
    });
    row.innerHTML = `
        <div class="col-6 pe-1 d-flex">
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 me-1" onclick="this.closest('.lora-row').remove()" title="${GartyLang.lora_btn_rmv}"><i class="bi bi-x"></i></button>
            <select class="form-select lora-selector pref-track">${optionsHtml}</select>
        </div>
        <div class="col-3 px-1">
            <div class="input-group input-group-sm" title="${GartyLang.lora_title_h}">
                <span class="input-group-text bg-dark border-secondary text-warning fw-bold">H</span>
                <input type="number" class="form-control lora-strength-high pref-track" value="0.8" min="-5.0" max="5.0" step="0.05">
            </div>
        </div>
        <div class="col-3 ps-1 lora-l-box">
            <div class="input-group input-group-sm" title="${GartyLang.lora_title_l}">
                <span class="input-group-text bg-dark border-secondary text-info fw-bold">L</span>
                <input type="number" class="form-control lora-strength-low pref-track" value="0.8" min="-5.0" max="5.0" step="0.05">
            </div>
        </div>
        <div class="col-12 mt-1 d-flex align-items-center gap-2">
            <img class="lora-preview-img rounded border border-info shadow-sm" src="" style="display:none; width: 48px; height: 48px; object-fit: cover; cursor: zoom-in;" onclick="if(typeof abrirVisor === 'function') abrirVisor(this.src)" title="Clic para ampliar vista previa">
            <span class="badge bg-secondary text-info border border-info trigger-badge text-wrap text-break" style="display:none; cursor:pointer; text-align: left;" title="${GartyLang.lora_title_add}"></span>
        </div>
    `;
    wrapper.appendChild(row);
    
    document.querySelectorAll('.lora-l-box').forEach(box => {
        box.style.display = (document.getElementById('selector').value === '[VIDEO]') ? 'block' : 'none';
    });
    
    let selectElement = row.querySelector('select');
    let triggerBadge = row.querySelector('.trigger-badge');
    let previewImg = row.querySelector('.lora-preview-img');
    let promptBox = document.getElementById('descripcionInput') || document.querySelector('textarea'); 

    selectElement.addEventListener('change', function() {
        let loraName = this.value;
        triggerBadge.style.display = 'none';
        if (previewImg) { previewImg.style.display = 'none'; previewImg.src = ''; }

        if (loraName) {
            let fd = new FormData();
            fd.append('action', 'get_lora_trigger');
            fd.append('lora_name', loraName);

            fetch('procesar.php', { method: 'POST', body: fd })
            .then(response => response.text()) 
            .then(text => {
                try {
                    let data = JSON.parse(text);
                    
                    // Mostrar miniatura si existe imagen gemela
                    if (data.preview && previewImg) {
                        previewImg.src = data.preview;
                        previewImg.style.display = 'inline-block';
                    }

                    if (data.triggers && data.triggers.trim() !== '') {
                        triggerBadge.innerText = "✨ " + GartyLang.lora_lbl_triggers + ": " + data.triggers;
                        triggerBadge.style.display = 'inline-block';
                        
                        triggerBadge.onclick = function() {
                            const isDirect = document.getElementById('modoDirectoToggle')?.checked;
                            const posBox = document.getElementById('posContent');
                            const descBox = document.getElementById('descripcion');

                            if (isDirect && posBox) {
                                const actual = posBox.innerText.trim();
                                posBox.innerText = actual ? (actual + ', ' + data.triggers) : data.triggers;
                            } else if (descBox) {
                                const actual = descBox.value.trim();
                                descBox.value = actual ? (actual + ', ' + data.triggers) : data.triggers;
                            } else {
                                navigator.clipboard.writeText(data.triggers);
                            }
                            SwalDark.fire({toast: true, position: 'top-end', icon: 'success', title: GartyLang.lora_msg_trig_copied || 'Trigger añadido', text: data.triggers, showConfirmButton: false, timer: 2000});
                        };
                    }
                } catch(e) { console.error(GartyLang.err_server_route, text); }
            }).catch(err => console.log(GartyLang.err_conexion_log, err));
        }
    });
}

function syncLorasWithSelectedModel() {
    const modelSel = document.getElementById('modelSelector');
    const selectorGeneral = document.getElementById('selector');
    if (!modelSel || modelSel.selectedIndex === -1) return;
    
    const optionSeleccionada = modelSel.options[modelSel.selectedIndex];
    const categoriaM = optionSeleccionada.dataset.categoria; 
    let categoriaDestino = '';

    if (categoriaM) {
        let mapaCategorias = { 'sd15': '[SD15]', 'sdxl': '[SDXL]', 'flux': '[NATURAL_IMAGE]', 'video': '[VIDEO]' };
        categoriaDestino = mapaCategorias[categoriaM.toLowerCase()];
    }

    if (categoriaDestino) {
        if (typeof updateLoraFilter === 'function') updateLoraFilter(categoriaDestino);
    } else if (selectorGeneral) {
        const catActual = selectorGeneral.value;
        if (['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[VIDEO]'].includes(catActual)) {
            if (typeof updateLoraFilter === 'function') updateLoraFilter(catActual);
        }
    }
}

// --- MÓDULO: TABLAS ADMINISTRADOR ---
function abrirGestorModelos() {
    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('modalGestorModelos'));
	
	modal.show();
    cargarTablaModelos();
}

async function cargarTablaModelos() {
    const tbody = document.getElementById('tablaModelosBody');
    // Actualizamos colspan de 9 a 10 por la nueva columna
    tbody.innerHTML = `<tr><td colspan="10" class="text-info"><span class="spinner-border spinner-border-sm"></span> ${GartyLang.msg_query_engines || 'Consultando motores...'}</td></tr>`;
    
    try {
        let fd = new FormData();
        fd.append('action', 'get_modelos_bd');
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();
        
        if (data.modelos && data.modelos.length > 0) {
            tbody.innerHTML = data.modelos.map(m => {
                let textoNivel = (m.nivel_acceso === 'avanzado') ? (GartyLang.adm_lvl_adv || 'Avanzado') : (GartyLang.adm_lvl_user || 'Usuario');

                let badgeUnbundled = (m.es_unbundled == 1) 
                    ? `<span class="badge bg-info text-dark shadow-sm" title="UNET Desmembrado"><i class="bi bi-puzzle-fill"></i> UNET</span>` 
                    : `<span class="badge border border-secondary text-secondary" title="Checkpoint Estándar"><i class="bi bi-box-seam"></i> CKPT</span>`;

                // Interceptor visual de la categoría. Si el sistema dice 'flux', nosotros pintamos 'DiT'.
                let categoriaVisual = m.categoria.toLowerCase() === 'flux' ? 'DiT' : m.categoria.toUpperCase();

                // NUEVO: Renderizado visual de los parámetros
                let paramsText = [];
                if (m.default_steps) paramsText.push(`${m.default_steps}s`);
                if (m.default_cfg) paramsText.push(`${m.default_cfg}c`);
                
                let badgeParams = '';
                if (paramsText.length > 0) {
                    let tooltipParams = `Steps: ${m.default_steps || '-'} | CFG: ${m.default_cfg || '-'} | Sampler: ${m.default_sampler || '-'} | Scheduler: ${m.default_scheduler || '-'}`;
                    badgeParams = `<span class="badge bg-dark border border-info text-info shadow-sm" title="${tooltipParams}"><i class="bi bi-sliders"></i> ${paramsText.join(' | ')}</span>`;
                } else {
                    badgeParams = `<span class="badge bg-dark border border-secondary text-secondary" title="Parámetros Estándar"><i class="bi bi-dash"></i> Estándar</span>`;
                }

                // Codificamos el objeto del modelo entero de forma segura para el botón Editar
                let mDataSeguro = encodeURIComponent(JSON.stringify(m)).replace(/'/g, "%27");

                return `
                <tr>
                    <td class="text-secondary">${m.id}</td>
                    <td class="fw-bold text-light">${m.nombre_visual}</td>
                    <td class="text-muted small"><code>${m.nombre_archivo}</code>${m.civitai_hash ? ` <span class="badge bg-dark border border-secondary text-info ms-1" title="Hash AutoV2 Civitai">#${m.civitai_hash}</span>` : ''}</td>
                    <td><span class="badge ${m.motor === 'ollama' ? 'bg-info text-dark' : 'bg-primary'}"><i class="bi bi-cpu-fill"></i> ${m.motor.toUpperCase()}</span></td>
                    
                    <!-- MAGIA: Metemos la categoría real (m.categoria) oculta con d-none para que el buscador la encuentre -->
                    <td><span class="badge bg-secondary text-light"><span class="d-none">${m.categoria.toLowerCase()}</span>${categoriaVisual}</span></td>
                    
                    <!-- NUEVA COLUMNA: PARÁMETROS -->
                    <td>${badgeParams}</td>
                    
                    <td>${badgeUnbundled}</td>
                    <td><span class="badge ${m.nivel_acceso === 'avanzado' ? 'bg-warning text-dark' : 'border border-secondary text-secondary'}"><i class="bi ${m.nivel_acceso === 'avanzado' ? 'bi-star-fill' : 'bi-person'}"></i> ${textoNivel.toUpperCase()}</span></td>
                    <td>
                        <div class="form-check form-switch d-flex justify-content-center m-0">
                            <input class="form-check-input border-success" type="checkbox" ${m.activo == 1 ? 'checked' : ''} onchange="cambiarEstadoModelo(${m.id}, this.checked)">
                        </div>
                    </td>
                    <td>
                        <!-- BOTONES DE ACCIÓN: Editar y Borrar -->
                        <div class="d-flex justify-content-center gap-1">
                            <button class="btn btn-sm btn-outline-info shadow-sm" onclick="editarModelo('${mDataSeguro}')" title="Editar"><i class="bi bi-pencil-fill"></i></button>
                            <button class="btn btn-sm btn-outline-danger shadow-sm" onclick="borrarModeloBD(${m.id}, '${String(m.nombre_visual || '').replace(/'/g, "\\'")}')" title="${GartyLang.btn_eliminar || 'Eliminar'}"><i class="bi bi-trash3-fill"></i></button>
						</div>
                    </td>
                </tr>
                `;
            }).join('');
        } else {
            tbody.innerHTML = `<tr><td colspan="10" class="text-warning fw-bold py-4"><i class="bi bi-exclamation-triangle"></i> ${GartyLang.msg_db_models_empty || 'No hay modelos en la Base de Datos.'}</td></tr>`;
        }
		
		// 👇 NUEVO: Reaplicar el filtro de modelos tras recargar la tabla 👇
        setTimeout(() => {
            const filtroModelos = document.querySelector('select[onchange*="tablaModelosBody"]');
            if (filtroModelos && filtroModelos.value !== "") {
                filtroModelos.dispatchEvent(new Event('change'));
            }
        }, 50);
        // 👆 HASTA AQUÍ 👆
		
    } catch(e) {
        tbody.innerHTML = `<tr><td colspan="10" class="text-danger py-4">${GartyLang.msg_err_conn_proc || 'Error al conectar con el servidor.'}</td></tr>`;
    }
}

// ============================================================================
// NUEVA FUNCIÓN: Cargar datos en el formulario para editar
// ============================================================================
function editarModelo(mDataSeguro) {
    let m = JSON.parse(decodeURIComponent(mDataSeguro));
    
    // Rellenamos el ID oculto
    if(document.getElementById('modId')) document.getElementById('modId').value = m.id;
    
    // Rellenamos datos básicos
    document.getElementById('modNombre').value = m.nombre_visual;
    document.getElementById('modArchivo').value = m.nombre_archivo;
	if(document.getElementById('modTags')) document.getElementById('modTags').value = m.tags_uso || '';
	
	// 👇 NUEVO: Cargamos las reglas del arquitecto en el textarea
    if(document.getElementById('modReglasArq')) document.getElementById('modReglasArq').value = m.reglas_arquitecto || '';
    // -----------------------------------------------------
	
    document.getElementById('modMotor').value = m.motor;
    document.getElementById('modCat').value = m.categoria;
    if(document.getElementById('modNivel')) document.getElementById('modNivel').value = m.nivel_acceso;
    if(document.getElementById('modUnbundled')) document.getElementById('modUnbundled').checked = (m.es_unbundled == 1);
    
    // Rellenamos los nuevos parámetros (usando ?? para que respete el 0 numérico)
    if(document.getElementById('modSteps')) document.getElementById('modSteps').value = m.default_steps ?? '';
    if(document.getElementById('modCfg')) document.getElementById('modCfg').value = m.default_cfg ?? '';
    if(document.getElementById('modSampler')) document.getElementById('modSampler').value = m.default_sampler || '';
    if(document.getElementById('modScheduler')) document.getElementById('modScheduler').value = m.default_scheduler || '';
    if(document.getElementById('modDenoise')) document.getElementById('modDenoise').value = m.default_denoise ?? '';
    if(document.getElementById('modKeepAlive')) document.getElementById('modKeepAlive').value = m.keep_alive || '';
    if(document.getElementById('modDefaultNegative')) document.getElementById('modDefaultNegative').value = m.default_negative || '';
    
    // =========================================================================
    // NUEVO: CARGAR DATOS DE ARQUITECTURA AL EDITAR
    // =========================================================================
    if(document.getElementById('modVae')) document.getElementById('modVae').value = m.vae_requerido || '';
	
	if(document.getElementById('modCivitaiHash')) document.getElementById('modCivitaiHash').value = m.civitai_hash || '';
	
	if(document.getElementById('modLimitesFrames')) document.getElementById('modLimitesFrames').value = m.limites_frames || '';
    
    // Limpiamos siempre las cajas por si el modelo anterior tenía más campos llenos
    for (let i = 1; i <= 4; i++) {
        if(document.getElementById('modTE' + i)) document.getElementById('modTE' + i).value = '';
    }
    
    if (m.text_encoders) {
        try {
            let tes = JSON.parse(m.text_encoders);
            if (Array.isArray(tes)) {
                for (let i = 0; i < tes.length; i++) {
                    if (tes[i] && document.getElementById('modTE' + (i + 1))) {
                        document.getElementById('modTE' + (i + 1)).value = tes[i];
                    }
                }
            }
        } catch(e) {}
    }
    // =========================================================================

    // Cambiamos el estilo del botón de guardar para indicar "Modo Edición"
    const btn = document.getElementById('btnSubmitModelo');
    if(btn) {
        btn.className = 'btn btn-info w-100 fw-bold shadow px-0 text-dark';
        btn.innerHTML = '<i class="bi bi-pencil-square"></i>';
    }
}

async function guardarModeloBD() {
    const idModelo = document.getElementById('modId') ? document.getElementById('modId').value : '';
    
    const nombre = document.getElementById('modNombre').value.trim();
    const archivo = document.getElementById('modArchivo').value.trim();
    const motor = document.getElementById('modMotor').value;
    const cat = document.getElementById('modCat').value;
    const nivel = document.getElementById('modNivel') ? document.getElementById('modNivel').value : 'usuario';
    const es_unbundled = document.getElementById('modUnbundled') && document.getElementById('modUnbundled').checked ? 1 : 0;
    const tags_uso = document.getElementById('modTags') ? document.getElementById('modTags').value.trim() : '';
    
    const reglas_arq = document.getElementById('modReglasArq') ? document.getElementById('modReglasArq').value.trim() : '';

    const defSteps = document.getElementById('modSteps') ? document.getElementById('modSteps').value : '';
    const defCfg = document.getElementById('modCfg') ? document.getElementById('modCfg').value : '';
    const defSampler = document.getElementById('modSampler') ? document.getElementById('modSampler').value : '';
    const defScheduler = document.getElementById('modScheduler') ? document.getElementById('modScheduler').value : '';
    const defDenoise = document.getElementById('modDenoise') ? document.getElementById('modDenoise').value : '';
    const keepAlive = document.getElementById('modKeepAlive') ? document.getElementById('modKeepAlive').value.trim() : '';
    const defNegative = document.getElementById('modDefaultNegative') ? document.getElementById('modDefaultNegative').value.trim() : '';

    // =========================================================================
    // NUEVO: CAPTURAR DATOS DE LA ARQUITECTURA DESMEMBRADA
    // =========================================================================
    const vaeReq = document.getElementById('modVae') ? document.getElementById('modVae').value.trim() : '';
    
    let arrayTEs = [];
    for (let i = 1; i <= 4; i++) {
        let teVal = document.getElementById('modTE' + i) ? document.getElementById('modTE' + i).value.trim() : '';
        if (teVal !== '') {
            arrayTEs[i - 1] = teVal;
        }
    }
    const jsonTextEncoders = arrayTEs.length > 0 ? JSON.stringify(arrayTEs) : '';
    // =========================================================================

    if(!nombre || !archivo) {
        SwalDark.fire({icon: 'error', title: GartyLang.swal_miss_data_title, text: GartyLang.swal_miss_data_text});
        return;
    }

    let fd = new FormData();
    fd.append('action', idModelo !== '' ? 'update_modelo_bd' : 'save_modelo_bd');
    if (idModelo !== '') fd.append('id', idModelo);

    fd.append('nombre_visual', nombre);
    fd.append('nombre_archivo', archivo);
    fd.append('motor', motor);
    fd.append('categoria', cat);
    fd.append('tags_uso', tags_uso);
    fd.append('reglas_arquitecto', reglas_arq);
    fd.append('nivel_acceso', nivel); 
    fd.append('es_unbundled', es_unbundled);
    fd.append('default_steps', defSteps);
    fd.append('default_cfg', defCfg);
    fd.append('default_sampler', defSampler);
    fd.append('default_scheduler', defScheduler);
    fd.append('default_denoise', defDenoise);
    fd.append('keep_alive', keepAlive);
    fd.append('default_negative', defNegative);
    
    // Añadimos los nuevos campos al payload
    fd.append('vae_requerido', vaeReq);
	const civHash = document.getElementById('modCivitaiHash') ? document.getElementById('modCivitaiHash').value.trim() : '';
	fd.append('civitai_hash', civHash);
    fd.append('text_encoders', jsonTextEncoders);
	
	const limFrames = document.getElementById('modLimitesFrames') ? document.getElementById('modLimitesFrames').value.trim() : '';
	fd.append('limites_frames', limFrames);

   const btnSubmit = document.getElementById('btnSubmitModelo');
    const oldBtnHtml = btnSubmit ? btnSubmit.innerHTML : '<i class="bi bi-save"></i>';
    if (btnSubmit) {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    }

    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();
        if (btnSubmit) btnSubmit.disabled = false;
        if(data.success) {
            cancelarEdicionModelo(); 
            cargarTablaModelos();
            descargarModelosDisponibles(); 
            SwalDark.fire({icon: 'success', title: GartyLang.swal_mod_inst_title, text: GartyLang.swal_mod_inst_text, timer: 2000, showConfirmButton: false});
        } else {
            throw new Error(data.error || GartyLang.err_db_unknown);
        }
    } catch(e) {
        if (btnSubmit) { btnSubmit.disabled = false; btnSubmit.innerHTML = oldBtnHtml; }
        SwalDark.fire({icon: 'error', title: GartyLang.swal_err_save_title, text: e.message});
    }
}

// Función auxiliar para limpiar el modo edición
function cancelarEdicionModelo() {
    document.getElementById('formNuevoModelo').reset();
    if(document.getElementById('modId')) document.getElementById('modId').value = '';
	if(document.getElementById('modCivitaiHash')) document.getElementById('modCivitaiHash').value = '';
    if(document.getElementById('modTags')) document.getElementById('modTags').value = ''; 
    if(document.getElementById('modReglasArq')) document.getElementById('modReglasArq').value = ''; 
	if(document.getElementById('modLimitesFrames')) document.getElementById('modLimitesFrames').value = '';
    
    // Devolvemos el botón a su estado original (verde de guardar)
    const btn = document.getElementById('btnSubmitModelo');
    if(btn) {
        btn.className = 'btn btn-success w-100 fw-bold shadow px-0';
        btn.innerHTML = '<i class="bi bi-save"></i>';
    }
}

async function borrarModeloBD(id, nombre) {
    const txt1 = typeof GartyLang !== 'undefined' && GartyLang.swal_uninstall_text1 ? GartyLang.swal_uninstall_text1 : 'Vas a eliminar';
    const txt2 = typeof GartyLang !== 'undefined' && GartyLang.swal_uninstall_text2 ? GartyLang.swal_uninstall_text2 : 'de la base de datos.';
    const txtDelFisico = typeof GartyLang !== 'undefined' && GartyLang.lbl_del_fisico ? GartyLang.lbl_del_fisico : 'Borrar también el archivo físico del disco duro';

    const confirm = await SwalDark.fire({
        title: GartyLang.swal_uninstall_title,
        html: `${txt1} <b>${nombre}</b> ${txt2}<br><br>
               <div class="form-check form-switch d-flex justify-content-center mt-3 p-0">
                   <input class="form-check-input border-danger mx-2" type="checkbox" id="swal-borrar-fisico" value="1" style="cursor: pointer;">
                   <label class="form-check-label text-danger fw-bold" for="swal-borrar-fisico" style="cursor: pointer;">${txtDelFisico}</label>
               </div>`,
        icon: 'warning', 
        showCancelButton: true, 
        confirmButtonColor: '#d33', 
        confirmButtonText: GartyLang.btn_siborrar, 
        cancelButtonText: GartyLang.btn_cancelar,
        preConfirm: () => {
            // 🛑 LA MAGIA ESTÁ AQUÍ: Devolvemos un objeto. 
            // Para SweetAlert los objetos siempre son "true", así que NUNCA bloqueará el cierre.
            return { marcado: document.getElementById('swal-borrar-fisico').checked };
        }
    });

    if (confirm.isConfirmed) {
        // Leemos si el objeto nos dice que estaba marcado o no
        const borrarFisico = confirm.value.marcado ? '1' : '0';
        
        let fd = new FormData(); 
        fd.append('action', 'delete_modelo_bd'); 
        fd.append('id', id);
        fd.append('borrar_fisico', borrarFisico); // <-- Pasamos la orden a PHP

        try {
            let res = await fetch('procesar.php', { method: 'POST', body: fd });
            let data = await res.json();
            
            if (data.error) {
                SwalDark.fire({icon: 'error', title: 'Error', text: data.error});
                return;
            }
            
            cancelarEdicionModelo(); // <-- ESTA ES LA LÍNEA MÁGICA QUE VACÍA EL FORMULARIO
            cargarTablaModelos();
            descargarModelosDisponibles(); 
            SwalDark.fire({icon: 'success', title: GartyLang.swal_deleted_title, timer: 1500, showConfirmButton: false});
        } catch(e) {
            console.error(e);
        }
    }
}

async function cambiarEstadoModelo(id, estado) {
    let fd = new FormData(); fd.append('action', 'toggle_modelo_bd'); fd.append('id', id); fd.append('estado', estado ? 1 : 0);
    try { 
		await fetch('procesar.php', { method: 'POST', body: fd });
		descargarModelosDisponibles(); // <--- AÑADE ESTA LÍNEA AQUÍ
	} catch(e) {}
}

async function descargarModelosDisponibles() {
    try {
        let fd = new FormData(); fd.append('action', 'get_active_models');
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        window.modelosDBSistema = (await res.json()).modelos || [];
        updateModelFilter(document.getElementById('selector').value);
        inyectarModelosOllama();
    } catch(e) { console.error(GartyLang.log_err_load_idx, e); }
}

// --- DESCARGADOR CIVITAI ---
async function abrirDescargadorCivitai() {
    const { value: formValues } = await SwalDark.fire({
        target: document.getElementById('modalGestorModelos'),
        title: `<i class="bi bi-cloud-arrow-down-fill text-primary"></i> ${GartyLang.swal_dl_model_title}`,
        html: `
            <div class="text-start mt-3">
                <label class="small text-secondary fw-bold">1. ${GartyLang.swal_dl_lbl_1}</label>
                <input id="swal-url" class="form-control bg-dark text-light border-primary mb-3" placeholder="${GartyLang.swal_dl_ph_1}">
                <label class="small text-secondary fw-bold">2. ${GartyLang.swal_dl_lbl_2}</label>
                <input id="swal-nombre" class="form-control bg-dark text-light border-secondary mb-3" placeholder="${GartyLang.swal_dl_ph_2}">
                <label class="small text-secondary fw-bold">3. ${GartyLang.swal_dl_lbl_3}</label>
                <select id="swal-categoria" class="form-select bg-dark text-light border-secondary">
                    <optgroup label="${GartyLang.swal_dl_opt_base}">
                        <option value="ckpt_sd15">${GartyLang.swal_dl_opt_sd15}</option>
                        <option value="ckpt_sdxl">${GartyLang.swal_dl_opt_sdxl}</option>
                        <option value="unet_flux">${GartyLang.swal_dl_opt_flux}</option>
                        <option value="unet_video">${GartyLang.swal_dl_opt_vid}</option>
                    </optgroup>
                    <optgroup label="${GartyLang.swal_dl_opt_loras}">
                        <option value="lora_sd15">${GartyLang.swal_dl_lora_sd15}</option>
                        <option value="lora_sdxl">${GartyLang.swal_dl_lora_sdxl}</option>
                        <option value="lora_flux">${GartyLang.swal_dl_lora_flux}</option>
                        <option value="lora_video">${GartyLang.swal_dl_lora_vid}</option>
                    </optgroup>
                </select>
                <small class="text-info mt-2 d-block"><i class="bi bi-info-circle"></i> ${GartyLang.swal_dl_info}</small>
            </div>
        `,
        focusConfirm: false, showCancelButton: true, confirmButtonText: `<i class="bi bi-download"></i> ${GartyLang.btn_start_dl}`, cancelButtonText: GartyLang.btn_cancelar,
        preConfirm: () => {
            const url = document.getElementById('swal-url').value.trim();
            const nombre = document.getElementById('swal-nombre').value.trim();
            const categoria = document.getElementById('swal-categoria').value;
            if (!url || !nombre) { Swal.showValidationMessage(GartyLang.swal_val_req); return false; }
            if (!url.startsWith('http')) { Swal.showValidationMessage(GartyLang.swal_val_http); return false; }
            return { url, nombre, categoria };
        }
    });

    if (formValues) iniciarDescargaPHP(formValues.url, formValues.nombre, formValues.categoria);
}

async function iniciarDescargaPHP(url, nombre, categoria) {
    const fd = new FormData(); fd.append('action', 'descargar_civitai'); fd.append('url', url); fd.append('nombre_visual', nombre); fd.append('categoria', categoria);
    SwalDark.fire({
        title: GartyLang.swal_dl_prog_title,
        html: `
            <div class="text-light mb-2">${GartyLang.swal_dl_prog_text1} <b>${nombre}</b>...</div>
            <div class="progress" style="height: 25px; background-color: #0d1117;">
                <div id="barra-progreso" class="progress-bar progress-bar-striped progress-bar-animated bg-success fw-bold" style="width: 0%">0%</div>
            </div>
            <small class="text-secondary mt-2 d-block">${GartyLang.swal_dl_prog_text2}</small>
        `,
        showConfirmButton: false, allowOutsideClick: false
    });

    const monitorProgreso = setInterval(async () => {
        try {
            let res = await fetch('procesar.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=leer_progreso_descarga' });
            let data = await res.json();
            let barra = document.getElementById('barra-progreso');
            if (barra) {
                barra.style.width = data.porcentaje + '%'; barra.innerText = data.porcentaje + '%';
                if (data.porcentaje > 5) { barra.classList.remove('bg-success'); barra.classList.add('bg-primary'); }
            }
        } catch (e) { console.warn("Fallo temporal leyendo progreso"); }
    }, 1500);

    try {
        const respuestaDescarga = await fetch('procesar.php', { method: 'POST', body: fd });
        const dataDescarga = await respuestaDescarga.json();
        clearInterval(monitorProgreso); 

        if (dataDescarga.success) {
            SwalDark.fire({ icon: 'success', title: GartyLang.swal_dl_done_title, text: `${nombre} ${GartyLang.swal_dl_done_text}`, confirmButtonText: GartyLang.btn_genial }).then(() => { location.reload(); });
        } else {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_fail_title, text: dataDescarga.error });
        }
    } catch (e) {
        clearInterval(monitorProgreso);
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_crit_err_title, text: GartyLang.swal_crit_err_text });
    }
}

// --- GESTOR DE IDIOMAS ADMIN ---
async function cargarIdiomasAdmin() {
    const tbody = document.getElementById('tablaIdiomasBody');
    if (!tbody) return;

    let fd = new FormData(); fd.append('action', 'admin_get_idiomas');
    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();

        if (data.success && data.idiomas.length > 0) {
            // 1. Nuestro diccionario base
            let nombresVisuales = {
                'es': '🇪🇸 Español (Castellano)', 'en': '🇬🇧 English (International)', 'ca': '<img src="assets/img/ca.svg" alt="CAT" style="width: 20px; height: 20px; border-radius: 2px;"> Català',
                'fr': '🇫🇷 Français', 'it': '🇮🇹 Italiano', 'de': '🇩🇪 Deutsch', 'pt': '🇵🇹 Português'
            };

            // 2. Fusionamos con el diccionario dinámico del JSON que nos manda PHP
            if (data.nombres_meta) {
                nombresVisuales = { ...nombresVisuales, ...data.nombres_meta };
            }

            tbody.innerHTML = data.idiomas.map(lang => {
                const descripcion = nombresVisuales[lang] || GartyLang.lang_custom;
                return `
                    <tr class="border-bottom border-secondary" style="border-color: rgba(255,255,255,0.04) !important;">
                        <td class="fw-bold text-warning" style="padding-left: 15px; font-family: monospace; font-size: 0.95rem;">${lang.toUpperCase()}</td>
                        <td class="text-light small">${descripcion}</td>
                        <td style="text-align: end; padding-right: 15px;">
                            <button type="button" class="btn btn-sm btn-outline-info fw-bold py-1 px-3 shadow-sm" onclick="editarIdioma('${lang}')"><i class="bi bi-pencil-square me-1"></i> ${GartyLang.btn_translate_edit}</button>
                        </td>
                    </tr>`;
            }).join('');
        } else {
            tbody.innerHTML = `<tr><td colspan="3" class="text-warning text-center py-4">${GartyLang.err_no_lang_files}</td></tr>`;
        }
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="3" class="text-danger text-center py-4"><i class="bi bi-exclamation-octagon me-2"></i> ${GartyLang.err_comm_server}</td></tr>`;
    }
}

async function crearNuevoIdioma() {
    const { value: formValues } = await SwalDark.fire({
        target: document.getElementById('modalGestorModelos'), 
        title: GartyLang.swal_new_lang_title, 
        html: `
            <div class="mb-3 text-start">
                <label class="form-label text-secondary small fw-bold mb-1">${GartyLang.swal_new_lang_text || 'Código ISO (2 letras):'}</label>
                <input id="swal-lang-code" class="swal2-input m-0 w-100" maxlength="2" autocapitalize="off" placeholder="${GartyLang.swal_new_lang_ph}">
            </div>
            <div class="text-start">
                <label class="form-label text-secondary small fw-bold mb-1">Nombre en el menú (Opcional):</label>
                <input id="swal-lang-name" class="swal2-input m-0 w-100" placeholder="Ej: 🇷🇺 Ruso">
            </div>
        `,
        focusConfirm: false,
        showCancelButton: true, 
        confirmButtonText: GartyLang.btn_continuar, 
        cancelButtonText: GartyLang.btn_cancelar,
        preConfirm: () => {
            const code = document.getElementById('swal-lang-code').value.toLowerCase().trim();
            const name = document.getElementById('swal-lang-name').value.trim();
            if (!code || code.length !== 2) {
                Swal.showValidationMessage(GartyLang.swal_new_lang_val);
                return false;
            }
            return { code: code, name: name };
        }
    });

    if (formValues) {
        // Le pasamos también el nombre a la función editarIdioma
        editarIdioma(formValues.code, true, formValues.name);
    }
}

async function editarIdioma(langCode, isNew = false, langName = '') {
    let contenidoCode = "<" + `?php\nreturn [\n    '${GartyLang.tpl_key}' => '${GartyLang.tpl_translation}',\n];\n`;
    let currentLangName = langName;

    if (!isNew) {
        let fd = new FormData(); fd.append('action', 'admin_leer_idioma'); fd.append('lang_code', langCode);
        try {
            let res = await fetch('procesar.php', { method: 'POST', body: fd });
            let data = await res.json();
            if (data.success) {
                contenidoCode = data.contenido;
                // Si el PHP nos devuelve el nombre actual, lo guardamos para mostrarlo
                if (data.lang_name) currentLangName = data.lang_name;
            }
            else { SwalDark.fire(GartyLang.swal_err_title, data.error, 'error'); return; }
        } catch(e) { SwalDark.fire(GartyLang.swal_err_title, GartyLang.swal_err_read_file, 'error'); return; }
    } else {
        let fdEs = new FormData(); fdEs.append('action', 'admin_leer_idioma'); fdEs.append('lang_code', 'es');
        let resEs = await fetch('procesar.php', { method: 'POST', body: fdEs });
        let dataEs = await resEs.json();
        if (dataEs.success) contenidoCode = dataEs.contenido;
    }

    const safeContent = contenidoCode.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    
    const { value: formValues, isConfirmed } = await SwalDark.fire({
        target: document.getElementById('modalGestorModelos'), 
        title: `<i class="bi bi-pencil-square text-info"></i> ${GartyLang.swal_edit_lang_title} ${langCode.toUpperCase()}.php`,
        html: `
            <div class="text-start mb-3">
                <label class="form-label text-secondary small fw-bold mb-1">Nombre público en el menú (Opcional):</label>
                <input id="swal-edit-lang-name" class="form-control bg-dark text-light border-secondary" placeholder="Ej: 🇷🇺 Ruso" value="${currentLangName}">
            </div>
            <textarea id="swal-lang-editor" class="form-control bg-dark text-warning border-secondary" style="height: 350px; font-family: monospace; font-size: 0.85rem; white-space: pre;" spellcheck="false">${safeContent}</textarea>
        `,
        width: '800px', showCancelButton: true, confirmButtonText: `<i class="bi bi-floppy"></i> ${GartyLang.btn_save_file}`, cancelButtonText: GartyLang.btn_cancelar,
        preConfirm: () => { 
            return {
                textEdited: document.getElementById('swal-lang-editor').value,
                nameEdited: document.getElementById('swal-edit-lang-name').value.trim()
            };
        }
    });

    if (isConfirmed && formValues && formValues.textEdited) {
        let fdSave = new FormData(); 
        fdSave.append('action', 'admin_guardar_idioma'); 
        fdSave.append('lang_code', langCode); 
        fdSave.append('contenido', formValues.textEdited);
        
        // Enviamos el nombre editado al servidor
        if (formValues.nameEdited !== '') {
            fdSave.append('lang_name', formValues.nameEdited);
        }

        try {
            let res = await fetch('procesar.php', { method: 'POST', body: fdSave });
            let data = await res.json();
            if (data.success) {
                SwalDark.fire({ toast: true, position: 'top-end', icon: 'success', title: GartyLang.swal_lang_saved, showConfirmButton: false, timer: 2000 });
                cargarIdiomasAdmin(); 
            } else { SwalDark.fire(GartyLang.swal_err_save_title, data.error, 'error'); }
        } catch (e) { SwalDark.fire(GartyLang.swal_err_title, GartyLang.swal_err_conn_save, 'error'); }
    }
}

// --- MÓDULO: SUGERENCIAS INTELIGENTES DE MOTOR ---
function sugerirAjustesMotor() {
    const modelSel = document.getElementById('modelSelector');
    if (!modelSel || modelSel.selectedIndex === -1) return;

    const opcionEl = modelSel.options[modelSel.selectedIndex];
    const modeloId = opcionEl.value;
    const opcion = (opcionEl.text + " " + (opcionEl.dataset.archivo || "")).toLowerCase();

    // Buscamos si el modelo tiene parámetros personalizados en la Base de Datos
    const modeloBD = window.modelosDBSistema ? window.modelosDBSistema.find(m => m.id == modeloId) : null;

    const stepsInput = document.getElementById('stepsInput') || document.querySelector('input[name="steps"]');
    const cfgInput = document.getElementById('cfgInput') || document.querySelector('input[name="cfg"]');
    const samplerInput = document.getElementById('samplerInput');
    const schedulerInput = document.getElementById('schedulerInput');
    
    // 👇 NUEVAS CAJAS DE DENOISE 👇
    const dGlobal = document.getElementById('globalDenoiseSlider');
    const dPincel = document.getElementById('denoiseSlider'); 
    const bPincel = document.getElementById('denoiseVal'); 

    let newSteps, newCfg, newSampler, newScheduler, newShift, newDenoise;
    newShift = '';

    // 1. Diccionario de reglas por arquitectura (sirve como base y como fallback para campos vacíos en BD)
    const REGLAS_MOTORES = {
        'wan':     { steps: 30, cfg: 5.0, sampler: 'euler_ancestral', scheduler: 'beta', shift: 5.0, denoise: "0.75" },
        'hidream': { steps: 30, cfg: 5.0, sampler: 'ipndm', scheduler: 'beta', shift: 3.0, denoise: "0.75" },
        'ltx':     { steps: 30, cfg: 5.0, sampler: 'euler_ancestral', scheduler: 'beta', shift: '', denoise: "0.75" },
        'cogvideo': { steps: 30, cfg: 6.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'minimax-h3-image': { steps: 6, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'minimax_h3_image': { steps: 6, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'minimax h3 image': { steps: 6, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'minimax': { steps: 20, cfg: 1.0, sampler: 'res_multistep', scheduler: 'simple', shift: '', denoise: "1.00" },
        'fibo':    { steps: 8,  cfg: 1.0, sampler: 'euler', scheduler: 'normal', shift: '', denoise: "1.00" },
		'krea2':   { steps: 8,  cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'krea-2':  { steps: 8,  cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'krea 2':  { steps: 8,  cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'qwen2.1': { steps: 25, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'qwen 2.1':{ steps: 25, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'qwen_2.1':{ steps: 25, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'qwen21':  { steps: 25, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'qwen':    { steps: 20, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'chroma':  { steps: 10, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'flux3-image-klein-base': { steps: 28, cfg: 3.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux3_base':             { steps: 28, cfg: 3.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux3 base':             { steps: 28, cfg: 3.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux 3 base':            { steps: 28, cfg: 3.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux 3 klein base':      { steps: 28, cfg: 3.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux3':                  { steps: 16, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux-3':                 { steps: 16, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux.3':                 { steps: 16, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux 3':                 { steps: 16, cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux2':   { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux-2':  { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux_2':  { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'flux 2':  { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'klein':   { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
        'kontext': { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" },
		'turbo':   { steps: 6,  cfg: 1.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'schnell': { steps: 6,  cfg: 1.5, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'flux':    { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'sd35':    { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'sd3.5':   { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'z-image': { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'zimage':  { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'z_image': { steps: 25, cfg: 4.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'anima':   { steps: 30, cfg: 5.0, sampler: 'euler', scheduler: 'normal', shift: '', denoise: "0.75" },
        'moss':    { steps: 35, cfg: 3.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "0.75" },
        'seedvr2': { steps: 1,  cfg: 1.0, sampler: 'euler', scheduler: 'simple', shift: '', denoise: "1.00" }
    };

    let ajustes = { steps: 30, cfg: 5.0, sampler: 'euler_ancestral', scheduler: 'beta', shift: '', denoise: "0.75" };
    if (opcion.includes('flux') && (opcion.includes('fill') || opcion.includes('inpaint'))) {
        ajustes = { steps: 25, cfg: 1.0, guidance: 30.0, sampler: 'euler', scheduler: 'normal', shift: '', denoise: "1.00" };
    } else {
        for (const clave in REGLAS_MOTORES) {
            if (opcion.includes(clave)) {
                ajustes = REGLAS_MOTORES[clave];
                break;
            }
        }
    }

    // 2. PRIORIDAD: Si el modelo tiene valores configurados en la BBDD, mandan esos; si algún campo está vacío, hereda el de su arquitectura
    if (modeloBD && modeloBD.default_steps && modeloBD.default_steps > 0) {
        newSteps = modeloBD.default_steps;
        newCfg = (modeloBD.default_cfg !== null && modeloBD.default_cfg !== undefined && modeloBD.default_cfg !== '')
                 ? modeloBD.default_cfg
                 : ajustes.cfg;
        newSampler = modeloBD.default_sampler || ajustes.sampler;
        newScheduler = modeloBD.default_scheduler || ajustes.scheduler;

        const dbDenoiseNum = parseFloat(modeloBD.default_denoise);
        newDenoise = (modeloBD.default_denoise !== null && modeloBD.default_denoise !== undefined && modeloBD.default_denoise !== '' && !isNaN(dbDenoiseNum))
                     ? dbDenoiseNum.toFixed(2)
                     : ajustes.denoise;
    } else {
        newSteps = ajustes.steps;
        newCfg = ajustes.cfg;
        newSampler = ajustes.sampler;
        newScheduler = ajustes.scheduler;
        newShift = ajustes.shift;
        newDenoise = ajustes.denoise;
    }

    // Aplicamos los valores a las cajas de la interfaz
    const shiftInput = document.getElementById('shiftInput');
    const guidanceInput = document.getElementById('fluxGuidanceInput');
    if (stepsInput) stepsInput.value = newSteps;
    if (cfgInput) cfgInput.value = newCfg;
    if (samplerInput) samplerInput.value = newSampler;
    if (schedulerInput) schedulerInput.value = newScheduler;
    if (shiftInput) shiftInput.value = newShift;
    if (guidanceInput) guidanceInput.value = (ajustes.guidance !== undefined) ? ajustes.guidance : 3.5;

    // 👇 NUEVO: Inyectamos el Denoise 👇
    if (dGlobal) dGlobal.value = newDenoise;
    if (dPincel) dPincel.value = newDenoise;
    if (bPincel) bPincel.innerText = newDenoise;

    // Efecto visual de parpadeo azul para indicar que se han cargado los ajustes
    const inputs = [stepsInput, cfgInput, samplerInput, schedulerInput, shiftInput, guidanceInput, dGlobal];
    inputs.forEach(input => {
        if (input) {
            input.classList.add('border-info', 'text-info');
            setTimeout(() => input.classList.remove('border-info', 'text-info'), 800);
        }
    });
}

// INICIALIZADORES AL CARGAR
document.addEventListener('DOMContentLoaded', () => {
    descargarModelosDisponibles();
    cargarModelosOllama();
    loadModelsAndLoras(); 
    const modelSel = document.getElementById('modelSelector');
    
    // 👇 NUEVOS DISPARADORES INVISIBLES 👇
    const selectorGeneral = document.getElementById('selector');
    
    if (selectorGeneral) {
        // Disparador 1: Cuando hace clic en "CATEGORÍA"
        selectorGeneral.addEventListener('focus', actualizarLorasSilenciosamente);
    }
    
    if (modelSel) {
        modelSel.addEventListener('change', syncLorasWithSelectedModel);
        modelSel.addEventListener('change', sugerirAjustesMotor); 
		
		modelSel.addEventListener('change', () => {
            if (typeof window.sincronizarPanelSeedVR2 === 'function') window.sincronizarPanelSeedVR2();
        });
        
        // Disparador 2: Cuando hace clic en "MODELO GRÁFICO"
        modelSel.addEventListener('focus', actualizarLorasSilenciosamente);
    }
    // 👆 FIN DE DISPARADORES 👆
});

// ============================================================================
// NUEVA FUNCIÓN: Filtrado combinado (Tipo + Idioma) para la tabla de Prompts
// ============================================================================
window.filtrarPromptsAvanzado = function() {
    const filtroTipo = document.getElementById('filtroTipoPrompt').value.toLowerCase();
    const filtroIdioma = document.getElementById('filtroIdiomaPrompt').value.toLowerCase();
    const tbody = document.getElementById('tablaPromptsBody');
    
    if (!tbody) return;

    const filas = tbody.querySelectorAll('tr');
    
    filas.forEach(fila => {
        // Ignorar filas de estado (spinner de carga o mensajes de "tabla vacía")
        if (fila.cells.length < 4) return;

        // La columna Tipo es la 2 y la de Idioma es la 3 (empezando desde 0)
        const textoTipo = fila.cells[2].textContent.toLowerCase();
        const textoIdioma = fila.cells[3].textContent.toLowerCase().trim();

        // Validamos si la fila cumple las condiciones de los selectores
        const coincideTipo = filtroTipo === "" || textoTipo.includes(filtroTipo);
        const coincideIdioma = filtroIdioma === "" || textoIdioma === filtroIdioma;

        // Si cumple ambas condiciones, la mostramos. Si falla alguna, la ocultamos.
        if (coincideTipo && coincideIdioma) {
            fila.style.display = '';
        } else {
            fila.style.display = 'none';
        }
    });
};

// ==============================================================================
// --- MÓDULO: GESTIÓN DE MEMORIA (VRAM) ---
// ==============================================================================
async function vaciarVramComfy() {
    window.lastComfyLoadedModel = null;

    let fd = new FormData();
    fd.append('action', 'liberar_vram');

    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();

        if (data.success) {
            SwalDark.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: '🧹 ' + (GartyLang.swal_vram_freed_title || 'VRAM Liberada'),
                showConfirmButton: false,
                timer: 2000
            });
            setTimeout(() => {
                if (document.getElementById('monitorSistemaOffcanvas')?.classList.contains('show')) {
                    actualizarDatosMonitor();
                }
            }, 600);
        } else {
            SwalDark.fire({
                icon: 'error',
                title: GartyLang.swal_err_title || 'Error',
                text: data.error
            });
        }
    } catch(e) {
        console.error(GartyLang.log_err_vram_free || "Fallo al liberar VRAM:", e);
    }
}

// ==============================================================================
// --- MÓDULO: MONITOR DE SISTEMA EN TIEMPO REAL (VRAM, Ollama, ComfyUI) ---
// ==============================================================================
window.monitorSistemaInterval = null;

window.abrirMonitorSistema = function() {
    const offcanvasEl = document.getElementById('monitorSistemaOffcanvas');
    if (!offcanvasEl) return;
    
    const bsOffcanvas = bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl);
    bsOffcanvas.show();
    
    offcanvasEl.addEventListener('hidden.bs.offcanvas', detenerMonitorSistema, { once: true });
    
    actualizarDatosMonitor();
    // 🌟 RELAJAMOS EL BOMBARDEO A 4 SEGUNDOS PARA EVITAR CRASHEOS DE COMFYUI
    window.monitorSistemaInterval = setInterval(actualizarDatosMonitor, 4000); 
};

window.detenerMonitorSistema = function() {
    if (window.monitorSistemaInterval) {
        clearInterval(window.monitorSistemaInterval);
        window.monitorSistemaInterval = null;
    }
};

window.liberarModeloOllama = async function(modelName) {
    let fd = new FormData();
    fd.append('action', 'liberar_modelo_ollama');
    fd.append('modelo', modelName);
    
    // Mostramos un pequeño toast informativo para que el usuario sepa que está reaccionando
    SwalDark.fire({toast: true, position: 'top-end', icon: 'info', title: 'Cerrando ' + modelName + '...', showConfirmButton: false, timer: 1500});
    
    try {
        await fetch('procesar.php', { method: 'POST', body: fd });
        // Forzamos al monitor a refrescarse al instante para que el modelo desaparezca visualmente
        setTimeout(actualizarDatosMonitor, 500); 
    } catch(e) {
        console.error("Error liberando Ollama:", e);
    }
};

window.lastComfyPendingIds = [];

function _mLang(key, fallback = '') {
    if (typeof window.MonitorLang !== 'undefined' && window.MonitorLang[key]) return window.MonitorLang[key];
    if (typeof GartyLang !== 'undefined' && GartyLang[key]) return GartyLang[key];
    return fallback;
}

function _escMon(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function _extraerResumenTicketComfy(queueItem) {
    const promptId = (Array.isArray(queueItem) && typeof queueItem[1] === 'string') ? queueItem[1] : '';
    const promptDef = (Array.isArray(queueItem) && queueItem[2] && typeof queueItem[2] === 'object')
        ? queueItem[2]
        : (Array.isArray(queueItem) ? queueItem.find(el => el && typeof el === 'object' && !Array.isArray(el)) : null);

    let modelName = '';
    let promptText = '';

    if (promptDef) {
        for (const nodeId in promptDef) {
            const node = promptDef[nodeId];
            if (!node || !node.class_type) continue;
            const inp = node.inputs || {};
            const ct = node.class_type;

            if (!modelName) {
                if ((ct === "CheckpointLoaderSimple" || ct === "CheckpointLoader" || ct === "LTXVLoader") && inp.ckpt_name) {
                    modelName = String(inp.ckpt_name).split(/[\\/]/).pop();
                } else if ((ct === "UNETLoader" || ct === "UnetLoaderGGUF") && inp.unet_name) {
                    modelName = String(inp.unet_name).split(/[\\/]/).pop();
                } else if (ct === "DownloadAndLoadCogVideoModel" && inp.model) {
                    modelName = String(inp.model).split(/[\\/]/).pop();
                } else if (ct === "HunyuanVideoFoley") {
                    modelName = "Hunyuan Video Foley";
                } else if (ct === "OmniVoiceEngineNode") {
                    modelName = "OmniVoice TTS";
                } else if (ct === "IndexTTSEngineNode") {
                    modelName = "IndexTTS-2";
                } else if (ct === "F5TTSAudioInputs") {
                    modelName = "F5-TTS";
                }
            }

            if (!promptText && (ct === "CLIPTextEncode" || ct.includes("TextEncode") || ct.includes("Prompt"))) {
                const rawTxt = typeof inp.text === 'string' ? inp.text : (typeof inp.prompt === 'string' ? inp.prompt : '');
                const trimmed = rawTxt.trim();
                if (trimmed.length > 4 && !/^low quality|worst quality|blurry/i.test(trimmed)) {
                    promptText = trimmed;
                }
            }
        }
    }

    return { promptId, modelName, promptText };
}

window.cancelarTicketCola = async function(promptId) {
    if (!promptId) return;
    try {
        const fd = new FormData();
        fd.append('action', 'gestionar_cola_comfy');
        fd.append('subaction', 'delete_item');
        fd.append('prompt_id', promptId);

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        if (typeof window.eliminarTicketPendiente === 'function') {
            window.eliminarTicketPendiente(promptId);
        }

        SwalDark.fire({
            toast: true, position: 'top-end', icon: 'success',
            title: _mLang('mon_toast_ticket_del', 'Ticket retirado de la cola'),
            showConfirmButton: false, timer: 1800
        });
        setTimeout(actualizarDatosMonitor, 350);
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message });
    }
};

window.vaciarColaPendiente = async function() {
    try {
        const idsSnapshot = [...window.lastComfyPendingIds];
        const fd = new FormData();
        fd.append('action', 'gestionar_cola_comfy');
        fd.append('subaction', 'clear_pending');

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        if (typeof window.eliminarTicketPendiente === 'function') {
            idsSnapshot.forEach(pid => window.eliminarTicketPendiente(pid));
        }

        SwalDark.fire({
            toast: true, position: 'top-end', icon: 'success',
            title: _mLang('mon_toast_pend_cleared', 'Cola de espera vaciada'),
            showConfirmButton: false, timer: 2000
        });
        setTimeout(actualizarDatosMonitor, 350);
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message });
    }
};

window.interrumpirRenderActual = async function() {
    try {
        const fd = new FormData();
        fd.append('action', 'gestionar_cola_comfy');
        fd.append('subaction', 'interrupt_running');

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        SwalDark.fire({
            toast: true, position: 'top-end', icon: 'warning',
            title: _mLang('mon_toast_interrupted', 'Render actual interrumpido'),
            showConfirmButton: false, timer: 2000
        });
        setTimeout(actualizarDatosMonitor, 400);
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message });
    }
};

window.lastSysStats = { comfy_sys: null, ollama: null };

async function actualizarDatosMonitor() {
    if (!document.getElementById('monitorSistemaOffcanvas').classList.contains('show')) return;

    const lblGpu = (typeof GartyLang !== 'undefined' && GartyLang.mon_gpu) ? GartyLang.mon_gpu : 'GPU';
    const lblRam = (typeof GartyLang !== 'undefined' && GartyLang.mon_ram) ? GartyLang.mon_ram : 'RAM';
    const lblFree = (typeof GartyLang !== 'undefined' && GartyLang.mon_vram_free) ? GartyLang.mon_vram_free : 'GB Libres';
    const lblWaitGpu = (typeof GartyLang !== 'undefined' && GartyLang.mon_wait_gpu) ? GartyLang.mon_wait_gpu : 'Esperando datos GPU...';
    const lblNoLlm = (typeof GartyLang !== 'undefined' && GartyLang.mon_no_llm) ? GartyLang.mon_no_llm : 'Ningún LLM cargado en VRAM.';
    const lblState = (typeof GartyLang !== 'undefined' && GartyLang.mon_state) ? GartyLang.mon_state : 'Estado:';
    const lblRendering = (typeof GartyLang !== 'undefined' && GartyLang.mon_rendering) ? GartyLang.mon_rendering : 'Renderizando';
    const lblIdle = (typeof GartyLang !== 'undefined' && GartyLang.mon_inactive) ? GartyLang.mon_inactive : 'Inactivo';
    const lblQueue = (typeof GartyLang !== 'undefined' && GartyLang.mon_queue_tasks) ? GartyLang.mon_queue_tasks : 'Tareas en Cola:';
    const lblErrUpdate = (typeof GartyLang !== 'undefined' && GartyLang.mon_err_update) ? GartyLang.mon_err_update : 'Fallo al actualizar el monitor de sistema.';

    try {
        let fd = new FormData(); fd.append('action', 'get_system_stats');
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        
        if (!res.ok) throw new Error("HTTP Status " + res.status);
        let textData = await res.text();
        if (!textData) throw new Error("Respuesta vacía del servidor");
        
        let data = JSON.parse(textData);

        if (data.comfy_sys) window.lastSysStats.comfy_sys = data.comfy_sys;
        if (data.ollama) window.lastSysStats.ollama = data.ollama;

        const activeComfySys = data.comfy_sys || window.lastSysStats.comfy_sys;
        const opacityStyle = (!data.comfy_sys) ? 'opacity: 0.6;' : 'opacity: 1;';

        // --- 1A. RENDERIZAR HARDWARE (VRAM, TEMP Y USO) ---
        const hwBox = document.getElementById('monHardwareData');
        if (activeComfySys && activeComfySys.devices && activeComfySys.devices.length > 0) {
            const gpu = activeComfySys.devices[0];
            const vramTotal = (gpu.vram_total / 1024 / 1024 / 1024).toFixed(2);
            const vramFree = (gpu.vram_free / 1024 / 1024 / 1024).toFixed(2);
            const vramUsed = (vramTotal - vramFree).toFixed(2);
            const percentUsed = Math.round((vramUsed / vramTotal) * 100);
            
            let colorClass = 'bg-success';
            if (percentUsed > 75) colorClass = 'bg-warning';
            if (percentUsed > 90) colorClass = 'bg-danger';

            // NOVO: Limpar a string gigante da placa gráfica
            let cleanGpuName = gpu.name || lblGpu;
            cleanGpuName = cleanGpuName.replace(/cuda:\d+\s*/gi, '')         // Remove "cuda:0 "
                                       .replace(/NVIDIA GeForce\s*/gi, '')   // Remove "NVIDIA GeForce "
                                       .replace(/\s*:\s*cudaMallocAsync.*/gi, ''); // Remove " : cudaMallocAsync"

            // Ler os dados extra injetados pelo PHP (nvidia-smi)
            let badgesExtra = '';
            if (data.gpu_extra) {
                const temp = data.gpu_extra.temp;
                const util = data.gpu_extra.util;
                
                // Semáforo de temperatura
                let colorTemp = 'text-success border-success';
                if (temp >= 70) colorTemp = 'text-warning border-warning';
                if (temp >= 80) colorTemp = 'text-danger border-danger';

                badgesExtra = `
                <div class="d-flex gap-2 mt-2">
                    <span class="badge bg-dark border ${colorTemp} shadow-sm" title="${GartyLang.mon_title_temp || 'Temperatura GPU'}"><i class="bi bi-thermometer-half"></i> ${temp}°C</span>
                    <span class="badge bg-dark border border-info text-info shadow-sm" title="${GartyLang.mon_title_uso || 'Uso del núcleo GPU'}"><i class="bi bi-activity"></i> ${util}% ${GartyLang.mon_lbl_uso || 'Uso'}</span>
                </div>
            `;
            }

            hwBox.innerHTML = `
                <div style="${opacityStyle} transition: opacity 0.3s;">
                    <div class="d-flex justify-content-between mb-1 align-items-center">
                        <span class="text-light fw-bold text-truncate me-2" style="max-width: 55%;" title="${gpu.name}">${cleanGpuName}</span>
                        <span class="fw-bold text-white small" style="white-space: nowrap;">${vramUsed} GB / ${vramTotal} GB</span>
                    </div>
                    <div class="progress shadow-sm" style="height: 12px; background-color: rgba(255,255,255,0.1);">
                        <div class="progress-bar progress-bar-striped progress-bar-animated ${colorClass}" style="width: ${percentUsed}%"></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-1">
                        ${badgesExtra}
                        <span class="small text-success fw-bold">${vramFree} ${lblFree}</span>
                    </div>
                </div>
            `;
        } else {
            hwBox.innerHTML = `<div class="text-center text-success" style="opacity: 0.7;"><div class="spinner-border spinner-border-sm me-2"></div>${lblWaitGpu}</div>`;
        }

        // --- 1B. RENDERIZAR HARDWARE (RAM SISTEMA) ---
        const ramBox = document.getElementById('monRamData');
        if (activeComfySys && activeComfySys.system) {
            const sys = activeComfySys.system;
            const ramTotal = (sys.ram_total / 1024 / 1024 / 1024).toFixed(2);
            const ramFree = (sys.ram_free / 1024 / 1024 / 1024).toFixed(2);
            const ramUsed = (ramTotal - ramFree).toFixed(2);
            const percentRamUsed = Math.round((ramUsed / ramTotal) * 100);
            
            let colorRamClass = 'bg-warning';
            if (percentRamUsed > 85) colorRamClass = 'bg-danger';

            ramBox.innerHTML = `
                <div style="${opacityStyle} transition: opacity 0.3s;">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-light">${lblRam}</span>
                        <span class="fw-bold text-white">${ramUsed} GB / ${ramTotal} GB</span>
                    </div>
                    <div class="progress" style="height: 10px; background-color: rgba(255,255,255,0.1);">
                        <div class="progress-bar progress-bar-striped progress-bar-animated ${colorRamClass}" style="width: ${percentRamUsed}%"></div>
                    </div>
                    <div class="text-end mt-1 small text-warning">${ramFree} ${lblFree}</div>
                </div>
            `;
        } else {
            if (ramBox) ramBox.innerHTML = `<div class="text-center text-warning" style="opacity: 0.7;">Esperando datos RAM...</div>`;
        }

        // --- 2. RENDERIZAR OLLAMA ---
        const activeOllama = data.ollama || window.lastSysStats.ollama;
        const ollamaBox = document.getElementById('monOllamaData');
        
        if (activeOllama && activeOllama.models && activeOllama.models.length > 0) {
            let htmlOllama = '';
            const opacityOllama = (!data.ollama) ? 'opacity: 0.6;' : 'opacity: 1;';
            
            activeOllama.models.forEach(mod => {
                const sizeGB = (mod.size / 1024 / 1024 / 1024).toFixed(2);
                htmlOllama += `
                <div class="d-flex justify-content-between align-items-center border-bottom border-info pb-1 mb-1" style="border-color: rgba(13,202,240,0.2) !important; ${opacityOllama}">
                    <span class="text-white text-truncate" style="max-width: 55%;" title="${mod.name}">${mod.name}</span>
                    <div class="text-end" style="white-space: nowrap;">
                        <span class="text-info fw-bold me-2" style="font-size: 0.8rem;">${sizeGB} GB</span>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 border-0 shadow-none" onclick="liberarModeloOllama('${mod.name}')" title="Cerrar modelo y liberar VRAM"><i class="bi bi-x-circle-fill"></i></button>
                    </div>
                </div>`;
            });
            ollamaBox.innerHTML = htmlOllama;
        } else {
            ollamaBox.innerHTML = `<div class="text-center text-info" style="opacity: 0.7;">${lblNoLlm}</div>`;
        }

        // --- 3. RENDERIZAR COMFYUI QUEUE (CONTROL GRANULAR) ---
        const lblOffline = (typeof GartyLang !== 'undefined' && GartyLang.mon_offline) ? GartyLang.mon_offline : 'Desconectado';
        const comfyBox = document.getElementById('monComfyData');
        if (data.comfy_queue) {
            const runningList = Array.isArray(data.comfy_queue.queue_running) ? data.comfy_queue.queue_running : [];
            const pendingList = Array.isArray(data.comfy_queue.queue_pending) ? data.comfy_queue.queue_pending : [];
            const running = runningList.length;
            const pending = pendingList.length;

            const statusBadge = running > 0
                ? `<span class="badge bg-primary text-white"><span class="spinner-grow spinner-grow-sm me-1"></span> ${lblRendering}</span>`
                : `<span class="badge" style="background-color: rgba(255,255,255,0.1); color: #ccc;"><i class="bi bi-moon-fill"></i> ${lblIdle}</span>`;

            const activeInfo = running > 0 ? _extraerResumenTicketComfy(runningList[0]) : null;
            if (activeInfo && activeInfo.modelName) {
                window.lastComfyLoadedModel = activeInfo.modelName;
            }

            const gpuDev = (activeComfySys && activeComfySys.devices && activeComfySys.devices[0]) ? activeComfySys.devices[0] : null;
            const vramUsedNum = gpuDev ? ((gpuDev.vram_total - gpuDev.vram_free) / 1024 / 1024 / 1024) : 0;
            if (running === 0 && vramUsedNum < 3.5) {
                window.lastComfyLoadedModel = null;
            }

            const modelToDisplay = (activeInfo && activeInfo.modelName) ? activeInfo.modelName : (window.lastComfyLoadedModel || '');
            let currentModelTask = '';
            if (running > 0) {
                const shortId = activeInfo?.promptId ? activeInfo.promptId.slice(0, 8) : '';
                const snippet = activeInfo?.promptText
                    ? `<div class="text-secondary text-truncate mt-1" style="font-size: 0.72rem;" title="${_escMon(activeInfo.promptText)}">${_escMon(activeInfo.promptText)}</div>`
                    : '';
                currentModelTask = `
                <div class="mt-2 pt-2 border-top border-secondary text-light" style="border-color: rgba(255,255,255,0.1) !important;">
                    <div class="d-flex justify-content-between align-items-center gap-1">
                        <span class="small text-secondary text-nowrap"><i class="bi bi-box-seam"></i> ${_escMon(_mLang('mon_lbl_model_active', 'Modelo:'))}</span>
                        <span class="small text-info text-truncate fw-bold flex-grow-1 text-end" title="${_escMon(modelToDisplay || shortId)}">${_escMon(modelToDisplay || ('#' + shortId))}</span>
                        <button type="button" class="btn btn-sm btn-outline-warning py-0 px-1 border-0 shadow-none ms-1" onclick="interrumpirRenderActual()" title="${_escMon(_mLang('mon_btn_stop_current', 'Detener render actual'))}">
                            <i class="bi bi-stop-circle-fill"></i>
                        </button>
                    </div>
                    ${snippet}
                </div>`;
            } else if (modelToDisplay) {
                currentModelTask = `
                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top border-secondary text-light" style="border-color: rgba(255,255,255,0.1) !important;">
                    <span class="small text-secondary"><i class="bi bi-box-seam"></i> ${_escMon(_mLang('mon_lbl_model_vram', 'En VRAM:'))}</span>
                    <span class="small text-info text-truncate ms-2 fw-bold" style="max-width: 65%;" title="${_escMon(modelToDisplay)}">${_escMon(modelToDisplay)}</span>
                </div>`;
            }

            // Lista granular de tickets en espera
            window.lastComfyPendingIds = [];
            let pendingHtml = '';
            if (pending > 0) {
                const filas = pendingList.map((qItem, idx) => {
                    const info = _extraerResumenTicketComfy(qItem);
                    if (info.promptId) window.lastComfyPendingIds.push(info.promptId);
                    const safePid = info.promptId.replace(/[^a-zA-Z0-9_-]/g, '');
                    const labelMain = info.modelName || ('#' + (info.promptId ? info.promptId.slice(0, 8) : (idx + 1)));
                    const titleAttr = info.promptText ? `${labelMain} — ${info.promptText}` : labelMain;
                    return `
                    <div class="d-flex justify-content-between align-items-center gap-2 py-1 border-top border-secondary" style="border-color: rgba(255,255,255,0.08) !important;">
                        <span class="badge bg-dark border border-secondary text-secondary" style="font-size: 0.68rem;">#${idx + 1}</span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="small text-light text-truncate" title="${_escMon(titleAttr)}">${_escMon(labelMain)}</div>
                            ${info.promptText ? `<div class="text-secondary text-truncate" style="font-size: 0.7rem;">${_escMon(info.promptText)}</div>` : ''}
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 border-0 shadow-none" onclick="cancelarTicketCola('${safePid}')" title="${_escMon(_mLang('mon_btn_del_ticket', 'Quitar de la cola'))}">
                            <i class="bi bi-x-circle-fill"></i>
                        </button>
                    </div>`;
                }).join('');

                pendingHtml = `
                <div class="mt-2 pt-2 border-top border-primary" style="border-color: rgba(13,110,253,0.3) !important;">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small text-warning fw-bold"><i class="bi bi-list-ol me-1"></i>${_escMon(_mLang('mon_pending_list_tit', 'En espera'))} (${pending})</span>
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" style="font-size: 0.72rem;" onclick="vaciarColaPendiente()" title="${_escMon(_mLang('mon_btn_clear_pend_tit', 'Vaciar espera'))}">
                            <i class="bi bi-trash3 me-1"></i>${_escMon(_mLang('mon_btn_clear_pending', 'Vaciar espera'))}
                        </button>
                    </div>
                    <div style="max-height: 180px; overflow-y: auto;">${filas}</div>
                </div>`;
            }

            comfyBox.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-2 text-light">
                    <span>${lblState}</span> ${statusBadge}
                </div>
                <div class="d-flex justify-content-between align-items-center text-light">
                    <span>${lblQueue}</span> <span class="badge bg-dark border border-primary text-primary">${running + pending}</span>
                </div>
                ${currentModelTask}
                ${pendingHtml}
            `;
        } else {
            window.lastComfyPendingIds = [];
            comfyBox.innerHTML = `<div class="text-center text-danger"><i class="bi bi-plug-fill"></i> ${lblOffline}</div>`;
        }

    } catch (e) {
        console.warn(lblErrUpdate, e);
    }
}

// ==============================================================================
// --- RESTAURADOR UNIVERSAL DE MODELO Y LORAS (HISTORIAL, GALERÍA Y RAYOS X) ---
// ==============================================================================
window.aplicarModeloYLoras = async function(targetModelName, lorasArray = [], onAfterModelSelect = null) {
    // 1. Esperamos hasta 4 segundos a que descargarModelosDisponibles() y loadModelsAndLoras() terminen de cargar
    let intentos = 0;
    while (intentos < 40 && (!window.modelosDBSistema || window.modelosDBSistema.length === 0)) {
        await new Promise(r => setTimeout(r, 100));
        intentos++;
    }
    // Si tiene permisos avanzados, damos margen también a que cargue la lista de LoRAs
    if (lorasArray.length > 0) {
        let intentosLora = 0;
        while (intentosLora < 30 && (!loadedLoras || loadedLoras.length === 0)) {
            await new Promise(r => setTimeout(r, 100));
            intentosLora++;
        }
    }

    const norm = (str) => String(str || '').split(/[\\/]/).pop().toLowerCase().replace(/\.(safetensors|ckpt|gguf|pt|pth|bin|sft)$/i, '').trim();
    const targetClean = norm(targetModelName);

    // 2. BUSCAR Y SELECCIONAR EL MODELO EN LA BASE DE DATOS DEL USUARIO
    if (targetClean && window.modelosDBSistema && window.modelosDBSistema.length > 0) {
        let matchedModel = window.modelosDBSistema.find(m => {
            if (m.motor !== 'comfyui') return false;
            const archClean = norm(m.nombre_archivo);
            const visClean = norm(m.nombre_visual);
            return (archClean && (archClean === targetClean || archClean.includes(targetClean) || targetClean.includes(archClean))) ||
                   (visClean && (visClean === targetClean || visClean.includes(targetClean) || targetClean.includes(visClean)));
        });

        if (matchedModel) {
            const mapaCat = { 'sd15': '[SD15]', 'sdxl': '[SDXL]', 'flux': '[NATURAL_IMAGE]', 'video': '[VIDEO]' };
            const catUI = mapaCat[(matchedModel.categoria || '').toLowerCase()];
            const selectorEl = document.getElementById('selector');

            // Si el modelo pertenece a otra categoría gráfica, cambiamos la pestaña automáticamente
            if (catUI && selectorEl && selectorEl.value !== catUI && selectorEl.value !== '[CHAT]') {
                selectorEl.value = catUI;
                if (typeof updateUIForSelector === 'function') updateUIForSelector(catUI);
                updateModelFilter(catUI);
            }

            const modelSel = document.getElementById('modelSelector');
            if (modelSel) {
                modelSel.value = matchedModel.id;
                syncLorasWithSelectedModel();
                if (typeof window.actualizarUxHerramientasDiT === 'function') window.actualizarUxHerramientasDiT();
            }
        }
    }

    // 3. APLICAMOS LOS PARÁMETROS TÉCNICOS DE LA IMAGEN (DESPUÉS del modelo para que no se pisen)
    if (typeof onAfterModelSelect === 'function') {
        onAfterModelSelect();
    }

    // 4. BUSCAR Y SELECCIONAR LOS LORAS (SI EL USUARIO LOS TIENE EN SU CARPETA)
    const switchLoras = document.getElementById('loraToggle');
    const loraUI = document.getElementById('loraUI');
    const wrapper = document.getElementById('lorasWrapper');
    if (!switchLoras || !wrapper) return;

    wrapper.innerHTML = '';

    if (lorasArray && lorasArray.length > 0) {
        let algunoEncontrado = false;

        lorasArray.forEach(item => {
            const buscadoClean = norm(item.name);
            if (!buscadoClean) return;

            // Buscamos primero en los LoRAs filtrados de la categoría, y como respaldo en toda la carpeta loras/ del usuario
            let matchPath = filteredLoras.find(l => norm(l) === buscadoClean)
                         || filteredLoras.find(l => norm(l).includes(buscadoClean) || buscadoClean.includes(norm(l)))
                         || loadedLoras.find(l => norm(l) === buscadoClean)
                         || loadedLoras.find(l => norm(l).includes(buscadoClean) || buscadoClean.includes(norm(l)));

            if (matchPath) {
                algunoEncontrado = true;
                addLoraRow();
                const filas = wrapper.querySelectorAll('.lora-row');
                const filaActual = filas[filas.length - 1];

                if (filaActual) {
                    const select = filaActual.querySelector('.lora-selector');
                    if (select) {
                        // Si el LoRA existe en el disco del usuario pero estaba en otra subcarpeta no listada en filteredLoras, lo añadimos al select
                        if (!Array.from(select.options).some(o => o.value === matchPath)) {
                            const optExtra = document.createElement('option');
                            optExtra.value = matchPath;
                            optExtra.textContent = matchPath.split(/[\\/]/).pop();
                            select.appendChild(optExtra);
                        }
                        select.value = matchPath;
                        select.dispatchEvent(new Event('change'));
                    }
                    const inputH = filaActual.querySelector('.lora-strength-high');
                    const inputL = filaActual.querySelector('.lora-strength-low');
                    if (inputH && item.high !== undefined) inputH.value = item.high;
                    if (inputL && item.low !== undefined) inputL.value = item.low;
                }
            }
        });

        if (algunoEncontrado) {
            switchLoras.checked = true;
            if (loraUI) loraUI.classList.remove('d-none');
        } else {
            switchLoras.checked = false;
            if (loraUI) loraUI.classList.add('d-none');
            addLoraRow();
        }
    } else {
        switchLoras.checked = false;
        if (loraUI) loraUI.classList.add('d-none');
        addLoraRow();
    }
};

// ==============================================================================
// --- MÓDULO: REFMODS DE MINIMAX H3 (UI CONDICIONAL) ---
// ==============================================================================
function _tRefMod(key, fallback) {
    return (typeof GartyLang !== 'undefined' && GartyLang[key]) ? GartyLang[key] : fallback;
}

function ensureRefModContainer() {
    let cont = document.getElementById('refmodContainer');
    if (cont) return cont;

    const loraCont = document.getElementById('loraContainer');
    if (!loraCont) return null;

    const html = `
    <div id="refmodContainer" class="mb-3 p-2 rounded border border-info" style="display: none; background: rgba(13, 202, 240, 0.05);">
        <div class="d-flex justify-content-between align-items-center">
            <div class="form-check form-switch m-0">
                <input class="form-check-input border-info" type="checkbox" id="refmodToggle" onchange="toggleRefModUI()">
                <label class="form-check-label text-info fw-bold small" for="refmodToggle">
                    <i class="bi bi-layers-half me-1"></i> ${_tRefMod('refmod_title', 'RefMods (MiniMax H3)')}
                </label>
            </div>
            <span class="badge bg-dark border border-info text-info" id="refmodCountBadge" style="font-size: 0.7rem;">0 ${_tRefMod('refmod_avail', 'disponibles')}</span>
        </div>
        <div id="refmodUI" class="d-none mt-2 pt-2 border-top border-secondary">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <div class="input-group input-group-sm" style="max-width: 195px;" title="${_tRefMod('refmod_retention_title', 'Fuerza maestra de retención')}">
                    <span class="input-group-text bg-dark border-secondary text-info fw-bold">${_tRefMod('refmod_retention_lbl', 'Retention')}</span>
                    <input type="number" id="refmodRetention" class="form-control bg-dark text-light border-secondary" value="1.0" min="0.0" max="1.0" step="0.05">
                </div>
                <button type="button" class="btn btn-sm btn-outline-info py-1 px-2" onclick="addRefModRow()">
                    <i class="bi bi-plus-lg"></i> ${_tRefMod('refmod_btn_add', 'Añadir RefMod')}
                </button>
            </div>
            <div id="refmodsWrapper"></div>
        </div>
    </div>`;

    loraCont.insertAdjacentHTML('afterend', html);
    return document.getElementById('refmodContainer');
}

window.toggleRefModUI = function() {
    const toggle = document.getElementById('refmodToggle');
    const ui = document.getElementById('refmodUI');
    const wrapper = document.getElementById('refmodsWrapper');
    if (!toggle || !ui) return;

    ui.classList.toggle('d-none', !toggle.checked);
    if (toggle.checked && wrapper && wrapper.querySelectorAll('.refmod-row').length === 0) {
        addRefModRow();
    }
};

window.addRefModRow = function(presetItem = null) {
    const wrapper = document.getElementById('refmodsWrapper');
    if (!wrapper) return;
    if (wrapper.querySelectorAll('.refmod-row').length >= 8) {
        SwalDark.fire({
            toast: true,
            position: 'top-end',
            icon: 'info',
            title: _tRefMod('refmod_max_limit', 'Máximo 8 RefMods simultáneos'),
            showConfirmButton: false,
            timer: 2000
        });
        return;
    }

    const optEmpty = loadedRefMods.length > 0
        ? _tRefMod('opt_no_refmod', '-- Sin RefMod --')
        : _tRefMod('opt_no_refmod_folder', '-- Sin RefMods en models/refmods --');
    let optionsHtml = `<option value="">${optEmpty}</option>`;
    loadedRefMods.forEach(rm => {
        optionsHtml += `<option value="${rm}">${rm}</option>`;
    });

    const row = document.createElement('div');
    row.className = 'row g-1 mb-2 align-items-center refmod-row';
    row.innerHTML = `
        <div class="col-5 d-flex">
            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 me-1" onclick="this.closest('.refmod-row').remove()" title="${_tRefMod('refmod_btn_rmv', 'Quitar RefMod')}"><i class="bi bi-x"></i></button>
            <select class="form-select form-select-sm bg-dark text-light border-secondary refmod-selector">${optionsHtml}</select>
        </div>
        <div class="col-2">
            <div class="input-group input-group-sm" title="${_tRefMod('refmod_title_str', 'Fuerza del RefMod (0.0 a 1.0)')}">
                <span class="input-group-text bg-dark border-secondary text-warning px-1 fw-bold">F</span>
                <input type="number" class="form-control bg-dark text-light border-secondary px-1 refmod-strength" value="1.0" min="0.0" max="1.0" step="0.05">
            </div>
        </div>
        <div class="col-2">
            <div class="input-group input-group-sm" title="${_tRefMod('refmod_title_copies', 'Copias a inyectar')}">
                <span class="input-group-text bg-dark border-secondary text-info px-1 fw-bold">x</span>
                <input type="number" class="form-control bg-dark text-light border-secondary px-1 refmod-copies" value="1" min="1" max="10" step="1">
            </div>
        </div>
        <div class="col-3">
            <select class="form-select form-select-sm bg-dark text-light border-secondary refmod-components" title="${_tRefMod('refmod_title_comp', 'Modalidad a cargar')}">
                <option value="All" selected>${_tRefMod('refmod_comp_all', 'Todo')}</option>
                <option value="Visual">${_tRefMod('refmod_comp_visual', 'Visual')}</option>
                <option value="Audio">${_tRefMod('refmod_comp_audio', 'Audio')}</option>
            </select>
        </div>
        <div class="col-12 mt-1 d-flex align-items-center gap-2">
            <img class="refmod-preview-img rounded border border-info shadow-sm" src="" style="display:none; width: 48px; height: 48px; object-fit: cover; cursor: zoom-in;" onclick="if(typeof abrirVisor === 'function') abrirVisor(this.src)" title="${_tRefMod('refmod_preview_title', 'Clic para ampliar vista previa')}">
            <span class="badge bg-secondary text-info border border-info refmod-trigger-badge text-wrap text-break" style="display:none; cursor:pointer; text-align: left;" title="${_tRefMod('lora_title_add', 'Clic para añadir al prompt')}"></span>
        </div>`;

    wrapper.appendChild(row);

    const selectEl = row.querySelector('.refmod-selector');
    const previewImg = row.querySelector('.refmod-preview-img');
    const triggerBadge = row.querySelector('.refmod-trigger-badge');

    selectEl.addEventListener('change', function() {
        const rmName = this.value;
        if (triggerBadge) triggerBadge.style.display = 'none';
        if (previewImg) { previewImg.style.display = 'none'; previewImg.src = ''; }
        if (!rmName) return;

        const fd = new FormData();
        fd.append('action', 'get_lora_trigger');
        fd.append('lora_name', rmName);
        fd.append('is_refmod', '1');

        fetch('procesar.php', { method: 'POST', body: fd })
        .then(r => r.text())
        .then(text => {
            try {
                const data = JSON.parse(text);
                if (data.preview && previewImg) {
                    previewImg.src = data.preview;
                    previewImg.style.display = 'inline-block';
                }
                if (data.triggers && data.triggers.trim() !== '' && triggerBadge) {
                    triggerBadge.innerText = "✨ " + _tRefMod('lora_lbl_triggers', 'Triggers') + ": " + data.triggers;
                    triggerBadge.style.display = 'inline-block';
                    triggerBadge.onclick = function() {
                        const isDirect = document.getElementById('modoDirectoToggle')?.checked;
                        const posBox = document.getElementById('posContent');
                        const descBox = document.getElementById('descripcion');

                        if (isDirect && posBox) {
                            const actual = posBox.innerText.trim();
                            posBox.innerText = actual ? (actual + ', ' + data.triggers) : data.triggers;
                        } else if (descBox) {
                            const actual = descBox.value.trim();
                            descBox.value = actual ? (actual + ', ' + data.triggers) : data.triggers;
                        } else {
                            navigator.clipboard.writeText(data.triggers);
                        }
                        SwalDark.fire({
                            toast: true,
                            position: 'top-end',
                            icon: 'success',
                            title: _tRefMod('lora_msg_trig_copied', 'Trigger añadido'),
                            text: data.triggers,
                            showConfirmButton: false,
                            timer: 2000
                        });
                    };
                }
            } catch (e) {}
        }).catch(() => {});
    });

    if (presetItem) {
        if (selectEl && presetItem.name) {
            if (!Array.from(selectEl.options).some(o => o.value === presetItem.name)) {
                selectEl.add(new Option(presetItem.name, presetItem.name));
            }
            selectEl.value = presetItem.name;
            selectEl.dispatchEvent(new Event('change'));
        }
        if (presetItem.strength !== undefined) row.querySelector('.refmod-strength').value = presetItem.strength;
        if (presetItem.copies !== undefined) row.querySelector('.refmod-copies').value = presetItem.copies;
        if (presetItem.components) row.querySelector('.refmod-components').value = presetItem.components;
    }
};

window.refreshRefModSelects = function() {
    const badge = document.getElementById('refmodCountBadge');
    if (badge) badge.textContent = `${loadedRefMods.length} ${_tRefMod('refmod_avail', 'disponibles')}`;

    const optEmpty = loadedRefMods.length > 0
        ? _tRefMod('opt_no_refmod', '-- Sin RefMod --')
        : _tRefMod('opt_no_refmod_folder', '-- Sin RefMods en models/refmods --');
    document.querySelectorAll('.refmod-selector').forEach(select => {
        const currentVal = select.value;
        select.innerHTML = `<option value="">${optEmpty}</option>`;
        loadedRefMods.forEach(rm => {
            select.add(new Option(rm, rm));
        });
        if (currentVal && loadedRefMods.includes(currentVal)) {
            select.value = currentVal;
        }
    });
};

window.syncRefModsWithSelectedModel = function() {
    const cont = ensureRefModContainer();
    if (!cont) return;

    const modelSel = document.getElementById('modelSelector');
    const opt = (modelSel && modelSel.selectedIndex >= 0) ? modelSel.options[modelSel.selectedIndex] : null;
    const firma = opt && !opt.disabled && opt.value !== ''
        ? (opt.text + ' ' + opt.value + ' ' + (opt.dataset?.archivo || '')).toLowerCase()
        : '';

    const esMinimax = firma.includes('minimax');
    cont.style.display = esMinimax ? 'block' : 'none';
    if (esMinimax) refreshRefModSelects();
};