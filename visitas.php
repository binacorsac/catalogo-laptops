<?php
/*
 * CONTADOR PRIVADO DE VISITAS de binacorsac.com (las cifras solo se ven en la hoja "Visitas" del Excel).
 *   POST a=ver  p=principal|laptops|catalogo|promociones|suministros  r=google|facebook|...   (lo envía visitas.js)
 *   POST a=wa                       pulsó un enlace de WhatsApp
 *   GET  a=lista  con cabecera X-Clave: cifras por día (texto separado por tabulaciones)
 *
 * Cada persona cuenta una sola vez por día (y una vez por página). No se guarda la IP: solo una huella del día,
 * calculada con una sal al azar que se borra al día siguiente junto con las huellas.
 * Datos en la carpeta privada (fuera de public_html): visitas.json
 */
require __DIR__ . '/emprendedores/comun.php';
header('Cache-Control: no-store');

const PAGINAS  = ['principal', 'laptops', 'catalogo', 'promociones', 'suministros'];
const ORIGENES = ['google', 'facebook', 'instagram', 'tiktok', 'whatsapp', 'otro', 'directo'];

function responder($cod, $txt = '') {
    http_response_code($cod);
    header('Content-Type: text/plain; charset=utf-8');
    echo $txt;
    exit;
}

function con_visitas(callable $fn) {
    $dir = carpeta_datos();
    if (!$dir) responder(500, 'sin carpeta de datos');
    $ruta = $dir . '/visitas.json';
    $f = fopen($ruta, 'c+');
    if (!$f) responder(500, 'sin acceso a los datos');
    flock($f, LOCK_EX);
    $txt = stream_get_contents($f);
    $db = $txt ? json_decode($txt, true) : null;
    if (!is_array($db)) {
        if ($txt) @copy($ruta, $dir . '/visitas.dañado.' . date('Ymd_His') . '.json');
        $db = ['dias' => [], 'hoy' => ['fecha' => '', 'sal' => '', 'h' => []]];
    }
    $antes = json_encode($db);
    $res = $fn($db);
    if (json_encode($db) !== $antes) {
        ftruncate($f, 0); rewind($f);
        fwrite($f, json_encode($db));
        fflush($f);
    }
    flock($f, LOCK_UN); fclose($f);
    return $res;
}

$a = $_REQUEST['a'] ?? '';

if (($a === 'ver' || $a === 'wa') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    // robots y programas: no cuentan
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|monitor|curl|wget|python|java\/|go-http|scrap/i', $ua)) responder(204);
    // solo desde nuestras páginas
    $o = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $limpio = function ($h) { return preg_replace('/^www\.|:\d+$/', '', strtolower((string) $h)); };
    if ($o !== '' && $limpio(parse_url($o, PHP_URL_HOST)) !== $limpio($_SERVER['HTTP_HOST'] ?? '')) responder(204);

    $p = (string) ($_POST['p'] ?? '');
    if ($a === 'ver' && !in_array($p, PAGINAS, true)) responder(400, 'pagina');
    $r = (string) ($_POST['r'] ?? '');
    if (!in_array($r, ORIGENES, true)) $r = 'directo';

    con_visitas(function (&$db) use ($a, $p, $r, $ua) {
        $dia = date('Y-m-d');
        if ($db['hoy']['fecha'] !== $dia) {                                  // día nuevo: se borran sal y huellas
            $db['hoy'] = ['fecha' => $dia, 'sal' => token(16), 'h' => []];
            $limite = date('Y-m-d', strtotime('-400 days'));                 // guarda ~13 meses
            foreach (array_keys($db['dias']) as $d) if ($d < $limite) unset($db['dias'][$d]);
        }
        $k = substr(hash_hmac('sha256', ip() . '|' . $ua, $db['hoy']['sal']), 0, 16);
        if (!isset($db['hoy']['h'][$k])) {
            if ($a === 'wa' || count($db['hoy']['h']) >= 20000) return;      // sin visita previa, o freno ante abusos
            $db['hoy']['h'][$k] = [];
            $db['dias'][$dia]['personas'] = ($db['dias'][$dia]['personas'] ?? 0) + 1;
            $db['dias'][$dia]['o'][$r] = ($db['dias'][$dia]['o'][$r] ?? 0) + 1;
        }
        $que = $a === 'wa' ? 'wa' : $p;
        if (in_array($que, $db['hoy']['h'][$k], true)) return;               // ya contó hoy
        $db['hoy']['h'][$k][] = $que;
        $db['dias'][$dia]['p'][$que] = ($db['dias'][$dia]['p'][$que] ?? 0) + 1;
    });
    responder(204);
}

if ($a === 'lista') {
    if (bloqueado('api', 10)) responder(429, 'ERROR: demasiados intentos fallidos; espere una hora.');
    $clave = (string) ($_SERVER['HTTP_X_CLAVE'] ?? '');
    if ($clave === '' || !hash_equals(HUELLA_EXCEL, hash('sha256', $clave))) { anotar_fallo('api'); responder(403, 'ERROR: clave del Excel incorrecta.'); }
    $db = con_visitas(function (&$db) { return $db; });
    $dias = $db['dias'];
    $out = [implode("\t", array_merge(['fecha', 'personas', 'whatsapp'], PAGINAS, array_map(function ($x) { return 'de_' . $x; }, ORIGENES)))];
    if ($dias) {
        // del último día al primero, con los días sin visitas en cero
        for ($d = date('Y-m-d'), $fin = min(array_keys($dias)); $d >= $fin; $d = date('Y-m-d', strtotime("$d -1 day"))) {
            $v = $dias[$d] ?? [];
            $fila = [$d, $v['personas'] ?? 0, $v['p']['wa'] ?? 0];
            foreach (PAGINAS as $x) $fila[] = $v['p'][$x] ?? 0;
            foreach (ORIGENES as $x) $fila[] = $v['o'][$x] ?? 0;
            $out[] = implode("\t", $fila);
        }
    }
    responder(200, implode("\n", $out));
}

responder(400, 'accion');
