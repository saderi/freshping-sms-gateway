<?php

$root = dirname(__DIR__);
$failures = 0;

function farazsms_assert($condition, $message)
{
    global $failures;
    if ($condition) {
        echo "PASS: $message\n";
        return;
    }
    $failures++;
    echo "FAIL: $message\n";
}

function farazsms_header_value($headers, $wanted)
{
    foreach ($headers as $name => $value) {
        if (strtolower($name) === strtolower($wanted)) {
            return $value;
        }
    }
    return null;
}

function farazsms_free_port()
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        fwrite(STDERR, "Unable to allocate a local port: $errstr\n");
        exit(1);
    }
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    $parts = explode(':', $name);
    return (int) end($parts);
}

function farazsms_wait_for_server($port, $timeoutSeconds = 5)
{
    $deadline = microtime(true) + $timeoutSeconds;
    while (microtime(true) < $deadline) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if ($fp) {
            fclose($fp);
            return true;
        }
        usleep(50000);
    }
    return false;
}

$phpFiles = array(
    $root . '/index.php',
    $root . '/config-sample.php',
    $root . '/gateways/kavenegar.php',
    $root . '/gateways/clickatell.php',
    $root . '/gateways/farazsms.php',
    $root . '/tests/farazsms_test.php',
    $root . '/tests/mock_farazsms_router.php',
);

foreach ($phpFiles as $phpFile) {
    $output = array();
    $exitCode = 0;
    exec('php -l ' . escapeshellarg($phpFile) . ' 2>&1', $output, $exitCode);
    farazsms_assert($exitCode === 0, 'php -l ' . basename($phpFile) . ' (' . implode(' ', $output) . ')');
}

require $root . '/config-sample.php';
farazsms_assert(array_key_exists('farazsms', $apiKeys), 'config-sample.php defines $apiKeys[farazsms]');
farazsms_assert(array_key_exists('farazsms', $receptor), 'config-sample.php defines $receptor[farazsms]');
farazsms_assert(array_key_exists('farazsms', $lineNumbers), 'config-sample.php defines $lineNumbers[farazsms]');
farazsms_assert(array_key_exists('farazsms', $activeSender), 'config-sample.php defines $activeSender[farazsms]');
farazsms_assert(array_key_exists('kavenegar', $apiKeys) && array_key_exists('clickatell', $apiKeys), 'existing provider config keys remain present');

require $root . '/gateways/farazsms.php';
farazsms_assert(function_exists('farazsms_send'), 'farazsms_send() is defined');

$captureFile = sys_get_temp_dir() . '/farazsms_mock_capture_' . getmypid() . '.json';
@unlink($captureFile);

$port = farazsms_free_port();
$router = $root . '/tests/mock_farazsms_router.php';
$command = 'FARAZSMS_MOCK_CAPTURE=' . escapeshellarg($captureFile)
    . ' php -S 127.0.0.1:' . $port . ' ' . escapeshellarg($router)
    . ' > /tmp/farazsms_mock_server.log 2>&1';

$descriptors = array(
    0 => array('pipe', 'r'),
    1 => array('pipe', 'w'),
    2 => array('pipe', 'w'),
);
$process = proc_open($command, $descriptors, $pipes);
if (!is_resource($process)) {
    fwrite(STDERR, "Unable to start mock Faraz SMS server\n");
    exit(1);
}

if (!farazsms_wait_for_server($port)) {
    proc_terminate($process);
    proc_close($process);
    fwrite(STDERR, "Mock Faraz SMS server did not start\n");
    exit(1);
}

$apiKeys['farazsms'] = 'test-api-key';
$receptor['farazsms'] = '09120000000';
$lineNumbers['farazsms'] = '90008361';
$farazsmsBaseUrl = 'http://127.0.0.1:' . $port;

$message = 'Your site has a problem. Site name: https://www.example.com/.';
$response = farazsms_send($apiKeys['farazsms'], $receptor['farazsms'], $message);
$decoded = json_decode($response, true);

farazsms_assert(is_array($decoded), 'farazsms_send() returns JSON from the API');
farazsms_assert(isset($decoded['status']) && $decoded['status'] === 'success', 'mock API reports success');

farazsms_assert(file_exists($captureFile), 'mock server captured the outbound request');
$capture = json_decode(file_get_contents($captureFile), true);
farazsms_assert(is_array($capture), 'captured request is valid JSON');
farazsms_assert(isset($capture['method']) && $capture['method'] === 'POST', 'request method is POST');
farazsms_assert(isset($capture['uri']) && strpos($capture['uri'], '/ws/v1/sms/simple') === 0, 'request path is /ws/v1/sms/simple');

$headers = isset($capture['headers']) && is_array($capture['headers']) ? $capture['headers'] : array();
farazsms_assert(farazsms_header_value($headers, 'Api-Key') === 'test-api-key', 'Api-Key header is sent');
farazsms_assert(farazsms_header_value($headers, 'Content-Type') === 'application/json', 'Content-Type is application/json');
farazsms_assert(farazsms_header_value($headers, 'Accept') === 'application/json', 'Accept is application/json');

$body = json_decode(isset($capture['body']) ? $capture['body'] : '', true);
farazsms_assert(is_array($body), 'request body is JSON');
farazsms_assert(isset($body['text']) && $body['text'] === $message, 'request body includes the SMS text');
farazsms_assert(isset($body['recipients']) && $body['recipients'] === array('09120000000'), 'request body includes recipients array');
farazsms_assert(isset($body['line_number']) && $body['line_number'] === '90008361', 'request body includes line_number from config');
farazsms_assert(isset($body['number_format']) && $body['number_format'] === 'english', 'request body sets number_format to english');

@unlink($captureFile);
$unauth = farazsms_send('', $receptor['farazsms'], $message);
$unauthDecoded = json_decode($unauth, true);
farazsms_assert(is_array($unauthDecoded) && isset($unauthDecoded['status']) && $unauthDecoded['status'] === 'error', 'empty API key is rejected by the API');

proc_terminate($process);
proc_close($process);
@unlink($captureFile);

$farazsmsBaseUrl = 'http://127.0.0.1:1';
$networkError = farazsms_send('test-api-key', '09120000000', $message);
farazsms_assert(is_string($networkError) && $networkError !== '' && json_decode($networkError, true) === null, 'curl transport errors are returned as a message');

if ($failures > 0) {
    echo "\n$failures test(s) failed\n";
    exit(1);
}

echo "\nAll Faraz SMS tests passed\n";
exit(0);
