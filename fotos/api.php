<?php
/*
 * FOTOS DE PRODUCTOS - página privada https://binacorsac.com/fotos/
 *   POST a=entrar  clave=...            abre la sesión de este navegador (180 días)
 *   POST a=salir
 *   GET  a=estado                       ¿este navegador tiene sesión?
 *   POST a=subir&n=CODIGO[&t=segundos]  cuerpo = la imagen; reemplaza la foto de ese producto
 *   POST a=quitar&n=CODIGO              retira la foto propia (va a la papelera privada)
 *   GET  a=lista                        fotos, huellas y retiradas (para la copia de la PC)
 *
 * Todas las fotos propias van en UNA sola carpeta: public_html/catalogo-datos/fotos
 * (la lee catalogo-datos/fotos.php y la usan laptops, promociones y catálogo por pedido).
 * Entrada: la misma clave del Excel (cabecera X-Clave, o la sesión del navegador). Este código es público: sin claves.
 */
require __DIR__ . '/../emprendedores/comun.php';
header('Cache-Control: no-store');

const GALLETA  = 'binacor_fotos';
const DIAS     = 180;
const MAX_FOTO = 5242880;      // 5 MB
const LADO_MIN = 300;

function responder($cod, $datos) {
    http_response_code($cod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fallo($cod, $texto) { responder($cod, ['ok' => false, 'error' => $texto]); }

$privada = carpeta_datos();
if (!$privada) fallo(500, 'No se pudo usar la carpeta privada del hosting.');
$dir = dirname(__DIR__) . '/catalogo-datos/fotos';
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) fallo(500, 'No se pudo usar la carpeta de fotos del hosting.');

/* Lee y modifica un .json privado con bloqueo. */
function con_json($ruta, callable $fn) {
    $f = fopen($ruta, 'c+');
    if (!$f) fallo(500, 'No se pudo abrir el registro de fotos.');
    flock($f, LOCK_EX);
    $d = json_decode((string) stream_get_contents($f), true);
    if (!is_array($d)) $d = [];
    $antes = json_encode($d);
    $res = $fn($d);
    if (json_encode($d) !== $antes) { ftruncate($f, 0); rewind($f); fwrite($f, json_encode($d)); fflush($f); }
    flock($f, LOCK_UN); fclose($f);
    return $res;
}
function norma($s) { return preg_replace('/[^a-z0-9]/', '', strtolower((string) $s)); }
function galleta($valor, $vence) {
    setcookie(GALLETA, $valor, ['expires' => $vence, 'path' => '/fotos/', 'httponly' => true, 'samesite' => 'Strict',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
}
function clave_correcta($c) { return $c !== '' && hash_equals(HUELLA_EXCEL, hash('sha256', $c)); }

$sesiones = $privada . '/fotos_sesiones.json';
$retiradas = $privada . '/fotos_retiradas.json';
$accion = (string) ($_GET['a'] ?? '');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

/* Los cambios solo se aceptan desde nuestra propia página (o desde la PC, que no manda Origin). */
if ($post && !empty($_SERVER['HTTP_ORIGIN'])) {
    $o = parse_url($_SERVER['HTTP_ORIGIN']);
    $de = ($o['host'] ?? '') . (isset($o['port']) ? ':' . $o['port'] : '');
    if (strcasecmp($de, (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 0) fallo(403, 'Origen no permitido.');
}

if ($accion === 'entrar' && $post) {
    if (bloqueado('fotos', 8)) fallo(429, 'Demasiados intentos fallidos; espera una hora.');
    if (!clave_correcta(trim((string) ($_POST['clave'] ?? '')))) { anotar_fallo('fotos'); fallo(403, 'La clave no es correcta.'); }
    $t = token(32);
    $vence = time() + DIAS * 86400;
    con_json($sesiones, function (&$d) use ($t, $vence) {
        foreach ($d as $k => $v) if ($v < time()) unset($d[$k]);
        $d[hash('sha256', $t)] = $vence;
    });
    galleta($t, $vence);
    responder(200, ['ok' => true]);
}

/* ---- ¿puede entrar? ---- */
$dentro = false;
$cab = (string) ($_SERVER['HTTP_X_CLAVE'] ?? '');
$gal = (string) ($_COOKIE[GALLETA] ?? '');
if ($cab !== '') {
    if (bloqueado('fotos', 8)) fallo(429, 'Demasiados intentos fallidos; espera una hora.');
    $dentro = clave_correcta($cab);
    if (!$dentro) anotar_fallo('fotos');
} elseif ($gal !== '') {
    $dentro = con_json($sesiones, function (&$d) use ($gal) { return ($d[hash('sha256', $gal)] ?? 0) > time(); });
}
if ($accion === 'estado') responder(200, ['ok' => true, 'dentro' => $dentro]);
if (!$dentro) fallo(403, 'Falta entrar con la clave.');

if ($accion === 'salir' && $post) {
    con_json($sesiones, function (&$d) use ($gal) { unset($d[hash('sha256', $gal)]); });
    galleta('', time() - 3600);
    responder(200, ['ok' => true]);
}

if ($accion === 'lista') {
    $fotos = [];
    foreach (scandir($dir) as $f) {
        if (!preg_match('/\.(jpe?g|png|webp)$/i', $f)) continue;
        $fotos[$f] = ['t' => filemtime("$dir/$f"), 'h' => md5_file("$dir/$f")];
    }
    $q = con_json($retiradas, function (&$d) { return $d; });
    responder(200, ['ok' => true, 'fotos' => (object) $fotos, 'retiradas' => (object) $q]);
}

/* ---- subir o quitar: nombre del producto ---- */
$n = (string) ($_GET['n'] ?? '');
if (!$post || !in_array($accion, ['subir', 'quitar'], true)) fallo(400, 'Acción no válida.');
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', $n) || norma($n) === '') fallo(400, 'El código del producto no es válido.');

/* La foto anterior del mismo producto no se borra: va a la papelera privada. */
function retirar_anterior($dir, $privada, $n) {
    $pap = $privada . '/fotos_papelera';
    if (!is_dir($pap)) @mkdir($pap, 0750, true);
    $cuantas = 0;
    foreach (scandir($dir) as $f) {
        if (!preg_match('/^(.+)\.(jpe?g|png|webp)$/i', $f, $m) || norma($m[1]) !== norma($n)) continue;
        if (!@rename("$dir/$f", $pap . '/' . date('Ymd_His') . '_' . $f)) fallo(500, 'No se pudo retirar la foto anterior.');
        $cuantas++;
    }
    return $cuantas;
}

if ($accion === 'quitar') {
    $c = retirar_anterior($dir, $privada, $n);
    if ($c) con_json($retiradas, function (&$d) use ($n) { $d[norma($n)] = time(); });
    responder(200, ['ok' => true, 'quitadas' => $c]);
}

$bin = (string) file_get_contents('php://input', false, null, 0, MAX_FOTO + 1);
if (strlen($bin) > MAX_FOTO) fallo(413, 'La foto pesa más de 5 MB.');
$info = @getimagesizefromstring($bin);
$ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
if ($ext === '') fallo(400, 'El archivo no es una foto válida.');
if (max($info[0], $info[1]) < LADO_MIN) fallo(400, 'La foto es muy chica.');

$tmp = "$dir/.$n." . token(4) . '.tmp';
if (file_put_contents($tmp, $bin) !== strlen($bin)) { @unlink($tmp); fallo(500, 'No se pudo guardar la foto en el hosting.'); }
retirar_anterior($dir, $privada, $n);
if (!rename($tmp, "$dir/$n.$ext")) { @unlink($tmp); fallo(500, 'No se pudo guardar la foto en el hosting.'); }
$t = (int) ($_GET['t'] ?? 0);
if ($t > 1500000000 && $t <= time()) @touch("$dir/$n.$ext", $t);      // la PC conserva la fecha original
@chmod("$dir/$n.$ext", 0644);
con_json($retiradas, function (&$d) use ($n) { unset($d[norma($n)]); });
clearstatcache();
responder(200, ['ok' => true, 'foto' => 'fotos/' . rawurlencode("$n.$ext") . '?v=' . filemtime("$dir/$n.$ext")]);
