<?php
// Pour essayer P3 sur son ordinateur seulement : php -S localhost:8080 routeur.php
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/install.php' || (is_file(__DIR__ . $path) && !str_ends_with($path, '.php'))) {
    return false;
}
require __DIR__ . '/index.php';
