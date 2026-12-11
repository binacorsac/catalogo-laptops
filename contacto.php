<?php
/*
 * Formulario "Contáctanos" de binacorsac.com
 * 1. Envía la consulta a ventas@binacorsac.com con mail() del hosting.
 * 2. Guarda el contacto en una base CSV privada, FUERA de public_html
 *    (nadie la puede abrir desde internet):  /home/<usuario>/contactos_web/contactos.csv
 *    Se descarga desde el Administrador de archivos del cPanel y se abre con Excel.
 * Responde JSON {ok:true} o {ok:false, error:"..."}.
 */
const DESTINO   = 'ventas@binacorsac.com';
const REMITENTE = 'ventas@binacorsac.com';   // debe ser una cuenta del dominio
const WHATSAPP  = '998 370 501';

date_default_timezone_set('America/Lima');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function responder($ok, $error = '') {
    echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    responder(false, 'Método no permitido.');
}

// anti-spam: campo trampa lleno -> robot (se le dice que sí, pero no se envía nada)
if (!empty($_POST['sitio'])) {
    responder(true);
}
// 't' = milisegundos que la persona tardó en llenar (lo mide su navegador; no depende de la hora del equipo)
$t = isset($_POST['t']) ? (int) $_POST['t'] : -1;
if ($t >= 0 && $t < 3000) {
    responder(false, 'Por favor espera unos segundos y vuelve a enviar.');
}

function campo($n, $max) {
    $v = isset($_POST[$n]) ? trim((string) $_POST[$n]) : '';
    $v = str_replace(["\r", "\0"], '', $v);
    return mb_substr($v, 0, $max, 'UTF-8');
}

$nombre   = str_replace("\n", ' ', campo('nombre', 100));
$correo   = str_replace("\n", '', campo('correo', 150));
$telefono = str_replace("\n", ' ', campo('telefono', 30));
$mensaje  = campo('mensaje', 3000);
$promos   = !empty($_POST['promociones']) ? 'Sí' : 'No';

if ($nombre === '' || $mensaje === '') {
    responder(false, 'Completa tu nombre y el mensaje.');
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    responder(false, 'Revisa tu correo electrónico.');
}

$fecha = date('d/m/Y H:i');

// ---- 1. base de contactos (CSV para Excel: separador ; y UTF-8 con BOM) ----
function celda($v) {
    // evita que Excel interprete el texto como formula
    return preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v;
}
function carpeta_contactos() {
    // 1º opción: al lado de public_html (fuera de internet)
    $fuera = dirname(__DIR__) . '/contactos_web';
    if (is_dir($fuera) || @mkdir($fuera, 0750, true)) {
        if (is_writable($fuera)) return $fuera;
    }
    // 2º opción (si el hosting no deja escribir fuera): dentro de public_html, bloqueada
    $dentro = __DIR__ . '/contactos_web';
    if (!is_dir($dentro) && !@mkdir($dentro, 0750, true)) return false;
    if (!file_exists($dentro . '/.htaccess')) {
        @file_put_contents($dentro . '/.htaccess',
            "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists($dentro . '/index.html')) @file_put_contents($dentro . '/index.html', '');
    return is_writable($dentro) ? $dentro : false;
}
function guardar_contacto(array $fila) {
    $dir = carpeta_contactos();
    if (!$dir) return false;
    $ruta  = $dir . '/contactos.csv';
    $nuevo = !file_exists($ruta);
    $f = @fopen($ruta, 'a');
    if (!$f) return false;
    flock($f, LOCK_EX);
    if ($nuevo) {
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['Fecha', 'Nombre', 'Correo', 'Teléfono', 'Mensaje', 'Acepta promociones'], ';', '"', '');
    }
    fputcsv($f, array_map('celda', $fila), ';', '"', '');
    flock($f, LOCK_UN);
    fclose($f);
    return true;
}
$guardado = guardar_contacto([$fecha, $nombre, $correo, $telefono, str_replace("\n", ' / ', $mensaje), $promos]);

// ---- 2. correo a ventas ----
$asunto = 'Consulta web de ' . $nombre;
$cuerpo = "Nueva consulta desde binacorsac.com\n"
        . "------------------------------------\n"
        . "Nombre:       $nombre\n"
        . "Correo:       $correo\n"
        . "Teléfono:     " . ($telefono !== '' ? $telefono : '-') . "\n"
        . "Promociones:  $promos\n"
        . "Fecha:        $fecha\n\n"
        . "Mensaje:\n$mensaje\n"
        . ($guardado ? '' : "\n(Aviso: este contacto NO se pudo guardar en la base contactos.csv)\n");

$cabeceras = implode("\r\n", [
    'From: Web Binacor <' . REMITENTE . '>',
    'Reply-To: ' . mb_encode_mimeheader($nombre, 'UTF-8') . ' <' . $correo . '>',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
]);

$enviado = mail(DESTINO, mb_encode_mimeheader($asunto, 'UTF-8'), $cuerpo, $cabeceras, '-f' . REMITENTE);

if ($enviado) {
    responder(true);
}
responder(false, 'No se pudo enviar en este momento. Escríbenos por WhatsApp al ' . WHATSAPP . '.');
