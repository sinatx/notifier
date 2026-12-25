<?php

$captureFile = getenv('FARAZSMS_CAPTURE');
$headers = function_exists('getallheaders') ? getallheaders() : [];
$rawBody = file_get_contents('php://input');

if ($captureFile) {
    file_put_contents($captureFile, json_encode([
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'uri' => $_SERVER['REQUEST_URI'] ?? '',
        'headers' => $headers,
        'body' => json_decode($rawBody, true),
        'raw_body' => $rawBody,
    ]));
}

header('Content-Type: application/json');
echo json_encode([
    'status' => 'success',
    'message' => '',
    'data' => [
        'id' => 6976329,
        'type' => strpos($_SERVER['REQUEST_URI'] ?? '', '/pattern') !== false ? 'pattern' : 'simple',
        'status' => 'in-queue',
        'metadata' => new stdClass(),
        'schedule' => null,
    ],
]);
