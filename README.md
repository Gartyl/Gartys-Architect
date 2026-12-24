<div align="center">
  <img src="banner.png" alt="Garty's Architect AI Studio" width="100%">
</div>
<br>

# 🏛️ Garty's Architect — Integrated Local AI Studio

[![Platform](https://img.shields.io/badge/Platform-Windows%2010%2F11%20(x64)-0078D6?style=for-the-badge&logo=windows)](https://github.com/Gartyl/Gartys-Architect/releases)
[![Engine](https://img.shields.io/badge/Powered%20By-FrankenPHP%20%2B%20SQLite3-777BB4?style=for-the-badge&logo=php)](https://frankenphp.dev/)
[![AI Cores](https://img.shields.io/badge/AI%20Cores-Ollama%20%2B%20ComfyUI-FF6F00?style=for-the-badge)](https://github.com/Gartyl/Gartys-Architect/wiki)
[![Edition](https://img.shields.io/badge/Edition-100%25%20Free-28A745?style=for-the-badge)](https://github.com/Gartyl/Gartys-Architect/releases)
[![Ko-fi](https://img.shields.io/badge/Support-Ko--fi-FF5E5B?style=for-the-badge&logo=ko-fi&logoColor=white)](https://ko-fi.com/bygarty)

<p align="center">
  <b>🌐 Language / Idioma:</b> &nbsp; 🇬🇧 <b>English</b> &nbsp;|&nbsp; <a href="README.es.md">🇪🇸 <b>Español</b></a>
</p>

Welcome to the official repository for **Garty's Architect**, your local desktop command center for orchestrating generative AI models. Built to bridge the gap between the raw, limitless power of **ComfyUI + Ollama** and the clean, focused experience of a professional creative studio.

**Garty's Architect** is **100% free with all features unlocked** — no license keys, no paywalls, and no telemetry. It is distributed as a **standalone, portable application** powered by an embedded **FrankenPHP** server and **SQLite3**. No Python environment conflicts, no Apache/XAMPP setups, and no Docker containers required. Just unzip, launch, and create.

> ⚠️ **Important Note:** Garty's Architect is an advanced orchestration framework and UI. It does **not** distribute, host, or bundle any AI models or checkpoints. You retain full control over your own locally hosted models.

---

## ⚡ Core Features

* 💬 **Unified Multimodal Super-Chat & RAG:** Control ComfyUI and Ollama from a single responsive dark-mode interface. Analyze PDFs/DOCX, perform high-precision OCR on images, query real-time internet data via the built-in **Sniper RAG Engine** (Wikipedia API + DuckDuckGo Lite), customize Chat Personalities, and trigger GPU renders directly using slash commands (`/img`, `/gpu`). Say goodbye to spaghetti nodes!
* 🎨 **Full Modern Image Studio:** Orchestrate classic checkpoints (**SD 1.5, SDXL**) and modern DiT/Unbundled architectures (**Flux, Flux 2/3 Klein, Chroma, Z-Image, Anima, SD 3.5, Krea-2, Qwen-Image/Edit, Hunyuan Image, HiDream, MiniMax H3 Image, Fibo 2.0**) with universal Flow Shift, Personal Presets, **ControlNet Studio**, **ADetailer**, **Inpainting/Outpainting Canvas**, **Classic Tiled Upscaling**, **Multi-Reference Tray** (up to 9 images depending on engine), and deep hot workspace reset without leaving your active model.
* 🤖 **The Auto-Architect (1-Click Semantic Routing):** Not sure which checkpoint, resolution, or CFG to use? Type your idea in plain language and hit the Magic Wand. Your local LLM reads the semantic tags of your installed models, selects the best engine, adjusts the aspect ratio, writes the technical prompt, and fires the GPU automatically.
* 🎬 **Cinematic Video Studio (T2V, I2V, V2V & Non-Blocking Queue):** Native orchestration for **Wan 2.1/2.2, LTX 2.3/2.5, Hunyuan Video 1.5, and MiniMax H3** (including **RefMods** support, automatic `.safetensors` / `.gguf` switching, and non-blocking video queuing). Features **First-Last Frame anchoring**, true motion-inertia continuity with automatic overlap trimming, **range-based V2V editing (Start/End) with Denoise, IC-LoRA, and FFmpeg reinsertion**, real video thumbnails with hover preview, and fast merge post-processing (**RIFE/FFmpeg** interpolation, speed control, and audio balancing).
* 🎥 **Character & Scene Studio (Modular Production):** Build database-backed multi-shot scenes with a timeline editor, retake history, **AI Screenwriter & Ollama translation**, and **multiple Cast characters within the same shot** with per-take reference photo and LoRA/RefMod weight controls. Switch between **Native Audio** or **Voice First + Video**, generate **Frame 0** stills and **MP4 Animatics**, monitor live WebSocket previews with instant cancel, and assemble the final cut via **FFmpeg** (start/end trim, transitions, background music with live preview & speech ducking, plus `.SRT` or burned-in subtitles).
* 🎭 **Smart Cast Profiles, Multi-Item Comparator & Culling:** Build persistent SQLite character sheets (avatar, prompt trigger, **ReActor**, up to 6 references, **LoRAs/RefMods**, and cloned voice) with engine-aware smart defaults and a quick checklist. Review batches in full-screen **Keyboard Culling Mode** (`←` / `→`, `F`, `Del`) and inspect **2 to 6 images or videos** simultaneously in the **Comparator** using **Split A/B** or **Synchronized Grid** (cursor-centered zoom up to 800% and frame-by-frame synced video playback across Workspace, History, and Gallery).
* 🔊 **Full Audio, Voice Cloning & Foley Studio:** Clone voices with **MiniMax H3 (20B)** (ultra-fast audio-only decoding + automatic FFmpeg silence trimming), **OmniVoice** (Dual-Mode: Zero-Shot Voice Design + Reference Cloning), **IndexTTS-2**, and **F5-TTS** with a Saved Voices manager. Generate video-synced sound effects with **HunyuanVideo-Foley**, music with **Stable Audio**, acoustic prompts with the **AI Music Maestro**, and lip-sync with **Wav2Lip**.
* 🧰 **Restoration, Post-Processing & Power Tools:** Built-in pipelines for **SeedVR2** (image & video restoration), **AuraSR**, **LaMa Object Remover**, **ReActor (FaceSwap)**, **IP-Adapter / Flux Redux**, **IC-Light**, **DDColor**, and **Rembg** (image & video), alongside **Batch Folder** processing, **Infinite Loop (∞)**, **XY Lab**, **Benchmarks**, **Surprise Dice**, and the integrated **Civitai Downloader**.
* 🧠 **Semantic Vector History & YAML Wildcards:** Every prompt and chat response is automatically indexed using local embeddings (`nomic-embed-text`), letting you search your history by *meaning and concept*, not just keywords. Supports inline `{a|b|c}` dynamic syntax and `.yaml` wildcard trees.
* 🔋 **Hardware Monitor, Granular Queue & Smart VRAM Protection:** Monitor GPU/VRAM/RAM live, inspect and cancel individual pending ComfyUI tickets without aborting the active render, **automatically offload Ollama to CPU/RAM whenever the GPU is busy** to prevent OOM crashes, and flush VRAM in 1 click (with per-model `keep_alive` policies). Includes an OTA GitHub Auto-Updater and safe physical deletion to the **Windows Recycle Bin**.
* 🌍 **Multilingual & 100% Private:** Native support for **English, Spanish, and Catalan** (with a live in-app translation editor). Your data, your hardware, your rules.

---

## 💻 Hardware Requirements

Since Garty's Architect communicates directly with your local AI instances, performance depends entirely on your hardware:

* **Minimum Setup (SD 1.5 / SDXL / 8B LLMs):**
  * **CPU:** Modern quad-core processor.
  * **GPU:** NVIDIA GPU with **8 GB VRAM**.
  * **RAM:** 16 GB system memory.
* **Recommended Setup (Flux / DiT / Video Generation / 14B–27B LLMs):**
  * **CPU:** Modern multi-core processor (e.g., Intel Core i7 / AMD Ryzen 7 or higher).
  * **GPU:** NVIDIA RTX series with **16 GB+ VRAM** (e.g., RTX 4060 Ti 16GB, RTX 5060 16GB, RTX 4080, RTX 3090/4090).
  * **RAM:** 32 GB+ system memory.

---

## 🛠️ Quick Start & Installation

Getting started takes less than a minute — **no manual config file editing required**:

1. Download the latest **Garty's Architect `.zip`** from the **[Releases](https://github.com/Gartyl/Gartys-Architect/releases)** tab.
2. Extract it into a non-protected folder on your drive (e.g., `C:\GartysArchitect\`). *Avoid `C:\Program Files\` so SQLite and the gallery have write permissions.*
3. Make sure **[Ollama](https://ollama.com)** (`11434`) and **ComfyUI** (`8188`) are running in the background.
4. Double-click **`GartysArchitect.exe`**. It automatically creates your local `config.php`, starts the embedded FrankenPHP server, and **opens your browser** at `http://localhost:8000` *(keep the console window open while using the app)*.
5. In the **Smart Onboarding** screen:
   * Confirm or select your **`ComfyUI/models`** folder in 1 click (common Windows, Portable, and StabilityMatrix paths are auto-detected).
   * Optionally pull the starter LLM (`Llama 3.1 8B + Nomic Embed`) and/or a starter SDXL checkpoint with a live progress bar — or skip straight in if you already have your own models.
6. *(Optional)* If you use the built-in **Civitai Downloader**, paste your Civitai API Key in `config.php` under `API_KEY`.

---

## 🧠 Prerequisites 1: The Logic Core (Ollama)

Garty's Architect is **100% model-agnostic** — register any model you already have in the Admin Panel. If you are starting from scratch, these baseline roles cover every workflow:

1. **`sys_llm` (Prompt Engineer, Storyboard Writer & Auto-Architect):** `llama3.1:8b` *(or `gemma3:12b` / `deepseek-r1:14b`)*
2. **`sys_vision` (Optical Analyst):** `granite3.2-vision` *(extracts structural tags for ControlNet/IP-Adapter)*
3. **Multimodal Chat Model:** `qwen2.5-vl:7b` *(or `gemma3:27b` — chat, coding & high-accuracy OCR)*
4. **`sys_embed` (Semantic Vector Search):** `nomic-embed-text:latest` *(274 MB — indexes history by concept)*

```powershell
ollama pull llama3.1:8b
ollama pull granite3.2-vision
ollama pull qwen2.5-vl:7b
ollama pull nomic-embed-text:latest
```

*(New users can also pull `llama3.1:8b` + `nomic-embed-text` in **1 click** directly from the Smart Onboarding screen.)*

---

## 🎨 Prerequisites 2: The Render Core (ComfyUI & FFmpeg)

### Ready out of the box (0 mandatory Custom Nodes)
Standard image generation (**SD 1.5, SDXL, Flux, and native ComfyUI DiT architectures**) works immediately with a vanilla ComfyUI installation — no extra nodes required to get your first renders running.

### Optional Custom Nodes (install only the modules you want)
Install via **ComfyUI Manager** as needed (plus **FFmpeg** on your system `PATH` for video merging, V2V reinsertion, interpolation, voice sample trimming, Animatics, and Studio post-production with transitions, ducked BGM, and subtitles):

* **Quantized Models (.gguf):** `ComfyUI-GGUF`
* **Structure, Repair & Upscaling:** `ComfyUI-Advanced-ControlNet`, `comfyui_controlnet_aux`, `ComfyUI-Impact-Pack` *(ADetailer / Inpaint)*, `ComfyUI_UltimateSDUpscale`
* **Advanced Image Editing:** `ComfyUI-Flux2KontextConditioner`, `ComfyUI-Qwen-Image-Edit`
* **Post-Processing & Style:** `ComfyUI-ReActor` *(FaceSwap)*, `ComfyUI_IPAdapter_plus`, `ComfyUI-RemoveBackground_SET` / `was-node-suite-comfyui` *(Rembg)*, `ComfyUI-IC-Light`, `ComfyUI-DDColor`, plus SeedVR2 / AuraSR / LaMa nodes if used
* **Video Packaging & Interpolation:** `ComfyUI-VideoHelperSuite` *(Required for MP4/Audio merging)*, `ComfyUI-Frame-Interpolation` *(Optional RIFE)*
* **Voice Cloning, Foley & Lip-Sync:** `ComfyUI-MiniMax-H3`, `ComfyUI-OmniVoice`, `ComfyUI-IndexTTS`, `ComfyUI-F5-TTS`, `ComfyUI-HunyuanVideo-Foley`, `ComfyUI-Wav2Lip`

---

## 📖 Official Documentation & Wiki

Every feature — from configuring Unbundled DiT/UNET models and mastering the 4 Voice Cloning engines to VRAM policies and troubleshooting — is documented in the official Wiki:

👉 **[Read the Full Technical Manual in the Official Wiki](https://github.com/Gartyl/Gartys-Architect/wiki)**

---

## 🔮 Roadmap

* **Continuous Engine Evolution:** Day-one integration of upcoming open-weights image, video, and audio architectures.
* **The Server Edition:** Dedicated multi-user release for studio networks with MySQL/MariaDB backends, role-based permissions, shared galleries, and audit logs.

---

## ☕ Support the Project

Garty's Architect is developed independently and offered **100% free** without licenses, subscriptions, or locked features. If it saves you time in your local AI workflows and you want to support ongoing development, voluntary tips are always deeply appreciated:

[![Support byGarty on Ko-fi](https://img.shields.io/badge/Support%20byGarty-Ko--fi-FF5E5B?style=for-the-badge&logo=ko-fi&logoColor=white)](https://ko-fi.com/bygarty)

---

## 🐛 Bug Reports & Feature Requests

Have an idea or found a bug? Open a ticket in **[Issues](https://github.com/Gartyl/Gartys-Architect/issues)**. Before reporting a render issue, verify in the [Troubleshooting Wiki](https://github.com/Gartyl/Gartys-Architect/wiki) that your `ComfyUI/models` path, optional Custom Nodes, and Ollama models are properly configured.