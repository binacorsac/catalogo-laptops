<?php
/*
 * API para el Excel (Lista_Laptops.xlsm). Requiere la cabecera X-Clave (OneDrive\Binacor\revendedores_clave.txt).
 *   POST ?accion=subir        cuerpo = el .xlsx para revendedores   (cabecera opcional X-Grupo = enlace del grupo de WhatsApp)
 *   GET  ?accion=lista        registros en texto separado por tabulaciones (UTF-8)
 *   POST ?accion=clave_ia     cuerpo = clave de Anthropic del asesor virtual (o BORRAR); se guarda solo en la carpeta privada
 *   GET  ?accion=uso_ia&mes=  registro del asesor virtual (JSON por línea)
 *   POST ?accion=claves_wa    JSON {token, secreto, verificar} (o {borrar:true}) del asesor de WhatsApp; carpeta privada
 *   GET  ?accion=estado_wa&waba=  cuenta, números y plantillas de WhatsApp en Meta (solo lectura)
 */
require __DIR__ . '/comun.php';
header('Cache-Control: no-store');

function salir($cod, $txt) {
    http_response_code($cod);
    header('Content-Type: text/plain; charset=utf-8');
    echo $txt;
    exit;
}

if (bloqueado('api', 10)) salir(429, 'ERROR: demasiados intentos fallidos; espere una hora.');
$clave = (string) ($_SERVER['HTTP_X_CLAVE'] ?? '');
if ($clave === '' || !hash_equals(HUELLA_EXCEL, hash('sha256', $clave))) { anotar_fallo('api'); salir(403, 'ERROR: clave del Excel incorrecta.'); }
$dir = carpeta_datos();
if (!$dir) salir(500, 'ERROR: no se pudo usar la carpeta de datos en el hosting.');

$accion = $_GET['accion'] ?? '';

if ($accion === 'subir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $bin = file_get_contents('php://input', false, null, 0, 15 * 1024 * 1024);
    if (strlen($bin) < 1000 || substr($bin, 0, 2) !== 'PK') salir(400, 'ERROR: el archivo no es un Excel (.xlsx).');
    if (class_exists('ZipArchive')) {   // comprobar que es un xlsx de verdad
        $tmp = tempnam(sys_get_temp_dir(), 'chk'); file_put_contents($tmp, $bin);
        $z = new ZipArchive(); $ok = $z->open($tmp) === true && $z->locateName('xl/workbook.xml') !== false;
        if ($ok) $z->close();
        @unlink($tmp);
        if (!$ok) salir(400, 'ERROR: el archivo no es un Excel (.xlsx) válido.');
    }
    file_put_contents($dir . '/lista.xlsx.tmp', $bin);
    rename($dir . '/lista.xlsx.tmp', $dir . '/lista.xlsx');
    $grupo = trim((string) ($_SERVER['HTTP_X_GRUPO'] ?? ''));
    if ($grupo === '' || preg_match('#^https://chat\.whatsapp\.com/[A-Za-z0-9]+$#', $grupo)) {
        file_put_contents($dir . '/ajustes.json', json_encode(['grupo_whatsapp' => $grupo]));
    }
    salir(200, 'OK: lista subida (' . round(strlen($bin) / 1024) . ' KB)' . (class_exists('ZipArchive') ? '' : ' - aviso: el hosting no tiene ZipArchive, la lista no llevará el nombre del revendedor'));
}

if ($accion === 'clave_ia' && $_SERVER['REQUEST_METHOD'] === 'POST') {   // clave de Anthropic para el asesor virtual
    $k = trim((string) file_get_contents('php://input', false, null, 0, 500));
    if ($k === 'BORRAR') { @unlink($dir . '/ia_clave.txt'); salir(200, 'OK: clave de IA borrada; el asesor queda apagado.'); }
    if (!preg_match('/^sk-ant-[A-Za-z0-9_\-]{20,}$/', $k)) salir(400, 'ERROR: eso no parece una clave de Anthropic (empieza con sk-ant-).');
    file_put_contents($dir . '/ia_clave.txt', $k);
    @chmod($dir . '/ia_clave.txt', 0600);
    salir(200, 'OK: clave de IA guardada en el hosting (termina en ...' . substr($k, -4) . ').');
}

if ($accion === 'claves_wa' && $_SERVER['REQUEST_METHOD'] === 'POST') {   // claves de WhatsApp (Meta) para whatsapp/webhook.php
    $d = json_decode((string) file_get_contents('php://input', false, null, 0, 5000), true);
    if (($d['borrar'] ?? false) === true) { @unlink($dir . '/wa_ajustes.json'); salir(200, 'OK: claves de WhatsApp borradas; el asesor de WhatsApp queda apagado.'); }
    $aj = is_file($dir . '/wa_ajustes.json') ? (json_decode((string) file_get_contents($dir . '/wa_ajustes.json'), true) ?: []) : [];
    foreach (['token' => '/^[A-Za-z0-9_\-]{40,1000}$/', 'secreto' => '/^[a-f0-9]{32}$/', 'verificar' => '/^[A-Za-z0-9]{20,80}$/'] as $k => $patron) {
        $v = trim((string) ($d[$k] ?? ''));
        if ($v === '') continue;                                    // vacío = se conserva el anterior
        if (!preg_match($patron, $v)) salir(400, "ERROR: el dato '$k' no tiene el formato esperado. No se guardó nada.");
        $aj[$k] = $v;
    }
    file_put_contents($dir . '/wa_ajustes.json', json_encode($aj));
    @chmod($dir . '/wa_ajustes.json', 0600);
    $falta = array_diff(['token', 'secreto', 'verificar'], array_keys($aj));
    salir(200, 'OK: claves de WhatsApp guardadas en el hosting' . ($falta ? ' (falta: ' . implode(', ', $falta) . ')' : '') . '.');
}

if ($accion === 'estado_wa') {   // consulta a Meta (solo lectura) la cuenta de WhatsApp, sus números y plantillas; nunca devuelve el token
    $waba = (string) ($_GET['waba'] ?? '');
    if (!preg_match('/^\d{5,25}$/', $waba)) salir(400, 'ERROR: falta el identificador de la cuenta de WhatsApp (waba).');
    $aj = is_file($dir . '/wa_ajustes.json') ? (json_decode((string) file_get_contents($dir . '/wa_ajustes.json'), true) ?: []) : [];
    if (empty($aj['token'])) salir(503, 'ERROR: no hay token de WhatsApp guardado.');
    $out = [];
    foreach (['cuenta' => '?fields=id,name', 'numeros' => '/phone_numbers?fields=display_phone_number,verified_name,quality_rating',
              'plantillas' => '/message_templates?fields=name,status,language,category&limit=50'] as $que => $ruta) {
        $ch = curl_init('https://graph.facebook.com/v25.0/' . $waba . $ruta);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $aj['token']]]);
        $r = json_decode((string) curl_exec($ch), true);
        $cod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $out[$que] = ['http' => $cod] + (isset($r['error']) ? ['error' => (string) ($r['error']['message'] ?? ''), 'codigo' => $r['error']['code'] ?? 0]
                                                            : ['datos' => $r['data'] ?? $r]);
    }
    salir(200, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

if ($accion === 'uso_ia') {   // registro del asesor virtual para revisarlo desde la PC
    $mes = preg_match('/^\d{4}-\d{2}$/', $_GET['mes'] ?? '') ? $_GET['mes'] : date('Y-m');
    $f = $dir . '/asesor_' . $mes . '.jsonl';
    salir(200, is_file($f) ? file_get_contents($f) : '');
}

if ($accion === 'lista') {
    $db = leer_db();
    $limpio = function ($v) { return str_replace(["\t", "\r", "\n"], ' ', is_bool($v) ? ($v ? 'Sí' : 'No') : (string) $v); };
    $cols = ['id' => 'N°', 'fecha' => 'Fecha registro', 'estado' => 'Estado', 'tipo_doc' => 'Doc', 'doc' => 'Número doc',
             'razon' => 'Razón social', 'contacto' => 'Contacto', 'whatsapp' => 'WhatsApp', 'correo' => 'Correo',
             'ciudad' => 'Ciudad', 'negocio' => 'Negocio', 'ofertas' => 'Acepta ofertas', 'baja' => 'Baja',
             'aprobado' => 'Aprobado', 'descargas' => 'Descargas', 'ult_descarga' => 'Última descarga'];
    $out = [implode("\t", $cols)];
    foreach ($db['r'] as $r) {
        $f = [];
        foreach (array_keys($cols) as $k) $f[] = $limpio($r[$k] ?? '');
        $out[] = implode("\t", $f);
    }
    $revisar = [];
    foreach ($db['r'] as $r) if ($r['estado'] === 'pendiente') $revisar[] = $r['id'] . "\t" . WEB . '?a=revisar&id=' . $r['id'] . '&t=' . $r['tok_admin'];
    header('X-Pendientes: ' . count($revisar));
    salir(200, implode("\n", $out) . "\n#REVISAR\n" . implode("\n", $revisar));
}

salir(400, 'ERROR: acción no válida.');
