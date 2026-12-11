<?php header('Content-Type: text/plain'); echo PHP_VERSION, ' curl=', extension_loaded('curl')?1:0, ' mbstring=', extension_loaded('mbstring')?1:0, ' json=', function_exists('json_encode')?1:0;
