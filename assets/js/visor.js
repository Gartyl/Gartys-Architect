// ==============================================================================
// --- VISOR.JS: VISOR PAN/ZOOM + CRIBADO TECLADO, COMPARADOR A/B Y LIENZO ---
// ==============================================================================

// Variables globales de estado
let visorScale = 1, visorPannedX = 0, visorPannedY = 0;
let isPanning = false, startPanX = 0, startPanY = 0;
let compareImageA = null, compareBtnA = null;

// Estado del Modo Cribado (navegación, acciones y sincronización diferida)
let visorItems = [];
let visorIndex = 0;
let visorNeedsPageSync = false;
let visorActionBusy = false;

// Variables para el Pan/Zoom del Comparador A/B
let compScale = 1, compPanX = 0, compPanY = 0;
let isCompPanning = false, startCompX = 0, startCompY = 0;

function _vLang(key, fallback = '') {
    if (typeof window.VisorLang !== 'undefined' && window.VisorLang[key]) return window.VisorLang[key];
    if (typeof GartyLang !== 'undefined' && GartyLang[key]) return GartyLang[key];
    return fallback;
}

// Helper universal para detectar si una ruta o base64 es un vídeo
function esRutaVideo(src) {
    if (!src || typeof src !== 'string') return false;
    const clean = src.split('?')[0].toLowerCase();
    return src.startsWith('data:video') || clean.endsWith('.mp4') || clean.endsWith('.webm') || clean.endsWith('.mov');
}

function _normalizarUrlVisor(u) {
    if (!u) return '';
    if (u.startsWith('data:') || u.startsWith('blob:')) return u;
    try { return new URL(u, window.location.href).href; } catch (e) { return u; }
}

function _visorSwal(opts) {
    const theme = typeof SwalDark !== 'undefined' ? SwalDark : (typeof Swal !== 'undefined' ? Swal : null);
    if (!theme) return Promise.resolve({ isConfirmed: false });
    const origDidOpen = opts.didOpen;
    return theme.fire({
        ...opts,
        didOpen: (popup) => {
            const container = popup.closest('.swal2-container');
            if (container) container.style.zIndex = '2000000';
            if (typeof origDidOpen === 'function') origDidOpen(popup);
        }
    });
}

function _visorToast(icon, title) {
    _visorSwal({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 1400,
        icon: icon,
        title: title
    });
}

function _recopilarItemsVisor() {
    let nodes = [];
    const dynCont = document.getElementById('historialDynamicContent');
    if (dynCont) {
        nodes = Array.from(dynCont.querySelectorAll('img[onclick*="abrirVisor"], video[onclick*="abrirVisor"]'));
    } else {
        const resImg = document.getElementById('imageResult');
        const asyncGal = document.getElementById('asyncGallery');
        if (asyncGal) nodes.push(...asyncGal.querySelectorAll('img[onclick*="abrirVisor"], video[onclick*="abrirVisor"]'));
        if (resImg) nodes.push(...resImg.querySelectorAll('img[onclick*="abrirVisor"], video[onclick*="abrirVisor"]'));
    }

    const isGaleriaPage = Boolean(document.querySelector('.masonry-grid'));

    return nodes.map(el => {
        const card = el.closest('.masonry-item')
            || el.closest('[id^="prompt-row-"]')
            || el.closest('.col-12, .col-6')
            || el.closest('.img-container');
        const container = el.closest('.img-container') || card;
        const favBtn = container ? container.querySelector('.btn-fav-img') : null;
        const pubBtn = container ? container.querySelector('.btn-pub-img') : null;
        const removeGalBtn = card ? card.querySelector('.btn-remove-fab') : null;

        let id = 0;
        if (card && card.id) {
            const mId = card.id.match(/^(?:prompt-row-|gallery-item-)(\d+)$/);
            if (mId) id = parseInt(mId[1], 10);
        }
        if (!id && favBtn) {
            const mFav = (favBtn.getAttribute('onclick') || '').match(/toggleFavorito\(\s*(\d+)/);
            if (mFav) id = parseInt(mFav[1], 10);
        }
        if (!id && pubBtn) {
            const mPub = (pubBtn.getAttribute('onclick') || '').match(/togglePublic\(\s*(\d+)/);
            if (mPub) id = parseInt(mPub[1], 10);
        }
        if (!id && removeGalBtn) {
            const mRem = (removeGalBtn.getAttribute('onclick') || '').match(/quitarGaleria\(\s*(\d+)/);
            if (mRem) id = parseInt(mRem[1], 10);
        }

        let deleteMode = null;
        if (isGaleriaPage) {
            if (removeGalBtn && id > 0) deleteMode = 'unpublish';
        } else if (id > 0) {
            deleteMode = 'delete';
        }

        return {
            el,
            src: el.currentSrc || el.src || el.getAttribute('src') || '',
            card,
            favBtn,
            pubBtn,
            removeGalBtn,
            id,
            deleteMode
        };
    });
}

function _resetVisorTransform() {
    const imgVisor = document.getElementById('imagenVisor');
    visorScale = 1;
    visorPannedX = 0;
    visorPannedY = 0;
    if (imgVisor) imgVisor.style.transform = 'translate(0px, 0px) scale(1)';
}

function _actualizarHudVisor() {
    const item = visorItems[visorIndex];
    const counter = document.getElementById('visorCounter');
    const btnPrev = document.getElementById('visorBtnPrev');
    const btnNext = document.getElementById('visorBtnNext');
    const btnFav  = document.getElementById('visorBtnFav');
    const btnPub  = document.getElementById('visorBtnPub');
    const btnDel  = document.getElementById('visorBtnDel');
    const fastWrap = document.getElementById('visorFastDelWrap');

    const hayVarios = visorItems.length > 1;
    if (counter) {
        counter.textContent = `${visorIndex + 1} / ${visorItems.length}`;
        counter.classList.toggle('d-none', !hayVarios);
    }
    if (btnPrev) btnPrev.classList.toggle('d-none', !hayVarios);
    if (btnNext) btnNext.classList.toggle('d-none', !hayVarios);

    if (btnFav) {
        if (item && item.favBtn && item.id > 0) {
            const isFav = item.favBtn.classList.contains('active');
            btnFav.classList.remove('d-none');
            btnFav.classList.toggle('btn-danger', isFav);
            btnFav.classList.toggle('btn-dark', !isFav);
            btnFav.classList.toggle('border-danger', isFav);
            btnFav.classList.toggle('border-secondary', !isFav);
            btnFav.innerHTML = isFav ? '<i class="bi bi-heart-fill"></i>' : '<i class="bi bi-heart"></i>';
        } else {
            btnFav.classList.add('d-none');
        }
    }

    if (btnPub) {
        if (item && item.pubBtn && item.id > 0) {
            const isPub = item.pubBtn.classList.contains('active');
            btnPub.classList.remove('d-none');
            btnPub.classList.toggle('btn-info', isPub);
            btnPub.classList.toggle('text-dark', isPub);
            btnPub.classList.toggle('btn-dark', !isPub);
            btnPub.classList.toggle('border-info', isPub);
            btnPub.classList.toggle('border-secondary', !isPub);
            btnPub.innerHTML = '<i class="bi bi-globe"></i>';
        } else {
            btnPub.classList.add('d-none');
        }
    }

    const puedeEliminar = Boolean(item && item.deleteMode);
    if (btnDel) {
        btnDel.classList.toggle('d-none', !puedeEliminar);
        if (puedeEliminar) {
            if (item.deleteMode === 'unpublish') {
                btnDel.innerHTML = '<i class="bi bi-eye-slash-fill"></i>';
                btnDel.title = _vLang('vis_hide_shortcut', 'Retirar de galería (Supr)');
            } else {
                btnDel.innerHTML = '<i class="bi bi-trash3"></i>';
                btnDel.title = _vLang('vis_del_shortcut', 'Eliminar (Supr)');
            }
        }
    }
    if (fastWrap) {
        fastWrap.classList.toggle('d-none', !puedeEliminar);
        fastWrap.classList.toggle('d-flex', puedeEliminar);
    }
}

function _renderizarItemActualVisor() {
    const item = visorItems[visorIndex];
    if (!item) return;

    const imgVisor = document.getElementById('imagenVisor');
    const vid = document.getElementById('videoVisor');
    const src = item.src;

    _resetVisorTransform();

    if (esRutaVideo(src)) {
        if (imgVisor) {
            imgVisor.style.display = 'none';
            imgVisor.removeAttribute('src');
        }
        if (vid) {
            vid.style.display = 'block';
            vid.src = src;
            vid.play().catch(() => {});
        }
    } else {
        if (vid) {
            vid.style.display = 'none';
            vid.pause();
            vid.removeAttribute('src');
            vid.load();
        }
        if (imgVisor) {
            imgVisor.style.display = 'block';
            imgVisor.src = src;
        }
    }

    _actualizarHudVisor();
}

// 1. LÓGICA DEL VISOR PRINCIPAL A PANTALLA COMPLETA + MODO CRIBADO
window.abrirVisor = function(src) {
    const visorBg = document.getElementById('visorPantallaCompleta');
    if (!visorBg) return;

    const lista = _recopilarItemsVisor();
    const clickTarget = (typeof window.event !== 'undefined' && window.event) ? window.event.target : null;
    const normSrc = _normalizarUrlVisor(src);

    let idx = -1;
    if (clickTarget) {
        idx = lista.findIndex(it => it.el === clickTarget);
    }
    if (idx === -1) {
        idx = lista.findIndex(it => _normalizarUrlVisor(it.src) === normSrc);
    }

    if (idx >= 0) {
        visorItems = lista;
        visorIndex = idx;
    } else {
        visorItems = [{ el: null, src, card: null, favBtn: null, pubBtn: null, removeGalBtn: null, id: 0, deleteMode: null }];
        visorIndex = 0;
    }

    _renderizarItemActualVisor();
    visorBg.style.display = 'flex';
};

window.cerrarVisor = function() {
    const imgVisor = document.getElementById('imagenVisor');
    const visorBg = document.getElementById('visorPantallaCompleta');
    const vid = document.getElementById('videoVisor');

    if (visorBg) visorBg.style.display = 'none';
    if (vid) {
        vid.pause();
        vid.removeAttribute('src');
        vid.load();
    }
    if (imgVisor) {
        imgVisor.removeAttribute('src');
    }
    _resetVisorTransform();

    if (visorNeedsPageSync) {
        visorNeedsPageSync = false;
        if (typeof window.sincronizarPaginaHistorial === 'function') {
            window.sincronizarPaginaHistorial();
        }
    }
};

window.visorNavegar = function(delta) {
    if (visorItems.length <= 1) return;
    visorIndex = (visorIndex + delta + visorItems.length) % visorItems.length;
    _renderizarItemActualVisor();
};

window.visorToggleFav = function() {
    const item = visorItems[visorIndex];
    if (!item || !item.favBtn || !item.id || typeof window.toggleFavorito !== 'function') return;
    window.toggleFavorito(item.id, item.favBtn);
    _actualizarHudVisor();
    const activo = item.favBtn.classList.contains('active');
    _visorToast(activo ? 'success' : 'info', activo ? _vLang('vis_toast_fav_on', 'Añadido a favoritos') : _vLang('vis_toast_fav_off', 'Quitado de favoritos'));
};

window.visorTogglePub = function() {
    const item = visorItems[visorIndex];
    if (!item || !item.pubBtn || !item.id || typeof window.togglePublic !== 'function') return;
    window.togglePublic(item.id, item.pubBtn);
    _actualizarHudVisor();
    const activo = item.pubBtn.classList.contains('active');
    _visorToast(activo ? 'success' : 'info', activo ? _vLang('vis_toast_pub_on', 'Publicado en galería') : _vLang('vis_toast_pub_off', 'Ocultado de galería'));
};

window.visorEliminarActual = async function() {
    if (visorActionBusy) return;
    const item = visorItems[visorIndex];
    if (!item || !item.deleteMode || !item.id) return;

    const fastMode = Boolean(document.getElementById('visorFastDelete')?.checked);
    const esUnpublish = (item.deleteMode === 'unpublish');

    if (!fastMode) {
        const resConf = await _visorSwal({
            title: esUnpublish ? _vLang('swal_remove_gal_tit', '¿Retirar de la galería?') : _vLang('avis_borrareg1', '¿Eliminar registro?'),
            text: esUnpublish ? _vLang('swal_remove_gal_txt', 'La imagen desaparecerá del escaparate público.') : _vLang('avis_borrareg2', 'Esta acción es irreversible.'),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#495057',
            confirmButtonText: esUnpublish
                ? '<i class="bi bi-eye-slash-fill"></i> ' + _vLang('btn_yes_hide', 'Sí, ocultar')
                : '<i class="bi bi-trash"></i> ' + _vLang('btn_siborrar', 'Sí, borrar'),
            cancelButtonText: _vLang('btn_cancelar', 'Cancelar')
        });
        if (!resConf.isConfirmed) return;
    }

    visorActionBusy = true;
    try {
        const fd = new FormData();
        if (esUnpublish) {
            fd.append('action', 'toggle_public');
            fd.append('prompt_id', item.id);
            fd.append('estado', 0);
        } else {
            fd.append('action', 'eliminar_prompt');
            fd.append('prompt_id', item.id);
        }

        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (!data || !data.success) {
            throw new Error(data?.error || (esUnpublish ? _vLang('err_hide_img', 'Error al ocultar la imagen.') : _vLang('vis_err_delete', 'Error al eliminar el elemento.')));
        }

        // Eliminamos la tarjeta del DOM de fondo
        if (item.card) {
            const parentHistCard = item.card.closest('.card-historial');
            item.card.remove();
            if (parentHistCard && !parentHistCard.querySelector('[id^="prompt-row-"]')) {
                parentHistCard.remove();
            }
        }
        visorNeedsPageSync = true;

        // Quitamos el elemento de la lista del visor y avanzamos sin cerrar
        visorItems.splice(visorIndex, 1);
        _visorToast('success', esUnpublish ? _vLang('swal_img_removed', 'Imagen retirada') : _vLang('vis_toast_deleted', 'Elemento eliminado'));

        if (visorItems.length === 0) {
            window.cerrarVisor();
        } else {
            if (visorIndex >= visorItems.length) visorIndex = visorItems.length - 1;
            _renderizarItemActualVisor();
        }
    } catch (e) {
        _visorSwal({ icon: 'error', title: 'Error', text: e.message });
    } finally {
        visorActionBusy = false;
    }
};

// 2. INICIALIZACIÓN DE EVENTOS PAN, ZOOM Y TECLADO DEL VISOR PRINCIPAL
document.addEventListener('DOMContentLoaded', () => {
    const imgVisor = document.getElementById('imagenVisor');
    const visorBg = document.getElementById('visorPantallaCompleta');

    if (visorBg && imgVisor) {
        visorBg.addEventListener('wheel', (e) => {
            if (visorBg.style.display !== 'flex' || imgVisor.style.display === 'none') return;
            e.preventDefault();
            visorScale += e.deltaY * -0.002;
            visorScale = Math.min(Math.max(0.5, visorScale), 6);
            imgVisor.style.transform = `translate(${visorPannedX}px, ${visorPannedY}px) scale(${visorScale})`;
        }, {passive: false});

        imgVisor.addEventListener('mousedown', (e) => {
            isPanning = true;
            imgVisor.style.cursor = 'grabbing';
            startPanX = e.clientX - visorPannedX;
            startPanY = e.clientY - visorPannedY;
        });

        window.addEventListener('mouseup', () => {
            isPanning = false;
            if (imgVisor) imgVisor.style.cursor = 'grab';
        });

        window.addEventListener('mousemove', (e) => {
            if (!isPanning || visorBg.style.display !== 'flex') return;
            visorPannedX = e.clientX - startPanX;
            visorPannedY = e.clientY - startPanY;
            imgVisor.style.transform = `translate(${visorPannedX}px, ${visorPannedY}px) scale(${visorScale})`;
        });

        imgVisor.addEventListener('dblclick', () => {
            visorScale = (visorScale > 1.2) ? 1 : 2;
            visorPannedX = 0; visorPannedY = 0;
            imgVisor.style.transform = `translate(0px, 0px) scale(${visorScale})`;
        });

        document.addEventListener('keydown', function(e) {
            if (visorBg.style.display !== 'flex') return;
            if (typeof Swal !== 'undefined' && Swal.isVisible()) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;

            const tag = e.target ? e.target.tagName : '';
            if ((tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') && e.target.id !== 'visorFastDelete') return;

            const k = e.key;
            if (k === 'Escape') {
                e.preventDefault();
                window.cerrarVisor();
            } else if (k === 'ArrowLeft') {
                e.preventDefault();
                window.visorNavegar(-1);
            } else if (k === 'ArrowRight') {
                e.preventDefault();
                window.visorNavegar(1);
            } else if (k === 'f' || k === 'F') {
                e.preventDefault();
                window.visorToggleFav();
            } else if (k === 'p' || k === 'P') {
                e.preventDefault();
                window.visorTogglePub();
            } else if (k === 'Delete') {
                e.preventDefault();
                window.visorEliminarActual();
            } else if (k === ' ') {
                const vid = document.getElementById('videoVisor');
                if (vid && vid.style.display !== 'none') {
                    e.preventDefault();
                    if (vid.paused) vid.play().catch(() => {});
                    else vid.pause();
                }
            }
        });
    }
});

// 3. MÓDULO: COMPARADOR MULTI-ELEMENTO (2-6 IMÁGENES/VÍDEOS, CORTINILLA A/B + CUADRÍCULA SINCRONIZADA)
const COMP_MAX_ITEMS = 6;
let compareItems = []; // [{ src, label, isVideo, btn, origHtml, hadBtnSecondary }]
let compMode = 'split'; // 'split' | 'grid'
let compIdxA = 0;
let compIdxB = 1;
let compSplitPercent = 50;
let isDraggingSplit = false;
let compVidSyncRaf = null;
let compVidSeeking = false;

function _compEscHtml(str) {
    return String(str || '').replace(/[&<>"']/g, m => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[m]));
}

function _compShortName(src, isVid) {
    if (!src) return '';
    if (src.startsWith('data:') || src.startsWith('blob:')) {
        return isVid ? _vLang('comp_media_video') : _vLang('comp_media_image');
    }
    const clean = src.split('?')[0];
    return decodeURIComponent(clean.split('/').pop() || clean);
}

function _compFormatTime(sec) {
    if (!isFinite(sec) || sec < 0) return '00:00';
    const m = Math.floor(sec / 60);
    const s = Math.floor(sec % 60);
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}

function _compRestoreBtn(item) {
    if (!item || !item.btn) return;
    item.btn.classList.remove('btn-success', 'text-white');
    if (item.hadBtnSecondary) item.btn.classList.add('btn-secondary');
    if (item.origHtml !== undefined) item.btn.innerHTML = item.origHtml;
}

function _compSyncCardButtons() {
    compareItems.forEach((item, idx) => {
        if (!item.btn) return;
        item.btn.classList.remove('btn-secondary');
        item.btn.classList.add('btn-success', 'text-white');
        item.btn.innerHTML = `<span class="fw-bold" style="font-size: 12px; line-height: 1;">${idx + 1}</span>`;
    });
}

function _compRenderDock() {
    const dock = document.getElementById('compareDock');
    const thumbs = document.getElementById('compareDockThumbs');
    const countEl = document.getElementById('compareDockCount');
    const btnSplit = document.getElementById('btnDockOpenSplit');
    const btnGrid = document.getElementById('btnDockOpenGrid');
    if (!dock || !thumbs) return;

    if (compareItems.length === 0) {
        dock.classList.add('d-none');
        thumbs.innerHTML = '';
        return;
    }

    dock.classList.remove('d-none');
    if (countEl) countEl.textContent = String(compareItems.length);
    const canOpen = compareItems.length >= 2;
    if (btnSplit) btnSplit.disabled = !canOpen;
    if (btnGrid) btnGrid.disabled = !canOpen;

    thumbs.innerHTML = compareItems.map((item, idx) => {
        const media = item.isVideo
            ? `<video src="${_compEscHtml(item.src)}#t=0.1" muted playsinline preload="metadata"></video>`
            : `<img src="${_compEscHtml(item.src)}" alt="">`;
        return `
            <div class="comp-dock-thumb" title="${_compEscHtml(item.label)}">
                ${media}
                <span class="comp-dock-num">${idx + 1}</span>
                <button type="button" class="comp-dock-del" onclick="quitarDeComparador(${idx})" title="${_compEscHtml(_vLang('comp_dock_remove'))}">&times;</button>
            </div>`;
    }).join('');
}

function prepararElementoComparador(id, src) {
    let el = document.getElementById(id);
    if (!el) return null;

    const isVid = esRutaVideo(src);
    const neededTag = isVid ? 'VIDEO' : 'IMG';

    if (el.tagName !== neededTag) {
        const nuevo = document.createElement(neededTag);
        nuevo.id = el.id;
        nuevo.className = 'comp-media';
        nuevo.draggable = false;
        el.replaceWith(nuevo);
        el = nuevo;
    } else {
        el.className = 'comp-media';
        el.draggable = false;
    }

    if (isVid) {
        el.muted = true;
        el.loop = true;
        el.autoplay = true;
        el.playsInline = true;
        el.src = src;
        el.load();
    } else {
        el.src = src;
    }
    return el;
}

function _compGetActiveVideos() {
    const scope = compMode === 'grid'
        ? document.getElementById('compareGridView')
        : document.getElementById('compareSplitView');
    if (!scope) return [];
    return Array.from(scope.querySelectorAll('video')).filter(v => v.getAttribute('src'));
}

function _compStopVideoSyncLoop() {
    if (compVidSyncRaf) {
        cancelAnimationFrame(compVidSyncRaf);
        compVidSyncRaf = null;
    }
}

function _compUpdateVideoBarState() {
    const bar = document.getElementById('compareVideoBar');
    if (!bar) return;
    const vids = _compGetActiveVideos();
    if (vids.length === 0) {
        bar.classList.add('d-none');
        _compStopVideoSyncLoop();
        return;
    }
    bar.classList.remove('d-none');
    _compUpdatePlayBtnIcon();
    _compStartVideoSyncLoop();
}

function _compUpdatePlayBtnIcon() {
    const btn = document.getElementById('compVidPlayBtn');
    if (!btn) return;
    const vids = _compGetActiveVideos();
    const anyPlaying = vids.some(v => !v.paused && !v.ended);
    btn.innerHTML = anyPlaying ? '<i class="bi bi-pause-fill"></i>' : '<i class="bi bi-play-fill"></i>';
}

function _compStartVideoSyncLoop() {
    _compStopVideoSyncLoop();
    const seek = document.getElementById('compVidSeek');
    const lbl = document.getElementById('compVidTimeLabel');

    const tick = () => {
        const modalComp = document.getElementById('modalComparador');
        if (!modalComp || !modalComp.classList.contains('show')) {
            _compStopVideoSyncLoop();
            return;
        }
        const vids = _compGetActiveVideos();
        if (vids.length > 0 && !compVidSeeking) {
            const master = vids.reduce((best, v) => ((v.duration || 0) > (best.duration || 0) ? v : best), vids[0]);
            const dur = isFinite(master.duration) && master.duration > 0 ? master.duration : 0;
            const cur = isFinite(master.currentTime) ? master.currentTime : 0;
            if (seek && dur > 0) seek.value = String(Math.round((cur / dur) * 1000));
            if (lbl) lbl.textContent = `${_compFormatTime(cur)} / ${_compFormatTime(dur)}`;
        }
        _compUpdatePlayBtnIcon();
        compVidSyncRaf = requestAnimationFrame(tick);
    };
    compVidSyncRaf = requestAnimationFrame(tick);
}

window.toggleCompareVideosPlay = function() {
    const vids = _compGetActiveVideos();
    if (!vids.length) return;
    const anyPlaying = vids.some(v => !v.paused && !v.ended);
    vids.forEach(v => {
        if (anyPlaying) v.pause();
        else v.play().catch(() => {});
    });
    _compUpdatePlayBtnIcon();
};

window.restartCompareVideos = function() {
    const vids = _compGetActiveVideos();
    vids.forEach(v => {
        try { v.currentTime = 0; } catch (e) {}
        v.play().catch(() => {});
    });
    _compUpdatePlayBtnIcon();
};

window.stepCompareVideos = function(dir) {
    const vids = _compGetActiveVideos();
    if (!vids.length) return;
    const step = (1 / 24) * dir;
    vids.forEach(v => {
        v.pause();
        const dur = isFinite(v.duration) ? v.duration : 9999;
        const target = Math.min(Math.max(0, (v.currentTime || 0) + step), Math.max(0, dur - 0.001));
        try { v.currentTime = target; } catch (e) {}
    });
    _compUpdatePlayBtnIcon();
};

function _compApplyTransform() {
    const scope = compMode === 'grid'
        ? document.getElementById('compareGridView')
        : document.getElementById('compareSplitView');
    if (!scope) return;
    scope.querySelectorAll('.comp-transform-layer').forEach(layer => {
        layer.style.transform = `translate(${compPanX}px, ${compPanY}px) scale(${compScale})`;
    });
    const zoomLbl = document.getElementById('compZoomLabel');
    if (zoomLbl) zoomLbl.textContent = `${Math.round(compScale * 100)}%`;
}

window.resetComparadorVista = function() {
    compScale = 1;
    compPanX = 0;
    compPanY = 0;
    _compApplyTransform();
};

function _compZoomAt(factor, clientX, clientY, viewportEl) {
    const vp = viewportEl || (compMode === 'grid'
        ? document.querySelector('#compareGridView .comp-grid-cell')
        : document.getElementById('compareSplitView'));
    if (!vp) return;
    const rect = vp.getBoundingClientRect();
    if (!rect.width || !rect.height) return;

    const mx = (typeof clientX === 'number') ? (clientX - rect.left) : rect.width / 2;
    const my = (typeof clientY === 'number') ? (clientY - rect.top) : rect.height / 2;

    const ix = (mx - compPanX) / compScale;
    const iy = (my - compPanY) / compScale;
    const nextScale = Math.min(Math.max(0.5, compScale * factor), 8);

    compPanX = mx - ix * nextScale;
    compPanY = my - iy * nextScale;
    compScale = nextScale;
    _compApplyTransform();
}

window.zoomComparadorBoton = function(factor) {
    _compZoomAt(factor);
};

window.updateSliderPos = function(percent) {
    const p = Math.min(Math.max(0, Number(percent)), 100);
    compSplitPercent = p;
    const layerA = document.getElementById('compareLayerA');
    const line = document.getElementById('compareLine');
    if (layerA) layerA.style.clipPath = `inset(0 ${100 - p}% 0 0)`;
    if (line) line.style.left = `${p}%`;
};

function _compRenderSlotSelectors() {
    const wrapA = document.getElementById('compSlotBtnsA');
    const wrapB = document.getElementById('compSlotBtnsB');
    if (!wrapA || !wrapB) return;

    wrapA.innerHTML = compareItems.map((item, i) => `
        <button type="button" class="btn ${i === compIdxA ? 'btn-primary' : 'btn-outline-secondary text-light'}"
                onclick="setCompareSlot('A', ${i})" title="${_compEscHtml(item.label)}">${i + 1}</button>
    `).join('');

    wrapB.innerHTML = compareItems.map((item, i) => `
        <button type="button" class="btn ${i === compIdxB ? 'btn-success' : 'btn-outline-secondary text-light'}"
                onclick="setCompareSlot('B', ${i})" title="${_compEscHtml(item.label)}">${i + 1}</button>
    `).join('');
}

function _compRenderSplitView() {
    if (compareItems.length < 2) return;
    if (compIdxA >= compareItems.length) compIdxA = 0;
    if (compIdxB >= compareItems.length || compIdxB === compIdxA) {
        compIdxB = (compIdxA + 1) % compareItems.length;
    }

    const itemA = compareItems[compIdxA];
    const itemB = compareItems[compIdxB];
    const elA = prepararElementoComparador('compareImgA', itemA.src);
    const elB = prepararElementoComparador('compareImgB', itemB.src);

    const badgeA = document.querySelector('#compareBadgeA .comp-badge-name');
    const badgeB = document.querySelector('#compareBadgeB .comp-badge-name');
    if (badgeA) badgeA.textContent = `${compIdxA + 1} · ${itemA.label}`;
    if (badgeB) badgeB.textContent = `${compIdxB + 1} · ${itemB.label}`;

    _compRenderSlotSelectors();
    window.updateSliderPos(compSplitPercent);
    _compApplyTransform();

    setTimeout(() => {
        if (elA && elA.tagName === 'VIDEO') { try { elA.currentTime = 0; } catch (e) {} elA.play().catch(() => {}); }
        if (elB && elB.tagName === 'VIDEO') { try { elB.currentTime = 0; } catch (e) {} elB.play().catch(() => {}); }
        _compUpdateVideoBarState();
    }, 120);
}

function _compRenderGridView() {
    const grid = document.getElementById('compareGridView');
    if (!grid) return;

    const n = compareItems.length;
    const cols = n <= 2 ? 2 : (n === 4 ? 2 : 3);
    const rows = n <= 3 ? 1 : 2;
    grid.style.gridTemplateColumns = `repeat(${cols}, 1fr)`;
    grid.style.gridTemplateRows = `repeat(${rows}, 1fr)`;

    grid.innerHTML = compareItems.map((item, idx) => {
        const media = item.isVideo
            ? `<video src="${_compEscHtml(item.src)}" class="comp-media" muted loop autoplay playsinline draggable="false"></video>`
            : `<img src="${_compEscHtml(item.src)}" class="comp-media" draggable="false" alt="">`;
        return `
            <div class="comp-grid-cell" data-comp-idx="${idx}">
                <div class="comp-label-badge text-truncate" style="left: 8px; top: 8px; max-width: calc(100% - 16px);">
                    <span class="badge bg-info text-dark me-1">${idx + 1}</span>${_compEscHtml(item.label)}
                </div>
                <div class="comp-transform-layer">
                    ${media}
                </div>
            </div>`;
    }).join('');

    const countBadge = document.getElementById('compGridCountBadge');
    if (countBadge) countBadge.textContent = _vLang('comp_grid_items').replace('{n}', n);

    _compApplyTransform();

    setTimeout(() => {
        grid.querySelectorAll('video').forEach(v => {
            try { v.currentTime = 0; } catch (e) {}
            v.play().catch(() => {});
        });
        _compUpdateVideoBarState();
    }, 120);
}

function _compPauseAllModalVideos() {
    _compStopVideoSyncLoop();
    const modalComp = document.getElementById('modalComparador');
    if (!modalComp) return;
    modalComp.querySelectorAll('video').forEach(v => {
        v.pause();
    });
}

window.setCompareMode = function(mode) {
    if (compareItems.length < 2) return;
    _compPauseAllModalVideos();
    compMode = (mode === 'grid') ? 'grid' : 'split';

    const splitView = document.getElementById('compareSplitView');
    const gridView = document.getElementById('compareGridView');
    const splitFooter = document.getElementById('compareSplitFooter');
    const gridFooter = document.getElementById('compareGridFooter');
    const btnSplit = document.getElementById('btnCompModeSplit');
    const btnGrid = document.getElementById('btnCompModeGrid');

    const isSplit = compMode === 'split';
    if (splitView) splitView.classList.toggle('d-none', !isSplit);
    if (gridView) gridView.classList.toggle('d-none', isSplit);
    if (splitFooter) splitFooter.classList.toggle('d-none', !isSplit);
    if (gridFooter) gridFooter.classList.toggle('d-none', isSplit);

    if (btnSplit) btnSplit.className = isSplit ? 'btn btn-info text-dark fw-semibold' : 'btn btn-outline-info';
    if (btnGrid) btnGrid.className = !isSplit ? 'btn btn-info text-dark fw-semibold' : 'btn btn-outline-info';

    window.resetComparadorVista();
    if (isSplit) _compRenderSplitView();
    else _compRenderGridView();
};

window.setCompareSlot = function(slot, idx) {
    if (idx < 0 || idx >= compareItems.length) return;
    if (slot === 'A') {
        if (idx === compIdxB) compIdxB = compIdxA;
        compIdxA = idx;
    } else {
        if (idx === compIdxA) compIdxA = compIdxB;
        compIdxB = idx;
    }
    _compRenderSplitView();
};

window.swapCompareAB = function() {
    const tmp = compIdxA;
    compIdxA = compIdxB;
    compIdxB = tmp;
    _compRenderSplitView();
};

window.abrirComparador = function(mode) {
    if (compareItems.length < 2) return;
    const modalEl = document.getElementById('modalComparador');
    if (!modalEl || typeof bootstrap === 'undefined') return;

    const targetMode = mode || (compareItems.length > 2 ? 'grid' : 'split');
    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    modal.show();
    window.setCompareMode(targetMode);
};

window.quitarDeComparador = function(idx) {
    if (idx < 0 || idx >= compareItems.length) return;
    const [removed] = compareItems.splice(idx, 1);
    _compRestoreBtn(removed);
    _compSyncCardButtons();
    _compRenderDock();
};

window.prepararComparacion = function(imgSrc, btnElement) {
    const existingIdx = compareItems.findIndex(item => item.src === imgSrc);
    if (existingIdx !== -1) {
        window.quitarDeComparador(existingIdx);
        return;
    }

    if (compareItems.length >= COMP_MAX_ITEMS) {
        const swalTheme = typeof SwalDark !== 'undefined' ? SwalDark : (typeof Swal !== 'undefined' ? Swal : null);
        if (swalTheme) {
            swalTheme.fire({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2200,
                icon: 'warning',
                title: _vLang('comp_max_items').replace('{n}', COMP_MAX_ITEMS)
            });
        }
        return;
    }

    const isVid = esRutaVideo(imgSrc);
    compareItems.push({
        src: imgSrc,
        label: _compShortName(imgSrc, isVid),
        isVideo: isVid,
        btn: btnElement || null,
        origHtml: btnElement ? btnElement.innerHTML : undefined,
        hadBtnSecondary: btnElement ? btnElement.classList.contains('btn-secondary') : false
    });

    _compSyncCardButtons();
    _compRenderDock();
};

window.cancelarComparacion = function() {
    compareItems.forEach(_compRestoreBtn);
    compareItems = [];
    compIdxA = 0;
    compIdxB = 1;
    _compRenderDock();
};

// Eventos de PAN / ZOOM / CORTINILLA y VÍDEO del comparador
document.addEventListener('DOMContentLoaded', () => {
    const modalComp = document.getElementById('modalComparador');
    if (!modalComp) return;

    const stage = document.getElementById('compareStageBody');
    const splitView = document.getElementById('compareSplitView');
    const splitHandle = document.getElementById('compareLine');
    const seekInput = document.getElementById('compVidSeek');

    modalComp.addEventListener('hidden.bs.modal', () => {
        _compPauseAllModalVideos();
        ['compareImgA', 'compareImgB'].forEach(id => {
            const el = document.getElementById(id);
            if (el && el.tagName === 'VIDEO') {
                el.removeAttribute('src');
                el.load();
            }
        });
        const grid = document.getElementById('compareGridView');
        if (grid) grid.innerHTML = '';
    });

    // Arrastre exclusivo de la cortinilla central
    if (splitHandle) {
        const startSplitDrag = (e) => {
            e.preventDefault();
            e.stopPropagation();
            isDraggingSplit = true;
            splitHandle.classList.add('is-dragging');
        };
        splitHandle.addEventListener('mousedown', startSplitDrag);
        splitHandle.addEventListener('touchstart', startSplitDrag, { passive: false });
    }

    // Rueda del ratón: zoom centrado en el puntero (cortinilla o celda activa)
    if (stage) {
        stage.addEventListener('wheel', (e) => {
            e.preventDefault();
            const vp = compMode === 'grid'
                ? (e.target.closest('.comp-grid-cell') || document.querySelector('#compareGridView .comp-grid-cell'))
                : splitView;
            const factor = e.deltaY < 0 ? 1.15 : (1 / 1.15);
            _compZoomAt(factor, e.clientX, e.clientY, vp);
        }, { passive: false });

        // Clic izquierdo y arrastre para Pan en cualquier punto libre de la imagen
        stage.addEventListener('mousedown', (e) => {
            if (e.button !== 0) return;
            if (e.target.closest('#compareLine, button, input')) return;
            e.preventDefault();
            isCompPanning = true;
            startCompX = e.clientX - compPanX;
            startCompY = e.clientY - compPanY;
            const vp = compMode === 'grid' ? e.target.closest('.comp-grid-cell') : splitView;
            if (vp) vp.classList.add('is-panning');
        });

        // Doble clic: volver a 100%
        stage.addEventListener('dblclick', (e) => {
            if (e.target.closest('#compareLine, button, input')) return;
            window.resetComparadorVista();
        });
    }

    window.addEventListener('mousemove', (e) => {
        if (isDraggingSplit && splitView) {
            const rect = splitView.getBoundingClientRect();
            if (rect.width > 0) {
                const pct = ((e.clientX - rect.left) / rect.width) * 100;
                window.updateSliderPos(pct);
            }
            return;
        }
        if (!isCompPanning) return;
        compPanX = e.clientX - startCompX;
        compPanY = e.clientY - startCompY;
        _compApplyTransform();
    });

    window.addEventListener('touchmove', (e) => {
        if (!isDraggingSplit || !splitView || !e.touches.length) return;
        const rect = splitView.getBoundingClientRect();
        if (rect.width > 0) {
            const pct = ((e.touches[0].clientX - rect.left) / rect.width) * 100;
            window.updateSliderPos(pct);
        }
    }, { passive: true });

    const endAllDrags = () => {
        if (isDraggingSplit) {
            isDraggingSplit = false;
            if (splitHandle) splitHandle.classList.remove('is-dragging');
        }
        if (isCompPanning) {
            isCompPanning = false;
            modalComp.querySelectorAll('.is-panning').forEach(el => el.classList.remove('is-panning'));
        }
    };
    window.addEventListener('mouseup', endAllDrags);
    window.addEventListener('touchend', endAllDrags);

    // Barra de tiempo sincronizada para vídeos
    if (seekInput) {
        seekInput.addEventListener('mousedown', () => { compVidSeeking = true; });
        seekInput.addEventListener('touchstart', () => { compVidSeeking = true; }, { passive: true });
        const finishSeek = () => { compVidSeeking = false; };
        seekInput.addEventListener('mouseup', finishSeek);
        seekInput.addEventListener('touchend', finishSeek);
        seekInput.addEventListener('input', () => {
            const vids = _compGetActiveVideos();
            if (!vids.length) return;
            const ratio = Number(seekInput.value) / 1000;
            const master = vids.reduce((best, v) => ((v.duration || 0) > (best.duration || 0) ? v : best), vids[0]);
            const maxDur = isFinite(master.duration) ? master.duration : 0;
            const target = ratio * maxDur;
            vids.forEach(v => {
                const d = isFinite(v.duration) ? v.duration : target;
                try { v.currentTime = Math.min(target, Math.max(0, d - 0.001)); } catch (e) {}
            });
            const lbl = document.getElementById('compVidTimeLabel');
            if (lbl) lbl.textContent = `${_compFormatTime(target)} / ${_compFormatTime(maxDur)}`;
        });
    }
});

// 4. LÓGICA DE ZOOM PARA EL LIENZO DE INPAINT (PINTURA)
window.escalaLienzoActual = 100;

window.zoomLienzo = function(incremento) {
    window.escalaLienzoActual += incremento;
    if (window.escalaLienzoActual < 50) window.escalaLienzoActual = 50;
    if (window.escalaLienzoActual > 500) window.escalaLienzoActual = 500;

    const lienzo = document.getElementById('lienzoZoom');
    if (lienzo) lienzo.style.width = window.escalaLienzoActual + '%';
    if (typeof window.updateCursor === 'function') window.updateCursor();
};

window.resetZoomLienzo = function() {
    window.escalaLienzoActual = 100;
    const lienzo = document.getElementById('lienzoZoom');
    if (lienzo) lienzo.style.width = '100%';
    if (typeof window.updateCursor === 'function') window.updateCursor();
};