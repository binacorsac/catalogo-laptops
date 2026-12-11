<?php
/*
 * PROGRAMA EMPRENDEDORES de Binacor (antes 'revendedores') - funciones comunes (no se abre directamente).
 *
 * (Los nombres internos 'revendedores_datos', 'revendedores.json' y 'revendedores_clave.txt' se conservan.)
 * Datos PRIVADOS fuera de public_html:  /home/<usuario>/revendedores_datos/
 *   revendedores.json   registros (estado, clave cifrada, descargas)
 *   lista.xlsx          lista para revendedores (la sube el Excel con "Actualizar todo")
 *   ajustes.json        enlace del grupo de WhatsApp (lo envía el Excel)
 *   intentos.json       intentos fallidos por IP (bloqueo anti-adivinanzas)
 *
 * Este código es PÚBLICO (repositorio de GitHub): aquí no va ninguna clave.
 * HUELLA_EXCEL es el SHA-256 de la clave que guarda el Excel (OneDrive\Binacor\revendedores_clave.txt);
 * con la huella no se puede obtener la clave.
 */
const ADMIN        = 'ventas@binacorsac.com';   // recibe los registros para aprobar
const REMITENTE    = 'ventas@binacorsac.com';   // cuenta del dominio que envía los correos
const EMPRESA      = 'BINACOR - Binary Corporation S.A.C.';
const WEB          = 'https://binacorsac.com/emprendedores/';
const HUELLA_EXCEL = 'e43672df45cc5d88aa5970c52f45066ddcb07180a91d41bfda52d6d29aac0a24';
const MARCA_LISTA  = 'Lista exclusiva para emprendedores registrados de Binacor';  // el Excel la trae; se reemplaza por el nombre
const MARCAS_ANTES = ['Lista exclusiva para revendedores registrados de Binacor'];   // listas subidas antes del cambio de nombre

date_default_timezone_set('America/Lima');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

/* /home/<usuario>: la carpeta que contiene public_html (sirve en cualquier subcarpeta de la web). */
function carpeta_home() {
    for ($d = __DIR__; $d !== dirname($d); $d = dirname($d)) {
        if (basename($d) === 'public_html') return dirname($d);
    }
    return dirname(__DIR__, 2);                                   // public_html/emprendedores -> /home/<usuario>
}

function carpeta_datos() {
    static $dir = null;
    if ($dir !== null) return $dir;
    $fuera = carpeta_home() . '/revendedores_datos';           // /home/<usuario>/revendedores_datos
    if ((is_dir($fuera) || @mkdir($fuera, 0750, true)) && is_writable($fuera)) return $dir = $fuera;
    $dentro = __DIR__ . '/datos';                               // si no se puede fuera: dentro y bloqueada
    if (!is_dir($dentro) && !@mkdir($dentro, 0750, true)) return $dir = false;
    if (!file_exists($dentro . '/.htaccess')) {
        @file_put_contents($dentro . '/.htaccess',
            "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists($dentro . '/index.html')) @file_put_contents($dentro . '/index.html', '');
    return $dir = (is_writable($dentro) ? $dentro : false);
}

/* Lee y modifica revendedores.json con bloqueo: $fn recibe &$db y lo que devuelva se devuelve. */
function con_db(callable $fn) {
    $dir = carpeta_datos();
    if (!$dir) throw new RuntimeException('sin carpeta de datos');
    $f = fopen($dir . '/revendedores.json', 'c+');
    flock($f, LOCK_EX);
    $txt = stream_get_contents($f);
    $db = $txt ? json_decode($txt, true) : null;
    if (!is_array($db)) {
        if ($txt) { flock($f, LOCK_UN); fclose($f); throw new RuntimeException('revendedores.json dañado'); }
        $db = ['siguiente' => 1, 'r' => []];
    }
    $antes = json_encode($db);
    $res = $fn($db);
    if (json_encode($db) !== $antes) {
        if ($txt) @copy($dir . '/revendedores.json', $dir . '/revendedores.bak.json');
        ftruncate($f, 0); rewind($f);
        fwrite($f, json_encode($db, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($f);
    }
    flock($f, LOCK_UN); fclose($f);
    return $res;
}
function leer_db() { return con_db(function (&$db) { return $db; }); }

function ajustes() {
    $dir = carpeta_datos();
    $a = $dir && is_file($dir . '/ajustes.json') ? json_decode(file_get_contents($dir . '/ajustes.json'), true) : null;
    return is_array($a) ? $a : [];
}

function token($bytes = 16) { return bin2hex(random_bytes($bytes)); }

/* Clave para el revendedor: 8 caracteres fáciles de dictar (sin 0/O, 1/I/L), ej. K7P2-9XQM */
function nueva_clave() {
    $abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $c = '';
    for ($i = 0; $i < 8; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)];
    return substr($c, 0, 4) . '-' . substr($c, 4);
}
function normalizar_clave($c) { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $c)); }

function ip() { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

/* Bloqueo por IP: más de $max fallos en una hora -> bloqueado. */
function bloqueado($tipo, $max = 8) {
    $dir = carpeta_datos(); if (!$dir) return false;
    $d = @json_decode(@file_get_contents("$dir/intentos.json"), true) ?: [];
    $k = $tipo . '|' . ip();
    $lista = array_filter($d[$k] ?? [], function ($t) { return $t > time() - 3600; });
    return count($lista) >= $max;
}
function anotar_fallo($tipo) {
    $dir = carpeta_datos(); if (!$dir) return;
    $f = fopen("$dir/intentos.json", 'c+'); flock($f, LOCK_EX);
    $d = json_decode(stream_get_contents($f), true) ?: [];
    foreach ($d as $k => $v) {   // limpieza
        $d[$k] = array_values(array_filter($v, function ($t) { return $t > time() - 3600; }));
        if (!$d[$k]) unset($d[$k]);
    }
    $d[$tipo . '|' . ip()][] = time();
    ftruncate($f, 0); rewind($f); fwrite($f, json_encode($d)); fflush($f);
    flock($f, LOCK_UN); fclose($f);
}

/*
 * Correo con diseño y BOTONES (los enlaces largos no se ven; Outlook "Safe Links" los envuelve igual,
 * pero el cliente solo ve el botón). Lleva también versión de texto para correos sin HTML.
 *   $c = [
 *     'titulo'   => 'Bienvenido...',              (encabezado grande)
 *     'saludo'   => 'Hola Ana:',
 *     'parrafos' => ['...', '...'],               (texto simple)
 *     'datos'    => ['Correo' => '...', ...],     (tabla de datos, opcional)
 *     'clave'    => 'K7P2-9XQM',                  (se muestra grande, opcional)
 *     'botones'  => [['Descargar lista', URL, '#0b5f3c'], ...],
 *     'despues'  => ['...'],                      (texto bajo los botones, opcional)
 *     'baja'     => URL,                          (enlace pequeño "dejar de recibir ofertas", opcional)
 *   ]
 */
function enviar_correo($para, $asunto, array $c, $responder_a = ADMIN) {
    $c += ['titulo' => '', 'saludo' => '', 'parrafos' => [], 'datos' => [], 'clave' => '', 'botones' => [], 'despues' => [], 'baja' => ''];

    // --- versión de texto ---
    $t = $c['saludo'] ? $c['saludo'] . "\n\n" : '';
    foreach ($c['parrafos'] as $p) $t .= $p . "\n\n";
    foreach ($c['datos'] as $k => $v) $t .= "  $k: $v\n";
    if ($c['datos']) $t .= "\n";
    if ($c['clave']) $t .= "  Clave: {$c['clave']}\n\n";
    foreach ($c['botones'] as $b) $t .= $b[0] . ":\n" . $b[1] . "\n\n";
    foreach ($c['despues'] as $p) $t .= $p . "\n\n";
    $t .= EMPRESA . "\nWhatsApp 998 370 501 · " . ADMIN . "\n";
    if ($c['baja']) $t .= "\nDejar de recibir ofertas: " . $c['baja'] . "\n";

    // --- versión con diseño ---
    $par = function ($p) { return '<p style="margin:0 0 14px;font-size:15px;line-height:1.5;color:#1f2a37">' . e($p) . '</p>'; };
    $h = '';
    if ($c['saludo']) $h .= $par($c['saludo']);
    foreach ($c['parrafos'] as $p) $h .= $par($p);
    if ($c['datos']) {
        $h .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 16px;font-size:14px;color:#1f2a37">';
        foreach ($c['datos'] as $k => $v) $h .= '<tr><td style="padding:3px 14px 3px 0;color:#52606d">' . e($k) . '</td><td style="padding:3px 0"><b>' . e($v) . '</b></td></tr>';
        $h .= '</table>';
    }
    if ($c['clave']) {
        $h .= '<p style="margin:0 0 6px;font-size:14px;color:#52606d">Su clave personal:</p>'
            . '<p style="margin:0 0 18px"><span style="display:inline-block;font:700 26px Consolas,\'Courier New\',monospace;letter-spacing:3px;'
            . 'background:#eef3fa;border:1px solid #d3e0f0;border-radius:6px;padding:8px 16px;color:#1f2a37">' . e($c['clave']) . '</span></p>';
    }
    foreach ($c['botones'] as $b) {
        $color = $b[2] ?? '#1f4e79';
        $h .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 12px"><tr>'
            . '<td bgcolor="' . $color . '" style="border-radius:6px;background:' . $color . '">'
            . '<a href="' . e($b[1]) . '" target="_blank" style="display:inline-block;padding:12px 26px;font:700 15px Arial,sans-serif;'
            . 'color:#ffffff;text-decoration:none;border-radius:6px">' . e($b[0]) . '</a></td></tr></table>';
    }
    foreach ($c['despues'] as $p) $h .= $par($p);
    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;padding:0;background:#f3f6fa">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f6fa"><tr><td align="center" style="padding:20px 10px">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border:1px solid #d6dee8;border-radius:10px;font-family:Arial,sans-serif">'
        . '<tr><td style="background:#1f4e79;border-radius:10px 10px 0 0;padding:16px 24px;color:#ffffff">'
        . '<div style="font:700 22px Arial,sans-serif;letter-spacing:1px">BINACOR</div>'
        . '<div style="font-size:13px;opacity:.9">Programa Emprendedores</div></td></tr>'
        . '<tr><td style="padding:22px 24px 10px">'
        . ($c['titulo'] ? '<h1 style="margin:0 0 14px;font:700 20px Arial,sans-serif;color:#1f4e79">' . e($c['titulo']) . '</h1>' : '')
        . $h . '</td></tr>'
        . '<tr><td style="padding:12px 24px 18px;border-top:1px solid #e6ebf1;font-size:12px;color:#6b7785;line-height:1.5">'
        . e(EMPRESA) . '<br>WhatsApp 998 370 501 · ' . e(ADMIN) . '<br>Av. Bolivia 148, tienda 619, Cercado de Lima'
        . ($c['baja'] ? '<br><a href="' . e($c['baja']) . '" style="color:#6b7785">Dejar de recibir ofertas</a>' : '')
        . '</td></tr></table></td></tr></table></body></html>';

    $lim = 'b' . token(8);
    $cuerpo = "--$lim\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($t))
        . "--$lim\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$lim--\r\n";
    $cab = implode("\r\n", [
        'From: Binacor <' . REMITENTE . '>',
        'Reply-To: ' . $responder_a,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $lim . '"',
    ]);
    if (defined('PRUEBA_CORREO')) { file_put_contents(PRUEBA_CORREO, "To: $para\nSubject: $asunto\n$cab\n\n$cuerpo\n\n", FILE_APPEND); return true; }
    return @mail($para, mb_encode_mimeheader($asunto, 'UTF-8'), $cuerpo, $cab, '-f' . REMITENTE);
}

function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function buscar(&$db, $id) {
    foreach ($db['r'] as $i => $r) if ((int) $r['id'] === (int) $id) return $i;
    return -1;
}
