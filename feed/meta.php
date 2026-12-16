<?php
/*
 * CATÁLOGO PARA META (Facebook e Instagram): https://binacorsac.com/feed/meta.php
 * Se arma en el momento con lo que ya está publicado en la web (laptops y promociones), así que
 * los precios y el stock siempre coinciden. Meta lo lee solo, según el horario puesto en Commerce Manager.
 *
 * Solo entran productos nuevos, con precio, disponibles y con foto de 500 x 500 o más (mínimo de Meta).
 * Para revisar qué quedó fuera y por qué: /feed/meta.php?resumen
 */
require __DIR__ . '/../asesor/buscar.php';

const SITIO = 'https://binacorsac.com';
const LADO_MINIMO = 500;

// Categorías que Meta no permite vender (licencias y productos digitales)
const SIN_CATEGORIAS = ['Antivirus'];
// Productos que no se anuncian mientras no se confirmen sus datos (estado, marca)
const SIN_CATEGORIAS_POR_CONFIRMAR = ['PCs', 'All in One', 'Cargadores', 'Bateria de Laptops', 'Disco Duro'];
const POR_CONFIRMAR = ['211078', '211082', '100278', '100251'];

const MARCAS = ['1STPLAYER' => '1stPlayer', 'ACER' => 'Acer', 'ADVANCE' => 'Advance', 'AMERICAN RACK' => 'American Rack', 'ANTRYX' => 'Antryx', 'ARCTIC' => 'Arctic',
    'ASUS' => 'ASUS', 'AVATEC' => 'Avatec', 'BIXOLON' => 'Bixolon', 'BROADLINK' => 'BroadLink', 'CANON' => 'Canon', 'CASIO' => 'Casio', 'CBX' => 'CBX', 'CREATIVE' => 'Creative',
    'CYBERCOOL' => 'Cybercool', 'CYBERTEL' => 'Cybertel', 'DAHUA' => 'Dahua', 'DATAONE' => 'DataOne', 'DEEPCOOL' => 'DeepCool', 'DELCOM' => 'Delcom', 'DELL' => 'Dell',
    'ENKORE' => 'Enkore', 'FIFINE' => 'Fifine', 'FORZA' => 'Forza', 'GENIUS' => 'Genius', 'GLINK' => 'Glink', 'HALION' => 'Halion', 'HIKSEMI' => 'Hiksemi', 'HIKVISION' => 'Hikvision',
    'HOPESTAR' => 'Hopestar', 'INTEL' => 'Intel', 'ITVISIOU' => 'ITVision', 'ITVISION' => 'ITVision', 'KESU' => 'Kesu', 'KISONLI' => 'Kisonli', 'KONICA MINOLTA' => 'Konica Minolta',
    'LEXAR' => 'Lexar', 'LG' => 'LG', 'LOGITECH' => 'Logitech', 'MARVO' => 'Marvo', 'MSI' => 'MSI', 'ORICO' => 'Orico', 'OROPLAST' => 'Oroplast', 'POLARIS' => 'Polaris', 'RAZOR' => 'Razor',
    'REDRAGON' => 'Redragon', 'SAMSUNG' => 'Samsung', 'SATRA' => 'Satra', 'SEAGATE' => 'Seagate', 'SHURTAPE' => 'Shurtape', 'SMART BOX' => 'Smart Box', 'SULING' => 'Suling',
    'TC TECHNOLOGY' => 'TC Technology', 'TCS TECHNOLOGY' => 'TCS Technology', 'TEAMGROUP' => 'TeamGroup', 'TEROS' => 'Teros', 'THERMALTAKE' => 'Thermaltake', 'TOPJET' => 'Topjet',
    'TOSHIBA' => 'Toshiba', 'TP-LINK' => 'TP-Link', 'TPLINK' => 'TP-Link', 'TRENDNET' => 'TRENDnet', 'UGREEN' => 'Ugreen', 'WESTERN DIGITAL' => 'Western Digital',
    'WESTER DIGITAL' => 'Western Digital', 'XTECH' => 'Xtech', 'YALE' => 'Yale', 'ZEBRA' => 'Zebra', 'ZTE' => 'ZTE', 'HP' => 'HP'];
const MARCAS_PROPIAS_COMPATIBLES = ['TOPJET', 'SMART BOX'];   // un "compatible con HP" nunca se declara como marca HP

function marca_de($nombre) {
    $n = ' ' . mb_strtoupper($nombre, 'UTF-8') . ' ';
    $compatible = strpos($n, 'COMPATIBLE') !== false || strpos($n, 'GENERIC') !== false || strpos($n, 'GENÉRIC') !== false;
    $mejor = null; $pos = PHP_INT_MAX;
    foreach (MARCAS as $clave => $marca) {
        if ($compatible && !in_array($clave, MARCAS_PROPIAS_COMPATIBLES, true)) continue;
        if (preg_match('/(?<![A-Z0-9])' . preg_quote($clave, '/') . '(?![A-Z0-9])/u', $n, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $pos) { $mejor = $marca; $pos = $m[0][1]; }
    }
    return $mejor ?? 'Genérico';
}

/** "ADAPTADOR USB TP-LINK AC1300" -> "Adaptador USB TP-Link AC1300": Meta rechaza textos todo en mayúsculas. */
function texto_normal($s) {
    $siglas = ['USB', 'HDMI', 'VGA', 'DVI', 'HDTV', 'WIFI', 'RJ45', 'LAN', 'SSD', 'HDD', 'NVME', 'SATA', 'PCIE', 'RGB', 'ARGB', 'LED', 'KVM', 'POE', 'VPN', 'ATX', 'PVC', 'PTZ', 'DVR', 'NVR', 'AHD', 'CCTV',
        'RCA', 'OTG', 'HUB', 'CPU', 'IPS', 'FHD', 'HDR', 'LSZH', 'SFP', 'MSI', 'ASUS', 'CBX', 'ZTE', 'NAND', 'UV', 'TUF', 'AIO', 'SMD', 'TFT'];
    $s = preg_replace_callback('/[\p{L}\p{N}][\p{L}\p{N}\-\.\/]*/u', function ($m) use ($siglas) {
        $p = $m[0];
        if (preg_match('/\d/', $p) || mb_strlen($p) <= 3 && !in_array($p, ['DE', 'A', 'Y', 'O', 'EN', 'CON', 'SIN', 'UN', 'UNA', 'LA', 'EL', 'POR', 'SU', 'AL', 'DEL', 'RED', 'LUZ', 'PAD', 'KIT', 'WEB', 'NO', 'E', 'OUT'], true)) return $p;
        return in_array($p, $siglas, true) ? $p : mb_strtolower($p, 'UTF-8');
    }, trim(preg_replace('/\s+/u', ' ', $s)));
    foreach (MARCAS as $clave => $marca) $s = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($clave, '/') . '(?![\p{L}\p{N}])/iu', $marca, $s);
    return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

function foto_ok($ruta) {
    $t = @getimagesize(__DIR__ . '/..' . $ruta);
    return $t && min($t[0], $t[1]) >= LADO_MINIMO;
}

$fuera = []; $items = [];
$fotos = [];   // laptops: la foto y la disponibilidad salen de la página publicada
foreach (leer_products_html(__DIR__ . '/../laptops/index.html') as $p) $fotos[(string) $p['Codigo']] = $p;
$pn_promo = [];
foreach (leer_products_html(__DIR__ . '/../promociones/index.html') as $p) $pn_promo[(string) $p['Codigo']] = trim((string) ($p['PN'] ?? ''));

foreach (indice_productos() as $p) {
    if ($p['l'] !== 'laptops' && $p['l'] !== 'promociones') continue;
    $cod = $p['c'];
    $lap = $p['l'] === 'laptops';
    $foto = $lap ? strtok('/laptops/' . ($fotos[$cod]['Foto'] ?? ''), '?') : '/promociones/img/' . $cod . '.jpg';
    $motivo = '';
    if (in_array($p['cat'], SIN_CATEGORIAS, true)) $motivo = 'Meta no permite productos digitales';
    elseif (preg_match('/\b(usad[oa]|exhibici[oó]n|reacondicionad[oa])\b/iu', $p['n'])) $motivo = 'no es nuevo';
    elseif (in_array($p['cat'], SIN_CATEGORIAS_POR_CONFIRMAR, true) || in_array($cod, POR_CONFIRMAR, true)) $motivo = 'datos por confirmar';
    elseif (!$p['p']) $motivo = 'sin precio';
    elseif ($lap && ($fotos[$cod]['Disponibilidad'] ?? '') !== 'Disponible') $motivo = 'no disponible todavía';
    elseif ($lap && empty($fotos[$cod]['Foto'])) $motivo = 'sin foto';
    elseif (!foto_ok($foto)) $motivo = 'foto menor de 500 x 500';
    if ($motivo) { $fuera[$motivo][] = $cod . ' ' . $p['n']; continue; }

    if ($lap) {
        $l = $fotos[$cod];   // marca y modelo + procesador, memoria y disco: varias laptops comparten el nombre
        $nombre = trim(preg_replace(['/Mackbook/i', '/\s+\)/', '/\s+Nueva\b/u'], ['MacBook', ')', ''], $p['n']));
        $titulo = 'Laptop ' . $nombre . ' · ' . implode(' · ', array_filter([$l['Procesador'] ?? '', $l['RAM'] ?? '', $l['Almacenamiento'] ?? '']));
        $mpn = trim((string) ($fotos[$cod]['Part Number'] ?? ''));
        $desc = 'Laptop ' . $nombre . '. ' . str_replace(' · ', '. ', $p['d']) . '.';
        $marca = (string) $fotos[$cod]['Marca'];
        $tipo = 'Laptops'; $gcat = 'Electronics > Computers > Laptops';
    } else {
        $titulo = texto_normal($p['n']);
        $mpn = $pn_promo[$cod] ?? '';
        if (in_array(mb_strtoupper($mpn), ['FAB NACIONAL', 'NACIONAL', 'COMPATIBLE', 'CEL-BOLSA', 'HELLOKITTY', 'TECLADO + MOUSE'], true)) $mpn = '';
        $desc = $titulo . '. Categoría: ' . $p['cat'] . ($mpn ? '. Número de parte: ' . $mpn : '') . '.';
        $marca = marca_de($p['n']);
        $tipo = $p['cat']; $gcat = '';
    }
    $desc .= ' Precio en soles con IGV incluido. Código Binacor: ' . $cod . '.';
    $items[] = array_filter([
        'g:id' => $cod,
        'g:title' => mb_substr($titulo, 0, 200),
        'g:description' => $desc,
        'g:link' => SITIO . $p['u'],
        'g:image_link' => SITIO . str_replace('%2F', '/', rawurlencode($foto)) . '?v=' . filemtime(__DIR__ . '/..' . $foto),
        'g:availability' => 'in stock',
        'g:condition' => 'new',
        'g:price' => number_format($p['a'] ?: $p['p'], 2, '.', '') . ' PEN',
        'g:sale_price' => $p['a'] ? number_format($p['p'], 2, '.', '') . ' PEN' : '',
        'g:brand' => $marca,
        'g:mpn' => mb_substr($mpn, 0, 100),
        'g:google_product_category' => $gcat,
        'g:product_type' => $tipo,
        'g:custom_label_0' => $lap ? 'Laptops' : 'Promociones',
    ], fn($v) => $v !== '');
}

header('X-Robots-Tag: noindex');
header('Cache-Control: no-cache');
if (isset($_GET['resumen'])) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'EN EL CATÁLOGO DE META: ' . count($items) . "\n";
    foreach ($fuera as $motivo => $lista) echo "\nFUERA, $motivo (" . count($lista) . "):\n  " . implode("\n  ", $lista) . "\n";
    exit;
}
if (!$items) { http_response_code(503); exit; }   // nunca entregar un catálogo vacío: Meta borraría todos los productos
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel><title>Binacor</title><link>' . SITIO . '/</link><description>Laptops y promociones de Binacor</description>' . "\n";
foreach ($items as $i) {
    echo '<item>';
    foreach ($i as $k => $v) echo "<$k>" . htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</$k>";
    echo "</item>\n";
}
echo '</channel></rss>';
