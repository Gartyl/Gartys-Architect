// ==============================================================================
// --- ESTUDIO DE PERSONAJE Y ESCENAS (v1.2.9 BLOQUE A) ---
// ==============================================================================
(function () {
    const state = {
        cargado: false,
        personajes: [],
        modelos: [],
        llms: [],
        voces: [],
        audios: [],
        escenas: [],
        escenaId: 0,
        videoFinal: '',
        srtFinal: '',
        bgmUploadFile: null,
        bgmPreviewUrl: null,
        viendoMaster: false,
        dirty: false,
        tomas: [],
        tomaIdx: 0,
        ocupado: false,
        colaActiva: false,
        seqPlaying: false,
        seqQueue: [],
        seqPos: 0,
        pollTimer: null,
        pollReject: null,
        activePromptId: '',
        cancelSolicitado: false,
        clockTimer: null,
        clockStart: 0,
        renderizandoLive: false,
        livePreviewUrl: null
    };

    const $ = (id) => document.getElementById(id);

    function _eLang(key, fallback = '') {
        if (window.ESTUDIO_I18N && window.ESTUDIO_I18N[key]) return window.ESTUDIO_I18N[key];
        if (window.LANG && window.LANG[key]) return window.LANG[key];
        return fallback;
    }

    function _esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
	
	function generarTituloAutoEscena() {
        const now = new Date();
        const dd = String(now.getDate()).padStart(2, '0');
        const mm = String(now.getMonth() + 1).padStart(2, '0');
        const hh = String(now.getHours()).padStart(2, '0');
        const mi = String(now.getMinutes()).padStart(2, '0');
        const prefijo = _eLang('est_auto_scene_prefix', 'Escena');
        return `${prefijo} ${dd}/${mm} ${hh}:${mi}`;
    }
	
	function sanitizarNombreArchivo(str) {
        const limpio = String(str || '')
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-zA-Z0-9_-]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 60);
        return limpio || 'escena_estudio';
    }

    function descargarTextoArchivo(contenido, nombreArchivo, mimeType) {
        const blob = new Blob([contenido], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = nombreArchivo;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    function crearErrorCancelado() {
        const err = new Error(_eLang('est_status_cancelled', 'Renderizado cancelado.'));
        err.isCancelled = true;
        return err;
    }

    function nuevaTomaVacia(castId = '') {
        const defaultCast = castId || (state.personajes[0] ? String(state.personajes[0].id) : '');
        return {
            uid: 'shot_' + Date.now() + '_' + Math.floor(Math.random() * 10000),
            cast_id: defaultCast,
            extra_cast_ids: [],
            dialogo: '',
            accion: '',
            emocion: 'calm',
            duracion: 'auto',
            frames_custom: '',
            seed: '',
            trim_start: '',
            trim_end: '',
            usar_refs: true,
            selected_refs: null,
            usar_loras: true,
            selected_loras: null,
            frame0_file: '',
            frame0_dataUrl: '',
            audio_file: '',
            audio_meta: null,
            video_file: '',
            video_history: []
        };
    }

    function tomaActiva() {
        if (!state.tomas.length) {
            state.tomas.push(nuevaTomaVacia());
            state.tomaIdx = 0;
        }
        if (state.tomaIdx < 0 || state.tomaIdx >= state.tomas.length) {
            state.tomaIdx = 0;
        }
        return state.tomas[state.tomaIdx];
    }

    function buscarPersonaje(id) {
        return state.personajes.find(x => String(x.id) === String(id)) || null;
    }

    function obtenerPersonajesToma(t) {
        if (!t) return [];
        const ids = [];
        if (t.cast_id) ids.push(String(t.cast_id));
        if (Array.isArray(t.extra_cast_ids)) {
            t.extra_cast_ids.forEach(id => {
                const s = String(id || '');
                if (s && !ids.includes(s)) ids.push(s);
            });
        }
        return ids.map(id => buscarPersonaje(id)).filter(Boolean);
    }
	
	function construirPrefijosCast(personajesToma) {
        const esMulti = personajesToma.length > 1;
        const partes = [];
        personajesToma.forEach(ch => {
            if (!ch || !ch.trigger_prompt) return;
            const tr = ch.trigger_prompt.trim().replace(/\.+$/, '');
            if (!tr) return;
            const nombre = String(ch.nombre || '').trim();
            let linea = tr;
            if (esMulti && nombre) {
                const reNombre = new RegExp('^' + nombre.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*[:,-]', 'i');
                if (!reNombre.test(tr)) {
                    linea = `${nombre}: ${tr}`;
                }
            }
            if (!partes.includes(linea)) partes.push(linea);
        });
        return partes;
    }

    function listarRefsDisponibles(p) {
        if (!p) return [];
        if (Array.isArray(p.ref_images) && p.ref_images.length > 0) {
            return p.ref_images.filter(Boolean);
        }
        return p.avatar_path ? [p.avatar_path] : [];
    }

    function listarRefsDisponiblesToma(t) {
        const chars = obtenerPersonajesToma(t);
        const vistos = new Set();
        const out = [];
        chars.forEach(p => {
            listarRefsDisponibles(p).forEach(fname => {
                if (vistos.has(fname)) return;
                vistos.add(fname);
                out.push({ fname, charId: String(p.id), charName: p.nombre || '' });
            });
        });
        return out;
    }

    function obtenerRefsSeleccionadas(t) {
        if (!t || t.usar_refs === false) return [];
        const disp = listarRefsDisponiblesToma(t).map(x => x.fname);
        if (!disp.length) return [];
        if (Array.isArray(t.selected_refs)) {
            return t.selected_refs.filter(f => disp.includes(f));
        }
        return disp;
    }

    function renderizarCastExtra(t) {
        const wrap = $('estExtraCastWrap');
        const sel = $('estSelectCastExtra');
        const btn = $('estBtnAddCastExtra');
        const chips = $('estExtraCastChips');
        if (!wrap || !sel || !chips) return;

        if (state.personajes.length <= 1) {
            wrap.classList.add('d-none');
            return;
        }
        wrap.classList.remove('d-none');

        const principalId = String(t.cast_id || '');
        const extrasRaw = Array.isArray(t.extra_cast_ids) ? t.extra_cast_ids.map(String) : [];
        const extrasLimpios = [];
        extrasRaw.forEach(id => {
            if (id && id !== principalId && !extrasLimpios.includes(id) && buscarPersonaje(id)) {
                extrasLimpios.push(id);
            }
        });
        t.extra_cast_ids = extrasLimpios;

        const usados = new Set([principalId, ...extrasLimpios]);
        const disponibles = state.personajes.filter(p => !usados.has(String(p.id)));

        sel.innerHTML = '';
        const optPh = document.createElement('option');
        optPh.value = '';
        optPh.textContent = _eLang('est_extra_cast_opt', '+ Añadir otro personaje...');
        sel.appendChild(optPh);

        disponibles.forEach(p => {
            const opt = document.createElement('option');
            opt.value = String(p.id);
            opt.textContent = p.nombre;
            sel.appendChild(opt);
        });
        sel.disabled = !disponibles.length;
        if (btn) btn.disabled = !disponibles.length;

        chips.innerHTML = '';
        extrasLimpios.forEach(id => {
            const p = buscarPersonaje(id);
            if (!p) return;
            const thumb = p.avatar_path
                ? 'cast/' + encodeURIComponent(p.avatar_path)
                : (p.ref_images && p.ref_images[0] ? 'cast/' + encodeURIComponent(p.ref_images[0]) : '');

            const chip = document.createElement('span');
            chip.className = 'badge bg-dark border border-info text-light d-inline-flex align-items-center gap-1 py-1 px-2';
            chip.style.fontSize = '0.74rem';

            if (thumb) {
                const img = document.createElement('img');
                img.src = thumb;
                img.alt = p.nombre;
                img.className = 'rounded-circle';
                img.style.width = '18px';
                img.style.height = '18px';
                img.style.objectFit = 'cover';
                chip.appendChild(img);
            }

            const nameEl = document.createElement('span');
            nameEl.textContent = p.nombre;
            chip.appendChild(nameEl);

            const swap = document.createElement('button');
            swap.type = 'button';
            swap.className = 'btn btn-link text-warning p-0 ms-1 lh-1 text-decoration-none';
            swap.style.fontSize = '0.74rem';
            swap.title = _eLang('est_extra_cast_swap_title', 'Convertir en hablante principal (intercambiar voz)');
            swap.innerHTML = '<i class="bi bi-arrow-left-right"></i>';
            swap.onclick = () => EstudioMVP.intercambiarHablante(p.id);
            chip.appendChild(swap);

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn-close btn-close-white ms-1';
            rm.style.fontSize = '0.52rem';
            rm.title = _eLang('est_extra_cast_remove', 'Quitar personaje de esta toma');
            rm.onclick = () => EstudioMVP.quitarCastExtra(p.id);
            chip.appendChild(rm);

            chips.appendChild(chip);
        });
    }

    function renderizarSelectorRefs(t) {
        const wrap = $('estRefsPickerWrap');
        const grid = $('estRefsPickerGrid');
        const badge = $('estRefsCountBadge');
        if (!wrap || !grid) return;

        const chars = obtenerPersonajesToma(t);
        const esMulti = chars.length > 1;
        const dispItems = listarRefsDisponiblesToma(t);
        const activas = (t && t.usar_refs !== false) ? obtenerRefsSeleccionadas(t) : [];

        $('estBtnRefsFirstEach')?.classList.toggle('d-none', !esMulti);

        if (badge) {
            if (dispItems.length > 0 && t && t.usar_refs !== false) {
                badge.textContent = `${activas.length}/${dispItems.length}`;
                badge.classList.remove('d-none');
            } else {
                badge.classList.add('d-none');
            }
        }

        if (!chars.length || !dispItems.length || !t || t.usar_refs === false) {
            wrap.classList.add('d-none');
            grid.innerHTML = '';
            return;
        }

        wrap.classList.remove('d-none');
        grid.innerHTML = '';

        dispItems.forEach((item) => {
            const orden = activas.indexOf(item.fname);
            const sel = orden !== -1;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `btn p-0 position-relative rounded overflow-hidden border ${sel ? 'border-info border-2' : 'border-secondary opacity-25'}`;
            btn.style.width = '48px';
            btn.style.height = '48px';
            btn.title = esMulti ? `${item.charName} · ${item.fname}` : item.fname;
            btn.onclick = () => EstudioMVP.toggleRefToma(item.fname);

            const img = document.createElement('img');
            img.src = 'cast/' + encodeURIComponent(item.fname);
            img.alt = item.fname;
            img.style.width = '100%';
            img.style.height = '100%';
            img.style.objectFit = 'cover';
            btn.appendChild(img);

            if (sel) {
                const tag = document.createElement('span');
                tag.className = 'badge bg-info text-dark position-absolute top-0 end-0 px-1 py-0';
                tag.style.fontSize = '0.6rem';
                tag.textContent = String(orden + 1);
                btn.appendChild(tag);
            }

            if (esMulti && item.charName) {
                const lbl = document.createElement('span');
                lbl.className = 'position-absolute bottom-0 start-0 end-0 bg-black bg-opacity-75 text-light text-truncate px-1';
                lbl.style.fontSize = '0.55rem';
                lbl.style.lineHeight = '1.2';
                lbl.textContent = item.charName;
                btn.appendChild(lbl);
            }

            grid.appendChild(btn);
        });
    }

    function claveLoraItem(item) {
        const nombre = String(item.name || item.lora_name || '').trim();
        const comp = String(item.component ?? 'all').trim().toLowerCase();
        return `${nombre}::${comp}`;
    }

    function listarLorasDisponibles(p) {
        if (!p || !Array.isArray(p.loras)) return [];
        return p.loras.map(item => {
            const nombre = String(item.name || item.lora_name || '').trim();
            if (!nombre) return null;
            const esRefMod = (
                item.type === 'refmod' || item.tipo === 'refmod' || item.kind === 'refmod' ||
                item.is_refmod === true || /refmod/i.test(nombre)
            );
            const defWeight = parseFloat(item.weight ?? item.strength ?? (esRefMod ? 1.0 : 0.8));
            return {
                key: claveLoraItem(item),
                nombre,
                esRefMod,
                defaultWeight: Number.isFinite(defWeight) ? defWeight : 0.8,
                copies: String(item.copies ?? 1),
                component: String(item.component ?? 'all')
            };
        }).filter(Boolean);
    }

    function listarLorasDisponiblesToma(t) {
        const chars = obtenerPersonajesToma(t);
        const vistos = new Set();
        const out = [];
        chars.forEach(p => {
            listarLorasDisponibles(p).forEach(it => {
                if (vistos.has(it.key)) return;
                vistos.add(it.key);
                out.push(Object.assign({}, it, { charId: String(p.id), charName: p.nombre || '' }));
            });
        });
        return out;
    }

    function obtenerEstadoLorasToma(t) {
        const disp = listarLorasDisponiblesToma(t);
        if (!disp.length) return [];
        const mapa = (t && t.selected_loras && typeof t.selected_loras === 'object' && !Array.isArray(t.selected_loras))
            ? t.selected_loras
            : null;
        return disp.map(it => {
            const cfg = mapa && Object.prototype.hasOwnProperty.call(mapa, it.key) ? mapa[it.key] : null;
            const enabled = cfg ? (cfg.enabled !== false) : true;
            const wParsed = (cfg && cfg.weight !== undefined && cfg.weight !== '') ? parseFloat(cfg.weight) : it.defaultWeight;
            const weight = Number.isFinite(wParsed) ? wParsed : it.defaultWeight;
            return Object.assign({}, it, { enabled, weight });
        });
    }

    function asegurarMapaLoras(t) {
        if (!t.selected_loras || typeof t.selected_loras !== 'object' || Array.isArray(t.selected_loras)) {
            t.selected_loras = {};
        }
        listarLorasDisponiblesToma(t).forEach(it => {
            if (!Object.prototype.hasOwnProperty.call(t.selected_loras, it.key)) {
                t.selected_loras[it.key] = { enabled: true, weight: it.defaultWeight };
            }
        });
        return t.selected_loras;
    }

    function renderizarSelectorLoras(t) {
        const wrap = $('estLorasPickerWrap');
        const list = $('estLorasPickerList');
        const badge = $('estLorasCountBadge');
        if (!wrap || !list) return;

        const chars = obtenerPersonajesToma(t);
        const esMulti = chars.length > 1;
        const items = obtenerEstadoLorasToma(t);
        const activos = (t && t.usar_loras !== false) ? items.filter(it => it.enabled) : [];

        if (badge) {
            if (items.length > 0 && t && t.usar_loras !== false) {
                badge.textContent = `${activos.length}/${items.length}`;
                badge.classList.remove('d-none');
            } else {
                badge.classList.add('d-none');
            }
        }

        if (!chars.length || !items.length || !t || t.usar_loras === false) {
            wrap.classList.add('d-none');
            list.innerHTML = '';
            return;
        }

        wrap.classList.remove('d-none');
        list.innerHTML = '';

        items.forEach((it, idx) => {
            const row = document.createElement('div');
            row.className = `d-flex align-items-center gap-2 px-2 py-1 rounded border ${it.enabled ? 'border-secondary bg-black bg-opacity-50' : 'border-secondary opacity-50'}`;

            const chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.className = 'form-check-input mt-0 flex-shrink-0';
            chk.id = 'estLoraChk_' + idx;
            chk.checked = it.enabled;
            chk.onchange = () => EstudioMVP.toggleLoraToma(it.key);

            const tipoBadge = document.createElement('span');
            tipoBadge.className = `badge flex-shrink-0 ${it.esRefMod ? 'bg-info text-dark' : 'bg-warning text-dark'}`;
            tipoBadge.style.fontSize = '0.62rem';
            const compTxt = (it.esRefMod && it.component && it.component.toLowerCase() !== 'all') ? `:${it.component}` : '';
            tipoBadge.textContent = (it.esRefMod ? 'RefMod' : 'LoRA') + compTxt;

            row.appendChild(chk);
            row.appendChild(tipoBadge);

            if (esMulti && it.charName) {
                const cTag = document.createElement('span');
                cTag.className = 'badge bg-secondary flex-shrink-0';
                cTag.style.fontSize = '0.6rem';
                cTag.textContent = it.charName;
                row.appendChild(cTag);
            }

            const lbl = document.createElement('label');
            lbl.htmlFor = chk.id;
            lbl.className = 'small text-light text-truncate flex-grow-1 mb-0';
            lbl.style.cursor = 'pointer';
            lbl.style.fontSize = '0.75rem';
            lbl.title = it.nombre;
            lbl.textContent = it.nombre;

            const inpW = document.createElement('input');
            inpW.type = 'number';
            inpW.step = '0.05';
            inpW.className = 'form-control form-control-sm bg-dark text-light border-secondary py-0 px-1 text-end flex-shrink-0';
            inpW.style.width = '64px';
            inpW.style.fontSize = '0.74rem';
            inpW.value = String(it.weight);
            inpW.disabled = !it.enabled;
            inpW.title = _eLang('est_loras_weight_title', 'Peso / fuerza en esta toma');
            inpW.oninput = () => EstudioMVP.setPesoLoraToma(it.key, inpW.value);

            row.appendChild(lbl);
            row.appendChild(inpW);
            list.appendChild(row);
        });
    }

    function actualizarBotonPlayBgm(reproduciendo) {
        const btn = $('estPpBtnPlayBgm');
        if (!btn) return;
        btn.classList.toggle('btn-warning', reproduciendo);
        btn.classList.toggle('text-dark', reproduciendo);
        btn.classList.toggle('btn-outline-warning', !reproduciendo);
        btn.title = reproduciendo
            ? _eLang('est_pp_btn_stop_bgm_title', 'Detener preescucha')
            : _eLang('est_pp_btn_play_bgm_title', 'Preescuchar música seleccionada');
        btn.innerHTML = reproduciendo ? '<i class="bi bi-stop-fill"></i>' : '<i class="bi bi-play-fill"></i>';
    }

    function detenerPreviewBgm() {
        const aud = $('estPpBgmPreviewAudio');
        if (aud) {
            aud.pause();
            aud.currentTime = 0;
        }
        if (state.bgmPreviewUrl) {
            URL.revokeObjectURL(state.bgmPreviewUrl);
            state.bgmPreviewUrl = null;
        }
        actualizarBotonPlayBgm(false);
    }

    function actualizarBotonPreviewSeq(activo) {
        const btn = $('estBtnPreviewSeq');
        if (!btn) return;
        btn.classList.toggle('btn-danger', activo);
        btn.classList.toggle('btn-outline-light', !activo);
        btn.innerHTML = activo
            ? `<i class="bi bi-stop-fill"></i> ${_esc(_eLang('est_btn_stop_seq', 'Detener'))}`
            : `<i class="bi bi-play-btn"></i> ${_esc(_eLang('est_btn_preview_seq', 'Previa'))}`;
    }

    function limpiarEventosSeqVideo() {
        const vp = $('estVideoPlayer');
        if (!vp) return;
        vp.onloadedmetadata = null;
        vp.ontimeupdate = null;
        vp.onended = null;
        vp.onerror = null;
    }

    function detenerPreviewSecuencia(silencioso = true) {
        const estabaActiva = state.seqPlaying;
        state.seqPlaying = false;
        state.seqQueue = [];
        state.seqPos = 0;
        limpiarEventosSeqVideo();
        actualizarBotonPreviewSeq(false);
        if (estabaActiva) {
            const vp = $('estVideoPlayer');
            if (vp && typeof vp.pause === 'function') vp.pause();
            if (!silencioso) {
                setStatus(
                    `<i class="bi bi-stop-circle text-info"></i> ${_esc(_eLang('est_seq_status_stopped', 'Previsualización de secuencia detenida.'))}`,
                    'secondary',
                    false
                );
            }
        }
    }

    function reproducirPasoSecuencia() {
        if (!state.seqPlaying) return;
        if (state.seqPos >= state.seqQueue.length) {
            const total = state.seqQueue.length;
            detenerPreviewSecuencia(true);
            const msgDone = _eLang('est_seq_status_done', 'Previsualización de secuencia completada ({total} tomas).')
                .replace('{total}', String(total));
            setStatus(`<i class="bi bi-check-circle-fill text-success"></i> ${_esc(msgDone)}`, 'success', false);
            return;
        }

        const item = state.seqQueue[state.seqPos];
        const toma = state.tomas[item.idx];
        if (!toma || !toma.video_file) {
            state.seqPos++;
            reproducirPasoSecuencia();
            return;
        }

        state.tomaIdx = item.idx;
        cargarTomaEnFormulario();

        const vp = $('estVideoPlayer');
        if (!vp) {
            detenerPreviewSecuencia(true);
            return;
        }

        limpiarEventosSeqVideo();

        const trimStart = Math.max(0, parseFloat(toma.trim_start) || 0);
        const trimEnd = Math.max(0, parseFloat(toma.trim_end) || 0);
        const pasoActual = state.seqPos;
        let iniciado = false;

        const avanzar = () => {
            if (!state.seqPlaying || state.seqPos !== pasoActual) return;
            limpiarEventosSeqVideo();
            state.seqPos++;
            reproducirPasoSecuencia();
        };

        const msgPlay = _eLang('est_seq_status_playing', 'Previsualizando secuencia: Toma #{shot} ({cur}/{total})...')
            .replace('{shot}', String(item.idx + 1))
            .replace('{cur}', String(pasoActual + 1))
            .replace('{total}', String(state.seqQueue.length));
        setStatus(`<i class="bi bi-play-circle-fill text-info"></i> ${_esc(msgPlay)}`, 'info', false);

        const iniciarEnTrim = () => {
            if (iniciado || !state.seqPlaying || state.seqPos !== pasoActual) return;
            iniciado = true;
            const dur = isFinite(vp.duration) ? vp.duration : 0;
            const target = (trimStart > 0 && (dur === 0 || trimStart < dur - 0.1)) ? trimStart : 0;
            try { vp.currentTime = target; } catch (_) {}
            vp.play().catch(() => {});
        };

        vp.onloadedmetadata = iniciarEnTrim;
        vp.ontimeupdate = () => {
            if (!state.seqPlaying || state.seqPos !== pasoActual) return;
            if (trimEnd > 0 && isFinite(vp.duration) && vp.duration > 0) {
                const limite = Math.max(trimStart + 0.1, vp.duration - trimEnd);
                if (vp.currentTime >= limite) {
                    vp.pause();
                    avanzar();
                }
            }
        };
        vp.onended = avanzar;
        vp.onerror = avanzar;

        if (vp.readyState >= 1) {
            iniciarEnTrim();
        }
    }

    function obtenerDimensionesYFps() {
        const w = parseInt($('estWidth')?.value || '', 10) || 768;
        const h = parseInt($('estHeight')?.value || '', 10) || 512;
        const fps = parseInt($('estFps')?.value || '', 10) || 24;
        return { width: w, height: h, fps };
    }

    function resolverSelectorImagen(mod) {
        const catRaw = String(mod?.categoria || '').trim();
        const catLow = catRaw.toLowerCase();
        if (catLow === 'flux') return '[NATURAL_IMAGE]';

        const catNorm = catLow.replace(/[^a-z0-9]/g, '');
        const mainSel = document.getElementById('selector');
        if (mainSel && mainSel.options && catNorm) {
            for (const opt of mainSel.options) {
                const v = String(opt.value || '').trim();
                const vNorm = v.toLowerCase().replace(/[^a-z0-9]/g, '');
                if (vNorm && vNorm === catNorm) return v;
            }
        }
        if (catRaw) return '[' + catRaw.toUpperCase() + ']';
        return '[SDXL]';
    }

    function mostrarAlerta(icon, titulo, mensaje) {
        const str = String(mensaje ?? '');
        const esHtml = /<[a-z][\s\S]*>/i.test(str);
        const modal = (typeof SwalDark !== 'undefined') ? SwalDark : (typeof Swal !== 'undefined' ? Swal : null);
        if (modal) {
            const opts = { icon, title: titulo };
            if (esHtml) opts.html = str;
            else opts.text = str;
            modal.fire(opts);
        } else {
            setStatus(esHtml ? str : _esc(str), icon === 'error' ? 'danger' : 'warning', false);
        }
    }

    async function confirmarAccion(titulo, texto, btnConfirm = null, btnColor = '#dc3545') {
        const modal = (typeof SwalDark !== 'undefined') ? SwalDark : (typeof Swal !== 'undefined' ? Swal : null);
        if (modal) {
            const r = await modal.fire({
                icon: 'warning',
                title: titulo,
                text: texto,
                showCancelButton: true,
                confirmButtonText: btnConfirm || _eLang('est_btn_confirm_yes', 'Sí, eliminar'),
                cancelButtonText: _eLang('est_btn_confirm_cancel', 'Cancelar'),
                confirmButtonColor: btnColor
            });
            return !!r.isConfirmed;
        }
        return window.confirm(titulo + '\n' + texto);
    }

    function resolverVozCast(voiceVal) {
        const raw = String(voiceVal ?? '').trim();
        if (!raw) return { refFile: '', refText: '', label: '' };
        const rawBase = raw.split(/[\\/]/).pop().toLowerCase();

        const hit = state.voces.find(v => {
            const pathBase = String(v.ref_audio_path || '').split(/[\\/]/).pop().toLowerCase();
            return String(v.id) === raw
                || String(v.ref_audio_path || '').toLowerCase() === raw.toLowerCase()
                || (pathBase && pathBase === rawBase)
                || String(v.nombre_voz || '').toLowerCase() === raw.toLowerCase();
        });

        if (hit) {
            const fileBase = String(hit.ref_audio_path || '').split(/[\\/]/).pop();
            return {
                refFile: fileBase || raw,
                refText: hit.ref_text || '',
                label: hit.nombre_voz || fileBase || raw
            };
        }
        return { refFile: raw.split(/[\\/]/).pop(), refText: '', label: raw };
    }

    function setStatus(texto, tipo = 'secondary', conReloj = false) {
        const box = $('estStatusBox');
        const txt = $('estStatusText');
        const tmr = $('estTimer');
        if (!box || !txt) return;

        box.className = `alert alert-${tipo} py-2 px-3 mb-0 small d-flex align-items-center justify-content-between gap-2`;
        txt.innerHTML = texto;

        if (conReloj === 'keep') return;

        clearInterval(state.clockTimer);
        if (conReloj && tmr) {
            state.clockStart = Date.now();
            tmr.textContent = '00:00';
            tmr.classList.remove('d-none');
            state.clockTimer = setInterval(() => {
                const seg = Math.floor((Date.now() - state.clockStart) / 1000);
                const m = String(Math.floor(seg / 60)).padStart(2, '0');
                const s = String(seg % 60).padStart(2, '0');
                tmr.textContent = `${m}:${s}`;
            }, 1000);
        } else if (tmr) {
            tmr.classList.add('d-none');
        }
    }

    function mostrarBotonCancelar(mostrar) {
        const btn = $('estBtnCancelarRender');
        if (!btn) return;
        btn.disabled = false;
        btn.classList.toggle('d-none', !mostrar);
    }

    function setBusy(flag) {
        state.ocupado = flag;
        [
            'estBtnGenerarVoz', 'estBtnLanzarVideo', 'estBtnMontar',
            'estBtnGenerarGuion', 'estBtnGuardarEscena', 'estBtnDuplicarEscena',
            'estBtnGenFrame0', 'estBtnAnimatic', 'estBtnTraducirAccion',
            'estBtnPreviewSeq', 'estBtnImportJson'
        ].forEach(id => {
            const el = $(id);
            if (el) el.disabled = flag;
        });
        const bCola = $('estBtnRodarCola');
        if (bCola && !state.colaActiva) {
            bCola.disabled = flag;
        }
    }

    function actualizarBotonGuardar() {
        const btn = $('estBtnGuardarEscena');
        if (!btn) return;
        btn.classList.toggle('btn-success', state.dirty);
        btn.classList.toggle('btn-outline-success', !state.dirty);
    }

    function actualizarBotonesEscena() {
        $('estBtnBorrarEscena')?.classList.toggle('d-none', state.escenaId <= 0);
        $('estBtnVerMaster')?.classList.toggle('d-none', !state.videoFinal);
        const sel = $('estSelectEscena');
        if (sel) sel.value = String(state.escenaId || 0);
        actualizarBotonGuardar();
    }

    async function postForm(campos) {
        const fd = new FormData();
        Object.entries(campos).forEach(([k, v]) => {
            if (Array.isArray(v)) {
                v.forEach(item => fd.append(k, item));
            } else if (v !== undefined && v !== null) {
                fd.append(k, v);
            }
        });
        const res = await fetch('procesar.php', { method: 'POST', body: fd });
        const raw = await res.text();
        try {
            return JSON.parse(raw);
        } catch (_) {
            throw new Error(raw.trim().slice(0, 400) || ('HTTP ' + res.status));
        }
    }

    async function urlToDataUrl(url) {
        const res = await fetch(url);
        if (!res.ok) throw new Error(_eLang('est_err_read_file', 'No se pudo leer ') + url);
        const blob = await res.blob();
        return await new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onloadend = () => resolve(String(reader.result || ''));
            reader.onerror = reject;
            reader.readAsDataURL(blob);
        });
    }

    async function urlToRawBase64(url) {
        const full = await urlToDataUrl(url);
        const idx = full.indexOf('base64,');
        return idx !== -1 ? full.slice(idx + 7) : full;
    }

    function esperarTicket(promptId, historialId, etiqueta) {
        clearInterval(state.pollTimer);
        state.activePromptId = String(promptId || '');

        return new Promise((resolve, reject) => {
            state.pollReject = reject;

            if (state.cancelSolicitado) {
                state.pollReject = null;
                reject(crearErrorCancelado());
                return;
            }

            const revisar = async () => {
                if (state.cancelSolicitado) {
                    clearInterval(state.pollTimer);
                    state.pollReject = null;
                    reject(crearErrorCancelado());
                    return;
                }
                try {
                    const data = await postForm({
                        action: 'check_ticket',
                        prompt_id: promptId,
                        historial_id: historialId
                    });

                    if (state.cancelSolicitado) {
                        clearInterval(state.pollTimer);
                        state.pollReject = null;
                        reject(crearErrorCancelado());
                        return;
                    }
                    if (data.error) {
                        clearInterval(state.pollTimer);
                        state.pollReject = null;
                        reject(new Error(data.error));
                        return;
                    }
                    if (data.status === 'completed' && Array.isArray(data.filenames) && data.filenames.length > 0) {
                        clearInterval(state.pollTimer);
                        state.pollReject = null;
                        resolve(data.filenames[0]);
                        return;
                    }
                    setStatus(
                        `<span class="spinner-border spinner-border-sm me-2"></span>${_esc(etiqueta)} ${_esc(_eLang('est_status_queued', '(en cola / renderizando)...'))}`,
                        'warning',
                        'keep'
                    );
                } catch (err) {
                    clearInterval(state.pollTimer);
                    state.pollReject = null;
                    reject(err);
                }
            };

            state.pollTimer = setInterval(revisar, 2500);
            revisar();
        });
    }

    function modeloSeleccionado() {
        const val = $('estSelectModelo')?.value || '';
        return state.modelos.find(m => m.nombre_archivo === val) || null;
    }

    function modeloImagenSeleccionado() {
        const val = $('estSelectModeloImg')?.value || '';
        return state.modelos.find(m => m.nombre_archivo === val) || null;
    }

    function actualizarPlaceholdersModelo() {
        const mod = modeloSeleccionado();
        const defTxt = _eLang('est_ph_model_default', 'Defecto BD');
        const fmtDb = (v) => (v !== null && v !== undefined && String(v).trim() !== '')
            ? _eLang('est_ph_db_default', 'BD: {val}').replace('{val}', String(v))
            : defTxt;

        if ($('estSteps')) $('estSteps').placeholder = mod ? fmtDb(mod.default_steps) : defTxt;
        if ($('estCfg')) $('estCfg').placeholder = mod ? fmtDb(mod.default_cfg) : defTxt;
        if ($('estSampler')) $('estSampler').placeholder = mod ? fmtDb(mod.default_sampler) : defTxt;
        if ($('estScheduler')) $('estScheduler').placeholder = mod ? fmtDb(mod.default_scheduler) : defTxt;
        if ($('estNegPrompt')) {
            $('estNegPrompt').placeholder = (mod && mod.default_negative)
                ? fmtDb(mod.default_negative.slice(0, 80))
                : _eLang('est_ph_neg_prompt', 'Opcional: deja vacío para usar el de BD del modelo...');
        }
    }

    function calcularFramesAuto(dialogo, durSel, fps) {
        const f = Math.max(1, parseInt(fps, 10) || 24);
        const sel = durSel || 'auto';
        if (sel !== 'auto') {
            const base = parseInt(sel, 10) || 90;
            return (f === 24) ? base : Math.max(5, Math.round((base / 24) * f));
        }
        const seg = Math.max(2.3, (dialogo.trim().length / 13.5) + 0.9);
        if (f === 24) {
            const k = Math.max(1, Math.ceil(((seg * 24) - 5) / 17));
            return (k * 17) + 5;
        }
        return Math.max(5, Math.round(seg * f));
    }

    function sincronizarRatioDesdeDimensiones() {
        const sel = $('estSelectRatio');
        if (!sel) return;
        const clave = `${$('estWidth')?.value || ''}x${$('estHeight')?.value || ''}`;
        const hit = Array.from(sel.options).some(o => o.value === clave);
        sel.value = hit ? clave : 'custom';
    }

    function etiquetaCategoria(catRaw) {
        const clean = String(catRaw || '').trim();
        if (!clean) return _eLang('est_cat_other', 'Otros');
        const low = clean.toLowerCase();
        if (low === 'flux') return _eLang('est_cat_dit', 'DiT');
        if (low === 'video') return _eLang('est_cat_video', 'Vídeo');
        return clean;
    }

    function rellenarSelectAgrupado(selectEl, lista, emptyKey, emptyFallback) {
        if (!selectEl) return;
        const previo = selectEl.value;
        selectEl.innerHTML = '';

        if (!lista.length) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = _eLang(emptyKey, emptyFallback);
            selectEl.appendChild(opt);
            return;
        }

        const grupos = new Map();
        lista.forEach(m => {
            const cat = etiquetaCategoria(m.categoria);
            if (!grupos.has(cat)) grupos.set(cat, []);
            grupos.get(cat).push(m);
        });

        grupos.forEach((items, cat) => {
            const og = document.createElement('optgroup');
            og.label = cat;
            items.forEach(m => {
                const opt = document.createElement('option');
                opt.value = m.nombre_archivo;
                opt.textContent = m.etiqueta;
                og.appendChild(opt);
            });
            selectEl.appendChild(og);
        });

        if (previo && Array.from(selectEl.options).some(o => o.value === previo)) {
            selectEl.value = previo;
        }
    }

    function poblarSelectModelos() {
        const mostrarTodos = !!$('estShowAllModels')?.checked;
        const soloVideo = state.modelos.filter(m => m.es_video);
        const soloImagen = state.modelos.filter(m => !m.es_video);

        const listaVideo = (mostrarTodos || !soloVideo.length) ? state.modelos : soloVideo;
        const listaImagen = (mostrarTodos || !soloImagen.length) ? state.modelos : soloImagen;

        rellenarSelectAgrupado($('estSelectModelo'), listaVideo, 'est_opt_no_models_free', '— Sin modelos activos en BD —');
        rellenarSelectAgrupado($('estSelectModeloImg'), listaImagen, 'est_opt_no_img_models', '— Sin modelos de imagen activos en BD —');
    }

    function poblarSelectAudios() {
        const sel = $('estPpBgmSelect');
        if (!sel) return;
        const previo = sel.value;
        sel.innerHTML = '';

        const optNone = document.createElement('option');
        optNone.value = '';
        optNone.textContent = _eLang('est_pp_opt_no_bgm', '— Sin música de fondo —');
        sel.appendChild(optNone);

        state.audios.forEach(a => {
            const fn = typeof a === 'string' ? a : (a.filename || a.name || a.file || '');
            if (!fn) return;
            const lbl = typeof a === 'string' ? fn : (a.label || a.nombre || fn);
            const opt = document.createElement('option');
            opt.value = fn;
            opt.textContent = lbl;
            sel.appendChild(opt);
        });

        if (previo && Array.from(sel.options).some(o => o.value === previo)) {
            sel.value = previo;
        }
    }

    function actualizarEtiquetaVolBgm() {
        const rng = $('estPpBgmVol');
        const lbl = $('estPpBgmVolVal');
        if (!rng || !lbl) return;
        const pct = Math.round((parseFloat(rng.value) || 0) * 100);
        lbl.textContent = `${pct}%`;
    }

    function recogerConfigEscena() {
        const { width, height, fps } = obtenerDimensionesYFps();
        return {
            modelo: $('estSelectModelo')?.value || '',
            modelo_img: $('estSelectModeloImg')?.value || '',
            show_all_models: !!$('estShowAllModels')?.checked,
            animatic_motion: $('estAnimaticMotion')?.value || 'zoom_in',
            animatic_dur: ($('estAnimaticDur')?.value || '').trim(),
            ratio: $('estSelectRatio')?.value || '768x512',
            width,
            height,
            fps,
            steps: ($('estSteps')?.value || '').trim(),
            cfg: ($('estCfg')?.value || '').trim(),
            sampler: ($('estSampler')?.value || '').trim(),
            scheduler: ($('estScheduler')?.value || '').trim(),
            negative_prompt: ($('estNegPrompt')?.value || '').trim(),
            auto_lipsync_cue: !!$('estCheckLipSyncCue')?.checked,
            auto_f0_queue: !!$('estCheckAutoF0Queue')?.checked,
            modo: document.querySelector('input[name="estModo"]:checked')?.value || 'nativo',
            tts_engine: $('estTtsEngine')?.value || 'minimax',
            idioma: $('estIdioma')?.value || 'Spanish',
            wav2lip: !!$('estCheckWav2Lip')?.checked,
            // Postproducción
            pp_trans: $('estPpTrans')?.value || 'none',
            pp_trans_dur: ($('estPpTransDur')?.value || '0.4').trim(),
            pp_bgm_file: $('estPpBgmSelect')?.value || '',
            pp_bgm_vol: ($('estPpBgmVol')?.value || '0.22').trim(),
            pp_ducking: !!$('estPpDucking')?.checked,
            pp_subs_mode: $('estPpSubsMode')?.value || 'none',
            pp_subs_size: ($('estPpSubsSize')?.value || '20').trim(),
            srt_final: state.srtFinal || ''
        };
    }

    function aplicarConfigEscena(cfg) {
        if (!cfg || typeof cfg !== 'object') return;
        detenerPreviewSecuencia(true);
        detenerPreviewBgm();
        if ($('estShowAllModels')) $('estShowAllModels').checked = !!cfg.show_all_models;
        poblarSelectModelos();

        if (cfg.modelo && $('estSelectModelo')) {
            const existe = Array.from($('estSelectModelo').options).some(o => o.value === cfg.modelo);
            if (!existe && $('estShowAllModels')) {
                $('estShowAllModels').checked = true;
                poblarSelectModelos();
            }
            if (Array.from($('estSelectModelo').options).some(o => o.value === cfg.modelo)) {
                $('estSelectModelo').value = cfg.modelo;
            }
        }
        if (cfg.modelo_img && $('estSelectModeloImg')) {
            if (Array.from($('estSelectModeloImg').options).some(o => o.value === cfg.modelo_img)) {
                $('estSelectModeloImg').value = cfg.modelo_img;
            }
        }
        if (cfg.animatic_motion && $('estAnimaticMotion')) $('estAnimaticMotion').value = cfg.animatic_motion;
        if ($('estAnimaticDur')) $('estAnimaticDur').value = cfg.animatic_dur ?? '';

        if (cfg.width && $('estWidth')) $('estWidth').value = String(cfg.width);
        else if (cfg.ratio && cfg.ratio.includes('x') && $('estWidth')) $('estWidth').value = cfg.ratio.split('x')[0];

        if (cfg.height && $('estHeight')) $('estHeight').value = String(cfg.height);
        else if (cfg.ratio && cfg.ratio.includes('x') && $('estHeight')) $('estHeight').value = cfg.ratio.split('x')[1];

        if ($('estFps')) $('estFps').value = String(cfg.fps || 24);
        if ($('estSteps')) $('estSteps').value = cfg.steps ?? '';
        if ($('estCfg')) $('estCfg').value = cfg.cfg ?? '';
        if ($('estSampler')) $('estSampler').value = cfg.sampler ?? '';
        if ($('estScheduler')) $('estScheduler').value = cfg.scheduler ?? '';
        if ($('estNegPrompt')) $('estNegPrompt').value = cfg.negative_prompt ?? '';
        if ($('estCheckLipSyncCue')) $('estCheckLipSyncCue').checked = !!cfg.auto_lipsync_cue;
        if ($('estCheckAutoF0Queue')) $('estCheckAutoF0Queue').checked = !!cfg.auto_f0_queue;

        sincronizarRatioDesdeDimensiones();

        if (cfg.tts_engine && $('estTtsEngine')) $('estTtsEngine').value = cfg.tts_engine;
        if (cfg.idioma && $('estIdioma')) $('estIdioma').value = cfg.idioma;
        if (typeof cfg.wav2lip === 'boolean' && $('estCheckWav2Lip')) $('estCheckWav2Lip').checked = cfg.wav2lip;
        if (cfg.modo === 'voz_primero' && $('estModoVozPrimero')) $('estModoVozPrimero').checked = true;
        else if ($('estModoNativo')) $('estModoNativo').checked = true;

        // Postproducción
        if ($('estPpTrans')) $('estPpTrans').value = cfg.pp_trans || 'none';
        if ($('estPpTransDur')) $('estPpTransDur').value = cfg.pp_trans_dur || '0.4';
        if ($('estPpBgmSelect')) {
            const bgmVal = cfg.pp_bgm_file || '';
            $('estPpBgmSelect').value = Array.from($('estPpBgmSelect').options).some(o => o.value === bgmVal) ? bgmVal : '';
        }
        state.bgmUploadFile = null;
        if ($('estPpBgmUpload')) $('estPpBgmUpload').value = '';
        $('estPpBgmLocalInfo')?.classList.add('d-none');
        $('estPpBtnClearBgm')?.classList.add('d-none');

        if ($('estPpBgmVol')) $('estPpBgmVol').value = cfg.pp_bgm_vol ?? '0.22';
        actualizarEtiquetaVolBgm();
        if ($('estPpDucking')) $('estPpDucking').checked = (cfg.pp_ducking !== false);
        if ($('estPpSubsMode')) $('estPpSubsMode').value = cfg.pp_subs_mode || 'none';
        if ($('estPpSubsSize')) $('estPpSubsSize').value = cfg.pp_subs_size || '20';
        state.srtFinal = cfg.srt_final || '';

        EstudioMVP.onSelectModelo(true);
    }

    function poblarSelectEscenas() {
        const sel = $('estSelectEscena');
        if (!sel) return;
        sel.innerHTML = '';
        const optNew = document.createElement('option');
        optNew.value = '0';
        optNew.textContent = _eLang('est_scene_new_opt', '— Nueva escena sin guardar —');
        sel.appendChild(optNew);

        state.escenas.forEach(esc => {
            const opt = document.createElement('option');
            opt.value = String(esc.id);
            const nTomas = Array.isArray(esc.tomas) ? esc.tomas.length : 0;
            opt.textContent = `${esc.titulo} (${nTomas})`;
            sel.appendChild(opt);
        });
        sel.value = String(state.escenaId || 0);
    }

    function poblarCastGuionista() {
        const box = $('estGuionCastChecks');
        if (!box) return;
        box.innerHTML = '';
        state.personajes.forEach((p, idx) => {
            const idChk = 'estGuionCast_' + p.id;
            const checked = idx < 2 ? 'checked' : '';
            box.insertAdjacentHTML('beforeend', `
                <div class="form-check form-check-inline mb-0 small">
                    <input class="form-check-input est-guion-cast-chk" type="checkbox" id="${idChk}" value="${_esc(p.id)}" ${checked}>
                    <label class="form-check-label text-light" for="${idChk}">${_esc(p.nombre)}</label>
                </div>
            `);
        });
    }

    function renderizarBadgesPersonaje(p) {
        const av = $('estAvatarPreview');
        const badges = $('estCastBadges');
        if (!p) {
            av?.classList.add('d-none');
            if (badges) badges.innerHTML = '';
            return;
        }

        const imgSrc = p.avatar_path
            ? 'cast/' + encodeURIComponent(p.avatar_path)
            : (p.ref_images && p.ref_images[0] ? 'cast/' + encodeURIComponent(p.ref_images[0]) : '');

        if (imgSrc && av) {
            av.src = imgSrc;
            av.classList.remove('d-none');
        } else if (av) {
            av.classList.add('d-none');
        }

        const lista = [];
        const vozInfo = resolverVozCast(p.voice_file);
        const numRefs = (p.ref_images || []).length;
        const numLoras = (p.loras || []).length;

        lista.push(vozInfo.refFile
            ? `<span class="badge bg-info text-dark"><i class="bi bi-mic-fill"></i> ${_esc(vozInfo.label)}</span>`
            : `<span class="badge bg-secondary"><i class="bi bi-mic-mute"></i> ${_esc(_eLang('est_badge_no_voice', 'Sin voz en Cast'))}</span>`);
        if (numRefs > 0) lista.push(`<span class="badge bg-primary">${numRefs} ${_esc(_eLang('est_badge_refs', 'ref(s)'))}</span>`);
        if (numLoras > 0) lista.push(`<span class="badge bg-warning text-dark">${numLoras} ${_esc(_eLang('est_badge_loras', 'LoRA/RefMod'))}</span>`);
        if (p.trigger_prompt) lista.push(`<span class="badge bg-dark border border-secondary text-light">${_esc(_eLang('est_badge_trigger', 'Trigger activo'))}</span>`);

        if (badges) badges.innerHTML = lista.join(' ');
    }

    function renderizarVisorParaToma(toma, autoplay = false, forzarPreviewImg = false) {
        state.viendoMaster = false;
        $('estMasterBadge')?.classList.add('d-none');
        $('estBtnDescargarSrt')?.classList.add('d-none');
        $('estBtnContFrame')?.classList.remove('d-none');
        $('estBtnRetake')?.classList.remove('d-none');

        const vp = $('estVideoPlayer');
        const prevImg = $('estPreviewImg');
        const placeholder = $('estPlaceholder');
        const resActions = $('estResultActions');
        const versionsBar = $('estVersionsBar');
        const versionsBtns = $('estVersionsBtns');

        const audBox = $('estAudioBox');
        const audPlayer = $('estAudioPlayer');
        const audMeta = $('estAudioMeta');
        if (toma.audio_file) {
            const urlAud = 'galeria/' + toma.audio_file;
            if (audPlayer && audPlayer.dataset.file !== toma.audio_file) {
                audPlayer.src = urlAud + '?t=' + Date.now();
                audPlayer.dataset.file = toma.audio_file;
                audPlayer.load();
            }
            if (audMeta && toma.audio_meta) {
                const { fps } = obtenerDimensionesYFps();
                const fr = toma.audio_meta.frames_suggested || toma.audio_meta.frames_minimax || Math.ceil(toma.audio_meta.duration * fps);
                const lblFps = _eLang('est_lbl_frames_fps_dyn', 'frames @ {fps}fps').replace('{fps}', String(toma.audio_meta.fps || fps));
                audMeta.textContent = `${toma.audio_meta.duration}s · ${fr} ${lblFps}`;
            }
            audBox?.classList.remove('d-none');
        } else {
            if (audPlayer) {
                audPlayer.pause();
                audPlayer.dataset.file = '';
            }
            audBox?.classList.add('d-none');
        }

        const hist = Array.isArray(toma.video_history) ? toma.video_history : [];
        if (hist.length > 1 && versionsBar && versionsBtns) {
            versionsBtns.innerHTML = '';
            hist.forEach((fn, i) => {
                const activa = fn === toma.video_file && !forzarPreviewImg;
                const lbl = _eLang('est_lbl_version_n', 'v{num}').replace('{num}', String(i + 1));
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `btn btn-sm py-0 px-2 ${activa ? 'btn-warning text-dark fw-bold' : 'btn-outline-secondary'}`;
                btn.textContent = lbl;
                btn.onclick = () => EstudioMVP.seleccionarVersionToma(fn);
                versionsBtns.appendChild(btn);
            });
            versionsBar.classList.remove('d-none');
        } else {
            versionsBar?.classList.add('d-none');
        }

        if (toma.video_file && !forzarPreviewImg) {
            const videoUrl = 'galeria/' + toma.video_file;
            placeholder?.classList.add('d-none');
            prevImg?.classList.add('d-none');
            if (vp) {
                if (vp.dataset.file !== toma.video_file || autoplay) {
                    vp.src = videoUrl + '?t=' + Date.now();
                    vp.dataset.file = toma.video_file;
                    vp.load();
                }
                vp.classList.remove('d-none');
                if (autoplay && $('modalEstudio')?.classList.contains('show')) {
                    vp.play().catch(() => {});
                }
            }
            if ($('estBtnDescargar')) {
                $('estBtnDescargar').href = videoUrl;
                $('estBtnDescargar').setAttribute('download', toma.video_file);
            }
            resActions?.classList.remove('d-none');
        } else {
            if (vp) {
                vp.pause();
                vp.classList.add('d-none');
                vp.dataset.file = '';
            }
            resActions?.classList.add('d-none');

            const p = buscarPersonaje(toma.cast_id);
            const imgSrc = toma.frame0_dataUrl
                || (toma.frame0_file ? 'estudio_frames/' + encodeURIComponent(toma.frame0_file) + '?t=' + Date.now() : '')
                || (p && p.avatar_path ? 'cast/' + encodeURIComponent(p.avatar_path) : '')
                || (p && p.ref_images && p.ref_images[0] ? 'cast/' + encodeURIComponent(p.ref_images[0]) : '');

            if (imgSrc && prevImg) {
                prevImg.src = imgSrc;
                prevImg.classList.remove('d-none');
                placeholder?.classList.add('d-none');
            } else {
                prevImg?.classList.add('d-none');
                placeholder?.classList.remove('d-none');
            }
        }
    }

    function cargarTomaEnFormulario() {
        const t = tomaActiva();
        if ($('estLblActiveShot')) {
            $('estLblActiveShot').textContent = _eLang('est_lbl_active_shot', 'Editando Toma #{num}').replace('{num}', String(state.tomaIdx + 1));
        }

        const selCast = $('estSelectCast');
        if (selCast) {
            if (t.cast_id && Array.from(selCast.options).some(o => String(o.value) === String(t.cast_id))) {
                selCast.value = String(t.cast_id);
            } else if (selCast.options.length > 0) {
                t.cast_id = selCast.options[0].value;
                selCast.value = t.cast_id;
            }
        }

        if ($('estDialogo')) $('estDialogo').value = t.dialogo || '';
        if ($('estAccion')) $('estAccion').value = t.accion || '';
        if ($('estEmocion')) $('estEmocion').value = t.emocion || 'calm';
        if ($('estDuracionNativa')) $('estDuracionNativa').value = t.duracion || 'auto';
        if ($('estFramesCustom')) $('estFramesCustom').value = t.frames_custom ?? '';
        if ($('estSeed')) $('estSeed').value = t.seed ?? '';
        if ($('estTrimStart')) $('estTrimStart').value = t.trim_start ?? '';
        if ($('estTrimEnd')) $('estTrimEnd').value = t.trim_end ?? '';
        if ($('estUsarRefs')) $('estUsarRefs').checked = t.usar_refs !== false;
        if ($('estUsarLoras')) $('estUsarLoras').checked = t.usar_loras !== false;

        const fInfo = $('estStartFrameInfo');
        const fClear = $('estBtnClearFrame');
        if (t.frame0_file || t.frame0_dataUrl) {
            if (fInfo) {
                fInfo.textContent = _eLang('est_frame0_set', 'Frame 0 fijado: ') + (t.frame0_file || _eLang('est_lbl_local_img', 'imagen local'));
                fInfo.classList.remove('d-none');
            }
            fClear?.classList.remove('d-none');
        } else {
            fInfo?.classList.add('d-none');
            fClear?.classList.add('d-none');
            if ($('estStartFrameInput')) $('estStartFrameInput').value = '';
        }

        const pAct = buscarPersonaje(t.cast_id);
        renderizarBadgesPersonaje(pAct);
        renderizarCastExtra(t);
        renderizarSelectorRefs(t);
        renderizarSelectorLoras(t);
        renderizarVisorParaToma(t, false);
        renderizarTimeline();
    }

    function renderizarTimeline() {
        const strip = $('estTimelineStrip');
        if (!strip) return;
        if ($('estTlCounter')) $('estTlCounter').textContent = String(state.tomas.length);

        const esUnica = state.tomas.length <= 1;
        strip.innerHTML = '';
        let activeCardEl = null;

        state.tomas.forEach((t, idx) => {
            const p = buscarPersonaje(t.cast_id);
            const activa = idx === state.tomaIdx;
            const thumb = t.frame0_dataUrl
                || (t.frame0_file ? 'estudio_frames/' + encodeURIComponent(t.frame0_file) : '')
                || (p && p.avatar_path ? 'cast/' + encodeURIComponent(p.avatar_path) : '')
                || (p && p.ref_images && p.ref_images[0] ? 'cast/' + encodeURIComponent(p.ref_images[0]) : '');

            const badgeEstado = t.video_file
                ? `<span class="badge bg-success" style="font-size:0.65rem;"><i class="bi bi-check-lg"></i> ${_esc(_eLang('est_shot_badge_ready', 'Lista'))}</span>`
                : `<span class="badge bg-secondary" style="font-size:0.65rem;">${_esc(_eLang('est_shot_badge_pending', 'Pendiente'))}</span>`;

            const badgeF0 = (t.frame0_file || t.frame0_dataUrl)
                ? `<span class="badge bg-info text-dark" style="font-size:0.62rem;">${_esc(_eLang('est_badge_frame0_short', 'F0'))}</span>`
                : '';

            const tieneRecorte = (parseFloat(t.trim_start) > 0) || (parseFloat(t.trim_end) > 0);
            const badgeTrim = tieneRecorte
                ? `<span class="badge bg-warning text-dark" style="font-size:0.62rem;"><i class="bi bi-scissors"></i> ${_esc(_eLang('est_badge_trim_short', 'Recorte'))}</span>`
                : '';

            const resumen = (t.dialogo || '').trim()
                ? `"${t.dialogo.trim().slice(0, 44)}${t.dialogo.trim().length > 44 ? '…' : ''}"`
                : _eLang('est_shot_no_dialogue', '(Sin diálogo)');

            const delIcon = esUnica ? 'bi-eraser' : 'bi-x-lg';
            const delTitle = esUnica
                ? _eLang('est_shot_clear', 'Limpiar toma')
                : _eLang('est_shot_del', 'Quitar toma');

            const extras = obtenerPersonajesToma(t).slice(1);
            const badgeExtras = extras.length
                ? ` <span class="badge bg-info text-dark" style="font-size:0.6rem;" title="${_esc(extras.map(x => x.nombre).join(', '))}">+${extras.length}</span>`
                : '';

            const card = document.createElement('div');
            card.className = `p-2 rounded border flex-shrink-0 ${activa ? 'border-warning bg-warning bg-opacity-10' : 'border-secondary bg-dark'}`;
            card.style.width = '205px';
            card.style.cursor = 'pointer';
            card.onclick = () => EstudioMVP.seleccionarToma(idx);

            card.innerHTML = `
                <div class="d-flex align-items-center justify-content-between mb-1 gap-1">
                    <span class="small fw-bold text-warning">#${idx + 1}</span>
                    <div class="d-flex gap-1 flex-wrap justify-content-end">${badgeTrim}${badgeF0}${badgeEstado}</div>
                </div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    ${thumb ? `<img src="${_esc(thumb)}" class="rounded border border-secondary flex-shrink-0" style="width:32px;height:32px;object-fit:cover;">` : `<div class="rounded border border-secondary bg-black d-flex align-items-center justify-content-center flex-shrink-0" style="width:32px;height:32px;"><i class="bi bi-person text-secondary"></i></div>`}
                    <div class="text-truncate small fw-semibold text-light">${_esc(p ? p.nombre : '—')}${badgeExtras}</div>
                </div>
                <div class="text-secondary text-truncate mb-2" style="font-size:0.72rem;" title="${_esc(t.dialogo || '')}">${_esc(resumen)}</div>
                <div class="d-flex justify-content-between gap-1" onclick="event.stopPropagation()">
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary py-0 px-1" ${idx === 0 ? 'disabled' : ''} title="${_esc(_eLang('est_shot_move_left', 'Mover antes'))}" onclick="EstudioMVP.moverToma(${idx}, -1)"><i class="bi bi-chevron-left"></i></button>
                        <button type="button" class="btn btn-outline-secondary py-0 px-1" ${idx === state.tomas.length - 1 ? 'disabled' : ''} title="${_esc(_eLang('est_shot_move_right', 'Mover después'))}" onclick="EstudioMVP.moverToma(${idx}, 1)"><i class="bi bi-chevron-right"></i></button>
                    </div>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-info py-0 px-1" title="${_esc(_eLang('est_shot_dup', 'Duplicar toma'))}" onclick="EstudioMVP.duplicarToma(${idx})"><i class="bi bi-copy"></i></button>
                        <button type="button" class="btn btn-outline-danger py-0 px-1" title="${_esc(delTitle)}" onclick="EstudioMVP.eliminarToma(${idx})"><i class="bi ${delIcon}"></i></button>
                    </div>
                </div>
            `;
            strip.appendChild(card);
            if (activa) activeCardEl = card;
        });

        if (activeCardEl && state.seqPlaying) {
            activeCardEl.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
        }
    }

    function asegurarWebSocketComfy() {
        if (typeof window.iniciarWebSocketComfy === 'function' && (!window.comfySocket || window.comfySocket.readyState > 1)) {
            window.iniciarWebSocketComfy();
        }
    }

    function activarLivePreview() {
        asegurarWebSocketComfy();
        state.renderizandoLive = true;
        const bar = $('estLiveProgressBar');
        const txt = $('estLiveProgressText');
        if (bar) bar.style.width = '0%';
        if (txt) txt.textContent = '0%';
        $('estLiveOverlay')?.classList.remove('d-none');
    }

    function desactivarLivePreview() {
        state.renderizandoLive = false;
        $('estLiveOverlay')?.classList.add('d-none');
    }

    const EstudioMVP = {
        estaRenderizando() {
            return !!state.renderizandoLive;
        },

        onWsPreviewBlob(rawBlob) {
            if (!state.renderizandoLive || !rawBlob) return;
            const prevImg = $('estPreviewImg');
            const vp = $('estVideoPlayer');
            const placeholder = $('estPlaceholder');
            if (!prevImg) return;

            if (vp) {
                vp.pause();
                vp.classList.add('d-none');
            }
            placeholder?.classList.add('d-none');
            $('estMasterBadge')?.classList.add('d-none');

            if (state.livePreviewUrl) URL.revokeObjectURL(state.livePreviewUrl);
            const imageBlob = rawBlob.slice(8);
            state.livePreviewUrl = URL.createObjectURL(imageBlob);
            prevImg.src = state.livePreviewUrl;
            prevImg.classList.remove('d-none');
            $('estLiveOverlay')?.classList.remove('d-none');
        },

        onWsProgress(val, max, percent) {
            if (!state.renderizandoLive) return;
            $('estLiveOverlay')?.classList.remove('d-none');
            const txt = $('estLiveProgressText');
            if (txt) {
                const paso = _eLang('est_live_step', 'Paso {val}/{max}')
                    .replace('{val}', String(val))
                    .replace('{max}', String(max));
                txt.textContent = `${percent}% (${paso})`;
            }
            const bar = $('estLiveProgressBar');
            if (bar) bar.style.width = `${Math.max(0, Math.min(100, percent))}%`;
        },

        limpiarLivePreview() {
            desactivarLivePreview();
        },

        togglePreviewSecuencia() {
            if (state.seqPlaying) {
                detenerPreviewSecuencia(false);
                return;
            }
            if (state.ocupado) return;

            const lista = state.tomas
                .map((t, idx) => ({ idx, video: t.video_file }))
                .filter(x => !!x.video);

            if (!lista.length) {
                return mostrarAlerta(
                    'warning',
                    _eLang('est_swal_warn_title', 'Atención'),
                    _eLang('est_seq_warn_no_videos', 'No hay tomas con vídeo renderizado para previsualizar en secuencia.')
                );
            }

            detenerPreviewBgm();
            state.seqPlaying = true;
            state.seqQueue = lista;
            state.seqPos = 0;
            actualizarBotonPreviewSeq(true);
            reproducirPasoSecuencia();
        },

        async cancelarRender() {
            const btn = $('estBtnCancelarRender');
            if (btn) btn.disabled = true;

            state.cancelSolicitado = true;
            state.colaActiva = false;
            clearInterval(state.pollTimer);
            desactivarLivePreview();

            setStatus(
                `<span class="spinner-border spinner-border-sm me-2"></span>${_esc(_eLang('est_status_cancelling', 'Cancelando renderizado en ComfyUI...'))}`,
                'warning',
                false
            );

            const pid = state.activePromptId || '';
            try {
                const res = await postForm({
                    action: 'estudio_cancelar_render',
                    prompt_id: pid
                });
                if (res && res.error) {
                    setStatus(`<i class="bi bi-exclamation-triangle text-warning"></i> ${_esc(res.error)}`, 'warning', false);
                } else {
                    setStatus(`<i class="bi bi-stop-circle-fill text-warning"></i> ${_esc(_eLang('est_status_cancelled', 'Renderizado cancelado.'))}`, 'warning', false);
                }
            } catch (_) {
                setStatus(`<i class="bi bi-exclamation-triangle text-warning"></i> ${_esc(_eLang('est_err_cancel_comfy', 'No se pudo contactar con ComfyUI para cancelar.'))}`, 'warning', false);
            }

            if (typeof state.pollReject === 'function') {
                const rej = state.pollReject;
                state.pollReject = null;
                rej(crearErrorCancelado());
            }
        },

        async cargarDatos(forzar = false) {
            if (state.cargado && !forzar) return;
            setStatus(
                `<span class="spinner-border spinner-border-sm me-2"></span>${_esc(_eLang('est_status_loading', 'Cargando personajes de Cast y motores...'))}`,
                'secondary',
                false
            );

            try {
                const [resCast, resMods, resVoces, resEsc, resAud] = await Promise.all([
                    postForm({ action: 'obtener_cast' }),
                    postForm({ action: 'estudio_modelos' }),
                    postForm({ action: 'obtener_voces' }),
                    postForm({ action: 'estudio_listar_escenas' }),
                    postForm({ action: 'estudio_listar_audios' }).catch(() => ({ audios: [] }))
                ]);

                state.personajes = resCast.personajes || resCast.data || [];
                state.modelos = resMods.modelos || [];
                state.llms = resMods.llms || [];
                state.voces = resVoces.voces || [];
                state.escenas = resEsc.escenas || [];
                state.audios = resAud.audios || [];
                state.cargado = true;

                const selCast = $('estSelectCast');
                if (selCast) {
                    selCast.innerHTML = '';
                    if (!state.personajes.length) {
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = _eLang('est_opt_no_cast', '— Crea primero un personaje en Cast —');
                        selCast.appendChild(opt);
                    } else {
                        state.personajes.forEach(p => {
                            const opt = document.createElement('option');
                            opt.value = p.id;
                            opt.textContent = p.nombre;
                            selCast.appendChild(opt);
                        });
                    }
                }

                poblarSelectModelos();
                poblarSelectAudios();
                actualizarEtiquetaVolBgm();

                const selLlm = $('estSelectLlm');
                if (selLlm) {
                    selLlm.innerHTML = '';
                    if (!state.llms.length) {
                        const opt = document.createElement('option');
                        opt.value = '';
                        opt.textContent = _eLang('est_opt_no_llm', '— Sin modelos Ollama detectados —');
                        selLlm.appendChild(opt);
                    } else {
                        state.llms.forEach(name => {
                            const opt = document.createElement('option');
                            opt.value = name;
                            opt.textContent = name;
                            selLlm.appendChild(opt);
                        });
                    }
                }

                poblarCastGuionista();
                poblarSelectEscenas();

                if (!state.tomas.length) {
                    state.tomas = [nuevaTomaVacia()];
                    state.tomaIdx = 0;
                }

                this.onSelectModelo(true);
                cargarTomaEnFormulario();
                actualizarBotonesEscena();

                setStatus(
                    `<i class="bi bi-check-circle text-success"></i> ${_esc(_eLang('est_status_ready', 'Listo para rodar tu primera toma.'))}`,
                    'secondary',
                    false
                );
            } catch (e) {
                setStatus(
                    `<i class="bi bi-exclamation-triangle"></i> ${_esc(_eLang('est_err_loading', 'Error cargando datos: '))}${_esc(e.message)}`,
                    'danger',
                    false
                );
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            }
        },

        marcarCambios() {
            state.dirty = true;
            actualizarBotonGuardar();
        },

        onToggleShowAllModels() {
            poblarSelectModelos();
            this.onSelectModelo(false);
        },

        togglePanelGuion(forzar) {
            const p = $('estPanelGuion');
            if (!p) return;
            if (typeof forzar === 'boolean') p.classList.toggle('d-none', !forzar);
            else p.classList.toggle('d-none');

            const abierto = !p.classList.contains('d-none');
            const btn = $('estBtnToggleGuion');
            if (btn) {
                btn.classList.toggle('btn-info', abierto);
                btn.classList.toggle('text-dark', abierto);
                btn.classList.toggle('fw-bold', abierto);
                btn.classList.toggle('btn-outline-info', !abierto);
                btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            }
        },

        togglePanelAvanzado(forzar) {
            const p = $('estPanelAvanzado');
            if (!p) return;
            if (typeof forzar === 'boolean') p.classList.toggle('d-none', !forzar);
            else p.classList.toggle('d-none');

            const abierto = !p.classList.contains('d-none');
            const btn = $('estBtnAdvParams');
            if (btn) {
                btn.classList.toggle('btn-warning', abierto);
                btn.classList.toggle('text-dark', abierto);
                btn.classList.toggle('btn-outline-secondary', !abierto);
                btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            }
        },

        togglePanelStoryboard(forzar) {
            const p = $('estPanelStoryboard');
            if (!p) return;
            if (typeof forzar === 'boolean') p.classList.toggle('d-none', !forzar);
            else p.classList.toggle('d-none');

            const abierto = !p.classList.contains('d-none');
            const btn = $('estBtnToggleStoryboard');
            if (btn) {
                btn.classList.toggle('btn-info', abierto);
                btn.classList.toggle('text-dark', abierto);
                btn.classList.toggle('fw-bold', abierto);
                btn.classList.toggle('btn-outline-info', !abierto);
                btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            }
        },

        togglePanelPostpro(forzar) {
            const p = $('estPanelPostpro');
            if (!p) return;
            if (typeof forzar === 'boolean') p.classList.toggle('d-none', !forzar);
            else p.classList.toggle('d-none');

            const abierto = !p.classList.contains('d-none');
            const btn = $('estBtnTogglePostpro');
            if (btn) {
                btn.classList.toggle('btn-info', abierto);
                btn.classList.toggle('text-dark', abierto);
                btn.classList.toggle('fw-bold', abierto);
                btn.classList.toggle('btn-outline-info', !abierto);
                btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
            }
        },

        onSelectBgm() {
            detenerPreviewBgm();
            const val = $('estPpBgmSelect')?.value || '';
            if (val) {
                state.bgmUploadFile = null;
                if ($('estPpBgmUpload')) $('estPpBgmUpload').value = '';
                $('estPpBgmLocalInfo')?.classList.add('d-none');
                $('estPpBtnClearBgm')?.classList.add('d-none');
            }
            this.marcarCambios();
        },

        onUploadBgm(input) {
            const file = input?.files?.[0];
            if (!file) return;
            detenerPreviewBgm();
            state.bgmUploadFile = file;
            if ($('estPpBgmSelect')) $('estPpBgmSelect').value = '';
            const info = $('estPpBgmLocalInfo');
            if (info) {
                info.textContent = _eLang('est_pp_bgm_local_set', 'Audio local: ') + file.name;
                info.classList.remove('d-none');
            }
            $('estPpBtnClearBgm')?.classList.remove('d-none');
            this.marcarCambios();
        },

        clearUploadBgm() {
            detenerPreviewBgm();
            state.bgmUploadFile = null;
            if ($('estPpBgmUpload')) $('estPpBgmUpload').value = '';
            $('estPpBgmLocalInfo')?.classList.add('d-none');
            $('estPpBtnClearBgm')?.classList.add('d-none');
            this.marcarCambios();
        },

        onChangeBgmVol() {
            actualizarEtiquetaVolBgm();
            const aud = $('estPpBgmPreviewAudio');
            const rng = $('estPpBgmVol');
            if (aud && rng) {
                aud.volume = Math.max(0, Math.min(1, parseFloat(rng.value) || 0));
            }
            this.marcarCambios();
        },

        togglePreviewBgm() {
            const aud = $('estPpBgmPreviewAudio');
            if (!aud) return;

            if (!aud.paused && aud.src) {
                detenerPreviewBgm();
                return;
            }

            let srcUrl = '';
            if (state.bgmUploadFile) {
                if (state.bgmPreviewUrl) URL.revokeObjectURL(state.bgmPreviewUrl);
                state.bgmPreviewUrl = URL.createObjectURL(state.bgmUploadFile);
                srcUrl = state.bgmPreviewUrl;
            } else {
                const fn = $('estPpBgmSelect')?.value || '';
                if (fn) srcUrl = 'galeria/' + encodeURIComponent(fn);
            }

            if (!srcUrl) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_pp_warn_no_bgm_play', 'Selecciona una pista de galería o sube un audio local para preescucharlo.'));
            }

            aud.src = srcUrl;
            aud.volume = Math.max(0, Math.min(1, parseFloat($('estPpBgmVol')?.value || '0.22') || 0));
            aud.onended = () => actualizarBotonPlayBgm(false);
            aud.play()
                .then(() => actualizarBotonPlayBgm(true))
                .catch(() => actualizarBotonPlayBgm(false));
        },

        onSelectRatio() {
            const val = $('estSelectRatio')?.value || '768x512';
            if (val === 'custom') {
                this.togglePanelAvanzado(true);
                const wEl = $('estWidth');
                if (wEl) {
                    wEl.focus();
                    wEl.select();
                }
            } else if (val.includes('x')) {
                const [w, h] = val.split('x');
                if ($('estWidth')) $('estWidth').value = w;
                if ($('estHeight')) $('estHeight').value = h;
            }
            this.marcarCambios();
        },

        onEditDimensiones() {
            sincronizarRatioDesdeDimensiones();
            this.marcarCambios();
        },

        async onSelectEscena() {
            const sel = $('estSelectEscena');
            const id = parseInt(sel?.value || '0', 10);
            if (state.ocupado) {
                if (sel) sel.value = String(state.escenaId || 0);
                return;
            }
            if (id === state.escenaId) return;

            if (state.dirty) {
                const ok = await confirmarAccion(
                    _eLang('est_confirm_dirty_title', 'Tienes cambios sin guardar'),
                    _eLang('est_confirm_dirty_txt', 'Hay modificaciones sin guardar en la escena actual que se perderán. ¿Continuar igualmente?'),
                    _eLang('est_btn_confirm_discard', 'Sí, descartar cambios'),
                    '#dc3545'
                );
                if (!ok) {
                    if (sel) sel.value = String(state.escenaId || 0);
                    return;
                }
            }

            detenerPreviewSecuencia(true);
            detenerPreviewBgm();
            if (!id) {
                state.escenaId = 0;
                state.videoFinal = '';
                state.srtFinal = '';
                state.bgmUploadFile = null;
                state.tomas = [nuevaTomaVacia()];
                state.tomaIdx = 0;
                state.dirty = false;
                if ($('estTituloEscena')) $('estTituloEscena').value = '';
                if ($('estIdeaEscena')) $('estIdeaEscena').value = '';
                cargarTomaEnFormulario();
                actualizarBotonesEscena();
                return;
            }
            const esc = state.escenas.find(e => e.id === id);
            if (!esc) return;
            state.escenaId = esc.id;
            state.videoFinal = esc.video_final || '';
            state.tomas = (Array.isArray(esc.tomas) && esc.tomas.length)
                ? esc.tomas.map(t => Object.assign(nuevaTomaVacia(), t))
                : [nuevaTomaVacia()];
            state.tomaIdx = 0;
            state.dirty = false;
            if ($('estTituloEscena')) $('estTituloEscena').value = esc.titulo || '';
            if ($('estIdeaEscena')) $('estIdeaEscena').value = esc.sinopsis || '';
            aplicarConfigEscena(esc.config);
            cargarTomaEnFormulario();
            actualizarBotonesEscena();
        },

        duplicarEscena() {
            if (state.ocupado) return;
            detenerPreviewSecuencia(true);
            const baseTitulo = ($('estTituloEscena')?.value || '').trim() || _eLang('est_default_scene_title', 'Escena sin título');
            const sufijo = _eLang('est_copy_suffix', ' (copia)');
            state.escenaId = 0;
            state.videoFinal = '';
            state.srtFinal = '';
            state.tomas = state.tomas.map(t => Object.assign(nuevaTomaVacia(t.cast_id), {
                extra_cast_ids: Array.isArray(t.extra_cast_ids) ? [...t.extra_cast_ids] : [],
                dialogo: t.dialogo || '',
                accion: t.accion || '',
                emocion: t.emocion || 'calm',
                duracion: t.duracion || 'auto',
                frames_custom: t.frames_custom ?? '',
                seed: t.seed ?? '',
                trim_start: t.trim_start ?? '',
                trim_end: t.trim_end ?? '',
                usar_refs: t.usar_refs !== false,
                selected_refs: Array.isArray(t.selected_refs) ? [...t.selected_refs] : null,
                usar_loras: t.usar_loras !== false,
                selected_loras: t.selected_loras ? JSON.parse(JSON.stringify(t.selected_loras)) : null
            }));
            state.tomaIdx = 0;
            state.dirty = true;
            if ($('estTituloEscena')) $('estTituloEscena').value = baseTitulo + sufijo;
            cargarTomaEnFormulario();
            actualizarBotonesEscena();
            setStatus(`<i class="bi bi-copy text-info"></i> ${_esc(_eLang('est_msg_scene_duplicated', 'Escena duplicada como nueva plantilla sin guardar.'))}`, 'info', false);
        },
		
		exportarEscenaJson() {
            const titulo = ($('estTituloEscena')?.value || '').trim() || generarTituloAutoEscena();
            const sinopsis = ($('estIdeaEscena')?.value || '').trim();

            const castMap = {};
            state.tomas.forEach(t => {
                obtenerPersonajesToma(t).forEach(p => {
                    castMap[String(p.id)] = p.nombre || '';
                });
            });

            const tomasLimpias = state.tomas.map(t => {
                const copia = Object.assign({}, t);
                if (copia.audio_meta && typeof copia.audio_meta === 'object') {
                    const metaLimpia = Object.assign({}, copia.audio_meta);
                    delete metaLimpia.audio_mp3_b64;
                    copia.audio_meta = metaLimpia;
                }
                return copia;
            });

            const paquete = {
                schema: 'gartys-architect-scene',
                version: 1,
                exported_at: new Date().toISOString(),
                titulo,
                sinopsis,
                cast_map: castMap,
                config: recogerConfigEscena(),
                video_final: state.videoFinal || '',
                srt_final: state.srtFinal || '',
                tomas: tomasLimpias
            };

            const fileName = sanitizarNombreArchivo(titulo) + '.json';
            descargarTextoArchivo(JSON.stringify(paquete, null, 2), fileName, 'application/json;charset=utf-8');

            const msg = _eLang('est_msg_json_exported', 'Escena exportada como {file}.').replace('{file}', fileName);
            setStatus(`<i class="bi bi-filetype-json text-info"></i> ${_esc(msg)}`, 'info', false);
        },

        abrirImportarJson() {
            if (state.ocupado) return;
            $('estImportJsonInput')?.click();
        },

        async importarEscenaJson(input) {
            const file = input?.files?.[0];
            if (input) input.value = '';
            if (!file || state.ocupado) return;

            if (state.dirty) {
                const ok = await confirmarAccion(
                    _eLang('est_confirm_dirty_title', 'Tienes cambios sin guardar'),
                    _eLang('est_confirm_dirty_txt', 'Hay modificaciones sin guardar en la escena actual que se perderán. ¿Continuar igualmente?'),
                    _eLang('est_btn_confirm_discard', 'Sí, descartar cambios'),
                    '#dc3545'
                );
                if (!ok) return;
            }

            try {
                const raw = await file.text();
                const data = JSON.parse(raw);
                if (!data || typeof data !== 'object' || !Array.isArray(data.tomas) || !data.tomas.length) {
                    throw new Error(_eLang('est_err_json_invalid', "El archivo no es una escena válida de Garty's Architect."));
                }

                const castMap = (data.cast_map && typeof data.cast_map === 'object') ? data.cast_map : {};
                let castFallbackCount = 0;

                const resolverCastLocal = (origId) => {
                    const sid = String(origId || '').trim();
                    if (!sid) return { id: '', remapped: false, found: false };

                    const exact = buscarPersonaje(sid);
                    const expectedName = String(castMap[sid] || '').trim().toLowerCase();
                    if (exact && (!expectedName || String(exact.nombre || '').trim().toLowerCase() === expectedName)) {
                        return { id: String(exact.id), remapped: false, found: true };
                    }
                    if (expectedName) {
                        const byName = state.personajes.find(p => String(p.nombre || '').trim().toLowerCase() === expectedName);
                        if (byName) return { id: String(byName.id), remapped: false, found: true };
                    }
                    if (exact) {
                        return { id: String(exact.id), remapped: false, found: true };
                    }
                    return { id: '', remapped: true, found: false };
                };

                const tomasImportadas = data.tomas.map(rawShot => {
                    const base = nuevaTomaVacia();
                    const shot = Object.assign(base, rawShot && typeof rawShot === 'object' ? rawShot : {});

                    const resMain = resolverCastLocal(shot.cast_id);
                    if (resMain.found) {
                        shot.cast_id = resMain.id;
                    } else {
                        shot.cast_id = state.personajes[0] ? String(state.personajes[0].id) : '';
                        shot.selected_refs = null;
                        shot.selected_loras = null;
                        if (rawShot && rawShot.cast_id) castFallbackCount++;
                    }

                    const extrasIn = Array.isArray(shot.extra_cast_ids) ? shot.extra_cast_ids : [];
                    const extrasOut = [];
                    extrasIn.forEach(eid => {
                        const resEx = resolverCastLocal(eid);
                        if (resEx.found && resEx.id !== shot.cast_id && !extrasOut.includes(resEx.id)) {
                            extrasOut.push(resEx.id);
                        } else if (!resEx.found && eid) {
                            castFallbackCount++;
                        }
                    });
                    shot.extra_cast_ids = extrasOut;
                    return shot;
                });

                detenerPreviewSecuencia(true);
                detenerPreviewBgm();

                state.escenaId = 0;
                state.videoFinal = String(data.video_final || '');
                state.srtFinal = String(data.srt_final || (data.config && data.config.srt_final) || '');
                state.tomas = tomasImportadas;
                state.tomaIdx = 0;
                state.dirty = true;

                if ($('estTituloEscena')) $('estTituloEscena').value = String(data.titulo || '');
                if ($('estIdeaEscena')) $('estIdeaEscena').value = String(data.sinopsis || '');
                if (data.config && typeof data.config === 'object') {
                    aplicarConfigEscena(data.config);
                }
                cargarTomaEnFormulario();
                actualizarBotonesEscena();

                let msg = _eLang('est_msg_json_imported', 'Escena importada ({num} tomas) lista para editar o guardar.')
                    .replace('{num}', String(state.tomas.length));
                if (castFallbackCount > 0) {
                    msg += _eLang('est_msg_json_cast_fallback', ' ({count} asignación(es) de Cast no existían en este equipo y se reasignaron).')
                        .replace('{count}', String(castFallbackCount));
                }
                setStatus(`<i class="bi bi-upload text-success"></i> ${_esc(msg)}`, 'success', false);
            } catch (e) {
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            }
        },

        async copiarGuionTexto() {
            const titulo = ($('estTituloEscena')?.value || '').trim() || _eLang('est_default_scene_title', 'Escena sin título');
            const sinopsis = ($('estIdeaEscena')?.value || '').trim();
            const { width, height, fps } = obtenerDimensionesYFps();
            const mod = modeloSeleccionado();

            const lineas = [];
            lineas.push(`=== ${titulo.toUpperCase()} ===`);
            if (sinopsis) lineas.push(`${_eLang('est_txt_synopsis', 'Sinopsis')}: ${sinopsis}`);
            lineas.push(`${mod ? mod.etiqueta : '—'} | ${width}x${height} @ ${fps}fps | ${state.tomas.length}`);
            lineas.push('');

            state.tomas.forEach((t, idx) => {
                const chars = obtenerPersonajesToma(t);
                const mainName = chars[0] ? chars[0].nombre : '—';
                const extrasNames = chars.slice(1).map(c => c.nombre).filter(Boolean);
                const emo = t.emocion || 'calm';

                const cab = _eLang('est_txt_shot_label', 'TOMA #{num}').replace('{num}', String(idx + 1));
                let meta = `${cab} — ${mainName}`;
                if (extrasNames.length) {
                    meta += ` (${_eLang('est_txt_with_cast', 'Con')}: ${extrasNames.join(', ')})`;
                }
                meta += ` [${_eLang('est_txt_emotion_label', 'Emoción')}: ${emo}]`;
                lineas.push(meta);

                if ((t.accion || '').trim()) {
                    lineas.push(`  ${_eLang('est_txt_direction_label', 'Dirección')}: ${t.accion.trim()}`);
                }
                if ((t.dialogo || '').trim()) {
                    lineas.push(`  ${_eLang('est_txt_dialogue_label', 'Diálogo')}: "${t.dialogo.trim()}"`);
                }
                lineas.push('');
            });

            const texto = lineas.join('\n').trim() + '\n';

            let copiado = false;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(texto);
                    copiado = true;
                }
            } catch (_) {}

            if (!copiado) {
                try {
                    const ta = document.createElement('textarea');
                    ta.value = texto;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    copiado = document.execCommand('copy');
                    ta.remove();
                } catch (_) {}
            }

            if (copiado) {
                setStatus(
                    `<i class="bi bi-clipboard-check text-success"></i> ${_esc(_eLang('est_msg_script_copied', 'Guion copiado al portapapeles en texto limpio.'))}`,
                    'success',
                    false
                );
            } else {
                const fileName = sanitizarNombreArchivo(titulo) + '_guion.txt';
                descargarTextoArchivo(texto, fileName, 'text/plain;charset=utf-8');
                const msg = _eLang('est_msg_script_downloaded', 'Guion descargado como {file}.').replace('{file}', fileName);
                setStatus(`<i class="bi bi-file-earmark-text text-info"></i> ${_esc(msg)}`, 'info', false);
            }
        },

        async guardarEscena(silencioso = false) {
            try {
                let titulo = ($('estTituloEscena')?.value || '').trim();
                if (!titulo) {
                    titulo = generarTituloAutoEscena();
                    if ($('estTituloEscena')) $('estTituloEscena').value = titulo;
                }
                const sinopsis = ($('estIdeaEscena')?.value || '').trim();
                const res = await postForm({
                    action: 'estudio_guardar_escena',
                    id: String(state.escenaId || 0),
                    titulo,
                    sinopsis,
                    config_json: JSON.stringify(recogerConfigEscena()),
                    tomas_json: JSON.stringify(state.tomas),
                    video_final: state.videoFinal || ''
                });

                if (res.error || !res.escena) {
                    throw new Error(res.error || 'Error');
                }

                const saved = res.escena;
                state.escenaId = saved.id;
                state.dirty = false;
                if ($('estTituloEscena')) $('estTituloEscena').value = saved.titulo;

                const idx = state.escenas.findIndex(e => e.id === saved.id);
                if (idx >= 0) state.escenas[idx] = saved;
                else state.escenas.unshift(saved);

                poblarSelectEscenas();
                actualizarBotonesEscena();

                if (!silencioso) {
                    setStatus(`<i class="bi bi-check-circle-fill text-success"></i> ${_esc(_eLang('est_msg_scene_saved', 'Escena guardada en la base de datos.'))}`, 'success', false);
                }
            } catch (e) {
                if (!silencioso) {
                    mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
                }
            }
        },

        async borrarEscena() {
            if (state.escenaId <= 0 || state.ocupado) return;
            const ok = await confirmarAccion(
                _eLang('est_confirm_del_scene_title', '¿Eliminar escena?'),
                _eLang('est_confirm_del_scene_txt', 'Se borrará de la base de datos. Los vídeos ya renderizados seguirán en tu galería.')
            );
            if (!ok) return;
            detenerPreviewSecuencia(true);
            detenerPreviewBgm();

            try {
                const res = await postForm({ action: 'estudio_borrar_escena', id: String(state.escenaId) });
                if (res.error) throw new Error(res.error);

                state.escenas = state.escenas.filter(e => e.id !== state.escenaId);
                state.escenaId = 0;
                state.videoFinal = '';
                state.srtFinal = '';
                state.tomas = [nuevaTomaVacia()];
                state.tomaIdx = 0;
                state.dirty = false;
                if ($('estTituloEscena')) $('estTituloEscena').value = '';
                if ($('estIdeaEscena')) $('estIdeaEscena').value = '';

                poblarSelectEscenas();
                cargarTomaEnFormulario();
                actualizarBotonesEscena();
                setStatus(`<i class="bi bi-trash text-info"></i> ${_esc(_eLang('est_msg_scene_deleted', 'Escena eliminada.'))}`, 'secondary', false);
            } catch (e) {
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            }
        },

        async generarGuionOllama() {
            if (state.ocupado) return;
            const idea = ($('estIdeaEscena')?.value || '').trim();
            const llm = $('estSelectLlm')?.value || '';
            const numTomas = Math.max(1, parseInt($('estNumTomasGuion')?.value || '3', 10));

            const idsElegidos = Array.from(document.querySelectorAll('.est-guion-cast-chk:checked')).map(c => c.value);
            if (!idea) return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_idea', 'Escribe primero una breve idea o sinopsis para el guion.'));
            if (!llm) return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_llm', 'Selecciona un modelo de texto Ollama para escribir el guion.'));
            if (!idsElegidos.length) return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_cast_script', 'Marca al menos un personaje de Cast para la escena.'));

            const tieneContenidoPrevio = state.dirty && state.tomas.some(t =>
                t.video_file || (t.dialogo || '').trim() || (t.accion || '').trim()
            );
            if (tieneContenidoPrevio) {
                const ok = await confirmarAccion(
                    _eLang('est_confirm_dirty_title', 'Tienes cambios sin guardar'),
                    _eLang('est_confirm_dirty_txt', 'Hay modificaciones sin guardar en la escena actual que se perderán. ¿Continuar igualmente?'),
                    _eLang('est_btn_confirm_discard', 'Sí, descartar cambios'),
                    '#dc3545'
                );
                if (!ok) return;
            }

            detenerPreviewSecuencia(true);

            const charsPayload = idsElegidos.map(id => {
                const p = buscarPersonaje(id);
                return p ? { id: String(p.id), nombre: p.nombre, trigger_prompt: p.trigger_prompt || '' } : null;
            }).filter(Boolean);

            setBusy(true);
            const msgGen = _eLang('est_msg_script_gen', 'Ollama está escribiendo el guion ({num} tomas)...').replace('{num}', String(numTomas));
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgGen)}`, 'info', true);

            try {
                const res = await postForm({
                    action: 'estudio_generar_guion',
                    llm_model: llm,
                    idea,
                    num_tomas: String(numTomas),
                    idioma: $('estIdioma')?.value || 'Spanish',
                    permitir_multi_actor: $('estGuionMultiActor')?.checked ? '1' : '0',
                    personajes_json: JSON.stringify(charsPayload)
                });

                if (res.error || !Array.isArray(res.tomas) || !res.tomas.length) {
                    throw new Error(res.error || _eLang('est_err_ollama_json', 'Ollama no devolvió un guion JSON válido.'));
                }

                state.tomas = res.tomas.map(t => {
                    const shot = nuevaTomaVacia(String(t.cast_id || ''));
                    shot.extra_cast_ids = Array.isArray(t.extra_cast_ids)
                        ? t.extra_cast_ids.map(String).filter(id => id && id !== String(shot.cast_id))
                        : [];
                    shot.dialogo = t.dialogo || '';
                    shot.accion = t.accion || '';
                    shot.emocion = t.emocion || 'calm';
                    return shot;
                });
                state.tomaIdx = 0;
                state.videoFinal = '';
                state.srtFinal = '';
                state.dirty = true;
                if (res.titulo && $('estTituloEscena') && !$('estTituloEscena').value.trim()) {
                    $('estTituloEscena').value = res.titulo;
                }

                this.togglePanelGuion(false);
                cargarTomaEnFormulario();
                actualizarBotonesEscena();

                const msgOk = _eLang('est_msg_script_ok', 'Guion generado: {num} tomas listas en el timeline.').replace('{num}', String(state.tomas.length));
                setStatus(`<i class="bi bi-check-circle-fill text-success"></i> ${_esc(msgOk)}`, 'success', false);
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(e.message)}`, 'danger', false);
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            } finally {
                setBusy(false);
            }
        },

        seleccionarToma(idx) {
            if (idx < 0 || idx >= state.tomas.length) return;
            detenerPreviewSecuencia(true);
            state.tomaIdx = idx;
            cargarTomaEnFormulario();
        },

        seleccionarVersionToma(filename) {
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            t.video_file = filename;
            this.marcarCambios();
            renderizarVisorParaToma(t, true);
            renderizarTimeline();
        },

        agregarToma(copiarPersonaje = true) {
            detenerPreviewSecuencia(true);
            const act = tomaActiva();
            const nueva = nuevaTomaVacia(copiarPersonaje ? act.cast_id : '');
            state.tomas.push(nueva);
            state.tomaIdx = state.tomas.length - 1;
            this.marcarCambios();
            cargarTomaEnFormulario();
        },

        duplicarToma(idx) {
            detenerPreviewSecuencia(true);
            const orig = state.tomas[idx];
            if (!orig) return;
            const copia = Object.assign(nuevaTomaVacia(orig.cast_id), {
                extra_cast_ids: Array.isArray(orig.extra_cast_ids) ? [...orig.extra_cast_ids] : [],
                dialogo: orig.dialogo,
                accion: orig.accion,
                emocion: orig.emocion,
                duracion: orig.duracion,
                frames_custom: orig.frames_custom ?? '',
                seed: orig.seed ?? '',
                trim_start: orig.trim_start ?? '',
                trim_end: orig.trim_end ?? '',
                usar_refs: orig.usar_refs,
                selected_refs: Array.isArray(orig.selected_refs) ? [...orig.selected_refs] : null,
                usar_loras: orig.usar_loras,
                selected_loras: orig.selected_loras ? JSON.parse(JSON.stringify(orig.selected_loras)) : null
            });
            state.tomas.splice(idx + 1, 0, copia);
            state.tomaIdx = idx + 1;
            this.marcarCambios();
            cargarTomaEnFormulario();
        },

        moverToma(idx, delta) {
            detenerPreviewSecuencia(true);
            const dst = idx + delta;
            if (dst < 0 || dst >= state.tomas.length) return;
            const [item] = state.tomas.splice(idx, 1);
            state.tomas.splice(dst, 0, item);
            state.tomaIdx = dst;
            this.marcarCambios();
            cargarTomaEnFormulario();
        },

        async eliminarToma(idx) {
            detenerPreviewSecuencia(true);
            if (state.tomas.length <= 1) {
                const t = state.tomas[0];
                const tieneAlgo = !!(t && (t.dialogo || t.accion || t.video_file || t.audio_file || t.frame0_file || t.frame0_dataUrl));
                if (tieneAlgo) {
                    const ok = await confirmarAccion(
                        _eLang('est_confirm_clear_shot_title', '¿Limpiar la Toma #1?'),
                        _eLang('est_confirm_clear_shot_txt', 'Se vaciarán el diálogo, la dirección, el Frame 0 y las referencias de vídeo de esta toma.'),
                        _eLang('est_btn_confirm_clear', 'Sí, limpiar'),
                        '#dc3545'
                    );
                    if (!ok) return;
                }
                state.tomas = [nuevaTomaVacia(t ? t.cast_id : '')];
                state.tomaIdx = 0;
                this.marcarCambios();
                cargarTomaEnFormulario();
                setStatus(`<i class="bi bi-eraser text-info"></i> ${_esc(_eLang('est_msg_shot_cleared', 'Toma #1 reiniciada.'))}`, 'secondary', false);
                return;
            }
            state.tomas.splice(idx, 1);
            if (state.tomaIdx >= state.tomas.length) state.tomaIdx = state.tomas.length - 1;
            this.marcarCambios();
            cargarTomaEnFormulario();
        },

        onSelectCast() {
            const t = tomaActiva();
            const nuevoId = $('estSelectCast')?.value || '';
            if (t.cast_id !== nuevoId) {
                t.cast_id = nuevoId;
                if (Array.isArray(t.extra_cast_ids)) {
                    t.extra_cast_ids = t.extra_cast_ids.filter(id => String(id) !== String(nuevoId));
                }
                t.selected_refs = null;
                t.selected_loras = null;
                t.audio_file = '';
                t.audio_meta = null;
                this.marcarCambios();
            }
            const pAct = buscarPersonaje(t.cast_id);
            renderizarBadgesPersonaje(pAct);
            renderizarCastExtra(t);
            renderizarSelectorRefs(t);
            renderizarSelectorLoras(t);
            if (!t.video_file) renderizarVisorParaToma(t, false);
            renderizarTimeline();
        },

        agregarCastExtra() {
            const t = tomaActiva();
            const extraId = ($('estSelectCastExtra')?.value || '').trim();
            if (!extraId || String(extraId) === String(t.cast_id)) return;
            if (!Array.isArray(t.extra_cast_ids)) t.extra_cast_ids = [];
            if (t.extra_cast_ids.map(String).includes(extraId)) return;

            t.extra_cast_ids.push(extraId);

            if (Array.isArray(t.selected_refs)) {
                const pExtra = buscarPersonaje(extraId);
                const refsExtra = listarRefsDisponibles(pExtra);
                if (refsExtra.length && !t.selected_refs.includes(refsExtra[0])) {
                    t.selected_refs.push(refsExtra[0]);
                }
            }

            this.marcarCambios();
            renderizarCastExtra(t);
            renderizarSelectorRefs(t);
            renderizarSelectorLoras(t);
            renderizarTimeline();
        },

        intercambiarHablante(extraId) {
            const t = tomaActiva();
            const nuevoId = String(extraId || '').trim();
            const anteriorId = String(t.cast_id || '').trim();
            if (!nuevoId || nuevoId === anteriorId) return;
            const pNuevo = buscarPersonaje(nuevoId);
            if (!pNuevo) return;

            if (!Array.isArray(t.extra_cast_ids)) t.extra_cast_ids = [];
            const idx = t.extra_cast_ids.map(String).indexOf(nuevoId);
            if (idx >= 0) {
                if (anteriorId) t.extra_cast_ids.splice(idx, 1, anteriorId);
                else t.extra_cast_ids.splice(idx, 1);
            } else if (anteriorId && !t.extra_cast_ids.map(String).includes(anteriorId)) {
                t.extra_cast_ids.push(anteriorId);
            }

            t.cast_id = nuevoId;
            t.audio_file = '';
            t.audio_meta = null;
            if ($('estSelectCast')) $('estSelectCast').value = nuevoId;

            this.marcarCambios();
            renderizarBadgesPersonaje(pNuevo);
            renderizarCastExtra(t);
            renderizarSelectorRefs(t);
            renderizarSelectorLoras(t);
            if (!t.video_file) renderizarVisorParaToma(t, false);
            renderizarTimeline();

            const msg = _eLang('est_msg_speaker_swapped', 'Hablante principal cambiado a {name} (referencias y LoRAs conservados).')
                .replace('{name}', pNuevo.nombre);
            setStatus(`<i class="bi bi-arrow-left-right text-warning"></i> ${_esc(msg)}`, 'info', false);
        },

        quitarCastExtra(id) {
            const t = tomaActiva();
            if (!Array.isArray(t.extra_cast_ids)) return;
            t.extra_cast_ids = t.extra_cast_ids.filter(x => String(x) !== String(id));

            if (Array.isArray(t.selected_refs)) {
                const disp = listarRefsDisponiblesToma(t).map(x => x.fname);
                t.selected_refs = t.selected_refs.filter(f => disp.includes(f));
            }

            this.marcarCambios();
            renderizarCastExtra(t);
            renderizarSelectorRefs(t);
            renderizarSelectorLoras(t);
            renderizarTimeline();
        },

        onEditToma() {
            const t = tomaActiva();
            t.dialogo = $('estDialogo')?.value || '';
            t.accion = $('estAccion')?.value || '';
            t.emocion = $('estEmocion')?.value || 'calm';
            t.duracion = $('estDuracionNativa')?.value || 'auto';
            t.frames_custom = ($('estFramesCustom')?.value || '').trim();
            t.seed = ($('estSeed')?.value || '').trim();
            t.trim_start = ($('estTrimStart')?.value || '').trim();
            t.trim_end = ($('estTrimEnd')?.value || '').trim();
            t.usar_refs = !!$('estUsarRefs')?.checked;
            t.usar_loras = !!$('estUsarLoras')?.checked;
            this.marcarCambios();
            renderizarSelectorRefs(t);
            renderizarSelectorLoras(t);
            renderizarTimeline();
        },

        toggleRefToma(fname) {
            const t = tomaActiva();
            const actuales = obtenerRefsSeleccionadas(t);
            const idx = actuales.indexOf(fname);
            if (idx >= 0) actuales.splice(idx, 1);
            else actuales.push(fname);
            t.selected_refs = actuales;
            this.marcarCambios();
            renderizarSelectorRefs(t);
        },

        setModoRefsToma(modo) {
            const t = tomaActiva();
            const disp = listarRefsDisponiblesToma(t).map(x => x.fname);
            if (modo === 'first') {
                t.selected_refs = disp.length ? [disp[0]] : [];
            } else if (modo === 'first_each') {
                const picked = [];
                obtenerPersonajesToma(t).forEach(ch => {
                    const r = listarRefsDisponibles(ch);
                    if (r.length && !picked.includes(r[0])) picked.push(r[0]);
                });
                t.selected_refs = picked;
            } else if (modo === 'none') {
                t.selected_refs = [];
            } else {
                t.selected_refs = null;
            }
            this.marcarCambios();
            renderizarSelectorRefs(t);
        },

        toggleLoraToma(key) {
            const t = tomaActiva();
            const mapa = asegurarMapaLoras(t);
            if (!mapa[key]) return;
            mapa[key].enabled = !mapa[key].enabled;
            this.marcarCambios();
            renderizarSelectorLoras(t);
        },

        setPesoLoraToma(key, val) {
            const t = tomaActiva();
            const mapa = asegurarMapaLoras(t);
            if (!mapa[key]) return;
            const num = parseFloat(val);
            if (Number.isFinite(num)) {
                mapa[key].weight = num;
                this.marcarCambios();
            }
        },

        setModoLorasToma(modo) {
            const t = tomaActiva();
            if (modo === 'all') {
                t.selected_loras = null;
            } else {
                const mapa = {};
                listarLorasDisponiblesToma(t).forEach(it => {
                    mapa[it.key] = { enabled: false, weight: it.defaultWeight };
                });
                t.selected_loras = mapa;
            }
            this.marcarCambios();
            renderizarSelectorLoras(t);
        },

        async traducirDireccionOllama() {
            if (state.ocupado) return;
            const texto = ($('estAccion')?.value || '').trim();
            if (!texto) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_empty_action', 'Escribe primero la dirección de escena antes de traducir.'));
            }
            const llm = $('estSelectLlm')?.value || state.llms[0] || '';
            if (!llm) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_llm', 'Selecciona un modelo de texto Ollama para escribir el guion.'));
            }

            setBusy(true);
            const msgTr = _eLang('est_status_translating', 'Traduciendo dirección al inglés con {model}...').replace('{model}', llm);
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgTr)}`, 'info', true);

            try {
                const res = await postForm({
                    action: 'estudio_traducir_direccion',
                    llm_model: llm,
                    texto
                });
                if (res.error || !res.traduccion) {
                    throw new Error(res.error || _eLang('est_err_translate_empty', 'Ollama no devolvió ninguna traducción.'));
                }
                if ($('estAccion')) $('estAccion').value = res.traduccion;
                this.onEditToma();
                setStatus(`<i class="bi bi-translate text-success"></i> ${_esc(_eLang('est_status_translated', 'Dirección traducida al inglés.'))}`, 'success', false);
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(e.message)}`, 'danger', false);
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            } finally {
                setBusy(false);
            }
        },

        onSelectModelo(silencioso = false) {
            actualizarPlaceholdersModelo();
            if (!silencioso) this.marcarCambios();
            this.onChangeModo(silencioso);
        },

        onChangeModo(silencioso = false) {
            const modo = document.querySelector('input[name="estModo"]:checked')?.value || 'nativo';
            const esVozPrimero = (modo === 'voz_primero');

            $('estWrapDuracionNativa')?.classList.toggle('d-none', esVozPrimero);
            $('estWrapLipSyncCue')?.classList.toggle('d-none', esVozPrimero);
            $('estWrapOpcionesVoz')?.classList.toggle('d-none', !esVozPrimero);
            $('estBtnGenerarVoz')?.classList.toggle('d-none', !esVozPrimero);

            const bVid = $('estBtnLanzarVideo');
            if (bVid) {
                bVid.innerHTML = esVozPrimero
                    ? `<i class="bi bi-film"></i> ${_esc(_eLang('est_btn_shoot_with_voice', '2. Rodar Vídeo con esta Voz'))}`
                    : `<i class="bi bi-play-circle-fill"></i> ${_esc(_eLang('est_btn_shoot_active', 'Rodar Toma Activa'))}`;
            }
            if (!silencioso) this.marcarCambios();
        },

        onUploadStartFrame(input) {
            const file = input?.files?.[0];
            if (!file) return;
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            const reader = new FileReader();
            reader.onload = () => {
                t.frame0_dataUrl = String(reader.result || '');
                t.frame0_file = '';
                this.marcarCambios();
                const info = $('estStartFrameInfo');
                if (info) {
                    info.textContent = _eLang('est_frame0_set', 'Frame 0 fijado: ') + file.name;
                    info.classList.remove('d-none');
                }
                $('estBtnClearFrame')?.classList.remove('d-none');
                renderizarVisorParaToma(t, false, true);
                renderizarTimeline();
            };
            reader.readAsDataURL(file);
        },

        clearStartFrame() {
            const t = tomaActiva();
            t.frame0_dataUrl = '';
            t.frame0_file = '';
            this.marcarCambios();
            if ($('estStartFrameInput')) $('estStartFrameInput').value = '';
            $('estStartFrameInfo')?.classList.add('d-none');
            $('estBtnClearFrame')?.classList.add('d-none');
            if (!t.video_file) renderizarVisorParaToma(t, false);
            renderizarTimeline();
        },

        async generarFrame0Imagen() {
            if (state.ocupado) return;
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            const personajesToma = obtenerPersonajesToma(t);
            const modImg = modeloImagenSeleccionado();

            if (!modImg) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_img_model', 'Selecciona un modelo de imagen activo de la base de datos.'));
            }

            const accion = (t.accion || '').trim();
            const partesPrompt = construirPrefijosCast(personajesToma);
            if (accion) partesPrompt.push(accion.replace(/\.+$/, ''));
            const promptFinal = partesPrompt.length ? (partesPrompt.join('. ') + '.') : '';

            if (!promptFinal) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_empty_take', 'Escribe un diálogo o una acción para rodar la toma.'));
            }

            const { width, height } = obtenerDimensionesYFps();
            const seedVal = (t.seed !== '' && t.seed !== null && t.seed !== undefined) ? String(t.seed) : '-1';

            state.cancelSolicitado = false;
            state.activePromptId = '';
            setBusy(true);
            mostrarBotonCancelar(true);
            const msgGen = _eLang('est_status_gen_f0', 'Generando Frame 0 con {model}...').replace('{model}', modImg.etiqueta);
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgGen)}`, 'info', true);

            try {
                const payload = {
                    action: 'generar_imagen',
                    async_mode: 'true',
                    selector: resolverSelectorImagen(modImg),
                    model_path: modImg.nombre_archivo,
                    prompt: promptFinal,
                    width: String(width),
                    height: String(height),
                    seed: seedVal,
                    batch_size: '1',
                    client_id: window.comfyClientId || ''
                };

                const stepsVal = ($('estSteps')?.value || '').trim();
                const cfgVal = ($('estCfg')?.value || '').trim();
                const samplerVal = ($('estSampler')?.value || '').trim();
                const schedulerVal = ($('estScheduler')?.value || '').trim();
                const negVal = ($('estNegPrompt')?.value || '').trim();

                if (stepsVal !== '') payload.steps = stepsVal;
                if (cfgVal !== '') payload.cfg = cfgVal;
                if (samplerVal !== '') payload.sampler = samplerVal;
                if (schedulerVal !== '') payload.scheduler = schedulerVal;
                if (negVal !== '') payload.negative_prompt = negVal;

                const archivosRef = obtenerRefsSeleccionadas(t);
                if (archivosRef.length > 0) {
                    const b64List = await Promise.all(
                        archivosRef.map(f => urlToRawBase64('cast/' + encodeURIComponent(f)))
                    );
                    payload.has_tray_images = 'true';
                    b64List.forEach((b64, idx) => {
                        payload['tray_image_' + (idx + 1)] = b64;
                    });
                }

                if (personajesToma.length > 0 && t.usar_loras !== false) {
                    const lorasActivas = obtenerEstadoLorasToma(t).filter(it => it.enabled);
                    const loraNames = [], loraWeights = [];
                    const rmNames = [], rmWeights = [], rmCopies = [], rmComps = [];

                    lorasActivas.forEach(it => {
                        if (it.esRefMod) {
                            const comp = String(it.component ?? 'all').trim().toLowerCase();
                            const esSoloAudio = (comp === 'audio') || /(?:^|[_\-\s/\\])audio(?:$|[_\-\s\.])/i.test(it.nombre);
                            if (esSoloAudio) return;
                            rmNames.push(it.nombre);
                            rmWeights.push(String(it.weight));
                            rmCopies.push(it.copies);
                            rmComps.push(it.component);
                        } else {
                            loraNames.push(it.nombre);
                            loraWeights.push(String(it.weight));
                        }
                    });

                    if (loraNames.length) {
                        payload['lora_names[]'] = loraNames;
                        payload['lora_strengths_high[]'] = loraWeights;
                    }
                    if (rmNames.length) {
                        payload['refmod_names[]'] = rmNames;
                        payload['refmod_strengths[]'] = rmWeights;
                        payload['refmod_copies[]'] = rmCopies;
                        payload['refmod_components[]'] = rmComps;
                        payload['refmod_retention'] = '1.0';
                    }
                }

                if (state.cancelSolicitado) throw crearErrorCancelado();

                activarLivePreview();
                const res = await postForm(payload);
                if (res.error) throw new Error(res.error);

                if (state.cancelSolicitado) {
                    if (res.prompt_id) {
                        postForm({ action: 'estudio_cancelar_render', prompt_id: res.prompt_id }).catch(() => {});
                    }
                    throw crearErrorCancelado();
                }

                let imgFile = '';
                if (res.prompt_id && res.historial_id) {
                    imgFile = await esperarTicket(res.prompt_id, res.historial_id, _eLang('est_status_render_f0', 'Renderizando Frame 0'));
                } else if (Array.isArray(res.filenames) && res.filenames.length > 0) {
                    imgFile = res.filenames[0];
                } else {
                    throw new Error(_eLang('est_err_no_img_ticket', 'ComfyUI no devolvió ticket para el Frame 0.'));
                }

                const adopt = await postForm({ action: 'estudio_adoptar_frame0', filename: imgFile });
                if (adopt.error || !adopt.filename) throw new Error(adopt.error || 'Error');

                t.frame0_file = adopt.filename;
                t.frame0_dataUrl = '';
                this.marcarCambios();

                const fInfo = $('estStartFrameInfo');
                if (fInfo) {
                    fInfo.textContent = _eLang('est_frame0_set', 'Frame 0 fijado: ') + adopt.filename;
                    fInfo.classList.remove('d-none');
                }
                $('estBtnClearFrame')?.classList.remove('d-none');
                renderizarVisorParaToma(t, false, true);
                renderizarTimeline();

                await this.guardarEscena(true);

                setStatus(
                    `<i class="bi bi-check-circle-fill text-success"></i> ${_esc(_eLang('est_status_f0_ready', 'Frame 0 generado y fijado en la toma: '))}<b>${_esc(adopt.filename)}</b>`,
                    'success',
                    false
                );
            } catch (e) {
                if (e && e.isCancelled) {
                    setStatus(`<i class="bi bi-stop-circle-fill text-warning"></i> ${_esc(_eLang('est_status_cancelled', 'Renderizado cancelado.'))}`, 'warning', false);
                    renderizarVisorParaToma(t, false);
                } else {
                    setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(e.message)}`, 'danger', false);
                    mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
                }
            } finally {
                state.activePromptId = '';
                state.pollReject = null;
                mostrarBotonCancelar(false);
                desactivarLivePreview();
                setBusy(false);
            }
        },

        async crearAnimatic() {
            if (state.ocupado) return;
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            if (!t.frame0_file && !t.frame0_dataUrl) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_need_frame0', 'Primero genera o sube un Frame 0 para esta toma.'));
            }

            const { width, height, fps } = obtenerDimensionesYFps();
            const motion = $('estAnimaticMotion')?.value || 'zoom_in';
            const durInput = ($('estAnimaticDur')?.value || '').trim();
            const durLabel = durInput || (t.audio_meta?.duration ? String(t.audio_meta.duration) : '3.5');
            const titulo = ($('estTituloEscena')?.value || '').trim() || _eLang('est_default_scene_title', 'Escena sin título');

            setBusy(true);
            const msgRun = _eLang('est_status_animatic_run', 'Creando vídeo Animatic ({dur}s @ {fps}fps) con FFmpeg...')
                .replace('{dur}', durLabel)
                .replace('{fps}', String(fps));
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgRun)}`, 'warning', true);

            try {
                const payload = {
                    action: 'estudio_animatic',
                    frame0_file: t.frame0_file || '',
                    frame0_data: t.frame0_file ? '' : (t.frame0_dataUrl || ''),
                    audio_file: t.audio_file || '',
                    motion,
                    duration: durInput,
                    width: String(width),
                    height: String(height),
                    fps: String(fps),
                    titulo
                };

                const res = await postForm(payload);
                if (res.error || !res.filename) throw new Error(res.error || 'Error');

                if (!Array.isArray(t.video_history)) t.video_history = [];
                if (!t.video_history.includes(res.filename)) t.video_history.push(res.filename);
                t.video_file = res.filename;
                this.marcarCambios();

                renderizarVisorParaToma(t, true, false);
                renderizarTimeline();

                await this.guardarEscena(true);

                setStatus(
                    `<i class="bi bi-check-circle-fill text-success"></i> ${_esc(_eLang('est_status_animatic_ok', 'Animatic completado y añadido al timeline: '))}<b>${_esc(res.filename)}</b>`,
                    'success',
                    false
                );
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(e.message)}`, 'danger', false);
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            } finally {
                setBusy(false);
            }
        },

        async extraerUltimoFrameSiguiente() {
            if (state.ocupado) return;
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            if (!t.video_file) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_need_video_cont', 'Rueda primero esta toma antes de extraer su último fotograma.'));
            }

            const nextShot = state.tomas[state.tomaIdx + 1];
            if (nextShot && String(nextShot.cast_id) !== String(t.cast_id)) {
                const seguir = await confirmarAccion(
                    _eLang('est_warn_diff_char_f0_title', 'Personaje distinto en la siguiente toma'),
                    _eLang('est_warn_diff_char_f0_txt', 'La toma siguiente es de otro personaje. Usar el último fotograma de esta toma como Frame 0 puede mezclar caras. ¿Aplicarlo igualmente?'),
                    _eLang('est_btn_apply_anyway', 'Sí, aplicar Frame 0'),
                    '#0dcaf0'
                );
                if (!seguir) return;
            }

            setBusy(true);
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(_eLang('est_msg_extracting_frame', 'Extrayendo último fotograma para continuidad...'))}`, 'info', true);

            try {
                const res = await postForm({ action: 'estudio_extraer_frame', video_file: t.video_file });
                if (res.error || !res.filename) throw new Error(res.error || 'Error');

                if (state.tomaIdx >= state.tomas.length - 1) {
                    state.tomas.push(nuevaTomaVacia(t.cast_id));
                }
                const nextIdx = state.tomaIdx + 1;
                state.tomas[nextIdx].frame0_file = res.filename;
                state.tomas[nextIdx].frame0_dataUrl = '';
                state.tomaIdx = nextIdx;
                this.marcarCambios();
                cargarTomaEnFormulario();

                const msgOk = _eLang('est_msg_cont_ok', 'Último fotograma fijado como Frame 0 de la Toma #{num}.').replace('{num}', String(nextIdx + 1));
                setStatus(`<i class="bi bi-check-circle-fill text-success"></i> ${_esc(msgOk)}`, 'success', false);
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(e.message)}`, 'danger', false);
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            } finally {
                setBusy(false);
            }
        },

        async generarSoloVoz(enCola = false) {
            if (state.ocupado && !enCola) return false;
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            const p = buscarPersonaje(t.cast_id);
            const dialogo = (t.dialogo || '').trim();
            const ttsEngine = $('estTtsEngine')?.value || 'minimax';

            if (!p) {
                if (!enCola) mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_select_cast', 'Selecciona un personaje de Cast.'));
                return false;
            }
            if (!dialogo) {
                if (!enCola) mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_empty_dialogue', 'Escribe el diálogo del personaje antes de generar la voz.'));
                return false;
            }

            const vozInfo = resolverVozCast(p.voice_file);
            if (!vozInfo.refFile && ttsEngine !== 'omnivoice') {
                if (!enCola) mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_voice', 'Este personaje no tiene voz asignada en Cast (o cambia el motor TTS a OmniVoice).'));
                return false;
            }

            state.cancelSolicitado = false;
            state.activePromptId = '';
            if (!enCola) setBusy(true);
            mostrarBotonCancelar(true);
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(_eLang('est_status_gen_voice', 'Generando voz del personaje...'))}`, 'info', true);

            try {
                const { fps } = obtenerDimensionesYFps();
                const res = await postForm({
                    action: 'generar_audio',
                    standalone: '1',
                    engine: 'tts',
                    tts_engine: ttsEngine,
                    prompt_text: dialogo,
                    ref_file: vozInfo.refFile,
                    ref_text: vozInfo.refText,
                    tts_language: $('estIdioma')?.value || 'Spanish',
                    tts_emotion: t.emocion || 'calm',
                    speed: '1.0',
                    remove_silence: '1'
                });

                if (res.error || !res.prompt_id) {
                    throw new Error(res.error || _eLang('est_err_no_audio_ticket', 'No se recibió ticket de audio.'));
                }

                if (state.cancelSolicitado) {
                    postForm({ action: 'estudio_cancelar_render', prompt_id: res.prompt_id }).catch(() => {});
                    throw crearErrorCancelado();
                }

                const audioFilename = await esperarTicket(
                    res.prompt_id,
                    res.historial_id,
                    _eLang('est_status_synth_voice', 'Sintetizando voz')
                );
                setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(_eLang('est_status_measure_audio', 'Midiendo duración exacta del audio...'))}`, 'info', 'keep');

                const med = await postForm({
                    action: 'estudio_medir_audio',
                    filename: audioFilename,
                    fps: String(fps)
                });
                if (med.error || !med.success) {
                    throw new Error(med.error || _eLang('est_err_measure_audio', 'No se pudo analizar el audio generado.'));
                }

                t.audio_file = med.filename;
                t.audio_meta = med;
                this.marcarCambios();
                renderizarVisorParaToma(t, false);

                const msgOk = _eLang('est_status_voice_ok', 'Voz lista ({dur}s). Escúchala y pulsa <b>2. Rodar Vídeo</b> cuando te convenza.')
                    .replace('{dur}', String(med.duration));
                setStatus(`<i class="bi bi-check-circle-fill text-success"></i> ${msgOk}`, 'success', false);
                return true;
            } catch (e) {
                if (e && e.isCancelled) {
                    setStatus(`<i class="bi bi-stop-circle-fill text-warning"></i> ${_esc(_eLang('est_status_cancelled', 'Renderizado cancelado.'))}`, 'warning', false);
                } else {
                    setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(_eLang('est_status_voice_err_short', 'Error al generar la voz. Revisa el aviso.'))}`, 'danger', false);
                    mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
                }
                return false;
            } finally {
                state.activePromptId = '';
                state.pollReject = null;
                if (!enCola) {
                    mostrarBotonCancelar(false);
                    setBusy(false);
                }
            }
        },

        async lanzarTomaVideo(enCola = false) {
            if (state.ocupado && !enCola) return false;
            detenerPreviewSecuencia(true);
            const t = tomaActiva();
            const p = buscarPersonaje(t.cast_id);
            const personajesToma = obtenerPersonajesToma(t);
            const mod = modeloSeleccionado();
            const modo = document.querySelector('input[name="estModo"]:checked')?.value || 'nativo';
            const dialogo = (t.dialogo || '').trim();
            const accion = (t.accion || '').trim();

            if (!p) {
                mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_select_cast', 'Selecciona un personaje de Cast.'));
                return false;
            }
            if (!mod) {
                mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_model_free', 'Selecciona un modelo activo de la base de datos.'));
                return false;
            }
            if (modo === 'voz_primero' && !t.audio_file) {
                if (enCola && dialogo) {
                    const vozOk = await this.generarSoloVoz(true);
                    if (!vozOk) return false;
                } else {
                    mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_need_voice', "En modo 'Voz primero', pulsa antes '1. Generar Voz' para aprobar el audio."));
                    return false;
                }
            }
            if (modo === 'nativo' && !dialogo && !accion && !personajesToma.some(ch => ch.trigger_prompt)) {
                mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_empty_take', 'Escribe un diálogo o una acción para rodar la toma.'));
                return false;
            }

            const { width, height, fps } = obtenerDimensionesYFps();

            const partesPrompt = construirPrefijosCast(personajesToma);
            if (accion) partesPrompt.push(accion.replace(/\.+$/, ''));
            if (modo === 'nativo' && dialogo && $('estCheckLipSyncCue')?.checked) {
                partesPrompt.push('The person on screen is visibly speaking aloud with clear natural lip movement and expressive facial animation');
            }
            const promptFinal = partesPrompt.length ? (partesPrompt.join('. ') + '.') : '';

            state.cancelSolicitado = false;
            state.activePromptId = '';
            if (!enCola) setBusy(true);
            mostrarBotonCancelar(true);
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(_eLang('est_status_prep_refs', 'Preparando referencias del personaje...'))}`, 'warning', true);

            try {
                const seedVal = (t.seed !== '' && t.seed !== null && t.seed !== undefined) ? String(t.seed) : '-1';
                const payload = {
                    action: 'generar_imagen',
                    async_mode: 'true',
                    selector: '[VIDEO]',
                    model_path: mod.nombre_archivo,
                    prompt: promptFinal,
                    width: String(width),
                    height: String(height),
                    video_aspect_ratio: `${width}x${height}`,
                    video_fps: String(fps),
                    seed: seedVal,
                    batch_size: '1',
                    client_id: window.comfyClientId || ''
                };

                const stepsVal = ($('estSteps')?.value || '').trim();
                const cfgVal = ($('estCfg')?.value || '').trim();
                const samplerVal = ($('estSampler')?.value || '').trim();
                const schedulerVal = ($('estScheduler')?.value || '').trim();
                const negVal = ($('estNegPrompt')?.value || '').trim();

                if (stepsVal !== '') payload.steps = stepsVal;
                if (cfgVal !== '') payload.cfg = cfgVal;
                if (samplerVal !== '') payload.sampler = samplerVal;
                if (schedulerVal !== '') payload.scheduler = schedulerVal;
                if (negVal !== '') payload.negative_prompt = negVal;

                if (t.frame0_dataUrl) {
                    payload.init_image = t.frame0_dataUrl;
                } else if (t.frame0_file) {
                    payload.init_image = await urlToDataUrl('estudio_frames/' + encodeURIComponent(t.frame0_file));
                }

                const archivosRef = obtenerRefsSeleccionadas(t);
                if (archivosRef.length > 0) {
                    const b64List = await Promise.all(
                        archivosRef.map(f => urlToRawBase64('cast/' + encodeURIComponent(f)))
                    );
                    payload.has_tray_images = 'true';
                    b64List.forEach((b64, idx) => {
                        payload['tray_image_' + (idx + 1)] = b64;
                    });
                }

                if (t.usar_loras !== false) {
                    const lorasActivas = obtenerEstadoLorasToma(t).filter(it => it.enabled);
                    const loraNames = [], loraWeights = [];
                    const rmNames = [], rmWeights = [], rmCopies = [], rmComps = [];

                    lorasActivas.forEach(it => {
                        if (it.esRefMod) {
                            rmNames.push(it.nombre);
                            rmWeights.push(String(it.weight));
                            rmCopies.push(it.copies);
                            rmComps.push(it.component);
                        } else {
                            loraNames.push(it.nombre);
                            loraWeights.push(String(it.weight));
                        }
                    });

                    if (loraNames.length) {
                        payload['lora_names[]'] = loraNames;
                        payload['lora_strengths_high[]'] = loraWeights;
                    }
                    if (rmNames.length) {
                        payload['refmod_names[]'] = rmNames;
                        payload['refmod_strengths[]'] = rmWeights;
                        payload['refmod_copies[]'] = rmCopies;
                        payload['refmod_components[]'] = rmComps;
                        payload['refmod_retention'] = '1.0';
                    }
                }

                const framesManual = (t.frames_custom !== '' && t.frames_custom !== null && t.frames_custom !== undefined)
                    ? parseInt(t.frames_custom, 10)
                    : 0;

                if (modo === 'nativo') {
                    payload.video_frames = String(framesManual > 0 ? framesManual : calcularFramesAuto(dialogo, t.duracion, fps));
                    const vozInfo = resolverVozCast(p.voice_file);
                    if (dialogo) {
                        payload.audio_params = JSON.stringify({
                            sync_with_video: true,
                            engine: 'tts',
                            tts_engine: $('estTtsEngine')?.value || 'minimax',
                            prompt_text: dialogo,
                            ref_file: vozInfo.refFile,
                            tts_language: $('estIdioma')?.value || 'Spanish',
                            tts_emotion: t.emocion || 'calm'
                        });
                    }
                } else {
                    if (!t.audio_meta || !t.audio_meta.audio_mp3_b64) {
                        const med = await postForm({
                            action: 'estudio_medir_audio',
                            filename: t.audio_file,
                            fps: String(fps)
                        });
                        if (med.error || !med.success) throw new Error(med.error || _eLang('est_err_measure_audio', 'No se pudo analizar el audio generado.'));
                        t.audio_meta = med;
                    }
                    const aud = t.audio_meta;
                    const framesAud = aud.frames_suggested || aud.frames_minimax || Math.ceil((aud.duration || 3) * fps);
                    payload.video_frames = String(framesManual > 0 ? framesManual : framesAud);
                    payload.audio_data = 'data:audio/mpeg;base64,' + aud.audio_mp3_b64;

                    if ($('estCheckWav2Lip')?.checked) {
                        payload.audio_params = JSON.stringify({
                            sync_with_video: false,
                            wav2lip: true
                        });
                    }
                }

                if (state.cancelSolicitado) throw crearErrorCancelado();

                const msgSend = _eLang('est_status_sending_take_dyn', 'Enviando toma ({frames}f @ {fps}fps) a ComfyUI...')
                    .replace('{frames}', payload.video_frames)
                    .replace('{fps}', String(fps));
                setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgSend)}`, 'warning', 'keep');

                activarLivePreview();
                const res = await postForm(payload);
                if (res.error) throw new Error(res.error);

                if (state.cancelSolicitado) {
                    if (res.prompt_id) {
                        postForm({ action: 'estudio_cancelar_render', prompt_id: res.prompt_id }).catch(() => {});
                    }
                    throw crearErrorCancelado();
                }

                let videoFile = '';
                if (res.prompt_id && res.historial_id) {
                    const lblShoot = _eLang('est_status_shooting_take', 'Rodando toma ({frames}f)')
                        .replace('{frames}', payload.video_frames);
                    videoFile = await esperarTicket(res.prompt_id, res.historial_id, lblShoot);
                } else if (Array.isArray(res.filenames) && res.filenames.length > 0) {
                    videoFile = res.filenames[0];
                } else {
                    throw new Error(_eLang('est_err_no_video_ticket', 'ComfyUI no devolvió ticket para la toma.'));
                }

                if (!Array.isArray(t.video_history)) t.video_history = [];
                if (!t.video_history.includes(videoFile)) t.video_history.push(videoFile);
                t.video_file = videoFile;
                this.marcarCambios();

                renderizarVisorParaToma(t, !enCola);
                renderizarTimeline();

                await this.guardarEscena(true);

                setStatus(
                    `<i class="bi bi-check-circle-fill text-success"></i> ${_esc(_eLang('est_status_take_done', 'Toma completada: '))}<b>${_esc(videoFile)}</b>`,
                    'success',
                    false
                );
                return true;
            } catch (e) {
                if (e && e.isCancelled) {
                    setStatus(`<i class="bi bi-stop-circle-fill text-warning"></i> ${_esc(_eLang('est_status_cancelled', 'Renderizado cancelado.'))}`, 'warning', false);
                    renderizarVisorParaToma(t, false);
                } else {
                    setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(_eLang('est_status_take_err_short', 'Error al rodar la toma. Revisa el aviso.'))}`, 'danger', false);
                    mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
                }
                return false;
            } finally {
                state.activePromptId = '';
                state.pollReject = null;
                desactivarLivePreview();
                if (!enCola) {
                    mostrarBotonCancelar(false);
                    setBusy(false);
                }
            }
        },

        async toggleRodarCola() {
            const btn = $('estBtnRodarCola');
            if (state.colaActiva) {
                state.colaActiva = false;
                setStatus(`<i class="bi bi-stop-circle text-warning"></i> ${_esc(_eLang('est_msg_queue_stopped', 'Cola detenida por el usuario.'))}`, 'warning', false);
                return;
            }
            if (state.ocupado) return;
            detenerPreviewSecuencia(true);

            const pendientes = state.tomas
                .map((t, i) => ({ t, i }))
                .filter(item => !item.t.video_file);

            if (!pendientes.length) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_no_pending', 'Todas las tomas ya tienen vídeo renderizado.'));
            }

            const autoF0 = !!$('estCheckAutoF0Queue')?.checked;
            state.colaActiva = true;
            setBusy(true);
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('btn-outline-warning');
                btn.classList.add('btn-danger');
                btn.innerHTML = `<i class="bi bi-stop-fill"></i> ${_esc(_eLang('est_btn_stop_queue', 'Detener Cola'))}`;
            }

            let hechas = 0;
            for (let k = 0; k < pendientes.length; k++) {
                if (!state.colaActiva) break;
                const idx = pendientes[k].i;
                const curShot = state.tomas[idx];

                if (autoF0 && idx > 0 && !curShot.frame0_file && !curShot.frame0_dataUrl) {
                    const prevShot = state.tomas[idx - 1];
                    if (prevShot && prevShot.video_file && String(prevShot.cast_id) === String(curShot.cast_id)) {
                        const msgF0 = _eLang('est_msg_queue_auto_f0', 'Cola: extrayendo Frame 0 automático para Toma #{num}...').replace('{num}', String(idx + 1));
                        setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgF0)}`, 'info', true);
                        try {
                            const fRes = await postForm({ action: 'estudio_extraer_frame', video_file: prevShot.video_file });
                            if (fRes.success && fRes.filename) {
                                curShot.frame0_file = fRes.filename;
                                curShot.frame0_dataUrl = '';
                                this.marcarCambios();
                            }
                        } catch (_) {}
                    }
                }

                state.tomaIdx = idx;
                cargarTomaEnFormulario();

                const msg = _eLang('est_msg_queue_step', 'Cola: rodando Toma #{cur} de {total}...')
                    .replace('{cur}', String(k + 1))
                    .replace('{total}', String(pendientes.length));
                setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msg)}`, 'warning', true);

                const ok = await this.lanzarTomaVideo(true);
                if (!ok) break;
                hechas++;
            }

            const detenida = !state.colaActiva;
            state.colaActiva = false;
            mostrarBotonCancelar(false);
            setBusy(false);
            if (btn) {
                btn.classList.remove('btn-danger');
                btn.classList.add('btn-outline-warning');
                btn.innerHTML = `<i class="bi bi-collection-play"></i> ${_esc(_eLang('est_btn_shoot_all', 'Rodar Pendientes'))}`;
            }

            if (!detenida && hechas > 0) {
                const msgDone = _eLang('est_msg_queue_done', 'Secuencia completada ({total} tomas procesadas).').replace('{total}', String(hechas));
                setStatus(`<i class="bi bi-check-circle-fill text-success"></i> ${_esc(msgDone)}`, 'success', false);
            }
        },

        async montarEscena() {
            if (state.ocupado) return;
            detenerPreviewSecuencia(true);
            const tomasConVideo = state.tomas.filter(t => !!t.video_file);
            if (tomasConVideo.length < 1) {
                return mostrarAlerta('warning', _eLang('est_swal_warn_title', 'Atención'), _eLang('est_warn_need_1_video', 'Necesitas al menos 1 toma renderizada para montar la escena.'));
            }

            const { width, height, fps } = obtenerDimensionesYFps();
            const titulo = ($('estTituloEscena')?.value || '').trim() || _eLang('est_default_scene_title', 'Escena sin título');

            const tomasPayload = tomasConVideo.map(t => ({
                video: t.video_file,
                trim_start: parseFloat(t.trim_start) || 0,
                trim_end: parseFloat(t.trim_end) || 0,
                dialogo: (t.dialogo || '').trim()
            }));

            setBusy(true);
            const msgAsm = _eLang('est_msg_assembling_dyn', 'Uniendo {num} tomas con FFmpeg ({fps}fps + audio sincronizado)...')
                .replace('{num}', String(tomasPayload.length))
                .replace('{fps}', String(fps));
            setStatus(`<span class="spinner-border spinner-border-sm me-2"></span>${_esc(msgAsm)}`, 'info', true);

            try {
                const payload = {
                    action: 'estudio_montar_escena',
                    tomas_json: JSON.stringify(tomasPayload),
                    width: String(width),
                    height: String(height),
                    fps: String(fps),
                    transition: $('estPpTrans')?.value || 'none',
                    trans_dur: ($('estPpTransDur')?.value || '0.4').trim(),
                    bgm_vol: ($('estPpBgmVol')?.value || '0.22').trim(),
                    bgm_ducking: $('estPpDucking')?.checked ? '1' : '0',
                    bgm_file: state.bgmUploadFile ? '' : ($('estPpBgmSelect')?.value || ''),
                    subs_mode: $('estPpSubsMode')?.value || 'none',
                    subs_size: ($('estPpSubsSize')?.value || '20').trim(),
                    titulo,
                    escena_id: String(state.escenaId || 0)
                };

                if (state.bgmUploadFile) {
                    payload.bgm_upload = state.bgmUploadFile;
                }

                const res = await postForm(payload);
                if (res.error || !res.filename) throw new Error(res.error || 'Error');

                state.videoFinal = res.filename;
                state.srtFinal = res.srt_filename || '';
                this.marcarCambios();
                actualizarBotonesEscena();
                this.verMontajeFinal();

                await this.guardarEscena(true);

                const extraSrt = state.srtFinal ? ` (+ ${_esc(state.srtFinal)})` : '';
                setStatus(
                    `<i class="bi bi-check-circle-fill text-success"></i> ${_esc(_eLang('est_msg_assemble_ok', 'Montaje final guardado en galería: '))}<b>${_esc(res.filename)}</b>${extraSrt}`,
                    'success',
                    false
                );
            } catch (e) {
                setStatus(`<i class="bi bi-x-circle-fill"></i> ${_esc(e.message)}`, 'danger', false);
                mostrarAlerta('error', _eLang('est_swal_err_title', 'Error en Estudio'), e.message);
            } finally {
                setBusy(false);
            }
        },

        verMontajeFinal() {
            if (!state.videoFinal) return;
            detenerPreviewSecuencia(true);
            state.viendoMaster = true;
            const url = 'galeria/' + state.videoFinal;

            $('estPlaceholder')?.classList.add('d-none');
            $('estPreviewImg')?.classList.add('d-none');
            $('estVersionsBar')?.classList.add('d-none');
            $('estMasterBadge')?.classList.remove('d-none');
            $('estBtnContFrame')?.classList.add('d-none');
            $('estBtnRetake')?.classList.add('d-none');

            const vp = $('estVideoPlayer');
            if (vp) {
                vp.src = url + '?t=' + Date.now();
                vp.dataset.file = state.videoFinal;
                vp.classList.remove('d-none');
                vp.load();
                if ($('modalEstudio')?.classList.contains('show')) {
                    vp.play().catch(() => {});
                }
            }
            if ($('estBtnDescargar')) {
                $('estBtnDescargar').href = url;
                $('estBtnDescargar').setAttribute('download', state.videoFinal);
            }
            const btnSrt = $('estBtnDescargarSrt');
            if (btnSrt) {
                if (state.srtFinal) {
                    btnSrt.href = 'galeria/' + state.srtFinal;
                    btnSrt.setAttribute('download', state.srtFinal);
                    btnSrt.classList.remove('d-none');
                } else {
                    btnSrt.classList.add('d-none');
                }
            }
            $('estResultActions')?.classList.remove('d-none');
            setStatus(`<i class="bi bi-collection-play-fill text-success"></i> ${_esc(_eLang('est_lbl_master_preview', 'Reproduciendo montaje final: '))}<b>${_esc(state.videoFinal)}</b>`, 'success', false);
        }
    };

    function detenerReproduccion() {
        detenerPreviewSecuencia(true);
        detenerPreviewBgm();
        ['estVideoPlayer', 'estAudioPlayer'].forEach((id) => {
            const media = $(id);
            if (media && typeof media.pause === 'function') {
                media.pause();
            }
        });
    }

    function vincularCierreModal() {
        const el = $('modalEstudio');
        if (!el || el.dataset.estCloseBound === '1') return;
        el.dataset.estCloseBound = '1';
        el.addEventListener('hide.bs.modal', detenerReproduccion);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', vincularCierreModal);
    } else {
        vincularCierreModal();
    }

    window.EstudioMVP = EstudioMVP;
    window.abrirModalEstudio = function () {
        const el = $('modalEstudio');
        if (!el) return;
        vincularCierreModal();
        const modal = bootstrap.Modal.getOrCreateInstance(el);
        modal.show();
        EstudioMVP.cargarDatos(false);
    };
})();