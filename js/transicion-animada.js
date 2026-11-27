/**
 * AGRO MAP - HUERTO360
 * Transición animada de pantalla mediante video
 * Reproduce el video de bienvenida/transición al navegar entre módulos.
 */
(function () {
  "use strict";

  const VIDEO_SRC = "assets/video/transicion.mp4";
  let overlayEl = null;
  let videoEl = null;
  let textEl = null;
  let isNavigating = false;

  function crearOverlay() {
    if (document.getElementById("agro-transicion-overlay")) return;

    overlayEl = document.createElement("div");
    overlayEl.id = "agro-transicion-overlay";
    overlayEl.setAttribute("aria-hidden", "true");
    overlayEl.style.cssText = `
      position: fixed;
      top: 0;
      left: 0;
      width: 100vw;
      height: 100vh;
      background: radial-gradient(circle at center, rgba(16,60,47,0.96) 0%, rgba(6,22,17,0.98) 100%);
      backdrop-filter: blur(8px);
      z-index: 9999999;
      display: none;
      align-items: center;
      justify-content: center;
      flex-direction: column;
      opacity: 0;
      transition: opacity 0.35s ease;
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    `;

    overlayEl.innerHTML = `
      <div style="
        position: relative;
        width: min(92vw, 440px);
        background: #0d281e;
        border-radius: 24px;
        box-shadow: 0 25px 70px rgba(0,0,0,0.7), 0 0 0 2px rgba(185,217,107,0.3);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        animation: agroPopIn 0.35s ease-out;
      ">
        <div style="
          display: flex;
          align-items: center;
          gap: 10px;
          padding: 12px 18px;
          background: #133e2f;
          border-bottom: 1px solid rgba(255,255,255,0.08);
        ">
          <img src="assets/img/logo.jpg" alt="Logo" style="width: 28px; height: 28px; border-radius: 50%; object-fit: contain; background: #fff; padding: 1px;">
          <strong style="color: #fff; font-size: 14px; letter-spacing: 0.5px;">AGRO MAP</strong>
          <span style="color: #b9d96b; font-size: 12px; margin-left: auto; font-weight: 600;">Cargando...</span>
        </div>

        <div style="position: relative; width: 100%; aspect-ratio: 9/16; max-height: 480px; background: #000; overflow: hidden; display: flex; align-items: center; justify-content: center;">
          <video id="agro-transicion-video" src="${VIDEO_SRC}" playsinline muted preload="auto" style="width: 100%; height: 100%; object-fit: cover;"></video>
          <div id="agro-transicion-spinner" style="position: absolute; display: none; color: #b9d96b; font-size: 13px;">Cargando video...</div>
        </div>

        <div style="
          padding: 12px 18px;
          background: #10382b;
          display: flex;
          align-items: center;
          justify-content: space-between;
          border-top: 1px solid rgba(255,255,255,0.08);
        ">
          <span id="agro-transicion-mensaje" style="color: #d6e8dc; font-size: 13px; font-weight: 500;">Abriendo página...</span>
          <button id="agro-transicion-skip" type="button" style="
            background: rgba(185,217,107,0.2);
            border: 1px solid #b9d96b;
            color: #e6f7d4;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
          ">Omitir ⏩</button>
        </div>
      </div>
    `;

    document.body.appendChild(overlayEl);

    videoEl = document.getElementById("agro-transicion-video");
    textEl = document.getElementById("agro-transicion-mensaje");
    const skipBtn = document.getElementById("agro-transicion-skip");

    skipBtn.addEventListener("click", function () {
      if (overlayEl.dataset.targetUrl) {
        window.location.href = overlayEl.dataset.targetUrl;
      }
    });
  }

  /**
   * Navega hacia una URL reproduciendo el video de transición.
   * @param {string} targetUrl URL de destino
   * @param {string} [mensaje] Mensaje explicativo a mostrar
   */
  function navegarConTransicion(targetUrl, mensaje = "Abriendo módulo...") {
    if (isNavigating) return;
    if (!targetUrl || targetUrl === "#" || targetUrl.startsWith("javascript:")) return;

    crearOverlay();
    isNavigating = true;
    overlayEl.dataset.targetUrl = targetUrl;
    if (textEl) textEl.textContent = mensaje;

    overlayEl.style.display = "flex";
    requestAnimationFrame(() => {
      overlayEl.style.opacity = "1";
    });

    let timeoutId = null;

    const finalizar = () => {
      if (timeoutId) clearTimeout(timeoutId);
      window.location.href = targetUrl;
    };

    // Respaldo de seguridad por si el video no carga o tarda más de 5.5s
    timeoutId = setTimeout(finalizar, 5500);

    if (videoEl) {
      videoEl.currentTime = 0;
      videoEl.onended = finalizar;
      videoEl.onerror = finalizar;

      const playPromise = videoEl.play();
      if (playPromise !== undefined) {
        playPromise.catch(() => {
          // Si el navegador bloquea autoplay, avanzar con un timer suave de 1.8s
          setTimeout(finalizar, 1800);
        });
      }
    } else {
      setTimeout(finalizar, 1200);
    }
  }

  // Interceptar clics en enlaces locales para activar la animación
  document.addEventListener("DOMContentLoaded", () => {
    crearOverlay();

    document.addEventListener("click", (e) => {
      const link = e.target.closest("a");
      if (!link) return;

      const href = link.getAttribute("href");
      if (!href || href.startsWith("#") || href.startsWith("javascript:") || href.startsWith("mailto:") || href.startsWith("tel:") || link.target === "_blank") {
        return;
      }

      // Si es una página interna del proyecto (.html o ruta relativa)
      if (href.endsWith(".html") || href.includes("huerto360") || href.includes("cliente") || href.includes("Agricultor") || href.includes("Jornalero") || href.includes("Trasportista") || href.includes("index")) {
        e.preventDefault();
        const texto = link.getAttribute("data-transition-msg") || `Abriendo ${link.textContent.trim().slice(0, 25)}...`;
        navegarConTransicion(href, texto);
      }
    });
  });

  // Exportar globalmente
  window.navegarConTransicion = navegarConTransicion;
})();
