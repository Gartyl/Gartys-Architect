// ==============================================================================
// --- MOTOR.JS: NÚCLEO DE GENERACIÓN, RUTEO, CHAT Y LÓGICA PRINCIPAL ---
// ==============================================================================

const isAvanzado = APP_ENV.isAvanzado; 
const isAdmin = APP_ENV.isAdmin;

let lastGeneratedPrompt = { pos: "", neg: "" }; 
let currentPromptId = 0;
let currentSessionFingerprint = ""; // NUEVO: Huella de sesión inteligente
let currentDocumentText = "";
let currentImageBase64 = null;
window.currentVideoBase64 = null;
window.currentEndFrameBase64 = null;
window.currentEndFrameName = '';
let currentAudioBase64 = null;
let currentFaceBase64 = null;
let currentIpAdapterBase64 = null;
let currentCnBase64 = null;
window.rawUploadedDataUrl = null;
let maskCanvas = null;
let maskCtx = null;
let isDrawing = false;
let hasMaskStrokes = false;
window.isErasing = false; 

// ==============================================================================
// --- NUEVO: WEBSOCKET PARA PREVISUALIZACIÓN EN VIVO (LIVE PREVIEWS) ---
// ==============================================================================
window.comfyClientId = 'garty-' + Math.random().toString(36).substring(2, 15);
window.comfySocket = null;
window.lastPreviewUrl = null;

window.iniciarWebSocketComfy = function() {
    const wsHost = window.location.hostname; 
    const wsUrl = `ws://${wsHost}:8188/ws?clientId=${window.comfyClientId}`;
    
    try {
        window.comfySocket = new WebSocket(wsUrl);
        
        window.comfySocket.onopen = () => {
            console.log(typeof GartyLang !== 'undefined' && GartyLang.log_ws_connected ? GartyLang.log_ws_connected : "🟢 Conectado al WebSocket de ComfyUI para Previews en Vivo.");
        };
        
        window.comfySocket.onmessage = (event) => {
            // 1. IMÁGENES EN VIVO (Solo si hay un radar activo esperando respuesta)
            if (event.data instanceof Blob) {
				if (window.EstudioMVP && typeof window.EstudioMVP.estaRenderizando === 'function' && window.EstudioMVP.estaRenderizando()) {
                    window.EstudioMVP.onWsPreviewBlob(event.data);
                }
                if (!window.activeRadars || Object.keys(window.activeRadars).length === 0) return;
                let previewContainer = document.getElementById('livePreviewContainer');
                let previewImg = document.getElementById('livePreviewImg');
                
                // MAGIA DE RESURRECCIÓN
                if (!previewContainer) {
                    const resDiv = document.getElementById('imageResult');
                    if (resDiv) {
                        let rowContainer = resDiv.querySelector('.row.g-3');
                        if (rowContainer) {
                            const isVid = window.isCurrentTaskVideo;
                            const txtRevelando = isVid ? (typeof GartyLang !== 'undefined' && GartyLang.gpu_animating_video ? GartyLang.gpu_animating_video : 'Generando vídeo...') : (typeof GartyLang !== 'undefined' && GartyLang.gpu_revealing_img ? GartyLang.gpu_revealing_img : 'Revelando imagen...');
                            const iconClass = isVid ? "spinner-border spinner-border-sm" : "spinner-grow spinner-grow-sm";
                            
                            const htmlPreview = `
                                <div id="livePreviewContainer" class="col-12 col-md-6" style="display:block;">
                                    <div class="img-container shadow border border-warning rounded p-1" style="position: relative; background: #010409; min-height: 256px; display: flex; justify-content: center; align-items: center; overflow: hidden;">
                                        <img id="livePreviewImg" src="" class="result-image w-100 rounded" style="opacity: 0.2; filter: blur(8px); transition: all 0.3s ease; object-fit: contain;">
                                        <div style="position: absolute; bottom: 15px; left: 15px; z-index: 50;">
                                            <span class="badge bg-warning text-dark shadow-sm px-3 py-2"><span class="${iconClass} me-2"></span>${txtRevelando}<span id="wsProgressPercent" class="ms-1 fw-bold"></span></span>
                                        </div>
                                    </div>
                                </div>`;
                            
                            rowContainer.insertAdjacentHTML('beforeend', htmlPreview);
                            previewContainer = document.getElementById('livePreviewContainer');
                            previewImg = document.getElementById('livePreviewImg');
                        }
                    }
                }
                
                if (previewImg && previewContainer) {
                    if (window.lastPreviewUrl) URL.revokeObjectURL(window.lastPreviewUrl);
                    
                    const imageBlob = event.data.slice(8);
                    window.lastPreviewUrl = URL.createObjectURL(imageBlob);
                    
                    previewImg.src = window.lastPreviewUrl;
                    previewContainer.style.display = 'block';
                    previewImg.style.filter = 'blur(0px)';
                    previewImg.style.opacity = '1';
                }
            } 
            // 2. SINCRONIZACIÓN DE PROGRESO GLOBAL
            else if (typeof event.data === "string") {
                try {
                    const msg = JSON.parse(event.data);
                    if (msg.type === 'progress') {
                        const val = msg.data.value;
                        const max = msg.data.max;
                        const percent = Math.round((val / max) * 100);
						if (window.EstudioMVP && typeof window.EstudioMVP.estaRenderizando === 'function' && window.EstudioMVP.estaRenderizando()) {
                            window.EstudioMVP.onWsProgress(val, max, percent);
                        }
                        
                        // A) Actualizamos el porcentaje amarillo
                        const percentEl = document.getElementById('wsProgressPercent');
                        if (percentEl) percentEl.innerText = ` (${percent}%)`;
                        
                        // B) Tomamos el control de la barra morada (¡CORREGIDO EL CLERINTERVAL!)
                        const pBar = document.getElementById('progressBar'); 
                        const pText = document.getElementById('progressPercent');
                        if (pBar && pText) {
                            if (typeof progressInterval !== 'undefined' && progressInterval !== null) {
                                clearInterval(progressInterval); 
                                progressInterval = null; 
                            }
                            pBar.style.width = percent + '%'; 
                            pText.innerText = percent + '%';
                        }
                        
                    } else if (msg.type === 'execution_error') {
                        if (window.EstudioMVP && typeof window.EstudioMVP.limpiarLivePreview === 'function') {
                            window.EstudioMVP.limpiarLivePreview();
                        }
                        const pContainer = document.getElementById('livePreviewContainer');
                        if (pContainer) pContainer.remove();
                        
                        // Si hay un error de ejecución en la IA, lanzamos la recolección 
                        // para que PHP lo capture y lo muestre en pantalla bonita
                        if (msg.data && msg.data.prompt_id && window.activeRadars && window.activeRadars[msg.data.prompt_id]) {
                            window.recolectarImagenGpu(msg.data.prompt_id);
                        }
                    } else if (msg.type === 'executing' && msg.data.node === null) {
                        // 🌟 ¡EL CHIVATAZO PUSH DEL WEBSOCKET! ComfyUI ha terminado
                        if (msg.data && msg.data.prompt_id && window.activeRadars && window.activeRadars[msg.data.prompt_id]) {
                            window.recolectarImagenGpu(msg.data.prompt_id);
                        }
                    }
                } catch(e) {}
            }
        };
        
        window.comfySocket.onclose = () => {
            console.warn(typeof GartyLang !== 'undefined' && GartyLang.log_ws_disconnected ? GartyLang.log_ws_disconnected : "🔴 WebSocket ComfyUI desconectado. Reconectando en 5s...");
            setTimeout(window.iniciarWebSocketComfy, 5000);
        };
    } catch (e) {
        console.warn(typeof GartyLang !== 'undefined' && GartyLang.log_ws_error ? GartyLang.log_ws_error : "⚠️ No se pudo iniciar el WebSocket de previsualización.");
    }
};

document.addEventListener('DOMContentLoaded', () => {
    window.iniciarWebSocketComfy();
});
// ==============================================================================

// ==============================================================================
// --- NUEVO: LÓGICA DE LA BANDEJA MULTIENTRADA (OmniGen, etc.) ---
// ==============================================================================
window.bandejaArchivos = [];

window.obtenerLimiteBandeja = function() {
    const modelSel = document.getElementById('modelSelector');
    const selOpt = (modelSel && modelSel.selectedIndex >= 0) ? modelSel.options[modelSel.selectedIndex] : null;
    const modText = selOpt
        ? (selOpt.value + ' ' + selOpt.text + ' ' + (selOpt.dataset?.archivo || '')).toLowerCase()
        : '';

    const esFlux3 = /flux[\s._-]*3/.test(modText);

    if (modText.includes('krea2') || modText.includes('krea-2') || modText.includes('krea 2')) {
        return {
            max: 2,
            msg: (typeof GartyLang !== 'undefined' && GartyLang.err_krea2_max_images)
                ? GartyLang.err_krea2_max_images
                : 'Krea-2 solo admite un máximo de 2 imágenes simultáneas en la bandeja.'
        };
    }
    if (!esFlux3 && (modText.includes('flux2') || modText.includes('flux 2') || modText.includes('klein') || modText.includes('kontext'))) {
        return {
            max: 3,
            msg: (typeof GartyLang !== 'undefined' && GartyLang.err_flux2_max_images)
                ? GartyLang.err_flux2_max_images
                : 'Flux 2 Klein solo admite un máximo de 3 imágenes simultáneas en la bandeja.'
        };
    }

    return {
        max: 9,
        msg: (typeof GartyLang !== 'undefined' && GartyLang.swal_limit_tray_text)
            ? GartyLang.swal_limit_tray_text
            : 'Puedes subir un máximo de 9 imágenes de referencia a la bandeja.'
    };
};

window.agregarImagenABandeja = function(base64Data) {
    const limite = window.obtenerLimiteBandeja();
    if (window.bandejaArchivos.length >= limite.max) {
        SwalDark.fire({
            icon: 'info',
            title: typeof GartyLang !== 'undefined' && GartyLang.swal_limit_tray_title ? GartyLang.swal_limit_tray_title : 'Límite alcanzado',
            text: limite.msg
        });
        return;
    }
    window.bandejaArchivos.push(base64Data);
    window.renderizarBandeja();
};

window.eliminarImagenDeBandeja = function(index) {
    window.bandejaArchivos.splice(index, 1);
    window.renderizarBandeja();
};

// --- RASTREADOR DE CURSOR (Memoria de posición) ---
window.gartyCursor = { id: 'descripcion', range: null };

document.addEventListener('selectionchange', () => {
    const active = document.activeElement;
    if (active && (active.id === 'descripcion' || active.id === 'posContent' || active.id === 'negContent')) {
        window.gartyCursor.id = active.id;
        if (active.tagName !== 'TEXTAREA') {
            const sel = window.getSelection();
            if (sel.rangeCount > 0) window.gartyCursor.range = sel.getRangeAt(0).cloneRange();
        }
    }
});

// --- INYECTOR UNIVERSAL INTELIGENTE ---
window.insertarTagEnPrompt = function(tag) {
    const isDirectMode = document.getElementById('modoDirectoToggle')?.checked;
    let objId = window.gartyCursor.id;

    // Autocorrección si el usuario cambió de modo sin hacer clic en ninguna caja aún
    if (!isDirectMode && objId !== 'descripcion') objId = 'descripcion';
    if (isDirectMode && objId === 'descripcion') objId = 'posContent';

    const caja = document.getElementById(objId);
    if (!caja) return;

    // Cierra los modales si están abiertos (Para que no molesten tras clicar)
    const modales = document.querySelectorAll('.modal.show');
    modales.forEach(m => {
        const inst = typeof bootstrap !== 'undefined' ? bootstrap.Modal.getInstance(m) : null;
        if (inst) inst.hide();
    });

    if (caja.tagName === 'TEXTAREA') {
        const start = caja.selectionStart;
        const before = caja.value.substring(0, start);
        const after = caja.value.substring(caja.selectionEnd);
        const spB = (before === '' || before.endsWith(' ') || before.endsWith('\n')) ? '' : ' ';
        const spA = (after === '' || after.startsWith(' ') || after.startsWith('\n')) ? '' : ' ';
        
        caja.value = before + spB + tag + spA + after;
        caja.focus();
        caja.selectionStart = caja.selectionEnd = start + spB.length + tag.length;
    } else {
        // Cajas del Modo Directo (contentEditable)
        caja.focus();
        let sel = window.getSelection();
        if (window.gartyCursor.range) {
            sel.removeAllRanges();
            sel.addRange(window.gartyCursor.range);
        }
        
        let range = sel.rangeCount > 0 ? sel.getRangeAt(0) : document.createRange();
        if (sel.rangeCount === 0) {
            range.selectNodeContents(caja);
            range.collapse(false);
        }
        
        const nodo = document.createTextNode(" " + tag + " ");
        range.insertNode(nodo);
        range.setStartAfter(nodo);
        range.setEndAfter(nodo);
        sel.removeAllRanges();
        sel.addRange(range);
        window.gartyCursor.range = range.cloneRange(); // Guardar el nuevo punto
    }
};

window.renderizarBandeja = function() {
    const bandeja = document.getElementById('bandejaImagenes');
    if (!bandeja) return;

    if (window.bandejaArchivos.length === 0) {
        bandeja.style.setProperty('display', 'none', 'important');
        bandeja.innerHTML = '';
        return;
    }

    bandeja.style.setProperty('display', 'flex', 'important');
    let html = '';
    const titleRemove = typeof GartyLang !== 'undefined' && GartyLang.btn_tray_remove ? GartyLang.btn_tray_remove : 'Quitar imagen';
    const titleInsert = typeof GartyLang !== 'undefined' && GartyLang.btn_tray_insert ? GartyLang.btn_tray_insert : 'Clic para insertar en el prompt';

    window.bandejaArchivos.forEach((base64, index) => {
        const promptTag = `<|image_${index + 1}|>`;
        const safeTag = promptTag.replace(/</g, '&lt;').replace(/>/g, '&gt;');
        html += `
        <div class="tray-item position-relative shadow-sm" style="width: 70px; height: 70px; border-radius: 6px;">
            <img src="${base64}" class="rounded border border-info w-100 h-100" style="object-fit: cover;">
            <button type="button" class="btn btn-danger position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center border border-dark" style="width: 22px; height: 22px; font-size: 12px; z-index: 10;" onclick="eliminarImagenDeBandeja(${index})" title="${titleRemove}">
                <i class="bi bi-x-lg"></i>
            </button>
            <span class="badge bg-dark border border-secondary text-info position-absolute bottom-0 start-50 translate-middle-x mb-1 shadow-sm" style="font-size: 0.60rem; white-space: nowrap; opacity: 0.95; cursor: pointer; z-index: 10;" onclick="insertarTagEnPrompt('${promptTag}')" title="${titleInsert}">
                ${safeTag}
            </span>
        </div>`;
    });
    bandeja.innerHTML = html;
};
// ==============================================================================

// --- GESTIÓN DE PINCEL Y CANVAS ---
window.setBrushMode = function(mode) {
    window.isErasing = (mode === 'erase');
    document.getElementById('btnBrush').className = window.isErasing ? 'btn btn-sm btn-outline-danger' : 'btn btn-sm btn-danger';
    document.getElementById('btnEraser').className = window.isErasing ? 'btn btn-sm btn-light' : 'btn btn-sm btn-outline-light';
    window.updateCursor();
};

window.updateCursor = function() {
    if (!maskCanvas) return;
    const editToggle = document.getElementById('editToolsToggle');
    if (editToggle && !editToggle.checked) {
        maskCanvas.style.cursor = 'default';
        maskCanvas.style.pointerEvents = 'none'; 
        return;
    } else { maskCanvas.style.pointerEvents = 'auto'; }
    
    const size = parseInt(document.getElementById('brushSize').value);
    const rect = maskCanvas.getBoundingClientRect();
    const scaleX = rect.width / maskCanvas.width;
    const displaySize = Math.max(6, Math.round(size * scaleX)); 
    
    const color = window.isErasing ? 'rgba(255,255,255,0.7)' : 'rgba(255,0,0,0.5)';
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${displaySize}" height="${displaySize}" viewBox="0 0 ${displaySize} ${displaySize}"><circle cx="${displaySize/2}" cy="${displaySize/2}" r="${(displaySize/2) - 1}" fill="${color}" stroke="white" stroke-width="1"/><circle cx="${displaySize/2}" cy="${displaySize/2}" r="${(displaySize/2) - 2}" fill="none" stroke="black" stroke-width="1"/></svg>`;
    const encoded = encodeURIComponent(svg);
    maskCanvas.style.cursor = `url('data:image/svg+xml;charset=utf-8,${encoded}') ${Math.round(displaySize/2)} ${Math.round(displaySize/2)}, crosshair`;
};
window.addEventListener('resize', () => { if(maskCanvas) window.updateCursor(); });

window.maskHistory = [];
window.maskStep = -1;

window.saveMaskState = function() {
    if (!maskCanvas) return;
    window.maskStep++;
    if (window.maskStep < window.maskHistory.length) window.maskHistory.length = window.maskStep;
    window.maskHistory.push(maskCanvas.toDataURL());
};

window.undoMask = function() {
    if (window.maskStep > 0) {
        window.maskStep--;
        if (window.maskStep === 0) {
            window.clearMask(false);
            return;
        }
        let canvasPic = new Image();
        canvasPic.onload = function() { maskCtx.clearRect(0, 0, maskCanvas.width, maskCanvas.height); maskCtx.drawImage(canvasPic, 0, 0); };
        canvasPic.src = window.maskHistory[window.maskStep];
    } else if (window.maskStep === 0) {
        window.clearMask(false);
    }
};

window.clearMask = function(saveState = true) {
    if (maskCtx && maskCanvas) {
        maskCtx.clearRect(0, 0, maskCanvas.width, maskCanvas.height);
        hasMaskStrokes = false;
        if (saveState) window.saveMaskState();
    }
};

function extractMaskBase64() {
    if (!hasMaskStrokes || !maskCanvas) return null;
    const exportCanvas = document.createElement('canvas');
    exportCanvas.width = maskCanvas.width; exportCanvas.height = maskCanvas.height;
    const eCtx = exportCanvas.getContext('2d');
    eCtx.fillStyle = "black"; eCtx.fillRect(0, 0, exportCanvas.width, exportCanvas.height);
    eCtx.drawImage(maskCanvas, 0, 0); 
    return exportCanvas.toDataURL('image/png').split(',')[1];
}

// --- NUEVO: FUNCIÓN PARA LIMPIAR SUBIDAS DE CHAT/LLM/VISIÓN ---
window.clearUploadData = function(keepTray = false) {
	window.chatImagesList = [];
    window.chatDocsList = [];
    document.querySelectorAll('.chat-multi-badge').forEach(b => b.remove());
    currentImageBase64 = null;
    window.currentVideoBase64 = null;
	window.currentEndFrameBase64 = null;
	window.currentEndFrameName = '';
    window.currentVideoMode = 'continue';
    currentDocumentText = "";
    window.rawUploadedDataUrl = null;
	
	// 👇 NUEVO: Reiniciamos la memoria de visualización del chat
    window.imgYaEnviada = false;
    window.docYaEnviado = false;
    // 👆 --------------------------------------------------------
    
    // Vaciamos la bandeja SOLO si no nos piden conservarla
    if (!keepTray) {
        window.bandejaArchivos = [];
        window.renderizarBandeja();
    }
    
    const mainInput = document.getElementById('imageInput');
    if (mainInput) mainInput.value = "";
    
    // Limpiamos TODAS las insignias principales
    const imgBadge = document.getElementById('chatImgBadge'); if (imgBadge) imgBadge.remove();
    const docBadge = document.getElementById('chatDocBadge'); if (docBadge) docBadge.remove();
    const vidBadge = document.getElementById('videoBadge'); if (vidBadge) vidBadge.remove();
    const vidControls = document.getElementById('videoModeControls'); if (vidControls) vidControls.remove();
    const mainImgBadge = document.getElementById('mainImgBadge'); if (mainImgBadge) mainImgBadge.remove();
	const endFrameBox = document.getElementById('endFrameSlot'); if (endFrameBox) endFrameBox.remove();
    const audBadge = document.getElementById('audioBadge'); if (audBadge) audBadge.remove();
    const vidFrame = document.getElementById('videoFramePreview'); if (vidFrame) vidFrame.remove(); // LIMPIEZA DEL FRAME
    
    const visor = document.getElementById('visorEdicionContainer');
    if (visor) visor.style.display = 'none';
    
    const imgPreview = document.getElementById('imgPreview');
    if (imgPreview) imgPreview.src = "";
    
    const previewContainer = document.getElementById('imgPreviewContainer');
    if (previewContainer) {
        // Solo escondemos el contenedor padre si ya no queda ningún badge
        if (previewContainer.querySelectorAll('.badge').length === 0 && !document.getElementById('videoFramePreview')) {
            previewContainer.style.display = 'none';
        }
    }
	
	if (typeof window.clearMask === 'function') window.clearMask(false);
    if (typeof window.resetOutpaintInputs === 'function') window.resetOutpaintInputs();
    const lamaToggle = document.getElementById('toggleLamaMode');
    if (lamaToggle && lamaToggle.checked) {
        lamaToggle.checked = false;
        if (typeof toggleLamaUI === 'function') toggleLamaUI(false);
    }
};

window.chatImagesList = []; // [{ name, data }]
window.chatDocsList = [];   // [{ name, text }]

window.quitarAdjuntoChat = function(tipo, index) {
    if (tipo === 'img') window.chatImagesList.splice(index, 1);
    else window.chatDocsList.splice(index, 1);
    // Sincronizamos retrocompatibilidad
    currentImageBase64 = window.chatImagesList.length > 0 ? window.chatImagesList[0].data : null;
    currentDocumentText = window.chatDocsList.map(d => `[${d.name}]:\n${d.text}`).join("\n\n---\n\n");
    window.renderizarAdjuntosChat();
};

window.renderizarAdjuntosChat = function() {
    const imgPreviewContainer = document.getElementById('imgPreviewContainer');
    if (!imgPreviewContainer) return;
    document.querySelectorAll('.chat-multi-badge').forEach(b => b.remove());
    const oldImg = document.getElementById('chatImgBadge'); if (oldImg) oldImg.remove();
    const oldDoc = document.getElementById('chatDocBadge'); if (oldDoc) oldDoc.remove();

    const txtQuitar = (typeof GartyLang !== 'undefined' && GartyLang.btn_quitar) ? GartyLang.btn_quitar : 'Quitar';
    const txtDocAdjunto = (typeof GartyLang !== 'undefined' && GartyLang.lbl_attached_doc) ? GartyLang.lbl_attached_doc : 'Documento adjunto';
    let html = '';

    window.chatImagesList.forEach((item, idx) => {
        html += `
        <div class="badge bg-info text-dark p-2 mt-1 mb-1 fs-6 w-100 text-start shadow-sm d-flex align-items-center chat-multi-badge">
            <img src="${item.data}" style="width: 36px; height: 36px; object-fit: cover; border-radius: 4px; margin-right: 12px; border: 1px solid rgba(0,0,0,0.2);">
            <span class="text-truncate"><i class="bi bi-image me-1"></i> ${item.name}</span>
            <i class="bi bi-x-circle ms-auto fs-5 text-dark" style="cursor:pointer;" onclick="quitarAdjuntoChat('img', ${idx})" title="${txtQuitar}"></i>
        </div>`;
    });

    window.chatDocsList.forEach((doc, idx) => {
        html += `
        <div class="badge bg-secondary p-2 mt-1 mb-1 fs-6 w-100 text-start shadow-sm d-flex align-items-center chat-multi-badge">
            <i class="bi bi-file-earmark-text fs-5 me-2"></i>
            <span class="text-truncate">${txtDocAdjunto}: ${doc.name}</span>
            <i class="bi bi-x-circle ms-auto fs-5 text-light" style="cursor:pointer;" onclick="quitarAdjuntoChat('doc', ${idx})" title="${txtQuitar}"></i>
        </div>`;
    });

    if (html !== '') {
        imgPreviewContainer.insertAdjacentHTML('afterbegin', html);
        imgPreviewContainer.style.display = 'block';
    } else if (imgPreviewContainer.querySelectorAll('.badge').length === 0) {
        imgPreviewContainer.style.display = 'none';
    }
};

function setBaseImageFromDataUrl(dataUrl, fileName = '', isRecalc = false) {
    // =========================================================================
    // --- ESCUDO INTERCEPTOR CONTROLADO POR INTERRUPTOR ---
    // =========================================================================
    const multiInputToggle = document.getElementById('multiInputToggle');
    const isMultiInputActive = multiInputToggle && multiInputToggle.checked;

    if (isMultiInputActive && !isRecalc) {
        if (typeof window.agregarImagenABandeja === 'function') {
            window.agregarImagenABandeja(dataUrl);
            
            // Si venía del input tradicional, lo limpiamos para no atascarlo
            const mainInput = document.getElementById('imageInput');
            if (mainInput) mainInput.value = "";
        }
        return; // 🛑 CORTAMOS AQUÍ: La imagen va a la bandeja, no al visor gigante
    }
    // =========================================================================

    window.rawUploadedDataUrl = dataUrl;
    if (!isRecalc) {
        window.rawUploadedFileName = fileName || '';
    } else if (!fileName && window.rawUploadedFileName) {
        fileName = window.rawUploadedFileName;
    }

    const img = new Image();
    img.onload = () => {
        const sel = document.getElementById('selector').value; 
        let width = img.width; let height = img.height; 
        // Reducimos el tamaño a 768px solo para Visión, acelerando a Ollama y evitando cuelgues
        const MAX_DIM = (sel === '[CHAT]') ? 768 : 1280; 
        const canvas = document.createElement('canvas'); const ctx = canvas.getContext('2d');
        
        if (sel === '[VIDEO]') {
            const optimizeToggle = document.getElementById('videoOptimizeToggle');
            const isOptimized = optimizeToggle ? optimizeToggle.checked : false; 
            if (isOptimized) {
                const wInput = parseInt(document.getElementById('vidWidth')?.value);
                const hInput = parseInt(document.getElementById('vidHeight')?.value);
                const targetRes = document.getElementById('video_aspect_ratio')?.value || '832x480';
                const [fallbackW, fallbackH] = targetRes.split('x').map(Number);

                const targetWidth = (!isNaN(wInput) && wInput > 0) ? wInput : (fallbackW || 832);
                const targetHeight = (!isNaN(hInput) && hInput > 0) ? hInput : (fallbackH || 480);

                width = targetWidth; height = targetHeight; canvas.width = width; canvas.height = height;
                const scale = Math.min(targetWidth / img.width, targetHeight / img.height);
                const drawWidth = img.width * scale; const drawHeight = img.height * scale;
                const offsetX = (targetWidth - drawWidth) / 2; const offsetY = (targetHeight - drawHeight) / 2;
                ctx.fillStyle = '#000000'; ctx.fillRect(0, 0, width, height);
                ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
                ctx.drawImage(img, offsetX, offsetY, drawWidth, drawHeight);
                currentImageBase64 = canvas.toDataURL('image/png');
            } else { currentImageBase64 = dataUrl; }
        } else {
            if (width > height && width > MAX_DIM) { height = Math.round(height * (MAX_DIM / width)); width = MAX_DIM; } 
            else if (height >= width && height > MAX_DIM) { width = Math.round(width * (MAX_DIM / height)); height = MAX_DIM; }
            canvas.width = width; canvas.height = height;
            ctx.drawImage(img, 0, 0, width, height);
            currentImageBase64 = canvas.toDataURL('image/jpeg', 0.85);
        }

        const isGraphical = ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[VIDEO]'].includes(sel);
        const canEdit = isGraphical && isAvanzado;
        const displayToolbar = canEdit ? 'flex' : 'none';
        const displayMask = canEdit ? 'block' : 'none';
        
        const imgPreviewContainer = document.getElementById('imgPreviewContainer');
        const visorContainer = document.getElementById('visorEdicionContainer');
        const imgPreview = document.getElementById('imgPreview');
        
        // LIMPIEZA DE BADGES FANTASMAS
        const oldVid = document.getElementById('videoBadge'); if(oldVid) oldVid.remove();
        const oldMainImg = document.getElementById('mainImgBadge'); if(oldMainImg) oldMainImg.remove();
        const oldVidFrame = document.getElementById('videoFramePreview'); if(oldVidFrame) oldVidFrame.remove();
        
        // Asignar el nombre del archivo o texto por defecto
        const defaultImgText = (typeof GartyLang !== 'undefined' && GartyLang.msg_img_loaded) ? GartyLang.msg_img_loaded : 'Imagen cargada';
        const displayImgName = fileName ? fileName : defaultImgText;

        // --- GESTIÓN DE BADGES PARA CHAT, LLM Y VISIÓN ---
        if (sel === '[CHAT]') {
            if (visorContainer) visorContainer.style.display = 'none';
            window.chatImagesList = window.chatImagesList || [];
            window.chatImagesList.push({ name: displayImgName, data: currentImageBase64 });
            window.imgYaEnviada = false;
            window.renderizarAdjuntosChat();
        } else {
            if (imgPreview) imgPreview.src = currentImageBase64;
            if (visorContainer) visorContainer.style.display = 'block';
            
            if (imgPreviewContainer) {
			   const txtQuitar = (typeof GartyLang !== 'undefined' && GartyLang.btn_quitar) ? GartyLang.btn_quitar : 'Quitar';
			   const oldEndSlot = document.getElementById('endFrameSlot');
			   if (oldEndSlot) oldEndSlot.remove();
			   imgPreviewContainer.insertAdjacentHTML('afterbegin', `
			   <div id="mainImgBadge" class="badge bg-primary text-white p-3 mt-2 mb-2 fs-6 w-100 text-start shadow-sm d-flex align-items-center">
				   <span class="text-truncate"><i class="bi bi-image fs-4 me-2"></i> ${displayImgName}</span>
				   <i class="bi bi-x-circle ms-auto fs-5 text-white" style="cursor:pointer;" onclick="clearUploadData(true)" title="${txtQuitar}"></i>
			   </div>`);
			   if (sel === '[VIDEO]' && typeof window.renderizarSlotFotogramaFinal === 'function') {
				   window.renderizarSlotFotogramaFinal();
			   } else {
				   window.currentEndFrameBase64 = null;
				   window.currentEndFrameName = '';
			   }
			   imgPreviewContainer.style.display = 'block';
			}
            const zoomControls = document.getElementById('lienzoZoomControls');
            if (zoomControls) zoomControls.style.display = displayToolbar;
        }
        
        if (sel !== '[CHAT]') currentDocumentText = "";
        
        maskCanvas = document.getElementById('maskCanvas');
        maskCanvas.style.display = displayMask; // Aseguramos mostrar/ocultar el canvas según permisos
        maskCanvas.width = width; 
        maskCanvas.height = height;
        maskCtx = maskCanvas.getContext('2d');
        maskCtx.lineCap = 'round';
        maskCtx.lineJoin = 'round';
        hasMaskStrokes = false;
        window.isErasing = false; 
        
        window.updateCursor(); 

        if (!maskCanvas.dataset.eventsBound) {
            const startDraw = (ev) => {
                isDrawing = true;
                const rect = maskCanvas.getBoundingClientRect();
                const clientX = ev.clientX || (ev.touches && ev.touches[0].clientX);
                const clientY = ev.clientY || (ev.touches && ev.touches[0].clientY);
                lastX = (clientX - rect.left) * (maskCanvas.width / rect.width);
                lastY = (clientY - rect.top) * (maskCanvas.height / rect.height);
            };

            const draw = (ev) => {
                if (!isDrawing) return;
                ev.preventDefault(); 
                const rect = maskCanvas.getBoundingClientRect();
                const clientX = ev.clientX || (ev.touches && ev.touches[0].clientX);
                const clientY = ev.clientY || (ev.touches && ev.touches[0].clientY);
                const x = (clientX - rect.left) * (maskCanvas.width / rect.width);
                const y = (clientY - rect.top) * (maskCanvas.height / rect.height);
                
                maskCtx.lineWidth = document.getElementById('brushSize').value;
                
                if (window.isErasing) maskCtx.globalCompositeOperation = 'destination-out';
                else { maskCtx.globalCompositeOperation = 'source-over'; maskCtx.strokeStyle = '#ff0000'; }
                
                maskCtx.beginPath(); maskCtx.moveTo(lastX, lastY); maskCtx.lineTo(x, y); maskCtx.stroke();
                lastX = x; lastY = y; hasMaskStrokes = true;
            };

            const stopDraw = () => { 
                if (isDrawing) { isDrawing = false; window.saveMaskState(); }
            };

            maskCanvas.addEventListener('mousedown', startDraw);
            maskCanvas.addEventListener('mousemove', draw);
            maskCanvas.addEventListener('mouseup', stopDraw);
            maskCanvas.addEventListener('mouseout', stopDraw);
            maskCanvas.addEventListener('touchstart', startDraw, {passive: false});
            maskCanvas.addEventListener('touchmove', draw, {passive: false});
            maskCanvas.addEventListener('touchend', stopDraw);

            maskCanvas.dataset.eventsBound = '1';
        }

        window.maskStep = -1; window.saveMaskState();

        updateUIForSelector(sel);
        if (!isRecalc && imgPreviewContainer) {
            imgPreviewContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    };
    img.src = dataUrl;
}

// --- EXTENSIONES: AUTO-CAPTION ---
async function autoCaptionReference(imageId, btnElement) {
    const imgEl = document.getElementById(imageId);
    if (!imgEl.src || imgEl.src === '') return;
    const originalText = btnElement.innerHTML;
    btnElement.innerHTML = `<span class="spinner-border spinner-border-sm"></span> ${GartyLang.btn_analyzing || 'Analizando...'}`;
    btnElement.disabled = true;
        
    try {
        const canvas = document.createElement('canvas'); const ctx = canvas.getContext('2d');
        let width = imgEl.naturalWidth || imgEl.width || 512; let height = imgEl.naturalHeight || imgEl.height || 512;
        if (width > height) { if (width > 512) { height *= 512 / width; width = 512; } } 
        else { if (height > 512) { width *= 512 / height; height = 512; } }
        canvas.width = width; canvas.height = height; ctx.drawImage(imgEl, 0, 0, width, height);
        let base64Image = canvas.toDataURL('image/jpeg', 0.8).split(',')[1];

        const fd = new FormData();
        fd.append('action', 'vision_extract');
        fd.append('image', base64Image);
        fd.append('idioma', APP_ENV.lang);
        fd.append('proposito', 'extension');
        fd.append('selector', document.getElementById('selector')?.value || '');
		const response = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await response.json();

        if (data.error) { SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title, text: data.error }); return; }
        const descripcion = data.response ? data.response.trim() : '';
        
        if (descripcion === '') {
            SwalDark.fire({ icon: 'warning', title: GartyLang.swal_err_title, text: GartyLang.err_ollama_no_text });
        } else {
            // Detectamos si el Modo Directo está activo
            const modoDirectoToggle = document.getElementById('modoDirectoToggle');
            const isDirectMode = modoDirectoToggle ? modoDirectoToggle.checked : false;
            
            if (isDirectMode) {
                // Si es Modo Directo, lo concatenamos en la caja del Prompt Positivo editable
                const posContent = document.getElementById('posContent');
                if (posContent) {
                    const currentTxt = posContent.innerText.trim();
                    posContent.innerText = currentTxt ? (currentTxt + ', ' + descripcion) : descripcion;
                }
            } else {
                // Si es Modo Normal, lo mandamos a la Idea Inicial tradicional
                const promptCaja = document.getElementById('descripcion');
                if (promptCaja) {
                    const currentTxt = promptCaja.value.trim();
                    promptCaja.value = currentTxt ? (currentTxt + ', ' + descripcion) : descripcion;
                }
            }
        }
        
    } catch (error) { 
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_sys_err_title, text: error.message });
    } finally { 
        btnElement.innerHTML = originalText; btnElement.disabled = false; 
    }
}

// --- EXTENSIONES: TOGGLES Y LECTORES ---
function toggleControlNetUI() {
    const isChecked = document.getElementById('controlNetToggle').checked;
    document.getElementById('controlNetUI').classList.toggle('d-none', !isChecked);
    if (!isChecked) clearControlNet();
}

function clearControlNet() {
    currentCnBase64 = null; document.getElementById('cnInput').value = ""; document.getElementById('cnPreviewContainer').classList.add('d-none');
}

const cnInputElem = document.getElementById('cnInput');
if (cnInputElem) {
    cnInputElem.onchange = () => {
        const file = cnInputElem.files[0]; if (!file) return;
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = new Image();
            img.onload = () => {
                let width = img.width; let height = img.height;
                if (width > height && width > 1024) { height = Math.round(height * (1024 / width)); width = 1024; } 
                else if (height >= width && height > 1024) { width = Math.round(width * (1024 / height)); height = 1024; }
                const canvas = document.createElement('canvas'); canvas.width = width; canvas.height = height;
                canvas.getContext('2d').drawImage(img, 0, 0, width, height);
                currentCnBase64 = canvas.toDataURL('image/jpeg', 0.85);
                document.getElementById('cnPreview').src = currentCnBase64;
                document.getElementById('cnPreviewContainer').classList.remove('d-none');
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    };
}

function toggleIpAdapterUI() {
    const toggle = document.getElementById('ipAdapterToggle');
    const ui = document.getElementById('ipAdapterUI') || document.getElementById('ipaUI');
    if (toggle && ui) { if (toggle.checked) ui.classList.remove('d-none'); else { ui.classList.add('d-none'); clearIpAdapter(); } }
}

function clearIpAdapter() {
    const input = document.getElementById('ipaInput') || document.getElementById('ipAdapterInput'); if (input) input.value = '';
    const container = document.getElementById('ipaPreviewContainer') || document.getElementById('ipAdapterPreviewContainer'); if (container) container.classList.add('d-none');
    const gallery = document.getElementById('ipaGallery'); if (gallery) gallery.innerHTML = '';
    window.currentIpAdapterImages = [];
}

const ipaInputElem = document.getElementById('ipaInput') || document.getElementById('ipAdapterInput');
window.normalizarImagenesIpa = async function() {
    if (!window.currentIpAdapterImages || window.currentIpAdapterImages.length <= 1) return;
    window.currentIpAdapterImages = await Promise.all(window.currentIpAdapterImages.map(b64 => new Promise(resolve => {
        const img = new Image();
        img.onload = () => {
            if (img.width === 512 && img.height === 512) { resolve(b64); return; }
            const canvas = document.createElement('canvas');
            canvas.width = 512; canvas.height = 512;
            const ctx = canvas.getContext('2d');
            const size = Math.min(img.width, img.height);
            const sx = (img.width - size) / 2;
            const sy = (img.height - size) / 2;
            ctx.drawImage(img, sx, sy, size, size, 0, 0, 512, 512);
            resolve(canvas.toDataURL('image/jpeg', 0.85));
        };
        img.onerror = () => resolve(b64);
        img.src = b64;
    })));
};

if (ipaInputElem) {
    ipaInputElem.addEventListener('change', async function(e) {
        const files = Array.from(e.target.files);
        if (!files.length) return;
        window.currentIpAdapterImages = window.currentIpAdapterImages || [];

        if (window.currentIpAdapterImages.length + files.length > 4) {
            SwalDark.fire({
                icon: 'info',
                title: (typeof GartyLang !== 'undefined' && GartyLang.swal_limit_tray_title) ? GartyLang.swal_limit_tray_title : 'Límite alcanzado',
                text: (typeof GartyLang !== 'undefined' && GartyLang.swal_limit_ipa_text) ? GartyLang.swal_limit_ipa_text : 'Puedes usar un máximo de 4 referencias simultáneas en el IP-Adapter.'
            });
            files.splice(4 - window.currentIpAdapterImages.length);
        }

        for (let file of files) {
            await new Promise(resolve => {
                const reader = new FileReader();
                reader.onload = function(event) {
                    const img = new Image();
                    img.onload = () => {
                        let w = img.width, h = img.height;
                        const MAX = 1024;
                        if (w > h && w > MAX) { h = Math.round(h * (MAX / w)); w = MAX; }
                        else if (h >= w && h > MAX) { w = Math.round(w * (MAX / h)); h = MAX; }
                        const canvas = document.createElement('canvas');
                        canvas.width = w; canvas.height = h;
                        canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                        window.currentIpAdapterImages.push(canvas.toDataURL('image/jpeg', 0.88));
                        resolve();
                    };
                    img.src = event.target.result;
                };
                reader.readAsDataURL(file);
            });
        }
        await window.normalizarImagenesIpa();
        renderIpaGallery();
        ipaInputElem.value = '';
    });
}

function renderIpaGallery() {
    const container = document.getElementById('ipaPreviewContainer') || document.getElementById('ipAdapterPreviewContainer');
    const gallery = document.getElementById('ipaGallery');
    if (!gallery || !container) return;

    if (window.currentIpAdapterImages.length === 0) {
        container.classList.add('d-none'); return;
    }

    const txtQuitar = (typeof GartyLang !== 'undefined' && GartyLang.btn_quitar) ? GartyLang.btn_quitar : 'Quitar';
    container.classList.remove('d-none');
    gallery.innerHTML = window.currentIpAdapterImages.map((b64, i) => `
        <div class="position-relative" style="width: 70px; height: 70px;">
            <img src="${b64}" class="img-fluid rounded border border-primary shadow-sm w-100 h-100" style="object-fit: cover;">
            <button type="button" class="btn btn-danger position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center border border-dark" style="width: 20px; height: 20px; font-size: 10px; z-index: 10;" onclick="removeIpaImage(${i})" title="${txtQuitar}"><i class="bi bi-x-lg"></i></button>
        </div>
    `).join('');
}

window.removeIpaImage = function(index) {
    window.currentIpAdapterImages.splice(index, 1);
    renderIpaGallery();
};

window.autoCaptionReferenceMultiple = async function(btnElement) {
    if (!window.currentIpAdapterImages || window.currentIpAdapterImages.length === 0) return;
    const tempImg = new Image(); tempImg.id = 'tempIpaImgForCaption'; tempImg.src = window.currentIpAdapterImages[0];
    document.body.appendChild(tempImg); tempImg.style.display = 'none';
    await autoCaptionReference('tempIpaImgForCaption', btnElement);
    tempImg.remove();
};

function toggleReactorUI() {
    const isChecked = document.getElementById('reactorToggle').checked;
    document.getElementById('reactorUI').classList.toggle('d-none', !isChecked);
    if (!isChecked) clearFace();
    if (isChecked && typeof cargarRostrosGuardados === 'function') cargarRostrosGuardados();
}

function clearFace() {
    currentFaceBase64 = null; 
    const faceInput = document.getElementById('faceInput'); if (faceInput) faceInput.value = ""; 
    const facePreview = document.getElementById('facePreviewContainer'); if (facePreview) facePreview.classList.add('d-none');
    const savedFaces = document.getElementById('reactorSavedFaces'); if (savedFaces) savedFaces.value = "";
    if (typeof handleSavedFaceSelection === 'function') handleSavedFaceSelection();
}

// --- NUEVAS FUNCIONES PARA ROSTROS GUARDADOS ---
function toggleSaveFaceForm() {
    const form = document.getElementById('saveFaceFormContainer');
    form.classList.toggle('d-none');
    if (!form.classList.contains('d-none')) {
        const select = document.getElementById('reactorSavedFaces');
        if(select) { select.value = ""; handleSavedFaceSelection(); }
    }
}

function handleSavedFaceSelection() {
    const select = document.getElementById('reactorSavedFaces');
    const uploadWrapper = document.getElementById('reactorUploadWrapper');
    const btnDelete = document.getElementById('btnDeleteSavedFace'); // <-- AÑADIDO
    
    if (select && select.value !== "") {
        if(uploadWrapper) uploadWrapper.classList.add('d-none');
        const preview = document.getElementById('facePreviewContainer');
        if(preview) preview.classList.add('d-none');
        if(btnDelete) btnDelete.classList.remove('d-none'); // Mostrar basurero
    } else {
        if(uploadWrapper) uploadWrapper.classList.remove('d-none');
        if (currentFaceBase64) {
            const preview = document.getElementById('facePreviewContainer');
            if(preview) preview.classList.remove('d-none');
        }
        if(btnDelete) btnDelete.classList.add('d-none'); // Ocultar basurero
    }
}

// --- NUEVA FUNCIÓN PARA ELIMINAR ROSTRO ---
async function eliminarModeloRostro() {
    const select = document.getElementById('reactorSavedFaces');
    if (!select || select.value === "") return;
    
    const filename = select.value;
    const faceName = select.options[select.selectedIndex].text;
    
    const delFaceText = (GartyLang.swal_del_face_text || 'Vas a quitar a "{name}" de tu galería. ¿Estás seguro?').replace('{name}', faceName);
    const confirm = await SwalDark.fire({
        title: GartyLang.swal_del_face_title || '¿Eliminar rostro?',
        text: delFaceText,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: GartyLang.btn_yes_delete || 'Sí, eliminar',
        cancelButtonText: GartyLang.btn_cancelar || 'Cancelar'
    });
    
    if (!confirm.isConfirmed) return;
    
    try {
        let fd = new FormData();
        fd.append('action', 'eliminar_cara_reactor');
        fd.append('filename', filename);
        
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.error) throw new Error(data.error);
        
        SwalDark.fire({ toast: true, position: 'top-end', icon: 'success', title: GartyLang.msg_face_deleted || 'Rostro eliminado', showConfirmButton: false, timer: 2000 });
		
        // Eliminamos la opción visualmente del desplegable al instante
        select.options[select.selectedIndex].remove();
        select.value = "";
        handleSavedFaceSelection();
    } catch (e) {
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message });
    }
}

async function cargarRostrosGuardados(forzar = false) {
    const select = document.getElementById('reactorSavedFaces');
    if (!select || (!forzar && select.options.length > 1)) return;
    try {
        const fd = new FormData();
        fd.append('action', 'obtener_caras_reactor');
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const raw = await res.text();
        let data;
        try {
            data = JSON.parse(raw);
        } catch (parseErr) {
            console.error('Respuesta no JSON en obtener_caras_reactor:', raw.slice(0, 300));
            return;
        }
        if (data.success && Array.isArray(data.caras)) {
            const optTemp = (typeof GartyLang !== 'undefined' && GartyLang.opt_reac_temporal) ? GartyLang.opt_reac_temporal : 'Subir imagen temporal';
            const optionsHTML = data.caras.map(c => {
                const val = typeof c === 'string' ? c : (c.filename || '');
                const lbl = typeof c === 'string' ? c : (c.face_name || val);
                return `<option value="${val}">${lbl}</option>`;
            }).join('');
            select.innerHTML = `<option value="">-- ${optTemp} --</option>` + optionsHTML;
        } else {
            console.warn('obtener_caras_reactor sin caras o con error:', data);
        }
    } catch (e) {
        console.warn('Error cargando rostros:', e);
    }
}

async function guardarModeloRostro() {
    const btn = document.getElementById('btnSaveFaceModel');
    const nameInput = document.getElementById('newFaceName');
    const faceName = nameInput.value.trim();
    
    if (!currentFaceBase64) { SwalDark.fire({ icon: 'warning', title: GartyLang.avis_atencio || 'Atención', text: GartyLang.err_reac_upload_first || 'Sube una imagen de referencia primero.' }); return; }
	if (!faceName) { SwalDark.fire({ icon: 'warning', title: GartyLang.avis_atencio || 'Atención', text: GartyLang.err_reac_no_name || 'Escribe un nombre para el rostro.' }); return; }

	const originalBtnHtml = btn.innerHTML;
	btn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> ${GartyLang.btn_saving || 'Guardando...'}`;
    btn.disabled = true;

    try {
        let fd = new FormData(); 
        fd.append('action', 'guardar_cara_reactor'); fd.append('face_name', faceName); fd.append('image', currentFaceBase64);
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        if (data.success) {
            SwalDark.fire({ toast: true, position: 'top-end', icon: 'success', title: GartyLang.msg_face_saved || 'Modelo de rostro extraído', showConfirmButton: false, timer: 2000 });
            nameInput.value = ''; toggleSaveFaceForm();
            document.getElementById('reactorSavedFaces').innerHTML = `<option value="">-- ${GartyLang.opt_reac_temporal || 'Subir imagen temporal'} --</option>`;
            setTimeout(cargarRostrosGuardados, 1500); 
        }
    } catch (e) { SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message }); }	
    finally { btn.innerHTML = originalBtnHtml; btn.disabled = false; }
}
// -----------------------------------------------

// --- ABRIR/CERRAR CAJÓN DE FUSIÓN DE ROSTROS ---
function toggleBlendFaceForm() {
    const blendBox = document.getElementById('blendFaceFormContainer');
    const saveBox  = document.getElementById('saveFaceFormContainer');
    if (!blendBox) return;

    // Si el cajón de guardar cara normal estaba abierto, lo cerramos
    if (saveBox && !saveBox.classList.contains('d-none')) {
        saveBox.classList.add('d-none');
    }

    if (blendBox.classList.contains('d-none')) {
        // Copiamos las caras disponibles del selector principal
        const mainSelect = document.getElementById('reactorSavedFaces');
        const sel1 = document.getElementById('blendFace1');
        const sel2 = document.getElementById('blendFace2');
        
        if (mainSelect && sel1 && sel2) {
            sel1.innerHTML = '';
            sel2.innerHTML = '';
            let totalCaras = 0;

            Array.from(mainSelect.options).forEach(opt => {
                if (opt.value !== '') { // Ignoramos la opción "-- Usar imagen temporal --"
                    sel1.add(new Option(opt.text, opt.value));
                    sel2.add(new Option(opt.text, opt.value));
                    totalCaras++;
                }
            });

            if (totalCaras < 2) {
                SwalDark.fire({
                    icon: 'info',
                    title: GartyLang.swal_blend_min_title || 'Rostros insuficientes',
                    text: GartyLang.swal_blend_min_text || 'Necesitas tener al menos 2 rostros guardados para poder fusionarlos.'
                });
                return;
            }
            // Seleccionamos por defecto el 1º y el 2º para mayor comodidad
            sel1.selectedIndex = 0;
            sel2.selectedIndex = 1;
        }
        blendBox.classList.remove('d-none');
    } else {
        blendBox.classList.add('d-none');
    }
}

// --- EJECUTAR LA FUSIÓN DE 2 ROSTROS EN COMFYUI ---
async function fusionarModelosRostro() {
    const face1 = document.getElementById('blendFace1')?.value || '';
    const face2 = document.getElementById('blendFace2')?.value || '';
    const nuevoNombre = document.getElementById('blendFaceName')?.value.trim() || '';

    if (!face1 || !face2 || !nuevoNombre) {
        SwalDark.fire({ icon: 'warning', title: GartyLang.swal_miss_data_title, text: GartyLang.swal_blend_miss_text || 'Elige los dos rostros y escribe un nombre para la fusión.' });
        return;
    }
	
	if (face1 === face2) {
		SwalDark.fire({ icon: 'warning', title: GartyLang.avis_atencio || 'Atención', text: GartyLang.err_reac_same_face || 'Selecciona dos rostros diferentes para fusionar.' });
		return;
	}

    const btn = document.getElementById('btnBlendFaceModel');
    const oldHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
    }

    try {
        const fd = new FormData();
        fd.append('action', 'fusionar_caras_reactor');
        fd.append('face_1', face1);
        fd.append('face_2', face2);
        fd.append('nuevo_nombre', nuevoNombre);

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (btn) {
            btn.disabled = false;
            btn.innerHTML = oldHtml;
        }

        if (data.success && data.cara) {
            // Añadimos la nueva cara al desplegable principal y la dejamos seleccionada
            const mainSelect = document.getElementById('reactorSavedFaces');
            if (mainSelect) {
                const newOpt = new Option(data.cara.face_name, data.cara.filename);
                mainSelect.add(newOpt);
                mainSelect.value = data.cara.filename;
                if (typeof handleSavedFaceSelection === 'function') handleSavedFaceSelection();
            }
            document.getElementById('blendFaceName').value = '';
            document.getElementById('blendFaceFormContainer')?.classList.add('d-none');

            SwalDark.fire({
                icon: 'success',
                title: GartyLang.swal_blend_ok_title || '¡Rostro Fusionado!',
                text: GartyLang.swal_blend_ok_text || 'El nuevo rostro híbrido se ha creado y seleccionado.',
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            throw new Error(data.error || GartyLang.err_reac_blend_unknown || 'Error desconocido al fusionar.');
        }
    } catch (e) {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = oldHtml;
        }
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title || 'Error', text: e.message });
    }
}

const faceInputElem = document.getElementById('faceInput');
if (faceInputElem) {
    faceInputElem.onchange = () => {
        const file = faceInputElem.files[0]; if (!file) return;
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = new Image();
            img.onload = () => {
                let width = img.width; let height = img.height;
                if (width > height && width > 512) { height = Math.round(height * (512 / width)); width = 512; } 
                else if (height >= width && height > 512) { width = Math.round(width * (512 / height)); height = 512; }
                const canvas = document.createElement('canvas'); canvas.width = width; canvas.height = height;
                canvas.getContext('2d').drawImage(img, 0, 0, width, height);
                currentFaceBase64 = canvas.toDataURL('image/jpeg', 0.85);
                document.getElementById('facePreview').src = currentFaceBase64;
                document.getElementById('facePreviewContainer').classList.remove('d-none');
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    };
}

function clearAudio() {
    currentAudioBase64 = null;
    window.currentAudioBase64 = null;
    const audioIn = document.getElementById('audioInput'); if (audioIn) audioIn.value = "";
    const badge = document.getElementById('audioBadge'); if (badge) badge.remove();
    const container = document.getElementById('imgPreviewContainer');
    const visor = document.getElementById('visorEdicionContainer');
    if (container && container.querySelectorAll('.badge').length === 0 && (!visor || visor.style.display === 'none')) {
        container.style.display = 'none';
    }
}

const audioInpElem = document.getElementById('audioInput');
if (audioInpElem) {
    audioInpElem.onchange = () => {
        const file = audioInpElem.files[0]; if (!file) return;
        if (file.type.startsWith('audio/')) {
            const reader = new FileReader();
            reader.onload = (e) => {
                currentAudioBase64 = e.target.result;
                const imgPreviewContainer = document.getElementById('imgPreviewContainer');
                const oldBadge = document.getElementById('audioBadge'); if(oldBadge) oldBadge.remove();
                
                // 🌟 FIX: Inserción segura
                imgPreviewContainer.insertAdjacentHTML('afterbegin', `
                    <div class="badge bg-success p-3 mt-2 mb-2 fs-6 w-100 text-start shadow-sm" id="audioBadge">
                        <i class="bi bi-music-note-beamed fs-4 me-2"></i> ${GartyLang.audio_ready}: ${file.name} 
                        <i class="bi bi-x-circle ms-auto float-end text-light" style="cursor:pointer;" onclick="clearAudio()" title="${GartyLang.audio_remove_title}"></i>
                    </div>`);
                imgPreviewContainer.style.display = 'block';
            };
            reader.readAsDataURL(file);
        } else {
            showError(GartyLang.err_invalid_audio); audioInpElem.value = "";
        }
    };
}

function toggleFaceSwapPuro(activo) {
    setTimeout(() => {
        const isDirect = document.getElementById('modoDirectoToggle')?.checked;
        const inputPrompt = document.getElementById('descripcion'); 
        const btnArquitecto = document.getElementById('submitBtn'); 
        const btnAmplify = document.getElementById('amplifyBtn'); 
        const btnSurprise = document.getElementById('surpriseBtn'); 
        const btnDirecto = document.getElementById('gpuDirectBtn'); 
        const resultsArea = document.getElementById('results'); 
        const translateToggle = document.getElementById('translateToggleBlock'); 

        if (activo) {
            if (inputPrompt) { inputPrompt.style.opacity = '0.4'; inputPrompt.style.pointerEvents = 'none'; inputPrompt.style.transition = 'opacity 0.3s ease'; }
            if (btnArquitecto) btnArquitecto.style.setProperty('display', 'none', 'important');
            if (btnAmplify) btnAmplify.style.removeProperty('display');
            if (btnSurprise) btnSurprise.style.removeProperty('display');
            if (translateToggle) translateToggle.classList.add('d-none'); 
            if (resultsArea) resultsArea.classList.add('d-none');
            
            if (btnDirecto) {
                btnDirecto.classList.remove('d-none'); btnDirecto.style.setProperty('display', 'inline-block', 'important');
                btnDirecto.dataset.oldText = btnDirecto.innerHTML;
                btnDirecto.innerHTML = '<i class="bi bi-person-bounding-box"></i> ' + GartyLang.btn_apply_faceswap;
                btnDirecto.className = 'btn flex-grow-1 text-dark fw-bold shadow btn-warning';
            }
        } else {
            if (inputPrompt) { inputPrompt.style.opacity = '1'; inputPrompt.style.pointerEvents = 'auto'; }
            
            // 🛡️ SOLO RESTAURAMOS SI NO ESTAMOS EN MODO DIRECTO
            if (!isDirect) {
                if (btnArquitecto) btnArquitecto.style.setProperty('display', 'inline-block', 'important');
                if (btnAmplify) btnAmplify.style.removeProperty('display');
                if (btnSurprise) btnSurprise.style.removeProperty('display');
                if (translateToggle) {
                    const sel = document.getElementById('selector').value;
                    if (sel !== '[CHAT]') translateToggle.classList.remove('d-none');
                }
            }
            if (btnDirecto) {
                btnDirecto.style.removeProperty('display');
                btnDirecto.innerHTML = btnDirecto.dataset.oldText || '<i class="bi bi-lightning-fill"></i> ' + GartyLang.btn_renderizar;
                btnDirecto.className = 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            }
        }
    }, 100);
}

function toggleRembgPuro(activo) {
    setTimeout(() => {
        const isDirect = document.getElementById('modoDirectoToggle')?.checked;
        const inputPrompt = document.getElementById('descripcion'); const btnArquitecto = document.getElementById('submitBtn'); 
        const btnAmplify = document.getElementById('amplifyBtn'); const btnSurprise = document.getElementById('surpriseBtn'); 
        const btnDirecto = document.getElementById('gpuDirectBtn'); const resultsArea = document.getElementById('results'); 
        const translateToggle = document.getElementById('translateToggleBlock'); 

        if (activo) {
            if (inputPrompt) { inputPrompt.style.opacity = '0.4'; inputPrompt.style.pointerEvents = 'none'; inputPrompt.style.transition = 'opacity 0.3s ease'; }
            if (btnArquitecto) btnArquitecto.style.setProperty('display', 'none', 'important');
            if (btnAmplify) btnAmplify.style.removeProperty('display');
            if (btnSurprise) btnSurprise.style.removeProperty('display');
            if (translateToggle) translateToggle.classList.add('d-none'); if (resultsArea) resultsArea.classList.add('d-none');
            if (btnDirecto) {
                btnDirecto.classList.remove('d-none'); btnDirecto.style.setProperty('display', 'inline-block', 'important');
                btnDirecto.dataset.oldText = btnDirecto.innerHTML;
                btnDirecto.innerHTML = '<i class="bi bi-scissors"></i> ' + ((typeof GartyLang !== 'undefined' && GartyLang.btn_apply_rembg) ? GartyLang.btn_apply_rembg : 'Recortar Fondo Directo');
                btnDirecto.className = 'btn flex-grow-1 text-light fw-bold shadow btn-success';
            }
        } else {
            if (inputPrompt) { inputPrompt.style.opacity = '1'; inputPrompt.style.pointerEvents = 'auto'; }
            if (!isDirect) {
                if (btnArquitecto) btnArquitecto.style.setProperty('display', 'inline-block', 'important');
                if (btnAmplify) btnAmplify.style.removeProperty('display');
                if (btnSurprise) btnSurprise.style.removeProperty('display');
                if (translateToggle) {
                    const sel = document.getElementById('selector').value;
                    if (sel !== '[CHAT]') translateToggle.classList.remove('d-none');
                }
            }
            if (btnDirecto) {
                btnDirecto.style.removeProperty('display');
                btnDirecto.innerHTML = btnDirecto.dataset.oldText || '<i class="bi bi-lightning-fill"></i> ' + GartyLang.btn_renderizar;
                btnDirecto.className = 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            }
        }
    }, 100);
}

function toggleAdetailerPuro(activo) {
    setTimeout(() => {
        const isDirect = document.getElementById('modoDirectoToggle')?.checked;
        const inputPrompt = document.getElementById('descripcion'); const btnArquitecto = document.getElementById('submitBtn'); 
        const btnAmplify = document.getElementById('amplifyBtn'); const btnSurprise = document.getElementById('surpriseBtn'); 
        const btnDirecto = document.getElementById('gpuDirectBtn'); const resultsArea = document.getElementById('results'); 
        const translateToggle = document.getElementById('translateToggleBlock'); 

        if (activo) {
            if (inputPrompt) { inputPrompt.style.opacity = '0.4'; inputPrompt.style.pointerEvents = 'none'; inputPrompt.style.transition = 'opacity 0.3s ease'; }
            if (btnArquitecto) btnArquitecto.style.setProperty('display', 'none', 'important');
            if (btnAmplify) btnAmplify.style.removeProperty('display');
            if (btnSurprise) btnSurprise.style.removeProperty('display');
            if (translateToggle) translateToggle.classList.add('d-none'); if (resultsArea) resultsArea.classList.add('d-none');
            if (btnDirecto) {
                btnDirecto.classList.remove('d-none'); btnDirecto.style.setProperty('display', 'inline-block', 'important');
                btnDirecto.dataset.oldText = btnDirecto.innerHTML;
                btnDirecto.innerHTML = '<i class="bi bi-person-check-fill"></i> ' + (GartyLang.btn_apply_adetailer || 'Restaurar Rostros Directo');
                btnDirecto.className = 'btn flex-grow-1 text-dark fw-bold shadow btn-info';
            }
        } else {
            if (inputPrompt) { inputPrompt.style.opacity = '1'; inputPrompt.style.pointerEvents = 'auto'; }
            if (!isDirect) {
                if (btnArquitecto) btnArquitecto.style.setProperty('display', 'inline-block', 'important');
                if (btnAmplify) btnAmplify.style.removeProperty('display');
                if (btnSurprise) btnSurprise.style.removeProperty('display');
                if (translateToggle) {
                    const sel = document.getElementById('selector').value;
                    if (sel !== '[CHAT]') translateToggle.classList.remove('d-none');
                }
            }
            if (btnDirecto) {
                btnDirecto.style.removeProperty('display');
                btnDirecto.innerHTML = btnDirecto.dataset.oldText || '<i class="bi bi-lightning-fill"></i> ' + GartyLang.btn_renderizar;
                btnDirecto.className = 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            }
        }
    }, 100);
}

function toggleDDColorPuro(activo) {
    setTimeout(() => {
        const isDirect = document.getElementById('modoDirectoToggle')?.checked;
        const inputPrompt = document.getElementById('descripcion'); const btnArquitecto = document.getElementById('submitBtn'); 
        const btnAmplify = document.getElementById('amplifyBtn'); const btnSurprise = document.getElementById('surpriseBtn'); 
        const btnDirecto = document.getElementById('gpuDirectBtn'); const resultsArea = document.getElementById('results'); 
        const translateToggle = document.getElementById('translateToggleBlock'); 

        if (activo) {
            const rembg = document.getElementById('pureRembgToggle') || document.getElementById('rembgToggle');
            if (rembg && rembg.checked) { rembg.checked = false; rembg.dispatchEvent(new Event('change')); }

            if (inputPrompt) { inputPrompt.style.opacity = '0.4'; inputPrompt.style.pointerEvents = 'none'; inputPrompt.style.transition = 'opacity 0.3s ease'; }
            if (btnArquitecto) btnArquitecto.style.setProperty('display', 'none', 'important');
            if (btnAmplify) btnAmplify.style.removeProperty('display');
            if (btnSurprise) btnSurprise.style.removeProperty('display'); 
            if (translateToggle) translateToggle.classList.add('d-none'); if (resultsArea) resultsArea.classList.add('d-none');
            if (btnDirecto) {
                btnDirecto.style.removeProperty('display');
                btnDirecto.classList.remove('d-none'); btnDirecto.style.setProperty('display', 'inline-block', 'important');
                btnDirecto.dataset.oldText = btnDirecto.innerHTML;
                btnDirecto.innerHTML = '<i class="bi bi-palette-fill"></i> ' + (GartyLang.btn_apply_ddcolor || 'Colorear Directo');
                btnDirecto.className = 'btn flex-grow-1 text-light fw-bold shadow btn-danger';
            }
        } else {
            if (inputPrompt) { inputPrompt.style.opacity = '1'; inputPrompt.style.pointerEvents = 'auto'; }
            if (!isDirect) {
                if (btnArquitecto) btnArquitecto.style.setProperty('display', 'inline-block', 'important');
                if (btnAmplify) btnAmplify.style.removeProperty('display');
                if (btnSurprise) btnSurprise.style.removeProperty('display'); 
                if (translateToggle) {
                    const sel = document.getElementById('selector').value;
                    if (sel !== '[CHAT]') translateToggle.classList.remove('d-none');
                }
            }
            if (btnDirecto) {
                btnDirecto.innerHTML = btnDirecto.dataset.oldText || '<i class="bi bi-lightning-fill"></i> ' + GartyLang.btn_renderizar;
                btnDirecto.className = 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            }
        }
    }, 100);
}

function toggleUpscalePuro(activo) {
    setTimeout(() => {
        const isDirect = document.getElementById('modoDirectoToggle')?.checked;
        const inputPrompt = document.getElementById('descripcion'); const btnArquitecto = document.getElementById('submitBtn');
        const btnAmplify = document.getElementById('amplifyBtn'); const btnSurprise = document.getElementById('surpriseBtn');
        const btnDirecto = document.getElementById('gpuDirectBtn'); const resultsArea = document.getElementById('results');
        const translateToggle = document.getElementById('translateToggleBlock');

        if (activo) {
            if (inputPrompt) { inputPrompt.style.opacity = '0.4'; inputPrompt.style.pointerEvents = 'none'; inputPrompt.style.transition = 'opacity 0.3s ease'; }
            if (btnArquitecto) btnArquitecto.style.setProperty('display', 'none', 'important');
            if (btnAmplify) btnAmplify.style.removeProperty('display');
            if (btnSurprise) btnSurprise.style.removeProperty('display');
            if (translateToggle) translateToggle.classList.add('d-none'); if (resultsArea) resultsArea.classList.add('d-none');
            if (btnDirecto) {
                btnDirecto.classList.remove('d-none'); btnDirecto.style.setProperty('display', 'inline-block', 'important');
                btnDirecto.dataset.oldText = btnDirecto.innerHTML;
                btnDirecto.innerHTML = '<i class="bi bi-arrows-angle-expand"></i> ' + (GartyLang.btn_apply_upscale || 'Escalar Directo');
                btnDirecto.className = 'btn flex-grow-1 text-dark fw-bold shadow btn-info';
            }
        } else {
            if (inputPrompt) { inputPrompt.style.opacity = '1'; inputPrompt.style.pointerEvents = 'auto'; }
            if (!isDirect) {
                if (btnArquitecto) btnArquitecto.style.setProperty('display', 'inline-block', 'important');
                if (btnAmplify) btnAmplify.style.removeProperty('display');
                if (btnSurprise) btnSurprise.style.removeProperty('display');
                if (translateToggle) {
                    const sel = document.getElementById('selector').value;
                    if (sel !== '[CHAT]') translateToggle.classList.remove('d-none');
                }
            }
            if (btnDirecto) {
                btnDirecto.style.removeProperty('display');
                btnDirecto.innerHTML = btnDirecto.dataset.oldText || '<i class="bi bi-lightning-fill"></i> ' + GartyLang.btn_renderizar;
                btnDirecto.className = 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            }
        }
    }, 100);
}

// --- CONTROL DEL INPUT PRINCIPAL (IMÁGENES, VIDEOS Y MULTICARGA) ---
const mainImageInput = document.getElementById('imageInput');
const multiInputToggle = document.getElementById('multiInputToggle');

// 1. Añadimos o quitamos la capacidad "multiple" al input físico de Windows según el interruptor
if (multiInputToggle && mainImageInput) {
    multiInputToggle.addEventListener('change', (e) => {
        if (e.target.checked) mainImageInput.setAttribute('multiple', 'multiple');
        else mainImageInput.removeAttribute('multiple');
    });
}

if (mainImageInput) {
    mainImageInput.onchange = async () => {
        const files = Array.from(mainImageInput.files); 
        if (files.length === 0) return;
		window.currentVideoBase64 = null; // <-- LIMPIEZA OBLIGATORIA DE CACHÉ
        
        const isMultiInputActive = multiInputToggle && multiInputToggle.checked;

        // 2. MODO MULTI: Procesamos todas las imágenes seleccionadas de golpe
        if (isMultiInputActive) {
            const limite = window.obtenerLimiteBandeja();
            const soloImagenes = files.filter(f => f.type.startsWith('image/'));
            const disponibles = Math.max(0, limite.max - window.bandejaArchivos.length);
            const archivosAProcesar = soloImagenes.slice(0, disponibles);

            if (soloImagenes.length > disponibles) {
                SwalDark.fire({ icon: 'info', title: GartyLang.swal_limit_tray_title || 'Límite alcanzado', text: limite.msg });
            }

            // Las procesamos de forma asíncrona para que entren en orden a la bandeja
            for (let file of archivosAProcesar) {
                await new Promise(resolve => {
                    const reader = new FileReader();
                    reader.onload = (e) => { 
                        window.agregarImagenABandeja(e.target.result); 
                        resolve(); 
                    };
                    reader.readAsDataURL(file);
                });
            }
            
            mainImageInput.value = ""; // Vaciamos para no bloquear subidas posteriores
            return; // 🛑 Cortamos aquí, no seguimos a la lógica de imagen principal o de inpaint
        }
		
		// 2.5 MODO CHAT MULTICARGA (Permite subir varias imágenes y/o documentos a la vez)
        const currentSel = document.getElementById('selector') ? document.getElementById('selector').value : '';
        if (currentSel === '[CHAT]') {
            const txtErrorLectura = (typeof GartyLang !== 'undefined' && GartyLang.swal_err_read_file) ? GartyLang.swal_err_read_file : 'Fallo al leer el archivo.';
            for (const file of files) {
                if (file.type.startsWith('image/')) {
                    await new Promise(resolve => {
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            setBaseImageFromDataUrl(e.target.result, file.name);
                            resolve();
                        };
                        reader.readAsDataURL(file);
                    });
                } else {
                    let extractedText = "";
                    try {
                        if (file.type === 'application/pdf') {
                            const arrayBuf = await file.arrayBuffer();
                            const typedarray = new Uint8Array(arrayBuf);
                            const pdfjsLib = window['pdfjs-dist/build/pdf'];
                            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';
                            const pdf = await pdfjsLib.getDocument(typedarray).promise;
                            for (let i = 1; i <= pdf.numPages; i++) {
                                const page = await pdf.getPage(i);
                                const content = await page.getTextContent();
                                extractedText += content.items.map(item => item.str).join(' ') + '\n';
                            }
                        } else if (file.name.endsWith('.docx')) {
                            const arrayBuf = await file.arrayBuffer();
                            const resMam = await mammoth.extractRawText({ arrayBuffer: arrayBuf });
                            extractedText = resMam.value;
                        } else {
                            extractedText = await file.text();
                        }
                    } catch (err) {
                        showError(`${txtErrorLectura} (${file.name}) - ${err.message}`);
                    }
                    if (extractedText.trim() !== '') {
                        window.chatDocsList.push({ name: file.name, text: extractedText });
                        currentDocumentText = window.chatDocsList.map(d => `[${d.name}]:\n${d.text}`).join("\n\n---\n\n");
                        window.docYaEnviado = false;
                        window.renderizarAdjuntosChat();
                    }
                }
            }
            mainImageInput.value = "";
            return;
        }

        // 3. MODO NORMAL (Imagen Única, Video o Documentos)
        const file = files[0];
        
        // Preparamos variables de idioma recurrentes
        const txtQuitar = (typeof GartyLang !== 'undefined' && GartyLang.btn_quitar) ? GartyLang.btn_quitar : 'Quitar';
        const txtErrorLectura = (typeof GartyLang !== 'undefined' && GartyLang.swal_err_read_file) ? GartyLang.swal_err_read_file : 'Fallo al leer el archivo.';

        if (file.type.startsWith('image/')) {
            const reader = new FileReader();
            reader.onload = (e) => {
                window.currentVideoBase64 = null;
                window.currentVideoMode = 'continue';
                setBaseImageFromDataUrl(e.target.result, file.name);
            };
            reader.readAsDataURL(file);
        } else if (file.type.startsWith('video/')) {
            // 1. Limpieza absoluta y espera asíncrona para guardar el vídeo completo
            window.currentVideoBase64 = null;
            window.currentVideoBase64 = await new Promise((resolve) => {
                const fullReader = new FileReader();
                fullReader.onload = (eVideo) => resolve(eVideo.target.result);
                fullReader.onerror = () => resolve(null);
                fullReader.readAsDataURL(file);
            });

            // 2. Extracción de fotograma y vista previa interactiva para V2V
            if (window.currentVideoBlobUrl) {
                try { URL.revokeObjectURL(window.currentVideoBlobUrl); } catch (e) {}
            }
            const videoURL = URL.createObjectURL(file);
            window.currentVideoBlobUrl = videoURL;
            const videoElement = document.createElement('video'); videoElement.src = videoURL; videoElement.muted = true;

            const renderBadge = () => {
                const canvas = document.createElement('canvas'); canvas.width = videoElement.videoWidth; canvas.height = videoElement.videoHeight;
                canvas.getContext('2d').drawImage(videoElement, 0, 0, canvas.width, canvas.height);
                currentImageBase64 = canvas.toDataURL('image/png'); currentDocumentText = "";

                const vidDur = (Number.isFinite(videoElement.duration) && videoElement.duration > 0) ? videoElement.duration : 0;
                window.currentVideoDuration = vidDur;
                const durStr = vidDur > 0 ? vidDur.toFixed(2) : '0.00';

                const imgPreviewContainer = document.getElementById('imgPreviewContainer');
                const _gl = (k, fb) => (typeof GartyLang !== 'undefined' && GartyLang[k]) ? GartyLang[k] : fb;
                const txtFrameExt    = _gl('msg_frame_extracted', 'Frame extraído:');
                const txtQuitar      = _gl('btn_quitar', 'Quitar');
                const txtVidAccion   = _gl('vid_action_lbl', 'Acción:');
                const txtVidCont     = _gl('vid_mode_continue', '⏭️ Continuar escena');
                const txtVidV2V      = _gl('vid_mode_v2v', '✨ Editar / Mejorar (V2V Denoise)');
                const txtVidGuide    = _gl('vid_mode_guide', '🧩 Guía / Restaurar (LTX IC-LoRA)');
                const txtVidDenLbl   = _gl('vid_v2v_denoise_lbl', 'Fuerza de edición (Denoise)');
                const txtVidDenHint  = _gl('vid_v2v_denoise_hint', '0.25–0.40 pulido sutil · 0.45–0.70 reestilizado (LTX, Wan, Hunyuan)');
                const txtRangeLbl    = _gl('vid_v2v_range_lbl', 'Tramo a procesar (Inicio / Fin)');
                const txtStartLbl    = _gl('vid_v2v_start', 'Inicio (s)');
                const txtEndLbl      = _gl('vid_v2v_end', 'Fin (s)');
                const txtMarkStart   = _gl('vid_v2v_mark_start', 'Usar instante actual como Inicio');
                const txtMarkEnd     = _gl('vid_v2v_mark_end', 'Usar instante actual como Fin');
                const txtResetRange  = _gl('vid_v2v_reset_range', 'Vídeo completo');
                const txtReinsertLbl = _gl('vid_v2v_reinsert_lbl', 'Reinsertar tramo editado en el vídeo original (FFmpeg)');
                const txtReinsertHnt = _gl('vid_v2v_reinsert_hint', 'Conserva intactos el principio, el final y el audio del clip original.');

                const oldVidBadge = document.getElementById('videoBadge'); if (oldVidBadge) oldVidBadge.remove();
                const oldVidControls = document.getElementById('videoModeControls'); if (oldVidControls) oldVidControls.remove();
                const oldMainImgBadge = document.getElementById('mainImgBadge'); if (oldMainImgBadge) oldMainImgBadge.remove();
				window.currentEndFrameBase64 = null;
				window.currentEndFrameName = '';
				const oldEndFrameSlot = document.getElementById('endFrameSlot'); if (oldEndFrameSlot) oldEndFrameSlot.remove();
                const oldVidFrame = document.getElementById('videoFramePreview'); if (oldVidFrame) oldVidFrame.remove();

                window.currentVideoMode = 'continue';

                const visor = document.getElementById('visorEdicionContainer');
                if (visor) visor.style.display = 'none';

                if (imgPreviewContainer) {
                    imgPreviewContainer.insertAdjacentHTML('afterbegin', `
                    <div id="videoBadge" class="badge bg-warning text-dark p-3 mt-2 mb-1 fs-6 w-100 text-start shadow-sm d-flex align-items-center">
                        <span class="text-truncate"><i class="bi bi-film fs-4 me-2"></i> ${txtFrameExt} ${file.name}</span>
                        <i class="bi bi-x-circle ms-auto fs-5 text-dark" style="cursor:pointer;" onclick="clearUploadData(true)" title="${txtQuitar}"></i>
                    </div>
                    <div id="videoModeControls" class="p-2 mb-2 rounded bg-dark border border-warning text-light small">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-warning fw-semibold"><i class="bi bi-sliders me-1"></i>${txtVidAccion}</span>
                            <select id="videoActionModeSelect" class="form-select form-select-sm bg-dark text-light border-secondary w-auto" onchange="window.onVideoActionModeChange(this.value)">
                                <option value="continue" selected>${txtVidCont}</option>
                                <option value="v2v">${txtVidV2V}</option>
                                <option value="v2v_guide">${txtVidGuide}</option>
                            </select>
                        </div>

                        <div id="v2vDenoiseBox" class="mt-2 pt-2 border-top border-secondary" style="display:none;">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="v2vDenoiseRange" class="form-label mb-0 text-info">${txtVidDenLbl}</label>
                                <span id="v2vDenoiseVal" class="badge bg-info text-dark">0.45</span>
                            </div>
                            <input type="range" class="form-range" id="v2vDenoiseRange" min="0.10" max="1.00" step="0.05" value="0.45"
                                   oninput="document.getElementById('v2vDenoiseVal').textContent = parseFloat(this.value).toFixed(2)">
                            <div class="text-muted" style="font-size:0.75rem;">${txtVidDenHint}</div>
                        </div>

                        <div id="v2vRangeBox" class="mt-2 pt-2 border-top border-secondary" style="display:none;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-info fw-semibold"><i class="bi bi-scissors me-1"></i>${txtRangeLbl}</span>
                                <span id="v2vRangeInfo" class="badge bg-dark border border-info text-info">${durStr}s</span>
                            </div>
                            <video id="v2vRangePlayer" src="${videoURL}" controls muted playsinline class="w-100 rounded mb-2" style="max-height: 190px; background: #000; border: 1px solid rgba(13,202,240,0.45);"></video>
                            <div class="row g-2 align-items-end">
                                <div class="col-5">
                                    <label for="v2vStartSec" class="form-label mb-1 text-secondary" style="font-size:0.75rem;">${txtStartLbl}</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="v2vStartSec" class="form-control bg-dark text-light border-secondary" min="0" max="${durStr}" step="0.1" value="0" oninput="window.actualizarResumenRangoV2V()">
                                        <button type="button" class="btn btn-outline-info" onclick="window.marcarTiempoV2V('start')" title="${txtMarkStart}"><i class="bi bi-skip-start-fill"></i></button>
                                    </div>
                                </div>
                                <div class="col-5">
                                    <label for="v2vEndSec" class="form-label mb-1 text-secondary" style="font-size:0.75rem;">${txtEndLbl}</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="v2vEndSec" class="form-control bg-dark text-light border-secondary" min="0" max="${durStr}" step="0.1" value="${durStr}" oninput="window.actualizarResumenRangoV2V()">
                                        <button type="button" class="btn btn-outline-info" onclick="window.marcarTiempoV2V('end')" title="${txtMarkEnd}"><i class="bi bi-skip-end-fill"></i></button>
                                    </div>
                                </div>
                                <div class="col-2 d-grid">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.resetRangoV2V()" title="${txtResetRange}"><i class="bi bi-arrow-counterclockwise"></i></button>
                                </div>
                            </div>
                            <div id="v2vCapWarnBox" class="text-warning mt-1 d-none" style="font-size:0.74rem;">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>${_gl('vid_v2v_cap_warn', 'Excede el tope seguro de VRAM; el motor recortará el final del tramo.')}
                            </div>
                            <div class="form-check form-switch mt-2 pt-2 border-top border-secondary" style="border-color: rgba(255,255,255,0.1) !important;">
                                <input class="form-check-input" type="checkbox" id="v2vReinsertCheck" style="cursor:pointer;">
                                <label class="form-check-label text-light" for="v2vReinsertCheck" style="cursor:pointer;">${txtReinsertLbl}</label>
                                <div class="text-secondary" style="font-size:0.73rem;">${txtReinsertHnt}</div>
                            </div>
                        </div>
                    </div>
                    <img id="videoFramePreview" src="${currentImageBase64}" class="img-fluid rounded shadow-sm mt-1 mb-2" style="max-height: 200px; border: 2px solid #ffc107;">`);
                    imgPreviewContainer.style.display = 'block';
                }

                window.actualizarResumenRangoV2V = () => {
                    const startEl = document.getElementById('v2vStartSec');
                    const endEl   = document.getElementById('v2vEndSec');
                    const infoEl  = document.getElementById('v2vRangeInfo');
                    const warnEl  = document.getElementById('v2vCapWarnBox');
                    if (!startEl || !endEl || !infoEl) return;

                    const maxDur = window.currentVideoDuration || 0;
                    let s = Math.max(0, parseFloat(startEl.value) || 0);
                    let e = Math.max(0, parseFloat(endEl.value) || 0);
                    if (maxDur > 0) {
                        if (s > maxDur) s = maxDur;
                        if (e > maxDur) e = maxDur;
                    }
                    const span = Math.max(0, e - s);
                    const modTxt = (document.getElementById('modelSelector')?.selectedOptions?.[0]?.text || '').toLowerCase();
                    const fpsEst = modTxt.includes('wan') ? 16 : 24;
                    const capEst = (modTxt.includes('wan') || modTxt.includes('hunyuan')) ? 129 : 161;
                    const estFrames = Math.round(span * fpsEst);

                    infoEl.textContent = `${span.toFixed(2)}s (~${estFrames}f)`;
                    const excede = estFrames > capEst;
                    infoEl.classList.toggle('border-warning', excede);
                    infoEl.classList.toggle('text-warning', excede);
                    infoEl.classList.toggle('border-info', !excede);
                    infoEl.classList.toggle('text-info', !excede);
                    if (warnEl) warnEl.classList.toggle('d-none', !excede);
                };

                window.marcarTiempoV2V = (tipo) => {
                    const player  = document.getElementById('v2vRangePlayer');
                    const startEl = document.getElementById('v2vStartSec');
                    const endEl   = document.getElementById('v2vEndSec');
                    if (!player || !startEl || !endEl) return;

                    const t = Number(player.currentTime || 0).toFixed(2);
                    if (tipo === 'start') {
                        startEl.value = t;
                        if (parseFloat(endEl.value) <= parseFloat(t)) {
                            endEl.value = (window.currentVideoDuration || parseFloat(t)).toFixed(2);
                        }
                    } else {
                        endEl.value = t;
                        if (parseFloat(startEl.value) >= parseFloat(t)) {
                            startEl.value = '0.00';
                        }
                    }
                    window.actualizarResumenRangoV2V();
                };

                window.resetRangoV2V = () => {
                    const startEl = document.getElementById('v2vStartSec');
                    const endEl   = document.getElementById('v2vEndSec');
                    if (startEl) startEl.value = '0';
                    if (endEl) endEl.value = (window.currentVideoDuration || 0).toFixed(2);
                    window.actualizarResumenRangoV2V();
                };

                window.onVideoActionModeChange = (val) => {
                    window.currentVideoMode = val || 'continue';
                    const isV2V = (val === 'v2v' || val === 'v2v_guide');
                    const denBox   = document.getElementById('v2vDenoiseBox');
                    const rangeBox = document.getElementById('v2vRangeBox');
                    const thumbImg = document.getElementById('videoFramePreview');
                    const player   = document.getElementById('v2vRangePlayer');

                    if (denBox) denBox.style.display = (val === 'v2v') ? 'block' : 'none';
                    if (rangeBox) rangeBox.style.display = isV2V ? 'block' : 'none';
                    if (thumbImg) thumbImg.style.display = isV2V ? 'none' : 'inline-block';
                    if (!isV2V && player) player.pause();
                    if (isV2V && typeof window.actualizarResumenRangoV2V === 'function') {
                        window.actualizarResumenRangoV2V();
                    }
                };
            };

            videoElement.onloadeddata = () => {
                if (videoElement.duration === Infinity) {
                    videoElement.currentTime = 1e6;
                    videoElement.onseeked = () => {
                        videoElement.currentTime = Math.max(0, videoElement.duration - 0.05);
                        videoElement.onseeked = renderBadge;
                    };
                } else {
                    const dur = videoElement.duration;
                    videoElement.currentTime = (Number.isFinite(dur) && dur > 0) ? Math.max(0, dur - 0.05) : 0;
                    videoElement.onseeked = renderBadge;
                }
            };
            
            // Paracaídas de emergencia por si el navegador rechaza procesar el salto
            setTimeout(() => {
                if (!currentImageBase64 && window.currentVideoBase64) {
                    currentImageBase64 = window.currentVideoBase64;
                    renderBadge();
                }
            }, 3000);
        } else {
            // 1. Primero limpiamos variables y dejamos que la interfaz se actualice
            currentImageBase64 = null; 
            if(typeof clearVideoUpload === 'function') clearVideoUpload();
            updateUIForSelector(document.getElementById('selector').value);

            // 2. AHORA SÍ: Inyectamos el badge del documento y forzamos que sea visible
            const imgPreviewContainer = document.getElementById('imgPreviewContainer');
            if (imgPreviewContainer) {
                // Limpiamos badges previos por si acaso
                const oldImg = document.getElementById('chatImgBadge'); if (oldImg) oldImg.remove();
                const oldDoc = document.getElementById('chatDocBadge'); if (oldDoc) oldDoc.remove();
                const oldVidBadge2 = document.getElementById('videoBadge'); if (oldVidBadge2) oldVidBadge2.remove();
                const oldMainImgBadge2 = document.getElementById('mainImgBadge'); if (oldMainImgBadge2) oldMainImgBadge2.remove();
                
                const txtDocAdjunto = (typeof GartyLang !== 'undefined' && GartyLang.lbl_attached_doc) ? GartyLang.lbl_attached_doc : 'Documento adjunto';
                const txtQuitar = (typeof GartyLang !== 'undefined' && GartyLang.btn_quitar) ? GartyLang.btn_quitar : 'Quitar';
                
                imgPreviewContainer.insertAdjacentHTML('afterbegin', `
                <div id="chatDocBadge" class="badge bg-secondary p-3 mt-2 mb-2 fs-6 w-100 text-start shadow-sm d-flex align-items-center">
                    <i class="bi bi-file-earmark-text fs-4 me-3"></i> 
                    <span class="text-truncate">${txtDocAdjunto}: ${file.name}</span>
                    <i class="bi bi-x-circle ms-auto fs-5 text-light" style="cursor:pointer; z-index: 10;" onclick="clearUploadData(true)" title="${txtQuitar}"></i>
                </div>`);
                
                imgPreviewContainer.style.display = 'block'; 
            }
            // -------------------------------------------------------------
            
            if (file.type === 'application/pdf') {
                const reader = new FileReader();
                reader.onload = async function() {
                    try {
                        const typedarray = new Uint8Array(this.result);
                        const pdfjsLib = window['pdfjs-dist/build/pdf'];
                        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.16.105/pdf.worker.min.js';
                        const pdf = await pdfjsLib.getDocument(typedarray).promise;
                        let text = '';
                        for (let i = 1; i <= pdf.numPages; i++) {
                            const page = await pdf.getPage(i); const content = await page.getTextContent();
                            text += content.items.map(item => item.str).join(' ') + '\n';
                        }
                        currentDocumentText = text;
                    } catch (err) { showError(`${txtErrorLectura} (PDF) - ${err.message}`); }
                };
                reader.readAsArrayBuffer(file);
            } else if (file.name.endsWith('.docx')) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    mammoth.extractRawText({arrayBuffer: event.target.result}).then(function(result) { currentDocumentText = result.value; }).catch(function(err) { showError(`${txtErrorLectura} (DOCX)`); });
                };
                reader.readAsArrayBuffer(file);
            } else {
                const reader = new FileReader(); reader.onload = function() { currentDocumentText = this.result; }; reader.readAsText(file);
            }
        }
    };
}

// --- BARRA DE PROGRESO ---
let progressInterval = null;
let stopProgressTimeout = null;

function startProgressBar(estimatedSeconds) {
    if (stopProgressTimeout) {
        clearTimeout(stopProgressTimeout);
        stopProgressTimeout = null;
    }
    const pContainer = document.getElementById('progressContainer');
    const pBar = document.getElementById('progressBar');
    const pText = document.getElementById('progressPercent');
    if (!pContainer) return;

    pContainer.classList.remove('d-none');
    pContainer.style.display = 'block';

    if (pBar) {
        // Guardamos la clase morada original de index.php la primera vez y la restauramos siempre
        if (!pBar.dataset.origClass) {
            pBar.dataset.origClass = pBar.className;
        } else {
            pBar.className = pBar.dataset.origClass;
        }
        pBar.style.width = '0%';
    }
    if (pText) pText.innerText = '0%';

    let currentPercent = 0;
    const intervalMs = 200;
    const increment = 100 / ((estimatedSeconds * 1000) / intervalMs);
    clearInterval(progressInterval);
    progressInterval = setInterval(() => {
        currentPercent += increment;
        if (currentPercent > 95) currentPercent = 95;
        if (pBar) pBar.style.width = currentPercent + '%';
        if (pText) pText.innerText = Math.round(currentPercent) + '%';
    }, intervalMs);
}

function stopProgressBar() {
    clearInterval(progressInterval);
    progressInterval = null;
    if (stopProgressTimeout) {
        clearTimeout(stopProgressTimeout);
        stopProgressTimeout = null;
    }
    const pBar = document.getElementById('progressBar');
    const pText = document.getElementById('progressPercent');
    if (pBar) pBar.style.width = '100%';
    if (pText) pText.innerText = '100%';

    stopProgressTimeout = setTimeout(() => {
        stopProgressTimeout = null;
        // 🛡️ Si mientras tanto ha arrancado otro render o sigue el Bucle/Batch activo, NO ocultamos la barra
        if ((window.activeRadars && Object.keys(window.activeRadars).length > 0) || window.bucleInfinitoActivo || window.loteBatchActivo) {
            return;
        }
        const pc = document.getElementById('progressContainer');
        if (pc) {
            pc.classList.add('d-none');
            pc.style.removeProperty('display');
        }
        if (pBar) pBar.style.width = '0%';
    }, 1000);
}

// ==============================================================================
// --- DICCIONARIO REACTIVO DE ESTADOS UI ---
// ==============================================================================
const UI_CONFIG = {
	'[SD15]': {
        modoDirecto: true, formato: true, separador: true, wildcards: true, embeddings: true, estudio: false,
        placeholder: 'img', btnAudio: false, uploadType: 'base', gpuDirectMode: 'render',
        translateMode: 'prompt', internet: false, arqBtnMode: 'prompt', llmModel: false,
        modelBlock: true, swapCols: false, resolucion: true, estilos: true, multiInput: true,
        preset: true, proTools: true, chat: false, surpriseAmp: true, autoArch: false,
        lora: true, cnAdetailer: true, reactor: true, ipa: true, ipaType: 'normal',
        denoiseBatch: true, batch: true, advBlock: true, videoSpecific: false, staticGraphic: true,
        hiresRembgDdcolor: true, rembg: true, icLight: true, showNegativePrompt: true
    },
    '[SDXL]': {
        modoDirecto: true, formato: true, separador: true, wildcards: true, embeddings: true, estudio: false,	
        placeholder: 'img', btnAudio: false, uploadType: 'base', gpuDirectMode: 'render',
        translateMode: 'prompt', internet: false, arqBtnMode: 'prompt', llmModel: false,
        modelBlock: true, swapCols: false, resolucion: true, estilos: true, multiInput: true,
        preset: true, proTools: true, chat: false, surpriseAmp: true, autoArch: false,
        lora: true, cnAdetailer: true, reactor: true, ipa: true, ipaType: 'normal',
        denoiseBatch: true, batch: true, advBlock: true, videoSpecific: false, staticGraphic: true,
        hiresRembgDdcolor: true, rembg: true, icLight: false, showNegativePrompt: true
    },
    '[NATURAL_IMAGE]': {
        modoDirecto: true, formato: true, separador: true, wildcards: true, embeddings: true, estudio: false,
        placeholder: 'img', btnAudio: false, uploadType: 'base', gpuDirectMode: 'render',
        translateMode: 'prompt', internet: false, arqBtnMode: 'prompt', llmModel: false,
        modelBlock: true, swapCols: false, resolucion: true, estilos: true, multiInput: true,
        preset: true, proTools: true, chat: false, surpriseAmp: true, autoArch: false,
        lora: true, cnAdetailer: true, reactor: true, ipa: true, ipaType: 'redux',
        denoiseBatch: true, batch: true, advBlock: true, videoSpecific: false, staticGraphic: true,
        hiresRembgDdcolor: true, rembg: true, icLight: false, showNegativePrompt: true
    },
    '[VIDEO]': {
        modoDirecto: true, formato: false, separador: true, wildcards: true, embeddings: true, estudio: true,
        placeholder: 'img', btnAudio: true, uploadType: 'base', gpuDirectMode: 'video',
        translateMode: 'video', internet: false, arqBtnMode: 'video', llmModel: false,
        modelBlock: true, swapCols: false, resolucion: false, estilos: true, multiInput: true,
        preset: true, proTools: true, chat: false, surpriseAmp: true, autoArch: false,
        lora: true, cnAdetailer: false, reactor: true, ipa: false, ipaType: 'normal',
        denoiseBatch: false, batch: true, advBlock: true, videoSpecific: true, staticGraphic: true,
        hiresRembgDdcolor: false, rembg: true, icLight: false, showNegativePrompt: true
    },
    '[CHAT]': {
        modoDirecto: false, formato: false, separador: false, wildcards: false, embeddings: false, estudio: false,
        placeholder: 'chat', btnAudio: false, uploadType: 'chat', gpuDirectMode: 'hidden',
        translateMode: 'hidden', internet: true, arqBtnMode: 'prompt', llmModel: true,
        modelBlock: true, swapCols: true, resolucion: true, estilos: false, multiInput: false,
        preset: 'avanzado_only', proTools: false, chat: true, surpriseAmp: false, autoArch: true,
        lora: true, cnAdetailer: false, reactor: false, ipa: false, ipaType: 'normal',
        denoiseBatch: false, batch: false, advBlock: false, videoSpecific: false, staticGraphic: false,
        hiresRembgDdcolor: false, rembg: false, icLight: false, showNegativePrompt: false
    }
};

// --- ACTUALIZACIÓN DE UI SEGÚN SELECTOR (Refactorizado Reactivo - Conservando DOM Nativo) ---
function updateUIForSelector(sel) {
    const cfg = UI_CONFIG[sel] || UI_CONFIG['[SDXL]']; // Carga las reglas exactas
    const modoDirectoToggle = document.getElementById('modoDirectoToggle');
    const isDirectMode = modoDirectoToggle ? modoDirectoToggle.checked : false;

    // 1. MODO DIRECTO WRAPPER
    const modoDirectoWrapper = document.getElementById('modoDirectoWrapper');
    if (modoDirectoWrapper) {
        modoDirectoWrapper.style.display = cfg.modoDirecto ? 'block' : 'none';
    }
    if (modoDirectoToggle && modoDirectoToggle.checked && sel === '[CHAT]') {
        modoDirectoToggle.checked = false;
        if(typeof window.toggleModoIngreso === 'function') { window.toggleModoIngreso(); return; }
    }

    // 2. BLOQUES SIMPLES
    const formatoBlock = document.getElementById('formatoImagenBlock');
    if (formatoBlock) formatoBlock.style.display = cfg.formato ? 'block' : 'none';

    const separador = document.getElementById('separadorBotones');
    if (separador) separador.style.display = cfg.separador ? 'block' : 'none';

    // 3. TEXTOS Y WILDCARDS
    const btnUpload = document.getElementById('uploadBtn'); const btnGaleria = document.getElementById('btnCargarGaleria');
    const descInput = document.getElementById('descripcion'); const btnWildcards = document.getElementById('btnWildcards');
    const btnEmbeddings = document.getElementById('btnEmbeddings'); // El nuevo botón
    const btnAudio = document.getElementById('audioUploadBtn'); const lblIdea = document.getElementById('lblIdea');

    if (descInput) { descInput.hidden = false; descInput.classList.remove('d-none'); descInput.style.removeProperty('display'); }
    
    if (btnWildcards) {
        if (!cfg.wildcards) { btnWildcards.hidden = true; btnWildcards.classList.add('d-none'); } 
        else { btnWildcards.hidden = false; btnWildcards.classList.remove('d-none'); btnWildcards.style.removeProperty('display'); }
    }
    
    // Ahora leemos su propia regla explícita: cfg.embeddings
    if (btnEmbeddings) {
        if (!cfg.embeddings) { btnEmbeddings.hidden = true; btnEmbeddings.classList.add('d-none'); } 
        else { btnEmbeddings.hidden = false; btnEmbeddings.classList.remove('d-none'); btnEmbeddings.style.removeProperty('display'); }
    }
    
	const btnCast = document.getElementById('btnCast');
	if (btnCast) {
		if (!cfg.wildcards) { btnCast.hidden = true; btnCast.classList.add('d-none'); }
		else { btnCast.hidden = false; btnCast.classList.remove('d-none'); btnCast.style.removeProperty('display'); }
	}
	
	const btnEstudio = document.getElementById('btnEstudio');
    if (btnEstudio) {
            if (!cfg.estudio) { btnEstudio.hidden = true; btnEstudio.classList.add('d-none'); }
            else { btnEstudio.hidden = false; btnEstudio.classList.remove('d-none'); btnEstudio.style.removeProperty('display'); }
    }
	
    if (lblIdea) lblIdea.innerHTML = typeof GartyLang !== 'undefined' ? GartyLang.tit_idea : 'Idea Inicial';
    if (descInput) descInput.placeholder = cfg.placeholder === 'chat' ? (typeof GartyLang !== 'undefined' ? GartyLang.txt_xat_mensaje : 'Escribe un mensaje...') : (typeof GartyLang !== 'undefined' ? GartyLang.txt_arrast_png : 'Arrastra un PNG...');
    if (btnGaleria) btnGaleria.classList.remove('d-none');

    if (btnAudio) btnAudio.classList.toggle('d-none', !cfg.btnAudio);

    // 4. BOTÓN UPLOAD Y CARPETA BATCH
    const btnBatchFolder = document.getElementById('btnBatchFolder');
    const inpFile = document.getElementById('imageInput');

    if (cfg.uploadType === 'chat' || sel === '[CHAT]') {
        if (btnUpload) { 
            btnUpload.classList.remove('d-none'); 
            btnUpload.innerHTML = '<i class="bi bi-paperclip"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.btn_subiranalisis : 'Subir'); 
        }
        // En modo Chat permitimos siempre seleccionar varios archivos/imágenes a la vez
        if (inpFile) inpFile.setAttribute('multiple', 'multiple');

        // Ocultamos fulminantemente "Carpeta Batch" en modo Chat
        if (btnBatchFolder) {
            btnBatchFolder.hidden = true;
            btnBatchFolder.classList.add('d-none');
            btnBatchFolder.style.setProperty('display', 'none', 'important');
        }
    } else {
        // En modos gráficos solo es multiple si el switch multiInputToggle está encendido
        const isMultiOn = document.getElementById('multiInputToggle')?.checked;
        if (inpFile) {
            if (isMultiOn) inpFile.setAttribute('multiple', 'multiple');
            else inpFile.removeAttribute('multiple');
        }

        if (btnUpload) {
            if (!isAvanzado) btnUpload.classList.add('d-none');
            else { 
                btnUpload.classList.remove('d-none'); 
                btnUpload.innerHTML = '<i class="bi bi-image"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.btn_subirbase : 'Subir Base'); 
            }
        }

        // En los modos gráficos estáticos lo restauramos (ocultándolo también en Vídeo)
        if (btnBatchFolder) {
            const esModoVideo = Boolean(cfg.videoSpecific || cfg.gpuDirectMode === 'video' || cfg.arqBtnMode === 'video');
            if (!isAvanzado || esModoVideo) {
                btnBatchFolder.hidden = true;
                btnBatchFolder.classList.add('d-none');
                btnBatchFolder.style.setProperty('display', 'none', 'important');
            } else {
                btnBatchFolder.hidden = false;
                btnBatchFolder.classList.remove('d-none');
                btnBatchFolder.style.removeProperty('display');
            }
        }
    }

    // 5. RENDER GPU Y TRADUCTOR
    const gpuDirectBtn = document.getElementById('gpuDirectBtn');
    const translateToggleBlock = document.getElementById('translateToggleBlock'); const translateLabel = document.querySelector('label[for="autoTranslateToggle"]');
    const autoTranslateToggle = document.getElementById('autoTranslateToggle');
    const internetToggleBlock = document.getElementById('internetToggleBlock');

    if (gpuDirectBtn) {
        if (cfg.gpuDirectMode === 'hidden') { 
            gpuDirectBtn.classList.add('d-none');
            if (translateToggleBlock) { translateToggleBlock.classList.remove('d-flex'); translateToggleBlock.classList.add('d-none'); translateToggleBlock.style.setProperty('display', 'none', 'important'); }
            if (autoTranslateToggle) autoTranslateToggle.checked = false; 
        } else if (cfg.gpuDirectMode === 'video') {
            gpuDirectBtn.classList.remove('d-none');
            if (translateToggleBlock) { translateToggleBlock.classList.remove('d-none'); translateToggleBlock.classList.add('d-flex'); translateToggleBlock.style.setProperty('display', 'flex', 'important'); }
            if (translateLabel) translateLabel.innerHTML = '<i class="bi bi-translate"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.ctrl_auto_trad3 : 'Auto-traducir Vídeo');
            gpuDirectBtn.innerHTML = '<i class="bi bi-film"></i> ' + (typeof GartyLang !== 'undefined' && GartyLang.btn_video_directo ? GartyLang.btn_video_directo : 'Vídeo Directo');
        } else {
            gpuDirectBtn.classList.remove('d-none');
            if (translateToggleBlock) { translateToggleBlock.classList.remove('d-none'); translateToggleBlock.classList.add('d-flex'); translateToggleBlock.style.setProperty('display', 'flex', 'important'); }
            if (translateLabel) translateLabel.innerHTML = '<i class="bi bi-translate"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.ctrl_auto_trad2 : 'Auto-traducir Prompt');
            gpuDirectBtn.innerHTML = '<i class="bi bi-lightning-fill"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.btn_renderizar : 'Renderizar');
        }

        if (internetToggleBlock) {
            if (cfg.internet) {
                internetToggleBlock.classList.remove('d-none'); internetToggleBlock.classList.add('d-flex'); internetToggleBlock.style.setProperty('display', 'flex', 'important');
            } else {
                internetToggleBlock.classList.remove('d-flex'); internetToggleBlock.classList.add('d-none'); internetToggleBlock.style.setProperty('display', 'none', 'important');
            }
        }
    }

    const gpuArquitectoBtn = document.getElementById('gpuArquitectoBtn');
    if (gpuArquitectoBtn) {
        if (cfg.arqBtnMode === 'video') { gpuArquitectoBtn.innerHTML = '<i class="bi bi-film"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.btn_render_video : 'Vídeo'); gpuArquitectoBtn.className = 'btn w-100 py-2 text-dark fw-bold shadow btn-warning'; } 
        else { gpuArquitectoBtn.innerHTML = '<i class="bi bi-gpu-card"></i> ' + (typeof GartyLang !== 'undefined' ? GartyLang.btn_rendprompt : 'Arquitecto'); gpuArquitectoBtn.className = 'btn btn-gpu w-100 py-2 text-white fw-bold shadow'; }
    }

    // 6. COLUMNAS DE MODELOS Y ORDENAMIENTO (Mantiene el insertBefore exacto del original)
    const llmModelBlock = document.getElementById('llmModelBlock'); if (llmModelBlock) llmModelBlock.style.display = cfg.llmModel ? 'block' : 'none';
    const modelBlock = document.getElementById('modelBlock'); if (modelBlock) modelBlock.style.display = cfg.modelBlock ? 'block' : 'none';
    
    if (llmModelBlock && modelBlock) {
        const colLlm = llmModelBlock.closest('[class*="col-"]') || llmModelBlock;
        const colModel = modelBlock.closest('[class*="col-"]') || modelBlock;
        
        if (cfg.swapCols) {
            if (colModel.parentNode) colModel.parentNode.insertBefore(colLlm, colModel);
        } else {
            if (colLlm.parentNode) colLlm.parentNode.insertBefore(colModel, colLlm);
        }
    }
    
    // 7. BLOQUES CENTRALES (Resolución, Estilos, Multicarga, Presets)
    const propBlock = document.getElementById('proporcionIndependienteBlock');
    const manualResBlock = document.getElementById('manualResBoxesBlock');
    if (propBlock) propBlock.style.display = cfg.resolucion ? 'block' : 'none';
    if (manualResBlock) manualResBlock.style.display = cfg.resolucion ? 'block' : 'none';
    
    const estilosContainer = document.getElementById('estilosContainer'); if (estilosContainer) estilosContainer.style.display = cfg.estilos ? 'block' : 'none';
    
    const multiInputWrapper = document.getElementById('multiInputWrapper');
    if (multiInputWrapper) {
        if (cfg.multiInput) {
            multiInputWrapper.style.setProperty('display', 'flex', 'important');
        } else {
            multiInputWrapper.style.setProperty('display', 'none', 'important');
            const multiToggle = document.getElementById('multiInputToggle');
            if (multiToggle && multiToggle.checked) {
                multiToggle.checked = false;
                if (typeof window.renderizarBandeja === 'function') { window.bandejaArchivos = []; window.renderizarBandeja(); }
            }
        }
    }

    const presetBlock = document.getElementById('presetBlock');
    if (presetBlock) { 
        if (cfg.preset === true) presetBlock.style.display = 'block'; 
        else if (cfg.preset === 'avanzado_only' && isAvanzado) presetBlock.style.display = 'block'; 
        else presetBlock.style.display = 'none'; 
    }
    
    const proToolsBlock = document.getElementById('accordionProTools') || document.getElementById('proToolsContainer')?.parentElement;
    if (proToolsBlock) { proToolsBlock.style.display = (cfg.proTools && isAvanzado) ? 'block' : 'none'; }

    // 8. CHAT & BOTONES ACCESORIOS
    const chatView = document.getElementById('chatView'); if (chatView) chatView.classList.toggle('d-none', !cfg.chat);
    const chatRoleBlock = document.getElementById('chatRoleBlock'); if (chatRoleBlock) chatRoleBlock.style.display = cfg.chat ? 'block' : 'none';
    
    const surpriseBtn = document.getElementById('surpriseBtn'); 
    const autoArchBtn = document.getElementById('autoArchitectBtn');
    const amplifyBtnTop = document.getElementById('amplifyBtn'); 

    if (surpriseBtn) surpriseBtn.classList.toggle('d-none', !cfg.surpriseAmp);
    if (amplifyBtnTop) amplifyBtnTop.classList.toggle('d-none', !cfg.surpriseAmp); 
    if (autoArchBtn) autoArchBtn.classList.toggle('d-none', !cfg.autoArch);
                                        
    const loraContainer = document.getElementById('loraContainer'); if (loraContainer) loraContainer.style.display = cfg.lora ? 'block' : 'none';

    // 9. HERRAMIENTAS AVANZADAS INDIVIDUALES
    ['controlNet', 'adetailer'].forEach(id => {
        const block = document.getElementById(id + 'Block'); const toggle = document.getElementById(id + 'Toggle') || document.getElementById(id);
        if (block) {
            if (cfg.cnAdetailer && isAvanzado) block.style.display = 'block';
            else { block.style.display = 'none'; if(toggle) toggle.checked = false; }
        }
    });

    const reactorBlock = document.getElementById('reactorBlock'); const reactorToggle = document.getElementById('reactorToggle');
    if (reactorBlock) {
        if (cfg.reactor && isAvanzado) reactorBlock.style.display = 'block';
        else { reactorBlock.style.display = 'none'; if(reactorToggle) reactorToggle.checked = false; }
    }

    const ipaBlock = document.getElementById('ipAdapterBlock');
    const ipaToggle = document.getElementById('ipAdapterToggle');
    if (ipaBlock) {
        if (cfg.ipa) {
            ipaBlock.style.display = 'block';
        } else {
            ipaBlock.style.display = 'none';
            if (ipaToggle) {
                ipaToggle.checked = false;
                if (typeof toggleIpAdapterUI === 'function') toggleIpAdapterUI();
            }
        }
    }
    if (typeof window.actualizarUxHerramientasDiT === 'function') {
        window.actualizarUxHerramientasDiT();
    }
    const denoiseBlock = document.getElementById('denoiseBlock'); if (denoiseBlock) denoiseBlock.style.display = cfg.denoiseBatch ? 'block' : 'none';
    const globalDenoiseBlock = document.getElementById('globalDenoiseBlock'); if (globalDenoiseBlock) globalDenoiseBlock.style.display = cfg.denoiseBatch ? 'block' : 'none';
    const batchBlock = document.getElementById('batchSize') ? document.getElementById('batchBlock') : null; if (batchBlock) batchBlock.style.display = cfg.batch ? 'block' : 'none';
    
    const advBlock = document.getElementById('advancedSettingsBlock');
    if (advBlock) {
        const framesBlock = document.getElementById('videoFramesBlock'); 
        if (framesBlock) framesBlock.style.display = cfg.videoSpecific ? 'block' : 'none';
        
        if (cfg.advBlock && isAvanzado) { advBlock.style.display = 'block'; } 
        else { advBlock.style.display = 'none'; }
    }

    const imgPreviewContainer = document.getElementById('imgPreviewContainer');
    const currentImgBase64 = typeof currentImageBase64 !== 'undefined' ? currentImageBase64 : null; 
    const hasImage = imgPreviewContainer && imgPreviewContainer.style.display === 'block' && currentImgBase64 !== null;
    
    const videoOptimizeBlock = document.getElementById('videoOptimizeBlock'); if (videoOptimizeBlock) videoOptimizeBlock.style.display = cfg.videoSpecific ? 'block' : 'none';
    
    const canEdit = cfg.staticGraphic && isAvanzado;
    
    const inpaintToolbar = document.getElementById('inpaintToolbar');
    const maskCanvas = document.getElementById('maskCanvas');
    const editToolsOn = Boolean(document.getElementById('editToolsToggle')?.checked);
    if (inpaintToolbar) inpaintToolbar.style.display = (canEdit && hasImage) ? 'flex' : 'none';
    if (maskCanvas) maskCanvas.style.display = (canEdit && hasImage && editToolsOn) ? 'block' : 'none';
    
    const hiresBlock = document.getElementById('hiresBlock');
    if (hiresBlock) {
        if (cfg.hiresRembgDdcolor && isAvanzado) hiresBlock.style.display = 'block';
        else { hiresBlock.style.display = 'none'; const hiresToggle = document.getElementById('hiresToggle'); if (hiresToggle) hiresToggle.checked = false; }
    }
	
	if (typeof window.sincronizarPanelSeedVR2 === 'function') window.sincronizarPanelSeedVR2();
    
    const rembgBlock = document.getElementById('rembgBlock');
    if (rembgBlock) {
        if (cfg.rembg && isAvanzado) {
            rembgBlock.style.display = 'block';
            if (typeof window.actualizarUxRembg === 'function') window.actualizarUxRembg();
        } else {
            rembgBlock.style.display = 'none';
            const rembgToggle = document.getElementById('rembgToggle');
            if (rembgToggle) rembgToggle.checked = false;
        }
    }
    
    const ddcolorBlock = document.getElementById('ddcolorBlock');
    if (ddcolorBlock) {
        if (cfg.hiresRembgDdcolor && isAvanzado) ddcolorBlock.style.display = 'block';
        else { 
            ddcolorBlock.style.display = 'none'; 
            const toggleDDColor = document.getElementById('toggleDDColor'); 
            if (toggleDDColor && toggleDDColor.checked) { 
                toggleDDColor.checked = false; 
                toggleDDColor.dispatchEvent(new Event('change')); 
            } 
        }
    }

    const icLightBlock = document.getElementById('icLightBlock');
    if (icLightBlock) {
        if (cfg.icLight && isAvanzado) icLightBlock.style.display = 'block';
        else { 
            icLightBlock.style.display = 'none'; 
            const toggleIcLight = document.getElementById('iclight_enabled'); 
            if (toggleIcLight && toggleIcLight.checked) { toggleIcLight.checked = false; if(typeof toggleIcLightUI === 'function') toggleIcLightUI(); } 
        }
    }

    const submitBtn = document.getElementById('submitBtn');
    if (submitBtn) { submitBtn.innerText = (sel === '[CHAT]' ? (typeof GartyLang !== 'undefined' ? GartyLang.btn_envimensaje : 'Enviar') : (typeof GartyLang !== 'undefined' ? GartyLang.btn_arquitecto : 'Arquitecto')); }

    // 10. BLOQUEO MODO DIRECTO (Blindaje Total)
    if (isDirectMode) {
        const btnArq = document.getElementById('submitBtn'); if (btnArq) btnArq.style.setProperty('display', 'none', 'important');
        const btnAmp = document.getElementById('amplifyBtn'); if (btnAmp) btnAmp.style.setProperty('display', 'none', 'important');
        
		const btnSur = document.getElementById('surpriseBtn');
		if (btnSur) {
			if (sel === '[CHAT]') btnSur.style.setProperty('display', 'none', 'important');
			else btnSur.style.removeProperty('display');
		}
		
		const translateToggle = document.getElementById('translateToggleBlock'); if (translateToggle) translateToggle.style.setProperty('display', 'none', 'important');
        const contenedorIdea = document.getElementById('contenedorIdea'); if (contenedorIdea) contenedorIdea.classList.add('d-none');
        const btnGpu = document.getElementById('gpuDirectBtn');

        if (sel === '[CHAT]') {
            if (btnGpu) { btnGpu.classList.add('d-none'); btnGpu.style.setProperty('display', 'none', 'important'); }
        } else {
            if (btnGpu) { btnGpu.classList.remove('d-none'); btnGpu.style.setProperty('display', 'inline-block', 'important'); }
        }

        const pArea = document.getElementById('promptArea'); const nArea = document.getElementById('negativeArea');
        const rArea = document.getElementById('results');
        if (rArea) rArea.classList.remove('d-none');
        
        if (pArea) pArea.classList.remove('d-none');
        if (nArea) {
            if (cfg.showNegativePrompt) { nArea.classList.remove('d-none'); } 
            else { nArea.classList.add('d-none'); }
        }
    } else {
        const btnArq = document.getElementById('submitBtn'); if(btnArq) btnArq.style.removeProperty('display');
        const btnAmp = document.getElementById('amplifyBtn'); if(btnAmp) btnAmp.style.removeProperty('display');
        const btnSur = document.getElementById('surpriseBtn'); if(btnSur) btnSur.style.removeProperty('display');
        const btnGpu = document.getElementById('gpuDirectBtn'); if(btnGpu) btnGpu.style.removeProperty('display');
        const translateToggle = document.getElementById('translateToggleBlock'); if(translateToggle) translateToggle.style.removeProperty('display');
        const contenedorIdea = document.getElementById('contenedorIdea'); if(contenedorIdea) contenedorIdea.classList.remove('d-none');
    }
    
    // 11. TIMEOUTS DE RESTAURACIÓN INTELIGENTES
    setTimeout(() => {
        const checkPureMode = (toggleId, blockId, toggleFunc) => {
            const toggle = document.getElementById(toggleId);
            const block = document.getElementById(blockId);
            if (toggle && typeof toggleFunc === 'function') {
                // Si el panel padre está oculto (ej. al cambiar a Chat), apagamos el modo puro y restauramos la UI
                if (block && block.style.display === 'none') {
                    if (toggle.checked) { 
                        toggle.checked = false; 
                        toggleFunc(false); 
                    }
                } else if (toggle.checked) {
                    toggleFunc(true);
                }
            }
        };

        checkPureMode('pureDDColorToggle', 'ddcolorBlock', typeof toggleDDColorPuro !== 'undefined' ? toggleDDColorPuro : null);
        checkPureMode('pureRembgToggle', 'rembgBlock', typeof toggleRembgPuro !== 'undefined' ? toggleRembgPuro : null);
        checkPureMode('pureFaceSwapToggle', 'reactorBlock', typeof toggleFaceSwapPuro !== 'undefined' ? toggleFaceSwapPuro : null);
        checkPureMode('pureAdetailerToggle', 'adetailerBlock', typeof toggleAdetailerPuro !== 'undefined' ? toggleAdetailerPuro : null);
		checkPureMode('pureUpscaleToggle', 'hiresBlock', typeof toggleUpscalePuro !== 'undefined' ? toggleUpscalePuro : null);
		
        setTimeout(() => {
            if (window.loteBatchActivo || window.bucleInfinitoActivo) {
                const btnD = document.getElementById('gpuDirectBtn');
                const btnA = document.getElementById('gpuArquitectoBtn');
                const activeBtn = (btnD && !btnD.classList.contains('d-none')) ? btnD : btnA;
                if (activeBtn) {
                    const txt = window.loteBatchActivo 
                        ? (typeof GartyLang !== 'undefined' && GartyLang.btn_stop_batch ? GartyLang.btn_stop_batch : 'DETENER BATCH') 
                        : (typeof GartyLang !== 'undefined' && GartyLang.btn_stop_inf ? GartyLang.btn_stop_inf : 'DETENER BUCLE ∞');
                    activeBtn.innerHTML = '<i class="bi bi-stop-circle-fill"></i> ' + txt;
                    
                    // Solo cambiamos el color, respetando el tamaño y la barra original
                    activeBtn.classList.replace('btn-gpu', 'btn-danger');
                    activeBtn.classList.replace('btn-primary', 'btn-danger');
                    activeBtn.classList.replace('btn-success', 'btn-danger');
                    activeBtn.classList.replace('btn-warning', 'btn-danger');
                    activeBtn.classList.remove('text-dark', 'text-white');
                    activeBtn.classList.add('text-light');
                }
            }
        }, 50);
    }, 150);
    
    setTimeout(checkToolbarScroll, 150);
}

function clearResultsUI() {
    const isDirectMode = document.getElementById('modoDirectoToggle') && document.getElementById('modoDirectoToggle').checked;

    const results = document.getElementById('results'); 
    if(results && !isDirectMode) results.classList.add('d-none');
    
    const descArea = document.getElementById('descriptionArea'); if(descArea) descArea.classList.add('d-none'); 
    const promptArea = document.getElementById('promptArea'); if(promptArea && !isDirectMode) promptArea.classList.add('d-none');
    const negArea = document.getElementById('negativeArea'); if(negArea && !isDirectMode) negArea.classList.add('d-none');
    const llmAct = document.getElementById('llmActionArea'); if(llmAct) llmAct.classList.add('d-none');
    const imgRes = document.getElementById('imageResult'); if(imgRes) imgRes.innerHTML = ""; 
    const llmRes = document.getElementById('llmResponse'); if(llmRes) llmRes.classList.add('d-none');
    const arqAct = document.getElementById('arquitectoActionArea'); if(arqAct) arqAct.classList.add('d-none');
    
    // Limpiamos contenido
    const posContent = document.getElementById('posContent'); if(posContent) posContent.innerText = "";
    const negContent = document.getElementById('negContent'); if(negContent) negContent.innerText = "";
    
    currentPromptId = 0; lastGeneratedPrompt = { pos: "", neg: "" }; 
    currentSessionFingerprint = ""; // Reset de huella al limpiar la pantalla 
    
    // Solo recarga toda la interfaz si NO estamos en modo directo
    if (!isDirectMode) updateUIForSelector(document.getElementById('selector').value);
}

const mainSelector = document.getElementById('selector');
if (mainSelector) {
    mainSelector.addEventListener('change', async (e) => {
        document.getElementById('descripcion').value = ""; 
        const imageInput = document.getElementById('imageInput'); if(imageInput) imageInput.value = ""; 
        if(typeof clearAudio === 'function') clearAudio(); 
        document.getElementById('imgPreviewContainer').style.display = 'none'; currentDocumentText = ""; currentImageBase64 = null;
		window.currentEndFrameBase64 = null; window.currentEndFrameName = '';
		const endSlotCat = document.getElementById('endFrameSlot'); if (endSlotCat) endSlotCat.remove();
        
        // Limpiar la bandeja al cambiar de categoría
        if (typeof window.renderizarBandeja === 'function') {
            window.bandejaArchivos = [];
            window.renderizarBandeja();
        }

        clearResultsUI();
        if (typeof updateModelFilter === 'function') await updateModelFilter(e.target.value); 
        if (typeof updateLoraFilter === 'function') updateLoraFilter(e.target.value);
        updateUIForSelector(e.target.value);
        
        document.querySelectorAll('.lora-l-box').forEach(box => { box.style.display = (e.target.value === '[VIDEO]') ? 'block' : 'none'; });
        
        if (e.target.value === '[CHAT]') {
            const cajaIdea = document.getElementById('descriptionContent');
            if (cajaIdea) cajaIdea.innerText = '';
        } else {
            const modelSel = document.getElementById('modelSelector');
            if (modelSel && modelSel.options.length > 0) {
                modelSel.dispatchEvent(new Event('change'));
            }
        }
    });
}

// --- PRESETS STYLES Y PROMPTS ---
function applyPresetToPrompts(pos, neg, presetVal) {
    if (!presetVal || typeof window.stylePresets === 'undefined' || !window.stylePresets[presetVal]) { return { pos: pos || "", neg: neg || "" }; }
    const preset = window.stylePresets[presetVal];
    let newPos = (pos || "").trim(); let newNeg = (neg || "").trim();

    let pPos = (preset.param_map && preset.param_map.prompt) ? preset.param_map.prompt : (preset.prompt_replace || preset.prompt || preset.pos || "");
    if (Array.isArray(pPos)) pPos = pPos.join(", "); else pPos = String(pPos);
    if (pPos.trim()) { if (pPos.match(/\{(prompt|value)\}/i)) { newPos = pPos.replace(/\{(prompt|value)\}/gi, newPos); } else { newPos = newPos ? (newPos + ", " + pPos) : pPos; } }

    let pNeg = (preset.param_map && preset.param_map.negativeprompt) ? preset.param_map.negativeprompt : (preset.negative_prompt || preset.negativeprompt || preset.negative || preset.neg || "");
    if (Array.isArray(pNeg)) pNeg = pNeg.join(", "); else pNeg = String(pNeg);
    if (pNeg.trim()) { if (pNeg.match(/\{(prompt|value)\}/i)) { newNeg = pNeg.replace(/\{(prompt|value)\}/gi, newNeg); } else { newNeg = newNeg ? (newNeg + ", " + pNeg) : pNeg; } }

    newPos = newPos.replace(/,\s*,/g, ', ').replace(/^,\s*/, '').replace(/,\s*$/, '').trim();
    newNeg = newNeg.replace(/,\s*,/g, ', ').replace(/^,\s*/, '').replace(/,\s*$/, '').trim();
    return { pos: newPos, neg: newNeg };
}

window.getPromptsWithPresets = function(basePos, baseNeg) {
    const selects = document.querySelectorAll('.preset-selector');
    let currentPos = basePos || ""; let currentNeg = baseNeg || "";
    if (selects.length > 0) {
        Array.from(selects).forEach(s => {
            if (s.value) { const applied = applyPresetToPrompts(currentPos, currentNeg, s.value); currentPos = applied.pos; currentNeg = applied.neg; }
        });
    }
    return { pos: currentPos, neg: currentNeg };
};

// --- MOTOR CORE DE GENERACIÓN ---
function showError(msg) { 
    SwalDark.fire({ icon: 'error', title: GartyLang.avis_atencio, html: msg, confirmButtonText: GartyLang.btn_entendido, confirmButtonColor: '#d33' }); 
}

function esModeloSeedVR2Activo() {
    const sel = document.getElementById('modelSelector');
    if (!sel || sel.selectedIndex < 0) return false;
    const opt = sel.options[sel.selectedIndex];
    const txt = ((opt.text || '') + ' ' + (opt.dataset?.archivo || '') + ' ' + (opt.value || '')).toLowerCase();
    return txt.includes('seedvr2');
}

window.sincronizarPanelSeedVR2 = function() {
    const esSv2 = esModeloSeedVR2Activo();
    const hiresBlock = document.getElementById('hiresBlock');
    const hiresToggle = document.getElementById('hiresToggle');
    const sv2Toggle = document.getElementById('seedvr2Toggle');
    const upscaleOpts = document.getElementById('upscaleOptions');
    const sv2ColorBox = document.getElementById('seedvr2ColorContainer');
    const sel = document.getElementById('selector')?.value;

    if (!hiresBlock) return;
	
	if (esSv2 && (sel === '[VIDEO]' || sel === '[NATURAL_IMAGE]')) {
        hiresBlock.style.display = 'block';
        hiresBlock.dataset.autoSv2 = '1';

        if (hiresToggle) hiresToggle.checked = true;
        const pureUp = document.getElementById('pureUpscaleToggle');
        if (pureUp && !pureUp.checked) {
            pureUp.checked = true;
            if (typeof toggleUpscalePuro === 'function') toggleUpscalePuro(true);
        }
        if (upscaleOpts) upscaleOpts.classList.remove('d-none');

        if (sv2Toggle) {
            sv2Toggle.checked = true;
            if (typeof toggleSeedVR2 === 'function') toggleSeedVR2();
        } else if (sv2ColorBox) {
            sv2ColorBox.classList.remove('d-none');
        }

        const collapseEl = hiresBlock.closest('.accordion-collapse, .collapse');
        if (collapseEl && !collapseEl.classList.contains('show')) {
            if (typeof bootstrap !== 'undefined' && bootstrap.Collapse) {
                bootstrap.Collapse.getOrCreateInstance(collapseEl, { toggle: false }).show();
            } else {
                collapseEl.classList.add('show');
            }
        } else {
            const proCont = document.getElementById('proToolsContainer');
            if (proCont) {
                proCont.classList.remove('d-none');
                proCont.style.display = 'block';
            }
        }
    } else {
        if (hiresBlock.dataset.autoSv2 === '1') {
            const pureUp = document.getElementById('pureUpscaleToggle');
            if (pureUp && pureUp.checked) {
                pureUp.checked = false;
                if (typeof toggleUpscalePuro === 'function') toggleUpscalePuro(false);
            }
            delete hiresBlock.dataset.autoSv2;
            if (hiresToggle) hiresToggle.checked = false;
            if (upscaleOpts) upscaleOpts.classList.add('d-none');
            if (sv2Toggle) {
                sv2Toggle.checked = false;
                if (typeof syncUpscaleEnginesUI === 'function') syncUpscaleEnginesUI();
            }
        }
        if (sel === '[VIDEO]') {
            hiresBlock.style.display = 'none';
        }
    }
};

function appendUIParametersToFormData(fd, forceSingle = false) {
    // 1. PARÁMETROS VITALES DEL MOTOR (Se envían SIEMPRE, incluso si el panel está oculto en el Chat)
    if(document.getElementById('stepsInput')) fd.append('steps', document.getElementById('stepsInput').value);
    if(document.getElementById('cfgInput')) fd.append('cfg', document.getElementById('cfgInput').value);
    if(document.getElementById('fluxGuidanceInput')) fd.append('flux_guidance', document.getElementById('fluxGuidanceInput').value);
    if(document.getElementById('clipSkipInput')) fd.append('clip_skip', document.getElementById('clipSkipInput').value);
    if(document.getElementById('shiftInput')) fd.append('flow_shift', document.getElementById('shiftInput').value);
    if(document.getElementById('samplerInput')) fd.append('sampler', document.getElementById('samplerInput').value);
    if(document.getElementById('schedulerInput')) fd.append('scheduler', document.getElementById('schedulerInput').value);
    if(document.getElementById('seedInput')) fd.append('seed', document.getElementById('seedInput').value);
    if(document.getElementById('imageFormatInput')) fd.append('image_format', document.getElementById('imageFormatInput').value);

    // 2. AJUSTES EXCLUSIVOS DEL PANEL AVANZADO (Solo se envían si el panel está visible)
    if (document.getElementById('advancedSettingsBlock') && document.getElementById('advancedSettingsBlock').style.display !== 'none') {
        if(document.getElementById('dynThreshToggle')) fd.append('dynamic_thresholding', document.getElementById('dynThreshToggle').checked);
        if(document.getElementById('videoFramesInput')) fd.append('video_frames', document.getElementById('videoFramesInput').value);        
        if(document.getElementById('video_aspect_ratio')) {
            const vW = document.getElementById('vidWidth') ? document.getElementById('vidWidth').value : 832;
            const vH = document.getElementById('vidHeight') ? document.getElementById('vidHeight').value : 480;
            fd.append('video_aspect_ratio', `${vW}x${vH}`);
        }
        if(document.getElementById('videoFpsSelector')) fd.append('video_fps', document.getElementById('videoFpsSelector').value);
        if(document.getElementById('videoFormat')) fd.append('video_format', document.getElementById('videoFormat').value);
    }
    
    // 2. BLOQUE DE LORAS
    if (document.getElementById('loraContainer') && document.getElementById('loraContainer').style.display !== 'none') {
        document.querySelectorAll('.lora-row').forEach(row => {
            const lSelector = row.querySelector('.lora-selector'); const lVal = lSelector ? lSelector.value : null;
            if (lVal) { 
                fd.append('lora_names[]', lVal); 
                fd.append('lora_strengths_high[]', row.querySelector('.lora-strength-high') ? row.querySelector('.lora-strength-high').value : 0.8);
                fd.append('lora_strengths_low[]', row.querySelector('.lora-strength-low') ? row.querySelector('.lora-strength-low').value : 0.8);
            }
        });
    }
	
	// 2.5 BLOQUE DE REFMODS (MINIMAX H3)
    const refmodCont = document.getElementById('refmodContainer');
    const refmodToggle = document.getElementById('refmodToggle');
    if (refmodCont && refmodCont.style.display !== 'none' && refmodToggle && refmodToggle.checked) {
        const retEl = document.getElementById('refmodRetention');
        if (retEl) fd.append('refmod_retention', retEl.value || '1.0');
        document.querySelectorAll('.refmod-row').forEach(row => {
            const rmVal = row.querySelector('.refmod-selector')?.value;
            if (rmVal) {
                fd.append('refmod_names[]', rmVal);
                fd.append('refmod_strengths[]', row.querySelector('.refmod-strength')?.value || '1.0');
                fd.append('refmod_copies[]', row.querySelector('.refmod-copies')?.value || '1');
                fd.append('refmod_components[]', row.querySelector('.refmod-components')?.value || 'All');
            }
        });
    }

    // 3. PARÁMETROS GENERALES Y EXTENSIONES GRÁFICAS
    const wInp = document.getElementById('imgWidth'); const hInp = document.getElementById('imgHeight');
    if (wInp && hInp) { fd.append('width', wInp.value); fd.append('height', hInp.value); }
        
    // Priorizamos el Denoise Global. Al ser gemelos, el valor siempre será el correcto.
    const valDenoise = document.getElementById('globalDenoiseSlider') ? document.getElementById('globalDenoiseSlider').value : (document.getElementById('denoiseSlider') ? document.getElementById('denoiseSlider').value : 0.75);
    fd.append('denoise', valDenoise);
    
	// 👇 NUEVA LÍNEA: Envía a PHP si el panel de edición está activo (1) o no (0)
    const editToggle = document.getElementById('editToolsToggle'); if(editToggle) fd.append('edit_tools_active', editToggle.checked ? '1' : '0');

    const batchSize = document.getElementById('batchSize'); if(batchSize) fd.append('batch_size', batchSize.value);

    // Hires Fix - UPSCALE
    const hiresToggle = document.getElementById('hiresToggle');
    if (hiresToggle && document.getElementById('hiresBlock').style.display !== 'none') {
        fd.append('hires_fix', hiresToggle.checked);
        if (hiresToggle.checked) {
            fd.append('upscale_model', document.getElementById('upscaleModelSelector').value); 
            fd.append('upscale_factor', document.getElementById('upscaleFactor').value);
			
			// 👇 EL ESLABÓN PERDIDO: Capturar la fuerza del redibujado 👇
            const upDenoise = document.getElementById('upscaleDenoise');
            if (upDenoise) fd.append('upscale_denoise', upDenoise.value);
            // 👆 ------------------------------------------------------ 👆
            
			// --- NUEVO: Capturar AuraSR ---
            const auraToggle = document.getElementById('aurasrToggle');
            if (auraToggle && auraToggle.checked) fd.append('aurasr_enabled', 'true');
			// ------------------------------
			
			const sv2Toggle = document.getElementById('seedvr2Toggle');
            if (sv2Toggle && sv2Toggle.checked) fd.append('seedvr2_enabled', 'true');
            const sv2Color = document.getElementById('seedvr2ColorCorrection');
            if (sv2Color) fd.append('seedvr2_color_correction', sv2Color.value);
            
			// Escalado Puro controlado explícitamente por el usuario (o si el modelo principal es SeedVR2)
            const pureUpscaleToggle = document.getElementById('pureUpscaleToggle');
            const esPureUpscale = (pureUpscaleToggle && pureUpscaleToggle.checked) || esModeloSeedVR2Activo();
            fd.append('pure_upscale', esPureUpscale ? 'true' : 'false');
        }
    }
	
	if (esModeloSeedVR2Activo()) {
        const upFactorEl = document.getElementById('upscaleFactor');
        if (upFactorEl && !fd.has('upscale_factor')) fd.append('upscale_factor', upFactorEl.value);
        const sv2ColorEl = document.getElementById('seedvr2ColorCorrection');
        if (sv2ColorEl && !fd.has('seedvr2_color_correction')) fd.append('seedvr2_color_correction', sv2ColorEl.value);
    }

    // Remove Background (WAS + SET)
    const rembgToggle = document.getElementById('rembgToggle');
    if (rembgToggle && document.getElementById('rembgBlock').style.display !== 'none') {
        fd.append('remove_background', rembgToggle.checked);
        if (rembgToggle.checked) {
            const pureRembgToggle = document.getElementById('pureRembgToggle');
            if (pureRembgToggle && pureRembgToggle.checked) fd.append('pure_rembg', 'true');

            const rModel = document.getElementById('rembg_model');
            if (rModel) fd.append('rembg_model', rModel.value);

            const rMode = document.getElementById('rembg_bg_mode');
            if (rMode) fd.append('rembg_bg_mode', rMode.value);

            const rColor = document.getElementById('rembg_bg_color');
            if (rColor) fd.append('rembg_bg_color', rColor.value);

            const rRefine = document.getElementById('rembg_refine_edges');
            if (rRefine) fd.append('rembg_refine_edges', rRefine.checked ? 'true' : 'false');

            const rThresh = document.getElementById('rembg_mask_threshold');
            if (rThresh) fd.append('rembg_mask_threshold', rThresh.value);

            const rBatch = document.getElementById('rembg_batch_size');
            if (rBatch) fd.append('rembg_batch_size', rBatch.value);

            if (rMode && rMode.value === 'image' && window.currentRembgBgBase64) {
                fd.append('rembg_bg_media', window.currentRembgBgBase64);
            }
        }
    }
    
    // DDColor (Coloreado Neural)
    const toggleDDColor = document.getElementById('toggleDDColor');
    if (toggleDDColor && document.getElementById('ddcolorBlock') && document.getElementById('ddcolorBlock').style.display !== 'none') {
        fd.append('ddcolor_enabled', toggleDDColor.checked);
        if (toggleDDColor.checked) {
            const ddModel = document.getElementById('ddcolor_model');
            if (ddModel) fd.append('ddcolor_model', ddModel.value);
            
			// NUEVO: Capturar si es modo puro
            const pureDDColorToggle = document.getElementById('pureDDColorToggle');
            if (pureDDColorToggle && pureDDColorToggle.checked) fd.append('pure_ddcolor', 'true');
        }
    }
    
    // IC-Light (Relighting Neural)
    const toggleIcLight = document.getElementById('iclight_enabled');
    if (toggleIcLight && toggleIcLight.checked && document.getElementById('icLightBlock') && document.getElementById('icLightBlock').style.display !== 'none') {
        fd.append('iclight_enabled', 'true');
        const dirSelect = document.getElementById('iclight_direction');
        const prInput = document.getElementById('iclight_prompt');
        const multSlider = document.getElementById('iclight_multiplier');
        const modSelect = document.getElementById('iclight_model');
        
        if (dirSelect) fd.append('iclight_direction', dirSelect.value);
        if (prInput && prInput.value.trim() !== '') fd.append('iclight_prompt', prInput.value.trim());
        if (multSlider) fd.append('iclight_multiplier', multSlider.value);
        if (modSelect) fd.append('iclight_model', modSelect.value);

        // Pasamos el fondo si el modelo es FBC
        if (window.currentIcLightBgBase64) {
            fd.append('iclight_background', window.currentIcLightBgBase64.split(',')[1]);
        }
    }
	// -------------------------------------------
    
   // LaMa Remover (solo si el panel de edición está encendido)
    const editToolsActive = Boolean(document.getElementById('editToolsToggle')?.checked);
    const toggleLama = document.getElementById('toggleLamaMode');
    if (editToolsActive && toggleLama && toggleLama.checked) {
        fd.append('lama_enabled', 'true');
    }

    // IP-Adapter
    const ipAdapterToggle = document.getElementById('ipAdapterToggle');
    if (ipAdapterToggle && ipAdapterToggle.checked && window.currentIpAdapterImages && window.currentIpAdapterImages.length > 0) {
        fd.append('ipadapter_enabled', 'true'); 
        
        window.currentIpAdapterImages.forEach((b64, idx) => {
            fd.append(`ipadapter_images[${idx}]`, b64.split(',')[1]);
        });
            
        const ipaModel = document.getElementById('ipaModel') ? document.getElementById('ipaModel').value : '';
        const ipaWeightType = document.getElementById('ipaWeightType') ? document.getElementById('ipaWeightType').value : 'linear';
        const ipaNoise = document.getElementById('ipaNoise') ? document.getElementById('ipaNoise').value : '0.0';
        const ipaWeight = document.getElementById('ipaWeight') ? document.getElementById('ipaWeight').value : '0.8';
        const ipaStart = document.getElementById('ipaStart') ? document.getElementById('ipaStart').value : '0.0';
        const ipaEnd = document.getElementById('ipaEnd') ? document.getElementById('ipaEnd').value : '1.0';
		const ipaClipVision = document.getElementById('ipaClipVision') ? document.getElementById('ipaClipVision').value : '';
        const ipaStyleModel = document.getElementById('ipaStyleModel') ? document.getElementById('ipaStyleModel').value : '';
        const ipaReduxStrengthType = document.getElementById('ipaReduxStrengthType') ? document.getElementById('ipaReduxStrengthType').value : 'multiply';

        fd.append('ipa_clip_vision', ipaClipVision);
        fd.append('ipa_style_model', ipaStyleModel);
        fd.append('ipa_redux_strength_type', ipaReduxStrengthType);
        fd.append('ipa_model', ipaModel); 
        fd.append('ipa_weight_type', ipaWeightType);
        fd.append('ipa_noise', ipaNoise); 
        fd.append('ipa_weight', ipaWeight);
        fd.append('ipa_start', ipaStart); 
        fd.append('ipa_end', ipaEnd);
    }

   // --- FACE SWAP / REACTOR ---
    const reactorToggle = document.getElementById('reactorToggle');
    const savedFaceSelect = document.getElementById('reactorSavedFaces');
    const hasSavedFace = savedFaceSelect && savedFaceSelect.value !== "";
    const hasTempFace = typeof currentFaceBase64 !== 'undefined' && currentFaceBase64;

    if (reactorToggle && reactorToggle.checked && (hasSavedFace || hasTempFace)) {
        fd.append('reactor_enabled', 'true'); 
        if (hasSavedFace) {
            fd.append('reactor_saved_face', savedFaceSelect.value);
        } else {
            fd.append('reactor_image', currentFaceBase64.split(',')[1]);
        }
		fd.append('reactor_swap_model', document.getElementById('reactorSwapModel') ? document.getElementById('reactorSwapModel').value : 'inswapper_128.onnx');		
        const pureFaceSwapToggle = document.getElementById('pureFaceSwapToggle'); if (pureFaceSwapToggle && pureFaceSwapToggle.checked) fd.append('pure_faceswap', 'true');
        fd.append('reactor_target_index', document.getElementById('reactorTargetIndex').value); fd.append('reactor_source_index', document.getElementById('reactorSourceIndex').value);
        fd.append('reactor_restore_model', document.getElementById('reactorRestoreModel').value); fd.append('reactor_gender', document.getElementById('reactorGender').value);
        fd.append('reactor_detector', document.getElementById('reactorDetector').value); fd.append('reactor_fidelity', document.getElementById('reactorFidelity').value);
        fd.append('reactor_visibility', document.getElementById('reactorVisibility').value);
		fd.append('reactor_weight', document.getElementById('reactorWeight')?.value || '100%');
        fd.append('reactor_face_boost', document.getElementById('reactorFaceBoost')?.checked ? 'true' : 'false');
        fd.append('reactor_lut', document.getElementById('reactorLut')?.value || 'none');
        fd.append('reactor_lut_strength', document.getElementById('reactorLutStrength')?.value || '0.50');
		fd.append('reactor_grain', document.getElementById('reactorGrain')?.value || '0.00');
    }
        
    // ControlNet
    const controlNetToggle = document.getElementById('controlNetToggle');
    if (controlNetToggle && controlNetToggle.checked && typeof currentCnBase64 !== 'undefined' && currentCnBase64 && document.getElementById('cnModelSelector').value) {
        fd.append('controlnet_enabled', 'true'); fd.append('controlnet_image', currentCnBase64.split(',')[1]);
        fd.append('controlnet_model', document.getElementById('cnModelSelector').value); fd.append('controlnet_preprocessor', document.getElementById('cnPreprocessor').value);
        fd.append('controlnet_weight', document.getElementById('cnWeight').value); fd.append('controlnet_start', document.getElementById('cnStart').value);
        fd.append('controlnet_end', document.getElementById('cnEnd').value);
        const cnUnionType = document.getElementById('cnUnionType') ? document.getElementById('cnUnionType').value : 'auto';
        fd.append('cn_union_type', cnUnionType);
        
		// --- NUEVO: PARÁMETROS DW POSE ---									 
        const cnPreproc = document.getElementById('cnPreprocessor').value;
        if (cnPreproc === 'DWPreprocessor') {
            const dwBody = document.getElementById('dwDetectBody') ? document.getElementById('dwDetectBody').checked : true;
            const dwFace = document.getElementById('dwDetectFace') ? document.getElementById('dwDetectFace').checked : true;
            const dwHand = document.getElementById('dwDetectHand') ? document.getElementById('dwDetectHand').checked : true;
            
            fd.append('dw_body', dwBody);
            fd.append('dw_face', dwFace);
            fd.append('dw_hand', dwHand);
        }
		// ---------------------------------									
    }

    // --- NUEVO: ADJUNTAR IMÁGENES DE LA BANDEJA MULTIENTRADA ---
    if (window.bandejaArchivos && window.bandejaArchivos.length > 0) {
        window.bandejaArchivos.forEach((base64, index) => {
            // Mandamos solo la parte en crudo del base64 (quitamos la cabecera)
            fd.append(`tray_image_${index + 1}`, base64.split(',')[1]);
        });
        fd.append('has_tray_images', 'true');
    }
    // -------------------------------------------------------------

   // 4. IMÁGENES BASE / INPAINT / OUTPAINT
    const activeSelector = document.getElementById('selector') ? document.getElementById('selector').value : '';
    
    // 🛑 ESCUDO FRONTEND: Si estamos en Visión o Chat, ignoramos la imagen residual para forzar Text-To-Image
    if (activeSelector !== '[CHAT]' && document.getElementById('imgPreviewContainer') && document.getElementById('imgPreviewContainer').style.display !== 'none' && typeof currentImageBase64 !== 'undefined' && currentImageBase64) {
        const esPureRembgActivo = Boolean(document.getElementById('rembgToggle')?.checked && document.getElementById('pureRembgToggle')?.checked);
        const esVideoContinuacionNativa = (activeSelector === '[VIDEO]');
        if ((esModeloSeedVR2Activo() || esPureRembgActivo || esVideoContinuacionNativa) && typeof window.currentVideoBase64 === 'string' && window.currentVideoBase64.startsWith('data:video/')) {
            fd.append('init_image', window.currentVideoBase64);
            if (esVideoContinuacionNativa) {
                const vMode = window.currentVideoMode || 'continue';
                fd.append('video_mode', vMode);
                const vDenEl = document.getElementById('v2vDenoiseRange');
                if (vDenEl) fd.append('v2v_denoise', vDenEl.value);
				if (vMode !== 'continue') {
                    const vStartEl = document.getElementById('v2vStartSec');
                    const vEndEl   = document.getElementById('v2vEndSec');
                    const vReinEl  = document.getElementById('v2vReinsertCheck');
                    if (vStartEl) fd.append('v2v_start_sec', vStartEl.value || '0');
                    if (vEndEl)   fd.append('v2v_end_sec', vEndEl.value || '0');
                    if (vReinEl)  fd.append('v2v_reinsert', vReinEl.checked ? '1' : '0');
                }
            }
        } else {
		   fd.append('init_image', currentImageBase64.split(',')[1]);
		   if (activeSelector === '[VIDEO]' && typeof window.currentEndFrameBase64 === 'string' && window.currentEndFrameBase64.includes(',')) {
			   fd.append('end_image', window.currentEndFrameBase64.split(',')[1]);
		   }
	    }
        if (editToolsActive) {
            const extractedMask = extractMaskBase64();
            if (extractedMask) { fd.append('mask_data', extractedMask); }

            if (document.getElementById('outTop')) {
                fd.append('outpaint_top', document.getElementById('outTop').value);
                fd.append('outpaint_bottom', document.getElementById('outBottom').value);
                fd.append('outpaint_left', document.getElementById('outLeft').value);
                fd.append('outpaint_right', document.getElementById('outRight').value);
            }
            const maskBlur = document.getElementById('maskBlur'); if (maskBlur) fd.append('mask_blur', maskBlur.value);
            const inpaintFill = document.getElementById('inpaintFill'); if (inpaintFill) fd.append('inpaint_fill', inpaintFill.value);
            const inpaintArea = document.getElementById('inpaintArea'); if (inpaintArea) fd.append('inpaint_area', inpaintArea.value);
        }
    }
    
    // 5. AUDIO Y UTILIDADES EXTRA
    if (typeof currentAudioBase64 !== 'undefined' && currentAudioBase64) { 
        fd.append('audio_data', currentAudioBase64.split(',')[1]); 
        
        const wav2lipToggle = document.getElementById('wav2lipToggle');
        const proSyncToggle = document.getElementById('syncAudioVideo'); 
        const audioPanelToggle = document.getElementById('audioToggle');
        
        let syncActive = false;
        
        // Wav2Lip solo se activa si su propio interruptor está marcado explícitamente
        if (wav2lipToggle && wav2lipToggle.checked) {
            syncActive = true;
        }
        
        if (syncActive) {
            fd.append('wav2lip', 'true');
        }
    }
    
    const adetailerToggle = document.getElementById('adetailer');
    if (adetailerToggle && adetailerToggle.checked && document.getElementById('adetailerBlock').style.display !== 'none') {
        fd.append('adetailer', 'on');
        const adDenoise = document.getElementById('adetailerDenoise'); if (adDenoise) fd.append('adetailer_denoise', adDenoise.value);
        
        // --- NUEVO: CAPTURAR EL MODELO DE ADETAILER ---
        const adModel = document.getElementById('adetailer_model');
        if (adModel && adModel.value) fd.append('adetailer_model', adModel.value);
        // ----------------------------------------------
        
        const pureAdToggle = document.getElementById('pureAdetailerToggle'); 
        if (pureAdToggle && pureAdToggle.checked) fd.append('pure_adetailer', 'true');
    }
        
    if (forceSingle) { fd.set('batch_size', 1); }
    return fd;
}

function showGeneratedPromptsInUI(p, n, selValue) {
    const results = document.getElementById('results'); if (results) results.classList.remove('d-none');
    const alertArq = document.querySelector('#results .alert'); if (alertArq) alertArq.classList.remove('d-none');
    document.getElementById('promptArea').classList.remove('d-none'); document.getElementById('posContent').innerText = p;
    const noise = ["none", "n/a", "null", "empty", ""];
    const toggleContainer = document.getElementById('manualNegativeToggleContainer'); const toggleSwitch = document.getElementById('manualNegativeToggle');

    if (n && n.trim() !== "" && !noise.includes(n.toLowerCase().trim())) {
        document.getElementById('negativeArea').classList.remove('d-none'); document.getElementById('negContent').innerText = n;
        if (toggleContainer) toggleContainer.classList.add('d-none'); if (toggleSwitch) toggleSwitch.checked = true;
    } else {
        document.getElementById('negativeArea').classList.add('d-none'); document.getElementById('negContent').innerText = "";
        if (toggleContainer && ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[VIDEO]'].includes(selValue)) {
            toggleContainer.classList.remove('d-none'); if (toggleSwitch) toggleSwitch.checked = false;
        } else { if (toggleContainer) toggleContainer.classList.add('d-none'); }
    }
    const llmArea = document.getElementById('llmActionArea'); if (llmArea) llmArea.classList.add('d-none');
    const arqArea = document.getElementById('arquitectoActionArea'); if (arqArea) { arqArea.classList.toggle('d-none', selValue === '[CHAT]'); }
    document.getElementById('promptArea').scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function toggleManualNegative(mostrar) {
    const negArea = document.getElementById('negativeArea'); const negContent = document.getElementById('negContent');
    if (mostrar) { negArea.classList.remove('d-none'); setTimeout(() => negContent.focus(), 100); } 
    else { negArea.classList.add('d-none'); negContent.innerText = ""; }
}

async function amplifyBtnOnclick() {
    const descInput = document.getElementById('descripcion'); const idea = descInput.value.trim();
    if (!idea) { SwalDark.fire({ icon: 'info', title: GartyLang.swal_amp_empty_title, text: GartyLang.swal_amp_empty_desc }); return; }
    
    const amplifyBtn = document.getElementById('amplifyBtn');
    const originalContent = amplifyBtn.innerHTML; amplifyBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'; amplifyBtn.disabled = true; 
    const submitBtn = document.getElementById('submitBtn'); if (submitBtn) submitBtn.disabled = true;
    
    const fd = new FormData(); fd.append('action', 'amplificar_prompt'); fd.append('descripcion', idea); fd.append('idioma', APP_ENV.lang.toUpperCase());
    
    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const rawText = await res.text(); 
        try {
            const data = JSON.parse(rawText);
            if (data.prompt_amplificado) {
                descInput.value = data.prompt_amplificado;
                amplifyBtn.classList.replace('btn-info', 'btn-success');
                setTimeout(() => amplifyBtn.classList.replace('btn-success', 'btn-info'), 2000);
            } 
            else if (data.error) { SwalDark.fire({ icon: 'warning', title: GartyLang.swal_amp_vram_title, text: data.error, confirmButtonText: GartyLang.btn_entendido }); } 
            else { SwalDark.fire({ icon: 'question', title: GartyLang.swal_amp_unexp_title, text: GartyLang.swal_amp_unexp_desc + '\n' + JSON.stringify(data) }); }
        } catch (eJson) {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_amp_php_title, text: GartyLang.swal_amp_php_desc + '\n\n' + rawText.substring(0, 200) + '...' });
        }
    } catch (e) { SwalDark.fire({ icon: 'error', title: GartyLang.swal_amp_net_title, text: e.message }); } 
    finally { amplifyBtn.innerHTML = originalContent; amplifyBtn.disabled = false; if (submitBtn) submitBtn.disabled = false; }
}

if (document.getElementById('amplifyBtn')) document.getElementById('amplifyBtn').onclick = amplifyBtnOnclick;

async function visionToPrompt(btnElement) {
    const textContent = document.getElementById('descriptionContent').innerText.trim();
    if (!textContent || textContent === GartyLang.err_desc_fail) { showError(GartyLang.err_no_valid_desc); return; }
    
    const originalHtml = btnElement.innerHTML; 
    btnElement.disabled = true; 
    btnElement.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> ${GartyLang.btn_extracting_prompt || 'Extrayendo prompt...'}`;
    
    // 1. Capturamos el modelo gráfico activo en el desplegable de la interfaz
    const modelSelect = document.getElementById('modelSelector');
    const selectedModel = modelSelect ? modelSelect.value : '';
    const lowerModel = selectedModel.toLowerCase();
    
    // 2. Determinamos inteligentemente el selector estructural según el modelo
    let targetSelector = '[SDXL]'; // Fallback por defecto
    
    if (lowerModel.includes('ltx') || lowerModel.includes('wan') || lowerModel.includes('minimax') || lowerModel.includes('cogvideo')) {
        targetSelector = '[VIDEO]';
    } else if (lowerModel.includes('flux') || lowerModel.includes('fibo') || lowerModel.includes('moss') || lowerModel.includes('hunyuan') || lowerModel.includes('hidream') || lowerModel.includes('anima') || lowerModel.includes('chroma') || lowerModel.includes('sd3') || lowerModel.includes('z-image') || lowerModel.includes('zimage') || lowerModel.includes('qwen') || lowerModel.includes('krea') || lowerModel.includes('ideogram') || lowerModel.includes('dit')) {
        targetSelector = '[NATURAL_IMAGE]';
    } else if (lowerModel.includes('15') || lowerModel.includes('v1-5') || lowerModel.includes('sd15')) {
        targetSelector = '[SD15]';
    } else if (modelSelect && modelSelect.selectedIndex >= 0) {
        const optCat = modelSelect.options[modelSelect.selectedIndex].getAttribute('data-categoria');
        if (optCat && (optCat === 'video' || optCat === '[VIDEO]')) {
            targetSelector = '[VIDEO]';
        } else if (optCat && (optCat === 'natural' || optCat === 'flux' || optCat === '[NATURAL_IMAGE]')) {
            targetSelector = '[NATURAL_IMAGE]';
        } else if (optCat && (optCat === 'sd15' || optCat === '[SD15]')) {
            targetSelector = '[SD15]';
        }
    }

    const fd = new FormData(); 
    fd.append('selector', targetSelector); 
    fd.append('descripcion', textContent);
    if (selectedModel) {
        fd.append('model_path', selectedModel);
    }
    
    // 3. Ejecutamos pasándole la arquitectura real, SIN tocar el botón principal verde (silentMainBtn = true)
    await executeProcess(fd, targetSelector, 2, null, true);
    
    btnElement.innerHTML = originalHtml; 
    btnElement.disabled = false;
}

async function executeProcess(fd, selValue, retries = 2, loadingId = null, silentMainBtn = false) {
    // Escudo: Verificamos la categoría real del selector DOM antes de decidir el texto del botón
    const currentCategory = document.getElementById('selector') ? document.getElementById('selector').value : selValue;
    const resetText = (currentCategory === '[CHAT]') ? GartyLang.btn_envimensaje : GartyLang.btn_generarprompt;
	
	// --- LÓGICA DE FINGERPRINTING INTELIGENTE ---
    if (currentCategory !== '[CHAT]') {
        const descText = document.getElementById('descripcion') ? document.getElementById('descripcion').value.trim() : '';
        const modelSelect = document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : '';
        const newFingerprint = descText + "|" + modelSelect;

        if (currentSessionFingerprint !== newFingerprint) {
            // Si la idea inicial o el modelo han cambiado, forzamos un bloque nuevo
            fd.append('force_new_block', 'true');
            currentSessionFingerprint = newFingerprint;
            currentPromptId = 0; // Desvinculamos del historial anterior
        } else {
            fd.append('force_new_block', 'false');
            if (currentPromptId > 0) fd.append('parent_id', currentPromptId);
        }
    }
    // ----------------------------------------------
    
    if (!loadingId && retries === 2 && !silentMainBtn) { 
        const submitBtn = document.getElementById('submitBtn');
        if (submitBtn) submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> ' + GartyLang.btn_arquipensan; 
    }
    let isRetrying = false; 

    try {
        const response = await fetch('procesar.php', { method: 'POST', body: fd });
        if (!response.ok) throw new Error(GartyLang.err_net_server || "Fallo de red al contactar con el servidor.");

        // --- LECTOR DEL STREAMING SILENCIOSO ---
        const reader = response.body.getReader();
        const decoder = new TextDecoder("utf-8");
        let buffer = "";
        let finalData = null;

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });

            let lines = buffer.split('\n');
            buffer = lines.pop(); // Guardamos el fragmento incompleto

            for (let line of lines) {
                if (line.trim() === '') continue;
                try {
                    const parsedData = JSON.parse(line);
                    
                    if (parsedData.error) {
                        finalData = parsedData; // Capturamos el error
                    } else if (parsedData.status === 'thinking') {
                        continue;
                    } else if (parsedData.choices) {
                        finalData = parsedData;
                    }
                } catch (e) { /* Línea JSON incompleta */ }
            }
        }

        const data = finalData || { error: GartyLang.err_empty_interrupted || "Respuesta vacía o interrumpida." };

        // --- PROCESAMIENTO HABITUAL ---
        if (data.error) {
            if ((data.error.includes("vacía") || data.error.includes("empty") || data.error.includes("Timeout") || data.error.includes("parser")) && retries > 0) {
                console.warn(GartyLang.warn_anomalous_response);
                isRetrying = true;
                if (loadingId) { document.getElementById(loadingId).innerHTML = `<div class="d-flex align-items-center text-warning"><div class="spinner-border spinner-border-sm me-2"></div> <small>${GartyLang.msg_retrying_ia} (${3 - retries}/2)...</small></div>`; } 
                else if (!silentMainBtn) { 
                    const submitBtn = document.getElementById('submitBtn');
                    if (submitBtn) submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> ${GartyLang.msg_retrying_conn} (${3 - retries}/2)...`; 
                }
                return executeProcess(fd, selValue, retries - 1, loadingId, silentMainBtn);
            }
            
            // 🛑 FIX: Si falla, eliminamos la burbuja temporal de carga para no ensuciar el chat y mostramos solo el SwalDark
            if (loadingId) {
                const tempBubble = document.getElementById(loadingId);
                if (tempBubble) tempBubble.remove();
            }

            // Por si el mensaje llegase aún con formato JSON crudo de Ollama:
            if (data.error.includes('image input is not supported') || data.error.includes('mmproj')) {
                data.error = (typeof GartyLang !== 'undefined' && GartyLang.err_chat_no_vision) 
                    ? GartyLang.err_chat_no_vision 
                    : 'El modelo LLM seleccionado es solo de texto y no puede ver imágenes. Cambia a un modelo con Visión (ej. Qwen2.5-VL) o quita la imagen adjunta.';
            } 
            
            // 💡 EXTRA: Detección inteligente de falta de visión
            let extraHint = "";
            if (data.error.includes("vacía") || data.error.includes("empty") || data.error.includes("parser")) {
                
                const lblNota = (typeof GartyLang !== 'undefined' && GartyLang.lbl_note) ? GartyLang.lbl_note : "Nota";
                const hintVerify = (typeof GartyLang !== 'undefined' && GartyLang.err_vision_verify) ? GartyLang.err_vision_verify : "Verifica que el modelo soporta imágenes.";
                const hintFallback = (typeof GartyLang !== 'undefined' && GartyLang.err_vision_fallback) ? GartyLang.err_vision_fallback : "Si enviaste una foto, es muy probable que este modelo no tenga módulo de Visión.";
                
                const hintMsg = (typeof GartyLang !== 'undefined' && GartyLang.err_vision_fail) 
                    ? GartyLang.err_vision_fail + " " + hintVerify 
                    : hintFallback;
                    
                extraHint = `<br><br><div class='p-2 bg-dark border border-warning rounded text-warning small text-start shadow-sm'><i class='bi bi-lightbulb-fill'></i> <b>${lblNota}:</b> ${hintMsg}</div>`;
            }
            
            // 💥 Eliminamos el "else" para que el SwalDark salte SIEMPRE
            SwalDark.fire({ 
                toast: false, 
                position: 'center', 
                timer: undefined, 
                showConfirmButton: true, 
                icon: 'warning', 
                title: GartyLang.swal_sys_warn || 'Aviso del Sistema', 
                html: data.error + extraHint, 
                confirmButtonColor: '#17a2b8', 
                confirmButtonText: '<i class="bi bi-check-lg"></i> ' + (GartyLang.btn_understood_check || 'Entendido') 
            });
            
            if (typeof stopProgressBar === 'function') stopProgressBar();
            return; 
        }

        currentPromptId = data.prompt_id || 0;
        let p = ""; let n = "";
        try { const parsed = JSON.parse(data.choices[0].message.content); p = parsed.prompt || ""; n = parsed.negative_prompt || ""; } catch(e) { p = data.choices[0].message.content; }

        if (selValue === '[CHAT]') {
            if (p) window.chatHistory.push({ role: 'assistant', content: p });

            if (loadingId) {
                const b = document.getElementById(loadingId);
                const ts = new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});

                let contentHtml = window.formatearMarkdownChat ? window.formatearMarkdownChat(p) : p;

                if (p.length > 5 && !p.includes(typeof GartyLang !== 'undefined' && GartyLang.txt_ai_greeting ? GartyLang.txt_ai_greeting : '¡Hola!')) {
                    const payloadId = 'pld_' + Date.now() + Math.floor(Math.random() * 10000);
                    window.gartyChatPayloads = window.gartyChatPayloads || {};
                    window.gartyChatPayloads[payloadId] = p;

                    contentHtml += `<div class="mt-3 text-end d-flex justify-content-end gap-2 border-top border-secondary pt-2" style="border-color: rgba(255,255,255,0.1) !important;">
                        <button class="btn btn-sm btn-outline-secondary border-0" onclick="copiarTextoChat(this, '${payloadId}')" title="${typeof GartyLang !== 'undefined' && GartyLang.btn_copiar ? GartyLang.btn_copiar : 'Copiar'}"><i class="bi bi-copy"></i></button>
                        <button class="btn btn-sm btn-outline-info border-0" onclick="pintarTextoChat(this, '${payloadId}')" title="${typeof GartyLang !== 'undefined' && GartyLang.chat_btn_render_title ? GartyLang.chat_btn_render_title : 'Pintar esto'}"><i class="bi bi-gpu-card"></i> ${typeof GartyLang !== 'undefined' && GartyLang.chat_btn_render_this ? GartyLang.chat_btn_render_this : 'Pintar esto'}</button>
                    </div>`;
                }

                b.innerHTML = `${contentHtml}<span class="bubble-meta">${typeof GartyLang !== 'undefined' && GartyLang.txt_architect ? GartyLang.txt_architect : 'Arquitecto'} — ${ts}</span>`;
                document.getElementById('chatThreadContainer').scrollTop = document.getElementById('chatThreadContainer').scrollHeight;
            } else {
                addMessageToUI('ai', p);
            }
        } else {
            lastGeneratedPrompt.pos = p;
            lastGeneratedPrompt.neg = n;
            const applied = getPromptsWithPresets(p, n);
            showGeneratedPromptsInUI(applied.pos, applied.neg, selValue);

            if (window.autoRenderAfterPrompt) {
                window.autoRenderAfterPrompt = false;
                setTimeout(() => {
                    if (typeof runGpu === 'function') {
                        const gpuBtn = document.getElementById('gpuArquitectoBtn');
                        if (gpuBtn && !gpuBtn.disabled) {
                            gpuBtn.dataset.dbid = currentPromptId;
                            gpuBtn.click();
                        }
                    }
                }, 800);
            }
        }
    } catch (error) { 
        window.autoRenderAfterPrompt = false; // Por seguridad, apagamos si hay error 
        console.error(GartyLang.log_err_conn || "Fallo en la comunicación:", error);
        if (loadingId) {
            document.getElementById(loadingId).innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> ${GartyLang.txt_error}${error.message}</span><span class="bubble-meta">${GartyLang.txt_system}</span>`;
            document.getElementById('chatThreadContainer').scrollTop = document.getElementById('chatThreadContainer').scrollHeight;
        } else {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_conn_title, html: `${GartyLang.swal_err_conn_text}<br><br><span class="text-danger small" style="font-family: monospace;">${error.message}</span>`, confirmButtonColor: '#d33', confirmButtonText: GartyLang.btn_cerrar });
        }
        if (typeof stopProgressBar === 'function') stopProgressBar();
    } finally {
        if (!isRetrying && !silentMainBtn) { 
            const submitBtn = document.getElementById('submitBtn');
            if (submitBtn) {
                submitBtn.disabled = false; 
                submitBtn.innerHTML = resetText; 
            }
        }
    }
}

document.getElementById('promptForm').onsubmit = async (e) => {
    e.preventDefault();
    const selValue = document.getElementById('selector').value;
    const idea = document.getElementById('descripcion').value.trim();
    const presetArray = Array.from(document.querySelectorAll('.preset-selector')).map(s => s.value).filter(v => v !== "");
    const hasPreset = presetArray.length > 0;
    const hasFile = currentImageBase64 !== null || currentDocumentText !== "";
    const isGraphical = ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]'].includes(selValue);

    // Comprobamos si es un Upscale Puro (está encendido PERO el campo de idea está vacío)
    const pureModeIds = [
        'pureFaceSwapToggle', 'pureRembgToggle', 'pureAdetailerToggle',
        'pureDDColorToggle', 'pureUpscaleToggle', 'toggleLamaMode', 'iclight_enabled'
    ];

    const isPureModeForm = pureModeIds.some(id => {
        const el = document.getElementById(id);
        return el && el.checked;
    }) || esModeloSeedVR2Activo();

    if (!idea && !hasFile && !isPureModeForm) {
        if (isGraphical && hasPreset) {
            clearResultsUI(); lastGeneratedPrompt = { pos: "", neg: "" };
            const applied = getPromptsWithPresets("", "");
            showGeneratedPromptsInUI(applied.pos, applied.neg, selValue);
            return;
        } else {
            SwalDark.fire({ icon: 'warning', title: GartyLang.avis_idea1, text: GartyLang.avis_idea2, confirmButtonText: GartyLang.btn_entendido, confirmButtonColor: '#f39c12' }); return;
        }
    }

    // Aviso solo si el usuario activó explícitamente Escalado Puro o eligió el modelo SeedVR2
    const isPureUpscaleChecked = document.getElementById('pureUpscaleToggle')?.checked;
    if (hasFile && (esModeloSeedVR2Activo() || isPureUpscaleChecked) && selValue !== '[CHAT]') {
        SwalDark.fire({
            icon: 'info',
            title: GartyLang.swal_pure_upscale_title || 'Modo Upscale Puro',
            text: GartyLang.swal_pure_upscale_text || 'Para escalar la imagen que has subido, NO necesitas al Arquitecto ni escribir un prompt. Pulsa directamente el botón de "Renderizar" (el del rayo).',
            confirmButtonText: '<i class="bi bi-check2-circle"></i> ' + (GartyLang.btn_entendido || 'Entendido')
        });
        return;
    }
    // ------------------------------------------------
    const currentModelCheck = document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : "";
    let limpiarPanel = false;
    
    // Limpiamos si es la 1ª foto de un Batch, o si el usuario ha cambiado de modelo (checkpoint)
    if (window.loteBatchActivo && window.loteIndiceActual === 1) limpiarPanel = true;
    else if (!window.loteBatchActivo && window.ultimoModeloGenerado !== currentModelCheck) limpiarPanel = true;

    if (selValue !== '[CHAT]' && limpiarPanel) {
        clearResultsUI(); 
    }
    document.getElementById('submitBtn').disabled = true;

    const fd = new FormData(); fd.append('selector', selValue); fd.append('descripcion', idea);
    
    // 👇 1. ENVIAR Y ACTUALIZAR MEMORIA DEL CHAT 👇
    if (window.chatHistory && window.chatHistory.length > 0) {
        fd.append('chat_history', JSON.stringify(window.chatHistory));
    }
    
    const tieneDocsChat = (window.chatDocsList && window.chatDocsList.length > 0) || Boolean(currentDocumentText);
    const tieneImgsChat = (window.chatImagesList && window.chatImagesList.length > 0) || Boolean(currentImageBase64);

    if (selValue === '[CHAT]') {
        let msgHistory = idea;
        if (tieneDocsChat) msgHistory += "\n" + (GartyLang.chat_hist_doc_attached || "[El usuario ha adjuntado un documento para analizar]");
		if (tieneImgsChat) msgHistory += "\n" + (GartyLang.chat_hist_img_attached || "[El usuario ha adjuntado una imagen para analizar]");
        window.chatHistory.push({ role: 'user', content: msgHistory });
    }
    // 👆 HASTA AQUÍ 👆
    
    // 👇 2. CABLEAMOS INTERNET, MODELO LLM Y ROL 👇
    const chkInternet = document.getElementById('internetToggle');
    if (chkInternet) {
        fd.append('usar_internet', chkInternet.checked ? 'true' : 'false');
    }

    const llmSel = document.getElementById('llmModelSelector');
    if (llmSel && llmSel.value && selValue === '[CHAT]') fd.append('model_path', llmSel.value);
    
    const selectedGraphicModel = document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : '';
    if (selectedGraphicModel) {
        fd.append('modelo_grafico_id', selectedGraphicModel);
    }

    // 👇 NUEVO: Informamos al Arquitecto de cuántas imágenes de referencia hay activas (Visor + Bandeja)
    if (selValue !== '[CHAT]') {
        let totalRefImgs = (window.bandejaArchivos && window.bandejaArchivos.length) ? window.bandejaArchivos.length : 0;
        if (currentImageBase64 && document.getElementById('imgPreviewContainer')?.style.display !== 'none') {
            totalRefImgs += 1;
        }
        if (totalRefImgs > 0) {
            fd.append('num_ref_images', totalRefImgs);
        }
    }
    
    if (selValue === '[CHAT]') {
        const roleSel = document.getElementById('chatRoleSelector');
        let chosenRole = roleSel ? roleSel.value : '';
        if (chosenRole === 'custom') chosenRole = document.getElementById('customRoleInput').value;
        if (chosenRole) fd.append('chat_role', chosenRole);
    }

    // 👇 3. EJECUCIÓN DEL CHAT (Comandos y Adjuntos Múltiples) 👇
    if (selValue === '[CHAT]') { 
        const lowerIdea = idea.toLowerCase();
        const isLlmCmd = lowerIdea.startsWith('/imagen ') || lowerIdea.startsWith('/img ');
        const isGpuCmd = lowerIdea.startsWith('/gpu ') || lowerIdea.startsWith('/render ');

        if (isLlmCmd || isGpuCmd) {
            const promptIdea = isGpuCmd ? idea.replace(/^\/(gpu|render)\s+/i, '') : idea.replace(/^\/(imagen|img)\s+/i, '');
            addMessageToUI('user', idea); document.getElementById('descripcion').value = "";
            const thread = document.getElementById('chatThreadContainer'); const loadingId = 'loading-' + Date.now();
            const b = document.createElement('div'); b.className = `chat-bubble bubble-ai`; b.id = loadingId;
            
            const msgInicial = isGpuCmd ? (GartyLang.msg_gpu_direct || 'Enviando a GPU...') : (GartyLang.msg_gpu_ai || 'Consultando a la IA...');
            b.innerHTML = `<div class="d-flex align-items-center text-info"><div class="spinner-border spinner-border-sm me-2"></div> <small>${msgInicial}</small></div>`;
            thread.appendChild(b); thread.scrollTop = thread.scrollHeight;

            const processChatImg = async (retries = 2) => {
                try {
                    let finalP = promptIdea; let finalN = ""; let chatPromptId = 0;
                    
                    if (isLlmCmd) {
                        const fdPrompt = new FormData(); 
                        const currentCat = document.getElementById('selector') ? document.getElementById('selector').value : '[NATURAL_IMAGE]';
                        const targetCat = currentCat === '[CHAT]' ? '[NATURAL_IMAGE]' : currentCat;
                        fdPrompt.append('selector', targetCat); 
                        fdPrompt.append('descripcion', promptIdea);
                        
                        const internetToggle = document.getElementById('internetToggle');
                        if (internetToggle && internetToggle.checked) fdPrompt.append('usar_internet', 'true');
                        
                        const resPrompt = await fetch('procesar.php', { method: 'POST', body: fdPrompt }); 
                        const reader = resPrompt.body.getReader();
                        const decoder = new TextDecoder("utf-8");
                        let buffer = ""; let dataPrompt = null;

                        while (true) {
                            const { done, value } = await reader.read();
                            if (done) break;
                            buffer += decoder.decode(value, { stream: true });
                            let lines = buffer.split('\n');
                            buffer = lines.pop(); 
                            for (let line of lines) {
                                if (line.trim() === '') continue;
                                try {
                                    const parsedData = JSON.parse(line);
                                    if (parsedData.error) dataPrompt = parsedData;
                                    else if (parsedData.choices) dataPrompt = parsedData;
                                } catch (e) {}
                            }
                        }
                        if (!dataPrompt) dataPrompt = { error: GartyLang.err_empty_response || "Respuesta vacía" };

                        if (dataPrompt.error) {
                            if ((dataPrompt.error.includes("vacía") || dataPrompt.error.includes("empty")) && retries > 0) {
                                document.getElementById(loadingId).innerHTML = `<div class="d-flex align-items-center text-warning"><div class="spinner-border spinner-border-sm me-2"></div> <small> ${GartyLang.chat_msg_ia_thinking || 'Pensando...'} (${3 - retries}/2)...</small></div>`;
                                return processChatImg(retries - 1);
                            }
                            throw new Error(dataPrompt.error);
                        }
                        chatPromptId = dataPrompt.prompt_id || 0; 
                        try { const parsed = JSON.parse(dataPrompt.choices[0].message.content); finalP = parsed.prompt || ""; finalN = parsed.negative_prompt || ""; } 
                        catch(e) { finalP = dataPrompt.choices[0].message.content; }
                    }

                    document.getElementById(loadingId).innerHTML = `<b>${typeof GartyLang !== 'undefined' && GartyLang.chat_msg_prompt_to_gen ? GartyLang.chat_msg_prompt_to_gen : 'Prompt generado:'}</b><br><code class="text-light">${finalP}</code><br><br><div class="d-flex align-items-center text-info"><div class="spinner-border spinner-border-sm me-2"></div> <small>${typeof GartyLang !== 'undefined' && GartyLang.chat_msg_rendering_gpu ? GartyLang.chat_msg_rendering_gpu : 'Enviando a renderizar...'}</small></div>`;
                    thread.scrollTop = thread.scrollHeight;
                    
                    let fdImg = new FormData();
                    const applied = getPromptsWithPresets(finalP, finalN); finalP = applied.pos; finalN = applied.neg;
                    fdImg.append('action', 'generar_imagen'); fdImg.append('prompt', finalP); fdImg.append('negative_prompt', finalN);
                    
                    const selectedModel = document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : "";
                    const modelToUse = (selectedModel && !selectedModel.includes('Ollama') && !selectedModel.includes('lukey')) ? selectedModel : "";
                    fdImg.append('model_path', modelToUse);
                    if (chatPromptId > 0) fdImg.append('historial_id', chatPromptId);
                    
                    fdImg = appendUIParametersToFormData(fdImg, true);

                    if (currentImageBase64) {
                        if (!fdImg.has('init_image')) {
                            fdImg.set('init_image', currentImageBase64.split(',')[1]);
                        }
                        if (!fdImg.has('denoise')) {
                            const globalDenoise = document.getElementById('globalDenoiseSlider');
                            fdImg.append('denoise', globalDenoise ? globalDenoise.value : 0.75);
                        }
                        const extractedMask = extractMaskBase64();
                        if (extractedMask) fdImg.append('mask_data', extractedMask);
                    } else {
                        fdImg.delete('init_image');
                        fdImg.delete('mask_data');
                    }
                    
                    fdImg.append('async_mode', 'true');

                    const resImg = await fetch('procesar.php', { method: 'POST', body: fdImg });
                    const dataImg = await resImg.json();
                    if (dataImg.error) throw new Error(dataImg.error); 
                    
                    if (dataImg.status === 'ticket_issued' && dataImg.prompt_id) {
                        document.getElementById(loadingId).innerHTML = `<b>${typeof GartyLang !== 'undefined' && GartyLang.chat_msg_prompt_designed ? GartyLang.chat_msg_prompt_designed : 'Diseñado:'}</b><br><code class="text-light">${finalP}</code><br><br><div class="d-flex align-items-center text-warning"><div class="spinner-grow spinner-grow-sm me-2"></div> <small>${typeof GartyLang !== 'undefined' && GartyLang.chat_msg_gpu_processing ? GartyLang.chat_msg_gpu_processing : 'Procesando en GPU'} (${dataImg.prompt_id})...</small></div>`;
                        thread.scrollTop = thread.scrollHeight;

                        const chatRadarInterval = setInterval(async () => {
                            let fdCheck = new FormData(); 
                            fdCheck.append('action', 'check_ticket'); 
                            fdCheck.append('prompt_id', dataImg.prompt_id); 
                            fdCheck.append('historial_id', dataImg.historial_id || chatPromptId);
                            
                            const formatInput = document.getElementById('imageFormatInput');
                            if (formatInput) fdCheck.append('image_format', formatInput.value);

                            try {
                                const resCheck = await fetch('procesar.php', { method: 'POST', body: fdCheck }); 
                                const dataCheck = await resCheck.json();   
                                if (dataCheck.status === 'completed') {
                                    clearInterval(chatRadarInterval);
                                    if (dataCheck.images && dataCheck.images.length > 0) {
                                        let html = `<b>${typeof GartyLang !== 'undefined' && GartyLang.chat_msg_prompt_label ? GartyLang.chat_msg_prompt_label : 'Prompt:'}</b> <code class="text-light">${finalP}</code><div class="row g-2 mt-2">`;
                                        dataCheck.images.forEach(img => { html += construirTarjetaImagen(img, dataImg.historial_id || chatPromptId, true); });
                                        html += `</div><span class="bubble-meta">${GartyLang.chat_meta_gpu_engine || 'Motor GPU - '}${new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</span>`;
                                        document.getElementById(loadingId).innerHTML = html;
                                        
                                        if (document.hidden) {
                                            if (typeof tocarCampana === 'function') tocarCampana();
                                            if (typeof avisarAlSistema === 'function') avisarAlSistema(GartyLang.notif_chat_gpu_title || "¡Chat GPU Libre!", GartyLang.notif_chat_gpu_body || "Tu imagen ha terminado.", dataCheck.images[0]);
                                        }
                                    } else {
                                        document.getElementById(loadingId).innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> ${GartyLang.chat_err_gen_failed || 'Fallo de generación'}</span><span class="bubble-meta">${GartyLang.chat_meta_system || 'Sistema'}</span>`;
                                    }
                                    thread.scrollTop = thread.scrollHeight;
                                }
                            } catch (e) { console.warn(GartyLang.log_chat_radar_cut || 'Radar cortado', e); }
                        }, 3000);
                    } else { throw new Error(GartyLang.err_no_gpu_ticket || 'No hay ticket de GPU'); }
                } catch(e) { 
                    const prefijoErr = GartyLang.chat_err_prefix || "Error: ";
                    document.getElementById(loadingId).innerHTML = `<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> ${prefijoErr}${e.message}</span><span class="bubble-meta">${GartyLang.chat_meta_system || 'Sistema'}</span>`; 
                } finally { document.getElementById('submitBtn').disabled = false; thread.scrollTop = thread.scrollHeight; }
            };
            processChatImg();
            return;
        }

        // 👉 ENVÍO UNIFICADO DE 1 O VARIOS DOCUMENTOS E IMÁGENES (YA CON model_path CARGADO)
        if (tieneDocsChat || tieneImgsChat) {
            if (tieneDocsChat) {
                fd.append('document_text', currentDocumentText);
            }
            if (tieneImgsChat) {
                const imgsParaEnviar = (window.chatImagesList && window.chatImagesList.length > 0)
                    ? window.chatImagesList.map(i => i.data)
                    : [currentImageBase64];
                fd.append('image_data', imgsParaEnviar[0]); // Retrocompatibilidad
                imgsParaEnviar.forEach(imgB64 => fd.append('image_data_list[]', imgB64));
            }

            let imgParaBurbuja = (!window.imgYaEnviada && tieneImgsChat) 
                ? ((window.chatImagesList && window.chatImagesList.length > 0) ? window.chatImagesList.map(i => i.data) : currentImageBase64) 
                : null;
            let mostrarDocBadge = (!window.docYaEnviado && tieneDocsChat);

            const textoDefault = tieneImgsChat ? GartyLang.chat_msg_analyze_img : GartyLang.chat_msg_analyze_doc;
            addMessageToUI('user', idea || textoDefault, imgParaBurbuja, mostrarDocBadge);

            if (tieneImgsChat) window.imgYaEnviada = true;
            if (tieneDocsChat) window.docYaEnviado = true;

            document.getElementById('descripcion').value = "";
            const loadingId = 'loading-' + Date.now();
            const b = document.createElement('div'); b.className = `chat-bubble bubble-ai`; b.id = loadingId;
            const msgSpinner = tieneImgsChat ? GartyLang.chat_msg_analyzing_img : GartyLang.chat_msg_analyzing_doc;
            b.innerHTML = `<div class="d-flex align-items-center text-info"><div class="spinner-border spinner-border-sm me-2"></div> <small>${msgSpinner}</small></div>`;
            document.getElementById('chatThreadContainer').appendChild(b);
            document.getElementById('chatThreadContainer').scrollTop = document.getElementById('chatThreadContainer').scrollHeight;
            executeProcess(fd, selValue, 2, loadingId);
            return;
        }

        addMessageToUI('user', idea); document.getElementById('descripcion').value = ""; 
        const loadingId = 'loading-' + Date.now(); const b = document.createElement('div'); b.className = `chat-bubble bubble-ai`; b.id = loadingId;
        b.innerHTML = `<div class="d-flex align-items-center text-info"><div class="spinner-border spinner-border-sm me-2"></div> <small>${GartyLang.chat_msg_thinking}</small></div>`;
        document.getElementById('chatThreadContainer').appendChild(b); document.getElementById('chatThreadContainer').scrollTop = document.getElementById('chatThreadContainer').scrollHeight;
        executeProcess(fd, selValue, 2, loadingId); return;
    }

    if (currentDocumentText) fd.append('document_text', currentDocumentText);

    // Como el chat ya maneja sus propias imágenes arriba (en "if (selValue === '[CHAT]')")
    // si llegamos aquí, es que estamos generando imágenes gráficas estándar.
    executeProcess(fd, selValue); 
};

// --- LLM EJECUCIÓN NORMAL Y DIRECTA (CON STREAMING) ---
async function runLlm() {
    const resBox = document.getElementById('llmResponse');
    resBox.classList.remove('d-none'); resBox.innerText = GartyLang.msg_synthesizing_draft;
    
    const fd = new FormData(); 
    fd.append('ejecutar_llm', 'true'); 
    fd.append('prompt_final', document.getElementById('posContent').innerText);
    
    const modelSel = document.getElementById('llmModelSelector'); 
    if (modelSel && modelSel.value) fd.append('llm_model', modelSel.value);
    
    if (currentPromptId > 0) fd.append('prompt_id', currentPromptId);
    
    // Bandera para avisar a PHP de que queremos la respuesta en tiempo real
    fd.append('stream', 'true'); 
    
    // 👇 NUEVO: CABLEAMOS EL BOTÓN DE INTERNET 👇
    const chkInternet = document.getElementById('internetToggle'); // <--- ¡AQUÍ ESTABA EL FALLO!
    if (chkInternet) {
        fd.append('usar_internet', chkInternet.checked ? 'true' : 'false');
    }
    // 👆 HASTA AQUÍ 👆
    
    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        if (!res.ok) throw new Error(GartyLang.err_net_server || "Error de conexión con el servidor");

        // --- INICIO DE LECTURA STREAMING ---
        const reader = res.body.getReader();
        const decoder = new TextDecoder("utf-8");
        let buffer = "";
        let textoIAResolucion = "";
        resBox.innerText = ""; // Limpiamos para que empiece a escribir letra a letra

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });

            let lines = buffer.split('\n');
            buffer = lines.pop(); // El último fragmento suele estar incompleto, lo guardamos para el siguiente ciclo

            for (let line of lines) {
                if (line.trim() === '') continue;
                try {
                    const data = JSON.parse(line);
                    
                    if (data.error) {
                        SwalDark.fire({ icon: 'error', title: GartyLang.swal_sys_warn_title, text: data.error, confirmButtonText: '<i class="bi bi-check2-circle"></i> ' + GartyLang.btn_understood });
                        if (textoIAResolucion === "") resBox.innerText = "";
                        return;
                    }

                    let chunkText = "";
                    if (data.message && data.message.content) chunkText = data.message.content;
                    else if (data.response !== undefined) chunkText = data.response;

                    if (chunkText) {
                        textoIAResolucion += chunkText;
                        // Pintamos en tiempo real y ocultamos el XML de los modelos abliterated
                        const txtThinking = GartyLang.llm_thinking_tag || '[Pensando...]';
						resBox.innerText = textoIAResolucion.replace(/<think>[\s\S]*?<\/think>/gi, '').replace(/<think>[\s\S]*/gi, `\n${txtThinking}\n`);
                    }

                    if (data.new_prompt_id) currentPromptId = data.new_prompt_id;
                } catch (e) { /* Paquete incompleto, se procesará en el siguiente ciclo */ }
            }
        }
        
        // Limpieza final
        resBox.innerText = textoIAResolucion.replace(/<think>[\s\S]*?<\/think>\n*/gi, '').trim();

    } catch(e) {
        console.error(GartyLang.log_err_llm_exec, e);
        if (resBox.innerText === "") resBox.innerText = GartyLang.llm_err_network || "Error de red.";
    }
}

// ==============================================================================
// --- PUENTE DE AUDIO PRO: GENERACIÓN AUTÓNOMA Y DOBLAJE DE VÍDEO EXISTENTE ---
// ==============================================================================
async function ejecutarAudioAutonomo(config, targetDiv, btnElement, originalCategory) {
    if (btnElement) {
        btnElement.disabled = true;
        btnElement.dataset.oldText = btnElement.innerHTML;
        btnElement.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> ${typeof GartyLang !== 'undefined' && GartyLang.audio_generating ? GartyLang.audio_generating : 'Sintetizando Audio...'}`;
    }
    
    if (targetDiv) targetDiv.innerHTML = '';
    const resultsArea = document.getElementById('results');
    if (resultsArea) resultsArea.classList.remove('d-none');
    if (typeof startProgressBar === 'function') startProgressBar(15);
    
    let promptAudio = config.prompt_text;
    if (!promptAudio) {
        const posContent = document.getElementById('posContent');
        const descInput = document.getElementById('descripcion');
        promptAudio = (posContent && posContent.innerText.trim()) || (descInput && descInput.value.trim()) || "";
    }
    
    if (!promptAudio && config.engine === 'tts') {
        if (typeof SwalDark !== 'undefined') {
            SwalDark.fire({ 
                icon: 'warning', 
                title: GartyLang.audio_attn_title || 'Atención', 
                text: GartyLang.err_audio_no_text_tts || 'Por favor, escribe el texto que quieres que lea la voz clonada.' 
            });
        }
        if (btnElement) { btnElement.innerHTML = btnElement.dataset.oldText || (GartyLang.btn_renderizar || 'Renderizar'); btnElement.disabled = false; }
        if (typeof stopProgressBar === 'function') stopProgressBar();
        return;
    }

    const fd = new FormData();
    fd.append('action', 'generar_audio');
    fd.append('standalone', '1');      
    fd.append('engine', config.engine); 
    fd.append('prompt_text', promptAudio);
    fd.append('client_id', window.comfyClientId);

    // Enviamos banderas de sincronización y lip-sync por si estamos doblando un vídeo en el visor
    fd.append('sync_with_video', config.sync_with_video ? 'true' : 'false');
    fd.append('wav2lip', config.wav2lip ? 'true' : 'false');

    if (config.engine === 'tts') {
        fd.append('tts_engine', config.tts_engine || 'f5');
        fd.append('tts_emotion', config.tts_emotion || 'calm');
        fd.append('tts_language', config.tts_language || 'Spanish');
        fd.append('tts_gender', config.tts_gender || 'male');
        fd.append('tts_age', config.tts_age || 'None');
        fd.append('minimax_model', config.minimax_model || '');
        fd.append('ref_file', config.ref_file || '');
        fd.append('ref_text', config.ref_text || '');
        fd.append('speed', config.speed || '1.0');
        fd.append('remove_silence', config.remove_silence || '1');
    } else {
        fd.append('seconds', config.seconds || '10');
        fd.append('sfx_steps', config.sfx_steps || config.steps || '100');
    }
    
    // Inyección de Vídeo del Visor: Para Foley O para Modo Doblaje (cuando hay un vídeo cargado y se pide sincronizar)
    const activeVideoMedia = config.media_base64 || 
                             (typeof window !== 'undefined' && window.currentVideoBase64 ? window.currentVideoBase64 : null);

    if (config.engine === 'foley') {
        const foleyMedia = activeVideoMedia || (typeof currentImageBase64 !== 'undefined' && currentImageBase64 ? currentImageBase64 : null);
        if (foleyMedia) fd.append('image_data', foleyMedia);
    } else if (activeVideoMedia && (config.sync_with_video || config.wav2lip)) {
        fd.append('image_data', activeVideoMedia);
    }
    
    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        
        if (data.error) {
            if (typeof stopProgressBar === 'function') stopProgressBar();
            if (typeof SwalDark !== 'undefined') SwalDark.fire({ icon: 'error', title: GartyLang.audio_err_title || 'Error en Audio Pro', text: data.error });
            if (btnElement) { btnElement.innerHTML = btnElement.dataset.oldText || (GartyLang.btn_renderizar || 'Renderizar'); btnElement.disabled = false; }
            return;
        }
        
        if (data.success && data.prompt_id) {
            if (btnElement) btnElement.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> ${GartyLang.msg_gpu_processing || 'Procesando en GPU...'}`;
            iniciarRadarGpu(data.prompt_id, targetDiv, btnElement, data.historial_id || 0, '[AUDIO]');
        } else {
            throw new Error(data.error || GartyLang.err_audio_no_ticket || 'No se recibió un ticket válido del servidor de audio.');
        }
    } catch (e) {
        console.error(GartyLang.log_err_audio_req || 'Error al solicitar audio:', e);
        if (typeof stopProgressBar === 'function') stopProgressBar();
        if (typeof SwalDark !== 'undefined') SwalDark.fire({ icon: 'error', title: GartyLang.audio_err_conn || 'Fallo de Comunicación', text: e.message });
        if (btnElement) { btnElement.innerHTML = btnElement.dataset.oldText || (GartyLang.btn_renderizar || 'Renderizar'); btnElement.disabled = false; }
    }
}

// ==============================================================================
// --- GPU Y RADAR (Refactorización Arquitectura MVC) ---
// ==============================================================================

// [1] VISTA Y UTILIDADES (Manejo del DOM)
function _actualizarBotonRender(button, estado, textoOriginal = null, textoParada = null) {
    if (!button || window.bucleInfinitoActivo || window.loteBatchActivo) return; // Si es bucle/batch, la lógica de parada lo gobierna
    
    if (estado === 'procesando') {
        button.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> ${GartyLang.gpu_sending_spinner || 'Enviando...'}`;
        button.disabled = true;
    } else if (estado === 'restaurar' && textoOriginal) {
        button.innerHTML = textoOriginal;
        button.disabled = false;
    } else if (estado === 'traduciendo') {
        button.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> ${GartyLang.gpu_msg_translating || 'Traduciendo...'}`;
    }
}

// [2] MODELO (Construcción pura de datos)
async function _construirPayloadGpu(mode, ideaInicial, isModoDirecto, isPureMode, buttonUsed, originalTextBtn) {
    let finalPrompt = ""; 
    let finalNegPrompt = "";
    
    // --- 2.1 TRATAMIENTO DEL PROMPT ---
    if (mode === 'directo' && !isModoDirecto) {
        const checkAudio = document.getElementById('audioToggle');
        const panelAudioActivo = (checkAudio && checkAudio.checked);

        if (!ideaInicial && !isPureMode && !panelAudioActivo && !window.dadoFijoActivo) { 
            throw new Error('STOP_SILENT_MSG:' + (GartyLang.avis_gengpu1 || "Falta información."));
        }
        
        const autoTranslate = document.getElementById('autoTranslateToggle') ? document.getElementById('autoTranslateToggle').checked : false;
        
        if (autoTranslate) {
            _actualizarBotonRender(buttonUsed, 'traduciendo');
            try {
                const fdTrad = new FormData(); 
                fdTrad.append('action', 'traducir_rapido'); 
                fdTrad.append('texto', ideaInicial);
                const llmSel = document.getElementById('llmModelSelector'); 
                if (llmSel && llmSel.value) fdTrad.append('llm_model', llmSel.value);
                
                const resTrad = await fetch('procesar.php', { method: 'POST', body: fdTrad }); 
                const textTrad = await resTrad.text(); 
                
                try {
                    const dataTrad = JSON.parse(textTrad);
                    if (dataTrad.error_curl || dataTrad.debug_api) console.warn(GartyLang.log_warn_trans_internal || 'Aviso interno:', dataTrad);
                    if (dataTrad.traduccion && dataTrad.traduccion.trim() !== '') {
                        finalPrompt = dataTrad.traduccion; 
                    } else { finalPrompt = ideaInicial; }
                } catch(eJson) { 
                    console.error(GartyLang.log_err_trans_invalid || 'Fallo al leer JSON:', textTrad); 
                    finalPrompt = ideaInicial; 
                }
            } catch (e) { 
                console.error(GartyLang.log_err_trans_net || 'Error de red en traducción:', e); 
                finalPrompt = ideaInicial; 
            }
            _actualizarBotonRender(buttonUsed, 'restaurar', originalTextBtn);
        } else { 
            finalPrompt = ideaInicial; 
        }
        
        const applied = getPromptsWithPresets(finalPrompt, ""); 
        finalPrompt = applied.pos; 
        finalNegPrompt = applied.neg;
        
    } else {
        // Modo "Arquitecto" o "Directo Manual"
        finalPrompt = document.getElementById('posContent') ? document.getElementById('posContent').innerText.trim() : '';
        finalNegPrompt = document.getElementById('negContent') ? document.getElementById('negContent').innerText.trim() : "";
        
        if (!finalPrompt && !isPureMode) { 
            throw new Error('STOP_SILENT_MSG:' + (GartyLang.avis_no_prompt_arq || "Por favor, introduce un prompt."));
        }
        
        if (isModoDirecto) {
            const applied = getPromptsWithPresets(finalPrompt, finalNegPrompt);
            finalPrompt = applied.pos;
            finalNegPrompt = applied.neg;
        }
    }

    // --- 2.2 CHEQUEOS DE SEGURIDAD PRO ---
    const isReactorOn = document.getElementById('reactorToggle') && document.getElementById('reactorToggle').checked;
    const reacSavedSel = document.getElementById('reactorSavedFaces');
    if (isReactorOn && (!reacSavedSel || reacSavedSel.value === "") && (!currentFaceBase64 || currentFaceBase64.indexOf(',') === -1)) { 
        throw new Error('STOP_LOUD_MSG:' + JSON.stringify({title: GartyLang.swal_reactor_title, text: GartyLang.swal_reactor_text}));
    }
        
    const isIpAdapterOn = document.getElementById('ipAdapterToggle') && document.getElementById('ipAdapterToggle').checked;
    if (isIpAdapterOn && (!window.currentIpAdapterImages || window.currentIpAdapterImages.length === 0)) { 
        throw new Error('STOP_LOUD_MSG:' + JSON.stringify({title: GartyLang.swal_ip_title, text: GartyLang.swal_ip_text}));
    }
    
    const isControlNetOn = document.getElementById('controlNetToggle') && document.getElementById('controlNetToggle').checked;
    if (isControlNetOn && (!currentCnBase64 || currentCnBase64.indexOf(',') === -1)) { 
        throw new Error('STOP_LOUD_MSG:' + JSON.stringify({title: GartyLang.swal_cn_title, text: GartyLang.swal_cn_text}));
    }
	
	const isRembgOn = document.getElementById('rembgToggle')?.checked && document.getElementById('rembgBlock')?.style.display !== 'none';
    const rembgModeVal = document.getElementById('rembg_bg_mode')?.value || 'transparent';
    if (isRembgOn && rembgModeVal === 'image' && !window.currentRembgBgBase64) {
        throw new Error('STOP_LOUD_MSG:' + JSON.stringify({
            title: GartyLang.tit_rembg || 'Eliminar Fondo',
            text: (typeof GartyLang !== 'undefined' && GartyLang.err_rembg_no_bg_file)
                ? GartyLang.err_rembg_no_bg_file
                : 'Has seleccionado "Sustituir por Imagen o Vídeo", pero no has subido ningún archivo de fondo.'
        }));
    }

    if (isPureMode && !currentImageBase64 && !window.currentVideoBase64 && !window.loteBatchActivo) { 
        throw new Error('STOP_LOUD_MSG:' + JSON.stringify({title: GartyLang.swal_pure_title, text: GartyLang.swal_pure_text}));
    }
	
	const isLamaOn = Boolean(document.getElementById('editToolsToggle')?.checked && document.getElementById('toggleLamaMode')?.checked);
    if (isLamaOn && !hasMaskStrokes) {
        throw new Error('STOP_LOUD_MSG:' + JSON.stringify({
            title: GartyLang.ctrl_lama_remover || 'Borrado Mágico (LaMa Remover)',
            text: GartyLang.err_lama_no_mask || 'Pinta con el pincel sobre la imagen la zona que quieres borrar con LaMa.'
        }));
    }
    
    return { finalPrompt, finalNegPrompt };
}

// [3] CONTROLADOR PRINCIPAL (El flujo maestro)
async function runGpu(mode = 'directo') {
    const resDiv = document.getElementById('imageResult'); 
    const resultsArea = document.getElementById('results'); 
    const originalCategory = document.getElementById('selector').value;
    let ideaInicial = document.getElementById('descripcion') ? document.getElementById('descripcion').value.trim() : '';
    let buttonUsed = mode === 'directo' ? document.getElementById('gpuDirectBtn') : document.getElementById('gpuArquitectoBtn');
    const originalBtnText = buttonUsed ? buttonUsed.innerHTML : '';
    
    // --- 3.1 Detección Inteligente (Modos Puros y Audio) ---
    const isModoDirecto = document.getElementById('modoDirectoToggle') && document.getElementById('modoDirectoToggle').checked;
    const pureModeIds = ['pureFaceSwapToggle', 'pureRembgToggle', 'pureAdetailerToggle', 'pureDDColorToggle', 'pureUpscaleToggle', 'toggleLamaMode', 'iclight_enabled'];
	  const isPureMode = pureModeIds.some(id => {
		  const el = document.getElementById(id);
		  if (!el || !el.checked) return false;
		  const parentBlock = el.closest('[id$="Block"]') || el.parentElement;
		  return parentBlock && parentBlock.style.display !== 'none';
	  }) || esModeloSeedVR2Activo();

    if (typeof getActiveAudioConfig === 'function') {
        const audioConfig = getActiveAudioConfig();
        if (audioConfig === false) return; // Abortar
        
        // ¿Hay un archivo de VÍDEO cargado actualmente en el visor?
        const hayVideoCargadoEnVisor = (typeof window.currentVideoBase64 === 'string' && window.currentVideoBase64.length > 50);

        // ¿El usuario ha dejado VACÍO el prompt visual principal? (Quiere operar sobre el vídeo existente, no generar uno nuevo)
        const promptVisualPrincipal = isModoDirecto 
            ? (document.getElementById('posContent') ? document.getElementById('posContent').innerText.trim() : '')
            : ideaInicial;
        const sinPromptVisual = (promptVisualPrincipal === '');

        // Vamos a api_audio.php (ejecutarAudioAutonomo) en dos casos:
        // 1) Si NO marcó sincronizar con vídeo (quiere generar solo un .wav o un Foley)
        // 2) Si SÍ marcó sincronizar con vídeo, hay un vídeo cargado en el visor Y NO escribió prompt visual arriba (MODO DOBLAJE DE VÍDEO EXISTENTE)
        if (audioConfig && (!audioConfig.sync_with_video || (hayVideoCargadoEnVisor && sinPromptVisual))) {
            ejecutarAudioAutonomo(audioConfig, resDiv, buttonUsed, originalCategory);
            return; 
        }
    }
	
	// Si el Modo Dado Fijo está activo (en disparo simple o lote 2/4), tiramos el dado para la 1ª imagen
    const batchValPre = document.getElementById('batchSize') ? document.getElementById('batchSize').value : "1";
    if (window.dadoFijoActivo && mode === 'directo' && !isPureMode && batchValPre !== 'inf' && typeof window.tirarDadoSilencioso === 'function') {
        if (buttonUsed) {
            buttonUsed.disabled = true;
            buttonUsed.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> 🎲...';
        }
        const nuevaIdea = await window.tirarDadoSilencioso();
        if (nuevaIdea) ideaInicial = nuevaIdea;
    }

    // --- 3.2 Construcción del Modelo (Payload) y Validaciones ---
    let prompts;
    try {
        prompts = await _construirPayloadGpu(mode, ideaInicial, isModoDirecto, isPureMode, buttonUsed, originalBtnText);
    } catch (e) {
        if (window.loteBatchActivo && typeof window.detenerLoteBatch === 'function') window.detenerLoteBatch();
        
        if (e.message.startsWith('STOP_SILENT_MSG:')) {
            showError(e.message.replace('STOP_SILENT_MSG:', ''));
        } else if (e.message.startsWith('STOP_LOUD_MSG:')) {
            const data = JSON.parse(e.message.replace('STOP_LOUD_MSG:', ''));
            SwalDark.fire({icon: 'warning', title: data.title, text: data.text});
        }
        _actualizarBotonRender(buttonUsed, 'restaurar', originalBtnText);
        return;
    }

    // --- 3.3 Preparación Visual para Generar ---
    _actualizarBotonRender(buttonUsed, 'procesando');
    
    if (window.bucleInfinitoActivo || window.loteBatchActivo) {
        const txtParada = window.loteBatchActivo ? (GartyLang.btn_stop_batch || 'DETENER BATCH') : (GartyLang.btn_stop_inf || 'DETENER BUCLE ∞');
        buttonUsed.innerHTML = '<i class="bi bi-stop-circle-fill"></i> ' + txtParada;
        buttonUsed.classList.replace('btn-gpu', 'btn-danger');
        buttonUsed.classList.replace('btn-primary', 'btn-danger');
        buttonUsed.classList.replace('btn-warning', 'btn-danger');
        buttonUsed.classList.replace('btn-success', 'btn-danger');
        buttonUsed.classList.remove('text-dark', 'text-white');
        buttonUsed.classList.add('text-light');
        buttonUsed.disabled = false;
    }

    const currentModelCheck = document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : "";
    let limpiarPanel = false;
    if (window.loteBatchActivo && window.loteIndiceActual === 1) limpiarPanel = true;
    else if (!window.loteBatchActivo && window.ultimoModeloGenerado !== currentModelCheck) limpiarPanel = true;

    const hayColaActiva = Boolean(window.activeRadars && Object.keys(window.activeRadars).length > 0);
    if (limpiarPanel && !hayColaActiva) {
        resDiv.innerHTML = '';
        if (mode === 'directo' && resultsArea && !isModoDirecto) resultsArea.classList.add('d-none');
    }

    let pContainer = document.getElementById('livePreviewContainer');

    const modLower = currentModelCheck.toLowerCase();
    const isPureRembgVid = Boolean(document.getElementById('rembgToggle')?.checked && document.getElementById('pureRembgToggle')?.checked && typeof window.currentVideoBase64 === 'string' && window.currentVideoBase64.startsWith('data:video/'));
    if (!hayColaActiva) {
        window.isCurrentTaskVideo = (originalCategory === '[VIDEO]' || isPureRembgVid || modLower.includes('ltx') || modLower.includes('wan') || modLower.includes('cogvideo'));
    }

    const txtBadge = window.isCurrentTaskVideo 
        ? ((typeof GartyLang !== 'undefined' && GartyLang.gpu_animating_video) ? GartyLang.gpu_animating_video : 'Generando vídeo...')
        : ((typeof GartyLang !== 'undefined' && GartyLang.gpu_revealing_img) ? GartyLang.gpu_revealing_img : 'Revelando imagen...');
        
    const iconBadge = window.isCurrentTaskVideo ? "spinner-border spinner-border-sm" : "spinner-grow spinner-grow-sm";
    
    let imgSrc = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=";
    let filterStyle = "opacity: 0.2; filter: blur(8px);";

    // Si tenemos imagen base, la ponemos de fondo mientras llega el primer blob
    if (typeof currentImageBase64 !== 'undefined' && currentImageBase64) {
        imgSrc = currentImageBase64;
    } else if (window.bandejaArchivos && window.bandejaArchivos.length > 0) {
        imgSrc = window.bandejaArchivos[0];
    }

    if (!pContainer) {
        const htmlPreview = `
        <div id="livePreviewContainer" class="col-12 col-md-6" style="display:block;">
            <div class="img-container shadow border border-warning rounded p-1" style="position: relative; background: #010409; min-height: 256px; display: flex; justify-content: center; align-items: center; overflow: hidden;">
                <img id="livePreviewImg" src="${imgSrc}" class="result-image w-100 rounded" style="${filterStyle} transition: all 0.3s ease; object-fit: contain;">
                <div style="position: absolute; bottom: 15px; left: 15px; z-index: 50;">
                    <span class="badge bg-warning text-dark shadow-sm px-3 py-2"><span class="${iconBadge} me-2"></span>${txtBadge}<span id="wsProgressPercent" class="ms-1 fw-bold"></span></span>
                </div>
            </div>
        </div>`;
        
        let rowContainer = resDiv.querySelector('.row.g-3');
        if (!rowContainer) {
            resDiv.innerHTML = '<div class="row g-3"></div>' + resDiv.innerHTML;
            rowContainer = resDiv.querySelector('.row.g-3');
        }
        rowContainer.insertAdjacentHTML('beforeend', htmlPreview);
    } else if (!hayColaActiva) {
        const pImg = document.getElementById('livePreviewImg');
        if (pImg) {
            pContainer.style.display = 'block';
            pImg.src = imgSrc;
            pImg.style.cssText = `${filterStyle} transition: all 0.3s ease; object-fit: contain;`;
            
            const badgeSpan = pContainer.querySelector('.badge');
            if (badgeSpan) {
                badgeSpan.innerHTML = `<span class="${iconBadge} me-2"></span>${txtBadge}<span id="wsProgressPercent" class="ms-1 fw-bold"></span>`;
            }
            if (pContainer.parentElement) {
                pContainer.parentElement.appendChild(pContainer);
            }
        }
    }

    window.ultimoModeloGenerado = currentModelCheck;
    if (typeof startProgressBar === 'function') startProgressBar(20);
    
    // --- 3.4 Ensamble de la Petición y Opciones Avanzadas ---
    let fd = new FormData(); 
    fd.append('action', 'generar_imagen'); 
    fd.append('selector', originalCategory);
    fd.append('prompt', prompts.finalPrompt); 
    fd.append('negative_prompt', prompts.finalNegPrompt); 
    fd.append('descripcion_original', ideaInicial || prompts.finalPrompt); 
    fd.append('model_path', currentModelCheck);
    fd.append('async_mode', 'true'); 
    fd.append('client_id', window.comfyClientId); 
    
    // 🌟 VALIDACIÓN DE HUELLA EN MODO DIRECTO 🌟
    // Si el usuario renderiza directamente (sin pasar por el Arquitecto),
    // comprobamos aquí si la idea o el modelo han cambiado respecto a la última generación.
    const newFingerprint = (ideaInicial || prompts.finalPrompt) + "|" + currentModelCheck;
    
    // Captura segura del ID (prioriza el dataset inyectado, luego el global)
    let safeDbId = currentPromptId;
    
    if (buttonUsed && buttonUsed.dataset.dbid) {
        // Si venimos impulsados por el Arquitecto, confiamos ciegamente en el ID nuevo que nos ha dado
        safeDbId = parseInt(buttonUsed.dataset.dbid);
        delete buttonUsed.dataset.dbid; 
        currentSessionFingerprint = newFingerprint; // Sincronizamos la huella
    } else if (currentSessionFingerprint !== newFingerprint) {
        // Si venimos por clic directo del usuario y vemos que ha cambiado el texto o modelo,
        // CORTAMOS el cable con el historial viejo, forzando un bloque nuevo.
        safeDbId = 0; 
        currentPromptId = 0;
        currentSessionFingerprint = newFingerprint;
    }

    // Si ese historial_id ya tiene una generación activa en curso, abrimos un registro nuevo
    if (safeDbId > 0 && window.activeRadars && Object.values(window.activeRadars).some(r => Number(r.dbId) === Number(safeDbId))) {
        safeDbId = 0;
        currentPromptId = 0;
    }

    fd.append('session_fingerprint', currentSessionFingerprint);
    if (safeDbId > 0) fd.append('historial_id', safeDbId);

    fd = appendUIParametersToFormData(fd);

    if (typeof getActiveAudioConfig === 'function') {
        const audioConfig = getActiveAudioConfig();
        if (audioConfig !== null) fd.append('audio_params', JSON.stringify(audioConfig));
    }

    const numFrames = parseInt(document.getElementById('videoFramesInput')?.value) || 33;
    //const esLTX = currentModelCheck.toLowerCase().includes('ltx') || (document.getElementById('modelSelector')?.options[document.getElementById('modelSelector').selectedIndex]?.text.toLowerCase() || '').includes('ltx');
    
	const maxFramesPermitidos = (typeof window.obtenerLimiteFramesVideo === 'function')
        ? window.obtenerLimiteFramesVideo()
        : 121;

	const esPureRembg = Boolean(document.getElementById('rembgToggle')?.checked && document.getElementById('pureRembgToggle')?.checked);
    const storyboardCfg = (typeof window.obtenerConfigStoryboardActiva === 'function') ? window.obtenerConfigStoryboardActiva() : null;
    if (originalCategory === '[VIDEO]' && !esModeloSeedVR2Activo() && !esPureRembg && (storyboardCfg || numFrames > maxFramesPermitidos)) {
        if (typeof lanzarVideoEncadenado === 'function') {
            lanzarVideoEncadenado(fd, numFrames, maxFramesPermitidos, storyboardCfg).finally(() => _actualizarBotonRender(buttonUsed, 'restaurar', originalBtnText));
        }
        return;
    }

    const batchVal = document.getElementById('batchSize') ? document.getElementById('batchSize').value : "1";
	const seedVal = document.getElementById('seedInput') ? parseInt(document.getElementById('seedInput').value) : -1;

    // --- Módulo Bucle, Lote y Benchmark ---
    if (batchVal === 'inf') {
        window.bucleInfinitoActivo = true;
        window.configBucleInfinito = { fd: fd, resDiv: resDiv, buttonUsed: buttonUsed, originalCategory: originalCategory };
        
        buttonUsed.innerHTML = `<i class="bi bi-stop-circle-fill"></i> ${GartyLang.btn_stop_inf || 'DETENER BUCLE ∞'}`;
        buttonUsed.classList.replace('btn-gpu', 'btn-danger');
        buttonUsed.classList.replace('btn-primary', 'btn-danger');
        buttonUsed.classList.replace('btn-warning', 'btn-danger');
        buttonUsed.classList.replace('btn-success', 'btn-danger');
        buttonUsed.classList.remove('text-dark', 'text-white');
        buttonUsed.classList.add('text-light');
        buttonUsed.disabled = false;
        
        buttonUsed.onclick = window.detenerBucleInfinito;
        window.dispararTareaInfinita();
        if (!window.dadoFijoActivo) window.dispararTareaInfinita();
        return;
    }

    if (batchVal === '2' || batchVal === '4') {
        const total = parseInt(batchVal);
        let promptsLote = [{ pos: prompts.finalPrompt, neg: prompts.finalNegPrompt, orig: ideaInicial || prompts.finalPrompt }];

        // Si el Dado Fijo está activo, generamos antes las sorpresas restantes para no solapar Ollama con ComfyUI
        if (window.dadoFijoActivo && typeof window.obtenerPromptDadoProcesado === 'function') {
            for (let i = 1; i < total; i++) {
                if (buttonUsed) buttonUsed.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span> 🎲 (${i + 1}/${total})...`;
                const pExtra = await window.obtenerPromptDadoProcesado();
                if (pExtra) promptsLote.push(pExtra);
            }
        }

        for (let i = 0; i < total; i++) {
            let fdSingle = new FormData();
            fd.forEach((v, k) => fdSingle.append(k, v));
            fdSingle.set('batch_size', 1); 
            fdSingle.set('seed', (seedVal === -1 || isNaN(seedVal)) ? Math.floor(Math.random() * 9007199254740991) : (seedVal + i));
            if (window.dadoFijoActivo && promptsLote[i]) {
                fdSingle.set('prompt', promptsLote[i].pos);
                fdSingle.set('negative_prompt', promptsLote[i].neg);
                fdSingle.set('descripcion_original', promptsLote[i].orig);
                fdSingle.set('session_fingerprint', promptsLote[i].orig + "|" + currentModelCheck);
            }
            if (i > 0) fdSingle.delete('historial_id');
            await enviarTareaIndividualGpu(fdSingle, resDiv, buttonUsed, (i === 0 ? currentPromptId : 0), originalCategory, i + 1, total);
        }
        return;
    }

    if (batchVal === 'all') {
        const modelSelect = document.getElementById('modelSelector');
        const opciones = Array.from(modelSelect.options).filter(opt => opt.value !== "");
        if (opciones.length === 0) {
            showError(GartyLang.err_no_models_benchmark || "No hay modelos disponibles.");
            _actualizarBotonRender(buttonUsed, 'restaurar', originalBtnText);
            return;
        }
        const semillaFija = (seedVal === -1 || isNaN(seedVal)) ? Math.floor(Math.random() * 9007199254740991) : seedVal;
        for (let i = 0; i < opciones.length; i++) {
            let fdSingle = new FormData();
            fd.forEach((v, k) => fdSingle.append(k, v));
            fdSingle.set('batch_size', 1); fdSingle.set('model_path', opciones[i].value); fdSingle.set('seed', semillaFija); fdSingle.set('is_benchmark', 'true');
            if (i > 0) fdSingle.delete('historial_id');
            enviarTareaIndividualGpu(fdSingle, resDiv, buttonUsed, (i === 0 ? currentPromptId : 0), originalCategory, i + 1, opciones.length);
        }
        return;
    }
	
	if (batchVal === 'xy_lora' || batchVal === 'xy_denoise' || batchVal === 'xy_cfg') {
        const semillaFija = (seedVal === -1 || isNaN(seedVal)) ? Math.floor(Math.random() * 9007199254740991) : seedVal;
        let pasosXY = [];

        if (batchVal === 'xy_lora') {
            const lorasActivos = fd.getAll('lora_names[]');
            if (lorasActivos.length === 0) {
                SwalDark.fire({ icon: 'warning', title: GartyLang.swal_xy_title, text: GartyLang.swal_xy_no_lora });
                _actualizarBotonRender(buttonUsed, 'restaurar', originalBtnText);
                return;
            }
            [0.50, 0.75, 1.00].forEach(val => {
                pasosXY.push({
                    label: `LoRA: ${val.toFixed(2)}`,
                    apply: (f) => {
                        f.delete('lora_strengths_high[]');
                        f.delete('lora_strengths_low[]');
                        lorasActivos.forEach(() => {
                            f.append('lora_strengths_high[]', val);
                            f.append('lora_strengths_low[]', val);
                        });
                    }
                });
            });
        } else if (batchVal === 'xy_denoise') {
            if (!fd.has('init_image') && !fd.has('has_tray_images')) {
                SwalDark.fire({ icon: 'warning', title: GartyLang.swal_xy_title, text: GartyLang.swal_xy_no_img });
                _actualizarBotonRender(buttonUsed, 'restaurar', originalBtnText);
                return;
            }
            [0.40, 0.60, 0.80].forEach(val => {
                pasosXY.push({
                    label: `Denoise: ${val.toFixed(2)}`,
                    apply: (f) => {
                        f.set('denoise', val);
                        f.set('edit_tools_active', '1');
                    }
                });
            });
        } else if (batchVal === 'xy_cfg') {
            const modelSelEl = document.getElementById('modelSelector');
            const modelOpt = (modelSelEl && modelSelEl.selectedIndex >= 0) ? modelSelEl.options[modelSelEl.selectedIndex] : null;
            const modFullStr = modelOpt ? (modelOpt.text + ' ' + (modelOpt.dataset.archivo || '')).toLowerCase() : '';
            const esFlux = modFullStr.includes('flux') && !modFullStr.includes('chroma');

            if (esFlux) {
                [2.0, 3.5, 5.0].forEach(val => {
                    pasosXY.push({
                        label: `Guidance: ${val.toFixed(1)}`,
                        apply: (f) => f.set('flux_guidance', val)
                    });
                });
            } else {
                [3.5, 6.0, 8.5].forEach(val => {
                    pasosXY.push({
                        label: `CFG: ${val.toFixed(1)}`,
                        apply: (f) => f.set('cfg', val)
                    });
                });
            }
        }

        for (let i = 0; i < pasosXY.length; i++) {
            let fdSingle = new FormData();
            fd.forEach((v, k) => fdSingle.append(k, v));
            fdSingle.set('batch_size', 1);
            fdSingle.set('seed', semillaFija);
            if (i > 0) fdSingle.delete('historial_id');
            pasosXY[i].apply(fdSingle);
			// Usamos await para que los 3 tickets salgan en orden limpio y no choquen en la BD
            await enviarTareaIndividualGpu(fdSingle, resDiv, buttonUsed, (i === 0 ? currentPromptId : 0), originalCategory, i + 1, pasosXY.length, pasosXY[i].label);
        }
        return; // <-- IMPRESCINDIBLE PARA QUE NO LANCE UNA 4ª IMAGEN SIN ETIQUETA
    }
			
	// --- 3.5 Disparo Estándar (La tarea principal) ---
    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fd }); 
        const data = await res.json();
        
        const restaurarTrasError = () => {
            const pendientesBtn = Object.values(window.activeRadars || {}).filter(r => r.btnElement === buttonUsed).length;
            if (pendientesBtn > 0 && buttonUsed && !window.bucleInfinitoActivo && !window.loteBatchActivo) {
                const txtEncolar = (typeof GartyLang !== 'undefined' && GartyLang.btn_encolar_render) ? GartyLang.btn_encolar_render : 'Encolar otro';
                buttonUsed.innerHTML = `<i class="bi bi-plus-circle me-1"></i> ${txtEncolar} (${pendientesBtn})`;
                buttonUsed.disabled = false;
            } else {
                const textoSeguro = (typeof originalBtnText === 'string' && originalBtnText.includes('bi-plus-circle')) ? null : originalBtnText;
                _actualizarBotonRender(buttonUsed, 'restaurar', textoSeguro);
            }
        };

        if (data.error) {
            if (!window.activeRadars || Object.keys(window.activeRadars).length === 0) {
                if (typeof stopProgressBar === 'function') stopProgressBar();
                const orphanPreview = document.getElementById('livePreviewContainer');
                if (orphanPreview) orphanPreview.remove();
            }

            SwalDark.fire({ toast: false, position: 'center', icon: 'error', title: GartyLang.swal_gen_cancel_title, html: data.error, confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}` });
            restaurarTrasError();
            return;
        }

        if (data.status === 'ticket_issued' && data.prompt_id) {
            // FIX: Secuestro local de ID para evitar pisados asíncronos en colas rápidas
            const localDbId = data.historial_id || currentPromptId;
            currentPromptId = localDbId;

            const permiteEncolar = (!window.bucleInfinitoActivo && !window.loteBatchActivo);

            iniciarRadarGpu(data.prompt_id, resDiv, buttonUsed, localDbId, originalCategory, null, permiteEncolar);

            if (permiteEncolar && buttonUsed) {
                const enColaBtn = Object.values(window.activeRadars || {}).filter(r => r.btnElement === buttonUsed).length;
                buttonUsed.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> ${GartyLang.btn_procesando || ''} (${enColaBtn})`;
                setTimeout(() => {
                    if (window.bucleInfinitoActivo || window.loteBatchActivo) return;
                    const pendientesAhora = Object.values(window.activeRadars || {}).filter(r => r.btnElement === buttonUsed).length;
                    if (pendientesAhora > 0) {
                        const txtEncolar = (typeof GartyLang !== 'undefined' && GartyLang.btn_encolar_render) ? GartyLang.btn_encolar_render : '';
                        buttonUsed.innerHTML = `<i class="bi bi-plus-circle me-1"></i> ${txtEncolar} (${pendientesAhora})`;
                        buttonUsed.disabled = false;
                    }
                }, 1000);
            } else if (!window.bucleInfinitoActivo && !window.loteBatchActivo && buttonUsed) {
                buttonUsed.innerText = GartyLang.btn_procesando || '';
            }
        } else {
            if (!window.activeRadars || Object.keys(window.activeRadars).length === 0) {
                if (typeof stopProgressBar === 'function') stopProgressBar();
            }
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_gpu_err_title, text: GartyLang.swal_gpu_err_text, confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}` });
            restaurarTrasError();
        }
    } catch (e) {
        if (!window.activeRadars || Object.keys(window.activeRadars).length === 0) {
            if (typeof stopProgressBar === 'function') stopProgressBar();
            const orphanPreview = document.getElementById('livePreviewContainer');
            if (orphanPreview) orphanPreview.remove();
        }

        SwalDark.fire({ icon: 'error', title: GartyLang.swal_net_arq_title, text: `${GartyLang.swal_net_arq_text}${e.message}` });
        const textoSeguro = (typeof originalBtnText === 'string' && originalBtnText.includes('bi-plus-circle')) ? null : originalBtnText;
        _actualizarBotonRender(buttonUsed, 'restaurar', textoSeguro);
    }
}
// ==============================================================================

window.activeRadars = window.activeRadars || {};
window.bucleInfinitoActivo = false;
window.configBucleInfinito = null;

// --- LIMPIEZA Y RESTAURACIÓN UNIVERSAL DE BOTONES ---
window.restaurarBotonesGpu = function() {
    window.bucleInfinitoActivo = false;
    window.configBucleInfinito = null;
    window.loteBatchActivo = false;

    const btnDirecto = document.getElementById('gpuDirectBtn');
    if (btnDirecto) {
        btnDirecto.style.removeProperty('display');
        btnDirecto.innerHTML = '<i class="bi bi-lightning-fill"></i> ' + (typeof GartyLang !== 'undefined' && GartyLang.btn_renderizar ? GartyLang.btn_renderizar : 'Renderizar');
        btnDirecto.classList.remove('btn-danger', 'btn-warning'); 
        btnDirecto.classList.add('btn-gpu');
        btnDirecto.disabled = false;
        btnDirecto.onclick = () => { if (typeof runGpu === 'function') runGpu('directo'); };
    }

    const btnArq = document.getElementById('gpuArquitectoBtn');
    if (btnArq) {
        btnArq.innerHTML = '<i class="bi bi-gpu-card"></i> ' + (typeof GartyLang !== 'undefined' && GartyLang.btn_rendprompt ? GartyLang.btn_rendprompt : 'Arquitecto');
        btnArq.classList.remove('btn-danger', 'btn-warning');
        btnArq.classList.add('btn-gpu');
        btnArq.disabled = false;
        btnArq.onclick = () => { if (typeof runGpu === 'function') runGpu('arquitecto'); };
    }

   const selectorEl = document.getElementById('selector');
    if (selectorEl && typeof updateUIForSelector === 'function') {
        updateUIForSelector(selectorEl.value);
    }

    // 👇 NUEVO: Forzamos que se aplique la estética del Modo Directo SOLO si está encendido
    const isDirectToggleActive = document.getElementById('modoDirectoToggle')?.checked;
    if (isDirectToggleActive && typeof toggleModoIngreso === 'function') {
        toggleModoIngreso();
    }
    // 👆 HASTA AQUÍ 👆

    // SI LAMA ESTÁ ACTIVADO, RESTAURAMOS SU BOTÓN ROJO
    const toggleLama = document.getElementById('toggleLamaMode');
   if (toggleLama && toggleLama.checked && typeof toggleLamaUI === 'function') {
       toggleLamaUI(true);
   }

   // SI IC-LIGHT ESTÁ ACTIVADO, RESTAURAMOS SU BOTÓN NARANJA
   const toggleIcLight = document.getElementById('iclight_enabled');
   if (toggleIcLight && toggleIcLight.checked && typeof toggleIcLightUI === 'function') {
       toggleIcLightUI();
   }
};

// --- DETENER BUCLE INFINITO (Suave - Deja terminar lo que está en la VRAM) ---
window.detenerBucleInfinito = function() {
    window.restaurarBotonesGpu();
    SwalDark.fire({ icon: 'info', title: GartyLang.swal_loop_stop_title, text: GartyLang.swal_loop_stop_text, confirmButtonText: '<i class="bi bi-check2-circle"></i> ' + GartyLang.btn_entendido });
};

// --- PURGAR TAREA ATASCADA O COLA (En seco - Botón pequeño / Cancelar) ---
window.forzarCancelacionTarea = function() {
    window.activeRadars = {}; // Limpiamos el objeto de tareas activas
    if (typeof stopProgressBar === 'function') stopProgressBar();
    localStorage.removeItem('garty_tarea_pendiente'); 
    
    // 👇 Destruimos la previsualización de la pantalla al cancelar
    const livePrev = document.getElementById('livePreviewContainer');
    if (livePrev) { livePrev.style.display = 'none'; livePrev.remove(); }
    // 👆 HASTA AQUÍ 👆

    let fdCancel = new FormData();
    fdCancel.append('action', 'cancelar_tarea');
    fetch('procesar.php', { method: 'POST', body: fdCancel }).catch(e => console.warn(GartyLang.log_err_cancel_net || "Purga red:", e));

    window.restaurarBotonesGpu();

    SwalDark.fire({ icon: 'info', title: GartyLang.swal_kill_title, text: GartyLang.swal_kill_text, confirmButtonText: '<i class="bi bi-check2-circle"></i> ' + GartyLang.btn_entendido });
};

// --- DISPARADOR DE TAREAS INDIVIDUALES (Blindado contra fallos de red) ---
async function enviarTareaIndividualGpu(fd, resDiv, buttonUsed, dbId, originalCategory, numActual, total, xyLabel = null) {
    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fd }); 
        const data = await res.json();
        if (data.error) {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_gen_cancel_title, html: data.error });
            if (buttonUsed && Object.keys(window.activeRadars || {}).length === 0) {
                buttonUsed.disabled = false;
                buttonUsed.innerText = GartyLang.btn_generar;
            }
            return; 
        }
        if (data.status === 'ticket_issued' && data.prompt_id) {
            if (buttonUsed && numActual === 1) buttonUsed.innerText = `${GartyLang.btn_procesando} (1/${total})...`;
            iniciarRadarGpu(data.prompt_id, resDiv, buttonUsed, data.historial_id || dbId, originalCategory, xyLabel); 
        }
    } catch (e) { 
        console.error(GartyLang.log_err_single_task, e); 
        if (buttonUsed && Object.keys(window.activeRadars || {}).length === 0) {
            buttonUsed.disabled = false;
            buttonUsed.innerText = GartyLang.btn_generar;
        }
    }
}

window.dispararTareaInfinita = async function() {
    if (!window.bucleInfinitoActivo || !window.configBucleInfinito) return;
    const cfg = window.configBucleInfinito;
    
    let fdSingle = new FormData();
    cfg.fd.forEach((value, key) => fdSingle.append(key, value));
    fdSingle.set('batch_size', 1);
    fdSingle.set('seed', Math.floor(Math.random() * 9007199254740991));
    fdSingle.delete('historial_id'); // Cada vuelta del bucle infinito crea su propio registro y JSON

    if (window.dadoFijoActivo && typeof window.obtenerPromptDadoProcesado === 'function') {
        const pDado = await window.obtenerPromptDadoProcesado();
        if (!window.bucleInfinitoActivo || !window.configBucleInfinito) return;
        if (pDado) {
            fdSingle.set('prompt', pDado.pos);
            fdSingle.set('negative_prompt', pDado.neg);
            fdSingle.set('descripcion_original', pDado.orig);
            fdSingle.set('session_fingerprint', pDado.orig + "|" + (fdSingle.get('model_path') || ''));
        }
    }
    
    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fdSingle }); 
        const data = await res.json();
        if (data.status === 'ticket_issued' && data.prompt_id) {
            iniciarRadarGpu(data.prompt_id, cfg.resDiv, null, data.historial_id || 0, cfg.originalCategory); 
        }
    } catch (e) { console.error(GartyLang.log_err_inf_loop, e); }
};

// ==============================================================================
// 🎟️ GESTOR DE COLA MULTI-TICKET EN LOCALSTORAGE
// ==============================================================================
window.obtenerTicketsPendientes = function() {
    try {
        const raw = localStorage.getItem('garty_tarea_pendiente');
        if (!raw) return [];
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : (parsed && parsed.prompt_id ? [parsed] : []);
    } catch (e) {
        return [];
    }
};

window.registrarTicketPendiente = function(promptId, dbId, categoria) {
    if (!promptId) return;
    const lista = window.obtenerTicketsPendientes();
    if (!lista.some(t => t.prompt_id === promptId)) {
        lista.push({ prompt_id: promptId, db_id: dbId || 0, categoria: categoria || '[SDXL]' });
        localStorage.setItem('garty_tarea_pendiente', JSON.stringify(lista));
    }
};

window.eliminarTicketPendiente = function(promptId) {
    const lista = window.obtenerTicketsPendientes().filter(t => t.prompt_id !== promptId);
    if (lista.length > 0) {
        localStorage.setItem('garty_tarea_pendiente', JSON.stringify(lista));
    } else {
        localStorage.removeItem('garty_tarea_pendiente');
    }
};

// Resurrección automática de tickets si el usuario recarga index.php o vuelve desde el Historial
document.addEventListener('DOMContentLoaded', () => {
    const pendientes = window.obtenerTicketsPendientes();
    if (pendientes.length > 0) {
        const resDiv = document.getElementById('imageResult');
        const resultsArea = document.getElementById('results');
        const btnDirecto = document.getElementById('gpuDirectBtn');
        if (resultsArea) resultsArea.classList.remove('d-none');
        if (typeof startProgressBar === 'function') startProgressBar(15);

        pendientes.forEach(t => {
            if (!window.activeRadars || !window.activeRadars[t.prompt_id]) {
                iniciarRadarGpu(t.prompt_id, resDiv, btnDirecto, t.db_id || 0, t.categoria || '[SDXL]');
                window.recolectarImagenGpu(t.prompt_id, true);
            }
        });
    }
});

// ==============================================================================
// 🛡️ SISTEMA DE RECUPERACIÓN DE ATASCOS (WATCHDOG PACIENTE)
// ==============================================================================

window.abortarRadarPorAtasco = function(promptId, tarea, isPolling, errorMsg = null) {
    delete window.activeRadars[promptId];
    window.eliminarTicketPendiente(promptId);

    if (Object.keys(window.activeRadars).length === 0) {
        if (typeof stopProgressBar === 'function') stopProgressBar();
        const statusContainer = document.getElementById('progressContainer');
        if (statusContainer) statusContainer.classList.add('d-none');
        
        const orphanPreview = document.getElementById('livePreviewContainer');
        if (orphanPreview) orphanPreview.remove();
        
        if (tarea.btnElement && !window.bucleInfinitoActivo && !window.loteBatchActivo) {
            const txtAtasco = typeof GartyLang !== 'undefined' && GartyLang.radar_btn_timeout ? GartyLang.radar_btn_timeout : 'Atasco detectado';
            tarea.btnElement.innerHTML = `<i class="bi bi-exclamation-triangle"></i> ${txtAtasco}`; 
            
            tarea.btnElement.classList.add('btn-danger');
            tarea.btnElement.classList.remove('btn-gpu', 'btn-primary', 'btn-warning', 'btn-success');
            
            setTimeout(() => { 
                tarea.btnElement.innerHTML = '<i class="bi bi-lightning-fill"></i> ' + (typeof GartyLang !== 'undefined' && GartyLang.btn_renderizar ? GartyLang.btn_renderizar : 'Renderizar'); 
                tarea.btnElement.classList.remove('btn-danger');
                tarea.btnElement.classList.add('btn-gpu');
                tarea.btnElement.disabled = false; 
            }, 4000);
        }
    }
    if (!isPolling) {
        const tit = typeof GartyLang !== 'undefined' && GartyLang.swal_timeout_title ? GartyLang.swal_timeout_title : 'Atasco en ComfyUI';
        let txt = typeof GartyLang !== 'undefined' && GartyLang.swal_timeout_text ? GartyLang.swal_timeout_text : 'La GPU se ha quedado colgada o está tardando demasiado. Se ha liberado la interfaz.';
        if (errorMsg && errorMsg !== "Timeout extremo") txt += `<br><br><small class="swal2-html-container" style="opacity: 0.5;">${errorMsg}</small>`;
        
        const btnOk = typeof GartyLang !== 'undefined' && GartyLang.btn_entendido ? GartyLang.btn_entendido : 'Entendido';
        SwalDark.fire({ icon: 'warning', title: tit, html: txt, confirmButtonText: `<i class="bi bi-check2-circle"></i> ${btnOk}` });
    }
};

function iniciarRadarGpu(promptId, targetDiv, btnElement, dbId, originalCategory, xyLabel = null, allowEnqueue = false) {
    if (stopProgressTimeout) {
        clearTimeout(stopProgressTimeout);
        stopProgressTimeout = null;
    }
    window.activeRadars = window.activeRadars || {};
    const yaHabiaActivos = Object.keys(window.activeRadars).length > 0;

    const pContainer = document.getElementById('progressContainer');
    if (pContainer) {
        pContainer.classList.remove('d-none');
        pContainer.style.display = 'block';
    }
    const pText = document.getElementById('progressText');
    if (pText && !yaHabiaActivos) {
        pText.innerHTML = `<span style="color: #0dcaf0 !important; font-weight: bold;">${typeof GartyLang !== 'undefined' && GartyLang.radar_msg_rendering ? GartyLang.radar_msg_rendering : 'Renderizando...'} (${promptId})</span>`;
    }

    window.registrarTicketPendiente(promptId, dbId, originalCategory);

    window.activeRadars[promptId] = {
        targetDiv: targetDiv,
        btnElement: btnElement,
        dbId: dbId,
        originalCategory: originalCategory,
        xyLabel: xyLabel,
        allowEnqueue: Boolean(allowEnqueue),
        intentosRadar: 0,
        ultimaActividad: Date.now()
    };
    
    // Perro Guardián Global
    if (!window.radarWatchdog) {
        window.radarWatchdog = setInterval(() => {
            const now = Date.now();
            for (const [pId, tarea] of Object.entries(window.activeRadars)) {
                if (now - tarea.ultimaActividad > 60000) {
                    tarea.ultimaActividad = now; 
                    window.recolectarImagenGpu(pId, true);
                }
            }
            if (Object.keys(window.activeRadars).length === 0) {
                clearInterval(window.radarWatchdog);
                window.radarWatchdog = null;
                if (typeof stopProgressBar === 'function') stopProgressBar();
                const progCont = document.getElementById('progressContainer');
                if (progCont) progCont.classList.add('d-none');
            }
        }, 5000);
    }
}

window.recolectarImagenGpu = async function(promptId, isPolling = false) {
    const tarea = window.activeRadars ? window.activeRadars[promptId] : null;
    if (!tarea || tarea.isFetching || tarea.completed) return; 

    tarea.isFetching = true;
    tarea.ultimaActividad = Date.now();

    let fd = new FormData(); 
    fd.append('action', 'check_ticket'); 
    fd.append('prompt_id', promptId); 
    fd.append('historial_id', tarea.dbId || 0);
    const formatInput = document.getElementById('imageFormatInput');
    if (formatInput) fd.append('image_format', formatInput.value);

    try {
        let res = await fetch('procesar.php', { method: 'POST', body: fd }); 
        let data = await res.json();
        
        if (data.error) {
            window.abortarRadarPorAtasco(promptId, tarea, isPolling, data.error);
            return; 
        }

        if (data.status === 'completed') {
            if (tarea.completed) return; // Evita doble pintado si WebSocket y Polling llegan a la vez
            tarea.completed = true;
            delete window.activeRadars[promptId];
            window.eliminarTicketPendiente(promptId);
            
            if (window.bucleInfinitoActivo && typeof window.dispararTareaInfinita === 'function') {
                window.dispararTareaInfinita();
            } else if (window.loteBatchActivo && typeof window.siguienteTareaBatch === 'function') {
                setTimeout(window.siguienteTareaBatch, 1500); 
            }

            const salidas = data.images || data.audios || data.files || [];
            if (salidas.length > 0) {
                const currentCategory = document.getElementById('selector').value; let htmlElements = '';
                salidas.forEach(img => {
                    const isChatMode = (tarea.originalCategory === '[CHAT]');
                    htmlElements += construirTarjetaImagen(img, tarea.dbId, isChatMode, false, null, tarea.xyLabel);
                });

                if (currentCategory === tarea.originalCategory || tarea.originalCategory === '[AUDIO]') {
                    if (tarea.targetDiv) {
                        let rowContainer = tarea.targetDiv.querySelector('.row.g-3');
                        if (!rowContainer) {
                            tarea.targetDiv.innerHTML = '<div class="row g-3"></div>';
                            rowContainer = tarea.targetDiv.querySelector('.row.g-3');
                        }
                        
                        const livePrev = tarea.targetDiv.querySelector('#livePreviewContainer');
                        if (livePrev) { livePrev.style.display = 'none'; livePrev.remove(); }
                        
                        rowContainer.insertAdjacentHTML('beforeend', htmlElements);
                    }
                    const gpuArea = document.getElementById('gpuActionArea'); if (gpuArea) gpuArea.classList.remove('d-none');
                } else {
                    let asyncGallery = document.getElementById('asyncGallery');
                    if (!asyncGallery) {
                        asyncGallery = document.createElement('div'); asyncGallery.id = 'asyncGallery';
                        const cardBody = document.querySelector('.card-body'); if (cardBody) cardBody.prepend(asyncGallery);
                    }
                    const txtAsyncDone = typeof GartyLang !== 'undefined' && GartyLang.radar_async_done ? GartyLang.radar_async_done : 'Tarea asíncrona completada';
                    let galleryHtml = `
                    <div class="alert alert-info border-info shadow-sm p-3 mb-4" style="background-color: #010409;">
                        <div class="d-flex justify-content-between align-items-center mb-3 border-bottom border-info pb-2">
                            <strong class="text-info"><i class="bi bi-stars"></i> ${txtAsyncDone} (${promptId})</strong>
                            <button type="button" class="btn-close btn-close-white" onclick="this.parentElement.parentElement.remove()"></button>
                        </div>
                        <div class="row g-3">${htmlElements}</div>
                    </div>`;
                    asyncGallery.innerHTML = galleryHtml + asyncGallery.innerHTML;
                }
                
                if (document.hidden) {
                    const txtFreeTitle = typeof GartyLang !== 'undefined' && GartyLang.notif_gpu_free_title ? GartyLang.notif_gpu_free_title : '¡GPU Liberada!';
                    const txtFreeText = typeof GartyLang !== 'undefined' && GartyLang.notif_gpu_free_text ? GartyLang.notif_gpu_free_text : 'Tu tarea ha terminado.';
                    if (!window.loteBatchActivo && typeof tocarCampana === 'function') tocarCampana();
                    if (!window.loteBatchActivo && typeof avisarAlSistema === 'function') avisarAlSistema(txtFreeTitle, txtFreeText, salidas[0]);
                }

                let toastContainer = document.getElementById('gpuToastContainer');
                if (!toastContainer) {
                    toastContainer = document.createElement('div'); toastContainer.id = 'gpuToastContainer';
                    toastContainer.style.cssText = 'position: fixed; top: 80px; right: 20px; z-index: 99999; display: flex; flex-direction: column; gap: 10px; pointer-events: none;';
                    document.body.appendChild(toastContainer);
                }

                let imgDataToast = salidas[0]; let toastMediaHtml = '';
                if (typeof imgDataToast === 'object' && imgDataToast !== null) {
                    imgDataToast = imgDataToast.imagen_path || imgDataToast.filename || JSON.stringify(imgDataToast);
                }
                
                if (typeof imgDataToast === 'string' && imgDataToast.length < 500 && imgDataToast.includes('.')) {
                    let lowerPath = imgDataToast.toLowerCase();
                    if (lowerPath.endsWith('.mp4') || lowerPath.endsWith('.webm') || lowerPath.endsWith('.mov')) {
                        toastMediaHtml = `<video src="galeria/${imgDataToast}" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px; margin-right: 15px; border: 2px solid white; background: #000;" muted autoplay loop playsinline></video>`;
                    } else if (lowerPath.endsWith('.wav') || lowerPath.endsWith('.mp3') || lowerPath.endsWith('.flac') || lowerPath.endsWith('.ogg')) {
                        toastMediaHtml = `<div style="width: 50px; height: 50px; border-radius: 5px; margin-right: 15px; border: 2px solid white; background: #161b22; display: flex; align-items: center; justify-content: center; flex-shrink: 0;"><i class="bi bi-music-note-beamed text-info fs-3"></i></div>`;
                    } else { 
                        toastMediaHtml = `<img src="galeria/${imgDataToast}" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px; margin-right: 15px; border: 2px solid white;">`; 
                    }
                } else {
                    toastMediaHtml = `<div style="width: 50px; height: 50px; border-radius: 5px; margin-right: 15px; border: 2px solid white; background: #161b22; display: flex; align-items: center; justify-content: center; flex-shrink: 0;"><i class="bi bi-check2-circle text-success fs-3"></i></div>`;
                }

                const txtFreeTitle = typeof GartyLang !== 'undefined' && GartyLang.notif_gpu_free_title ? GartyLang.notif_gpu_free_title : 'GPU Liberada';
                const txtFreeText = typeof GartyLang !== 'undefined' && GartyLang.notif_gpu_free_text ? GartyLang.notif_gpu_free_text : 'Tu tarea está lista.';

                const toast = document.createElement('div'); toast.className = 'toast show align-items-center text-bg-success border-0 shadow-lg'; toast.style.pointerEvents = 'auto';
                toast.innerHTML = `<div class="d-flex"><div class="toast-body d-flex align-items-center">${toastMediaHtml}<div><strong class="fs-6">${txtFreeTitle}</strong><br><small>${txtFreeText}</small></div></div><button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="this.parentElement.parentElement.remove()"></button></div>`;
                toastContainer.appendChild(toast); setTimeout(() => { if(toast.parentElement) toast.remove(); }, 10000);

                const pendientesTotales = Object.keys(window.activeRadars).length;
                const pendientesMismoBoton = Object.values(window.activeRadars).filter(r => r.btnElement === tarea.btnElement).length;

                if (pendientesTotales === 0 && !window.bucleInfinitoActivo && !window.loteBatchActivo) {
                    if (typeof stopProgressBar === 'function') stopProgressBar();
                } else if (pendientesTotales > 0) {
                    const nextPromptId = Object.keys(window.activeRadars)[0];
                    const pTextNext = document.getElementById('progressText');
                    if (pTextNext && nextPromptId) {
                        pTextNext.innerHTML = `<span style="color: #0dcaf0 !important; font-weight: bold;">${typeof GartyLang !== 'undefined' && GartyLang.radar_msg_rendering ? GartyLang.radar_msg_rendering : 'Renderizando...'} (${nextPromptId})</span>`;
                    }
                }

                if (tarea.btnElement && !window.bucleInfinitoActivo && !window.loteBatchActivo) {
                    if (pendientesMismoBoton === 0) {
                        tarea.btnElement.innerText = typeof GartyLang !== 'undefined' && GartyLang.radar_btn_completed ? GartyLang.radar_btn_completed : '¡Completado!';
                        if (tarea.allowEnqueue) tarea.btnElement.disabled = false;
                        setTimeout(() => {
                            if (window.bucleInfinitoActivo || window.loteBatchActivo) return;
                            const aunSinPendientes = Object.values(window.activeRadars || {}).filter(r => r.btnElement === tarea.btnElement).length === 0;
                            if (!aunSinPendientes) return;
                            const esCatVideo = (document.getElementById('selector')?.value === '[VIDEO]');
                            let icon = esCatVideo ? '<i class="bi bi-film"></i> ' : '<i class="bi bi-lightning-fill"></i> ';
                            let text = esCatVideo
                                ? (typeof GartyLang !== 'undefined' && GartyLang.btn_video_directo ? GartyLang.btn_video_directo : '')
                                : (typeof GartyLang !== 'undefined' && GartyLang.btn_renderizar ? GartyLang.btn_renderizar : '');
                            if (tarea.btnElement.id === 'gpuArquitectoBtn') {
                                icon = esCatVideo ? '<i class="bi bi-film"></i> ' : '<i class="bi bi-gpu-card"></i> ';
                                text = esCatVideo
                                    ? (typeof GartyLang !== 'undefined' && GartyLang.btn_render_video ? GartyLang.btn_render_video : '')
                                    : (typeof GartyLang !== 'undefined' && GartyLang.btn_rendprompt ? GartyLang.btn_rendprompt : '');
                            }
                            tarea.btnElement.innerHTML = icon + text;
                            tarea.btnElement.disabled = false;
                        }, 3000);
                    } else {
                        const modoEncolarActivo = tarea.allowEnqueue || Object.values(window.activeRadars).some(r => r.btnElement === tarea.btnElement && r.allowEnqueue);
                        if (modoEncolarActivo) {
                            const txtEncolar = (typeof GartyLang !== 'undefined' && GartyLang.btn_encolar_render) ? GartyLang.btn_encolar_render : 'Encolar otro';
                            tarea.btnElement.innerHTML = `<i class="bi bi-plus-circle me-1"></i> ${txtEncolar} (${pendientesMismoBoton})`;
                            tarea.btnElement.disabled = false;
                        } else {
                            const txtRestantes = (typeof GartyLang !== 'undefined' && GartyLang.lbl_remaining) ? GartyLang.lbl_remaining : 'quedan';
                            tarea.btnElement.innerText = `${typeof GartyLang !== 'undefined' && GartyLang.btn_procesando ? GartyLang.btn_procesando : 'Procesando...'} (${txtRestantes} ${pendientesMismoBoton})...`;
                        }
                    }
                }
            } else {
                if (tarea.btnElement && data.status !== 'processing' && !window.bucleInfinitoActivo && !window.loteBatchActivo) {
                    const txtNoImg = typeof GartyLang !== 'undefined' && GartyLang.btn_gpu_free_no_images ? GartyLang.btn_gpu_free_no_images : 'Fallo. Sin imágenes.';
                    tarea.btnElement.innerHTML = `<i class="bi bi-exclamation-triangle"></i> ${txtNoImg}`;
                    tarea.btnElement.classList.add('btn-danger');
                    tarea.btnElement.classList.remove('btn-gpu', 'btn-primary');
                    setTimeout(() => {
                        if (window.bucleInfinitoActivo || window.loteBatchActivo) return;
                        const esCatVideo = (document.getElementById('selector')?.value === '[VIDEO]');
                        const esArq = (tarea.btnElement.id === 'gpuArquitectoBtn');
                        let icon = esCatVideo ? '<i class="bi bi-film"></i> ' : '<i class="bi bi-lightning-fill"></i> ';
                        let text = esCatVideo
                            ? (typeof GartyLang !== 'undefined' && GartyLang.btn_video_directo ? GartyLang.btn_video_directo : '')
                            : (typeof GartyLang !== 'undefined' && GartyLang.btn_renderizar ? GartyLang.btn_renderizar : '');

                        if (esArq) {
                            icon = esCatVideo ? '<i class="bi bi-film"></i> ' : '<i class="bi bi-gpu-card"></i> ';
                            text = esCatVideo
                                ? (typeof GartyLang !== 'undefined' && GartyLang.btn_render_video ? GartyLang.btn_render_video : '')
                                : (typeof GartyLang !== 'undefined' && GartyLang.btn_rendprompt ? GartyLang.btn_rendprompt : '');
                        }

                        tarea.btnElement.innerHTML = icon + text;
                        tarea.btnElement.classList.remove('btn-danger');
                        tarea.btnElement.classList.add(esArq ? (esCatVideo ? 'btn-warning' : 'btn-primary') : 'btn-gpu');
                        tarea.btnElement.disabled = false;
                    }, 4000);
				}	
                if (tarea.targetDiv) {
                    const livePrev = tarea.targetDiv.querySelector('#livePreviewContainer');
                    if (livePrev) { livePrev.style.display = 'none'; livePrev.remove(); }
                }
            }
        } else if (data.status === 'processing') {
            tarea.isFetching = false;
            tarea.erroresRed = 0; // Reiniciamos contador de fallos de red porque el servidor responde bien
            tarea.intentosRadar = (tarea.intentosRadar || 0) + 1;
            
            // 900 intentos * 2s = 30 minutos de margen para vídeos largos de Wan (Doble KSampler + Audio)
            if (tarea.intentosRadar > 900) {
                window.abortarRadarPorAtasco(promptId, tarea, false, "Timeout extremo");
            } else {
                setTimeout(() => window.recolectarImagenGpu(promptId, isPolling), 2000);
            }
        }
    } catch (e) {
        tarea.isFetching = false;
        console.warn(typeof GartyLang !== 'undefined' && GartyLang.log_radar_net_crit ? GartyLang.log_radar_net_crit : 'Radar de GPU cortó conexión:', e); 
        tarea.erroresRed = (tarea.erroresRed || 0) + 1;
        
        // Solo abortamos si hay 15 errores de red CONSECUTIVOS
        if (tarea.erroresRed > 15) { 
            window.abortarRadarPorAtasco(promptId, tarea, false, GartyLang.err_radar_net_continuous || "Error de red continuo");
        } else {
            setTimeout(() => window.recolectarImagenGpu(promptId, isPolling), 3000);
        }
    }
};

// --- CONSTRUCTOR DE IMÁGENES ---
function construirTarjetaImagen(imgData, dbId = 0, isChat = false, isVision = false, serverFilename = null, xyLabel = null) {	
    if (!imgData) {
        console.error(GartyLang.log_err_img_null);
        return `<div class="alert alert-danger m-3 shadow"><i class="bi bi-exclamation-triangle-fill"></i> ${GartyLang.err_empty_result_ffmpeg}</div>`;
    }
    if (typeof imgData === 'object') { imgData = imgData.imagen_path || imgData.filename || JSON.stringify(imgData); }

    const prefix = isChat ? 'byGartyChat_' : 'byGarty_';
    const selectorEl = document.getElementById('selector'); const currentCat = selectorEl ? selectorEl.value : '';
    let isVideo = false; let isAnimatedWebp = false; let mediaSrc = ''; let extension = 'png';
    let isAudio = false; 

    // --- ENLAZAR EL JSON EXACTO POR ID ---
    let jsonDownloadUrl = ''; 
    if (dbId > 0) {
        jsonDownloadUrl = `galeria/workflow_${dbId}.json`;
    }
    // -------------------------------------
    const isFilePath = typeof imgData === 'string' && imgData.length < 500 && imgData.includes('.');
    
    if (isFilePath) {
        const lowerPath = imgData.toLowerCase();
        isVideo = lowerPath.endsWith('.mp4') || lowerPath.endsWith('.webm') || lowerPath.endsWith('.mov');
        isAudio = lowerPath.endsWith('.wav') || lowerPath.endsWith('.mp3') || lowerPath.endsWith('.flac');
        isAnimatedWebp = lowerPath.endsWith('.webp') && currentCat === '[VIDEO]';
        mediaSrc = `galeria/${imgData}`; 
        extension = isVideo ? 'mp4' : (isAudio ? (lowerPath.endsWith('.flac') ? 'flac' : (lowerPath.endsWith('.mp3') ? 'mp3' : 'wav')) : (lowerPath.endsWith('.webp') ? 'webp' : 'png'));
    } else {
        if (imgData.startsWith('data:video')) { isVideo = true; } 
        else if (imgData.startsWith('data:audio')) { isAudio = true; } 
        else if (imgData.startsWith('data:image')) { isVideo = false; if (imgData.includes('webp') && currentCat === '[VIDEO]') isAnimatedWebp = true; } 
        else {
            const isPNG = typeof imgData === 'string' && imgData.startsWith('iVBORw0KGgo');
            const isJPEG = typeof imgData === 'string' && imgData.startsWith('/9j/');
            const isWebP = typeof imgData === 'string' && imgData.startsWith('UklGR');
            const isGIF = typeof imgData === 'string' && imgData.startsWith('R0lGOD');
            if (!isPNG && !isJPEG && !isWebP && !isGIF && imgData.startsWith('UklGR')) {
                if (currentCat === '[AUDIO]') isAudio = true;
                else if (currentCat === '[VIDEO]') isAnimatedWebp = true;
            } else {
                isVideo = !isPNG && !isJPEG && !isWebP && !isGIF && !isAudio; 
            }
        }
        if (isVideo) { mediaSrc = imgData.startsWith('data:') ? imgData : `data:video/mp4;base64,${imgData}`; extension = 'mp4'; } 
        else if (isAudio) { mediaSrc = imgData.startsWith('data:') ? imgData : `data:audio/wav;base64,${imgData}`; extension = 'wav'; } 
        else if (isAnimatedWebp) { mediaSrc = imgData.startsWith('data:') ? imgData : `data:image/webp;base64,${imgData}`; extension = 'webp'; } 
        else { mediaSrc = imgData.startsWith('data:') ? imgData : `data:image/png;base64,${imgData}`; extension = 'png'; }
    }
    
    let mediaTag = '';
    if (isVideo) {
        mediaTag = `<video src="${mediaSrc}" onclick="if(typeof abrirVisor === 'function') abrirVisor(this.src)" style="cursor: pointer;" class="result-image w-100" muted loop autoplay playsinline onmouseover="this.play()" onmouseout="this.pause()"></video>`;
    } else if (isAudio) {
        mediaTag = `
        <div class="d-flex flex-column align-items-center justify-content-center p-4 bg-dark w-100 rounded border border-secondary" style="min-height: 180px;">
            <i class="bi bi-music-note-beamed fs-1 text-info mb-3"></i>
            <audio src="${mediaSrc}" controls class="w-100 shadow-sm"></audio>
        </div>`;
    } else {
        mediaTag = `<img src="${mediaSrc}" onclick="if(typeof abrirVisor === 'function') abrirVisor(this.src)" style="cursor: zoom-in;" class="result-image w-100">`;
    }

    const showMergeCheckbox = isVideo || isAnimatedWebp || isAudio;

    return `
    <div class="${isChat ? 'col-6' : 'col-12 col-md-6'}">
        <div class="img-container shadow m-0 ${!isChat ? 'border border-info rounded' : ''}" style="position: relative;">
            ${mediaTag}${xyLabel ? `<div style="position: absolute; top: 10px; left: 50%; transform: translateX(-50%); z-index: 55; pointer-events: none;"><span class="badge bg-dark border border-warning text-warning shadow px-3 py-1" style="font-size: 0.8rem;">🧪 ${xyLabel}</span></div>` : ''}
            ${showMergeCheckbox ? `<div style="position: absolute; top: 10px; left: 10px; z-index: 50;"><input type="checkbox" class="form-check-input shadow border border-dark merge-checkbox" style="width: 25px; height: 25px; cursor: pointer; border: 2px solid #0dcaf0;" value="${imgData}" onchange="if(typeof toggleVideoFusion === 'function') toggleVideoFusion(this.value, this.checked)" title="${GartyLang.gal_title_select_merge}"></div>` : ''}
            <a href="javascript:void(0)" onclick="if(typeof togglePublic === 'function') togglePublic(${dbId}, this)" class="btn-pub-img" title="${GartyLang.btn_pub_gallery}"><i class="bi bi-globe"></i></a>
            <a href="javascript:void(0)" onclick="if(typeof toggleFavorito === 'function') toggleFavorito(${dbId}, this)" class="btn-fav-img" title="${GartyLang.btn_fav_img}"><i class="bi bi-heart"></i></a>
            
			<!-- Contenedor Flex para la derecha (JSON + Descarga) -->
            <div style="position: absolute; bottom: 10px; right: 10px; display: flex; gap: 8px; z-index: 50;">
                ${jsonDownloadUrl ? `<a href="${jsonDownloadUrl}" target="_blank" class="btn-fab" style="position: relative; right: auto; bottom: auto; background-color: #212529; color: #0dcaf0; border: 1px solid #0dcaf0;" title="${GartyLang.btn_download_json || 'Descargar Workflow (JSON)'}"><i class="bi bi-braces"></i></a>` : ''}
                <a href="${mediaSrc}" download="${prefix}${Date.now()}.${extension}" class="btn-fab btn-download-img-fab" style="position: relative; right: auto; bottom: auto;"><i class="bi bi-download"></i></a>
            </div>
			
            ${!isChat ? `
            <div style="position: absolute; bottom: 10px; left: 10px; display: flex; gap: 6px; z-index: 50;">
                ${!isVision ? `
                <a href="javascript:void(0)" onclick="enviarImagenA('${mediaSrc}', 'principal')" class="btn btn-sm btn-danger rounded-circle shadow" style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; opacity: 0.9;" title="${GartyLang.btn_edit_inpaint}"><i class="bi bi-brush"></i></a>
                ` : ''}
                ${!isVision && isVideo ? `
                <a href="javascript:void(0)" onclick="if(typeof enviarVideoAFoley === 'function') enviarVideoAFoley('${mediaSrc}')" class="btn btn-sm btn-info rounded-circle shadow" style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; opacity: 0.9;" title="${GartyLang.btn_send_foley || 'Sonorizar Vídeo con Foley (Hunyuan)'}"><i class="bi bi-volume-up-fill text-dark"></i></a>
                ` : ''}
                ${!isVision && !showMergeCheckbox ? `
                <a href="javascript:void(0)" onclick="enviarImagenA('${mediaSrc}', 'reactor')" class="btn btn-sm btn-warning rounded-circle shadow" style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; opacity: 0.9;" title="${GartyLang.btn_use_face || 'Usar como Rostro'}"><i class="bi bi-person-bounding-box text-dark"></i></a>
                <a href="javascript:void(0)" onclick="enviarImagenA('${mediaSrc}', 'ipadapter')" class="btn btn-sm btn-info rounded-circle shadow" style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; opacity: 0.9;" title="${GartyLang.btn_use_style || 'Usar en IP-Adapter'}"><i class="bi bi-images text-dark"></i></a>
                <a href="javascript:void(0)" onclick="enviarImagenA('${mediaSrc}', 'controlnet')" class="btn btn-sm btn-success rounded-circle shadow" style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; opacity: 0.9;" title="${GartyLang.btn_use_cn || 'Usar en ControlNet'}"><i class="bi bi-magnet text-light"></i></a>
                ` : ''}
                ${!isAudio ? `<a href="javascript:void(0)" onclick="if(typeof prepararComparacion === 'function') prepararComparacion('${mediaSrc}', this)" class="btn btn-sm btn-secondary rounded-circle shadow btn-compare-ab" style="width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; opacity: 0.9;" title="${GartyLang.btn_compare_ab}"><i class="bi bi-symmetry-vertical"></i></a>` : ''}
            </div>
            ` : ''}
        </div>
    </div>`;
}

async function enviarImagenA(mediaSrc, destino) {
    if (!mediaSrc) return;
    
    // 🌟 LA AUTOPISTA UNIFICADA PARA EL PANEL PRINCIPAL 🌟
    // Si el destino es 'principal', simulamos una subida física en el input.
    // Esto hace que pase por la puerta grande: limpia insignias, crea franjas, detecta vídeos y respeta la multicarga.
    if (destino === 'principal') {
        try {
            if (typeof SwalDark !== 'undefined') SwalDark.fire({ title: typeof GartyLang !== 'undefined' && GartyLang.swal_prep_img ? GartyLang.swal_prep_img : 'Preparando...', toast: true, position: 'top-end', showConfirmButton: false, timer: 1500 });
            
            const response = await fetch(mediaSrc);
            const blob = await response.blob();
            
            let mimeType = blob.type;
            const lowerSrc = mediaSrc.toLowerCase();
            if (!mimeType || mimeType === 'application/octet-stream') {
                if (lowerSrc.endsWith('.mp4')) mimeType = 'video/mp4';
                else if (lowerSrc.endsWith('.webm')) mimeType = 'video/webm';
                else if (lowerSrc.endsWith('.png')) mimeType = 'image/png';
                else if (lowerSrc.endsWith('.jpg') || lowerSrc.endsWith('.jpeg')) mimeType = 'image/jpeg';
                else if (lowerSrc.endsWith('.webp')) mimeType = 'image/webp';
            }

            let filename = 'media_generado';
            if (mediaSrc.includes('/')) filename = mediaSrc.split('/').pop();
            if (!filename.includes('.')) filename += (mimeType.includes('video') ? '.mp4' : '.png');

            const dataTransfer = new DataTransfer();
            const fileObj = new File([blob], filename, { type: mimeType });
            dataTransfer.items.add(fileObj);
            
            const mainInput = document.getElementById('imageInput');
            if (mainInput) {
                mainInput.files = dataTransfer.files;
                mainInput.dispatchEvent(new Event('change')); 
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return; 
        } catch(e) {
            console.error("Error enviando al panel principal:", e);
            return;
        }
    }

    // --- RUTAS PARA SUB-HERRAMIENTAS (Reactor, IP-Adapter, ControlNet) ---
    // Estas herramientas SÍ necesitan fotogramas estáticos en base64, mantenemos la lógica clásica para ellas
    let base64Data = mediaSrc;

    if (mediaSrc.includes('/') && !mediaSrc.startsWith('data:')) {
        try {
            SwalDark.fire({ title: typeof GartyLang !== 'undefined' ? GartyLang.swal_prep_img || 'Preparando...' : 'Preparando...', toast: true, position: 'top-end', showConfirmButton: false, timer: 2500 });
            
            const response = await fetch(mediaSrc);
            const blob = await response.blob();

            const isVid = blob.type.startsWith('video/') || mediaSrc.toLowerCase().endsWith('.mp4') || mediaSrc.toLowerCase().endsWith('.webm');
            
            if (isVid) {
                const videoURL = URL.createObjectURL(blob);
                const videoElement = document.createElement('video'); 
                videoElement.src = videoURL; 
                videoElement.muted = true;
                
                base64Data = await new Promise((resolve) => {
                    videoElement.onloadeddata = () => { videoElement.currentTime = 0.5; };
                    videoElement.onseeked = () => {
                        const canvas = document.createElement('canvas'); 
                        canvas.width = videoElement.videoWidth; canvas.height = videoElement.videoHeight;
                        canvas.getContext('2d').drawImage(videoElement, 0, 0, canvas.width, canvas.height);
                        resolve(canvas.toDataURL('image/png'));
                        URL.revokeObjectURL(videoURL);
                    };
                    // Paracaídas de emergencia
                    setTimeout(() => resolve(mediaSrc), 3500);
                });
            } else {
                base64Data = await new Promise((resolve) => {
                    const reader = new FileReader(); 
                    reader.onloadend = () => resolve(reader.result); 
                    reader.readAsDataURL(blob);
                });
            }
        } catch(e) {
            console.error("Error procesando para sub-herramienta:", e);
            return;
        }
    }

    // Enrutado final a herramientas avanzadas
    if (destino === 'reactor') {
        const preview = document.getElementById('facePreview'); 
        const container = document.getElementById('facePreviewContainer'); 
        const toggle = document.getElementById('reactorToggle');
        if (preview && container && toggle) {
            preview.src = base64Data; 
            container.classList.remove('d-none'); 
            currentFaceBase64 = base64Data; 
            toggle.checked = true;
            if (typeof toggleReactorUI === 'function') toggleReactorUI();
        }
    } else if (destino === 'ipadapter') {
        window.currentIpAdapterImages = window.currentIpAdapterImages || [];
        if (window.currentIpAdapterImages.length >= 4) {
            SwalDark.fire({ icon: 'info', title: typeof GartyLang !== 'undefined' ? (GartyLang.swal_limit_tray_title || 'Límite alcanzado') : 'Límite alcanzado', text: typeof GartyLang !== 'undefined' ? (GartyLang.swal_limit_ipa_text || 'Puedes usar un máximo de 4 referencias simultáneas en el IP-Adapter.') : 'Puedes usar un máximo de 4 referencias simultáneas en el IP-Adapter.' });
            return;
        }
        window.currentIpAdapterImages.push(base64Data);
		await window.normalizarImagenesIpa();
        if (typeof renderIpaGallery === 'function') renderIpaGallery();
        
        const toggle = document.getElementById('ipAdapterToggle');
        if (toggle) {
            toggle.checked = true;
            if (typeof toggleIpAdapterUI === 'function') toggleIpAdapterUI();
        }
    } else if (destino === 'controlnet') {
        const preview = document.getElementById('cnPreview');
        const container = document.getElementById('cnPreviewContainer');
        const toggle = document.getElementById('controlNetToggle');
        if (preview && container && toggle) {
            preview.src = base64Data;
            container.classList.remove('d-none');
            currentCnBase64 = base64Data;
            toggle.checked = true;
            if (typeof toggleControlNetUI === 'function') toggleControlNetUI();
        }
    }
    
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// --- CHAT INTERACTIVO ---
window.generateImageFromChatBtn = async function(btnElement, encodedText) {
    const promptText = decodeURIComponent(encodedText); const thread = document.getElementById('chatThreadContainer');
    btnElement.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ${GartyLang.chat_btn_rendering || 'Renderizando...'}`;
    btnElement.disabled = true;

    const b = document.createElement('div'); b.className = `chat-bubble bubble-ai mt-2`;
    b.innerHTML = `<div class="d-flex align-items-center text-info"><div class="spinner-border spinner-border-sm me-2"></div> <small>${GartyLang.chat_msg_gen_gpu || 'Enviando a GPU...'}</small></div>`;
    thread.appendChild(b); thread.scrollTop = thread.scrollHeight;

    let fd = new FormData(); const applied = getPromptsWithPresets(promptText, "");
    fd.append('action', 'generar_imagen'); 
    
    // El chat a veces no tiene un 'selector' gráfico activo, pasamos a NATURAL_IMAGE por defecto
    const currentSelector = document.getElementById('selector') ? document.getElementById('selector').value : '[NATURAL_IMAGE]';
    const targetSelector = (currentSelector === '[CHAT]') ? '[NATURAL_IMAGE]' : currentSelector;
    
    fd.append('selector', targetSelector); 
    fd.append('prompt', applied.pos);
    if(applied.neg) fd.append('negative_prompt', applied.neg);
    
    const modeloSeleccionado = document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : ""; 
    fd.append('model_path', modeloSeleccionado);
    
    fd.set('batch_size', 1); fd = appendUIParametersToFormData(fd, true);
	
	// 🛑 FIX: Forzamos Text-to-Image. Borramos cualquier imagen residual del análisis.
    fd.delete('init_image');
    fd.delete('mask_data');
    
    // ¡AQUÍ ESTABA EL TRUCO! Le decimos a PHP que lo queremos de forma asíncrona
    fd.append('async_mode', 'true'); 

    try {
        const res = await fetch('procesar.php', { method: 'POST', body: fd }); const data = await res.json();
        
        if (data.error) {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_sys_notice_title || 'Atención', text: data.error, confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}` });
            b.innerHTML = `<span class="text-muted"><i class="bi bi-x-circle"></i> ${GartyLang.chat_msg_gen_canceled || 'Generación cancelada'}</span>`;
            btnElement.innerHTML = `<i class="bi bi-exclamation-triangle"></i> ${GartyLang.chat_btn_error || 'Error'}`; thread.scrollTop = thread.scrollHeight; return; 
        }
        
        // --- EL NUEVO SISTEMA ASÍNCRONO CON RADAR ---
        if (data.status === 'ticket_issued' && data.prompt_id) {
            b.innerHTML = `<div class="d-flex align-items-center text-warning"><div class="spinner-grow spinner-grow-sm me-2"></div> <small>${GartyLang.chat_msg_gpu_processing || 'Procesando en GPU'} (${data.prompt_id})...</small></div>`;
            thread.scrollTop = thread.scrollHeight;

            const chatRadarInterval = setInterval(async () => {
                let fdCheck = new FormData(); 
                fdCheck.append('action', 'check_ticket'); 
                fdCheck.append('prompt_id', data.prompt_id); 
                fdCheck.append('historial_id', data.historial_id || 0);
                
                // 👇 NUEVO: Inyectar formato de imagen en el radar del chat
                const formatInput = document.getElementById('imageFormatInput');
                if (formatInput) fdCheck.append('image_format', formatInput.value);
                // ---------------------------------------------------------

                try {
                    const resCheck = await fetch('procesar.php', { method: 'POST', body: fdCheck }); 
                    const dataCheck = await resCheck.json();	

                    if (dataCheck.status === 'completed') {
                        clearInterval(chatRadarInterval);
                        if (dataCheck.images && dataCheck.images.length > 0) {
                            let html = '<div class="row g-2 mb-2">';
                            dataCheck.images.forEach((img, idx) => { 
								let fname = dataCheck.filenames ? dataCheck.filenames[idx] : null;
								html += construirTarjetaImagen(img, data.historial_id || 0, true, false, fname); 
							});
                            html += '</div>';
                            b.innerHTML = html + `<span class="bubble-meta">${GartyLang.chat_meta_gpu_engine || 'Motor GPU - '}${new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</span>`;
                            btnElement.innerHTML = `<i class="bi bi-check-circle"></i> ${GartyLang.chat_btn_completed || 'Completado'}`;
                            
                            // Avisos si el usuario está en otra pestaña
                            if (document.hidden) {
                                if (typeof tocarCampana === 'function') tocarCampana();
                                if (typeof avisarAlSistema === 'function') avisarAlSistema(GartyLang.notif_chat_gpu_title || "¡Chat GPU Libre!", GartyLang.notif_chat_gpu_body || "Tu imagen ha terminado.", dataCheck.images[0]);
                            }
                        } else { 
                            SwalDark.fire({ icon: 'warning', title: GartyLang.swal_no_res_title || 'Sin resultados', text: GartyLang.swal_no_res_text || 'No se han generado imágenes.', confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}` });
                            b.innerHTML = `<span class="text-muted"><i class="bi bi-x-circle"></i> ${GartyLang.chat_msg_gen_failed_btn || 'Falló la generación'}</span>`;
                            btnElement.innerHTML = `<i class="bi bi-exclamation-triangle"></i> ${GartyLang.chat_btn_no_image || 'Sin imagen'}`;
                        }
                        thread.scrollTop = thread.scrollHeight;
                    }
                } catch (e) { console.warn(GartyLang.log_radar_net_crit || 'Radar cortado', e); }
            }, 3000);
            
        } else {
            throw new Error(GartyLang.err_no_gpu_ticket || "El servidor no emitió el ticket de trabajo.");
        }
    } catch (e) { 
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_net_fail_title || 'Fallo de Red', text: `${GartyLang.swal_net_fail_text || 'Error: '}${e.message}`, confirmButtonText: `<i class="bi bi-check2-circle"></i> ${GartyLang.btn_entendido}` });
        b.innerHTML = `<span class="text-muted"><i class="bi bi-wifi-off"></i> ${GartyLang.chat_msg_conn_err || 'Error de conexión'}</span>`;
        btnElement.innerHTML = `<i class="bi bi-arrow-clockwise"></i> ${GartyLang.chat_btn_retry || 'Reintentar'}`;
    }
    thread.scrollTop = thread.scrollHeight;
}

// --- NUEVO: PARSER DE MARKDOWN A HTML PARA EL CHAT ---
window.formatearMarkdownChat = function(texto) {
    if (!texto) return '';
    
    // 1. Proteger el texto de inyecciones HTML accidentales
    let html = texto.replace(/</g, "&lt;").replace(/>/g, "&gt;");
    
    // 2. Convertir Negritas (**texto**)
    html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
    
    // 3. Convertir Cursivas (*texto* o _texto_)
    html = html.replace(/(?<!\*)\*(?!\*)(.*?)(?<!\*)\*(?!\*)/g, '<em>$1</em>');
    html = html.replace(/_(.*?)_/g, '<em>$1</em>');

    // 4. Convertir Listas (Líneas que empiezan por * o -)
    html = html.replace(/^[ \t]*[\*\-][ \t]+(.*)$/gm, '• $1');

    // 5. Convertir Títulos (### Título)
    html = html.replace(/^### (.*)$/gm, '<h6 class="text-info fw-bold mt-3 mb-1">$1</h6>');
    html = html.replace(/^## (.*)$/gm, '<h5 class="text-info fw-bold mt-3 mb-1">$1</h5>');

    // 6. Convertir los saltos de línea (\n a <br>)
    html = html.replace(/\n\n/g, '<br><br>');
    html = html.replace(/\n/g, '<br>');
    
    return html;
};

// --- NUEVO: ALMACÉN SEGURO PARA TEXTOS LARGOS DEL CHAT ---
window.gartyChatPayloads = window.gartyChatPayloads || {};

window.copiarTextoChat = function(btn, payloadId) {
    const texto = window.gartyChatPayloads[payloadId];
    if (!texto) return;
    navigator.clipboard.writeText(texto).then(() => {
        let icon = btn.querySelector('i');
        if(icon) {
            icon.className = 'bi bi-check-lg text-success';
            setTimeout(() => icon.className = 'bi bi-copy', 2000);
        }
    }).catch(err => console.error("Error copiando:", err));
};

window.pintarTextoChat = function(btn, payloadId) {
    const texto = window.gartyChatPayloads[payloadId];
    if (!texto) return;
    if (typeof generateImageFromChatBtn === 'function') {
        generateImageFromChatBtn(btn, encodeURIComponent(texto));
    }
};

function addMessageToUI(role, text, imgSrc = null, isDoc = false) {
    const b = document.createElement('div'); b.className = `chat-bubble ${role === 'user' ? 'bubble-user' : 'bubble-ai'}`;
    const ts = new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
    
    let contentHtml = (role === 'ai' && window.formatearMarkdownChat) 
        ? window.formatearMarkdownChat(text) 
        : text.replace(/</g, "&lt;").replace(/>/g, "&gt;");

    if (imgSrc) {
        const imgs = Array.isArray(imgSrc) ? imgSrc : [imgSrc];
        contentHtml += `<div class="d-flex flex-wrap gap-2 mt-2">` + imgs.map(src => `<img src="${src}" class="img-fluid rounded shadow-sm" style="max-height: 150px;">`).join('') + `</div>`;
    }
    if (isDoc) contentHtml += `<br><div class="badge bg-light text-dark p-2 mt-2"><i class="bi bi-file-earmark-text"></i> ${typeof GartyLang !== 'undefined' && GartyLang.chat_msg_doc_processed ? GartyLang.chat_msg_doc_processed : 'Documento procesado'}</div>`;
	
	if (isAvanzado && role === 'ai' && text.length > 5 && !text.includes(typeof GartyLang !== 'undefined' && GartyLang.txt_ai_greeting ? GartyLang.txt_ai_greeting : '¡Hola!')) {
        let rawText = text.replace(/```json|```/gi, '').trim(); 
        let promptToSend = rawText;
        try { const parsed = JSON.parse(rawText); if (parsed.prompt) promptToSend = parsed.prompt; } catch(e) {}
        
        const payloadId = 'pld_' + Date.now() + Math.floor(Math.random() * 10000);
        window.gartyChatPayloads = window.gartyChatPayloads || {};
        window.gartyChatPayloads[payloadId] = promptToSend;
        
        contentHtml += `<div class="mt-3 text-end d-flex justify-content-end gap-2 border-top border-secondary pt-2" style="border-color: rgba(255,255,255,0.1) !important;">
            <button class="btn btn-sm btn-outline-secondary border-0" onclick="copiarTextoChat(this, '${payloadId}')" title="${typeof GartyLang !== 'undefined' && GartyLang.btn_copiar ? GartyLang.btn_copiar : 'Copiar'}"><i class="bi bi-copy"></i></button>
            <button class="btn btn-sm btn-outline-info border-0" onclick="pintarTextoChat(this, '${payloadId}')" title="${typeof GartyLang !== 'undefined' && GartyLang.chat_btn_render_title ? GartyLang.chat_btn_render_title : 'Pintar esto'}"><i class="bi bi-gpu-card"></i> ${typeof GartyLang !== 'undefined' && GartyLang.chat_btn_render_this ? GartyLang.chat_btn_render_this : 'Pintar esto'}</button>
        </div>`;
    }

    const roleName = role === 'user' ? (typeof GartyLang !== 'undefined' && GartyLang.chat_meta_you ? GartyLang.chat_meta_you : 'Tú') : (typeof GartyLang !== 'undefined' && GartyLang.chat_meta_architect ? GartyLang.chat_meta_architect : 'Arquitecto');
    b.innerHTML = `${contentHtml}<span class="bubble-meta">${roleName} — ${ts}</span>`;
    document.getElementById('chatThreadContainer').appendChild(b);
    document.getElementById('chatThreadContainer').scrollTop = document.getElementById('chatThreadContainer').scrollHeight;
}

window.chatHistory = []; // Memoria global del chat
function resetChat() { 
    document.getElementById('chatThreadContainer').innerHTML = `<div class="chat-bubble bubble-ai">${typeof GartyLang !== 'undefined' && GartyLang.txt_xat_benv ? GartyLang.txt_xat_benv : '¡Hola!'} <span class="bubble-meta">${typeof GartyLang !== 'undefined' && GartyLang.txt_xat_sist ? GartyLang.txt_xat_sist : 'Sistema'}</span></div>`;
    window.chatHistory = []; // Vaciamos la memoria al reiniciar
}

// --- ARRANQUE GENERAL AL CARGAR EL DOM ---
window.addEventListener('DOMContentLoaded', async () => { 
    resetChat(); 
    updateUIForSelector(document.getElementById('selector').value); 

    window.stylePresets = window.stylePresets || {};

    window.recalculatePrompts = function() {
        if (document.getElementById('promptArea').classList.contains('d-none') || lastGeneratedPrompt.pos === undefined || lastGeneratedPrompt.pos === "") return;
        const applied = getPromptsWithPresets(lastGeneratedPrompt.pos, lastGeneratedPrompt.neg);
        document.getElementById('posContent').innerText = applied.pos;
        if (applied.neg) { document.getElementById('negativeArea').classList.remove('d-none'); document.getElementById('negContent').innerText = applied.neg; } 
        else { document.getElementById('negativeArea').classList.add('d-none'); document.getElementById('negContent').innerText = ""; }
    };
});

// --- NUEVA FUNCIÓN: MODO DIRECTO (PROMPTS MANUALES) ---
window.toggleModoIngreso = function() {
    const modoDirectoToggle = document.getElementById('modoDirectoToggle');
    if (!modoDirectoToggle) return;
    
    const isDirectMode = modoDirectoToggle.checked;
    const selValue = document.getElementById('selector').value;
    const isGraphical = ['[SD15]', '[SDXL]', '[NATURAL_IMAGE]', '[VIDEO]'].includes(selValue);

    const contenedorIdea = document.getElementById('contenedorIdea');
    const submitBtn = document.getElementById('submitBtn');
    const amplifyBtn = document.getElementById('amplifyBtn');
    const surpriseBtn = document.getElementById('surpriseBtn');
    const gpuDirectBtn = document.getElementById('gpuDirectBtn');
    const llmDirectBtn = document.getElementById('llmDirectBtn');
    const lblIdea = document.getElementById('lblIdea');
    const translateToggleBlock = document.getElementById('translateToggleBlock');
    
    const resultsArea = document.getElementById('results');
    const promptArea = document.getElementById('promptArea');
    const negativeArea = document.getElementById('negativeArea');
    
    const mainButtonsContainer = document.getElementById('mainButtonsContainer');
    const upperInputBlock = document.getElementById('upperInputBlock');

    if (isDirectMode) {
        if(contenedorIdea) contenedorIdea.classList.add('d-none');
        if(submitBtn) submitBtn.style.setProperty('display', 'none', 'important');
        if(amplifyBtn) amplifyBtn.style.setProperty('display', 'none', 'important');
        // 👇 Quitamos el bloqueo de surpriseBtn para que siga visible en mainButtonsContainer
        if(surpriseBtn && isGraphical) surpriseBtn.style.removeProperty('display');
        if(translateToggleBlock) translateToggleBlock.style.setProperty('display', 'none', 'important');
        
        if(lblIdea) lblIdea.innerHTML = '<i class="bi bi-input-cursor-text text-warning"></i> ' + (GartyLang.lbl_prompts_directos || 'Prompts Directos');
		
		if(resultsArea) {
            resultsArea.classList.remove('d-none');
            // Movemos la botonera al final del contenedor de las cajas de prompt
            if (mainButtonsContainer) resultsArea.appendChild(mainButtonsContainer);
        }

        // Bloqueo explícito de botones para evitar duplicados
        if (isGraphical) {
            if(gpuDirectBtn) { gpuDirectBtn.classList.remove('d-none'); gpuDirectBtn.style.setProperty('display', 'inline-block', 'important'); }
        } else if (selValue === '[CHAT]') {
            if(gpuDirectBtn) { gpuDirectBtn.classList.add('d-none'); gpuDirectBtn.style.setProperty('display', 'none', 'important'); }
        }

        if(promptArea) promptArea.classList.remove('d-none');
        if(negativeArea) {
            if (isGraphical) { negativeArea.classList.remove('d-none'); } 
            else { negativeArea.classList.add('d-none'); }
        }
        
        const posContent = document.getElementById('posContent');
        if(posContent) { posContent.contentEditable = "true"; if(posContent.innerText === "") posContent.setAttribute("placeholder", GartyLang.ph_prompt_pos || "Pega aquí tu Prompt Positivo..."); }
        const negContent = document.getElementById('negContent');
        if(negContent) { negContent.contentEditable = "true"; if(negContent.innerText === "") negContent.setAttribute("placeholder", GartyLang.ph_prompt_neg || "Pega aquí tu Prompt Negativo..."); }
        
        const alertArq = document.querySelector('#results .alert'); if (alertArq) alertArq.classList.add('d-none');
        const arqAct = document.getElementById('arquitectoActionArea'); if(arqAct) arqAct.classList.add('d-none');

    } else {
        if (lblIdea) lblIdea.innerHTML = GartyLang.tit_idea || 'Idea Inicial';
        if (contenedorIdea) contenedorIdea.classList.remove('d-none');

        const alertArq = document.querySelector('#results .alert');
        if (alertArq) alertArq.classList.remove('d-none');

        // --- RESTAURAMOS EL TRADUCTOR ---
        if (translateToggleBlock) {
            translateToggleBlock.style.removeProperty('display');
        }

        // Limpiamos los "important" para que el sistema normal respire
        if (submitBtn) submitBtn.style.removeProperty('display');
        if (amplifyBtn) amplifyBtn.style.removeProperty('display');
        if (surpriseBtn) surpriseBtn.style.removeProperty('display');
        if (gpuDirectBtn) gpuDirectBtn.style.removeProperty('display');
        if (llmDirectBtn) llmDirectBtn.style.removeProperty('display');

        // Devolvemos la botonera a su posición original exacta al pie de #upperInputBlock
        if (mainButtonsContainer && upperInputBlock) {
            upperInputBlock.appendChild(mainButtonsContainer);
        }

        clearResultsUI();
        updateUIForSelector(selValue);
    }
};

// Cierra solo las cajas del Arquitecto sin borrar la Idea ni las imágenes ya generadas
window.cerrarPanelArquitecto = function() {
    const isDirect = Boolean(document.getElementById('modoDirectoToggle')?.checked);
    if (isDirect) return;

    ['results', 'descriptionArea', 'promptArea', 'negativeArea', 'arquitectoActionArea', 'llmActionArea'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.classList.add('d-none');
    });

    ['posContent', 'negContent', 'descriptionContent'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.innerText = '';
    });

    currentPromptId = 0;
    lastGeneratedPrompt = { pos: "", neg: "" };
    currentSessionFingerprint = "";

    const sel = document.getElementById('selector')?.value;
    if (sel && typeof updateUIForSelector === 'function') updateUIForSelector(sel);
};

// --- Sincronización Cajas / Desplegables ---
window.sincRes = function() {
    const s = document.getElementById('aspectRatio').value.split('x');
    if(s.length===2) { document.getElementById('imgWidth').value = s[0]; document.getElementById('imgHeight').value = s[1]; }
};
window.desmarcarProp = function() { document.getElementById('aspectRatio').selectedIndex = -1; };

window.sincResVid = function() {
    const s = document.getElementById('video_aspect_ratio').value.split('x');
    if(s.length===2) { document.getElementById('vidWidth').value = s[0]; document.getElementById('vidHeight').value = s[1]; }
};
window.desmarcarPropVid = function() { document.getElementById('video_aspect_ratio').selectedIndex = -1; };

document.addEventListener('DOMContentLoaded', () => { 
    sincRes(); 
    sincResVid();

// --- SINCRONIZACIÓN DE DENOISE (GEMELOS) ---
    const dGlobal = document.getElementById('globalDenoiseSlider');
    const dPincel = document.getElementById('denoiseSlider'); // El original del Inpaint
    const bPincel = document.getElementById('denoiseVal'); // La etiqueta (badge) con el número
    
    if (dGlobal && dPincel) {
        dGlobal.addEventListener('input', (e) => { 
            dPincel.value = e.target.value; 
            if (bPincel) bPincel.innerText = e.target.value; 
        });
        dPincel.addEventListener('input', (e) => { 
            dGlobal.value = e.target.value; 
            if (bPincel) bPincel.innerText = e.target.value;
        });
    }	

    // === PASO 3: EFECTO VISUAL BENCHMARK ===
    const batchSizeSelect = document.getElementById('batchSize');
    const modelSelectorBlock = document.getElementById('modelSelector');
    
    if (batchSizeSelect && modelSelectorBlock) {
        batchSizeSelect.addEventListener('change', (e) => {
            if (e.target.value === 'all') {
                modelSelectorBlock.disabled = true;
                modelSelectorBlock.style.opacity = '0.5';
            } else {
                modelSelectorBlock.disabled = false;
                modelSelectorBlock.style.opacity = '1';
            }
        });
    }
    // =======================================
});

// --- CONTROL DEL MODO BORRADO MÁGICO (LaMa Remover) ---
function toggleLamaUI(isLama) {
    const inpaintParams = document.querySelectorAll('.inpaint-only-params');
    inpaintParams.forEach(el => el.classList.toggle('d-none', isLama));

    const btnRender = document.getElementById('gpuDirectBtn') || document.getElementById('btnRenderGpu');
    const btnArq = document.getElementById('submitBtn');
    const isDirect = document.getElementById('modoDirectoToggle')?.checked;

    if (btnRender) {
        if (isLama) {
            if (!btnRender.dataset.oldClass) btnRender.dataset.oldClass = btnRender.className;
            if (!btnRender.dataset.oldText) btnRender.dataset.oldText = btnRender.innerHTML;
            btnRender.className = 'btn flex-grow-1 text-light fw-bold shadow btn-danger';
            btnRender.innerHTML = '<i class="bi bi-eraser-fill me-2"></i> ' + (GartyLang.btn_apply_lama || 'Borrar Selección Directo');
            if (btnArq) btnArq.style.setProperty('display', 'none', 'important');
        } else {
            btnRender.className = btnRender.dataset.oldClass || 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            btnRender.innerHTML = btnRender.dataset.oldText || ('<i class="bi bi-lightning-fill me-2"></i> ' + (GartyLang.btn_renderizar || 'Renderizar'));
            delete btnRender.dataset.oldClass;
            delete btnRender.dataset.oldText;
            if (!isDirect && btnArq) btnArq.style.removeProperty('display');
        }
    }

    if (isLama) {
        const ddPuro = document.getElementById('pureDDColorToggle');
        if (ddPuro && ddPuro.checked) { ddPuro.checked = false; if (typeof toggleDDColorPuro === 'function') toggleDDColorPuro(false); }

        const rembgPuro = document.getElementById('pureRembgToggle') || document.getElementById('rembgToggle');
        if (rembgPuro && rembgPuro.checked) { rembgPuro.checked = false; if (typeof toggleRembgPuro === 'function') toggleRembgPuro(false); }
    } else if (typeof window.actualizarUxHerramientasDiT === 'function') {
        window.actualizarUxHerramientasDiT();
    }
}

// --- CONTROL DEL MODO ILUMINACIÓN NEURAL (IC-Light) ---
function toggleIcLightUI() {
    const toggle = document.getElementById('iclight_enabled');
    const ui = document.getElementById('icLightUI');
    if (!toggle || !ui) return;

    const isIcLight = toggle.checked;

    if (isIcLight) {
        ui.classList.remove('d-none');
    } else {
        ui.classList.add('d-none');
    }

    // Apagamos otros modos contradictorios para evitar mezclas extrañas en VRAM
    if (isIcLight) {
        const ddPuro = document.getElementById('pureDDColorToggle');
        if (ddPuro && ddPuro.checked) { ddPuro.checked = false; if(typeof toggleDDColorPuro === 'function') toggleDDColorPuro(false); }
        
        const rembgPuro = document.getElementById('pureRembgToggle') || document.getElementById('rembgToggle');
        if (rembgPuro && rembgPuro.checked) { rembgPuro.checked = false; if(typeof toggleRembgPuro === 'function') toggleRembgPuro(false); }

        const toggleLama = document.getElementById('toggleLamaMode');
        if (toggleLama && toggleLama.checked) { toggleLama.checked = false; if(typeof toggleLamaUI === 'function') toggleLamaUI(false); }
    }

    // Transformamos el botón principal de renderizado GPU
    const btnRender = document.getElementById('gpuDirectBtn') || document.getElementById('btnRenderGpu');
    if (btnRender) {
        if (isIcLight) {
            btnRender.dataset.oldClass = btnRender.className;
            btnRender.dataset.oldText = btnRender.innerHTML;
            btnRender.className = 'btn flex-grow-1 text-dark fw-bold shadow btn-warning';
            btnRender.innerHTML = '<i class="bi bi-lightbulb-fill me-2"></i> ' + (GartyLang.btn_apply_iclight || '💡 Iluminar Directo');
        } else {
            if (btnRender.dataset.oldClass) btnRender.className = btnRender.dataset.oldClass;
            else btnRender.className = 'btn btn-gpu flex-grow-1 text-white fw-bold shadow';
            
            if (btnRender.dataset.oldText) btnRender.innerHTML = btnRender.dataset.oldText;
            else btnRender.innerHTML = '<i class="bi bi-lightning-fill me-2"></i> ' + (GartyLang.btn_renderizar || 'Renderizar');
        }
    }
}

// ==============================================================================
// --- AUTO-ARQUITECTO (ENRUTADOR INTELIGENTE POR REGLAS) ---
// ==============================================================================

window.ejecutarAutoArquitecto = async function() {
    const cajaTexto = document.getElementById('descripcion');
    const idea = cajaTexto ? cajaTexto.value.trim() : '';

    if (!idea) {
        SwalDark.fire({ icon: 'warning', title: GartyLang.avis_falta_idea || "Falta la idea", text: GartyLang.avis_falta_idea_txt || "Escribe algo primero." });
        return;
    }

    const btn = document.getElementById('autoArchitectBtn');
    const iconoOriginal = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm text-warning" role="status"></span>';
    btn.disabled = true;

    try {
        const formData = new FormData();
        formData.append('action', 'procesar_auto_arquitecto');
        formData.append('idea', idea);

        const response = await fetch('procesar.php', { method: 'POST', body: formData });
        const data = await response.json();

        if (data.success && data.reglas) {
            // 1. Establecer Categoría (Ej: [NATURAL_IMAGE])
            const selectorPrincipal = document.getElementById('selector');
            if (selectorPrincipal && data.reglas.categoria) {
                selectorPrincipal.value = data.reglas.categoria; 
                
                // 👇 CORRECCIÓN 1: Disparamos el evento nativo para que actualice la lista de modelos y LoRAs
                selectorPrincipal.dispatchEvent(new Event('change'));
            }

            // 2. Timeout un pelín más largo para asegurar que la lista de modelos se ha repintado
            setTimeout(() => {
                // A. Seleccionar Modelo Exacto por ID
                const modelSelector = document.getElementById('modelSelector');
                if (modelSelector && data.reglas.modelo_id) {
                    // Buscamos la opción cuyo value (que en tu BD es el ID) coincida exactamente
                    let exactMatch = Array.from(modelSelector.options).find(opt => opt.value == data.reglas.modelo_id);
                    
                    if (exactMatch) {
                        modelSelector.value = exactMatch.value;
                        // Disparamos el evento para que las opciones del motor se ajusten a este modelo
                        modelSelector.dispatchEvent(new Event('change'));
                    } else {
                        console.warn("Auto-Arquitecto: El modelo ID " + data.reglas.modelo_id + " no está disponible en el menú actual.");
                    }
                }

                // B. Establecer Proporción de aspecto
                const aspectSel = document.getElementById('aspectRatio');
                if (aspectSel && data.reglas.proporcion) {
                    aspectSel.value = data.reglas.proporcion;
                    if (typeof sincRes === 'function') sincRes();
                }

                // C. Activar herramientas Pro (Ej: FLUX Redux para la ropa)
                if (data.reglas.activar_redux) {
                    const ipaToggle = document.getElementById('ipAdapterToggle');
                    if (ipaToggle && !ipaToggle.checked) {
                        ipaToggle.checked = true;
                        if (typeof toggleIpAdapterUI === 'function') toggleIpAdapterUI();
                    }
                }
				
				// 👇 NUEVO: Restauramos la idea que se borró al cambiar de categoría
                if (cajaTexto) {
                    cajaTexto.value = idea;
                }

                // Activamos la bandera de Piloto Automático
                window.autoRenderAfterPrompt = true;

                // 3. ¡Magia! Simulamos el clic en el botón principal para generar el prompt
                const submitBtn = document.getElementById('submitBtn');
                if (submitBtn) submitBtn.click();
                
                // Restauramos el botón del arquitecto
                btn.innerHTML = iconoOriginal;
                btn.disabled = false;
            }, 300); // 300ms da margen de sobra al navegador
            
            return;
        } else {
            SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_enrutador || 'Error', text: data.error || GartyLang.err_auto_arch_rule || 'No se pudo procesar la regla.' });
        }
    } catch (error) {
        console.error("Error en Auto-Arquitecto:", error);
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_enrutador || 'Error', text: GartyLang.err_auto_arch_net || "Error de red al contactar al enrutador." });
    }
    
    btn.innerHTML = iconoOriginal;
    btn.disabled = false;
};

// ==============================================================================
// --- CONTROL DE SCROLL HORIZONTAL DE BOTONES (FLECHAS DINÁMICAS) ---
// ==============================================================================
window.checkToolbarScroll = function() {
    const t = document.getElementById('toolbarScroll');
    const bL = document.getElementById('btnScrollL');
    const bR = document.getElementById('btnScrollR');
    if (!t || !bL || !bR) return;

    // Tolerancia de 2px para evitar errores por decimales del navegador
    const canScrollLeft = t.scrollLeft > 0;
    const canScrollRight = t.scrollLeft < (t.scrollWidth - t.clientWidth - 2);

    bL.style.display = canScrollLeft ? 'block' : 'none';
    bR.style.display = canScrollRight ? 'block' : 'none';
};

// Comprobamos si hacen falta las flechas al redimensionar la ventana
window.addEventListener('resize', checkToolbarScroll);

// Comprobamos tras arrancar la aplicación
document.addEventListener('DOMContentLoaded', () => { 
    setTimeout(checkToolbarScroll, 300); 
});

// ==============================================================================
// --- LÓGICA DE FONDO PARA IC-LIGHT FBC ---
// ==============================================================================
window.currentIcLightBgBase64 = null;

window.toggleIcLightBg = function() {
    const modSelect = document.getElementById('iclight_model');
    const bgContainer = document.getElementById('iclight_bg_container');
    if (modSelect && bgContainer) {
        if (modSelect.value === 'fbc') {
            bgContainer.classList.remove('d-none');
        } else {
            bgContainer.classList.add('d-none');
            window.clearIcLightBg();
        }
    }
};

window.clearIcLightBg = function() {
    window.currentIcLightBgBase64 = null;
    const input = document.getElementById('iclight_bg_input');
    if (input) input.value = '';
    const previewBox = document.getElementById('iclight_bg_preview_box');
    if (previewBox) previewBox.classList.add('d-none');
};

document.addEventListener('DOMContentLoaded', () => {
    const icBgInput = document.getElementById('iclight_bg_input');
    if (icBgInput) {
        icBgInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function(event) {
                const img = new Image();
                img.onload = () => {
                    const canvas = document.createElement('canvas');
                    let width = img.width; let height = img.height;
                    // Limitamos a 1024 para evitar desbordar RAM
                    if (width > height && width > 1024) { height = Math.round(height * (1024 / width)); width = 1024; }
                    else if (height >= width && height > 1024) { width = Math.round(width * (1024 / height)); height = 1024; }
                    canvas.width = width; canvas.height = height;
                    canvas.getContext('2d').drawImage(img, 0, 0, width, height);
                    window.currentIcLightBgBase64 = canvas.toDataURL('image/jpeg', 0.85);
                    document.getElementById('iclight_bg_preview').src = window.currentIcLightBgBase64;
                    document.getElementById('iclight_bg_preview_box').classList.remove('d-none');
                };
                img.src = event.target.result;
            };
            reader.readAsDataURL(file);
        });
    }
});

// ==============================================================================
// --- LÓGICA DE CARPETA BATCH (PROCESAMIENTO SECUENCIAL IMG2IMG) ---
// ==============================================================================
window.loteBatchActivo = false;
window.loteArchivos = [];
window.loteIndiceActual = 0;

document.addEventListener('DOMContentLoaded', () => {
    const batchInput = document.getElementById('batchFolderInput');
    if (batchInput) {
        batchInput.addEventListener('change', async (e) => {
            const files = Array.from(e.target.files).filter(f => f.type.startsWith('image/'));
            if (files.length === 0) return;

            // 🌟 NUEVO: MODO VOLCADO A BANDEJA (Si Multicarga está activo) 🌟
            const multiInputToggle = document.getElementById('multiInputToggle');
            const isMultiInputActive = multiInputToggle && multiInputToggle.checked;

           if (isMultiInputActive) {
                const limite = window.obtenerLimiteBandeja();
                const disponibles = Math.max(0, limite.max - window.bandejaArchivos.length);
                const archivosAProcesar = files.slice(0, disponibles);

                if (files.length > disponibles) {
                    SwalDark.fire({
                        icon: 'info',
                        title: typeof GartyLang !== 'undefined' && GartyLang.swal_limit_tray_title ? GartyLang.swal_limit_tray_title : 'Límite alcanzado',
                        text: limite.msg
                    });
                }

                // Las procesamos para que entren a la bandeja de UI
                for (let file of archivosAProcesar) {
                    await new Promise(resolve => {
                        const reader = new FileReader();
                        reader.onload = (ev) => { 
                            window.agregarImagenABandeja(ev.target.result); 
                            resolve(); 
                        };
                        reader.readAsDataURL(file);
                    });
                }
                
                batchInput.value = ""; // Vaciamos para no bloquear subidas posteriores
                return; // 🛑 Cortamos aquí: No inicia el Batch Automático secuencial.
            }
            // 🌟 -------------------------------------------------------- 🌟

            // --- 1. VALIDACIÓN PREVIA (Escudo anti-atascos) ---
            const ideaInicial = document.getElementById('descripcion') ? document.getElementById('descripcion').value.trim() : '';
            const finalPrompt = document.getElementById('posContent') ? document.getElementById('posContent').innerText.trim() : '';
            const isModoDirecto = document.getElementById('modoDirectoToggle') && document.getElementById('modoDirectoToggle').checked;
            
            const pureModeIds = ['pureFaceSwapToggle', 'pureRembgToggle', 'pureAdetailerToggle', 'pureDDColorToggle', 'pureUpscaleToggle', 'toggleLamaMode', 'iclight_enabled'];
			const isPureMode = pureModeIds.some(id => document.getElementById(id) && document.getElementById(id).checked) || esModeloSeedVR2Activo();
            
            const panelAudioActivo = document.getElementById('audioToggle') && document.getElementById('audioToggle').checked;

            if (!isPureMode && !panelAudioActivo) {
                if (!isModoDirecto && !ideaInicial) {
                    if (typeof showError === 'function') showError(typeof GartyLang !== 'undefined' ? GartyLang.avis_gengpu1 : 'Indica una idea primero.');
                    batchInput.value = "";
                    return;
                } else if (isModoDirecto && !finalPrompt) {
                    if (typeof showError === 'function') showError(typeof GartyLang !== 'undefined' ? GartyLang.avis_no_prompt_arq : 'Por favor, introduce un prompt.');
                    batchInput.value = "";
                    return;
                }
            }
            // ----------------------------------------------------

            let msg = (typeof GartyLang !== 'undefined' && GartyLang.swal_batch_msg) 
                ? GartyLang.swal_batch_msg 
                : "Vas a aplicar este estilo/modificación a <b>REPLACE_N</b> imágenes.<br><br>Esta operación en bucle puede demorarse bastante. ¿Deseas continuar?";
            msg = msg.replace('REPLACE_N', files.length);

            const result = await SwalDark.fire({
                title: (typeof GartyLang !== 'undefined' && GartyLang.swal_batch_tit) ? GartyLang.swal_batch_tit : "Procesamiento por Lotes",
                html: msg,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#2ea043',
                confirmButtonText: (typeof GartyLang !== 'undefined' && GartyLang.swal_batch_btn_si) ? GartyLang.swal_batch_btn_si : "🚀 Iniciar Lote",
                cancelButtonText: (typeof GartyLang !== 'undefined' && GartyLang.btn_cancelar) ? GartyLang.btn_cancelar : "Cancelar"
            });

            if (result.isConfirmed) {
                window.loteBatchActivo = true;
                window.loteArchivos = files;
                window.loteIndiceActual = 0;
                
                // Mimetizamos el botón en línea del Bucle Infinito
                const btnDirecto = document.getElementById('gpuDirectBtn');
                const btnArq = document.getElementById('gpuArquitectoBtn');
                const activeBtn = (btnDirecto && !btnDirecto.classList.contains('d-none')) ? btnDirecto : btnArq;
                
                if (activeBtn) {
                    activeBtn.innerHTML = '<i class="bi bi-stop-circle-fill"></i> ' + (typeof GartyLang !== 'undefined' && GartyLang.btn_stop_batch ? GartyLang.btn_stop_batch : 'DETENER BATCH');
                    activeBtn.classList.replace('btn-gpu', 'btn-danger');
                    activeBtn.classList.replace('btn-primary', 'btn-danger');
                    activeBtn.classList.replace('btn-success', 'btn-danger');
                    activeBtn.classList.replace('btn-warning', 'btn-danger');
                    activeBtn.disabled = false;
                    activeBtn.onclick = window.detenerLoteBatch;
                }

                window.siguienteTareaBatch();
            }
            batchInput.value = "";
        });
    }
});

window.detenerLoteBatch = function() {
    window.loteBatchActivo = false;
    window.restaurarBotonesGpu();
    const tit = typeof GartyLang !== 'undefined' && GartyLang.swal_batch_stop_tit ? GartyLang.swal_batch_stop_tit : 'Lote Detenido';
    const msg = typeof GartyLang !== 'undefined' && GartyLang.swal_batch_stop_msg ? GartyLang.swal_batch_stop_msg : 'El procesamiento de la carpeta se detendrá tras la imagen actual.';
    SwalDark.fire({ icon: 'info', title: tit, text: msg });
};

window.siguienteTareaBatch = function() {
    if (!window.loteBatchActivo) return;

    if (window.loteIndiceActual >= window.loteArchivos.length) {
        window.loteBatchActivo = false;
        window.restaurarBotonesGpu();
        
        // ¡Campana y aviso final única y exclusivamente aquí!
        if (typeof tocarCampana === 'function') tocarCampana();
        if (document.hidden && typeof avisarAlSistema === 'function') {
            const titDone = typeof GartyLang !== 'undefined' && GartyLang.notif_batch_done_tit ? GartyLang.notif_batch_done_tit : "Lote Completado";
            const msgDone = typeof GartyLang !== 'undefined' && GartyLang.notif_batch_done_msg ? GartyLang.notif_batch_done_msg : "Todas las imágenes han sido procesadas.";
            avisarAlSistema(titDone, msgDone);
        }
        
        SwalDark.fire({ 
            icon: 'success', 
            title: (typeof GartyLang !== 'undefined' && GartyLang.swal_batch_done) ? GartyLang.swal_batch_done : "Lote Completado", 
            timer: 4000 
        });
        return;
    }

    const file = window.loteArchivos[window.loteIndiceActual];
    
    let progMsg = (typeof GartyLang !== 'undefined' && GartyLang.swal_batch_prog) ? GartyLang.swal_batch_prog : "Procesando imagen REPLACE_I de REPLACE_N...";
    progMsg = progMsg.replace('REPLACE_I', window.loteIndiceActual + 1).replace('REPLACE_N', window.loteArchivos.length);
    
    SwalDark.fire({ title: progMsg, toast: true, position: 'top-end', showConfirmButton: false, timer: 2500, icon: 'info' });

    const reader = new FileReader();
    reader.onload = async (e) => {
        setBaseImageFromDataUrl(e.target.result, file.name);
        await new Promise(r => setTimeout(r, 2500));
        if (!window.loteBatchActivo) return;
        
        window.loteIndiceActual++;

        // En lugar de hacer clic en el botón (que ahora es el de Parada), enviamos la orden directa
        const gpuBtn = document.getElementById('gpuDirectBtn');
        const arqBtn = document.getElementById('gpuArquitectoBtn');
        
        if (gpuBtn && !gpuBtn.classList.contains('d-none')) {
            if (typeof runGpu === 'function') runGpu('directo');
        } else if (arqBtn && !arqBtn.classList.contains('d-none')) {
            if (typeof runGpu === 'function') runGpu('arquitecto');
        }
    };
    reader.readAsDataURL(file);
};

// ==============================================================================
// --- UX VISUAL: BLOQUEO DE PROMPTS EN MODO 100% AUDIO ---
// ==============================================================================
window.actualizarUxAudio = function() {
    const audioPanel = document.getElementById('audioToggle');
    const vhsCombine = document.getElementById('syncAudioVideo');
    const wav2lip = document.getElementById('wav2lipToggle'); // Capturamos Wav2Lip
    
    // Contenedores de los prompts principales (Normal y Directo)
    const cajaIdea = document.getElementById('contenedorIdea');
    const cajaDirecta = document.getElementById('promptArea');

    // Es "Audio Puro" SÓLO si el panel está encendido Y las dos opciones de vídeo están APAGADAS
    const vhsApagado = !vhsCombine || !vhsCombine.checked;
    const wav2lipApagado = !wav2lip || !wav2lip.checked;
    const esAudioPuro = audioPanel && audioPanel.checked && vhsApagado && wav2lipApagado;

    // Aplicamos estilos (0.4 de opacidad y quitar eventos de ratón para bloquearlo)
    const opacidad = esAudioPuro ? '0.4' : '1';
    const interaccion = esAudioPuro ? 'none' : 'auto';

    if (cajaIdea) {
        cajaIdea.style.opacity = opacidad;
        cajaIdea.style.pointerEvents = interaccion;
        cajaIdea.style.transition = 'opacity 0.3s ease'; // Animación suave
    }
    
    if (cajaDirecta) {
        cajaDirecta.style.opacity = opacidad;
        cajaDirecta.style.pointerEvents = interaccion;
        cajaDirecta.style.transition = 'opacity 0.3s ease';
    }
};

// Escuchamos los cambios en los interruptores cuando cargue la página
document.addEventListener('DOMContentLoaded', () => {
    const audioPanel = document.getElementById('audioToggle');
    const vhsCombine = document.getElementById('syncAudioVideo');
    const wav2lip = document.getElementById('wav2lipToggle');
    
    if (audioPanel) audioPanel.addEventListener('change', window.actualizarUxAudio);
    if (vhsCombine) vhsCombine.addEventListener('change', window.actualizarUxAudio);
    if (wav2lip) wav2lip.addEventListener('change', window.actualizarUxAudio); // Escuchamos también Wav2Lip
    
    // Un pequeño retardo inicial para asegurar que la UI original ya se pintó
    setTimeout(window.actualizarUxAudio, 500);
});

// ==============================================================================
// --- LÓGICA DUAL REMBG (WAS + REMOVEBACKGROUND_SET) ---
// ==============================================================================
window.currentRembgBgBase64 = null;
window.rembgSetInstalled = false;

window.clearRembgBg = function() {
    window.currentRembgBgBase64 = null;
    const inp = document.getElementById('rembg_bg_input');
    if (inp) inp.value = '';
    const box = document.getElementById('rembg_bg_preview_box');
    const img = document.getElementById('rembg_bg_preview_img');
    const vid = document.getElementById('rembg_bg_preview_vid');
    if (box) box.classList.add('d-none');
    if (img) { img.src = ''; img.classList.add('d-none'); }
    if (vid) vid.classList.add('d-none');
};

window.actualizarUxRembg = function() {
    const selModel = document.getElementById('rembg_model');
    const selMode  = document.getElementById('rembg_bg_mode');
    const colorBox = document.getElementById('rembgColorBox');
    const fileBox  = document.getElementById('rembgBgFileBox');
    const setBox   = document.getElementById('rembgSetAdvancedBox');
    const batchRow = document.getElementById('rembgVideoBatchRow');
    const vidHint  = document.getElementById('rembgVideoHint');
    if (!selModel || !selMode) return;

    const esSet   = selModel.value.startsWith('SET::');
    const modo    = selMode.value;
    const esModoVideo = (document.getElementById('selector')?.value === '[VIDEO]')
        || (typeof window.currentVideoBase64 === 'string' && window.currentVideoBase64.startsWith('data:video/'));

    if (colorBox) colorBox.classList.toggle('d-none', modo !== 'color');
    if (fileBox)  fileBox.classList.toggle('d-none', modo !== 'image');
    if (setBox)   setBox.classList.toggle('d-none', !esSet);
    if (batchRow) batchRow.classList.toggle('d-none', !(esSet && esModoVideo));

    if (vidHint) {
        if (esModoVideo && !esSet) {
            const txtNeedSet = (typeof GartyLang !== 'undefined' && GartyLang.rembg_hint_vid_set)
                ? GartyLang.rembg_hint_vid_set
                : 'Para recortar o sustituir fondos en <b>vídeo</b>, elige un modelo del grupo <b>(SET)</b>.';
            vidHint.innerHTML = `<i class="bi bi-exclamation-triangle me-1"></i> ${txtNeedSet}`;
            vidHint.classList.remove('d-none');
        } else if (esModoVideo && modo === 'transparent') {
            const txtNoAlpha = (typeof GartyLang !== 'undefined' && GartyLang.rembg_hint_vid_alpha)
                ? GartyLang.rembg_hint_vid_alpha
                : 'El formato MP4 no guarda transparencia (saldrá fondo negro). Para vídeo usa <b>Color Sólido (Croma)</b> o <b>Sustituir Fondo</b>.';
            vidHint.innerHTML = `<i class="bi bi-info-circle me-1"></i> ${txtNoAlpha}`;
            vidHint.classList.remove('d-none');
        } else {
            vidHint.classList.add('d-none');
        }
    }
};

window.cargarModelosRembgSET = async function() {
    const sel = document.getElementById('rembg_model');
    if (!sel || sel.dataset.setLoaded === '1') return;

    try {
        const fd = new FormData();
        fd.append('action', 'get_rembg_models');
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data && data.installed && Array.isArray(data.groups) && data.groups.length > 0) {
            window.rembgSetInstalled = true;
            sel.dataset.setLoaded = '1';
            const valorPrevio = sel.value;

            data.groups.forEach(grp => {
                const og = document.createElement('optgroup');
                og.label = grp.label;
                grp.items.forEach(item => {
                    og.appendChild(new Option(item.label, item.value));
                });
                sel.appendChild(og);
            });

            // Si el usuario tenía guardado un modelo SET en preferencias, lo restauramos
            const savedPref = localStorage.getItem('pref_rembg_model') || valorPrevio;
            if (savedPref && Array.from(sel.options).some(o => o.value === savedPref)) {
                sel.value = savedPref;
            }

            const badge = document.getElementById('rembgSetBadge');
            if (badge) badge.classList.remove('d-none');
            window.actualizarUxRembg();
        }
    } catch (e) {
        console.warn('No se pudieron consultar los modelos Rembg SET:', e);
    }
};

document.addEventListener('DOMContentLoaded', () => {
    window.cargarModelosRembgSET();

    const rembgBgInput = document.getElementById('rembg_bg_input');
    if (rembgBgInput) {
        rembgBgInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (!file) return;

            const box = document.getElementById('rembg_bg_preview_box');
            const imgEl = document.getElementById('rembg_bg_preview_img');
            const vidEl = document.getElementById('rembg_bg_preview_vid');
            const vidName = document.getElementById('rembg_bg_vid_name');

            if (file.type.startsWith('video/')) {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    window.currentRembgBgBase64 = ev.target.result;
                    if (imgEl) imgEl.classList.add('d-none');
                    if (vidName) vidName.innerText = file.name;
                    if (vidEl) vidEl.classList.remove('d-none');
                    if (box) box.classList.remove('d-none');
                };
                reader.readAsDataURL(file);
            } else if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = (ev) => {
                    const img = new Image();
                    img.onload = () => {
                        let w = img.width, h = img.height;
                        const MAX = 1920;
                        if (w > h && w > MAX) { h = Math.round(h * (MAX / w)); w = MAX; }
                        else if (h >= w && h > MAX) { w = Math.round(w * (MAX / h)); h = MAX; }
                        const c = document.createElement('canvas');
                        c.width = w; c.height = h;
                        c.getContext('2d').drawImage(img, 0, 0, w, h);
                        window.currentRembgBgBase64 = c.toDataURL('image/jpeg', 0.90);
                        if (vidEl) vidEl.classList.add('d-none');
                        if (imgEl) { imgEl.src = window.currentRembgBgBase64; imgEl.classList.remove('d-none'); }
                        if (box) box.classList.remove('d-none');
                    };
                    img.src = ev.target.result;
                };
                reader.readAsDataURL(file);
            }
        });
    }
});

// ==============================================================================
// --- AUTODETECCIÓN Y UX REACTIVA PARA CONTROLNET E IP-ADAPTER / FLUX REDUX ---
// ==============================================================================
window.ipaCatalogoComfy = {
    ipadapter_models: [],
    clip_vision_models: [],
    style_models: []
};

window.cargarModelosIpAdapter = async function() {
    const selIpa = document.getElementById('ipaModel');
    if (!selIpa || selIpa.dataset.ipaLoaded === '1') return;

    try {
        const fd = new FormData();
        fd.append('action', 'get_ipa_models');
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();

        window.ipaCatalogoComfy = {
            ipadapter_models: Array.isArray(data.ipadapter_models) ? data.ipadapter_models : [],
            clip_vision_models: Array.isArray(data.clip_vision_models) ? data.clip_vision_models : [],
            style_models: Array.isArray(data.style_models) ? data.style_models : []
        };
        selIpa.dataset.ipaLoaded = '1';

        const rellenarSelect = (el, lista, prefKey, emptyLabel) => {
            if (!el) return;
            el.innerHTML = '';
            if (lista.length === 0) {
                el.add(new Option(emptyLabel, ''));
                return;
            }
            lista.forEach(item => el.add(new Option(item, item)));
            const saved = localStorage.getItem(prefKey);
            if (saved && lista.includes(saved)) el.value = saved;
        };

        const txtEmpty = (typeof GartyLang !== 'undefined' && GartyLang.opt_no_models_found) ? GartyLang.opt_no_models_found : '-- No detectados en ComfyUI --';
        rellenarSelect(document.getElementById('ipaModel'), window.ipaCatalogoComfy.ipadapter_models, 'pref_ipaModel', txtEmpty);
        rellenarSelect(document.getElementById('ipaClipVision'), window.ipaCatalogoComfy.clip_vision_models, 'pref_ipaClipVision', txtEmpty);
        rellenarSelect(document.getElementById('ipaStyleModel'), window.ipaCatalogoComfy.style_models, 'pref_ipaStyleModel', txtEmpty);

        window.actualizarUxHerramientasDiT();
    } catch (e) {
        console.warn('No se pudieron cargar los modelos IP-Adapter/Redux desde ComfyUI:', e);
    }
};

window.actualizarUxControlNet = function() {
    const cnSel = document.getElementById('cnModelSelector');
    const prepSel = document.getElementById('cnPreprocessor');
    const unionBox = document.getElementById('cnUnionTypeBox');
    if (!cnSel || !unionBox) return;

    const modName = (cnSel.value || '').toLowerCase();
    const prepVal = prepSel ? prepSel.value : 'none';
    const mostrarUnion = modName.includes('union') || prepVal === 'none';
    unionBox.classList.toggle('d-none', !mostrarUnion);
};

window.actualizarUxHerramientasDiT = function() {
    const cat = document.getElementById('selector')?.value || '[SDXL]';
    const modSel = document.getElementById('modelSelector');
    const opt = (modSel && modSel.selectedIndex >= 0) ? modSel.options[modSel.selectedIndex] : null;
    const modText = opt ? ((opt.value || '') + ' ' + (opt.text || '') + ' ' + (opt.dataset?.archivo || '')).toLowerCase() : '';

    const esFlux3 = /flux[\s._-]*3/.test(modText);
    const esFlux2 = !esFlux3 && (modText.includes('flux2') || modText.includes('flux 2') || modText.includes('klein') || modText.includes('kontext'));
    const esFlux1 = !esFlux2 && !esFlux3 && (modText.includes('flux') || (modText.includes('chroma') && !modText.includes('zavy')));
    const esMulticargaNativa = esFlux2 || esFlux3 || modText.includes('qwen') || modText.includes('krea2') || modText.includes('krea-2') || modText.includes('fibo') || modText.includes('minimax');
    const esOtroDitSinIpa = modText.includes('z-image') || modText.includes('zimage') || modText.includes('sd35') || modText.includes('sd3.5') || modText.includes('hunyuan') || modText.includes('hidream') || modText.includes('anima') || modText.includes('moss') || modText.includes('ideogram');

    // 1. Adaptación de IP-Adapter / Flux Redux
    const ipaBlock = document.getElementById('ipAdapterBlock');
    const ipaToggle = document.getElementById('ipAdapterToggle');
    const ipaTitle = document.getElementById('ipaTitleLabel');
    const ipaNotice = document.getElementById('ipaCompatNotice');
    const ipaAdv = document.getElementById('ipaAdvancedControls');
    const ipaRedux = document.getElementById('ipaReduxControls');
    const ipaClipRow = document.getElementById('ipaClipVisionRow');
    const ipaWeight = document.getElementById('ipaWeight');
    const ipaWeightLbl = document.getElementById('ipaWeightLabel');

    if (ipaBlock && ipaBlock.style.display !== 'none') {
        if (esMulticargaNativa || esOtroDitSinIpa) {
            if (ipaToggle) {
                ipaToggle.checked = false;
                ipaToggle.disabled = true;
                if (typeof toggleIpAdapterUI === 'function') toggleIpAdapterUI();
            }
            if (ipaTitle) ipaTitle.innerText = (typeof GartyLang !== 'undefined' && GartyLang.tit_ipadapter) ? GartyLang.tit_ipadapter : 'TRANSFERENCIA DE ESTILO (IP-Adapter)';
 			if (ipaNotice) {
				const msgMulti = (typeof GartyLang !== 'undefined' && GartyLang.ipa_notice_multitray)
					? GartyLang.ipa_notice_multitray
					: 'Este modelo admite referencias visuales directamente desde la <b>Bandeja Multicarga</b> superior (no requiere IP-Adapter).';
				const msgDit = (typeof GartyLang !== 'undefined' && GartyLang.ipa_notice_unsupported)
					? GartyLang.ipa_notice_unsupported
					: 'Este modelo DiT no admite IP-Adapter ni Flux Redux.';
				ipaNotice.innerHTML = `<span style="color: rgba(110, 223, 246, 0.60);"><i class="bi bi-info-circle me-1"></i> ${esMulticargaNativa ? msgMulti : msgDit}</span>`;
				ipaNotice.classList.remove('d-none');
			}	
        } else {
            if (ipaToggle) ipaToggle.disabled = false;
            if (ipaNotice) ipaNotice.classList.add('d-none');

            if (esFlux1) {
                if (ipaTitle) ipaTitle.innerText = (typeof GartyLang !== 'undefined' && GartyLang.tit_flux_redux) ? GartyLang.tit_flux_redux : 'TRANSFERENCIA DE ESTILO (FLUX Redux)';
                if (ipaAdv) ipaAdv.classList.add('d-none');
                if (ipaRedux) ipaRedux.classList.remove('d-none');
                if (ipaClipRow) ipaClipRow.classList.remove('d-none');
                if (ipaWeight) {
                    ipaWeight.max = '1.0';
                    if (parseFloat(ipaWeight.value) > 1.0) {
                        ipaWeight.value = '0.65';
                        if (ipaWeightLbl) ipaWeightLbl.innerText = '0.65';
                    }
                }
                const selClip = document.getElementById('ipaClipVision');
                if (selClip && !localStorage.getItem('pref_ipaClipVision')) {
                    const sigOpt = Array.from(selClip.options).find(o => o.value.toLowerCase().includes('sigclip'));
                    if (sigOpt) selClip.value = sigOpt.value;
                }
            } else {
                if (ipaTitle) ipaTitle.innerText = (typeof GartyLang !== 'undefined' && GartyLang.tit_ipadapter) ? GartyLang.tit_ipadapter : 'TRANSFERENCIA DE ESTILO (IP-Adapter)';
                if (ipaAdv) ipaAdv.classList.remove('d-none');
                if (ipaRedux) ipaRedux.classList.add('d-none');
                if (ipaClipRow) ipaClipRow.classList.remove('d-none');
                if (ipaWeight) ipaWeight.max = '2.0';

                const selIpa = document.getElementById('ipaModel');
                if (selIpa && !localStorage.getItem('pref_ipaModel')) {
                    const tokenCat = (cat === '[SD15]') ? 'sd15' : 'sdxl';
                    const matchOpt = Array.from(selIpa.options).find(o => o.value.toLowerCase().includes(tokenCat));
                    if (matchOpt) selIpa.value = matchOpt.value;
                }
                const selClip = document.getElementById('ipaClipVision');
                if (selClip && !localStorage.getItem('pref_ipaClipVision')) {
                    const vithOpt = Array.from(selClip.options).find(o => o.value.toLowerCase().includes('vit-h'));
                    if (vithOpt) selClip.value = vithOpt.value;
                }
            }
        }
    }

    // 2. Adaptación de ControlNet
    const cnBlock = document.getElementById('controlNetBlock');
    const cnToggle = document.getElementById('controlNetToggle');
    const cnNotice = document.getElementById('cnCompatNotice');
    if (cnBlock && cnBlock.style.display !== 'none') {
        const cnNoSoportado = modText.includes('minimax') || modText.includes('ideogram') || modText.includes('fibo') || esFlux2 || esFlux3;
        if (cnNoSoportado) {
            if (cnToggle) {
                cnToggle.checked = false;
                cnToggle.disabled = true;
                if (typeof toggleControlNetUI === 'function') toggleControlNetUI();
            }
			if (cnNotice) {
				const msgCnNo = (typeof GartyLang !== 'undefined' && GartyLang.cn_notice_unsupported)
					? GartyLang.cn_notice_unsupported
					: 'Este modelo utiliza condicionamiento multimodal propio y no admite nodos ControlNet externos.';
				cnNotice.innerHTML = `<span style="color: rgba(255, 218, 106, 0.60);"><i class="bi bi-exclamation-triangle me-1"></i> ${msgCnNo}</span>`;
				cnNotice.classList.remove('d-none');
			}
        } else {
            if (cnToggle) cnToggle.disabled = false;
            if (cnNotice) cnNotice.classList.add('d-none');
            window.actualizarUxControlNet();
        }
    }
	
	// 3. Adaptación de Inpaint Clásico vs Máscara Nativa DiT
    const isLamaActive = Boolean(document.getElementById('toggleLamaMode')?.checked);
    const classicCols = document.querySelectorAll('.inpaint-classic-only');
    const ditMaskNotice = document.getElementById('inpaintDiTNotice');
    if (!isLamaActive) {
        classicCols.forEach(el => el.classList.toggle('d-none', esMulticargaNativa));
        if (ditMaskNotice) ditMaskNotice.classList.toggle('d-none', !esMulticargaNativa);
    }
};

document.addEventListener('DOMContentLoaded', () => {
    window.cargarModelosIpAdapter();
	if (typeof cargarRostrosGuardados === 'function') cargarRostrosGuardados();
    const modSel = document.getElementById('modelSelector');
    if (modSel) {
        modSel.addEventListener('change', () => {
            setTimeout(window.actualizarUxHerramientasDiT, 50);
        });
    }
    setTimeout(window.actualizarUxHerramientasDiT, 250);
});

// ==========================================================================
// --- BLOQUE 3C: ANCLAJE DE FOTOGRAMA FINAL (FIRST-LAST FRAME EN [VIDEO]) ---
// ==========================================================================
window.clearEndFrame = function() {
    window.currentEndFrameBase64 = null;
    window.currentEndFrameName = '';
    if (typeof window.renderizarSlotFotogramaFinal === 'function') {
        window.renderizarSlotFotogramaFinal();
    }
};

window.procesarArchivoFotogramaFinal = function(file) {
    if (!file || !file.type || !file.type.startsWith('image/')) return;
    const reader = new FileReader();
    reader.onload = (ev) => {
        const img = new Image();
        img.onload = () => {
            const MAX_DIM = 1536;
            let w = img.width, h = img.height;
            if (w > MAX_DIM || h > MAX_DIM) {
                if (w >= h) { h = Math.round(h * (MAX_DIM / w)); w = MAX_DIM; }
                else { w = Math.round(w * (MAX_DIM / h)); h = MAX_DIM; }
            }
            const c = document.createElement('canvas');
            c.width = w; c.height = h;
            c.getContext('2d').drawImage(img, 0, 0, w, h);
            window.currentEndFrameBase64 = c.toDataURL('image/png');
            window.currentEndFrameName = file.name || 'end_frame.png';
            window.renderizarSlotFotogramaFinal();
        };
        img.src = ev.target.result;
    };
    reader.readAsDataURL(file);
};

window.renderizarSlotFotogramaFinal = function() {
    const mainBadge = document.getElementById('mainImgBadge');
    const existing = document.getElementById('endFrameSlot');
    if (existing) existing.remove();
    if (!mainBadge) return;
    if ((document.getElementById('selector')?.value || '') !== '[VIDEO]') return;

    const _l = (k, fb) => (typeof GartyLang !== 'undefined' && GartyLang[k]) ? GartyLang[k] : fb;
    const titleTxt = _l('vid_flf_title', 'Fotograma Final (opcional)');
    const hintTxt  = _l('vid_flf_hint', 'Ancla el destino del plano o cierra un bucle (MiniMax H3, Wan, LTX).');
    const pickTxt  = _l('vid_flf_btn_pick', 'Elegir imagen final');
    const dropTxt  = _l('vid_flf_drop_hint', 'o arrastra aquí');
    const loadTxt  = _l('vid_flf_loaded', 'Fotograma final');
    const clrTxt   = _l('vid_flf_clear', 'Quitar fotograma final');

    const selMod = document.getElementById('modelSelector');
    const modTxt = (selMod && selMod.selectedIndex >= 0 ? (selMod.options[selMod.selectedIndex].text + ' ' + selMod.value) : '').toLowerCase();
    const esHunyuan = modTxt.includes('hunyuan');
    const warnHunyuan = (esHunyuan && window.currentEndFrameBase64)
        ? `<div class="text-warning mt-1" style="font-size:0.74rem;"><i class="bi bi-info-circle me-1"></i>${_l('vid_flf_hunyuan_note', 'Nota: Hunyuan 1.5 no soporta fotograma final nativo; solo se usará el inicial.')}</div>`
        : '';

    let innerHtml = '';
    if (window.currentEndFrameBase64) {
        innerHtml = `
            <div class="d-flex align-items-center gap-2">
                <img src="${window.currentEndFrameBase64}" class="rounded border border-info" style="height:44px; width:44px; object-fit:cover;">
                <div class="flex-grow-1 text-truncate">
                    <div class="small fw-bold text-info text-truncate"><i class="bi bi-skip-end-circle-fill me-1"></i>${loadTxt}: ${window.currentEndFrameName}</div>
                    <div class="text-secondary text-truncate" style="font-size:0.73rem;">${hintTxt}</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-info py-0 px-2" onclick="document.getElementById('endFrameFileInput')?.click()" title="${pickTxt}">
                    <i class="bi bi-arrow-repeat"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="clearEndFrame()" title="${clrTxt}">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            ${warnHunyuan}`;
    } else {
        innerHtml = `
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="small">
                    <span class="text-info fw-bold"><i class="bi bi-skip-end-btn me-1"></i>${titleTxt}</span>
                    <span class="text-secondary ms-1 d-none d-sm-inline" style="font-size:0.75rem;">— ${hintTxt}</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="text-secondary small d-none d-md-inline" style="font-size:0.74rem;">${dropTxt}</span>
                    <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 fw-bold" onclick="document.getElementById('endFrameFileInput')?.click()">
                        <i class="bi bi-upload me-1"></i>${pickTxt}
                    </button>
                </div>
            </div>`;
    }

    mainBadge.insertAdjacentHTML('afterend', `
        <div id="endFrameSlot" class="p-2 mb-2 rounded border border-info bg-dark bg-opacity-75 shadow-sm" style="border-style: dashed !important; border-color: rgba(13,202,240,0.45) !important;">
            <input type="file" id="endFrameFileInput" accept="image/*" class="d-none">
            ${innerHtml}
        </div>
    `);

    const slot = document.getElementById('endFrameSlot');
    const fileIn = document.getElementById('endFrameFileInput');
    if (fileIn) {
        fileIn.onchange = (e) => {
            if (e.target.files && e.target.files[0]) window.procesarArchivoFotogramaFinal(e.target.files[0]);
        };
    }
    if (slot) {
        slot.ondragover = (e) => { e.preventDefault(); slot.classList.add('bg-info', 'bg-opacity-25'); };
        slot.ondragleave = () => { slot.classList.remove('bg-info', 'bg-opacity-25'); };
        slot.ondrop = (e) => {
            e.preventDefault();
            slot.classList.remove('bg-info', 'bg-opacity-25');
            if (e.dataTransfer?.files?.[0]) window.procesarArchivoFotogramaFinal(e.dataTransfer.files[0]);
        };
    }
};