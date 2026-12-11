<?php
/*
 * "LO MÁS CONSULTADO" - contador de consultas por WhatsApp (solo laptops).
 *   POST a=contar   codigo=211026  pn=NX.DE2AA.001  origen=tabla|oferta    (lo envía la página al pulsar WhatsApp)
 *   GET  a=top      orden de los códigos más consultados en 30 días (sin cifras; lo usa la página)
 *   GET  a=lista    con cabecera X-Clave: cifras por laptop para el Excel (texto separado por tabulaciones)
 *
 * No guarda datos personales: una misma persona cuenta una sola vez por laptop y por día; para eso se
 * guarda solo una huella cifrada del día, que se borra al día siguiente.
 * Datos en la carpeta privada (fuera de public_html): consultas.json
 */
require __DIR__ . '/../emprendedores/comun.php';
header('Cache-Control: no-store');

function responder($cod, $tipo, $txt) {
    http_response_code($cod);
    header('Content-Type: ' . $tipo . '; charset=utf-8');
    echo $txt;
    exit;
}

/* Lee y modifica consultas.json con bloqueo. */
function con_consultas(callable $fn) {
    $dir = carpeta_datos();
    if (!$dir) responder(500, 'text/plain', 'sin carpeta de datos');
    $f = fopen($dir . '/consultas.json', 'c+');
    flock($f, LOCK_EX);
    $txt = stream_get_contents($f);
    $db = $txt ? json_decode($txt, true) : null;
    if (!is_array($db)) $db = ['dias' => [], 'pn' => [], 'ultima' => [], 'vistos' => ['fecha' => '', 'h' => []]];
    $antes = json_encode($db);
    $res = $fn($db);
    if (json_encode($db) !== $antes) {
        ftruncate($f, 0); rewind($f);
        fwrite($f, json_encode($db, JSON_UNESCAPED_UNICODE));
        fflush($f);
    }
    flock($f, LOCK_UN); fclose($f);
    return $res;
}

/* Suma por código en los últimos $n días. */
function suma_dias(array $db, $n) {
    $desde = date('Y-m-d', strtotime('-' . ($n - 1) . ' days'));
    $t = [];
    foreach ($db['dias'] as $dia => $cods) {
        if ($dia < $desde) continue;
        foreach ($cods as $c => $k) $t[$c] = ($t[$c] ?? 0) + $k;
    }
    return $t;
}

$a = $_REQUEST['a'] ?? '';

if ($a === 'contar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $cod = (string) ($_POST['codigo'] ?? '');
    $pn = strtoupper(substr(preg_replace('/[^A-Za-z0-9#.\/_-]/', '', (string) ($_POST['pn'] ?? '')), 0, 40));
    if (!preg_match('/^2\d{5}$/', $cod)) responder(400, 'text/plain', 'codigo');
    $hoy = date('Y-m-d');
    $huella = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . "|$cod|$hoy|" . HUELLA_EXCEL), 0, 20);
    con_consultas(function (&$db) use ($cod, $pn, $hoy, $huella) {
        if ($db['vistos']['fecha'] !== $hoy) $db['vistos'] = ['fecha' => $hoy, 'h' => []];   // las huellas duran un día
        if (isset($db['vistos']['h'][$huella])) return;                                      // ya contó hoy
        if (count($db['vistos']['h']) > 20000) return;                                       // freno ante abusos
        $db['vistos']['h'][$huella] = 1;
        $db['dias'][$hoy][$cod] = ($db['dias'][$hoy][$cod] ?? 0) + 1;
        if ($pn !== '') $db['pn'][$cod] = $pn;
        $db['ultima'][$cod] = date('Y-m-d H:i');
        $limite = date('Y-m-d', strtotime('-400 days'));                                       // guarda ~13 meses
        foreach (array_keys($db['dias']) as $d) if ($d < $limite) unset($db['dias'][$d]);
    });
    responder(204, 'text/plain', '');
}

if ($a === 'top') {
    header('Cache-Control: public, max-age=300');
    $db = con_consultas(function (&$db) { return $db; });
    $t = suma_dias($db, 30);
    // mismo Part Number (varios lotes) = un solo modelo: se ordena por el total del modelo
    $porPN = [];
    foreach ($t as $c => $k) { $g = $db['pn'][$c] ?? $c; $porPN[$g] = ($porPN[$g] ?? 0) + $k; }
    $cods = array_keys($t);
    usort($cods, function ($x, $y) use ($t, $porPN, $db) {
        $gx = $porPN[$db['pn'][$x] ?? $x]; $gy = $porPN[$db['pn'][$y] ?? $y];
        return $gy <=> $gx ?: $t[$y] <=> $t[$x] ?: strcmp($x, $y);
    });
    responder(200, 'application/json', json_encode(['orden' => array_map('strval', array_slice($cods, 0, 200))]));
}

if ($a === 'lista') {
    if (bloqueado('api', 10)) responder(429, 'text/plain', 'ERROR: demasiados intentos fallidos; espere una hora.');
    $clave = (string) ($_SERVER['HTTP_X_CLAVE'] ?? '');
    if ($clave === '' || !hash_equals(HUELLA_EXCEL, hash('sha256', $clave))) { anotar_fallo('api'); responder(403, 'text/plain', 'ERROR: clave del Excel incorrecta.'); }
    $db = con_consultas(function (&$db) { return $db; });
    $d7 = suma_dias($db, 7); $d30 = suma_dias($db, 30); $tot = suma_dias($db, 400);
    $out = ["Código\tPart Number\t7 días\t30 días\tTotal\tÚltima consulta"];
    foreach ($tot as $c => $k) $out[] = implode("\t", [$c, $db['pn'][$c] ?? '', $d7[$c] ?? 0, $d30[$c] ?? 0, $k, $db['ultima'][$c] ?? '']);
    responder(200, 'text/plain', implode("\n", $out));
}

responder(400, 'text/plain', 'accion');
