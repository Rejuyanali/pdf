<?php
/**
 * proxy.php — signed ClassX/AppX CDN PDF ko server-side fetch karke
 * browser ko dene ke liye (CORS + referer/UA based 403 bypass).
 *
 * Use:  index.html?file=proxy.php?target=<urlencoded-signed-url>
 *   ya: patch.js automatically yahi karta hai.
 */

$target = isset($_GET['target']) ? trim($_GET['target']) : '';

// sirf in hosts ki allow-list — open proxy mat baniye
$allowed = array(
    'static-db-v2.appx.co.in',
    'static-db.appx.co.in',
    'pdfweb.classx.co.in',
    'storage.classx.co.in',
);

function is_allowed($u, $allowed) {
    $h = parse_url($u, PHP_URL_HOST);
    return $h && in_array(strtolower($h), $allowed, true);
}

if (!$target || !preg_match('~^https?://~i', $target) || !is_allowed($target, $allowed)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Bad or disallowed target URL. Allowed hosts: " . implode(', ', $allowed);
    exit;
}

$ch = curl_init($target);
curl_setopt_array($ch, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 5,
    CURLOPT_TIMEOUT        => 120,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_HTTPHEADER     => array(
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'Accept: application/pdf,application/octet-stream,*/*',
        'Referer: https://pdfweb.classx.co.in/',
        'Origin: https://pdfweb.classx.co.in',
    ),
));
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ctype = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$err = curl_error($ch);
curl_close($ch);

if ($body === false) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=utf-8');
    echo "cURL error: " . $err;
    exit;
}

if ($code !== 200) {
    http_response_code($code ?: 502);
    // upstream ka body (aksar error page) chhodo taaki debug ho sake
    header('Content-Type: text/plain; charset=utf-8');
    echo "Upstream returned HTTP $code for:\n$target\n\n";
    echo substr(strip_tags($body), 0, 500);
    exit;
}

header('Content-Type: ' . ($ctype ?: 'application/pdf'));
header('Content-Length: ' . strlen($body));
header('Accept-Ranges: none');
header('Cache-Control: no-store');
echo $body;
