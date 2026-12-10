<?php
// ==============================================================================
// --- PANEL AUDIO: GENERACIÓN Y CLONACIÓN (MINIMAX H3 / INDEXTTS / OMNIVOICE / F5 / FOLEY) ---
// ==============================================================================
$modelos_minimax_audio = [];
try {
    $stmt_mm = $pdo->query("SELECT nombre_visual, nombre_archivo FROM modelos_ia WHERE activo = 1 AND LOWER(nombre_archivo) LIKE '%minimax%' AND LOWER(nombre_archivo) NOT LIKE '%image%' AND LOWER(nombre_visual) NOT LIKE '%image%' ORDER BY nombre_visual ASC");
    if ($stmt_mm) {
        $modelos_minimax_audio = $stmt_mm->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {}
?>
<div class="param-group shadow-sm border-info mb-3" id="audioBlock" style="border-color: rgba(13, 202, 240, 0.4) !important; background: rgba(13, 202, 240, 0.05);">
    <div class="d-flex justify-content-between align-items-center">
        <label class="small text-info fw-bold mb-0">
            <i class="bi bi-broadcast me-1"></i> <?= __('tit_modulo_audio') ?>
        </label>
        <div class="form-check form-switch m-0">
            <input class="form-check-input pref-track" style="cursor: pointer;" type="checkbox" id="audioToggle" onchange="toggleAudioUI()">
        </div>
    </div>

    <div id="audioUI" class="d-none mt-3 text-start">
        <!-- Navegación entre motores de audio -->
        <ul class="nav nav-pills nav-fill mb-3 gap-1" id="audioEngineTabs" role="tablist" style="font-size: 0.85rem;">
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-1 bg-dark text-info border border-info" id="tts-tab" data-bs-toggle="tab" data-bs-target="#tts-panel" type="button" role="tab">
                    <i class="bi bi-mic-fill me-1"></i> <?= __('tab_estudio_voz') ?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-1 bg-dark text-light border border-secondary" id="sfx-tab" data-bs-toggle="tab" data-bs-target="#sfx-panel" type="button" role="tab">
                    <i class="bi bi-music-note-beamed me-1"></i> <?= __('tab_stable_audio') ?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-1 bg-dark text-light border border-secondary" id="foley-tab" data-bs-toggle="tab" data-bs-target="#foley-panel" type="button" role="tab">
                    <i class="bi bi-film me-1"></i> Foley (Hunyuan)
                </button>
            </li>
        </ul>

        <div class="tab-content" id="audioTabsContent">
            <!-- PESTAÑA 1: ESTUDIO DE VOZ (Multi-Motor) -->
            <div class="tab-pane fade show active" id="tts-panel" role="tabpanel">

                <div class="mb-3 mt-1">
                    <label class="small text-info fw-bold mb-1"><i class="bi bi-mic-fill me-1"></i><?= __('opt_txt_locutar') ?? 'Texto a Locutar (Guión)' ?></label>
                    <textarea id="ttsSpeechText" class="form-control form-control-sm bg-dark text-light border-info pref-track" rows="3" placeholder="<?= __('ph_tts_speech') ?? 'Escribe aquí exactamente lo que quieres que diga la voz...' ?>"></textarea>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="small text-secondary fw-bold"><?= __('lbl_tts_engine') ?? 'Motor' ?></label>
                        <select id="ttsEngine" name="tts_engine" class="form-select form-select-sm bg-dark text-light border-info pref-track" onchange="toggleTTSOptions()">
                            <option value="minimax" selected>&#x1F31F; MiniMax H3 (Native Cloning)</option>
                            <option value="omnivoice">OmniVoice (Cloning + Zero-Shot)</option>
                            <option value="indextts"><?= __('opt_indextts') ?? 'IndexTTS-2 (Clonación)' ?></option>
                            <option value="f5"><?= __('opt_f5_tts') ?? 'F5-TTS (Legacy)' ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="small text-secondary fw-bold"><?= __('lbl_tts_language') ?? 'Idioma' ?></label>
                        <select id="ttsLanguage" name="tts_language" class="form-select form-select-sm bg-dark text-light border-info pref-track">
                            <option value="Spanish" selected><?= __('opt_lang_es') ?? 'Español' ?></option>
                            <option value="English"><?= __('opt_lang_en') ?? 'Inglés' ?></option>
                            <option value="French"><?= __('opt_lang_fr') ?? 'Francés' ?></option>
                            <option value="German"><?= __('opt_lang_de') ?? 'Alemán' ?></option>
                            <option value="Russian"><?= __('opt_lang_ru') ?? 'Ruso' ?></option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="small text-secondary fw-bold"><?= __('lbl_tts_emotion') ?? 'Emoción/Estilo' ?></label>
                        <select id="ttsEmotion" name="tts_emotion" class="form-select form-select-sm bg-dark text-light border-info pref-track">
                            <option value="calm" selected><?= __('opt_emo_calm') ?? 'Calmado' ?></option>
                            <option value="happy"><?= __('opt_emo_happy') ?? 'Feliz' ?></option>
                            <option value="sad"><?= __('opt_emo_sad') ?? 'Triste' ?></option>
                            <option value="angry"><?= __('opt_emo_angry') ?? 'Enfadado' ?></option>
                            <option value="whisper"><?= __('opt_emo_whisper') ?? 'Susurro (Omni)' ?></option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-2 d-none" id="omnivoiceOptionsBlock">
                    <div class="col-md-6">
                        <label class="small text-secondary fw-bold"><?= __('lbl_tts_gender') ?? 'Género (OmniVoice)' ?></label>
                        <select id="ttsGender" name="tts_gender" class="form-select form-select-sm bg-dark text-light border-info pref-track">
                            <option value="male" selected><?= __('opt_gender_male') ?? 'Masculino' ?></option>
                            <option value="female"><?= __('opt_gender_female') ?? 'Femenino' ?></option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="small text-secondary fw-bold"><?= __('lbl_tts_age') ?? 'Edad (OmniVoice)' ?></label>
                        <select id="ttsAge" name="tts_age" class="form-select form-select-sm bg-dark text-light border-info pref-track">
                            <option value="None" selected><?= __('opt_age_auto') ?? 'Auto' ?></option>
                            <option value="child"><?= __('opt_age_child') ?? 'Niño/a' ?></option>
                            <option value="teenager"><?= __('opt_age_teen') ?? 'Adolescente' ?></option>
                            <option value="young adult"><?= __('opt_age_young') ?? 'Joven adulto' ?></option>
                            <option value="middle-aged"><?= __('opt_age_middle') ?? 'Mediana edad' ?></option>
                            <option value="elderly"><?= __('opt_age_elderly') ?? 'Anciano/a' ?></option>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-2 d-none" id="minimaxOptionsBlock">
                    <div class="col-md-12">
                        <label class="small text-info fw-bold"><i class="bi bi-cpu me-1"></i> <?= __('lbl_tts_minimax_model') ?? 'Modelo MiniMax H3' ?></label>
                        <select id="ttsMinimaxModel" name="tts_minimax_model" class="form-select form-select-sm bg-dark text-light border-info pref-track">
                            <?php if (empty($modelos_minimax_audio)): ?>
                                <option value=""><?= __('opt_no_minimax') ?? '-- Registra un modelo MiniMax en el Gestor --' ?></option>
                            <?php else: ?>
                                <?php
                                $preselected = false;
                                foreach ($modelos_minimax_audio as $mm):
                                    $is_ref = (!$preselected && stripos($mm['nombre_archivo'], 'ref') !== false);
                                    if ($is_ref) $preselected = true;
                                ?>
                                    <option value="<?= htmlspecialchars($mm['nombre_archivo'], ENT_QUOTES, 'UTF-8') ?>" <?= $is_ref ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($mm['nombre_visual'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($mm['nombre_archivo'], ENT_QUOTES, 'UTF-8') ?>)
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

                <div id="cloneOptionsBlock" class="mb-3 p-2 border border-secondary rounded shadow-sm" style="background: rgba(0,0,0,0.2);">
                    <label class="small text-info fw-bold mb-2"><i class="bi bi-person-lines-fill"></i> <?= __('lbl_voces_guardadas') ?></label>
                    <div class="d-flex mb-2">
                        <select class="form-select form-select-sm bg-dark text-light border-info me-1" id="ttsSavedVoices" onchange="if(typeof handleSavedVoiceSelection === 'function') handleSavedVoiceSelection()">
                            <option value=""><?= __('opt_voz_temporal') ?></option>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-info" onclick="if(typeof toggleSaveVoiceForm === 'function') toggleSaveVoiceForm()" title="<?= __('btn_save_voice_title') ?>">
                            <i class="bi bi-floppy"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger d-none ms-1" id="btnDeleteSavedVoice" onclick="if(typeof eliminarVozGuardada === 'function') eliminarVozGuardada()" title="<?= __('btn_delete_voice_title') ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>

                    <!-- Formulario para guardar nueva voz (Oculto por defecto) -->
                    <div id="saveVoiceFormContainer" class="d-none mt-2 p-2 border border-info rounded" style="background: rgba(13, 202, 240, 0.1);">
                        <label class="small text-info fw-bold"><?= __('lbl_new_voice_name') ?></label>
                        <div class="d-flex mt-1">
                            <input type="text" id="newVoiceName" class="form-control form-control-sm bg-dark text-light border-secondary me-2" placeholder="<?= __('ph_new_voice_name') ?>">
                            <button type="button" class="btn btn-sm btn-success text-nowrap" id="btnSaveVoiceModel" onclick="if(typeof guardarModeloVoz === 'function') guardarModeloVoz()">
                                <i class="bi bi-check-lg"></i> <?= __('btn_guardar') ?>
                            </button>
                        </div>
                    </div>

                    <!-- Subida manual / temporal -->
                    <div id="ttsUploadWrapper" class="mt-2 pt-2 border-top border-secondary">
                        <div class="mb-2">
                            <label class="small text-secondary fw-bold"><?= __('lbl_audio_ref_file') ?></label>
                            <button type="button" class="btn btn-sm btn-outline-info w-100 mb-1" onclick="document.getElementById('audioRefInput').click()">
                                <i class="bi bi-file-earmark-music"></i> <?= __('btn_subir_audio_ref') ?>
                            </button>
                            <input type="file" id="audioRefInput" accept="audio/*" class="d-none" onchange="if(typeof handleAudioRefUpload === 'function') handleAudioRefUpload(this)">
                            <small id="audioRefName" class="text-info d-block text-truncate" style="max-width: 100%;"></small>
                        </div>
                        <div class="mb-1">
                            <label class="small text-secondary fw-bold"><?= __('lbl_audio_ref_text') ?></label>
                            <input type="text" class="form-control form-control-sm bg-dark text-light border-info pref-track" id="audioRefText" placeholder="<?= __('ph_audio_ref_text') ?>">
                        </div>
                    </div>
                </div>

                <div class="row g-2 d-none" id="f5OptionsBlock">
                    <div class="col-md-6">
                        <label class="text-secondary small fw-bold"><?= __('lbl_tts_speed') ?? 'Velocidad' ?>: <span id="ttsSpeedLabel" class="text-light">1.0</span></label>
                        <input type="range" class="form-range pref-track" id="ttsSpeed" min="0.5" max="1.5" step="0.05" value="1.0" oninput="document.getElementById('ttsSpeedLabel').innerText = this.value;">
                    </div>
                    <div class="col-md-6 d-flex align-items-end mb-1">
                        <div class="form-check form-switch">
                            <input class="form-check-input pref-track" type="checkbox" id="ttsRemoveSilence" checked>
                            <label class="form-check-label small text-secondary" for="ttsRemoveSilence"><?= __('lbl_remove_silence') ?? 'Quitar silencios' ?></label>
                        </div>
                    </div>
                </div>

                <script>
                    function toggleTTSOptions() {
                        const engine = document.getElementById('ttsEngine')?.value || 'minimax';
                        const cloneBlock = document.getElementById('cloneOptionsBlock');
                        const omniBlock = document.getElementById('omnivoiceOptionsBlock');
                        const f5Block = document.getElementById('f5OptionsBlock');
                        const mmBlock = document.getElementById('minimaxOptionsBlock');

                        if (cloneBlock) cloneBlock.classList.remove('d-none');
                        if (mmBlock) mmBlock.classList.toggle('d-none', engine !== 'minimax');
                        if (omniBlock) omniBlock.classList.toggle('d-none', engine !== 'omnivoice');
                        if (f5Block) f5Block.classList.toggle('d-none', engine !== 'f5');
                    }

                    document.addEventListener('DOMContentLoaded', () => {
                        setTimeout(() => {
                            toggleTTSOptions();
                            const spd = document.getElementById('ttsSpeed');
                            const spdLbl = document.getElementById('ttsSpeedLabel');
                            if (spd && spdLbl) spdLbl.innerText = spd.value;

                            const sec = document.getElementById('sfxSeconds');
                            const secLbl = document.getElementById('sfxSecondsLabel');
                            if (sec && secLbl) secLbl.innerText = sec.value;

                            const stp = document.getElementById('sfxSteps');
                            const stpLbl = document.getElementById('sfxStepsLabel');
                            if (stp && stpLbl) stpLbl.innerText = stp.value;

                            const fol = document.getElementById('foleySteps');
                            const folLbl = document.getElementById('foleyStepsLabel');
                            if (fol && folLbl) folLbl.innerText = fol.value;
                        }, 120);
                    });
                </script>
            </div>

            <!-- PESTAÑA 2: STABLE AUDIO (SFX y Música ambiental) -->
            <div class="tab-pane fade" id="sfx-panel" role="tabpanel">
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="small text-secondary fw-bold mb-0"><?= __('lbl_sfx_prompt') ?></label>
                        <button type="button" class="btn btn-sm btn-outline-info py-0 px-2" style="font-size: 0.75rem;" id="btnExpandSfxPrompt" onclick="optimizarPromptMusicalIA()" title="<?= __('tit_sfx_ai_helper') ?? 'Convertir idea simple en prompt musical técnico (Inglés)' ?>">
                            <i class="bi bi-stars"></i> <?= __('btn_sfx_ai_helper') ?? 'Maestro Musical IA' ?>
                        </button>
                    </div>
                    <textarea class="form-control form-control-sm bg-dark text-light border-info pref-track" id="sfxPrompt" rows="2" placeholder="<?= __('ph_sfx_prompt') ?>"></textarea>
                </div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="text-secondary small fw-bold"><?= __('lbl_sfx_seconds') ?>: <span id="sfxSecondsLabel" class="text-light">5.0</span>s</label>
                        <input type="range" class="form-range pref-track" id="sfxSeconds" min="1.0" max="45.0" step="0.5" value="5.0" oninput="document.getElementById('sfxSecondsLabel').innerText = this.value;">
                    </div>
                    <div class="col-md-6">
                        <label class="text-secondary small fw-bold"><?= __('lbl_sfx_steps') ?>: <span id="sfxStepsLabel" class="text-light">100</span></label>
                        <input type="range" class="form-range pref-track" id="sfxSteps" name="sfx_steps" min="50" max="200" step="1" value="100" oninput="document.getElementById('sfxStepsLabel').innerText = this.value;">
                    </div>
                </div>
            </div>

            <!-- PESTAÑA 3: HUNYUAN FOLEY (Vídeo a Audio) -->
            <div class="tab-pane fade" id="foley-panel" role="tabpanel">
                <div class="mb-2 mt-1">
                    <label class="small text-info fw-bold mb-1"><?= __('lbl_foley_prompt') ?? 'Prompt Ambiental (Opcional)' ?></label>
                    <textarea class="form-control form-control-sm bg-dark text-light border-info pref-track" id="foleyPrompt" rows="2" placeholder="<?= __('ph_foley_prompt') ?? 'Ej: Pasos crujiendo sobre hojas secas, viento suave...' ?>"></textarea>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-12">
                        <label class="text-secondary small fw-bold"><?= __('lbl_foley_steps') ?? 'Pasos (Steps)' ?>: <span id="foleyStepsLabel" class="text-light">50</span></label>
                        <input type="range" class="form-range pref-track" id="foleySteps" min="10" max="100" step="1" value="50" oninput="document.getElementById('foleyStepsLabel').innerText = this.value;">
                    </div>
                </div>

                <div class="p-2 mb-3 bg-dark text-info border border-info rounded shadow-sm d-flex align-items-center" style="--bs-bg-opacity: .5; font-size: 0.9em;">
                    <i class="bi bi-info-circle-fill me-1"></i> <?= __('msg_foley_info') ?? 'Foley generará el sonido basándose en el vídeo que hayas cargado en el visor principal.' ?>
                </div>
            </div>
        </div>

        <!-- Opciones transversales: Sincronización y Efectos de Vídeo -->
        <div class="mt-3 pt-2 border-top border-info d-flex justify-content-between align-items-center">
            <div>
                <div class="form-check form-switch m-0 mb-2">
                    <input class="form-check-input pref-track" type="checkbox" id="syncAudioVideo" checked>
                    <label class="form-check-label small text-info fw-bold" for="syncAudioVideo">
                        <i class="bi bi-film me-1"></i> <?= __('lbl_sync_video_vhs') ?? 'Sincronizar Audio/Vídeo' ?>
                    </label>
                </div>
                <div class="form-check form-switch m-0">
                    <input class="form-check-input pref-track" type="checkbox" id="wav2lipToggle">
                    <label class="form-check-label small text-warning fw-bold" for="wav2lipToggle">
                        <i class="bi bi-person-video me-1"></i> <?= __('lbl_sync_wav2lip') ?? 'Sincronizar Labios (Wav2Lip)' ?>
                    </label>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger d-none" id="btnClearAudio" onclick="clearAudioModule()"><i class="bi bi-trash"></i></button>
        </div>

        <!-- Reproductor oculto -->
        <div id="audioPreviewContainer" class="d-none mt-2 text-center">
            <audio id="audioPlayer" controls class="w-100 mt-1" style="height: 35px;"></audio>
        </div>
    </div>
</div>