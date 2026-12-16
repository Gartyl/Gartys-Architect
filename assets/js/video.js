// ==============================================================================
// --- VIDEO.JS: MESA DE MEZCLAS, FUSIÓN Y AUTOREGRESIVO LTX/WAN ---
// ==============================================================================

let listaVideosFusion = [];
let currentVideoUploadBase64 = null;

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

// --- MOTOR AUTOREGRESIVO JS (EL DIRECTOR DE ORQUESTA DE FRAMES Y STORYBOARD) ---
window._abortVideoChain = false;

window.detenerColaVideo = function() {
    window._abortVideoChain = true;
    const btn = document.getElementById('btnAbortVideoChain');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<i class="bi bi-hourglass-split me-1"></i>${(window.StoryboardLang?.vid_sb_stopping_queue) || 'Deteniendo tras este tramo...'}`;
    }
};

async function lanzarVideoEncadenado(fdOriginal, totalFramesPeticion, maxFramesOverride = null, storyboardCfg = null) {
    const framesPorTramo = maxFramesOverride || (typeof window.obtenerLimiteFramesVideo === 'function' ? window.obtenerLimiteFramesVideo() : 121);
    const esStoryboard = Boolean(storyboardCfg && Array.isArray(storyboardCfg.escenas) && storyboardCfg.escenas.length > 0);
    const escenasSB = esStoryboard ? storyboardCfg.escenas.map(e => ({ ...e })) : null;
    const unirAlFinal = esStoryboard ? (storyboardCfg.unirFinal !== false) : true;
    const totalTramos = esStoryboard ? escenasSB.length : Math.ceil(totalFramesPeticion / framesPorTramo);
    let tramosNombres = [];
    window._abortVideoChain = false;

    let audioDataOriginal = fdOriginal.get('audio_data');
    fdOriginal.delete('audio_data');

    // FIX HISTORIAL: Borramos el ID anterior para forzar una fila nueva en la BD
    fdOriginal.delete('historial_id');
    if (typeof currentPromptId !== 'undefined') currentPromptId = 0;

    const progressContainer = document.getElementById('progressContainer');
    const progressBar = document.getElementById('progressBar');
    const progressText = document.getElementById('progressText');
    const visorInfo = document.getElementById('imageResult');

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

    const pollTicket = async (promptId, dbId, numTramo, labelTramo) => {
        return new Promise((resolve, reject) => {
            let attempts = 0;
            let isPolling = false;
            const interval = setInterval(async () => {
                if (isPolling) return;
                isPolling = true;
                attempts++;

                const wsStatus = document.getElementById('wsNodeStatus');
                if (wsStatus && totalTramos > 1) {
                    wsStatus.innerText = labelTramo || `${GartyLang.msg_proc_tramo1 || 'Procesando tramo'} ${numTramo} ${GartyLang.msg_proc_tramo2 || 'de'} ${totalTramos}...`;
                }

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

        // Si el Storyboard pide traducir escenas, lo hacemos TODO antes de arrancar ComfyUI (libera VRAM de Ollama)
        if (esStoryboard && storyboardCfg.traducirEscenas) {
            for (let t = 0; t < escenasSB.length; t++) {
                if (progressText) {
                    const txtTrad = ((window.StoryboardLang?.vid_sb_translating_scene) || 'Traduciendo escena {cur} de {tot}...')
						.replace('{cur}', t + 1)
						.replace('{tot}', escenasSB.length);
					progressText.innerHTML = `<i class="bi bi-translate text-info me-1"></i> ${txtTrad}`;
                }
                try {
                    const fdTrad = new FormData();
                    fdTrad.append('action', 'traducir_rapido');
                    fdTrad.append('texto', escenasSB[t].prompt);
                    const resT = await fetch('procesar.php', { method: 'POST', body: fdTrad });
                    const dataT = await resT.json();
                    if (dataT && dataT.traduccion && dataT.traduccion.trim()) {
                        escenasSB[t].prompt = dataT.traduccion.trim();
                    }
                } catch (eT) {
                    console.warn('Fallo traduciendo escena ' + (t + 1), eT);
                }
            }
        }

        const baseSeedRaw = parseInt(fdOriginal.get('seed'));
        const hasFixedSeed = !isNaN(baseSeedRaw) && baseSeedRaw > 0;

        for (let i = 0; i < totalTramos; i++) {
            if (window._abortVideoChain) break;

            window._wsRenderFinished = false;
            let fdTramo = new FormData();
            for (let pair of fdOriginal.entries()) {
                fdTramo.append(pair[0], pair[1]);
            }

            let framesEsteTramo = framesPorTramo;
            let labelProgreso = `${GartyLang.msg_proc_tramo1 || 'Procesando tramo'} ${i + 1} ${GartyLang.msg_proc_tramo2 || 'de'} ${totalTramos}...`;

            if (esStoryboard) {
                const esc = escenasSB[i];
                framesEsteTramo = Math.max(17, Math.min(framesPorTramo, parseInt(esc.frames) || framesPorTramo));
                fdTramo.set('prompt', esc.prompt);
                fdTramo.set('descripcion_original', `[Storyboard ${i + 1}/${totalTramos}: ${esc.titulo}] ${esc.prompt}`);
                if (hasFixedSeed) {
                    fdTramo.set('seed', baseSeedRaw + i);
                }
                labelProgreso = `Storyboard ${i + 1}/${totalTramos}: ${esc.titulo}`;
            }

            fdTramo.set('video_frames', framesEsteTramo);
            fdTramo.set('is_tramo', 'true');
            fdTramo.set('async_mode', 'true');
			
			if (totalTramos > 1) {
                fdTramo.delete('end_image');
            }

            if (i === 0) {
                if (!fdTramo.get('init_image') && typeof currentImageBase64 !== 'undefined' && currentImageBase64) {
                    let cleanImg = currentImageBase64.includes(',') ? currentImageBase64.split(',')[1] : currentImageBase64;
                    fdTramo.set('init_image', cleanImg);
                }
            } else {
                // En los tramos de continuación (2, 3...) encadenamos el clip anterior en modo 'continue'
                fdTramo.delete('init_image');
                fdTramo.delete('has_tray_images');
                for (let t = 1; t <= 9; t++) fdTramo.delete('tray_image_' + t);
                fdTramo.set('video_mode', 'continue');
                fdTramo.set('previous_video', tramosNombres[i - 1]);
            }

            const txtStop = (window.StoryboardLang?.vid_sb_btn_stop_queue) || 'Detener cola';
            const btnStopHtml = totalTramos > 1
                ? ` <button type="button" id="btnAbortVideoChain" class="btn btn-xs btn-outline-danger py-0 px-2 ms-2" style="font-size:0.75rem;" onclick="detenerColaVideo()"><i class="bi bi-stop-circle me-1"></i>${txtStop}</button>`
                : '';
            if (progressText) {
                progressText.innerHTML = `<i class="bi bi-gear-wide-connected spin-icon"></i> ${labelProgreso}${btnStopHtml}`;
            }
            let porcentaje = Math.round((i / totalTramos) * 100);
            if (progressBar) {
                progressBar.style.width = porcentaje + '%';
                progressBar.innerText = porcentaje + '%';
            }

            let res = await fetch('procesar.php', { method: 'POST', body: fdTramo });
            let data = await res.json();

            if (data.status === 'ticket_issued' && data.prompt_id) {
                let finalData = await pollTicket(data.prompt_id, data.historial_id || 0, i + 1, labelProgreso);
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

        if (tramosNombres.length === 0) {
            if (progressContainer) progressContainer.style.display = 'none';
            if (typeof stopProgressBar === 'function') stopProgressBar();
            return;
        }

        // Si el usuario desactivó la unión o solo se generó 1 tramo, mostramos el último clip directo
        if (!unirAlFinal || tramosNombres.length === 1) {
            const ultimo = tramosNombres[tramosNombres.length - 1];
            renderizarVideoFinalEnVisor('', ultimo);
            if (progressContainer) progressContainer.style.display = 'none';
            if (typeof stopProgressBar === 'function') stopProgressBar();
            if (typeof cargarGaleria === 'function') cargarGaleria(1, false);
            return;
        }

        // Ensamblado final con FFmpeg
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
    window.currentVideoBase64 = null;
    const inp = document.getElementById('imageInput');
    if (inp) inp.value = "";
    const vidBadge = document.getElementById('videoBadge');
    if (vidBadge) vidBadge.remove();
    const vidFrame = document.getElementById('videoFramePreview');
    if (vidFrame) vidFrame.remove();
    const container = document.getElementById('imgPreviewContainer');
    if (container && container.querySelectorAll('.badge').length === 0) {
        const visor = document.getElementById('visorEdicionContainer');
        if (!visor || visor.style.display === 'none') {
            container.style.display = 'none';
        }
    }
}

// 1. Marca/Desmarca vídeos de la galería
function toggleVideoFusion(nombreArchivo, estaMarcado) {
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
        if (typeof window.sincronizarBotonFusion === 'function') window.sincronizarBotonFusion();
    } else {
        barra.style.display = 'none';
    }
}

// 4. El botón mágico que manda la orden a FFMPEG
async function ejecutarMesaDeMezclas() {
    const postActivo = (typeof window.hayPostProcesoFusionActivo === 'function') && window.hayPostProcesoFusionActivo();
    if (listaVideosFusion.length === 0) {
        SwalDark.fire({icon: 'warning', title: GartyLang.swal_warn_vid_title, text: GartyLang.swal_warn_vid_req});
        return;
    }
    if (listaVideosFusion.length === 1 && !postActivo) {
        document.getElementById('panelMergePost')?.classList.remove('d-none');
        SwalDark.fire({
            icon: 'info',
            title: GartyLang.swal_warn_vid_title,
            text: (window.MergePostLang && window.MergePostLang.warn_single_no_post) ? window.MergePostLang.warn_single_no_post : GartyLang.swal_warn_vid_req
        });
        return;
    }

    const btn = document.getElementById('btnEjecutarFusion');
    btn.innerHTML = `<i class="bi bi-gear-fill spin-icon"></i> ${GartyLang.btn_merging}`;
    btn.disabled = true;

    let fdConcat = new FormData();
    fdConcat.append('action', 'concatenar_videos');
    fdConcat.append('videos_array', JSON.stringify(listaVideosFusion));
    fdConcat.append('borrar_origenes', 'false'); // ¡EL SEGURO ANTI-BORRADO EN ACCIÓN!
	
	// Post-procesado rápido FFmpeg (FPS, velocidad y mezcla de audio)
    fdConcat.append('merge_post_ui', '1');
    const mFpsEl  = document.getElementById('mergeFpsMode');
    const mBldEl  = document.getElementById('mergeFpsBlend');
    const mSpdEl  = document.getElementById('mergeSpeed');
    const mOrigEl = document.getElementById('mergeOrigVol');
    const mExtEl  = document.getElementById('mergeExtraVol');
    const mAudInp = document.getElementById('mergeExtraAudioInput');

    if (mFpsEl)  fdConcat.append('merge_fps_mode', mFpsEl.value);
    if (mBldEl)  fdConcat.append('merge_fps_blend', mBldEl.checked ? '1' : '0');
    if (mSpdEl)  fdConcat.append('merge_speed', mSpdEl.value);
    if (mOrigEl) fdConcat.append('merge_orig_vol', (parseFloat(mOrigEl.value) / 100).toFixed(2));
    if (mExtEl)  fdConcat.append('merge_extra_vol', (parseFloat(mExtEl.value) / 100).toFixed(2));
    if (mAudInp && mAudInp.files && mAudInp.files[0]) {
        fdConcat.append('extra_audio', mAudInp.files[0]);
    }

    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fdConcat });
        let data = await res.json();
        
        if (data.status === 'completed') {
            listaVideosFusion = [];
            actualizarBarraFusion();
			
			if (typeof window.resetearPostProcesoFusion === 'function') window.resetearPostProcesoFusion();
            document.getElementById('panelMergePost')?.classList.add('d-none');
            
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

    btn.disabled = false;
    if (typeof window.sincronizarBotonFusion === 'function') {
        window.sincronizarBotonFusion();
    } else {
        btn.innerHTML = `<i class="bi bi-film"></i> ${GartyLang.btn_join_vid}`;
    }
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