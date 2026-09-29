<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Ibmk\Bot\WebhookHandler;

$rawBody = file_get_contents('php://input');

$headers = [];
if (function_exists('getallheaders')) {
    $headers = getallheaders() ?: [];
}
foreach ($_SERVER as $key => $val) {
    if (str_starts_with($key, 'HTTP_')) {
        $headerName = str_replace('_', '-', substr($key, 5));
        if (!isset($headers[$headerName])) {
            $headers[$headerName] = $val;
        }
    }
}

$handler = new WebhookHandler();
$response = $handler->handleRequest($rawBody, $headers);

http_response_code($response['status_code']);
header('Content-Type: application/json; charset=utf-8');
echo $response['body'];
