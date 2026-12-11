/*
 * ASESOR VIRTUAL de Binacor: el mismo chat en todas las páginas de binacorsac.com.
 *   <script src="/laptops/asesor/widget.js" data-pagina="principal" defer></script>
 *   data-pagina: "principal" (página de inicio) o "laptops" (página de laptops).
 * La página puede definir window.asesorVer = function (codigo) { ... } para mostrar un producto en su propia lista
 * (la de laptops lo usa); si no, la tarjeta abre la página del catálogo del producto.
 * La conversación se guarda en sessionStorage (mismo dominio): sigue al pasar de una página a otra.
 */
(function () {
  if (window.__asesorBinacor) return;
  window.__asesorBinacor = true;

  const script = document.currentScript;
  const PAGINA = (script && script.dataset.pagina) || 'principal';
  const API = '/laptops/asesor/chat.php';
  const WA = '51998370501';
  const CLAVE = 'asesorBinacor2';
  const TXT = PAGINA === 'laptops'
    ? { boton: '¿Le ayudo a elegir su laptop?', sub: 'Le ayudo a elegir su laptop',
        saludo: '¡Hola! Soy el asesor virtual de Binacor. Cuénteme **para qué usará la laptop** y **su presupuesto**, y le recomiendo las mejores opciones de nuestra lista.',
        chips: ['Para estudios, hasta S/ 2,000', 'Para ingeniería o diseño', 'Para juegos', '¿Envían a provincia?'],
        ph: 'Escriba aquí: uso, presupuesto, ciudad...' }
    : { boton: '¿Qué está buscando?', sub: 'Le ayudo a encontrar su producto',
        saludo: '¡Hola! Soy el asesor virtual de Binacor. Dígame **qué producto busca** (laptop, monitor, disco, tinta, tóner, cámara, etc.) y le digo si lo tenemos, su precio y cómo pedirlo.',
        chips: ['Una laptop para estudios', 'Tinta o tóner para mi impresora', 'Un disco SSD', 'Cámaras de seguridad'],
        ph: 'Escriba aquí qué busca...' };

  const ICONO_WA = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2c-1.5 0-3-.4-4.3-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.4.1-.6.3-.2.2-.8.8-.8 2s.8 2.3.9 2.5c.1.2 1.6 2.5 4 3.5 1.5.6 2 .7 2.8.6.4-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.1-1.2l-.4-.2z"/></svg>';
  const ICONO_CHAT = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9l-5 4v-4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm3 6.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg>';

  const css = `
    .ase-btn { position: fixed; right: 18px; bottom: 18px; z-index: 9990; display: flex; align-items: center; gap: 9px; background: #0f5f9c; color: #fff; border: 0; border-radius: 999px; padding: 12px 18px 12px 14px; font: 700 14px "Segoe UI", Arial, sans-serif; cursor: pointer; box-shadow: 0 6px 18px rgba(11,74,121,.35); }
    .ase-btn:hover { background: #0b4a79; }
    .ase-btn svg { width: 24px; height: 24px; fill: currentColor; }
    .ase-panel { position: fixed; right: 18px; bottom: 18px; z-index: 9991; width: 380px; max-width: calc(100vw - 24px); height: 590px; max-height: calc(100vh - 36px); background: #fff; border-radius: 14px; box-shadow: 0 12px 40px rgba(15,35,60,.3); display: none; flex-direction: column; overflow: hidden; border: 1px solid #dbe3ee; font-family: "Segoe UI", Arial, sans-serif; color: #1f2a37; text-align: left; }
    .ase-panel.abierto { display: flex; }
    .ase-panel * { box-sizing: border-box; }
    .ase-cab { background: linear-gradient(135deg, #0b4a79, #1270b3); color: #fff; padding: 12px 14px; display: flex; align-items: center; gap: 10px; }
    .ase-cab .t { flex: 1; } .ase-cab b { display: block; font-size: 15px; } .ase-cab span { font-size: 12px; opacity: .9; }
    .ase-cab button { background: rgba(255,255,255,.18); border: 0; color: #fff; width: 30px; height: 30px; border-radius: 50%; font-size: 18px; cursor: pointer; padding: 0; }
    .ase-msgs { flex: 1; overflow-y: auto; padding: 14px 12px; background: #f4f7fb; display: flex; flex-direction: column; gap: 10px; }
    .ase-m { max-width: 88%; padding: 9px 12px; border-radius: 12px; font-size: 13.5px; line-height: 1.45; white-space: normal; word-wrap: break-word; }
    .ase-m.bot { background: #fff; border: 1px solid #dbe3ee; align-self: flex-start; border-bottom-left-radius: 4px; }
    .ase-m.yo { background: #0f5f9c; color: #fff; align-self: flex-end; border-bottom-right-radius: 4px; }
    .ase-m.err { background: #fff4e5; border: 1px solid #f2d3a8; color: #6b4300; align-self: flex-start; }
    .ase-m ul { margin: 4px 0; padding-left: 18px; }
    .ase-esc { align-self: flex-start; font-size: 12.5px; color: #5f6b7a; padding: 4px 6px; }
    .ase-card { align-self: stretch; background: #fff; border: 1px solid #cfe0f1; border-left: 4px solid #0f5f9c; border-radius: 10px; padding: 9px 11px; font-size: 12.5px; }
    .ase-card .l { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #0b4a79; }
    .ase-card .n { font-weight: 700; font-size: 13.5px; color: #1f2a37; }
    .ase-card .s { color: #5f6b7a; margin: 2px 0 6px; }
    .ase-card .p { font-weight: 800; color: #0b5f3c; font-size: 15px; }
    .ase-card .p s { color: #8a96a5; font-weight: 600; font-size: 11.5px; margin-right: 5px; }
    .ase-card .p span { font-weight: 600; font-size: 11.5px; color: #5f6b7a; }
    .ase-card .acc { display: flex; gap: 6px; margin-top: 7px; flex-wrap: wrap; }
    .ase-card .acc a, .ase-card .acc button { font: 700 12px "Segoe UI", Arial, sans-serif; padding: 6px 10px; border-radius: 6px; text-decoration: none; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
    .ase-card .acc a.wa { background: #25d366; color: #fff; border: 0; }
    .ase-card .acc .ver { background: #fff; border: 1px solid #c7d6e6; color: #0b4a79; }
    .ase-wa { align-self: stretch; display: flex; justify-content: center; align-items: center; gap: 7px; background: #25d366; color: #fff; font: 700 13.5px "Segoe UI", Arial, sans-serif; padding: 10px; border-radius: 8px; text-decoration: none; }
    .ase-wa svg, .ase-card .wa svg { width: 15px; height: 15px; fill: currentColor; }
    .ase-chips { display: flex; flex-wrap: wrap; gap: 6px; padding: 8px 12px 0; background: #f4f7fb; }
    .ase-chips button { background: #fff; border: 1px solid #c7d6e6; color: #0b4a79; border-radius: 999px; padding: 5px 10px; font-size: 12px; cursor: pointer; }
    .ase-pie { padding: 8px 10px 10px; border-top: 1px solid #dbe3ee; background: #fff; }
    .ase-pie form { display: flex; gap: 6px; margin: 0; }
    .ase-pie textarea { flex: 1; resize: none; height: 42px; border: 1px solid #cfd9e5; border-radius: 8px; padding: 9px 10px; font: 14px "Segoe UI", Arial, sans-serif; }
    .ase-pie button { background: #0f5f9c; color: #fff; border: 0; border-radius: 8px; padding: 0 14px; font-weight: 700; cursor: pointer; }
    .ase-pie button:disabled { opacity: .5; cursor: default; }
    .ase-pie small { display: block; margin-top: 5px; font-size: 10.5px; color: #7a8594; line-height: 1.3; }
    @media (max-width: 800px) { .ase-btn span { display: none; } .ase-btn { padding: 13px; } .ase-panel { right: 8px; bottom: 8px; height: calc(100vh - 16px); } }
    @media print { .ase-btn, .ase-panel { display: none !important; } }`;

  const esc = s => (s == null ? '' : String(s)).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const soles = n => 'S/ ' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  function montar() {
    const st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
    const raiz = document.createElement('div');
    raiz.innerHTML = `
      <button class="ase-btn" type="button" aria-label="Abrir el asesor virtual">${ICONO_CHAT}<span>${esc(TXT.boton)}</span></button>
      <section class="ase-panel" aria-label="Asesor virtual de Binacor">
        <div class="ase-cab">
          <div class="t"><b>Asesor virtual Binacor</b><span>${esc(TXT.sub)}</span></div>
          <button type="button" data-a="nuevo" title="Empezar de nuevo" aria-label="Empezar de nuevo">&#8635;</button>
          <button type="button" data-a="cerrar" title="Cerrar" aria-label="Cerrar">&times;</button>
        </div>
        <div class="ase-msgs" aria-live="polite"></div>
        <div class="ase-chips">${TXT.chips.map(c => '<button type="button">' + esc(c) + '</button>').join('')}</div>
        <div class="ase-pie">
          <form>
            <textarea maxlength="700" placeholder="${esc(TXT.ph)}" aria-label="Su mensaje"></textarea>
            <button type="submit">Enviar</button>
          </form>
          <small>Asistente con inteligencia artificial: puede equivocarse. Un asesor confirma precio y stock por WhatsApp. No escriba datos bancarios ni contraseñas.</small>
        </div>
      </section>`;
    document.body.appendChild(raiz);

    const btn = raiz.querySelector('.ase-btn'), panel = raiz.querySelector('.ase-panel');
    const caja = raiz.querySelector('.ase-msgs'), chips = raiz.querySelector('.ase-chips');
    const form = raiz.querySelector('form'), txt = raiz.querySelector('textarea'), enviarBtn = form.querySelector('button');

    let hist = [];
    try { hist = JSON.parse(sessionStorage.getItem(CLAVE) || '[]'); } catch (_) { hist = []; }
    const guardar = () => { try { sessionStorage.setItem(CLAVE, JSON.stringify(hist.slice(-30))); } catch (_) {} };
    const fmt = s => {
      const lineas = esc(s).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').split('\n');
      let html = '', enLista = false;
      lineas.forEach(l => {
        const m = l.match(/^\s*[-•]\s+(.*)$/);
        if (m) { if (!enLista) { html += '<ul>'; enLista = true; } html += '<li>' + m[1] + '</li>'; }
        else { if (enLista) { html += '</ul>'; enLista = false; } if (l.trim()) html += l + '<br>'; }
      });
      return (enLista ? html + '</ul>' : html).replace(/(<br>)+$/, '');
    };
    const bajar = () => { caja.scrollTop = caja.scrollHeight; };
    const burbuja = (clase, html) => { const d = document.createElement('div'); d.className = 'ase-m ' + clase; d.innerHTML = html; caja.appendChild(d); return d; };

    function waProducto(p) {
      const t = 'Hola Binacor, vengo del asesor virtual de la web. Me interesa:\n'
        + (p.codigo_visible ? '*Cód. ' + p.cod + '* ' : '') + p.nombre + '\n'
        + (p.precio ? 'Precio web: ' + soles(p.precio) + '\n' : '')
        + '(' + p.linea + ')\n\n¿Está disponible? Mi ciudad para el envío es: ';
      return 'https://wa.me/' + WA + '?text=' + encodeURIComponent(t);
    }
    function tarjeta(p) {
      const d = document.createElement('div');
      d.className = 'ase-card';
      const local = PAGINA === 'laptops' && /^2\d{5}$/.test(p.cod) && typeof window.asesorVer === 'function';
      d.innerHTML = '<div class="l">' + esc(p.linea) + '</div>'
        + '<div class="n">' + esc(p.nombre) + '</div>'
        + '<div class="s">' + (p.codigo_visible ? 'Cód. ' + esc(p.cod) + (p.detalle ? ' &middot; ' : '') : '') + esc(p.detalle || '') + '</div>'
        + '<div class="p">' + (p.antes ? '<s>' + soles(p.antes) + '</s>' : '') + (p.precio ? soles(p.precio) : 'Precio: consultar') + ' <span>' + esc(p.disp || '') + '</span></div>'
        + '<div class="acc"><a class="wa" href="' + waProducto(p) + '" target="_blank" rel="noopener" data-cod="' + esc(p.cod) + '" data-origen="asesor">' + ICONO_WA + 'Lo quiero</a>'
        + (local ? '<button type="button" class="ver" data-ver="' + esc(p.cod) + '">Ver en la lista</button>'
                 : '<a class="ver" href="' + esc(p.url) + '">Ver en el catálogo</a>') + '</div>';
      caja.appendChild(d);
    }
    function pintar() {
      caja.innerHTML = '';
      burbuja('bot', fmt(TXT.saludo));
      let resumen = '';
      hist.forEach(m => {
        if (m.rol === 'user') burbuja('yo', esc(m.texto).replace(/\n/g, '<br>'));
        else { burbuja('bot', fmt(m.texto)); (m.productos || []).forEach(tarjeta); if (m.resumen) resumen = m.resumen; }
      });
      if (resumen) {
        const a = document.createElement('a');
        a.className = 'ase-wa'; a.target = '_blank'; a.rel = 'noopener';
        a.href = 'https://wa.me/' + WA + '?text=' + encodeURIComponent('Hola Binacor, vengo del asesor virtual de la web.\n' + resumen);
        a.innerHTML = ICONO_WA + 'Continuar con un asesor por WhatsApp';
        caja.appendChild(a);
      }
      chips.style.display = hist.length ? 'none' : '';
      bajar();
    }
    async function enviar(texto) {
      texto = (texto || '').trim();
      if (!texto || enviarBtn.disabled) return;
      hist.push({ rol: 'user', texto: texto.slice(0, 700) });
      guardar(); pintar();
      txt.value = ''; enviarBtn.disabled = true;
      const esp = document.createElement('div'); esp.className = 'ase-esc'; esp.textContent = 'El asesor está buscando…';
      caja.appendChild(esp); bajar();
      const lento = setTimeout(() => { esp.textContent = 'El asesor está revisando los catálogos, un momento…'; }, 9000);
      try {
        const r = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ pagina: PAGINA, mensajes: hist.map(m => ({ rol: m.rol, texto: m.texto, codigos: m.codigos || [] })) }) });
        const j = await r.json().catch(() => ({}));
        if (j && j.respuesta) {
          hist.push({ rol: 'assistant', texto: j.respuesta, codigos: j.codigos || [], productos: j.productos || [], resumen: j.resumen || '' });
          guardar(); pintar();
        } else {
          hist.pop(); guardar(); pintar();                  // el mensaje no se respondió: se puede reintentar
          burbuja('err', esc((j && j.error) || 'No pude responder en este momento. Escríbanos por WhatsApp al 998 370 501.'));
          txt.value = texto; bajar();
        }
      } catch (_) {
        hist.pop(); guardar(); pintar();
        burbuja('err', 'Sin conexión. Revise su internet e intente otra vez.'); txt.value = texto; bajar();
      } finally { clearTimeout(lento); enviarBtn.disabled = false; txt.focus(); }
    }

    const abrir = enfocar => { panel.classList.add('abierto'); btn.style.display = 'none'; pintar(); if (enfocar !== false) txt.focus(); try { sessionStorage.setItem(CLAVE + 'Abierto', '1'); } catch (_) {} };
    btn.onclick = () => abrir();
    raiz.querySelector('[data-a="cerrar"]').onclick = () => { panel.classList.remove('abierto'); btn.style.display = ''; try { sessionStorage.removeItem(CLAVE + 'Abierto'); } catch (_) {} };
    raiz.querySelector('[data-a="nuevo"]').onclick = () => { hist = []; guardar(); pintar(); txt.focus(); };
    form.onsubmit = e => { e.preventDefault(); enviar(txt.value); };
    txt.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); enviar(txt.value); } });
    chips.addEventListener('click', e => { const b = e.target.closest('button'); if (b) enviar(b.textContent); });
    caja.addEventListener('click', e => {
      const b = e.target.closest('button[data-ver]');
      if (!b) return;
      window.asesorVer(b.dataset.ver);
      if (innerWidth < 800) { panel.classList.remove('abierto'); btn.style.display = ''; }
    });
    // si venía conversando en otra página, el chat sigue abierto
    try { if (hist.length && sessionStorage.getItem(CLAVE + 'Abierto') && innerWidth >= 800) abrir(false); } catch (_) {}
    window.abrirAsesor = abrir;
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', montar); else montar();
})();
