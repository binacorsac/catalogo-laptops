<?php
/*
 * EMPRENDEDORES de Binacor  ->  https://binacorsac.com/emprendedores/
 *   (sin a)        registro + descarga con clave
 *   a=registro     POST: guarda la solicitud (pendiente) y avisa a ADMIN con enlace para revisar
 *   a=revisar      ADMIN aprueba / rechaza / desactiva (enlace con token secreto del correo)
 *   a=descargar    POST correo + clave: entrega el Excel con el nombre del emprendedor
 *   a=olvide       POST correo: si está aprobado, le llega una clave nueva a ese correo
 *   a=baja         el emprendedor deja de recibir ofertas (sigue pudiendo descargar)
 */
require __DIR__ . '/comun.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$a = $_GET['a'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

function pagina($titulo, $html) {
    ?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="/favicon.ico?v=2" sizes="32x32">
<link rel="icon" type="image/png" sizes="192x192" href="/assets/icono-b-192.png">
<link rel="apple-touch-icon" href="/assets/icono-b-180.png">
<title><?= e($titulo) ?> - Binacor</title>
<style>
  :root { --azul: #1f4e79; --verde: #0b5f3c; --borde: #d6dee8; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: "Segoe UI", Roboto, Arial, sans-serif; background: #f3f6fa; color: #1f2a37; font-size: 15px; }
  .wrap { max-width: 980px; margin: 0 auto; padding: 16px; }
  nav a { display: inline-block; margin: 0 6px 10px 0; padding: 6px 12px; border: 1px solid var(--borde); border-radius: 18px; background: #fff; color: var(--azul); text-decoration: none; font-size: 14px; }
  h1 { color: var(--azul); margin: 6px 0 4px; font-size: 24px; }
  .sub { color: #52606d; margin: 0 0 16px; }
  .cols { display: grid; grid-template-columns: 1.4fr 1fr; gap: 16px; align-items: start; }
  @media (max-width: 760px) { .cols { grid-template-columns: 1fr; } }
  .caja { background: #fff; border: 1px solid var(--borde); border-radius: 10px; padding: 16px 18px; }
  .caja h2 { font-size: 17px; margin: 0 0 4px; color: var(--azul); }
  .caja p.ayuda { margin: 0 0 12px; color: #52606d; font-size: 13.5px; }
  label { display: block; font-weight: 600; font-size: 13.5px; margin: 10px 0 4px; }
  input, select { width: 100%; padding: 9px 10px; border: 1px solid #b8c4d2; border-radius: 6px; font-size: 15px; font-family: inherit; }
  .fila { display: grid; grid-template-columns: 130px 1fr; gap: 8px; }
  .check { display: flex; gap: 8px; align-items: flex-start; font-weight: 400; font-size: 13px; margin-top: 12px; }
  .check input { width: auto; margin-top: 3px; }
  button { margin-top: 14px; width: 100%; padding: 11px; border: 0; border-radius: 6px; background: var(--azul); color: #fff; font-size: 15px; font-weight: 700; cursor: pointer; }
  button.verde { background: var(--verde); }
  button.gris { background: #6b7785; }
  .msg { padding: 12px 14px; border-radius: 8px; margin-bottom: 14px; }
  .ok { background: #e7f6ee; border: 1px solid #b6e2c8; }
  .err { background: #fdecec; border: 1px solid #f3c1c1; }
  .clave { font: 700 26px Consolas, monospace; letter-spacing: 2px; background: #eef3fa; padding: 8px 14px; border-radius: 6px; display: inline-block; }
  table.det td { padding: 4px 10px 4px 0; vertical-align: top; }
  .priv { font-size: 12px; color: #52606d; margin-top: 18px; }
  .oculto { position: absolute; left: -5000px; }
  small { color: #52606d; }
</style></head><body><div class="wrap">
<nav><a href="https://binacorsac.com/">&larr; Inicio</a><a href="https://binacorsac.com/laptops/">Precios de Laptops</a><a href="https://binacorsac.com/catalogo/">Catálogo por pedido</a></nav>
<?= $html ?>
</div></body></html><?php
    exit;
}
function aviso($titulo, $texto, $tipo = 'ok') {
    pagina($titulo, '<h1>' . e($titulo) . '</h1><div class="msg ' . $tipo . '">' . $texto . '</div>'
        . '<p><a href="' . WEB . '">Volver a la página de emprendedores</a></p>');
}
function campo($n, $max) {
    $v = trim(str_replace(["\r", "\n", "\0", "\t"], ' ', (string) ($_POST[$n] ?? '')));
    return mb_substr(preg_replace('/\s+/', ' ', $v), 0, $max, 'UTF-8');
}

$NEGOCIOS = ['Tienda física', 'Tienda online / redes sociales', 'Técnico / servicio técnico', 'Empresa / área de compras', 'Otro'];

/* ======================= REGISTRO ======================= */
if ($a === 'registro' && $post) {
    if (!empty($_POST['sitio'])) aviso('Solicitud recibida', 'Gracias. Revisaremos su solicitud.');   // robot
    if ((int) ($_POST['t'] ?? -1) >= 0 && (int) $_POST['t'] < 4000) aviso('Un momento', 'Por favor espere unos segundos y vuelva a enviar.', 'err');
    if (bloqueado('registro', 6)) aviso('Demasiados intentos', 'Intente de nuevo en una hora.', 'err');

    $d = [
        'tipo_doc' => campo('tipo_doc', 5), 'doc' => preg_replace('/\D/', '', campo('doc', 11)),
        'razon' => campo('razon', 120), 'contacto' => campo('contacto', 80),
        'whatsapp' => preg_replace('/[^\d+]/', '', campo('whatsapp', 20)), 'correo' => strtolower(campo('correo', 120)),
        'ciudad' => campo('ciudad', 60), 'negocio' => campo('negocio', 40),
    ];
    $err = '';
    if (!in_array($d['tipo_doc'], ['RUC', 'DNI'], true)) $err = 'Elija RUC o DNI.';
    elseif ($d['tipo_doc'] === 'RUC' && !preg_match('/^(10|15|17|20)\d{9}$/', $d['doc'])) $err = 'El RUC debe tener 11 números (empieza con 10 o 20).';
    elseif ($d['tipo_doc'] === 'DNI' && !preg_match('/^\d{8}$/', $d['doc'])) $err = 'El DNI debe tener 8 números.';
    elseif (mb_strlen($d['razon']) < 3 || mb_strlen($d['contacto']) < 3) $err = 'Escriba la razón social o nombre comercial y el nombre de contacto.';
    elseif (!preg_match('/^\+?\d{9,15}$/', $d['whatsapp'])) $err = 'Escriba su número de WhatsApp (9 dígitos, ej. 998370501).';
    elseif (!filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) $err = 'Revise su correo: ahí le enviaremos su clave.';
    elseif ($d['ciudad'] === '') $err = 'Escriba su ciudad o distrito.';
    elseif (!in_array($d['negocio'], $NEGOCIOS, true)) $err = 'Elija el tipo de negocio.';
    elseif (empty($_POST['acepto'])) $err = 'Marque la casilla de autorización de datos para continuar.';
    if ($err) { anotar_fallo('registro'); aviso('Revise sus datos', e($err) . '<br><br><a href="javascript:history.back()">Volver al formulario</a>', 'err'); }

    try {
        $res = con_db(function (&$db) use ($d) {
            foreach ($db['r'] as $r) {
                if ($r['estado'] === 'rechazado') continue;
                if ($r['correo'] === $d['correo'] || $r['doc'] === $d['doc']) return ['repetido' => $r['estado']];
            }
            $r = $d + [
                'id' => $db['siguiente']++, 'fecha' => date('Y-m-d H:i'), 'estado' => 'pendiente',
                'ofertas' => !empty($_POST['ofertas']), 'consentimiento' => date('Y-m-d H:i'), 'ip' => ip(),
                'tok_admin' => token(), 'tok_baja' => token(), 'clave_hash' => '',
                'aprobado' => '', 'baja' => false, 'baja_fecha' => '', 'descargas' => 0, 'ult_descarga' => '',
            ];
            $db['r'][] = $r;
            return ['nuevo' => $r];
        });
    } catch (Throwable $ex) {
        aviso('No se pudo registrar', 'Inténtelo más tarde o escríbanos a ' . ADMIN . '.', 'err');
    }
    if (isset($res['repetido'])) {
        $t = $res['repetido'] === 'pendiente'
            ? 'Ya tenemos su solicitud y la estamos revisando. Le escribiremos a su correo.'
            : 'Usted ya está registrado. Use su clave para descargar la lista o pida una nueva con «¿Olvidó su clave?».';
        aviso('Ya está registrado', e($t));
    }
    $r = $res['nuevo'];
    $enlace = WEB . '?a=revisar&id=' . $r['id'] . '&t=' . $r['tok_admin'];
    enviar_correo(ADMIN, "Nuevo emprendedor por aprobar: {$r['razon']}", [
        'titulo' => 'Nueva solicitud N° ' . $r['id'],
        'parrafos' => ['Un emprendedor pide acceso a la lista de precios:'],
        'datos' => [$r['tipo_doc'] => $r['doc'], 'Razón social' => $r['razon'], 'Contacto' => $r['contacto'],
                    'WhatsApp' => $r['whatsapp'], 'Correo' => $r['correo'], 'Ciudad' => $r['ciudad'],
                    'Negocio' => $r['negocio'], 'Acepta ofertas' => $r['ofertas'] ? 'Sí' : 'No'],
        'botones' => [['Revisar y aprobar', $enlace, '#0b5f3c']],
        'despues' => ['Este botón es privado: no reenvíe este correo.'],
    ], $r['correo']);
    enviar_correo($r['correo'], 'Recibimos su solicitud - Programa Emprendedores Binacor', [
        'titulo' => 'Recibimos su solicitud',
        'saludo' => "Hola {$r['contacto']}:",
        'parrafos' => ['Gracias por registrarse en el Programa Emprendedores Binacor.',
                       'Revisaremos su solicitud y, al aprobarla, le enviaremos a este correo su clave personal para descargar la lista de precios especiales.'],
    ]);
    aviso('Solicitud recibida', 'Gracias, <b>' . e($r['contacto']) . '</b>. Revisaremos su solicitud y le enviaremos su clave a <b>'
        . e($r['correo']) . '</b>. Si no la ve, revise la carpeta de spam.');
}

/* ======================= REVISAR (solo ADMIN, con el enlace del correo) ======================= */
if ($a === 'revisar') {
    $id = (int) ($_REQUEST['id'] ?? 0); $t = (string) ($_REQUEST['t'] ?? '');
    $db = leer_db(); $i = buscar($db, $id);
    if ($i < 0 || !hash_equals($db['r'][$i]['tok_admin'], $t)) { anotar_fallo('admin'); aviso('Enlace no válido', 'Este enlace no es válido.', 'err'); }
    $mostrar_clave = '';
    if ($post) {
        $accion = $_POST['accion'] ?? '';
        $clave = '';
        $r = con_db(function (&$db) use ($id, $accion, &$clave) {
            $i = buscar($db, $id); $r = &$db['r'][$i];
            if ($accion === 'aprobar' || $accion === 'reactivar' || $accion === 'nueva_clave') {
                $clave = nueva_clave();
                $r['clave_hash'] = password_hash(normalizar_clave($clave), PASSWORD_DEFAULT);
                $r['estado'] = 'aprobado';
                if (!$r['aprobado']) $r['aprobado'] = date('Y-m-d H:i');
            } elseif ($accion === 'rechazar') {
                $r['estado'] = 'rechazado'; $r['clave_hash'] = '';
            } elseif ($accion === 'desactivar') {
                $r['estado'] = 'desactivado'; $r['clave_hash'] = '';
            }
            return $r;
        });
        if ($clave) {
            $grupo = trim((string) (ajustes()['grupo_whatsapp'] ?? ''));
            $botones = [['Descargar la lista de precios', WEB . '?correo=' . rawurlencode($r['correo']) . '#descargar', '#0b5f3c']];
            if ($grupo && $r['ofertas']) $botones[] = ['Unirme al grupo de WhatsApp', $grupo, '#25a244'];
            $ok = enviar_correo($r['correo'], 'Bienvenido al Programa Emprendedores Binacor', [
                'titulo' => '¡Bienvenido al Programa Emprendedores!',
                'saludo' => "Hola {$r['contacto']}:",
                'parrafos' => ['Su acceso está activo. Presione el botón: su correo ya aparecerá escrito, solo escriba esta clave.'],
                'datos' => ['Correo' => $r['correo']],
                'clave' => $clave,
                'botones' => $botones,
                'despues' => ['La clave es personal: la lista sale a su nombre.'],
                'baja' => WEB . "?a=baja&id={$r['id']}&t={$r['tok_baja']}",
            ]);
            $mostrar_clave = '<div class="msg ok">Listo: <b>' . e($r['razon']) . '</b> está aprobado. '
                . ($ok ? 'Se le envió la clave a ' . e($r['correo']) . '.' : '<b>No se pudo enviar el correo</b>: envíele usted la clave.')
                . '<br><br>Clave: <span class="clave">' . e($clave) . '</span><br><small>Solo se muestra esta vez (se guarda cifrada).</small></div>';
        } else {
            $mostrar_clave = '<div class="msg ok">Estado actualizado: <b>' . e($r['estado']) . '</b>.</div>';
        }
        $db = leer_db(); $i = buscar($db, $id);
    }
    $r = $db['r'][$i];
    $ocultos = '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="t" value="' . e($t) . '">';
    $boton = function ($accion, $texto, $clase = '') use ($ocultos, $id, $t) {
        return '<form method="post" action="?a=revisar&id=' . $id . '&t=' . e($t) . '">' . $ocultos
            . '<input type="hidden" name="accion" value="' . $accion . '"><button class="' . $clase . '">' . e($texto) . '</button></form>';
    };
    $botones = $r['estado'] === 'pendiente'
        ? $boton('aprobar', 'Aprobar y enviarle su clave', 'verde') . $boton('rechazar', 'Rechazar', 'gris')
        : ($r['estado'] === 'aprobado'
            ? $boton('nueva_clave', 'Enviarle una clave nueva') . $boton('desactivar', 'Desactivar (ya no podrá descargar)', 'gris')
            : $boton('reactivar', 'Activar y enviarle una clave', 'verde'));
    $filas = '';
    foreach (['N°' => $r['id'], 'Fecha' => $r['fecha'], 'Estado' => $r['estado'], $r['tipo_doc'] => $r['doc'],
              'Razón social' => $r['razon'], 'Contacto' => $r['contacto'], 'WhatsApp' => $r['whatsapp'], 'Correo' => $r['correo'],
              'Ciudad' => $r['ciudad'], 'Negocio' => $r['negocio'], 'Acepta ofertas' => $r['ofertas'] ? 'Sí' : 'No',
              'Descargas' => $r['descargas'] . ($r['ult_descarga'] ? ' (última ' . $r['ult_descarga'] . ')' : '')] as $k => $v) {
        $filas .= '<tr><td><b>' . e($k) . '</b></td><td>' . e($v) . '</td></tr>';
    }
    $consulta = 'https://e-consultaruc.sunat.gob.pe/cl-ti-itmrconsruc/FrameCriterioBusquedaWeb.jsp';
    pagina('Revisar emprendedor', '<h1>Revisar emprendedor</h1>' . $mostrar_clave
        . '<div class="cols"><div class="caja"><table class="det">' . $filas . '</table>'
        . ($r['tipo_doc'] === 'RUC' ? '<p><a href="' . $consulta . '" target="_blank" rel="noopener">Verificar el RUC en SUNAT</a></p>' : '')
        . '</div><div class="caja"><h2>Decisión</h2>' . $botones . '</div></div>');
}

/* ======================= DESCARGAR ======================= */
if ($a === 'descargar' && $post) {
    if (bloqueado('descarga')) aviso('Demasiados intentos', 'Por seguridad, espere una hora e intente de nuevo.', 'err');
    $correo = strtolower(campo('correo', 120)); $clave = normalizar_clave($_POST['clave'] ?? '');
    $dir = carpeta_datos();
    $lista = $dir . '/lista.xlsx';
    $r = null;
    if ($dir && !is_file($lista)) aviso('Lista no disponible', 'Estamos actualizando la lista. Intente en unos minutos.', 'err');
    if ($dir) {
        $r = con_db(function (&$db) use ($correo, $clave) {
            foreach ($db['r'] as &$x) {
                if ($x['correo'] === $correo && $x['estado'] === 'aprobado' && $x['clave_hash'] && password_verify($clave, $x['clave_hash'])) {
                    $x['descargas']++; $x['ult_descarga'] = date('Y-m-d H:i');
                    return $x;
                }
            }
            return null;
        });
    }
    if (!$r) { anotar_fallo('descarga'); aviso('No se pudo descargar', 'El correo o la clave no son correctos, o su acceso aún no está aprobado.<br><br><a href="' . WEB . '">Volver</a>', 'err'); }
    $archivo = $lista; $tmp = '';
    if (class_exists('ZipArchive')) {   // pone el nombre del emprendedor en la lista
        $tmp = tempnam(sys_get_temp_dir(), 'lst');
        if ($tmp && copy($lista, $tmp)) {
            $z = new ZipArchive();
            if ($z->open($tmp) === true) {
                $nuevo = htmlspecialchars('Lista exclusiva para: ' . $r['razon'] . ' (' . $r['tipo_doc'] . ' ' . $r['doc']
                         . ') - descargada el ' . date('d/m/Y H:i'), ENT_XML1, 'UTF-8');
                foreach (['xl/sharedStrings.xml', 'xl/worksheets/sheet1.xml'] as $parte) {   // Excel usa la primera
                    $xml = $z->getFromName($parte);
                    if ($xml === false) continue;
                    foreach (array_merge([MARCA_LISTA], MARCAS_ANTES) as $m) {
                        $marca = htmlspecialchars($m, ENT_XML1, 'UTF-8');
                        if (strpos($xml, $marca) !== false) {
                            $z->addFromString($parte, str_replace($marca, $nuevo, $xml));
                            break 2;
                        }
                    }
                }
                $z->close();
                $archivo = $tmp;
            }
        }
    }
    $nombre = 'Lista_Precios_Emprendedores_Binacor_' . date('Ymd', filemtime($lista)) . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    header('Content-Length: ' . filesize($archivo));
    readfile($archivo);
    if ($tmp) @unlink($tmp);
    exit;
}

/* ======================= OLVIDÉ MI CLAVE ======================= */
if ($a === 'olvide' && $post) {
    if (bloqueado('olvide', 5)) aviso('Demasiados intentos', 'Intente de nuevo en una hora.', 'err');
    anotar_fallo('olvide');   // cuenta cada pedido (máximo 5 por hora)
    $correo = strtolower(campo('correo', 120));
    $clave = '';
    $r = con_db(function (&$db) use ($correo, &$clave) {
        foreach ($db['r'] as &$x) {
            if ($x['correo'] === $correo && $x['estado'] === 'aprobado') {
                $clave = nueva_clave();
                $x['clave_hash'] = password_hash(normalizar_clave($clave), PASSWORD_DEFAULT);
                return $x;
            }
        }
        return null;
    });
    if ($r) {
        enviar_correo($r['correo'], 'Su nueva clave - Programa Emprendedores Binacor', [
            'titulo' => 'Su nueva clave',
            'saludo' => "Hola {$r['contacto']}:",
            'parrafos' => ['Pidió una clave nueva. La anterior ya no funciona.'],
            'datos' => ['Correo' => $r['correo']],
            'clave' => $clave,
            'botones' => [['Descargar la lista de precios', WEB . '?correo=' . rawurlencode($r['correo']) . '#descargar', '#0b5f3c']],
            'despues' => ['Si usted no pidió este cambio, avísenos por WhatsApp.'],
        ]);
    }
    aviso('Revise su correo', 'Si ese correo está registrado y aprobado, le enviamos una clave nueva. Revise también la carpeta de spam.');
}

/* ======================= BAJA DE OFERTAS ======================= */
if ($a === 'baja') {
    $id = (int) ($_REQUEST['id'] ?? 0); $t = (string) ($_REQUEST['t'] ?? '');
    $db = leer_db(); $i = buscar($db, $id);
    if ($i < 0 || !hash_equals($db['r'][$i]['tok_baja'], $t)) aviso('Enlace no válido', 'Este enlace no es válido.', 'err');
    if ($post) {
        con_db(function (&$db) use ($id) { $i = buscar($db, $id); $db['r'][$i]['baja'] = true; $db['r'][$i]['ofertas'] = false; $db['r'][$i]['baja_fecha'] = date('Y-m-d H:i'); });
        aviso('Listo', 'Ya no le enviaremos ofertas. Puede seguir descargando la lista con su clave.');
    }
    pagina('Dejar de recibir ofertas', '<h1>Dejar de recibir ofertas</h1><div class="caja"><p>Ya no recibirá ofertas de Binacor por WhatsApp ni por correo. Podrá seguir descargando la lista con su clave.</p>'
        . '<form method="post"><button class="gris">Confirmar: no quiero recibir ofertas</button></form></div>');
}

/* ======================= PÁGINA PRINCIPAL ======================= */
$ops = '';
foreach ($NEGOCIOS as $n) $ops .= '<option>' . e($n) . '</option>';
$hay_lista = ($d = carpeta_datos()) && is_file($d . '/lista.xlsx');
// el botón del correo trae ?correo=...: se escribe solo y el cursor queda en la clave
$pre = strtolower(trim((string) ($_GET['correo'] ?? '')));
if (!filter_var($pre, FILTER_VALIDATE_EMAIL)) $pre = '';
pagina('Programa Emprendedores', '
<h1>Programa Emprendedores Binacor</h1>
<p class="sub"><b>Compre para revender:</b> lista de precios especiales de laptops en Excel, siempre actualizada. Regístrese una vez: al aprobar su solicitud le enviamos una clave personal.</p>
<div class="cols">
  <form class="caja" method="post" action="?a=registro" id="fReg">
    <h2>1. Registrarme como emprendedor</h2>
    <p class="ayuda">Revisamos cada solicitud (normalmente el mismo día hábil).</p>
    <div class="fila">
      <div><label for="tipo_doc">Documento</label><select id="tipo_doc" name="tipo_doc"><option>RUC</option><option>DNI</option></select></div>
      <div><label for="doc">Número</label><input id="doc" name="doc" inputmode="numeric" maxlength="11" required autocomplete="off"></div>
    </div>
    <label for="razon">Razón social o nombre comercial</label><input id="razon" name="razon" maxlength="120" required autocomplete="organization">
    <label for="contacto">Nombre de contacto</label><input id="contacto" name="contacto" maxlength="80" required autocomplete="name">
    <div class="fila">
      <div><label for="whatsapp">WhatsApp</label><input id="whatsapp" name="whatsapp" inputmode="tel" maxlength="20" required autocomplete="tel" placeholder="998370501"></div>
      <div><label for="correo">Correo</label><input id="correo" name="correo" type="email" maxlength="120" required autocomplete="email"></div>
    </div>
    <div class="fila">
      <div><label for="ciudad">Ciudad / distrito</label><input id="ciudad" name="ciudad" maxlength="60" required></div>
      <div><label for="negocio">Tipo de negocio</label><select id="negocio" name="negocio" required><option value="">Elija...</option>' . $ops . '</select></div>
    </div>
    <input class="oculto" name="sitio" tabindex="-1" autocomplete="off" aria-hidden="true">
    <input type="hidden" name="t" id="t" value="-1">
    <label class="check"><input type="checkbox" name="acepto" value="1" required> <span>Autorizo a ' . e(EMPRESA) . ' a usar mis datos para gestionar mi acceso como emprendedor (ver aviso de privacidad abajo).</span></label>
    <label class="check"><input type="checkbox" name="ofertas" value="1" checked> <span>Quiero recibir ofertas y novedades por WhatsApp y correo, y ser invitado al grupo de emprendedores. Puedo darme de baja cuando quiera.</span></label>
    <button>Enviar solicitud</button>
  </form>
  <div>
    <form class="caja" method="post" action="?a=descargar" id="descargar"' . ($pre ? ' style="border:2px solid #0b5f3c"' : '') . '>
      <h2>2. Ya tengo mi clave</h2>
      <p class="ayuda">' . ($hay_lista ? 'Descargue la lista más reciente.' : 'La lista se está preparando.') . '</p>
      <label for="dcorreo">Correo registrado</label><input id="dcorreo" name="correo" type="email" required autocomplete="email" value="' . e($pre) . '">
      <label for="dclave">Clave</label><input id="dclave" name="clave" required autocomplete="current-password" placeholder="XXXX-XXXX" autocapitalize="characters"' . ($pre ? ' autofocus' : '') . '>
      <button class="verde">Descargar lista en Excel</button>
    </form>
    <form class="caja" method="post" action="?a=olvide" style="margin-top:12px">
      <h2>¿Olvidó su clave?</h2>
      <p class="ayuda">Le enviamos una nueva a su correo registrado.</p>
      <input name="correo" type="email" required placeholder="Correo registrado" autocomplete="email">
      <button class="gris">Enviarme una clave nueva</button>
    </form>
  </div>
</div>
<p class="priv"><b>Aviso de privacidad.</b> ' . e(EMPRESA) . ', RUC 20555780525, Av. Bolivia 148, tienda 619, Cercado de Lima, es responsable de los datos que nos entrega. Los usamos para verificar su negocio, darle acceso a la lista de precios y, si lo autoriza, enviarle ofertas por WhatsApp y correo e invitarlo a nuestro grupo de emprendedores. No los vendemos ni los compartimos con terceros. Se conservan mientras sea emprendedor activo o hasta que pida su eliminación. Puede acceder, corregir o eliminar sus datos, o retirar su autorización, escribiendo a ' . e(ADMIN) . ' (Ley N° 29733 de Protección de Datos Personales).</p>
<script>
  var t0 = performance.now();
  document.getElementById("fReg").addEventListener("submit", function () { document.getElementById("t").value = Math.round(performance.now() - t0); });
  var dc = document.getElementById("dcorreo"), dk = document.getElementById("dclave");
  if (dc.value && !dk.value) { document.getElementById("descargar").scrollIntoView({ block: "center" }); dk.focus(); }
</script>');
