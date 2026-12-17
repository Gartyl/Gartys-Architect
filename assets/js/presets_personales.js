// ==============================================================================
// --- PRESETS_PERSONALES.JS: GESTIÓN DE PRESETS PROPIOS (API) ---
// ==============================================================================

let personalPresetsData = {};

// 1. Cargar la lista al inicio
async function loadPersonalPresetsList() {
    try {
        const response = await fetch('/modulos/api_presets.php');
        personalPresetsData = await response.json();
        const selector = document.getElementById('personalPresetSelector');
        
        if (selector) {
            selector.innerHTML = `<option value="">${GartyLang.opt_select_preset}</option>`;
            
            for (const [name, config] of Object.entries(personalPresetsData)) {
                const opt = document.createElement('option');
                opt.value = name;
                opt.textContent = name;
                selector.appendChild(opt);
            }
        }
        if (typeof window.syncPersonalPresetCombobox === 'function') {
            window.syncPersonalPresetCombobox();
        }
    } catch (error) {
        console.error(GartyLang.log_err_load_presets, error);
        const selector = document.getElementById('personalPresetSelector');
        if (selector) selector.innerHTML = `<option value="">${GartyLang.opt_err_load}</option>`;
    }
}

// 2. Guardar preset actual
async function savePersonalPreset() {
    const presetActual = document.getElementById('personalPresetSelector')?.value?.trim() || '';

    const { value: presetName } = await SwalDark.fire({
        title: `<i class="bi bi-floppy text-success"></i> ${GartyLang.swal_save_preset_title}`,
        text: GartyLang.swal_save_preset_text,
        input: 'text',
        inputValue: presetActual,
        inputPlaceholder: GartyLang.swal_save_preset_ph,
        showCancelButton: true,
        confirmButtonText: GartyLang.btn_guardar,
        cancelButtonText: GartyLang.btn_cancelar,
        didOpen: (popup) => {
            const inp = popup.querySelector('.swal2-input');
            if (inp && inp.value) inp.select();
        },
        inputValidator: (value) => {
            if (!value || value.trim() === "") {
                return GartyLang.swal_save_preset_val;
            }
        }
    });

    if (!presetName) return;

    const nombreLimpio = presetName.trim();
    const existente = Object.keys(personalPresetsData || {}).find(
        k => k.toLowerCase() === nombreLimpio.toLowerCase()
    );

    if (existente) {
        const confirmOverwrite = await SwalDark.fire({
            icon: 'warning',
            title: GartyLang.swal_overwrite_preset_title || '¿Sobrescribir preset?',
            text: (GartyLang.swal_overwrite_preset_text || "Ya existe un preset llamado '{name}'. ¿Quieres reemplazarlo con la configuración actual?").replace('{name}', existente),
            showCancelButton: true,
            confirmButtonColor: '#d39e00',
            cancelButtonColor: '#495057',
            confirmButtonText: `<i class="bi bi-floppy me-1"></i>${GartyLang.btn_sobrescribir || 'Sobrescribir'}`,
            cancelButtonText: GartyLang.btn_cancelar || 'Cancelar'
        });
        if (!confirmOverwrite.isConfirmed) return;
    }

    const nombreFinal = existente || nombreLimpio;

    // Recopilar LoRAs
    const loras = [];
    document.querySelectorAll('#lorasWrapper .row').forEach(row => {
        const sel = row.querySelector('.lora-select') || row.querySelector('.lora-selector');
        const weight = row.querySelector('.lora-weight') || row.querySelector('.lora-strength-high');
        if (sel && weight && sel.value !== "") {
            loras.push({ name: sel.value, weight: weight.value });
        }
    });
	
	const refmods = [];
	if (document.getElementById('refmodToggle')?.checked) {
		  document.querySelectorAll('.refmod-row').forEach(row => {
			  const name = row.querySelector('.refmod-selector')?.value;
		  if (name) {
			  refmods.push({
				  name: name,
				  strength: row.querySelector('.refmod-strength')?.value || '1.0',
				  copies: row.querySelector('.refmod-copies')?.value || '1',
				  components: row.querySelector('.refmod-components')?.value || 'All'
			  });
		  }
		  });
	}

    const posContentEl = document.getElementById('posContent');
    const negContentEl = document.getElementById('negContent');
    const posPrompt = posContentEl ? posContentEl.innerText.trim() : '';
    const negPrompt = negContentEl ? negContentEl.innerText.trim() : '';

    const catActual = document.getElementById('selector') ? document.getElementById('selector').value : '';
    let width = 1024, height = 1024;
    const wEl = document.getElementById(catActual === '[VIDEO]' ? 'vidWidth' : 'imgWidth');
    const hEl = document.getElementById(catActual === '[VIDEO]' ? 'vidHeight' : 'imgHeight');
    if (wEl && hEl && parseInt(wEl.value) > 0 && parseInt(hEl.value) > 0) {
        width = parseInt(wEl.value);
        height = parseInt(hEl.value);
    } else {
        const aspectEl = document.getElementById('aspectRatio');
        if (aspectEl && aspectEl.value) {
            const parts = aspectEl.value.split('x');
            if (parts.length === 2) {
                width = parseInt(parts[0]);
                height = parseInt(parts[1]);
            }
        }
    }

    // --- AÑADIMOS LA CATEGORÍA A LA FOTOGRAFÍA ---
    const config = {
        descripcion: document.getElementById('descripcion') ? document.getElementById('descripcion').value.trim() : '', // <-- AÑADIDO: Capturamos la idea inicial
        categoria: document.getElementById('selector') ? document.getElementById('selector').value : '',
        prompt: posPrompt,
        prompt_negativo: negPrompt,
        modelo: document.getElementById('modelSelector') ? document.getElementById('modelSelector').value : '',
        width: width,
        height: height,
        formato: document.getElementById('imageFormatInput') ? document.getElementById('imageFormatInput').value : 'png',
        steps: document.getElementById('stepsInput') ? document.getElementById('stepsInput').value : 30,
        cfg: document.getElementById('cfgInput') ? document.getElementById('cfgInput').value : 5.0,
        sampler: document.getElementById('samplerInput') ? document.getElementById('samplerInput').value : 'euler',
        scheduler: document.getElementById('schedulerInput') ? document.getElementById('schedulerInput').value : 'beta',
        seed: document.getElementById('seedInput') ? document.getElementById('seedInput').value : -1,
        flow_shift: document.getElementById('shiftInput') ? document.getElementById('shiftInput').value : '',
        loras: loras,
        estilos: Array.isArray(window.estilosSeleccionados) ? [...window.estilosSeleccionados] : [],
        refmod_retention: document.getElementById('refmodRetention')?.value || '1.0',
        refmods: refmods
    };

    try {
        const response = await fetch('/modulos/api_presets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save', name: nombreFinal, config: config })
        });
        const result = await response.json();

        if (result.status === 'ok') {
            await loadPersonalPresetsList();
            const sel = document.getElementById('personalPresetSelector');
            if (sel) {
                sel.value = nombreFinal;
                if (typeof window.syncPersonalPresetCombobox === 'function') {
                    window.syncPersonalPresetCombobox();
                }
            }
            SwalDark.fire({
                title: GartyLang.swal_saved,
                text: `${GartyLang.swal_preset_ready1} '${nombreFinal}' ${GartyLang.swal_preset_ready2}`,
                icon: 'success',
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            throw new Error(result.message || 'Error guardando en BD');
        }
    } catch (error) {
        console.error(error);
        SwalDark.fire({ icon: 'error', title: GartyLang.swal_err_title, text: GartyLang.swal_err_save_preset });
    }
}

// 3. Cargar y aplicar preset
function loadPersonalPreset() {
    const selector = document.getElementById('personalPresetSelector');
    const presetName = selector.value;
    
    if (!presetName || !personalPresetsData[presetName]) {
        SwalDark.fire({
            icon: 'info',
            title: GartyLang.avis_atencio,
            text: GartyLang.swal_preset_must_select,
            confirmButtonText: GartyLang.btn_entendido
        });
        return;
    }

    const config = personalPresetsData[presetName];

    // --- CAMBIO DE CATEGORÍA ---
    const currentCategory = document.getElementById('selector') ? document.getElementById('selector').value : '';
    const targetCategory = config.categoria || currentCategory;

    if (targetCategory && targetCategory !== currentCategory) {
        const mainSelector = document.getElementById('selector');
        if (mainSelector) {
            mainSelector.value = targetCategory;
            mainSelector.dispatchEvent(new Event('change'));
        }
    }

    // Esperamos 300ms a que el borrón haya limpiado y renderizado los HTML correctos, y luego rellenamos:
    setTimeout(() => {
        const posContentEl = document.getElementById('posContent');
        const negContentEl = document.getElementById('negContent');
        const descInput = document.getElementById('descripcion'); 
        
        // Detectamos si el usuario tiene el Modo Directo encendido
        const isDirectMode = document.getElementById('modoDirectoToggle') && document.getElementById('modoDirectoToggle').checked;
        
        // Volcamos la descripción en la caja si el preset la guardó
        if (descInput && config.descripcion) {
            descInput.value = config.descripcion;
        } else if (descInput) {
            descInput.value = ""; 
        }

        if (posContentEl && config.prompt) {
            posContentEl.innerText = config.prompt;
            document.getElementById('promptArea').classList.remove('d-none');
            document.getElementById('results').classList.remove('d-none');
            
            const arqActArea = document.getElementById('arquitectoActionArea');
            // ESCUDO: Solo mostramos el botón gigante si NO estamos en Modo Directo
            if (arqActArea && !isDirectMode) {
                arqActArea.classList.remove('d-none');
            }
        }
        
        if (negContentEl && config.prompt_negativo) {
            negContentEl.innerText = config.prompt_negativo;
            document.getElementById('negativeArea').classList.remove('d-none');
            
            const negToggle = document.getElementById('manualNegativeToggle');
            if(negToggle) {
                negToggle.checked = true;
                document.getElementById('manualNegativeToggleContainer').classList.remove('d-none');
            }
        }

        const modSel = document.getElementById('modelSelector');
      if (modSel && config.modelo) {
          let modelExists = Array.from(modSel.options).some(opt => !opt.disabled && opt.value === config.modelo);
          if (modelExists) modSel.value = config.modelo;
      }
      if (typeof window.actualizarUxHerramientasDiT === 'function') window.actualizarUxHerramientasDiT();

        if (config.width && config.height) {
          const aspectStr = `${config.width}x${config.height}`;
          const aspectEl = document.getElementById('aspectRatio');
          if (targetCategory === '[VIDEO]') {
              if (document.getElementById('vidWidth')) document.getElementById('vidWidth').value = config.width;
              if (document.getElementById('vidHeight')) document.getElementById('vidHeight').value = config.height;
          } else if (aspectEl && Array.from(aspectEl.options).some(opt => opt.value === aspectStr)) {
              aspectEl.value = aspectStr;
              if (typeof sincRes === 'function') sincRes();
          } else {
              if (document.getElementById('imgWidth')) document.getElementById('imgWidth').value = config.width;
              if (document.getElementById('imgHeight')) document.getElementById('imgHeight').value = config.height;
              if (typeof window.desmarcarProp === 'function') window.desmarcarProp();
          }
      }

        if (config.steps) document.getElementById('stepsInput').value = config.steps;
        if (config.cfg) document.getElementById('cfgInput').value = config.cfg;
        if (config.sampler) document.getElementById('samplerInput').value = config.sampler;
        if (config.scheduler) document.getElementById('schedulerInput').value = config.scheduler;
        if (config.seed !== undefined) document.getElementById('seedInput').value = config.seed;
        const shiftEl = document.getElementById('shiftInput');
        if (shiftEl && config.flow_shift !== undefined && config.flow_shift !== 'Auto') {
            shiftEl.value = config.flow_shift;
        }
        if (config.formato) {
            const formatSel = document.getElementById('imageFormatInput');
            if (formatSel) formatSel.value = String(config.formato).toLowerCase();
        }

        const lorasWrapper = document.getElementById('lorasWrapper');
        if (lorasWrapper) {
            lorasWrapper.innerHTML = ''; 
            if (config.loras && config.loras.length > 0) {
                config.loras.forEach(lora => {
                    if(typeof addLoraRow === 'function') addLoraRow(); 
                    const rows = lorasWrapper.querySelectorAll('.row');
                    const lastRow = rows[rows.length - 1]; 
                    if (lastRow) {
                        const sel = lastRow.querySelector('.lora-select') || lastRow.querySelector('.lora-selector');
                        const weight = lastRow.querySelector('.lora-weight') || lastRow.querySelector('.lora-strength-high');
                        const weightL = lastRow.querySelector('.lora-strength-low');
                        
                        if (sel && lora.name) sel.value = lora.name;
                        if (weight && lora.weight) {
                            weight.value = lora.weight;
                            if (weightL) weightL.value = lora.weight; 
                        }
                    }
                });
            }
        }
		
		if (typeof syncRefModsWithSelectedModel === 'function') syncRefModsWithSelectedModel();
		  const rmWrapper = document.getElementById('refmodsWrapper');
		  const rmToggle = document.getElementById('refmodToggle');
		  const rmUI = document.getElementById('refmodUI');
		  if (rmWrapper && rmToggle && rmUI) {
			  rmWrapper.innerHTML = '';
			  if (config.refmod_retention !== undefined && document.getElementById('refmodRetention')) {
				  document.getElementById('refmodRetention').value = config.refmod_retention;
			  }
			  if (config.refmods && config.refmods.length > 0) {
				  rmToggle.checked = true;
				  rmUI.classList.remove('d-none');
				  config.refmods.forEach(rm => addRefModRow(rm));
			  } else {
				  rmToggle.checked = false;
				  rmUI.classList.add('d-none');
			  }
		}

        if (typeof window.aplicarEstilosDesdePreset === 'function') {
            window.aplicarEstilosDesdePreset(Array.isArray(config.estilos) ? config.estilos : []);
        }

        const engineUI = document.getElementById('engineUI');
        const engineToggle = document.getElementById('engineToggle');
        if(engineUI && engineToggle) { engineToggle.checked = true; engineUI.classList.remove('d-none'); }
        
        const loraUI = document.getElementById('loraUI');
        const loraToggle = document.getElementById('loraToggle');
        if(loraUI && loraToggle && config.loras && config.loras.length > 0) { 
             loraToggle.checked = true; loraUI.classList.remove('d-none'); 
        }

        if (typeof savePreferences === 'function') savePreferences();
        
        SwalDark.fire({
            toast: true, position: 'top-end', icon: 'success',
            title: GartyLang.swal_preset_applied,
            showConfirmButton: false, timer: 1500, timerProgressBar: true
        });

    }, 300);
}

// 3b. Renombrar preset
async function renamePersonalPreset() {
    const selector = document.getElementById('personalPresetSelector');
    const oldName = selector ? selector.value.trim() : '';

    if (!oldName || !personalPresetsData[oldName]) {
        SwalDark.fire({
            icon: 'info',
            title: GartyLang.avis_atencio,
            text: GartyLang.swal_preset_must_select,
            confirmButtonText: GartyLang.btn_entendido
        });
        return;
    }

    const { value: newNameRaw } = await SwalDark.fire({
        title: `<i class="bi bi-pencil text-info"></i> ${GartyLang.swal_rename_preset_title || 'Renombrar preset'}`,
        input: 'text',
        inputValue: oldName,
        inputPlaceholder: GartyLang.swal_save_preset_ph,
        showCancelButton: true,
        confirmButtonText: GartyLang.btn_renombrar || 'Renombrar',
        cancelButtonText: GartyLang.btn_cancelar,
        didOpen: (popup) => {
            const inp = popup.querySelector('.swal2-input');
            if (inp && inp.value) inp.select();
        },
        inputValidator: (value) => {
            const clean = (value || '').trim();
            if (!clean) return GartyLang.swal_save_preset_val;
            const dup = Object.keys(personalPresetsData || {}).find(
                k => k !== oldName && k.toLowerCase() === clean.toLowerCase()
            );
            if (dup) {
                return (GartyLang.swal_rename_preset_dup || "Ya existe otro preset llamado '{name}'.").replace('{name}', dup);
            }
        }
    });

    if (!newNameRaw) return;
    const newName = newNameRaw.trim();
    if (newName === oldName) return;

    try {
        const response = await fetch('/modulos/api_presets.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'rename', old_name: oldName, new_name: newName })
        });
        const res = await response.json();

        if (res.status === 'ok') {
            await loadPersonalPresetsList();
            const sel = document.getElementById('personalPresetSelector');
            if (sel) {
                sel.value = newName;
                if (typeof window.syncPersonalPresetCombobox === 'function') {
                    window.syncPersonalPresetCombobox();
                }
            }
            SwalDark.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: GartyLang.swal_preset_renamed || 'Preset renombrado',
                showConfirmButton: false,
                timer: 1500,
                timerProgressBar: true
            });
        } else {
            throw new Error(res.message || 'Error renombrando preset');
        }
    } catch (error) {
        console.error(error);
        SwalDark.fire({
            icon: 'error',
            title: GartyLang.swal_err_title,
            text: error.message || 'Error renombrando preset'
        });
    }
}

// 4. Borrar preset
async function deletePersonalPreset() {
    const selector = document.getElementById('personalPresetSelector');
    const presetName = selector.value;
    if (!presetName) return;

    const result = await SwalDark.fire({
        title: GartyLang.swal_are_u_sure,
        html: `${GartyLang.swal_del_preset_html1} '${presetName}' ${GartyLang.swal_del_preset_html2}`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#495057',
        confirmButtonText: `<i class="bi bi-trash"></i> ${GartyLang.btn_siborrar}`,
        cancelButtonText: GartyLang.btn_cancelar
    });

    if (result.isConfirmed) {
        try {
            const response = await fetch('/modulos/api_presets.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', name: presetName })
            });
            const res = await response.json();
            
            if (res.status === 'ok') {
                loadPersonalPresetsList();
                SwalDark.fire({
                    title: GartyLang.swal_deleted,
                    text: GartyLang.swal_preset_vanished,
                    icon: 'success',
                    timer: 1500,
                    showConfirmButton: false
                });
            }
        } catch (error) {
            console.error(GartyLang.log_err_del_preset, error);
        }
    }
}

// 5. Cargar la lista automáticamente al arrancar
document.addEventListener('DOMContentLoaded', loadPersonalPresetsList);