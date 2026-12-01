// Image-Lightbox: Klick auf Bild → Vollbild-Overlay
// Verwendung:
//   <img data-lightbox="<encoded-pfad>" src="...">
//   import { initLightbox } from '../components/lightbox.js'
//   initLightbox()  -- ein einziges Mal global

let initialized = false;

export function initLightbox() {
  if (initialized) return;
  initialized = true;

  document.addEventListener('click', e => {
    const img = e.target.closest('img[data-lightbox]');
    if (!img) return;
    const pfad = img.dataset.lightbox;
    const src = img.getAttribute('src');
    if (!src) return;
    openLightbox(src);
  });

  // Esc-Key schließt
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeLightbox();
  });
}

function openLightbox(src) {
  closeLightbox(); // sicherheitshalber alte schließen

  const overlay = document.createElement('div');
  overlay.id = 'lightbox-overlay';
  overlay.style.cssText = `
    position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:9999;
    display:flex;align-items:center;justify-content:center;
    cursor:zoom-out;animation:fadeIn .15s ease-out
  `;
  overlay.innerHTML = `
    <button id="lightbox-close" aria-label="Schließen"
      style="position:absolute;top:16px;right:16px;background:rgba(255,255,255,.15);border:none;color:#fff;font-size:28px;width:42px;height:42px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(8px)">×</button>
    <img src="${src}" style="max-width:96vw;max-height:92vh;object-fit:contain;border-radius:6px;cursor:default" id="lightbox-img">
  `;

  // Bild-Klick eat (nicht durchschlagen lassen)
  overlay.querySelector('#lightbox-img')?.addEventListener('click', e => e.stopPropagation());
  overlay.querySelector('#lightbox-close')?.addEventListener('click', closeLightbox);
  overlay.addEventListener('click', closeLightbox);

  document.body.appendChild(overlay);
  document.body.style.overflow = 'hidden';
}

function closeLightbox() {
  const old = document.getElementById('lightbox-overlay');
  if (old) old.remove();
  document.body.style.overflow = '';
}
