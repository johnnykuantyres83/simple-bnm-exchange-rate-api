<?php

$config = include __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

function respond_json($payload, $statusCode)
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function normalize_currency_code($value)
{
    $value = strtoupper(trim((string) $value));

    if ($value === '') {
        return 'ALL';
    }

    return $value;
}

function extract_currency_rows($response)
{
    $rows = array();

    if (isset($response['data']) && is_array($response['data'])) {
        $rows = $response['data'];
    } elseif (isset($response[0]) && is_array($response[0])) {
        $rows = $response;
    }

    $normalized = array();

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $code = '';
        if (isset($row['currency_code'])) {
            $code = $row['currency_code'];
        } elseif (isset($row['currencyCode'])) {
            $code = $row['currencyCode'];
        } elseif (isset($row['currency'])) {
            $code = $row['currency'];
        }

        $code = normalize_currency_code($code);
        if ($code === 'ALL') {
            continue;
        }

        $unit = null;
        if (isset($row['unit'])) {
            $unit = $row['unit'];
        }

        $buyingRate = null;
        if (isset($row['buying_rate'])) {
            $buyingRate = $row['buying_rate'];
        } elseif (isset($row['buy_rate'])) {
            $buyingRate = $row['buy_rate'];
        }

        $sellingRate = null;
        if (isset($row['selling_rate'])) {
            $sellingRate = $row['selling_rate'];
        } elseif (isset($row['sell_rate'])) {
            $sellingRate = $row['sell_rate'];
        }

        $normalized[$code] = array(
            'unit' => $unit,
            'buying_rate' => $buyingRate,
            'selling_rate' => $sellingRate,
        );
    }

    return $normalized;
}

function save_cache_file($filePath, $data)
{
    $directory = dirname($filePath);

    if (!is_dir($directory)) {
        if (!mkdir($directory, 0777, true) && !is_dir($directory)) {
            return false;
        }
    }

    $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($encoded === false) {
        return false;
    }

    return file_put_contents($filePath, $encoded) !== false;
}

$session = isset($_GET['session']) ? strtoupper(trim($_GET['session'])) : $config['default_session'];
if (!in_array($session, $config['allowed_sessions'])) {
    respond_json(array(
        'status' => 'error',
        'message' => 'Invalid session. Allowed values are 0900, 1200, and 1700.',
    ), 400);
}

$currency = isset($_GET['currency']) ? normalize_currency_code($_GET['currency']) : strtoupper($config['default_currency']);
$fetchAll = ($currency === '' || $currency === 'ALL');

$query = http_build_query(array('session' => $session));
$url = $config['api_url'] . '?' . $query;

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, (int) $config['timeout']);
curl_setopt($ch, CURLOPT_HTTPHEADER, array($config['api_header']));
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $config['ssl_verify'] ? 2 : 0);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $config['ssl_verify'] ? 1 : 0);

$responseBody = curl_exec($ch);
$curlError = curl_error($ch);
$curlErrorNo = curl_errno($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($responseBody === false || $curlErrorNo !== 0) {
    respond_json(array(
        'status' => 'error',
        'message' => 'API request failed.',
        'error' => $curlError !== '' ? $curlError : 'Unable to connect to BNM exchange rate API.',
    ), 502);
}

if ($httpCode < 200 || $httpCode >= 300) {
    respond_json(array(
        'status' => 'error',
        'message' => 'BNM API returned an unexpected HTTP status.',
        'http_code' => $httpCode,
    ), 502);
}

if (trim($responseBody) === '') {
    respond_json(array(
        'status' => 'error',
        'message' => 'Empty response received from BNM API.',
    ), 502);
}

$decoded = json_decode($responseBody, true);
if (!is_array($decoded)) {
    respond_json(array(
        'status' => 'error',
        'message' => 'Invalid JSON returned by BNM API.',
        'json_error' => function_exists('json_last_error_msg') ? json_last_error_msg() : 'json_decode failed',
    ), 502);
}

$currencies = extract_currency_rows($decoded);
if (empty($currencies)) {
    respond_json(array(
        'status' => 'error',
        'message' => 'No currency data found in the API response.',
    ), 502);
}

if (!$fetchAll) {
    if (!isset($currencies[$currency])) {
        respond_json(array(
            'status' => 'error',
            'message' => 'Requested currency not found.',
            'currency' => $currency,
        ), 404);
    }

    $currencies = array($currency => $currencies[$currency]);
}

if (!save_cache_file($config['cache_file'], $currencies)) {
    respond_json(array(
        'status' => 'error',
        'message' => 'Unable to save currency cache file.',
    ), 500);
}

respond_json($currencies, 200);
