/* FOTOS DE PRODUCTOS: funciones comunes de /fotos/?resumen y de la barra del modo interno (barra.js).
   Solo se carga en navegadores internos. Este archivo es público: aquí no va ninguna clave. */
window.BinacorFotos = (() => {
  'use strict';
  const API = '/fotos/api.php', LADO = 800, MINIMO = 400, OCUPA = 0.94;
  const EXT = /\.(jpe?g|jfif|png|webp|avif|gif|bmp)$/i;
  const norma = s => (s == null ? '' : String(s)).toLowerCase().replace(/[^a-z0-9]/g, '');
  const esc = s => (s == null ? '' : String(s)).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // nombre del archivo de una laptop: igual que fotos_laptops.py (B89MVUAR#ABA -> B89MVUAR_ABA)
  const claveLaptop = pn => (pn || '').trim().toUpperCase().replace(/[^A-Z0-9.\-]+/g, '_').replace(/^[_.]+|[_.]+$/g, '');
  const urlDeltron = k => 'https://www.deltron.com.pe/modulos/productos/items/buscadorWeb_v2.php?category=Todos&q=' + encodeURIComponent(k);

  async function api(a, op) {
    const r = await fetch(API + '?a=' + a, Object.assign({ credentials: 'same-origin', cache: 'no-store' }, op));
    const j = await r.json().catch(() => ({ error: 'La web respondió ' + r.status }));
    if (!r.ok) { const e = new Error(j.error || 'Error ' + r.status); e.sinSesion = r.status === 403 && a !== 'entrar'; throw e; }
    return j;
  }
  const entrar = clave => api('entrar', { method: 'POST', body: new URLSearchParams({ clave: clave.trim() }) });

  /* ---------- productos de las tres listas ---------- */
  const E = { P: [], mapa: {}, aviso: '' };        // P: productos; mapa: fotos propias (código -> archivo)
  let porNombre = new Map();
  const nombres = p => [p.k, ...p.cods, ...(p.l === 'Promociones' ? [] : [p.pn])].filter(Boolean);   // en promociones el N° de parte no es único
  const foto = p => p.propia || p.base;
  const archivo = p => decodeURIComponent(p.propia.split('/').pop().split('?')[0]).replace(EXT, '');
  function repartir() {                            // vuelve a asignar las fotos propias a cada producto
    E.P.forEach(p => { const c = nombres(p).find(x => E.mapa[norma(x)]); p.propia = c ? '/catalogo-datos/' + E.mapa[norma(c)] : ''; });
  }
  async function productosDePagina(url) {          // lee "const PRODUCTS = [...]" de la página publicada
    const r = await fetch(url, { cache: 'no-cache' });
    const m = r.ok && (await r.text()).match(/const PRODUCTS = (\[.*?\]);\s*\n/s);
    if (!m) throw new Error(url);
    return JSON.parse(m[1]);
  }
  async function cargar() {
    const mal = [], o = (p, que, vacio) => p.catch(() => { mal.push(que); return vacio; });
    const json = u => fetch(u, { cache: 'no-cache' }).then(r => { if (!r.ok) throw new Error(u); return r.json(); });
    const [lap, pro, del, mapa] = await Promise.all([
      o(productosDePagina('/laptops/'), 'Laptops', []), o(productosDePagina('/promociones/'), 'Promociones', []),
      o(json('/catalogo-datos/deltron.json'), 'Catálogo por pedido', {}), o(json('/catalogo-datos/fotos.php'), 'las fotos propias', {})]);
    E.aviso = mal.length ? 'No se pudo leer: ' + mal.join(', ') + '. Recarga la página.' : '';
    E.mapa = Array.isArray(mapa) ? {} : mapa;
    const mod = new Map();                         // laptops: un solo producto por modelo, aunque haya varios lotes
    lap.forEach(p => {
      const k = claveLaptop(p['Part Number']) || p.Codigo;
      if (!mod.has(k)) mod.set(k, { l: 'Laptops', k, cods: [], n: p.Marca + ' ' + p.Modelo, pn: p['Part Number'],
        q: p.Marca + ' ' + p.Modelo + ' ' + (p['Part Number'] || '').split('#')[0] + ' laptop', base: p.Foto ? '/laptops/' + p.Foto : '' });
      mod.get(k).cods.push(p.Codigo);
    });
    E.P = [...mod.values()];
    pro.forEach(p => E.P.push({ l: 'Promociones', k: p.Codigo, cods: [p.Codigo], n: p.Descripcion, pn: p.PN, q: p.Descripcion,
      base: p.Img ? '/promociones/img/' + p.Codigo + '.jpg' : '' }));
    (del.productos || []).filter(p => !/deltron/i.test(p.m || '')).forEach(p => {
      const k = (p.k || p.pn || '').replace(/[^A-Za-z0-9._-]/g, '');
      if (k) E.P.push({ l: 'Por pedido', k, cods: [p.b].filter(Boolean).map(String), n: p.n, pn: p.pn, base: p.i || '', deltron: p.k,
        q: (/^ZZ|OTRAS MARCAS/i.test(p.m || '') ? '' : (p.m || '') + ' ') + (p.pn || p.n) });
    });
    porNombre = new Map();
    E.P.forEach((p, i) => { p.i = i; nombres(p).forEach(c => { const x = norma(c); if (x && !porNombre.has(x)) porNombre.set(x, p); }); });
    repartir();
  }

  /* ---------- preparar la foto: quita bordes blancos y la deja en 800 x 800 ---------- */
  function caja(im) {                              // zona con contenido, sin contar manchas sueltas muy chicas
    const e = Math.min(1, 250 / Math.max(im.width, im.height)), w = Math.max(1, Math.round(im.width * e)), h = Math.max(1, Math.round(im.height * e));
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    const x = c.getContext('2d', { willReadFrequently: true });
    x.fillStyle = '#fff'; x.fillRect(0, 0, w, h); x.drawImage(im, 0, 0, w, h);
    const d = x.getImageData(0, 0, w, h).data, m = new Uint8Array(w * h);
    for (let i = 0; i < m.length; i++) m[i] = Math.min(d[i * 4], d[i * 4 + 1], d[i * 4 + 2]) < 244 ? 1 : 0;
    const partes = [];
    for (let s = 0; s < m.length; s++) {
      if (!m[s]) continue;
      let x0 = w, y0 = h, x1 = 0, y1 = 0; const pila = [s]; m[s] = 0;
      while (pila.length) {
        const i = pila.pop(), px = i % w, py = (i - px) / w;
        x0 = Math.min(x0, px); x1 = Math.max(x1, px); y0 = Math.min(y0, py); y1 = Math.max(y1, py);
        for (let dy = -2; dy <= 2; dy++) for (let dx = -2; dx <= 2; dx++) {
          const nx = px + dx, ny = py + dy, j = ny * w + nx;
          if (nx >= 0 && nx < w && ny >= 0 && ny < h && m[j]) { m[j] = 0; pila.push(j); }
        }
      }
      partes.push([x0, y0, x1, y1]);
    }
    if (!partes.length) return [0, 0, im.width, im.height];
    const area = c => (c[2] - c[0] + 1) * (c[3] - c[1] + 1), mayor = Math.max(...partes.map(area));
    const b = partes.filter(c => area(c) >= mayor * 0.01);
    const X0 = Math.max(0, Math.floor((Math.min(...b.map(c => c[0])) - 1) / e)), Y0 = Math.max(0, Math.floor((Math.min(...b.map(c => c[1])) - 1) / e));
    const X1 = Math.min(im.width, Math.ceil((Math.max(...b.map(c => c[2])) + 2) / e)), Y1 = Math.min(im.height, Math.ceil((Math.max(...b.map(c => c[3])) + 2) / e));
    return [X0, Y0, X1 - X0, Y1 - Y0];
  }
  async function preparar(f) {
    let im;
    try { im = await createImageBitmap(f); } catch (e) { throw new Error('no se pudo abrir como foto'); }
    const medida = im.width + ' x ' + im.height;
    if (Math.max(im.width, im.height) < MINIMO) throw new Error(`es muy chica (${medida}). Ábrela en grande antes de guardarla`);
    const [x, y, w, h] = caja(im), e = LADO * OCUPA / Math.max(w, h);
    const c = document.createElement('canvas'); c.width = c.height = LADO;
    const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, LADO, LADO);
    g.imageSmoothingQuality = 'high';
    g.drawImage(im, x, y, w, h, (LADO - w * e) / 2, (LADO - h * e) / 2, w * e, h * e);
    im.close();
    return { blob: await new Promise(r => c.toBlob(r, 'image/jpeg', 0.88)), justa: Math.max(w, h) < MINIMO ? ` Calidad justa (${medida}).` : '' };
  }
  const iguales = antes => E.P.filter(p => p.propia !== antes.get(p));
  const copia = () => new Map(E.P.map(p => [p, p.propia]));
  /* Las dos devuelven los productos cuya foto cambió (un mismo código puede estar en dos listas). */
  async function subir(p, f) {
    const r = await preparar(f);
    const j = await api('subir&n=' + encodeURIComponent(p.k), { method: 'POST', headers: { 'Content-Type': 'image/jpeg' }, body: r.blob });
    const antes = copia(); E.mapa[norma(p.k)] = j.foto; repartir();
    return { justa: r.justa, cambian: iguales(antes) };
  }
  async function quitar(p) {
    const n = archivo(p);
    await api('quitar&n=' + encodeURIComponent(n), { method: 'POST' });
    const antes = copia(); delete E.mapa[norma(n)]; repartir();
    return { cambian: iguales(antes) };
  }

  /* ---------- varias fotos: el nombre del archivo dice de qué producto es ---------- */
  function productoDe(nombre) {
    let n = nombre;
    while (EXT.test(n)) n = n.replace(EXT, '').trim();
    return porNombre.get(norma(n)) || porNombre.get(norma(n.replace(/\s*\(\d+\)$/, '')));
  }
  async function varias(lista, subirUna, avance) { // lista: [{ nombre, abrir(), listo() }]
    const bien = [], mal = [], grupos = new Map(); // varias del mismo producto: se usa la más grande
    for (const a of lista) {
      const p = productoDe(a.nombre);
      if (!p) { mal.push(a.nombre + ': el nombre no es de ningún producto de las listas'); continue; }
      try {
        const f = await a.abrir(), im = await createImageBitmap(f);
        a.f = f; a.lado = Math.min(im.width, im.height); im.close();
        grupos.set(p, (grupos.get(p) || []).concat(a));
      } catch (e) { mal.push(a.nombre + ': no se pudo abrir como foto'); }
    }
    let n = 0;
    for (const [p, as] of grupos) {
      avance(`Subiendo ${++n} de ${grupos.size}: ${p.n}`);
      as.sort((a, b) => b.lado - a.lado);
      let justa;
      try { justa = await subirUna(p, as[0].f); } catch (e) { mal.push(as[0].nombre + ': ' + e.message); continue; }
      bien.push(`${p.n} (${p.l}, ${as[0].nombre})${justa}`);
      for (const a of as) if (a.listo) { try { await a.listo(); } catch (e) { mal.push(a.nombre + ': se publicó, pero no se pudo mover a "procesadas"'); } }
    }
    const ul = (t, c, x) => x.length ? `<div class="${c}"><b>${t}</b><ul>${x.map(s => '<li>' + esc(s) + '</li>').join('')}</ul></div>` : '';
    return ul('Fotos publicadas: ' + bien.length, 'bien', bien) + ul('Por revisar: ' + mal.length, 'mal', mal);
  }
  const deArchivos = fs => [...fs].map(f => ({ nombre: f.name, abrir: async () => f }));

  /* ---------- carpeta Nuevas de la PC (Chrome o Edge): se elige una vez y sirve en todas las páginas ---------- */
  const puedeCarpeta = 'showDirectoryPicker' in window;
  const bd = (modo, fn) => new Promise((ok, no) => {
    const a = indexedDB.open('binacor_fotos', 1);
    a.onupgradeneeded = () => a.result.createObjectStore('c');
    a.onerror = () => no(a.error);
    a.onsuccess = () => { const r = fn(a.result.transaction('c', modo).objectStore('c')); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); };
  });
  const C = { carpeta: null };
  async function recordarCarpeta() { if (puedeCarpeta) C.carpeta = await bd('readonly', s => s.get('nuevas')).catch(() => null) || null; }
  async function elegirCarpeta() {
    try { C.carpeta = await showDirectoryPicker({ id: 'nuevas', mode: 'readwrite' }); } catch (e) { return false; }
    await bd('readwrite', s => s.put(C.carpeta, 'nuevas')).catch(() => {});
    return true;
  }
  async function leerCarpeta() {                   // fotos de la carpeta; lanza un error con el motivo si no se puede
    const d = C.carpeta;
    try {
      if (await d.queryPermission({ mode: 'readwrite' }) !== 'granted' && await d.requestPermission({ mode: 'readwrite' }) !== 'granted')
        throw new Error('el navegador necesita tu permiso. Vuelve a presionar el botón y acepta');
      const lista = [];
      for await (const h of d.values()) {
        if (h.kind !== 'file' || !EXT.test(h.name)) continue;
        lista.push({ nombre: h.name, abrir: () => h.getFile(), listo: async () => {
          const s = await d.getDirectoryHandle('procesadas', { create: true });
          const w = await (await s.getFileHandle(h.name, { create: true })).createWritable();
          await w.write(await h.getFile()); await w.close();
          await d.removeEntry(h.name);
        } });
      }
      return lista;
    } catch (e) { throw e.name === 'NotFoundError' ? new Error('no encuentro la carpeta. Usa "Cambiar carpeta" para elegirla otra vez') : e; }
  }

  async function copiada() {                       // foto copiada con clic derecho > Copiar imagen
    let items;
    try { items = await navigator.clipboard.read(); } catch (e) { throw new Error('El navegador no dejó leer lo copiado. Acepta el permiso o arrastra la foto.'); }
    for (const it of items) { const t = it.types.find(x => x.startsWith('image/')); if (t) return it.getType(t); }
    throw new Error('No hay una foto copiada. En Google: clic derecho, "Copiar imagen".');
  }

  /* ---------- códigos ya copiados: se recuerdan en este navegador ---------- */
  let copiados = {};
  try { copiados = JSON.parse(localStorage.getItem('binacor_fotos_copiadas')) || {}; } catch (e) {}
  const marcar = k => { copiados[k] = Date.now(); try { localStorage.setItem('binacor_fotos_copiadas', JSON.stringify(copiados)); } catch (e) {} };
  const buscar = p => 'https://www.google.com/search?tbm=isch&q=' + encodeURIComponent(p.q);

  return { E, C, esc, norma, claveLaptop, urlDeltron, api, entrar, cargar, foto, subir, quitar, varias, deArchivos,
    puedeCarpeta, recordarCarpeta, elegirCarpeta, leerCarpeta, copiada, copiados, marcar, buscar };
})();
