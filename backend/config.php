<?php
$local = [];
if (is_file(__DIR__ . '/config.local.php')) {
    $local = require __DIR__ . '/config.local.php';
}

function cfg(string $key, $default = null) {
    global $local;
    $env = getenv($key);
    if ($env !== false && $env !== '') return $env;
    return $local[$key] ?? $default;
}
