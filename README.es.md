<div align="center">
  <img src="banner.png" alt="Garty's Architect AI Studio" width="100%">
</div>
<br>

# 🏛️ Garty's Architect — Estudio de IA Local Integrado

[![Platform](https://img.shields.io/badge/Plataforma-Windows%2010%2F11%20(x64)-0078D6?style=for-the-badge&logo=windows)](https://github.com/Gartyl/Gartys-Architect/releases)
[![Engine](https://img.shields.io/badge/Motor-FrankenPHP%20%2B%20SQLite3-777BB4?style=for-the-badge&logo=php)](https://frankenphp.dev/)
[![AI Cores](https://img.shields.io/badge/Núcleos%20IA-Ollama%20%2B%20ComfyUI-FF6F00?style=for-the-badge)](https://github.com/Gartyl/Gartys-Architect/wiki)
[![Edition](https://img.shields.io/badge/Edición-100%25%20Gratis-28A745?style=for-the-badge)](https://github.com/Gartyl/Gartys-Architect/releases)
[![Ko-fi](https://img.shields.io/badge/Apoyar-Ko--fi-FF5E5B?style=for-the-badge&logo=ko-fi&logoColor=white)](https://ko-fi.com/bygarty)

<p align="center">
  <b>🌐 Language / Idioma:</b> &nbsp; <a href="README.md">🇬🇧 <b>English</b></a> &nbsp;|&nbsp; 🇪🇸 <b>Español</b>
</p>

Bienvenido al repositorio oficial de **Garty's Architect**, tu centro de mando de escritorio para orquestar modelos de Inteligencia Artificial en local. Diseñado para unir la potencia bruta e ilimitada de **ComfyUI + Ollama** con la experiencia limpia, ágil y enfocada de un estudio creativo profesional.

**Garty's Architect** es **100% gratuito con todas sus funciones desbloqueadas** — sin claves de licencia, sin muros de pago y sin telemetría. Se distribuye como una **aplicación portátil y autónoma** impulsada por un servidor **FrankenPHP** embebido y **SQLite3**. Sin conflictos de entornos Python, sin instalaciones de Apache/XAMPP y sin contenedores Docker. Solo descomprimir, lanzar y crear.

> ⚠️ **Nota importante:** Garty's Architect es un orquestador avanzado e interfaz de estudio. **No** distribuye, aloja ni incluye modelos de IA ni checkpoints. Tú mantienes el control total sobre tus propios modelos locales.

---

## ⚡ Características Principales

* 💬 **Súper-Chat Multimodal Unificado y RAG:** Controla ComfyUI y Ollama desde una única interfaz en modo oscuro. Analiza documentos PDF/DOCX, realiza extracción OCR de alta precisión sobre imágenes, consulta internet en tiempo real con el motor **RAG Francotirador** (API de Wikipedia + DuckDuckGo Lite), personaliza roles de Chat y lanza renders a la GPU mediante comandos directos (`/img`, `/gpu`). ¡Despídete de los nodos espagueti!
* 🎨 **Estudio Completo de Imagen Moderna:** Orquesta checkpoints clásicos (**SD 1.5, SDXL**) y arquitecturas DiT/desmembradas modernas (**Flux, Flux 2/3 Klein, Chroma, Z-Image, Anima, SD 3.5, Krea-2, Qwen-Image/Edit, Hunyuan Image, HiDream, MiniMax H3 Image, Fibo 2.0**) con Flow Shift universal, Presets Personales, **ControlNet Studio**, **ADetailer**, **Lienzo de Inpainting/Outpainting**, **Escalado Clásico por bloques**, **Bandeja Multicarga** (hasta 9 imágenes según motor) y reinicio profundo en caliente sin cambiar de modelo.
* 🤖 **El Auto-Arquitecto (Enrutamiento Semántico en 1-Clic):** ¿No sabes qué modelo, resolución o CFG elegir? Escribe tu idea en lenguaje natural y pulsa la Varita Mágica. Tu LLM local lee las etiquetas semánticas de tus modelos instalados, selecciona el motor idóneo, ajusta la proporción, redacta el prompt técnico y dispara la GPU automáticamente.
* 🎬 **Estudio de Vídeo Cinemático (T2V, I2V, V2V y Cola Libre):** Orquestación nativa para **Wan 2.1/2.2, LTX 2.3/2.5, Hunyuan Video 1.5 y MiniMax H3** (con soporte de **RefMods**, conmutación automática `.safetensors` / `.gguf` y encolado libre sin esperar entre renders). Incluye **anclaje de fotograma inicial y final (*First-Last Frame*)**, continuidad por inercia real con auto-recorte invisible, edición **V2V por rango (Inicio/Fin) con Denoise, IC-LoRA y reinserción FFmpeg**, miniaturas reales con previsualización al pasar el ratón y fusión con post-procesado rápido (**RIFE/FFmpeg**, velocidad y mezcla de audio).
* 🎥 **Estudio de Personaje y Escenas (Producción Modular):** Gestiona escenas completas en base de datos con timeline multi-toma, historial de *retakes*, **Guionista IA y traducción con Ollama**, y **varios personajes de Cast dentro de la misma toma** con control individual de fotos de referencia y pesos de LoRA/RefMod. Alterna entre **Audio Nativo** o **Voz primero + Vídeo**, genera **Frame 0** y **Animatics MP4**, sigue el revelado en directo con cancelación instantánea y monta el máster final con **FFmpeg** (recortes, transiciones, música con preescucha y *ducking*, y subtítulos `.SRT` o incrustados).
* 🎭 **Reparto Inteligente (*Cast*), Comparador Multi-Elemento y Cribado:** Crea fichas persistentes de personaje en SQLite (avatar, *trigger*, **ReActor**, hasta 6 referencias, **LoRAs/RefMods** y voz clonada) con aplicación inteligente adaptada al motor activo. Revisa tandas con el **Modo Cribado por teclado** (`←` / `→`, `F`, `Supr`) y analiza de **2 a 6 imágenes o vídeos** a la vez con el **Comparador** en modo **Cortinilla A/B** o **Cuadrícula sincronizada** (zoom al puntero hasta 800 % y reproducción sincronizada fotograma a fotograma en panel principal, Historial y Galería).
* 🔊 **Estudio Completo de Audio, Clonación de Voz y Foley:** Clona voces con **MiniMax H3 (20B)** (decodificación ultrarrápida de solo audio + recorte automático de silencios vía FFmpeg), **OmniVoice** (Modo Dual: Diseño Zero-Shot + Clonación por referencia), **IndexTTS-2** y **F5-TTS** con gestor de Voces Guardadas. Genera efectos sonoros sincronizados con vídeo mediante **HunyuanVideo-Foley**, música con **Stable Audio**, partituras descriptivas con el **Maestro Musical IA** y sincronización labial con **Wav2Lip**.
* 🧰 **Restauración, Post-Procesado y Productividad:** Flujos integrados para **SeedVR2** (restauración de imagen y vídeo), **AuraSR**, **LaMa Object Remover**, **ReActor (FaceSwap)**, **IP-Adapter / Flux Redux**, **IC-Light**, **DDColor** y **Rembg** (imagen y vídeo), junto a procesado por **Carpeta Batch**, **Bucle Infinito (∞)**, **XY Lab**, **Benchmarks**, **Dado Sorpresa** y **Descargador integrado de Civitai**.
* 🧠 **Historial Vectorial Semántico y Wildcards YAML:** Cada prompt y respuesta del chat se indexa automáticamente mediante *embeddings* locales (`nomic-embed-text`), permitiéndote buscar en tu historial por *significado y concepto*, no solo por palabras exactas. Soporta sintaxis dinámica `{a|b|c}` y árboles de comodines `.yaml`.
* 🔋 **Monitor de Hardware, Cola Granular y Protección Inteligente de VRAM:** Supervisa GPU/VRAM/RAM en tiempo real, inspecciona y cancela tickets individuales de ComfyUI sin interrumpir el render activo, **desvía automáticamente Ollama a CPU/RAM cuando la GPU está ocupada** para evitar caídas por falta de VRAM y libera memoria en 1 clic (con políticas `keep_alive` por modelo). Incluye actualizador OTA desde GitHub y borrado físico seguro a la **Papelera de Reciclaje de Windows**.
* 🌍 **Multilingüe y 100% Privado:** Soporte nativo en **Español, Inglés y Catalán** (con editor de traducciones en vivo integrado). Tus datos, tu hardware, tus reglas.

---

## 💻 Requisitos de Hardware

Dado que Garty's Architect se comunica directamente con tus instancias locales de IA, el rendimiento depende íntegramente de tu máquina:

* **Equipo Mínimo (SD 1.5 / SDXL / LLMs de 8B):**
  * **CPU:** Procesador moderno de 4 núcleos.
  * **GPU:** Tarjeta gráfica NVIDIA con **8 GB VRAM**.
  * **RAM:** 16 GB de memoria del sistema.
* **Equipo Recomendado (Flux / DiT / Generación de Vídeo / LLMs de 14B–27B):**
  * **CPU:** Procesador multinúcleo moderno (ej. Intel Core i7 / AMD Ryzen 7 o superior).
  * **GPU:** Serie NVIDIA RTX con **16 GB+ VRAM** (ej. RTX 4060 Ti 16GB, RTX 5060 16GB, RTX 4080, RTX 3090/4090).
  * **RAM:** 32 GB+ de memoria del sistema.

---

## 🛠️ Inicio Rápido e Instalación

Ponerlo en marcha lleva menos de un minuto — **sin editar archivos de configuración a mano**:

1. Descarga el último archivo **`.zip` de Garty's Architect** desde la pestaña **[Releases](https://github.com/Gartyl/Gartys-Architect/releases)**.
2. Descomprime el contenido en una carpeta no protegida de tu disco duro (ej. `C:\GartysArchitect\`). *Evita `C:\Archivos de programa\` para garantizar permisos de escritura para SQLite y la galería.*
3. Asegúrate de tener **[Ollama](https://ollama.com)** (`11434`) y **ComfyUI** (`8188`) abiertos en segundo plano.
4. Haz doble clic en **`GartysArchitect.exe`**. Creará automáticamente tu `config.php` local, arrancará el servidor FrankenPHP embebido y **abrirá tu navegador** en `http://localhost:8000` *(mantén abierta la ventana de consola mientras uses la aplicación)*.
5. En la pantalla de **Onboarding Inteligente**:
   * Confirma o selecciona tu carpeta **`ComfyUI/models`** en 1 clic (se autodetectan rutas habituales de Windows, ComfyUI Portable y StabilityMatrix).
   * Opcionalmente descarga el LLM base (`Llama 3.1 8B + Nomic Embed`) y/o un checkpoint SDXL inicial con barra de progreso en vivo, o entra directamente si ya tienes tus propios modelos.
6. *(Opcional)* Si utilizas el **Descargador integrado de Civitai**, pega tu API Key de Civitai en `config.php` dentro de `API_KEY`.

---

## 🧠 Requisito 1: El Motor Lógico (Ollama)

Garty's Architect es **100% agnóstico respecto a los modelos**: puedes registrar cualquier modelo que ya tengas desde el Panel de Administración. Si empiezas desde cero, estos roles base cubren todos los flujos:

1. **`sys_llm` (Ingeniero de Prompts, Guionista Storyboard y Auto-Arquitecto):** `llama3.1:8b` *(o `gemma3:12b` / `deepseek-r1:14b`)*
2. **`sys_vision` (Analista Óptico):** `granite3.2-vision` *(extrae etiquetas estructurales para ControlNet/IP-Adapter)*
3. **Modelo de Chat Multimodal:** `qwen2.5-vl:7b` *(o `gemma3:27b` — chat, programación y OCR de alta precisión)*
4. **`sys_embed` (Búsqueda Vectorial Semántica):** `nomic-embed-text:latest` *(274 MB — indexa el historial por concepto)*

```powershell
ollama pull llama3.1:8b
ollama pull granite3.2-vision
ollama pull qwen2.5-vl:7b
ollama pull nomic-embed-text:latest
```

*(Los nuevos usuarios también pueden instalar `llama3.1:8b` + `nomic-embed-text` en **1 clic** directamente desde la pantalla de Onboarding Inteligente.)*

---

## 🎨 Requisito 2: El Motor Gráfico (ComfyUI y FFmpeg)

### Listo para empezar (0 Custom Nodes obligatorios)
La generación de imagen estándar (**SD 1.5, SDXL, Flux y arquitecturas DiT nativas de ComfyUI**) funciona de inmediato con una instalación limpia de ComfyUI, sin necesidad de instalar nodos extra para tus primeros renders.

### Custom Nodes opcionales (instala solo los módulos que vayas a usar)
Instálalos desde **ComfyUI Manager** según lo que necesites (junto con **FFmpeg** en el `PATH` del sistema para fusión, reinserción V2V, interpolación, recorte de muestras de voz, *Animatics* y postproducción del Estudio con transiciones, música con *ducking* y subtítulos):

* **Modelos Cuantizados (.gguf):** `ComfyUI-GGUF`
* **Control Estructural, Reparación y Escalado:** `ComfyUI-Advanced-ControlNet`, `comfyui_controlnet_aux`, `ComfyUI-Impact-Pack` *(ADetailer / Inpaint)*, `ComfyUI_UltimateSDUpscale`
* **Edición Avanzada de Imagen:** `ComfyUI-Flux2KontextConditioner`, `ComfyUI-Qwen-Image-Edit`
* **Post-Procesado y Estilo:** `ComfyUI-ReActor` *(FaceSwap)*, `ComfyUI_IPAdapter_plus`, `ComfyUI-RemoveBackground_SET` / `was-node-suite-comfyui` *(Rembg)*, `ComfyUI-IC-Light`, `ComfyUI-DDColor`, además de los nodos de SeedVR2 / AuraSR / LaMa si los utilizas
* **Empaquetado e Interpolación de Vídeo:** `ComfyUI-VideoHelperSuite` *(Obligatorio para unir MP4 y Audio)*, `ComfyUI-Frame-Interpolation` *(RIFE opcional)*
* **Clonación de Voz, Foley y Lip-Sync:** `ComfyUI-MiniMax-H3`, `ComfyUI-OmniVoice`, `ComfyUI-IndexTTS`, `ComfyUI-F5-TTS`, `ComfyUI-HunyuanVideo-Foley`, `ComfyUI-Wav2Lip`

---

## 📖 Documentación Oficial y Wiki

Cada función —desde configurar modelos DiT/UNET desmembrados y dominar los 4 motores de clonación de voz hasta políticas de VRAM y solución de problemas— está documentada en la Wiki oficial:

👉 **[Lee el Manual Técnico Completo en la Wiki Oficial](https://github.com/Gartyl/Gartys-Architect/wiki)**

---

## 🔮 Hoja de Ruta (Roadmap)

* **Evolución Continua de Motores:** Integración desde el primer día de las nuevas arquitecturas abiertas de imagen, vídeo y audio.
* **Edición Servidor (Server Edition):** Versión dedicada multiusuario pensada para redes de estudio, con soporte para MySQL/MariaDB, permisos por roles, galerías compartidas y registros de auditoría.

---

## ☕ Apoya el Proyecto

Garty's Architect se desarrolla de forma independiente y se ofrece **100% gratis** sin licencias, suscripciones ni funciones bloqueadas. Si te ahorra tiempo en tus flujos de IA local y te apetece apoyar su evolución continua, cualquier aportación voluntaria es bienvenida:

[![Apoyar a byGarty en Ko-fi](https://img.shields.io/badge/Apoyar%20a%20byGarty-Ko--fi-FF5E5B?style=for-the-badge&logo=ko-fi&logoColor=white)](https://ko-fi.com/bygarty)

---

## 🐛 Reporte de Errores y Sugerencias

¿Tienes una idea o has encontrado un bug? Abre un ticket en **[Issues](https://github.com/Gartyl/Gartys-Architect/issues)**. Antes de reportar un fallo de renderizado, verifica en la [Wiki de Solución de Problemas](https://github.com/Gartyl/Gartys-Architect/wiki) que tu ruta `ComfyUI/models`, los Custom Nodes opcionales y los modelos de Ollama estén correctamente configurados.