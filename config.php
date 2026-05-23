<?php

return array(
    'api_url' => 'https://api.bnm.gov.my/public/exchange-rate',
    'api_header' => 'Accept: application/vnd.BNM.API.v1+json',
    'timeout' => 10,
    'ssl_verify' => true,
    'default_session' => '1700',
    'allowed_sessions' => array('0900', '1200', '1700'),
    'default_currency' => 'all',
    'cache_file' => __DIR__ . '/cache/international_currency.json',
);
