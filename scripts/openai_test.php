<?php
$k = getenv('OPENAI_API_KEY');
if (!$k) {
    echo "NO_KEY\n";
    exit(1);
}
$ch = curl_init('https://api.openai.com/v1/models');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, array('Authorization: Bearer '.$k));
$r = curl_exec($ch);
if ($r === false) {
    echo 'ERR:'.curl_error($ch)."\n";
    exit(2);
}
echo 'OK:'.substr($r,0,500)."\n";
curl_close($ch);
