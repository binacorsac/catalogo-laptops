<?php
/*
 * ASESOR DE VENTAS CON IA POR WHATSAPP (WhatsApp Business Platform / Cloud API de Meta)
 *   https://binacorsac.com/whatsapp/webhook.php   (se registra en Meta > app "Binacor Asesor" > WhatsApp > Configuración)
 *
 *   GET   verificación de Meta (hub.mode, hub.verify_token, hub.challenge)
 *   POST  avisos de Meta: mensajes entrantes. Responde 200 al instante y luego contesta al cliente con el
 *         mismo asesor de la web (asesor/ia.php + asesor/buscar.php).
 *
 * Claves (NO están en este código: el repositorio es público): carpeta privada, wa_ajustes.json
 *   {"token": token de acceso de Meta, "secreto": clave secreta de la app (firma de los avisos), "verificar": token de verificación}
 *   Las sube "WhatsApp - poner claves.bat" (asesor_ia.ps1 whatsapp -> emprendedores/api.php?accion=claves_wa).
 *
 * Carpeta privada también: wa_conv/<huella del número>.json (últimos mensajes, 24 h) y wa_vistos.json (avisos ya atendidos).
 * El registro (asesor_AAAA-MM.jsonl) guarda las preguntas con pag = "whatsapp", sin el número del cliente.
 */
require __DIR__ . '/../emprendedores/comun.php';
require __DIR__ . '/../asesor/buscar.php';
require __DIR__ . '/../asesor/ia.php';

const GRAPH        = 'https://graph.facebook.com/v25.0/';
const WA_HORA      = 20;     // mensajes por cliente por hora
const WA_DIA       = 60;     // mensajes por cliente por día
const WA_HORAS_CONV = 24;    // pasadas estas horas sin escribir, la conversación empieza de nuevo
const WA_HORAS_PAUSA = 12;   // si un vendedor escribe en un chat desde la app, el bot se calla ahí estas horas
const WA_HUMANO    = 'Un vendedor de Binacor le escribirá por aquí en breve.';

header('Cache-Control: no-store');

function terminar($cod, $txt = '') { http_response_code($cod); header('Content-Type: text/plain; charset=utf-8'); echo $txt; exit; }

$dir = carpeta_datos();
$aj = $dir && is_file($dir . '/wa_ajustes.json') ? json_decode((string) file_get_contents($dir . '/wa_ajustes.json'), true) : null;
if (!is_array($aj) || empty($aj['token']) || empty($aj['secreto']) || empty($aj['verificar'])) terminar(503, 'no configurado');

// ---------- verificación (Meta la hace al registrar el webhook) ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (($_GET['hub_mode'] ?? '') === 'subscribe' && hash_equals((string) $aj['verificar'], (string) ($_GET['hub_verify_token'] ?? ''))) {
        terminar(200, (string) ($_GET['hub_challenge'] ?? ''));
    }
    terminar(403, 'no');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') terminar(405);

// ---------- aviso de Meta: comprobar la firma (que de verdad viene de Meta) ----------
$crudo = file_get_contents('php://input', false, null, 0, 500000);
$firma = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if (!hash_equals('sha256=' . hash_hmac('sha256', $crudo, (string) $aj['secreto']), $firma)) terminar(401, 'firma');
$aviso = json_decode($crudo, true);

// mensajes de clientes en este aviso (los estados "entregado/leído" se ignoran)
// y "ecos": lo que un vendedor escribe desde la app WhatsApp Business (coexistencia, campo smb_message_echoes)
$entrantes = []; $ecos = [];
foreach ((array) ($aviso['entry'] ?? []) as $e) foreach ((array) ($e['changes'] ?? []) as $c) {
    $v = $c['value'] ?? [];
    $campo = (string) ($c['field'] ?? '');
    if ($campo === 'smb_message_echoes') { foreach ((array) ($v['message_echoes'] ?? []) as $m) $ecos[] = $m; continue; }
    if ($campo !== 'messages' || empty($v['messages'])) continue;
    foreach ($v['messages'] as $m) $entrantes[] = ['m' => $m, 'tel_id' => (string) ($v['metadata']['phone_number_id'] ?? '')];
}

// Meta reintenta si no recibe 200 en pocos segundos: se responde ya y se sigue trabajando.
ignore_user_abort(true);
@set_time_limit(170);
http_response_code(200);
header('Content-Type: text/plain; charset=utf-8');
header('Content-Length: 2');
header('Connection: close');
echo 'ok';
if (function_exists('litespeed_finish_request')) litespeed_finish_request();
elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
else { @ob_end_flush(); flush(); }
if (!$entrantes && !$ecos) exit;

// ---------- funciones ----------
function graph($ruta, array $datos, $token) {
    $ch = curl_init(GRAPH . $ruta);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($datos, JSON_UNESCAPED_UNICODE)]);
    $r = curl_exec($ch);
    $cod = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$cod, (string) $r];
}
function enviar_texto($tel_id, $para, $texto, $token, $responde_a = '') {
    $d = ['messaging_product' => 'whatsapp', 'to' => $para, 'type' => 'text',
          'text' => ['body' => mb_substr($texto, 0, 4000), 'preview_url' => false]];
    if ($responde_a) $d['context'] = ['message_id' => $responde_a];
    return graph($tel_id . '/messages', $d, $token);
}
/** Marca el mensaje como leído y muestra "escribiendo..." mientras piensa la IA. */
function leido_escribiendo($tel_id, $id, $token) {
    graph($tel_id . '/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $id, 'typing_indicator' => ['type' => 'text']], $token);
}
/** Ya atendido? (Meta puede mandar el mismo aviso dos veces). Guarda los últimos 500 ids. */
function ya_visto($dir, $id) {
    $f = fopen($dir . '/wa_vistos.json', 'c+'); flock($f, LOCK_EX);
    $l = json_decode(stream_get_contents($f), true) ?: [];
    $visto = in_array($id, $l, true);
    if (!$visto) { $l[] = $id; $l = array_slice($l, -500); ftruncate($f, 0); rewind($f); fwrite($f, json_encode($l)); fflush($f); }
    flock($f, LOCK_UN); fclose($f);
    return $visto;
}
/** **negrita** de la IA -> *negrita* de WhatsApp; "- " -> "• ". */
function a_whatsapp($t) {
    $t = preg_replace('/\*\*(.+?)\*\*/u', '*$1*', $t);
    return preg_replace('/^- /mu', '• ', $t);
}
function soles($n) { return 'S/ ' . number_format((float) $n, 2, '.', ','); }

$carp_conv = $dir . '/wa_conv';
if (!is_dir($carp_conv)) @mkdir($carp_conv, 0750, true);
$clave_ia = is_file($dir . '/ia_clave.txt') ? trim(file_get_contents($dir . '/ia_clave.txt')) : '';
$token = (string) $aj['token'];

function huella_tel($tel) { return substr(hash('sha256', $tel . '|' . HUELLA_EXCEL), 0, 16); }
function leer_conv($fc) {
    $conv = is_file($fc) ? (json_decode((string) file_get_contents($fc), true) ?: []) : [];
    if (($conv['t'] ?? 0) < time() - WA_HORAS_CONV * 3600) $conv = ['t' => time(), 'hist' => [], 'pausa' => (int) ($conv['pausa'] ?? 0)];
    return $conv;
}
function guardar_conv($fc, array $conv) {
    $conv['hist'] = array_slice($conv['hist'] ?? [], -MAX_TURNOS);
    file_put_contents($fc, json_encode($conv, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// ---------- un vendedor respondió desde la app: el bot se calla en ese chat ----------
// Cada mensaje del vendedor renueva la pausa (WA_HORAS_PAUSA). Si el vendedor escribe solo "#bot", el bot vuelve a atender ya.
foreach ($ecos as $m) {
    $id = (string) ($m['id'] ?? ''); $cli = preg_replace('/\D/', '', (string) ($m['to'] ?? ''));
    if ($id === '' || $cli === '' || ya_visto($dir, 'eco' . $id)) continue;
    $huella = huella_tel($cli);
    $fc = $carp_conv . '/' . $huella . '.json';
    $conv = leer_conv($fc);
    $txt = trim((string) ($m['text']['body'] ?? ''));
    if (mb_strtolower($txt) === '#bot') {
        $conv['pausa'] = 0;
        anotar($dir, ['q' => '[vendedor reactivó el bot]', 'pag' => 'whatsapp', 'v' => $huella, 'b' => []]);
    } else {
        $conv['pausa'] = time() + WA_HORAS_PAUSA * 3600;
        // lo que dijo el vendedor queda en la conversación, para que el bot lo sepa cuando vuelva
        $conv['hist'][] = ['rol' => 'assistant', 'texto' => '(Respuesta de un vendedor de Binacor) ' . ($txt !== '' ? mb_substr($txt, 0, MAX_CARACTERES) : '[' . ($m['type'] ?? 'archivo') . ']')];
    }
    $conv['t'] = time();
    guardar_conv($fc, $conv);
}

foreach ($entrantes as ['m' => $m, 'tel_id' => $tel_id]) {
    $id = (string) ($m['id'] ?? ''); $de = preg_replace('/\D/', '', (string) ($m['from'] ?? ''));
    if ($id === '' || $de === '' || $tel_id === '' || ya_visto($dir, $id)) continue;
    if ((int) ($m['timestamp'] ?? time()) < time() - 600) continue;          // avisos atrasados (más de 10 min): no se contestan tarde
    $huella = huella_tel($de);

    // si un vendedor está atendiendo este chat, el bot no contesta (solo guarda el mensaje para tener el contexto)
    $fc = $carp_conv . '/' . $huella . '.json';
    $conv = leer_conv($fc);
    if (($conv['pausa'] ?? 0) > time()) {
        $t0 = (string) ($m['type'] ?? '') === 'text' ? trim((string) ($m['text']['body'] ?? '')) : '[' . ($m['type'] ?? '') . ']';
        if ($t0 !== '') $conv['hist'][] = ['rol' => 'user', 'texto' => mb_substr($t0, 0, MAX_CARACTERES)];
        $conv['t'] = time();
        guardar_conv($fc, $conv);
        continue;
    }

    $tipo = (string) ($m['type'] ?? '');
    $texto = $tipo === 'text' ? trim((string) ($m['text']['body'] ?? ''))
           : ($tipo === 'interactive' ? trim((string) ($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? ''))
           : ($tipo === 'button' ? trim((string) ($m['button']['text'] ?? '')) : ''));
    if ($texto === '') {   // audio, foto, ubicación, sticker...
        if (in_array($tipo, ['audio', 'image', 'video', 'document', 'location', 'contacts'], true)) {
            enviar_texto($tel_id, $de, 'Por ahora el asesor virtual solo lee mensajes de texto. Escríbame qué producto busca, o espere: ' . WA_HUMANO, $token, $id);
            anotar($dir, ['q' => "[$tipo]", 'pag' => 'whatsapp', 'v' => $huella, 'b' => []]);
        }
        continue;
    }

    leido_escribiendo($tel_id, $id, $token);

    // conversación de este cliente (24 h), ya leída arriba
    $conv['hist'][] = ['rol' => 'user', 'texto' => mb_substr($texto, 0, MAX_CARACTERES)];

    $motivo = controlar_uso($dir, 'wa' . $huella, WA_HORA, WA_DIA);
    $mensajes = armar_mensajes($conv['hist']);
    if ($clave_ia === '' || !preparar_libreria() || count(indice_productos()) === 0) $motivo = 'apagado';

    if ($motivo) {
        $resp = $motivo === 'apagado' ? 'En este momento el asesor virtual no está disponible. ' . WA_HUMANO
              : ($motivo === 'dia_total' ? 'El asesor virtual atendió muchas consultas hoy. ' . WA_HUMANO : 'Ha enviado muchos mensajes seguidos. ' . WA_HUMANO);
        enviar_texto($tel_id, $de, $resp, $token, $id);
        anotar($dir, ['error' => $motivo, 'q' => mb_substr($texto, 0, 300), 'pag' => 'whatsapp', 'v' => $huella, 'b' => []]);
        continue;
    }

    $canal = "El cliente escribe por WhatsApp al número de Binacor. Un asesor humano de Binacor revisa este mismo chat.\n"
        . "Si el cliente quiere comprar, cotizar, confirmar stock, pagar o hablar con una persona, dile que un asesor le escribirá por aquí en breve "
        . "(atención de lunes a sábado; fuera de horario, al día siguiente) y deja en \"resumen\" todo lo que el asesor necesita.\n"
        . "El cliente cree que ya habla con el asesor de Binacor: tú eres el asesor virtual. Cuando algo lo deba ver una persona (precio que no tienes, cotización, pago, rebaja, etc.), "
        . "escribe \"un vendedor de Binacor\" o \"le paso con un vendedor\"; nunca digas \"el asesor\" o \"un asesor\" a secas.\n"
        . "Debajo de tu respuesta el sistema agrega solo la lista de los productos recomendados (código, nombre, precio y enlace): no repitas enlaces.";
    $r = consultar_asesor($clave_ia, $mensajes, $canal);
    $base = ['q' => mb_substr($texto, 0, 300), 'pag' => 'whatsapp', 'v' => $huella, 'b' => $r['busquedas']] + $r['uso'];

    if ($r['rechazo'] || $r['error'] || !$r['res']) {
        $resp = $r['rechazo'] ? 'Disculpe, en eso no puedo ayudarle. Con gusto le asesoro con nuestros productos.' : 'No pude responder en este momento. ' . WA_HUMANO;
        enviar_texto($tel_id, $de, $resp, $token, $id);
        anotar($dir, ['error' => $r['error'] ?: 'sin respuesta'] + $base);
        continue;
    }

    $res = $r['res'];
    $txt = a_whatsapp(trim($res['respuesta']));
    $lineas = [];
    foreach ($res['codigos'] as $c) {
        $p = producto_por_codigo($c); if (!$p) continue;
        $t = tarjeta_producto($p);
        $lineas[] = ($t['codigo_visible'] ? '*Cód. ' . $t['cod'] . '* ' : '') . $t['nombre']
            . ($t['precio'] ? ' — ' . soles($t['precio']) . ($t['antes'] ? ' (antes ' . soles($t['antes']) . ')' : '') : '')
            . "\nhttps://binacorsac.com" . $t['url'];
    }
    if ($lineas) $txt .= "\n\n" . implode("\n\n", $lineas);
    [$cod, $resp_meta] = enviar_texto($tel_id, $de, $txt, $token);

    $conv['hist'][] = ['rol' => 'assistant', 'texto' => $res['respuesta'], 'codigos' => $res['codigos']];
    $conv['t'] = time();
    if ($res['resumen'] !== '') $conv['resumen'] = $res['resumen'];
    guardar_conv($fc, $conv);

    anotar($dir, ['codigos' => $res['codigos'], 'modelo' => $r['modelo']] + $base
        + ($cod >= 300 ? ['error' => 'WhatsApp no aceptó la respuesta: ' . $cod . ' ' . mb_substr($resp_meta, 0, 200)] : []));
}
