<?php
/*
 * BUSCADOR del asesor virtual: une los 4 catálogos públicos de binacorsac.com en una sola lista.
 *   - Laptops ........ asesor/catalogo.json            (lo escribe publicar_web.py)        códigos 2xxxxx
 *   - Promociones .... promociones/index.html  (const PRODUCTS, publicar_promociones.py)  códigos 1xxxxx
 *   - Por pedido ..... /catalogo-datos/deltron.json  (sincronizar.php en el hosting)      códigos 5xxxxx
 *   - Suministros .... suministros/index.html  (const PRODUCTS)                           sin código: S + 6 letras
 * Solo usa datos públicos (los mismos que ve el cliente): nunca costos ni márgenes.
 */

const LINEAS = ['laptops' => 'Laptops', 'promociones' => 'Promociones', 'pedido' => 'Catálogo por pedido', 'suministros' => 'Suministros de impresora'];

function norm_txt($s) {
    $s = mb_strtolower((string) $s, 'UTF-8');
    $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    $s = preg_replace('/(\d)\s+(gb|tb|ghz|hz|mp|w|mm|ml|pulgadas|")(?![a-z])/u', '$1$2', $s);   // "16 GB" = "16gb"
    return preg_replace('/\s+/', ' ', $s);
}

function leer_products_html($archivo) {   // const PRODUCTS = [...]; de una página generada por los scripts de Python
    $t = @file_get_contents($archivo);
    if ($t === false || !preg_match('/const PRODUCTS\s*=\s*(\[.*?\]);\s*\n/s', $t, $m)) return [];
    $a = json_decode($m[1], true);
    return is_array($a) ? $a : [];
}

function precio_num($v) {
    if ($v === null || $v === '') return null;
    $n = (float) str_replace([',', 'S/', ' '], '', (string) $v);
    return $n > 0 ? $n : null;
}

/** Lista unificada: c código, l línea, n nombre, d detalle, cat categoría, p precio S/, a precio antes, e disponibilidad, u enlace */
function indice_productos() {
    static $idx = null;
    if ($idx !== null) return $idx;
    $idx = [];

    $lap = json_decode((string) @file_get_contents(__DIR__ . '/catalogo.json'), true);
    foreach (($lap['productos'] ?? []) as $p) {
        $oferta = (float) ($p['oferta'] ?? 0);
        $idx[] = ['c' => (string) $p['codigo'], 'l' => 'laptops', 'n' => trim($p['marca'] . ' ' . $p['modelo']),
            'd' => implode(' · ', array_filter([$p['procesador'], $p['ram'], $p['disco'], $p['pantalla'], $p['graficos'], $p['so'], 'Uso: ' . $p['uso'], $p['pn'] ? 'P/N ' . $p['pn'] : ''])),
            'cat' => 'Laptops', 'p' => $oferta > 0 ? $oferta : precio_num($p['precio']), 'a' => $oferta > 0 ? precio_num($p['precio']) : null,
            'e' => ($p['disponibilidad'] ?: 'Disponible') . ($oferta > 0 && $p['oferta_hasta'] ? ' · oferta hasta el ' . $p['oferta_hasta'] : ''),
            'u' => '/laptops/?q=' . rawurlencode($p['codigo'])];
    }

    foreach (leer_products_html(__DIR__ . '/../promociones/index.html') as $p) {
        $antes = precio_num($p['Antes'] ?? null); $precio = precio_num($p['Precio'] ?? null);
        $idx[] = ['c' => (string) $p['Codigo'], 'l' => 'promociones', 'n' => (string) $p['Descripcion'],
            'd' => ($p['PN'] ?? '') && strtoupper($p['PN']) !== 'FAB NACIONAL' ? 'P/N ' . $p['PN'] : '',
            'cat' => (string) ($p['Categoria'] ?? ''), 'p' => $precio, 'a' => $antes && $precio && $antes > $precio ? $antes : null,
            'e' => !empty($p['Ultimas']) ? 'Últimas unidades' : 'Disponible',
            'u' => '/laptops/promociones/?q=' . rawurlencode($p['Codigo'])];
    }

    $dlt = json_decode((string) @file_get_contents(__DIR__ . '/../../catalogo-datos/deltron.json'), true);
    foreach (($dlt['productos'] ?? []) as $p) {
        $cod = !empty($p['b']) ? (string) $p['b'] : 'D' . ($p['k'] ?? '');
        $e = $p['e'] ?? (!empty($p['u']) ? 'p' : 'd');
        $idx[] = ['c' => $cod, 'l' => 'pedido', 'n' => (string) $p['n'],
            'd' => mb_substr(trim(($p['d'] ?? '') . (!empty($p['pn']) ? ' · P/N ' . $p['pn'] : '') . (!empty($p['g']) && strlen($p['g']) > 3 ? ' · Garantía ' . $p['g'] : '')), 0, 260),
            'm' => (string) ($p['m'] ?? ''), 'cat' => trim(($p['c'] ?? '') . (!empty($p['s']) && $p['s'] !== ($p['c'] ?? '') ? ' > ' . $p['s'] : '')),
            'p' => precio_num($p['p'] ?? null), 'a' => null,
            'e' => $e === 't' ? 'En tránsito' . (!empty($p['f']) ? ', llega aprox. ' . $p['f'] : '') : 'Por pedido, entrega 24/48 h (confirmar)' . ($e === 'p' ? ' · pocas unidades' : ''),
            'u' => '/laptops/catalogo/?q=' . rawurlencode($cod)];
    }

    foreach (leer_products_html(__DIR__ . '/../suministros/index.html') as $p) {
        $n = (string) $p['n'];
        $idx[] = ['c' => 'S' . strtoupper(substr(md5($n), 0, 6)), 'l' => 'suministros', 'n' => $n, 'd' => '',
            'm' => (string) ($p['m'] ?? ''), 'cat' => (string) ($p['c'] ?? ''), 'p' => precio_num($p['p'] ?? null), 'a' => null,
            'e' => 'Stock disponible' . (!empty($p['u']) ? ' · pocas unidades' : ''),
            'u' => '/laptops/suministros/?q=' . rawurlencode($n)];
    }

    foreach ($idx as &$p) {
        $p['_n'] = norm_txt($p['n'] . ' ' . ($p['m'] ?? ''));
        $p['_h'] = norm_txt($p['n'] . ' ' . ($p['m'] ?? '') . ' ' . $p['d'] . ' ' . $p['cat'] . ' ' . $p['c']);
    }
    unset($p);
    return $idx;
}

function producto_por_codigo($cod) {
    foreach (indice_productos() as $p) if (strcasecmp($p['c'], $cod) === 0) return $p;
    return null;
}

const PALABRAS_VACIAS = ['de', 'del', 'la', 'el', 'los', 'las', 'para', 'con', 'y', 'en', 'un', 'una', 'que', 'por', 'o', 'a', 'al', 'sus', 'su'];

/** Busca por palabras (todas deben aparecer; si hay pocos resultados, acepta que falte una). */
function buscar_productos($texto, $linea = 'todas', $precio_max = null, $limite = 8) {
    $tokens = explode(' ', preg_replace('/[^a-z0-9\.\-\/"+ ]/', ' ', norm_txt($texto)));
    $tokens = array_map(fn($t) => trim($t, '.-/'), $tokens);
    $tokens = array_values(array_diff(array_filter($tokens, fn($t) => strlen($t) >= 2 || ctype_digit($t)), PALABRAS_VACIAS));
    $tokens = array_slice(array_unique($tokens), 0, 8);
    $res = [];
    foreach (indice_productos() as $p) {
        if ($linea && $linea !== 'todas' && $p['l'] !== $linea) continue;
        if ($precio_max && $p['p'] && $p['p'] > $precio_max) continue;
        $ok = 0; $bonus = 0;
        foreach ($tokens as $t) {
            if (strpos($p['_h'], $t) !== false) { $ok++; if (strpos($p['_n'], $t) !== false) $bonus++; }
        }
        if (!$tokens) $ok = 0;
        $res[] = [$ok, $bonus, $p];
    }
    $n = count($tokens);
    $todos = array_filter($res, fn($r) => $n && $r[0] === $n);
    if (count($todos) < 3 && $n >= 2) $todos = array_filter($res, fn($r) => $r[0] >= $n - 1);
    if (!$n) $todos = $res;                                      // sin palabras: lo más barato de la línea
    usort($todos, function ($x, $y) {
        if ($x[0] !== $y[0]) return $y[0] <=> $x[0];
        if ($x[1] !== $y[1]) return $y[1] <=> $x[1];
        $ex = str_starts_with($x[2]['e'], 'En tránsito') ? 1 : 0; $ey = str_starts_with($y[2]['e'], 'En tránsito') ? 1 : 0;
        if ($ex !== $ey) return $ex <=> $ey;
        return ($x[2]['p'] ?: 1e9) <=> ($y[2]['p'] ?: 1e9);
    });
    return [count($todos), array_map(fn($r) => $r[2], array_slice(array_values($todos), 0, $limite))];
}

function soles_txt($n) { return $n ? 'S/ ' . number_format($n, 2) : 'Precio: consultar'; }

/** Una línea por producto, para que la lea la IA. */
function linea_producto($p) {
    return '[' . $p['c'] . '] ' . LINEAS[$p['l']] . ' · ' . $p['n'] . ($p['d'] ? ' · ' . $p['d'] : '') . ($p['cat'] ? ' · Cat: ' . $p['cat'] : '')
        . ' · ' . soles_txt($p['p']) . ($p['a'] ? ' (antes ' . soles_txt($p['a']) . ')' : '') . ' · ' . $p['e'];
}

/** Lo que muestra la tarjeta del chat. */
function tarjeta_producto($p) {
    return ['cod' => $p['c'], 'linea' => LINEAS[$p['l']], 'nombre' => $p['n'], 'detalle' => mb_substr($p['d'], 0, 160),
            'precio' => $p['p'] ? round($p['p'], 2) : null, 'antes' => $p['a'] ? round($p['a'], 2) : null, 'disp' => $p['e'], 'url' => $p['u'], 'codigo_visible' => $p['l'] !== 'suministros'];
}

/** Resumen de lo que vende Binacor (categorías y cantidades), para el mensaje de sistema. */
function resumen_catalogos() {
    $cuenta = []; $cats = [];
    foreach (indice_productos() as $p) {
        $cuenta[$p['l']] = ($cuenta[$p['l']] ?? 0) + 1;
        $c = $p['l'] === 'pedido' ? explode(' > ', $p['cat'])[0] : $p['cat'];
        if ($c !== '') $cats[$p['l']][$c] = ($cats[$p['l']][$c] ?? 0) + 1;
    }
    $txt = '';
    foreach (LINEAS as $l => $nombre) {
        if (empty($cuenta[$l])) continue;
        $lista = $cats[$l] ?? [];
        ksort($lista);
        $txt .= "- {$nombre}: {$cuenta[$l]} productos." . ($l !== 'laptops' && $lista ? ' Categorías: ' . implode(', ', array_keys($lista)) . '.' : '') . "\n";
    }
    return $txt;
}
