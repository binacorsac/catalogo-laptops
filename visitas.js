/* Contador privado de visitas (ver visitas.php). No usa cookies.
   Para que este navegador NO cuente: abrir https://binacorsac.com/?nocontar   (para que vuelva a contar: ?nocontar=0) */
(function () {
  'use strict';
  var CLAVE = 'binacor_no_contar', q = new URLSearchParams(location.search), no = false;
  try {
    if (q.has('nocontar')) {
      if (q.get('nocontar') === '0') localStorage.removeItem(CLAVE); else localStorage.setItem(CLAVE, '1');
      var aviso = document.createElement('div');
      aviso.textContent = q.get('nocontar') === '0' ? 'Este navegador vuelve a contar como visita.' : 'Listo: las visitas de este navegador ya no se cuentan.';
      aviso.style.cssText = 'position:fixed;left:16px;right:16px;top:16px;z-index:99999;background:#0b5f3c;color:#fff;padding:14px 18px;font:600 16px Arial,sans-serif;border-radius:6px;text-align:center';
      document.body.appendChild(aviso);
      setTimeout(function () { aviso.remove(); }, 6000);
    }
    no = localStorage.getItem(CLAVE) === '1';
  } catch (e) {}
  // Botón "Fotos" hacia la página privada /fotos/: solo en los navegadores donde ya se entró con la clave.
  try {
    if (localStorage.getItem('binacor_fotos_panel') === '1') {
      var bf = document.createElement('a');
      bf.href = '/fotos/'; bf.textContent = 'Productos sin foto';
      bf.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:9000;background:#0f5f9c;color:#fff;padding:10px 16px;font:600 14px Arial,sans-serif;border-radius:6px;text-decoration:none';
      document.body.appendChild(bf);
    }
  } catch (e) {}
  if (no || navigator.webdriver) return;

  var carpeta = location.pathname.split('/')[1] || '';
  var pagina = ['laptops', 'catalogo', 'promociones', 'suministros'].indexOf(carpeta) >= 0 ? carpeta : 'principal';

  function origen() {
    var u = (q.get('utm_source') || '').toLowerCase(), h = '';
    if (q.has('gclid')) return 'google';
    if (!u && q.has('fbclid')) u = 'facebook';
    try { h = document.referrer ? new URL(document.referrer).hostname.toLowerCase() : ''; } catch (e) {}
    if (h.replace(/^www\./, '') === location.hostname.replace(/^www\./, '')) h = '';
    var t = u + ' ' + h;
    if (/instagram/.test(t)) return 'instagram';
    if (/whatsapp|(^| )wa\.me/.test(t)) return 'whatsapp';
    if (/facebook|(^| |\.)fb\.|(^| )fb /.test(t)) return 'facebook';
    if (/tiktok/.test(t)) return 'tiktok';
    if (/google/.test(t)) return 'google';
    return t.trim() ? 'otro' : 'directo';
  }

  function enviar(datos) {
    var d = new URLSearchParams(datos);
    try { if (navigator.sendBeacon && navigator.sendBeacon('/visitas.php', d)) return; } catch (e) {}
    fetch('/visitas.php', { method: 'POST', body: d, keepalive: true }).catch(function () {});
  }

  enviar({ a: 'ver', p: pagina, r: origen() });
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href*="wa.me/"], a[href*="api.whatsapp.com"]');
    if (a) enviar({ a: 'wa' });
  }, true);
})();
