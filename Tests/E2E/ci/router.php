<?php

// Router script for `php -S ... -t public` (CI): files in public/ are served as they are, everything else goes to TYPO3.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && is_file(getcwd() . $path) && !str_ends_with($path, '.php')) {
    return false;
}
require getcwd() . '/index.php';
