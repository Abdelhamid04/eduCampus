<?php
$k = getenv('OPENAI_API_KEY') ?: '';
if ($k === '') {
    echo "NO_KEY\n";
    exit(1);
}
$ca = __DIR__ . '/../certs/cacert.pem';
if (!is_file($ca)) {
    echo "NO_CA:" . $ca . "\n";
    exit(2);
}
$ch = curl_init('https://api.openai.com/v1/models');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $k],
    CURLOPT_CAINFO => $ca,
    CURLOPT_CONNECTTIMEOUT_MS => 6000,
    CURLOPT_TIMEOUT_MS => 20000,
    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
]);
$raw = curl_exec($ch);
if ($raw === false) {
    echo 'ERR:' . curl_error($ch) . "\n";
    curl_close($ch);
    exit(3);
}
$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
echo "HTTP:" . $status . " OK\n";
echo substr($raw, 0, 500) . "\n";
