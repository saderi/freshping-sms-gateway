<?php

$captureFile = getenv('FARAZSMS_MOCK_CAPTURE');
if ($captureFile === false || $captureFile === '') {
    $captureFile = sys_get_temp_dir() . '/farazsms_mock_capture.json';
}

$headers = function_exists('getallheaders') ? getallheaders() : array();
$normalizedHeaders = array();
foreach ($headers as $name => $value) {
    $normalizedHeaders[$name] = $value;
}

$record = array(
    'method' => isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
    'uri' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
    'headers' => $normalizedHeaders,
    'body' => file_get_contents('php://input'),
);
file_put_contents($captureFile, json_encode($record));

header('Content-Type: application/json');

$path = parse_url($record['uri'], PHP_URL_PATH);
if ($record['method'] !== 'POST' || $path !== '/ws/v1/sms/simple') {
    http_response_code(404);
    echo json_encode(array(
        'status' => 'error',
        'message' => 'Not found',
        'data' => null,
    ));
    return;
}

$apiKey = '';
foreach ($normalizedHeaders as $name => $value) {
    if (strtolower($name) === 'api-key') {
        $apiKey = $value;
        break;
    }
}

if ($apiKey === '') {
    http_response_code(401);
    echo json_encode(array(
        'status' => 'error',
        'message' => 'Auth required',
        'data' => null,
    ));
    return;
}

http_response_code(200);
echo json_encode(array(
    'status' => 'success',
    'message' => '',
    'data' => array(
        'id' => 1,
        'type' => 'simple',
        'status' => 'in-queue',
        'metadata' => new stdClass(),
        'schedule' => null,
    ),
));
