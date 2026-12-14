<?php

declare(strict_types=1);

use EnrolmentSync\Http\Api;

require __DIR__ . '/../src/autoload.php';

$env = array_merge(getenv() ?: [], $_ENV);
$api = new Api($env, $env['UPLOAD_DIR'] ?? dirname(__DIR__) . '/var/uploads');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$body = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? (string) file_get_contents('php://input') : '';

$api->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $path, $_FILES, $body);
