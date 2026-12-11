<?php
/*
 * LIBRO DE RECLAMACIONES VIRTUAL de binacorsac.com
 * (Código de Protección y Defensa del Consumidor - Ley 29571 y su reglamento)
 *
 * 1. Asigna un número correlativo a cada hoja (000001-2026, 000002-2026, ...).
 * 2. Guarda la hoja FUERA de public_html (nadie la puede abrir desde internet):
 *      /home/<usuario>/libro_reclamaciones/reclamaciones.csv     (todas, para Excel)
 *      /home/<usuario>/libro_reclamaciones/hojas/000001-2026.txt (cada hoja completa)
 *    Consérvelas al menos 2 años.
 * 3. Envía la hoja al consumidor (su constancia) y a RECLAMOS.
 * Responde JSON {ok:true, numero, fecha, limite} o {ok:false, error}.
 */
const RECLAMOS  = 'reclamos@binacorsac.com';   // recibe las hojas; debe existir en cPanel > Cuentas de correo
const REMITENTE = 'reclamos@binacorsac.com';   // debe ser una cuenta del dominio
const EMPRESA   = 'BINARY CORPORATION S.A.C. (BINACOR)';
const RUC       = '20555780525';
const DOMICILIO = 'Av. Bolivia 148, tienda 619, Pje. H, Primer Piso - Cercado de Lima, Lima';
const PLAZO     = 15;                          // días hábiles para responder

date_default_timezone_set('America/Lima');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function responder(array $r) {
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}
function error_($msg) { responder(['ok' => false, 'error' => $msg]); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    error_('Método no permitido.');
}

// anti-spam: campo trampa lleno -> robot (se le dice que sí, pero no se registra nada)
if (!empty($_POST['sitio'])) {
    responder(['ok' => true, 'numero' => '-', 'fecha' => '-', 'limite' => '-']);
}
// 't' = milisegundos que la persona tardó en llenar (lo mide su navegador; no depende de la hora del equipo).
// Una persona real nunca recibe un falso "registrado": si fue muy rápido, se le pide reenviar.
$t = isset($_POST['t']) ? (int) $_POST['t'] : -1;
if ($t >= 0 && $t < 5000) {
    error_('Por favor espere unos segundos y vuelva a enviar.');
}

function campo($n, $max, $linea = true) {
    $v = isset($_POST[$n]) ? trim((string) $_POST[$n]) : '';
    $v = str_replace(["\r", "\0"], '', $v);
    if ($linea) $v = str_replace("\n", ' ', $v);
    return mb_substr($v, 0, $max, 'UTF-8');
}

$d = [
    'nombre'    => campo('nombre', 120),
    'tipo_doc'  => campo('tipo_doc', 20),
    'num_doc'   => campo('num_doc', 20),
    'domicilio' => campo('domicilio', 200),
    'telefono'  => campo('telefono', 30),
    'correo'    => campo('correo', 150),
    'menor'     => !empty($_POST['menor']) ? 'Sí' : 'No',
    'apoderado' => campo('apoderado', 120),
    'bien'      => campo('bien', 20),
    'monto'     => campo('monto', 20),
    'desc_bien' => campo('desc_bien', 500, false),
    'tipo'      => campo('tipo', 20),
    'detalle'   => campo('detalle', 3000, false),
    'pedido'    => campo('pedido', 1500, false),
    'comprob'   => campo('comprobante', 60),
];

// ---- validación ----
if ($d['nombre'] === '' || $d['num_doc'] === '' || $d['domicilio'] === '') error_('Complete su nombre, documento y domicilio.');
if (!in_array($d['tipo_doc'], ['DNI', 'Carné de extranjería', 'Pasaporte', 'RUC'], true)) error_('Elija el tipo de documento.');
if ($d['tipo_doc'] === 'DNI' && !preg_match('/^\d{8}$/', $d['num_doc'])) error_('El DNI debe tener 8 números.');
if ($d['tipo_doc'] === 'RUC' && !preg_match('/^\d{11}$/', $d['num_doc'])) error_('El RUC debe tener 11 números.');
if (!filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) error_('Revise su correo electrónico: ahí le enviaremos la constancia.');
if ($d['menor'] === 'Sí' && $d['apoderado'] === '') error_('Si es menor de edad, escriba el nombre de su padre, madre o apoderado.');
if (!in_array($d['bien'], ['Producto', 'Servicio'], true)) error_('Indique si se trata de un producto o un servicio.');
if ($d['desc_bien'] === '') error_('Describa el producto o servicio.');
if ($d['monto'] !== '' && !preg_match('/^\d{1,7}([.,]\d{1,2})?$/', $d['monto'])) error_('Escriba el monto solo con números (ej. 1250.50).');
if (!in_array($d['tipo'], ['Reclamo', 'Queja'], true)) error_('Indique si es un reclamo o una queja.');
if ($d['detalle'] === '' || $d['pedido'] === '') error_('Complete el detalle y su pedido.');
if (empty($_POST['acepto'])) error_('Marque la casilla de conformidad para enviar.');

// ---- carpeta privada ----
function carpeta() {
    $fuera = dirname(__DIR__) . '/libro_reclamaciones';
    if ((is_dir($fuera) || @mkdir($fuera, 0750, true)) && is_writable($fuera)) return $fuera;
    $dentro = __DIR__ . '/libro_reclamaciones';   // si el hosting no deja escribir fuera: dentro, bloqueada
    if (!is_dir($dentro) && !@mkdir($dentro, 0750, true)) return false;
    if (!file_exists($dentro . '/.htaccess')) {
        @file_put_contents($dentro . '/.htaccess',
            "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists($dentro . '/index.html')) @file_put_contents($dentro . '/index.html', '');
    return is_writable($dentro) ? $dentro : false;
}
$dir = carpeta();
if (!$dir) error_('No se pudo registrar en este momento. Por favor escríbanos a ' . RECLAMOS . '.');
if (!is_dir($dir . '/hojas')) @mkdir($dir . '/hojas', 0750, true);

// ---- número correlativo (con bloqueo para que dos envíos no tomen el mismo número) ----
$anio = date('Y');
$fc = fopen($dir . '/correlativo.txt', 'c+');
flock($fc, LOCK_EX);
$actual = trim(stream_get_contents($fc));
[$anioGuardado, $n] = array_pad(explode(':', $actual), 2, 0);
$n = ($anioGuardado === $anio) ? (int) $n + 1 : 1;     // reinicia cada año
ftruncate($fc, 0); rewind($fc); fwrite($fc, "$anio:$n"); fflush($fc);
flock($fc, LOCK_UN); fclose($fc);
$numero = str_pad((string) $n, 6, '0', STR_PAD_LEFT) . '-' . $anio;

// ---- fecha límite: 15 días hábiles (sin sábados, domingos ni feriados nacionales) ----
function feriados($y) {
    // feriados nacionales de Perú: revise esta lista si el Congreso agrega uno nuevo
    $f = ["$y-01-01", "$y-05-01", "$y-06-07", "$y-06-29", "$y-07-23", "$y-07-28", "$y-07-29", "$y-08-06",
          "$y-08-30", "$y-10-08", "$y-11-01", "$y-12-08", "$y-12-09", "$y-12-25"];
    $pascua = domingo_pascua($y);                 // Jueves y Viernes Santo
    $f[] = date('Y-m-d', $pascua - 3 * 86400);
    $f[] = date('Y-m-d', $pascua - 2 * 86400);
    return $f;
}
function domingo_pascua($y) {                     // domingo de Pascua (algoritmo de Gauss)
    $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4;
    $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451); $mes = intdiv($h + $l - 7 * $m + 114, 31);
    $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
    return mktime(12, 0, 0, $mes, $dia, $y);
}
$dia = mktime(12, 0, 0);
$habiles = 0;
$fer = array_merge(feriados((int) $anio), feriados((int) $anio + 1));
while ($habiles < PLAZO) {
    $dia += 86400;
    if ((int) date('N', $dia) <= 5 && !in_array(date('Y-m-d', $dia), $fer, true)) $habiles++;
}
$limite = date('d/m/Y', $dia);
$fecha  = date('d/m/Y H:i');

// ---- hoja de reclamación (texto) ----
$hoja = "LIBRO DE RECLAMACIONES - HOJA DE RECLAMACIÓN N° $numero\n"
      . "Fecha: $fecha\n"
      . EMPRESA . " | RUC " . RUC . "\n" . DOMICILIO . "\n"
      . "==============================================================\n"
      . "1. IDENTIFICACIÓN DEL CONSUMIDOR RECLAMANTE\n"
      . "   Nombre:     {$d['nombre']}\n"
      . "   Documento:  {$d['tipo_doc']} {$d['num_doc']}\n"
      . "   Domicilio:  {$d['domicilio']}\n"
      . "   Teléfono:   " . ($d['telefono'] ?: '-') . "\n"
      . "   Correo:     {$d['correo']}\n"
      . "   Menor de edad: {$d['menor']}" . ($d['menor'] === 'Sí' ? "  -  Padre, madre o apoderado: {$d['apoderado']}" : '') . "\n\n"
      . "2. IDENTIFICACIÓN DEL BIEN CONTRATADO\n"
      . "   Tipo:       {$d['bien']}\n"
      . "   Monto reclamado: " . ($d['monto'] !== '' ? 'S/ ' . $d['monto'] : '-') . "\n"
      . "   Comprobante: " . ($d['comprob'] ?: '-') . "\n"
      . "   Descripción: {$d['desc_bien']}\n\n"
      . "3. DETALLE DE LA RECLAMACIÓN Y PEDIDO DEL CONSUMIDOR\n"
      . "   Tipo:       {$d['tipo']}\n"
      . "   Detalle:\n   " . str_replace("\n", "\n   ", $d['detalle']) . "\n"
      . "   Pedido:\n   " . str_replace("\n", "\n   ", $d['pedido']) . "\n\n"
      . "4. OBSERVACIONES Y ACCIONES ADOPTADAS POR EL PROVEEDOR\n"
      . "   (Se comunicará la respuesta al correo del consumidor a más tardar el $limite)\n"
      . "==============================================================\n"
      . "* RECLAMO: disconformidad relacionada a los productos o servicios.\n"
      . "* QUEJA: disconformidad no relacionada a los productos o servicios; o malestar o\n"
      . "  descontento respecto a la atención al público.\n"
      . "* La formulación del reclamo no impide acudir a otras vías de solución de controversias\n"
      . "  ni es requisito previo para interponer una denuncia ante el INDECOPI.\n"
      . "* El proveedor deberá dar respuesta al reclamo o queja en un plazo no mayor a\n"
      . "  quince (15) días hábiles improrrogables.\n";

file_put_contents($dir . '/hojas/' . $numero . '.txt', "\xEF\xBB\xBF" . $hoja, LOCK_EX);

function celda($v) { return preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v; }
$ruta = $dir . '/reclamaciones.csv';
$nuevo = !file_exists($ruta);
$f = fopen($ruta, 'a');
flock($f, LOCK_EX);
if ($nuevo) {
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['N° Hoja', 'Fecha', 'Responder hasta', 'Tipo', 'Nombre', 'Tipo doc', 'N° doc', 'Domicilio', 'Teléfono',
                 'Correo', 'Menor', 'Apoderado', 'Bien', 'Monto S/', 'Comprobante', 'Descripción', 'Detalle', 'Pedido',
                 'Respuesta (llenar)', 'Fecha respuesta (llenar)'], ';', '"', '');
}
fputcsv($f, array_map('celda', [$numero, $fecha, $limite, $d['tipo'], $d['nombre'], $d['tipo_doc'], $d['num_doc'],
    $d['domicilio'], $d['telefono'], $d['correo'], $d['menor'], $d['apoderado'], $d['bien'], $d['monto'], $d['comprob'],
    str_replace("\n", ' / ', $d['desc_bien']), str_replace("\n", ' / ', $d['detalle']), str_replace("\n", ' / ', $d['pedido']), '', '']),
    ';', '"', '');
flock($f, LOCK_UN);
fclose($f);

// ---- correos ----
function enviar($para, $asunto, $cuerpo, $responder_a) {
    $cab = implode("\r\n", [
        'From: Binacor - Libro de Reclamaciones <' . REMITENTE . '>',
        'Reply-To: ' . $responder_a,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ]);
    return @mail($para, mb_encode_mimeheader($asunto, 'UTF-8'), $cuerpo, $cab, '-f' . REMITENTE);
}
$al_cliente = enviar($d['correo'], "Constancia de su {$d['tipo']} N° $numero - Binacor",
    "Estimado(a) {$d['nombre']}:\n\nHemos registrado su {$d['tipo']} en nuestro Libro de Reclamaciones Virtual. "
    . "Le responderemos a este correo a más tardar el $limite.\n\nEsta es su constancia:\n\n$hoja\n"
    . "Binacor - Binary Corporation S.A.C.\n" . RECLAMOS . "\n", RECLAMOS);
enviar(RECLAMOS, "NUEVO {$d['tipo']} N° $numero - responder hasta el $limite",
    "Se registró una hoja en el Libro de Reclamaciones de binacorsac.com.\n"
    . "PLAZO LEGAL: responder al consumidor a más tardar el $limite (15 días hábiles).\n"
    . "Constancia enviada al consumidor: " . ($al_cliente ? 'sí' : 'NO (envíele la hoja usted mismo)') . "\n\n$hoja",
    $d['correo']);

responder(['ok' => true, 'numero' => $numero, 'fecha' => $fecha, 'limite' => $limite, 'constancia' => $al_cliente]);
