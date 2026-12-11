<?php
/*
 * API para el Excel (Lista_Laptops.xlsm). Requiere la cabecera X-Clave (OneDrive\Binacor\revendedores_clave.txt).
 *   POST ?accion=subir        cuerpo = el .xlsx para revendedores   (cabecera opcional X-Grupo = enlace del grupo de WhatsApp)
 *   GET  ?accion=lista        registros en texto separado por tabulaciones (UTF-8)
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
