<?php

declare(strict_types=1);

// Security router for PHP's local development server. Apache uses .htaccess.
$root = realpath(__DIR__);
$path = rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$path = str_replace('\\', '/', $path);
$relative = ltrim($path, '/');
$denied = preg_match('~^(?:app|bin|database|docs|reports|scripts|tests|vendor)(?:/|$)~i', $relative)
    || preg_match('~(?:^|/)[.]~', $relative)
    || preg_match('~(?:^|/)(?:config(?:[.].*)?[.]php|composer[.](?:json|lock)|README(?:[.].*)?|default[.]php|router[.]php|sample-items[.]json)$~i', $relative)
    || preg_match('~[.](?:sql|log|ini|bak|dist|md|ps1|sh)$~i', $relative);
if ($denied) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found.';
    return true;
}
if ($relative === '') $relative = 'index.php';
$candidate = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
if ($candidate === false || !str_starts_with($candidate, $root . DIRECTORY_SEPARATOR) || !is_file($candidate)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found.';
    return true;
}
return false;
