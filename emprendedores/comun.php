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
const WEB          = 'https://binacorsac.com/laptops/emprendedores/';
const HUELLA_EXCEL = 'e43672df45cc5d88aa5970c52f45066ddcb07180a91d41bfda52d6d29aac0a24';
const MARCA_LISTA  = 'Lista exclusiva para emprendedores registrados de Binacor';  // el Excel la trae; se reemplaza por el nombre
const MARCAS_ANTES = ['Lista exclusiva para revendedores registrados de Binacor'];   // listas subidas antes del cambio de nombre

date_default_timezone_set('America/Lima');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

function carpeta_datos() {
    static $dir = null;
    if ($dir !== null) return $dir;
    $fuera = dirname(__DIR__, 3) . '/revendedores_datos';      // /home/<usuario>/revendedores_datos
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

function enviar_correo($para, $asunto, $cuerpo, $responder_a = ADMIN) {
    $cab = implode("\r\n", [
        'From: Binacor <' . REMITENTE . '>',
        'Reply-To: ' . $responder_a,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ]);
    return @mail($para, mb_encode_mimeheader($asunto, 'UTF-8'), $cuerpo, $cab, '-f' . REMITENTE);
}

function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function buscar(&$db, $id) {
    foreach ($db['r'] as $i => $r) if ((int) $r['id'] === (int) $id) return $i;
    return -1;
}
