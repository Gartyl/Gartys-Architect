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

// 3. MÓDULO: COMPARADOR A/B (INTERCAMBIO NATIVO IMG <-> VIDEO MANTENIENDO ID Y LAYOUT)
function prepararElementoComparador(id, src) {
    let el = document.getElementById(id);
    if (!el) return null;

    // Guardamos el estilo original exacto de modal_compare.php la primera vez
    if (el.dataset.baseStyle === undefined) {
        el.dataset.baseStyle = el.getAttribute('style') || '';
    }

    const isVid = esRutaVideo(src);
    const neededTag = isVid ? 'VIDEO' : 'IMG';

    if (el.tagName !== neededTag) {
        const nuevo = document.createElement(neededTag);
        nuevo.id = el.id;
        nuevo.className = el.className;
        nuevo.setAttribute('style', el.dataset.baseStyle);
        nuevo.dataset.baseStyle = el.dataset.baseStyle;
        nuevo.draggable = false;
        el.replaceWith(nuevo);
        el = nuevo;
    } else {
        el.setAttribute('style', el.dataset.baseStyle);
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

window.prepararComparacion = function(imgSrc, btnElement) {
    if (!compareImageA) {
        compareImageA = imgSrc;
        compareBtnA = btnElement;

        btnElement.classList.replace('btn-secondary', 'btn-success');
        btnElement.innerHTML = '<i class="bi bi-check2"></i>';

        const swalTheme = typeof SwalDark !== 'undefined' ? SwalDark : Swal;
        const textoAviso = (typeof GartyLang !== 'undefined')
            ? (GartyLang.swal_img_a_mem || GartyLang.swal_compare_a_mem || 'Imagen A memorizada')
            : 'Imagen A memorizada';

        swalTheme.fire({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            icon: 'info',
            title: textoAviso
        });
    } else {
        if (compareImageA === imgSrc) {
            window.cancelarComparacion();
            return;
        }

        const elA = prepararElementoComparador('compareImgA', compareImageA);
        const elB = prepararElementoComparador('compareImgB', imgSrc);

        // Reset de Pan & Zoom del comparador
        compScale = 1; compPanX = 0; compPanY = 0;
        if (elA) elA.style.transform = `translate(0px, 0px) scale(1)`;
        if (elB) elB.style.transform = `translate(0px, 0px) scale(1)`;

        const slider = document.getElementById('compareSlider');
        if (slider) slider.value = 50;
        window.updateSliderPos(50);

        const modalEl = document.getElementById('modalComparador');
        if (modalEl && typeof bootstrap !== 'undefined') {
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            modal.show();

            // Arrancamos y sincronizamos los vídeos una vez que el modal ya es visible en el DOM
            setTimeout(() => {
                if (elA && elA.tagName === 'VIDEO') { elA.currentTime = 0; elA.play().catch(() => {}); }
                if (elB && elB.tagName === 'VIDEO') { elB.currentTime = 0; elB.play().catch(() => {}); }
            }, 150);
        }

        window.cancelarComparacion();
    }
};

window.cancelarComparacion = function() {
    if (compareBtnA) {
        compareBtnA.classList.replace('btn-success', 'btn-secondary');
        compareBtnA.innerHTML = '<i class="bi bi-symmetry-vertical"></i>';
    }
    compareImageA = null;
    compareBtnA = null;
};

window.updateSliderPos = function(percent) {
    const imgA = document.getElementById('compareImgA');
    const line = document.getElementById('compareLine');
    if (imgA) imgA.style.clipPath = `polygon(0 0, ${percent}% 0, ${percent}% 100%, 0 100%)`;
    if (line) line.style.left = `${percent}%`;
};

// Eventos de limpieza y PAN/ZOOM para el modal comparador
document.addEventListener('DOMContentLoaded', () => {
    const modalComp = document.getElementById('modalComparador');
    if (modalComp) {
        modalComp.addEventListener('hidden.bs.modal', () => {
            window.cancelarComparacion();
            ['compareImgA', 'compareImgB'].forEach(id => {
                const el = document.getElementById(id);
                if (el && el.tagName === 'VIDEO') {
                    el.pause();
                    el.removeAttribute('src');
                    el.load();
                }
            });
        });

        // Rueda del ratón para Zoom simultáneo
        modalComp.addEventListener('wheel', (e) => {
            const imgA = document.getElementById('compareImgA');
            const imgB = document.getElementById('compareImgB');
            if (!imgA || !imgB) return;
            e.preventDefault();
            compScale += e.deltaY * -0.002;
            compScale = Math.min(Math.max(0.5, compScale), 6);
            imgA.style.transform = `translate(${compPanX}px, ${compPanY}px) scale(${compScale})`;
            imgB.style.transform = `translate(${compPanX}px, ${compPanY}px) scale(${compScale})`;
        }, {passive: false});

        // Clic y Arrastrar para Desplazamiento (Pan)
        modalComp.addEventListener('mousedown', (e) => {
            if (e.target.id === 'compareSlider' || e.target.closest('button, input, .btn-close, .modal-header')) return;
            e.preventDefault();
            isCompPanning = true;
            startCompX = e.clientX - compPanX;
            startCompY = e.clientY - compPanY;
            modalComp.style.cursor = 'grabbing';
        });

        window.addEventListener('mouseup', () => {
            isCompPanning = false;
            if (modalComp) modalComp.style.cursor = 'default';
        });

        window.addEventListener('mousemove', (e) => {
            if (!isCompPanning) return;
            const imgA = document.getElementById('compareImgA');
            const imgB = document.getElementById('compareImgB');
            if (!imgA || !imgB) return;
            compPanX = e.clientX - startCompX;
            compPanY = e.clientY - startCompY;
            imgA.style.transform = `translate(${compPanX}px, ${compPanY}px) scale(${compScale})`;
            imgB.style.transform = `translate(${compPanX}px, ${compPanY}px) scale(${compScale})`;
        });

        // Doble clic para resetear la vista rápidamente
        modalComp.addEventListener('dblclick', () => {
            compScale = 1; compPanX = 0; compPanY = 0;
            const imgA = document.getElementById('compareImgA');
            const imgB = document.getElementById('compareImgB');
            if (imgA) imgA.style.transform = `translate(0px, 0px) scale(1)`;
            if (imgB) imgB.style.transform = `translate(0px, 0px) scale(1)`;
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