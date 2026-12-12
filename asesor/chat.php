<?php
/*
 * ASESOR DE VENTAS CON IA de binacorsac.com (página principal y página de laptops; el chat es asesor/widget.js)
 *
 *   POST chat.php   cuerpo JSON: {"pagina":"principal"|"laptops", "mensajes":[{"rol":"user"|"assistant","texto":"...","codigos":[...]}, ...]}
 *   Respuesta JSON: {"respuesta":"...","codigos":[...],"productos":[{tarjeta}...],"resumen":"..."}  o  {"error":"..."}
 *
 * - Las reglas del asesor y la llamada a la IA están en asesor/ia.php (las comparte con WhatsApp: whatsapp/webhook.php).
 * - No lee los catálogos completos (serían caros): BUSCA en ellos (asesor/buscar.php; solo datos públicos).
 * - Límites contra abusos y gasto: por visitante (hora y día) y un tope diario total.
 * - Registro mínimo para mejorar el servicio (preguntas, búsquedas y códigos recomendados), en la carpeta privada.
 */
require __DIR__ . '/../emprendedores/comun.php';
require __DIR__ . '/buscar.php';
require __DIR__ . '/ia.php';

const LIMITE_HORA  = 25;    // mensajes por visitante por hora
const LIMITE_DIA   = 80;    // mensajes por visitante por día
const WHATSAPP_TXT = 'Escríbanos por WhatsApp al 998 370 501 y un asesor lo atiende.';

header('Cache-Control: no-store');
@set_time_limit(170);

function salir_json($cod, array $datos) {
    http_response_code($cod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') salir_json(405, ['error' => 'Método no permitido.']);
if (!preparar_libreria()) salir_json(503, ['error' => 'El asesor no está disponible en este momento. ' . WHATSAPP_TXT]);
$dir = carpeta_datos();
if (!$dir) salir_json(503, ['error' => 'El asesor no está disponible en este momento. ' . WHATSAPP_TXT]);

// ---------- entrada ----------
$entrada = json_decode(file_get_contents('php://input', false, null, 0, 200000), true);
$pagina = ($entrada['pagina'] ?? '') === 'laptops' ? 'laptops' : 'principal';
$mensajes = armar_mensajes(is_array($entrada['mensajes'] ?? null) ? $entrada['mensajes'] : []);
if (!$mensajes) salir_json(400, ['error' => 'Escriba su consulta.']);

// ---------- límites ----------
$visitante = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . HUELLA_EXCEL), 0, 16);
$motivo = controlar_uso($dir, $visitante, LIMITE_HORA, LIMITE_DIA);
if ($motivo === 'dia_total') salir_json(429, ['error' => 'El asesor virtual atendió muchas consultas hoy. ' . WHATSAPP_TXT]);
if ($motivo) salir_json(429, ['error' => 'Ha enviado muchos mensajes seguidos. ' . WHATSAPP_TXT]);

// ---------- clave y catálogos ----------
$clave = is_file($dir . '/ia_clave.txt') ? trim(file_get_contents($dir . '/ia_clave.txt')) : '';
if ($clave === '') salir_json(503, ['error' => 'El asesor virtual aún no está activo. ' . WHATSAPP_TXT]);
if (count(indice_productos()) === 0) salir_json(503, ['error' => 'El asesor no está disponible en este momento. ' . WHATSAPP_TXT]);

$canal = 'El cliente escribe en el chat de la web'
    . ($pagina === 'laptops' ? ', en la página de LAPTOPS: lo más probable es que busque una laptop.' : ', en la página PRINCIPAL de binacorsac.com.')
    . "\nEl chat muestra cada producto recomendado como tarjeta con botón \"Lo quiero\" y, al final, un botón para continuar con un asesor humano por WhatsApp que ya lleva el resumen de lo conversado."
    . "\nSi el cliente quiere comprar, cotizar, confirmar stock o hablar con una persona, deriva a ese botón de WhatsApp. No escribas enlaces de WhatsApp en la respuesta.";

$r = consultar_asesor($clave, $mensajes, $canal);
$base = ['q' => mb_substr(end($mensajes)['content'], 0, 300), 'pag' => $pagina, 'b' => $r['busquedas']] + $r['uso'];

if ($r['rechazo']) {
    anotar($dir, ['error' => 'refusal'] + $base);
    salir_json(200, ['respuesta' => 'Disculpe, en eso no puedo ayudarle. Con gusto le asesoro con nuestros productos. ' . WHATSAPP_TXT, 'codigos' => [], 'productos' => [], 'resumen' => '']);
}
if ($r['error'] || !$r['res']) {
    anotar($dir, ['error' => $r['error'] ?: 'sin respuesta'] + $base);
    salir_json(502, ['error' => 'No pude responder en este momento. ' . WHATSAPP_TXT]);
}

$res = $r['res'];
anotar($dir, ['codigos' => $res['codigos'], 'modelo' => $r['modelo']] + $base);
salir_json(200, ['respuesta' => $res['respuesta'], 'codigos' => $res['codigos'],
                 'productos' => array_map(fn($c) => tarjeta_producto(producto_por_codigo($c)), $res['codigos']),
                 'resumen' => $res['resumen']]);
