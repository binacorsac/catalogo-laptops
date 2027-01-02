/* FICHA PARA COMPARTIR: foto + descripción + N° de parte + código + precio en una sola imagen.
   El cliente la copia con un clic (y la pega en WhatsApp) o la comparte desde el celular.
   Uso:  Ficha.abrir({ foto, img (la <img> de la lista, si ya cargó), titulo, detalle, pn, codigo, precio, antes, wa, enlace })
         Ficha.copiarTexto([productos], enlace)  -> varias juntas
         Ficha.copiarTexto(producto)  -> true si copió la descripción en texto (los *asteriscos* son la negrita de WhatsApp)
   La foto debe ser de esta misma web: con fotos de otra web el navegador no deja copiar la imagen. */
window.Ficha = (() => {
  'use strict';
  const ANCHO = 900, M = 36, LETRA = '"Segoe UI", Roboto, Arial, sans-serif';
  const css = document.createElement('style');
  css.textContent = `
  .ficha{position:fixed;inset:0;z-index:9999;background:rgba(15,23,32,.78);display:none;align-items:center;justify-content:center;padding:14px;font:15px/1.4 ${LETRA}}
  .ficha.on{display:flex}
  .ficha-caja{background:#fff;border-radius:12px;padding:12px;width:min(480px,100%);max-height:100%;overflow:auto;box-sizing:border-box;color:#1b2430}
  .ficha-img{display:block;width:100%;padding:0;border:0;background:none;cursor:copy}
  .ficha-img img{display:block;max-width:100%;max-height:66vh;margin:0 auto;border:1px solid #d5dbe3}
  .ficha-est{min-height:22px;margin:8px 2px;text-align:center;font-weight:600;color:#4a5766}
  .ficha-est.bien{color:#1a7a46}.ficha-est.mal{color:#b3261e}
  .ficha-bot{display:flex;gap:8px;flex-wrap:wrap}
  .ficha-bot>*{flex:1 1 130px;min-height:42px;box-sizing:border-box;display:flex;align-items:center;justify-content:center;border:1px solid #b9c6d6;border-radius:8px;background:#fff;color:#1b2430;font:600 14px ${LETRA};text-decoration:none;cursor:pointer;padding:6px 10px}
  .ficha-bot .pri{background:#0f5f9c;border-color:#0f5f9c;color:#fff}.ficha-bot .wa-f{background:#1a7a46;border-color:#1a7a46;color:#fff}
  .ficha-bot [hidden]{display:none}
  .ficha button:focus-visible,.ficha a:focus-visible{outline:3px solid #7fb5e6;outline-offset:2px}
  @media print{.ficha{display:none!important}}`;
  document.head.append(css);
  const V = document.createElement('div');
  V.className = 'ficha'; V.setAttribute('role', 'dialog'); V.setAttribute('aria-modal', 'true'); V.setAttribute('aria-label', 'Ficha del producto');
  V.innerHTML = `<div class="ficha-caja"><button type="button" class="ficha-img" aria-label="Copiar la ficha como imagen"><img alt=""></button>
    <div class="ficha-est" role="status"></div>
    <div class="ficha-bot"><button type="button" class="pri" data-f="copiar">Copiar imagen</button><button type="button" data-f="copiarTexto">Copiar texto</button><button type="button" data-f="compartir">Compartir</button>
    <button type="button" data-f="guardar">Descargar</button><a class="wa-f" target="_blank" rel="noopener">Consultar</a><button type="button" data-f="cerrar">Cerrar</button></div></div>`;
  document.body.append(V);
  const $ = s => V.querySelector(s);
  let blob = null, dir = '', actual = null, turno = 0, volver = null;
  const puedeCopiar = !!(navigator.clipboard && navigator.clipboard.write && window.ClipboardItem);
  const decir = (t, c) => { $('.ficha-est').textContent = t; $('.ficha-est').className = 'ficha-est ' + (c || ''); };
  const nombre = () => ('Binacor ' + actual.codigo + ' ' + actual.titulo).replace(/[^A-Za-z0-9 ._-]/g, '').slice(0, 70).trim() + '.png';
  const archivo = () => new File([blob], nombre(), { type: 'image/png' });

  const cargar = u => new Promise((ok, no) => { const i = new Image(); i.onload = () => ok(i); i.onerror = no; i.src = u; });
  const lista = i => !!(i && i.complete && i.naturalWidth);
  let logo = null, pidiendo = null;
  const traerLogo = () => pidiendo || (pidiendo = cargar('/assets/logo.png?v=20270102').then(i => { logo = i; }, () => { pidiendo = null; }));
  if (document.readyState === 'complete') traerLogo(); else window.addEventListener('load', traerLogo);   // listo antes del primer clic
  function renglones(c, texto, ancho) {
    const r = []; let l = '';
    texto.split(/\s+/).forEach(p => { const n = l ? l + ' ' + p : p; if (l && c.measureText(n).width > ancho) { r.push(l); l = p; } else l = n; });
    if (l) r.push(l);
    return r;
  }
  function dibujar(p, foto) {          // sin foto todavía: deja el espacio con un aviso
    const cv = document.createElement('canvas'), c = cv.getContext('2d'), util = ANCHO - 2 * M, ALTO_FOTO = 560;
    c.font = `700 36px ${LETRA}`; const t = renglones(c, p.titulo, util);
    c.font = `400 30px ${LETRA}`; const d = renglones(c, p.detalle, util);
    const yFoto = 104, yTxt = yFoto + ALTO_FOTO + 20, yCod = yTxt + 28 + t.length * 46 + d.length * 40 + 20, yPre = yCod + 72, yPie = yPre + 112;
    cv.width = ANCHO; cv.height = yPie + 64;
    c.fillStyle = '#fff'; c.fillRect(0, 0, cv.width, cv.height);
    c.textBaseline = 'middle';
    if (logo) { const h = 72; c.drawImage(logo, M, 18, h * logo.width / logo.height, h); }
    c.font = `600 26px ${LETRA}`; c.fillStyle = '#4a5766'; c.textAlign = 'right'; c.fillText('binacorsac.com', ANCHO - M, 54);
    if (foto) {
      const e = Math.min(util / foto.naturalWidth, ALTO_FOTO / foto.naturalHeight), fw = foto.naturalWidth * e, fh = foto.naturalHeight * e;
      c.imageSmoothingQuality = 'high'; c.drawImage(foto, (ANCHO - fw) / 2, yFoto + (ALTO_FOTO - fh) / 2, fw, fh);
    } else { c.textAlign = 'center'; c.fillStyle = '#6b7785'; c.font = `400 30px ${LETRA}`; c.fillText('Cargando foto...', ANCHO / 2, yFoto + ALTO_FOTO / 2); }
    const linea = y => { c.fillStyle = '#d5dbe3'; c.fillRect(0, y, ANCHO, 2); };
    linea(yTxt - 2); c.textAlign = 'left'; let y = yTxt + 42;
    c.fillStyle = '#111820'; c.font = `700 36px ${LETRA}`; t.forEach(x => { c.fillText(x, M, y); y += 46; });
    c.fillStyle = '#333f4c'; c.font = `400 30px ${LETRA}`; d.forEach(x => { c.fillText(x, M, y); y += 40; });
    linea(yCod); linea(yPre);
    c.fillStyle = '#111820'; c.font = `700 30px ${LETRA}`; c.textAlign = 'right'; const cod = 'Cód.: ' + p.codigo; c.fillText(cod, ANCHO - M, yCod + 37);
    const sitio = util - c.measureText(cod).width - 30;
    c.textAlign = 'left'; c.font = `400 28px ${LETRA}`; if (p.pn) c.fillText('PN: ' + p.pn, M, yCod + 37, sitio);
    c.textAlign = 'center'; c.font = `800 52px ${LETRA}`; c.fillStyle = '#b8171b'; c.fillText('Precio: ' + p.precio, ANCHO / 2, yPre + 58);
    if (p.antes) {
      const w = c.measureText('Precio: ' + p.precio).width; c.font = `400 30px ${LETRA}`; c.fillStyle = '#6b7785'; c.textAlign = 'left';
      const x = ANCHO / 2 + w / 2 + 22, a = c.measureText(p.antes).width; c.fillText(p.antes, x, yPre + 60); c.fillRect(x - 3, yPre + 59, a + 6, 3);
    }
    c.fillStyle = '#eef2f7'; c.fillRect(0, yPie, ANCHO, 64); c.fillStyle = '#333f4c'; c.textAlign = 'center'; c.font = `400 23px ${LETRA}`;
    c.fillText(`WhatsApp 998 370 501  ·  Precio con IGV al ${fecha()}, sujeto a stock`, ANCHO / 2, yPie + 33, util);
    return new Promise((ok, no) => cv.toBlob(b => b ? ok(b) : no(new Error('sin imagen')), 'image/png'));
  }

  async function abrir(p) {
    const mio = ++turno; actual = p; blob = null; volver = document.activeElement;
    $('img').removeAttribute('src'); $('img').alt = `${p.titulo}. ${p.detalle}. Código ${p.codigo}. Precio ${p.precio}`;
    $('[data-f=copiar]').hidden = !puedeCopiar; $('[data-f=compartir]').hidden = true;
    const wa = $('.wa-f'); wa.hidden = !p.wa; if (p.wa) { wa.href = p.wa; wa.dataset.cod = p.codigo; }
    V.classList.add('on'); decir('Preparando la ficha...'); $('[data-f=cerrar]').focus();
    const mostrar = b => { if (dir) URL.revokeObjectURL(dir); dir = URL.createObjectURL(b); $('img').src = dir; };
    try {
      let foto = lista(p.img) ? p.img : null;
      if (!foto || !logo) {                          // falta descargar algo: mostrar ya los datos y completar después
        const pedidos = Promise.all([foto || cargar(p.foto), logo || traerLogo()]);
        pedidos.catch(() => {});
        const previa = await dibujar(p, foto); if (mio !== turno) return;
        mostrar(previa);
        foto = (await pedidos)[0]; if (mio !== turno) return;
      }
      const b = await dibujar(p, foto); if (mio !== turno) return;
      blob = b; mostrar(b);
      try { $('[data-f=compartir]').hidden = !(navigator.canShare && navigator.canShare({ files: [archivo()] })); } catch (e) {}
      decir(puedeCopiar ? 'Toque la imagen para copiarla y péguela en WhatsApp.' : 'Use Compartir o Descargar para enviarla por WhatsApp.');
    } catch (e) { if (mio === turno) decir('No se pudo cargar la foto. Intente otra vez.', 'mal'); }
  }
  function cerrar() { turno++; V.classList.remove('on'); if (volver && volver.isConnected) volver.focus(); }
  async function copiar() {
    if (!blob) return decir('Un momento, la foto todavía está cargando...');
    if (!puedeCopiar) return guardar();
    try { await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]); decir('✓ Imagen copiada. Péguela en WhatsApp.', 'bien'); }
    catch (e) { decir('Su navegador no permitió copiarla. Use Compartir o Descargar.', 'mal'); }
  }
  const fecha = () => { const f = new Date(), dos = n => String(n).padStart(2, '0'); return `${dos(f.getDate())}/${dos(f.getMonth() + 1)}/${f.getFullYear()}`; };
  function texto(p) {
    const conPrecio = /\d/.test(p.precio);
    return [`*${p.titulo}*`, p.detalle, `Cód.: ${p.codigo}` + (p.pn ? ` | PN: ${p.pn}` : ''),
      `*Precio: ${p.precio}*` + (p.antes ? ` (antes ${p.antes})` : '') + (conPrecio ? ` con IGV, al ${fecha()}` : ''), p.enlace].filter(Boolean).join('\n');
  }
  // varias juntas: una lista numerada y un solo enlace que las muestra todas
  function textoVarias(ps, enlace) {
    return [`*${ps.length} laptops - Binacor*`, `Precios con IGV, al ${fecha()}`, '', ...ps.map((p, i) => [`*${i + 1}. ${p.titulo}*`, p.detalle,
      `Cód.: ${p.codigo}` + (p.pn ? ` | PN: ${p.pn}` : ''), `*Precio: ${p.precio}*` + (p.antes ? ` (antes ${p.antes})` : ''), ''].join('\n')),
      'Ver las ' + ps.length + ' en la web:', enlace].join('\n');
  }
  async function textoCopiado(p, enlace) {
    const t = Array.isArray(p) ? textoVarias(p, enlace) : texto(p);
    try { await navigator.clipboard.writeText(t); return true; } catch (e) {}
    const a = document.createElement('textarea'), foco = document.activeElement;      // navegadores antiguos
    a.value = t; a.readOnly = true; a.style.cssText = 'position:fixed;top:0;opacity:0'; document.body.append(a); a.select();
    let ok = false; try { ok = document.execCommand('copy'); } catch (e) {}
    a.remove(); if (foco) foco.focus({ preventScroll: true });
    return ok;
  }
  async function copiarTexto() {
    if (await textoCopiado(actual)) decir('✓ Texto copiado. Péguelo en WhatsApp.', 'bien'); else decir('Su navegador no permitió copiar el texto.', 'mal');
  }
  async function compartir() {
    if (!blob) return;
    try { await navigator.share({ files: [archivo()] }); } catch (e) { if (e.name !== 'AbortError') decir('No se pudo compartir. Use Copiar o Descargar.', 'mal'); }
  }
  function guardar() {
    if (!blob) return;
    const a = document.createElement('a'); a.href = dir; a.download = nombre(); a.click(); decir('Imagen descargada.', 'bien');
  }
  V.addEventListener('click', e => {
    if (e.target === V) return cerrar();
    if (e.target.closest('.ficha-img')) return copiar();
    const b = e.target.closest('[data-f]'); if (b) ({ copiar, copiarTexto, compartir, guardar, cerrar })[b.dataset.f]();
  });
  document.addEventListener('keydown', e => {
    if (!V.classList.contains('on')) return;
    if (e.key === 'Escape') cerrar();
    if (e.key === 'Tab') {                          // el foco no sale de la ficha
      const f = [...V.querySelectorAll('button,a')].filter(x => !x.hidden), i = f.indexOf(document.activeElement);
      e.preventDefault(); f[(i + (e.shiftKey ? f.length - 1 : 1)) % f.length].focus();
    }
  });
  return { abrir, copiarTexto: textoCopiado };
})();
