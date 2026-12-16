<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/cli_only.php';

umask(0077);
$config = __DIR__.'/../includes/config.php';
$private = '/var/lib/homevlad-private';
$keyPath = $private.'/panel-encryption.key';
$lock = fopen($private.'/panel-config.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock panel configuration');
if (is_file($config)) require $config;
if (file_exists($keyPath)) {
    $key = trim((string)file_get_contents($keyPath));
    if ($key === '' || (defined('ENCRYPTION_KEY') && !hash_equals(ENCRYPTION_KEY, $key))) {
        throw new RuntimeException('Panel encryption key is missing or inconsistent');
    }
} else {
    $key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : bin2hex(random_bytes(16));
    $tmp = tempnam($private, 'panel-key-');
    if (!$key || !$tmp || file_put_contents($tmp, $key) !== strlen($key)
        || !rename($tmp, $keyPath)) throw new RuntimeException('Cannot persist panel encryption key');
}
if (is_file($config)) return;

// Render PHP literals, including passwords containing quotes, ampersands or backslashes.
$template = file_get_contents($config.'.simple');
foreach (['DB_HOST'=>'DB_HOST','DB_NAME'=>'DB_NAME','DB_USER'=>'DB_USER','DB_PASS'=>'DB_PASSWORD','ENCRYPTION_KEY'=>null] as $name=>$env) {
    $value = $env === null ? $key : getenv($env);
    if ($value === false || $value === '') throw new RuntimeException("Missing $name");
    $template = str_replace("define('$name', '')", "define('$name', ".var_export($value,true).")", $template, $count);
    if ($count !== 1) throw new RuntimeException("Invalid configuration template for $name");
}
$tmp = $config.'.tmp.php';
if (file_put_contents($tmp, $template) !== strlen($template) || !chgrp($tmp,'www-data')
    || !chmod($tmp,0640) || !rename($tmp,$config)) throw new RuntimeException('Cannot install panel configuration');
