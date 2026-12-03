// ==============================================================================
// --- VIDEO.JS: MESA DE MEZCLAS, FUSIÓN Y AUTOREGRESIVO LTX/WAN ---
// ==============================================================================

let listaVideosFusion = [];
let currentVideoUploadBase64 = null;

function esUsuarioProVideo() {
    return typeof APP_ENV !== 'undefined' && Boolean(
        APP_ENV.isPro || APP_ENV.isAdmin || APP_ENV.userRole === 'pro' || APP_ENV.userRole === 'admin'
    );
}

// --- CALCULADORA INTELIGENTE DE FRAMES POR FRAGMENTO (BBDD + FALLBACK POR MODELO Y RESOLUCIÓN) ---
window.obtenerLimiteFramesVideo = function() {
    // 1. Detectar la resolución real de vídeo en la interfaz (cajas vidWidth/vidHeight o selector video_aspect_ratio)
    const wInput = parseInt(document.getElementById('vidWidth')?.value);
    const hInput = parseInt(document.getElementById('vidHeight')?.value);
    const aspectStr = document.getElementById('video_aspect_ratio')?.value || '832x480';
    const parts = aspectStr.split('x');

    const w = !isNaN(wInput) && wInput > 0 ? wInput : (parseInt(parts[0]) || 832);
    const h = !isNaN(hInput) && hInput > 0 ? hInput : (parseInt(parts[1]) || 480);
    const totalPixels = w * h;

    let resTier = 0; // SD por defecto (<= 450.000 px: 832x480, 480x832, 640x640, 768x512)
    if (totalPixels > 1000000) {
        resTier = 2; // FHD (> 1M px: 1920x1080, 1080x1920, 1024x1024)
    } else if (totalPixels > 450000) {
        resTier = 1; // HD (450k - 1M px: 1280x720, 720x1280, 960x960)
    }

    // 2. Buscar el modelo activo en window.modelosDBSistema (por ID, archivo o nombre visual)
    const sel = document.getElementById('modelSelector');
    const optSel = (sel && sel.selectedIndex >= 0) ? sel.options[sel.selectedIndex] : null;
    const valModelo = sel ? sel.value : '';
    const txtModelo = optSel ? optSel.text : '';
    const archDataset = optSel?.dataset?.archivo || '';
    const firmaCompleta = (valModelo + ' ' + txtModelo + ' ' + archDataset).toLowerCase();

    let cfgBD = '';
    const listaModelos = window.modelosDBSistema || window.modelosDisponibles;
    if (Array.isArray(listaModelos)) {
        const modObj = listaModelos.find(m => 
            String(m.id) === String(valModelo) || 
            m.nombre_archivo === valModelo || 
            m.nombre_archivo === archDataset || 
            m.nombre_visual === txtModelo
        );
        if (modObj && modObj.limites_frames) {
            cfgBD = String(modObj.limites_frames).trim();
        }
    }

    // Si en la BBDD pusiste ej. "360/121/121" o "81, 49, 33" o un único número "161"
    if (cfgBD !== '') {
        const nums = cfgBD.split(/[\/,;|\s]+/).map(n => parseInt(n.trim())).filter(n => !isNaN(n) && n > 0);
        if (nums.length > 0) {
            return nums[Math.min(resTier, nums.length - 1)];
        }
    }

    // 3. FALLBACK AUTOMÁTICO: Distingue familia de arquitectura + si es versión Ligera/Destilada/GGUF vs Completa
    const esLigero = /(distill|turbo|light|fp8|gguf|q4|q5|q6|q8|int8|pruned|2b)/i.test(firmaCompleta);
    const esLTX25  = /(ltx.*2\.5|ltx.*25|ltx2)/i.test(firmaCompleta);

    let limitesFallback = [81, 49, 33]; // Por defecto para motores DiT densos (Wan, Hunyuan, etc.)

    if (firmaCompleta.includes('ltx')) {
        if (esLTX25 && !esLigero) {
            limitesFallback = [161, 97, 49];  // LTX 2.5 Full/Pesado
        } else if (esLTX25 && esLigero) {
            limitesFallback = [209, 121, 65]; // LTX 2.5 GGUF/FP8/Distilled
        } else {
            limitesFallback = esLigero ? [241, 121, 81] : [193, 121, 65]; // LTX clásico
        }
    } else if (firmaCompleta.includes('minimax')) {
        limitesFallback = esLigero ? [81, 49, 33] : [65, 41, 25];
    } else if (firmaCompleta.includes('cogvideo')) {
        limitesFallback = esLigero ? [81, 49, 33] : [49, 33, 17];
    } else if (firmaCompleta.includes('wan') || firmaCompleta.includes('hunyuan')) {
        limitesFallback = esLigero ? [81, 49, 33] : [65, 33, 17];
    }

    return limitesFallback[resTier];
};

// --- MOTOR AUTOREGRESIVO JS (EL DIRECTOR DE ORQUESTA DE FRAMES) ---
async function lanzarVideoEncadenado(fdOriginal, totalFramesPeticion, maxFramesOverride = null) {
	if (!esUsuarioProVideo()) {
		SwalDark.fire({ icon: 'info', title: 'PRO', text: (typeof GartyLang !== 'undefined' && GartyLang.err_pro_video) ? GartyLang.err_pro_video : 'El Estudio de Vídeo es exclusivo para usuarios PRO.' });
		return;
	}
    const framesPorTramo = maxFramesOverride || (typeof window.obtenerLimiteFramesVideo === 'function' ? window.obtenerLimiteFramesVideo() : 121); 
    const totalTramos = Math.ceil(totalFramesPeticion / framesPorTramo);
    let tramosNombres = [];
    
    let audioDataOriginal = fdOriginal.get('audio_data');
    fdOriginal.delete('audio_data'); 
    
    // FIX HISTORIAL: Borramos el ID anterior para forzar una fila nueva en la BD (Evita mezclar Wan y LTX)
    fdOriginal.delete('historial_id');
    if (typeof currentPromptId !== 'undefined') currentPromptId = 0; 
    
    const progressContainer = document.getElementById('progressContainer');
    const progressBar = document.getElementById('progressBar');
    const progressText = document.getElementById('progressText');
    const visorInfo = document.getElementById('imageResult'); 

    // Helper para pintar el vídeo finalizado en el visor principal (con o sin construirTarjetaImagen)
    const renderizarVideoFinalEnVisor = (b64OrUrl, fileName = 'video.mp4') => {
        window._wsRenderFinished = true;
        if (!visorInfo) return;
        if (typeof construirTarjetaImagen === 'function') {
			visorInfo.innerHTML = `<div class="row g-3">${construirTarjetaImagen(fileName !== 'video.mp4' ? fileName : b64OrUrl, 0, false, false, fileName)}</div>`;
			return;
		}
        const srcVideo = (fileName && fileName !== 'video.mp4') 
            ? (`galeria/${fileName}?t=${Date.now()}`) 
            : (String(b64OrUrl).startsWith('data:') ? b64OrUrl : `data:video/mp4;base64,${b64OrUrl}`);
        visorInfo.innerHTML = `
            <div class="card bg-dark border-secondary shadow-lg overflow-hidden mx-auto" style="max-width: 900px;">
                <video src="${srcVideo}" class="w-100 d-block" controls autoplay loop playsinline style="max-height: 75vh; background:#000;"></video>
            </div>`;
    };

    // --- Función radar interna con cerrojo anti-solapamiento y límite de 30 min ---
    const pollTicket = async (promptId, dbId, numTramo) => {
        return new Promise((resolve, reject) => {
            let attempts = 0;
            let isPolling = false;
            const interval = setInterval(async () => {
                if (isPolling) return;
                isPolling = true;
                attempts++;

                // Actualizamos el subtítulo del visor WebSocket si está en pantalla para que el usuario sepa en qué tramo va
                const wsStatus = document.getElementById('wsNodeStatus');
                if (wsStatus && totalTramos > 1) {
                    wsStatus.innerText = `${GartyLang.msg_proc_tramo1 || 'Procesando tramo'} ${numTramo} ${GartyLang.msg_proc_tramo2 || 'de'} ${totalTramos}...`;
                }

                // Límite de 30 minutos (600 * 3s)
                if (attempts > 600) {
                    clearInterval(interval);
                    isPolling = false;
                    reject(new Error(GartyLang.err_timeout_invalid || "Timeout esperando a ComfyUI"));
                    return;
                }
                
                let fdCheck = new FormData(); 
                fdCheck.append('action', 'check_ticket'); 
                fdCheck.append('prompt_id', promptId); 
                fdCheck.append('historial_id', dbId);
                try {
                    let resC = await fetch('procesar.php', { method: 'POST', body: fdCheck });
                    let dataC = await resC.json();
                    if (dataC.error || dataC.status === 'failed' || dataC.status === 'error') { 
                        clearInterval(interval);
                        isPolling = false;
                        reject(new Error(dataC.error || dataC.msg || "Error en ComfyUI al generar el tramo.")); 
                        return;
                    } else if (dataC.status === 'completed') { 
                        clearInterval(interval);
                        isPolling = false;
                        resolve(dataC); 
                        return;
                    }
                } catch(e) {
                    console.warn("Fallo leve de red al consultar ticket, reintentando...", e);
                }
                isPolling = false;
            }, 3000);
        });
    };

    try {
        window._wsRenderFinished = false;
        if (progressContainer) { progressContainer.classList.remove('d-none'); progressContainer.style.display = 'block'; }
        if (progressBar) {
            progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-success';
            progressBar.style.cssText = ''; 
        }

        if (isNaN(totalTramos) || totalTramos <= 0) {
            throw new Error(GartyLang.err_invalid_frames);
        }

        for (let i = 0; i < totalTramos; i++) {
            window._wsRenderFinished = false; // Permitimos al WebSocket mostrar el % de este tramo
            let fdTramo = new FormData();
            for (let pair of fdOriginal.entries()) {
                fdTramo.append(pair[0], pair[1]);
            }
            
            fdTramo.set('video_frames', framesPorTramo);
            fdTramo.set('is_tramo', 'true');
            fdTramo.set('async_mode', 'true'); 
            
            if (i === 0) {
                if (!fdTramo.get('init_image') && typeof currentImageBase64 !== 'undefined' && currentImageBase64) {
                    let cleanImg = currentImageBase64.includes(',') ? currentImageBase64.split(',')[1] : currentImageBase64;
                    fdTramo.set('init_image', cleanImg);
                }
            } else {
                // En los tramos de continuación (2, 3...) usamos exclusivamente el último frame del tramo anterior
                fdTramo.delete('init_image');
                fdTramo.delete('has_tray_images');
                for (let t = 1; t <= 9; t++) fdTramo.delete('tray_image_' + t);
                fdTramo.set('previous_video', tramosNombres[i - 1]);
            }
            
            if (progressText) progressText.innerHTML = `<i class="bi bi-gear-wide-connected spin-icon"></i> ${GartyLang.msg_proc_tramo1} ${i + 1} ${GartyLang.msg_proc_tramo2} ${totalTramos}...`;
            let porcentaje = Math.round(((i) / totalTramos) * 100);
            if (progressBar) {
                progressBar.style.width = porcentaje + '%';
                progressBar.innerText = porcentaje + '%';
            }

            let res = await fetch('procesar.php', { method: 'POST', body: fdTramo });
            let data = await res.json();

            if (data.status === 'ticket_issued' && data.prompt_id) {
                let finalData = await pollTicket(data.prompt_id, data.historial_id || 0, i + 1);
                let nombreArchivoTramo = (finalData.filenames && finalData.filenames[0]) || finalData.filename || '';
                if (nombreArchivoTramo) {
                    tramosNombres.push(nombreArchivoTramo);
                } else {
                    throw new Error(GartyLang.err_server_tramo + (i + 1));
                }
            } else if (data.status === 'completed' && (data.filenames || data.filename)) {
                tramosNombres.push((data.filenames && data.filenames[0]) || data.filename);
            } else {
                throw new Error(data.error || (GartyLang.err_server_tramo + (i + 1)));
            }
        }

        // Bloqueamos el WebSocket para que no pise el visor mientras FFmpeg ensambla el MP4 final
        window._wsRenderFinished = true;
        const wsStatusFinal = document.getElementById('wsNodeStatus');
        if (wsStatusFinal) wsStatusFinal.innerText = GartyLang.msg_assemble_text || 'Ensamblando vídeo final con FFmpeg...';

        if (progressBar) {
            progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-info';
            progressBar.style.width = '100%';
            progressBar.innerText = GartyLang.msg_assemble_bar;
        }
        if (progressText) progressText.innerHTML = `<i class="bi bi-gear-fill spin-icon"></i> ${GartyLang.msg_assemble_text}`;
        
        let fdConcat = new FormData();
        fdConcat.append('action', 'concatenar_videos');
        fdConcat.append('videos_array', JSON.stringify(tramosNombres));
        
        const fpsElegidos = document.getElementById('videoFpsSelector') ? document.getElementById('videoFpsSelector').value : 16;
        fdConcat.append('video_fps', fpsElegidos);
        
        if (audioDataOriginal) {
            let cleanAudio = (typeof audioDataOriginal === 'string' && audioDataOriginal.includes(',')) 
                             ? audioDataOriginal.split(',')[1] : audioDataOriginal;
            fdConcat.append('audio_data', cleanAudio);
        }
        
        let resConcat = await fetch('procesar.php', { method: 'POST', body: fdConcat });
        let dataConcat = await resConcat.json();
        
        if (dataConcat.status === 'completed') {
            const vidB64 = (dataConcat.images && dataConcat.images[0]) || '';
            const vidFile = dataConcat.final_filename || (dataConcat.filenames && dataConcat.filenames[0]) || dataConcat.filename || 'video.mp4';
            renderizarVideoFinalEnVisor(vidB64, vidFile);

            if (progressContainer) progressContainer.style.display = 'none';
            if (typeof stopProgressBar === 'function') stopProgressBar();
            if (typeof cargarGaleria === 'function') cargarGaleria(1, false);
        } else {
            throw new Error(dataConcat.error || GartyLang.err_concat_ffmpeg);
        }
        
    } catch (err) {
        window._wsRenderFinished = true;
        console.error(GartyLang.log_err_concat_engine, err);
        const livePrev = document.getElementById('livePreviewContainer');
        if (livePrev) livePrev.remove();
        if (progressText) progressText.innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> ${GartyLang.swal_err_title}: ${err.message}</span>`;
        if (progressBar) {
            progressBar.className = 'progress-bar progress-bar-striped bg-danger';
            progressBar.style.cssText = ''; 
        }
        if (typeof stopProgressBar === 'function') stopProgressBar();
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error en Vídeo', html: err.message });
        throw err; 
    }
}

function clearVideoUpload() {
    currentVideoUploadBase64 = null;
    document.getElementById('imageInput').value = "";
    document.getElementById('imgPreviewContainer').style.display = 'none';
    document.getElementById('imgPreviewContainer').innerHTML = "";
}

// 1. Marca/Desmarca vídeos de la galería
function toggleVideoFusion(nombreArchivo, estaMarcado) {
	if (!esUsuarioProVideo()) {
		document.querySelectorAll('.merge-checkbox').forEach(cb => cb.checked = false);
		SwalDark.fire({ icon: 'info', title: 'PRO', text: (typeof GartyLang !== 'undefined' && GartyLang.err_pro_video) ? GartyLang.err_pro_video : 'El Estudio de Vídeo y la Mesa de Mezclas son exclusivos para usuarios PRO.' });
		return;
	}
    let nombreLimpio = nombreArchivo.includes('/') ? nombreArchivo.split('/').pop() : nombreArchivo;
    
    if (estaMarcado) {
        listaVideosFusion.push(nombreLimpio);
    } else {
        listaVideosFusion = listaVideosFusion.filter(v => v !== nombreLimpio);
    }
    actualizarBarraFusion();
}

// 2. Sube un vídeo de tu disco duro directamente a la lista de fusión
async function subirExternoParaFusion(input) {
	if (!esUsuarioProVideo()) {
		if (input) input.value = "";
		SwalDark.fire({ icon: 'info', title: 'PRO', text: (typeof GartyLang !== 'undefined' && GartyLang.err_pro_video) ? GartyLang.err_pro_video : 'El Estudio de Vídeo y la Mesa de Mezclas son exclusivos para usuarios PRO.' });
		return;
	}
    if (!input.files || input.files.length === 0) return;
    
    let fd = new FormData();
    fd.append('action', 'subir_video_externo');
    fd.append('video_file', input.files[0]);
    
    document.getElementById('textoContadorFusion').innerHTML = `<i class="bi bi-arrow-repeat spin-icon"></i> ${GartyLang.msg_uploading}`;
    
    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fd });
        let data = await res.json();
        if (data.status === 'completed') {
            listaVideosFusion.push(data.filename);
            actualizarBarraFusion();
            SwalDark.fire({toast: true, position: 'top-end', icon: 'success', title: GartyLang.swal_vid_added, showConfirmButton: false, timer: 2500});
        } else {
            SwalDark.fire({icon: 'error', title: GartyLang.swal_err_upload_title, text: data.error});
        }
    } catch (e) {
        SwalDark.fire({icon: 'error', title: GartyLang.swal_err_upload_vid});
    }
    input.value = ""; 
}

// 3. Muestra u oculta la barra según si hay vídeos
function actualizarBarraFusion() {
    const barra = document.getElementById('barraFusionFlotante');
    const contador = document.getElementById('textoContadorFusion');
    
    if (listaVideosFusion.length > 0) {
        barra.style.display = 'flex';
        contador.innerText = listaVideosFusion.length + (listaVideosFusion.length === 1 ? ' ' + GartyLang.msg_vid_queue_sing : ' ' + GartyLang.msg_vid_queue_plur);
    } else {
        barra.style.display = 'none';
    }
}

// 4. El botón mágico que manda la orden a FFMPEG
async function ejecutarMesaDeMezclas() {
	if (!esUsuarioProVideo()) {
		SwalDark.fire({ icon: 'info', title: 'PRO', text: (typeof GartyLang !== 'undefined' && GartyLang.err_pro_video) ? GartyLang.err_pro_video : 'El Estudio de Vídeo y la Mesa de Mezclas son exclusivos para usuarios PRO.' });
		return;
	}
    if (listaVideosFusion.length < 2) {
        SwalDark.fire({icon: 'warning', title: GartyLang.swal_warn_vid_title, text: GartyLang.swal_warn_vid_req});
        return;
    }

    const btn = document.getElementById('btnEjecutarFusion');
    btn.innerHTML = `<i class="bi bi-gear-fill spin-icon"></i> ${GartyLang.btn_merging}`;
    btn.disabled = true;

    let fdConcat = new FormData();
    fdConcat.append('action', 'concatenar_videos');
    fdConcat.append('videos_array', JSON.stringify(listaVideosFusion));
    fdConcat.append('borrar_origenes', 'false'); // ¡EL SEGURO ANTI-BORRADO EN ACCIÓN!

    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fdConcat });
        let data = await res.json();
        
        if (data.status === 'completed') {
            listaVideosFusion = [];
            actualizarBarraFusion();
            
            document.querySelectorAll('.merge-checkbox').forEach(cb => cb.checked = false);
            
            const visorInfo = document.getElementById('imageResult');
            if (visorInfo) {
                const vidB64 = (data.images && data.images[0]) || '';
                const vidFile = data.final_filename || (data.filenames && data.filenames[0]) || data.filename || 'video.mp4';
                if (typeof construirTarjetaImagen === 'function') {
                    visorInfo.innerHTML = `<div class="row g-3">${construirTarjetaImagen(vidFile !== 'video.mp4' ? vidFile : vidB64, 0, false, false, vidFile)}</div>`;
                } else {
                    const srcVideo = data.final_filename ? (`galeria/${data.final_filename}?t=${Date.now()}`) : `data:video/mp4;base64,${vidB64}`;
                    visorInfo.innerHTML = `
                        <div class="card bg-dark border-secondary shadow-lg overflow-hidden mx-auto" style="max-width: 900px;">
                            <video src="${srcVideo}" class="w-100 d-block" controls autoplay loop playsinline style="max-height: 75vh; background:#000;"></video>
                        </div>`;
                }
            }
            if (typeof cargarGaleria === 'function') cargarGaleria(1, false);
            SwalDark.fire({icon: 'success', title: GartyLang.swal_merge_done_title, text: GartyLang.swal_merge_done_text});
        } else {
            SwalDark.fire({icon: 'error', title: GartyLang.swal_merge_fail_title, text: data.error});
        }
    } catch (err) {
        SwalDark.fire({icon: 'error', title: GartyLang.swal_comm_err_title, text: err.message});
    }

    btn.innerHTML = `<i class="bi bi-film"></i> ${GartyLang.btn_join_vid}`;
    btn.disabled = false;
}

window.recalcularImagenVideo = function() {
    if (window.rawUploadedDataUrl && document.getElementById('selector').value === '[VIDEO]') {
        if (typeof setBaseImageFromDataUrl === 'function') {
            setBaseImageFromDataUrl(window.rawUploadedDataUrl, window.rawUploadedFileName || '', true);
        }
    }
};

window.recalcularTiempoVideo = function() {
    const fps = parseInt(document.getElementById('videoFpsSelector').value) || 16;
    const framesTotales = parseInt(document.getElementById('videoFramesInput').value) || 33;
    const segundos = (framesTotales / fps).toFixed(1);
    const label = document.getElementById('videoTimeLabel');
    if (label) label.innerText = '(~' + segundos + 's)';
};