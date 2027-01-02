/* MODO INTERNO: barra de fotos en Laptops, Promociones y Catálogo por pedido.
   La carga visitas.js solo en los navegadores donde ya se entró con la clave, o si la dirección trae ?interno
   (?interno=sin abre "Sin foto"; ?interno=0 la apaga). Los clientes no la ven.
   Cada página pone: PRODUCTS, window.fotosFiltro en su filtro, aplicarFotos(mapa) y el aviso "lista-dibujada". */
(async () => {
  'use strict';
  const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} };
  const leer = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
  const pagina = location.pathname.split('/')[1] || '';
  const PAGINAS = {
    laptops: { l: 'Laptops', filas: '#catalogTable tbody tr[data-cod]', de: el => PRODUCTS.find(p => p.Codigo === el.dataset.cod),
      k: p => F.claveLaptop(p['Part Number']) || p.Codigo, poner: (el, a) => el.querySelector('.mod > div:last-child').append(a), dibujar: () => render() },
    promociones: { l: 'Promociones', filas: '#grid .card[data-cod]', de: el => PRODUCTS.find(p => p.Codigo === el.dataset.cod),
      k: p => p.Codigo, poner: (el, a) => el.querySelector('.precios').before(a), dibujar: () => render() },
    catalogo: { l: 'Por pedido', filas: '#grid .card[data-idx]', de: el => PRODUCTS[+el.dataset.idx],
      k: p => (p.k || p.pn || '').replace(/[^A-Za-z0-9._-]/g, ''), poner: (el, a) => el.querySelector('.badges').before(a), dibujar: () => filtrar() }
  };
  const PG = PAGINAS[pagina];

  const css = document.createElement('style');
  css.textContent = `
  .bf-abrir{position:fixed;left:16px;bottom:16px;z-index:8;background:#0f5f9c;color:#fff;border:0;padding:10px 16px;font:600 14px "Segoe UI",Arial,sans-serif;border-radius:6px;text-decoration:none;cursor:pointer}
  .bf{position:sticky;top:0;z-index:6;background:#eef3fa;border:1px solid #9db6d8;color:#1f4e79;border-radius:8px;padding:8px 14px;margin-bottom:14px;font:13px/1.45 "Segoe UI",Arial,sans-serif}
  .bf[hidden],.bf [hidden]{display:none!important}
  .bf-fila{display:flex;gap:8px 12px;align-items:center;flex-wrap:wrap}
  .bf button,.bf input{font:inherit;min-height:34px;border:1px solid #9db6d8;border-radius:6px;background:#fff;color:#1f2a37;padding:5px 11px}
  .bf button{cursor:pointer}.bf button:hover{background:#f6f9fc}.bf button:disabled{opacity:.5;cursor:default}
  .bf .pri{background:#0f5f9c;border-color:#0f5f9c;color:#fff;font-weight:600}.bf .pri:hover{background:#0b4a79}
  .bf-ver{display:inline-flex}.bf-ver button{border-radius:0;margin-left:-1px}.bf-ver button:first-child{border-radius:6px 0 0 6px;margin:0}.bf-ver button:last-child{border-radius:0 6px 6px 0}
  .bf-ver [aria-pressed=true]{background:#1f4e79;border-color:#1f4e79;color:#fff;font-weight:600}
  .bf-fin{margin-left:auto}.bf .bf-l,.bf-acc .bf-l{border:0;background:none;padding:0;min-height:0;font:inherit;color:#0b4a79;text-decoration:underline;cursor:pointer}
  .bf-res{margin-top:8px;padding-top:8px;border-top:1px solid #c9d8ea;max-height:32vh;overflow:auto}.bf-res ul{margin:4px 0 0;padding-left:20px}
  .bf .bien,.bf-acc .bien{color:#1a7a46}.bf .mal,.bf-acc .mal{color:#b3261e}
  .bf-acc{font:12.5px/1.5 "Segoe UI",Arial,sans-serif;background:#eef3fa;border:1px dashed #9db6d8;border-radius:6px;padding:6px 8px;margin:6px 0;color:#1f4e79;text-align:left;white-space:normal}
  .bf-acc b{font-family:Consolas,monospace;word-break:break-all}.bf-acc div{display:flex;gap:3px 11px;flex-wrap:wrap;align-items:center}.bf-acc a{color:#0b4a79}
  .bf-acc .bf-cop{font:600 12px "Segoe UI",Arial,sans-serif;border:1px solid #9db6d8;border-radius:5px;background:#fff;color:#1f4e79;padding:3px 9px;cursor:pointer}
  .bf-acc.copiado .bf-cop{background:#e8f6ee;border-color:#9fd4b3;color:#1a7a46}
  .bf-acc.ultimo{border:2px solid #1a7a46;background:#f3fbf6}.bf-acc.ultimo::before{content:'Te quedaste aquí';display:block;font-weight:700;color:#1a7a46}
  .mod .bf-acc{min-width:235px;font-weight:400}
  .bf-sobre{outline:3px dashed #0f5f9c;outline-offset:-3px}
  .bf button:focus-visible,.bf-acc button:focus-visible,.bf-acc a:focus-visible,.bf-abrir:focus-visible{outline:3px solid #7fb5e6;outline-offset:1px}
  @media(max-width:700px){.bf{position:static}.bf-fin{margin-left:0}}
  @media print{.bf,.bf-acc,.bf-abrir{display:none!important}}`;
  document.head.append(css);

  /* ---------- encendido y apagado ---------- */
  const q = new URLSearchParams(location.search);
  const par = q.has('interno') ? q.get('interno') : q.has('sinfoto') ? 'sin' : q.has('codigos') ? q.get('codigos') : null;   // las dos últimas: direcciones anteriores del catálogo
  if (par !== null) {                              // quitar ?interno de la dirección, para que no viaje si se comparte el enlace
    guardar('binacor_interno', par === '0' ? '0' : '1');
    const u = new URL(location.href); ['interno', 'sinfoto', 'codigos'].forEach(x => u.searchParams.delete(x)); history.replaceState(null, '', u);
  }
  function botonAbrir() {
    const b = document.createElement(PG ? 'button' : 'a');
    b.className = 'bf-abrir'; b.textContent = 'Modo interno';
    if (PG) { b.type = 'button'; b.onclick = () => { guardar('binacor_interno', '1'); b.remove(); encender(''); }; } else b.href = '/fotos/';
    document.body.append(b);
  }
  if (!PG) { if (leer('binacor_fotos_panel') === '1') botonAbrir(); return; }
  if (leer('binacor_interno') === '0') { if (leer('binacor_fotos_panel') === '1') botonAbrir(); }
  else encender(par === 'sin' || par === 'propia' ? par : '');

  /* ---------- barra ---------- */
  var F, B, $, ver, porClave, recientes, estados, destino, ocupado;
  async function encender(inicial) {
    if (!window.BinacorFotos) await new Promise((ok, no) => {
      const s = document.createElement('script'); s.src = '/fotos/nucleo.js?v=1'; s.onload = ok; s.onerror = no; document.head.append(s);
    });
    F = window.BinacorFotos; ver = inicial || 'todos'; porClave = new Map(); recientes = new Set(); estados = new Map(); ocupado = false;
    B = document.createElement('div'); B.className = 'bf'; B.setAttribute('role', 'region'); B.setAttribute('aria-label', 'Modo interno');
    document.querySelector('.toolbar').before(B);
    $ = s => B.querySelector(s);
    let dentro = false;
    try { dentro = (await F.api('estado')).dentro; } catch (e) {}
    if (dentro) abrir(); else pedirClave();
  }
  function apagar() {
    guardar('binacor_interno', '0'); window.fotosFiltro = null;
    document.removeEventListener('lista-dibujada', ponerAcciones);
    B.remove(); PG.dibujar(); document.querySelectorAll('.bf-acc').forEach(x => x.remove()); botonAbrir();
  }
  function pedirClave() {
    B.innerHTML = `<form class="bf-fila"><b>Modo interno</b><label for="bfClave">Clave de revendedores_clave.txt</label>
      <input id="bfClave" type="password" autocomplete="current-password" required><button class="pri">Entrar</button>
      <button type="button" class="bf-salir">Cancelar</button><span class="mal" role="alert"></span></form>`;
    $('.bf-salir').onclick = () => { guardar('binacor_interno', '0'); apagar(); };
    $('form').onsubmit = async e => {
      e.preventDefault(); $('.mal').textContent = '';
      try { await F.entrar($('#bfClave').value); abrir(); } catch (x) { $('.mal').textContent = x.message; }
    };
  }
  async function abrir() {
    guardar('binacor_fotos_panel', '1'); guardar('binacor_interno', '1');
    B.innerHTML = `<div class="bf-fila"><b>Modo interno</b>
      <span class="bf-ver" role="group" aria-label="Qué productos ver"><button type="button" data-v="sin">Sin foto</button><button type="button" data-v="propia">Con foto propia</button><button type="button" data-v="todos">Todos</button></span>
      <button type="button" class="pri bf-nuevas">Actualizar desde Nuevas</button><button type="button" class="bf-varias">Elegir fotos</button>
      <button type="button" class="bf-ultimo" hidden>Ir al último copiado</button>
      <span class="bf-fin bf-fila"><a href="/fotos/?resumen">Resumen</a><button type="button" class="bf-salir">Desactivar</button></span></div>
      <input type="file" accept="image/*,.avif,.jfif" multiple hidden><div class="bf-res" role="status" hidden></div>`;
    $('.bf-nuevas').hidden = !F.puedeCarpeta;
    $('.bf-nuevas').disabled = $('.bf-varias').disabled = true;
    await Promise.all([F.cargar(), F.recordarCarpeta()]);
    F.E.P.filter(p => p.l === PG.l).forEach(p => porClave.set(p.k, p));
    if (F.E.aviso) avisar(F.esc(F.E.aviso), 'mal');
    window.fotosFiltro = p => { const x = porClave.get(PG.k(p)); return !x || ver === 'todos' || recientes.has(x) || (ver === 'sin' ? !F.foto(x) : !!x.propia); };
    document.addEventListener('lista-dibujada', ponerAcciones);
    B.querySelectorAll('[data-v]').forEach(b => b.onclick = () => { ver = b.dataset.v; recientes.clear(); PG.dibujar(); });
    $('.bf-salir').onclick = apagar;
    $('.bf-nuevas').onclick = async () => { if (F.C.carpeta || await F.elegirCarpeta()) leerNuevas(); };
    $('.bf-varias').onclick = () => { destino = null; $('[type=file]').multiple = true; $('[type=file]').click(); };
    $('[type=file]').onchange = e => {
      const fs = [...e.target.files]; e.target.value = '';
      if (!fs.length) return;
      if (destino) subir(destino, fs[0]).catch(() => {}); else procesar(F.deArchivos(fs));
    };
    $('.bf-ultimo').onclick = irUltimo;
    $('.bf-nuevas').disabled = $('.bf-varias').disabled = false;
    PG.dibujar();
  }
  const avisar = (html, c) => { const r = $('.bf-res'); r.hidden = !html; r.innerHTML = html ? `<div class="${c || ''}">${html}</div>` : ''; };

  /* ---------- varias fotos ---------- */
  async function leerNuevas() {
    const cambiar = ' <button type="button" class="bf-l">Cambiar carpeta</button>';
    const conCambiar = (t, c) => { avisar(t + cambiar, c); $('.bf-res .bf-l').onclick = async () => { if (await F.elegirCarpeta()) leerNuevas(); }; };
    try {
      const l = await F.leerCarpeta();
      if (l.length) procesar(l); else conCambiar(`No hay fotos nuevas en la carpeta "${F.esc(F.C.carpeta.name)}".`);
    } catch (e) { conCambiar('No se pudo leer la carpeta: ' + F.esc(e.message) + '.', 'mal'); }
  }
  async function procesar(lista) {
    if (ocupado) return;
    ocupado = true; $('.bf-nuevas').disabled = $('.bf-varias').disabled = true;
    try { avisar(await F.varias(lista, subir, t => avisar(F.esc(t)))); }
    finally { ocupado = false; $('.bf-nuevas').disabled = $('.bf-varias').disabled = false; }
  }

  /* ---------- acciones en cada producto ---------- */
  const ultimo = () => [...porClave.keys()].reduce((a, k) => F.copiados[k] && (!a || F.copiados[k] > F.copiados[a]) ? k : a, '');
  function acciones(x) {
    const a = document.createElement('div'), g = F.esc(F.buscar(x)), e = estados.get(x) || ['', ''], c = F.copiados[x.k];
    a.className = 'bf-acc' + (c ? ' copiado' : '') + (c && x.k === ultimo() ? ' ultimo' : ''); a.dataset.k = x.k;
    a.innerHTML = `<div><b>${F.esc(x.k)}</b></div><div><button type="button" class="bf-cop" data-bf="copiar">${c ? '✓ Copiado' : 'Copiar código'}</button>
      <a href="${g}&amp;tbs=isz:l" target="_blank" rel="noopener" title="Solo imágenes grandes">Buscar foto</a>
      <a href="${g}" target="_blank" rel="noopener" title="Si no salen imágenes grandes">(todas)</a>
      <button type="button" class="bf-l" data-bf="elegir">Elegir</button><button type="button" class="bf-l" data-bf="pegar">Pegar</button>
      ${x.propia ? '<button type="button" class="bf-l" data-bf="quitar">Quitar foto</button>' : ''}
      ${x.deltron ? `<a href="${F.esc(F.urlDeltron(x.deltron))}" target="_blank" rel="noopener">Ver en Deltron</a>` : ''}
      ${x.propia && x.base ? `<a href="${F.esc(x.base)}" target="_blank" rel="noopener">Ver la foto anterior</a>` : ''}</div>
      <span class="${e[1]}" role="status">${F.esc(e[0])}</span>`;
    return a;
  }
  const itemDe = el => { const p = PG.de(el); return p && porClave.get(PG.k(p)); };
  function ponerAcciones() {
    document.querySelectorAll(PG.filas).forEach(el => { const x = itemDe(el); if (x && !el.querySelector('.bf-acc')) PG.poner(el, acciones(x)); });
    const xs = [...porClave.values()], n = { sin: xs.filter(x => !F.foto(x)).length, propia: xs.filter(x => x.propia).length, todos: xs.length };
    const t = { sin: 'Sin foto', propia: 'Con foto propia', todos: 'Todos' };
    B.querySelectorAll('[data-v]').forEach(b => { b.textContent = `${t[b.dataset.v]} (${n[b.dataset.v]})`; b.setAttribute('aria-pressed', b.dataset.v === ver); });
    $('.bf-ultimo').hidden = !ultimo();
  }
  function repintar(x) { document.querySelectorAll('.bf-acc').forEach(a => { if (a.dataset.k === x.k) a.replaceWith(acciones(x)); }); }
  function estado(x, t, c) { estados.set(x, [t, c || '']); repintar(x); }
  function cambiaron(xs, t) {                      // muestra la foto nueva sin mover la lista de su sitio
    const mios = xs.filter(x => x.l === PG.l);
    mios.forEach(x => { recientes.add(x); estados.set(x, [t, 'bien']); });
    aplicarFotos(F.E.mapa, mios.length ? new Set(mios.map(x => x.k)) : new Set(), PG.k);
    ponerAcciones();
  }
  const sesion = e => { if (e.sinSesion) { window.fotosFiltro = null; document.removeEventListener('lista-dibujada', ponerAcciones); pedirClave(); } };
  async function subir(x, f) {
    estado(x, 'Subiendo...');
    try { const r = await F.subir(x, f); cambiaron(r.cambian, 'Foto publicada.' + r.justa); return r.justa; }
    catch (e) { estado(x, 'No se subió: ' + e.message, 'mal'); sesion(e); throw e; }
  }
  document.addEventListener('click', async e => {
    const b = e.target.closest && e.target.closest('[data-bf]'); if (!b) return;
    const x = porClave.get(b.closest('.bf-acc').dataset.k), a = b.dataset.bf;
    if (a === 'copiar') {
      try { await navigator.clipboard.writeText(x.k); } catch (_) { estado(x, 'No se pudo copiar. Selecciona el código y cópialo.', 'mal'); return; }
      const antes = porClave.get(ultimo()); F.marcar(x.k); if (antes) repintar(antes); repintar(x); $('.bf-ultimo').hidden = false;
    }
    if (a === 'elegir') { destino = x; $('[type=file]').multiple = false; $('[type=file]').click(); }
    if (a === 'pegar') { let f; try { f = await F.copiada(); } catch (er) { estado(x, er.message, 'mal'); return; } subir(x, f).catch(() => {}); }
    if (a === 'quitar') {
      if (!confirm('¿Quitar tu foto de este producto?\n' + x.n + (x.base ? '\n\nVolverá a verse la foto anterior.' : '\n\nQuedará sin foto.'))) return;
      try { cambiaron((await F.quitar(x)).cambian, 'Foto retirada.'); } catch (er) { estado(x, 'No se quitó: ' + er.message, 'mal'); sesion(er); }
    }
  });
  function irUltimo() {
    const k = ultimo(), buscar = () => [...document.querySelectorAll('.bf-acc')].find(a => a.dataset.k === k);
    const mas = document.getElementById('masBtn'), caja = document.getElementById('masBox');
    let a = buscar();
    while (!a && mas && caja.style.display !== 'none') { mas.click(); a = buscar(); }   // el catálogo muestra de 48 en 48
    if (a) a.scrollIntoView({ behavior: 'smooth', block: 'center' });
    else avisar(`El último código que copiaste (${F.esc(k)}) no está en esta vista. Quita los filtros o elige "Todos".`);
  }

  /* ---------- arrastrar una foto sobre el producto ---------- */
  const fila = e => PG && e.target.closest && e.target.closest(PG.filas);
  const limpiar = () => document.querySelectorAll('.bf-sobre').forEach(c => c.classList.remove('bf-sobre'));
  const activo = e => window.fotosFiltro && e.dataTransfer && [...e.dataTransfer.types].includes('Files');
  document.addEventListener('dragover', e => { if (!activo(e)) return; e.preventDefault(); limpiar(); const f = fila(e); if (f) f.classList.add('bf-sobre'); });
  document.addEventListener('drop', e => {
    if (!activo(e)) return;
    e.preventDefault(); limpiar();
    const f = fila(e), x = f && itemDe(f), fs = [...e.dataTransfer.files];
    if (x && fs.length === 1) subir(x, fs[0]).catch(() => {}); else if (fs.length) procesar(F.deArchivos(fs));
  });
})();
