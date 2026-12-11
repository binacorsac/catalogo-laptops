<?php
// Dirección anterior: el programa ahora se llama "Emprendedores". Redirige conservando los enlaces (aprobar, baja, etc.).
$q = $_SERVER['QUERY_STRING'] ?? '';
header('Location: https://binacorsac.com/laptops/emprendedores/' . ($q !== '' ? '?' . $q : ''), true, $_SERVER['REQUEST_METHOD'] === 'POST' ? 307 : 301);
exit;
