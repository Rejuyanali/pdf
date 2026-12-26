<?php
/**
 * FIX: "403 Forbidden - Apache/2.4.58 (Win64) ... Server at localhost"
 *
 * WHY IT HAPPENS
 * --------------
 * Apana Apache/XAMPP local host par notes kholne ki koshish kar rahe the, lekin
 * URL galat tarike se ban rahi thi:
 *
 *   http://localhost/pdfrefix%3DaHR0cHM6...%26Expires%3D...
 *
 * Dekhiye: "/pdfrefix%3D..." — matlab poora signed query string ek FILE NAME ka
 * hissa ban gaya hai (isliye %3D '=' aur %26 '&' encode ho gaye hain).
 * Apache aise path ko dhoondh nahi pata -> 403 Forbidden.
 *
 * Kaam karne wala version (ClassX jaisa) viewer.html ko properly query params
 * ke saath load karta hai:
 *
 *   https://pdfweb.classx.co.in/pdfjs-latest/web/viewer.html?file=<encoded-pdf-url>&title=...
 *
 * IS FILE KA USE
 * --------------
 * Ye ek chhota local redirector/proxy hai. Ise apne XAMPP htdocs me rakhiye
 * (jaise C:\xampp\htdocs\classx-notes\index.php) aur browser me kholiye:
 *
 *   http://localhost/classx-notes/index.php
 *
 * Ya direct PDF URL pass kariye:
 *   http://localhost/classx-notes/index.php?url=https://static-db-v2.appx.co.in/notes2/....pdf?...signed...
 *
 * NOTE: Signed URLs (URLPrefix/Expires/KeyName/Signature) Google Edge-Cache
 * verify karta hai. Agar signature expire ho gaya ho ya URL copy karte waqt
 * koi character bigad gaya ho (+ / = ), to CDN khud 403/404 dega — ye Apache
 * ki galti nahi. Fresh signed URL hamesha API response se hi lena chahiye,
 * manually type/copy nahi karna chahiye.
 */

// ---------------- CONFIG ----------------
$viewer_html = <<<'HTML'
<!doctype html>
<html>
<head><meta charset="utf-8"><title>Notes Viewer</title>
<style>html,body{margin:0;height:100%}iframe{width:100%;height:100%;border:0}</style>
</head>
<body>
<iframe id="v" src=""></iframe>
<script>
  // ClassX-style pdf.js viewer (CORS allow karta hai)
  var pdf = new URLSearchParams(location.search).get('url') || '__PDF_URL__';
  var viewer = 'https://pdfweb.classx.co.in/pdfjs-latest/web/viewer.html?file=' + encodeURIComponent(pdf);
  document.getElementById('v').src = viewer;
</script>
</body>
</html>
HTML;

// ---------------- HELPERS ----------------

/** Query string ko preserve karke re-build kare (double-encoding se bachne ke liye). */
function build_viewer_url(?string $pdfUrl): string
{
    if ($pdfUrl === null || $pdfUrl === '') {
        return '';
    }
    // agar user ne purani galat "localhost/pdfrefix%3D..." wali cheez paste ki ho,
    // to pehle usse decode karke asli query nikal lo
    if (stripos($pdfUrl, '/pdfrefix') !== false || stripos($pdfUrl, '%26Expires%3D') !== false) {
        $decoded = rawurldecode($pdfUrl);
        // "pdfrefix=<b64>&Expires=...&KeyName=...&Signature=..." nikaalo
        if (preg_match('#pdfrefix=([^&]+)&(Expires=[^&]+)&(KeyName=[^&]+)&(Signature=[^&]+)#', $decoded, $m)) {
            $b64 = $m[1];
            $b64 .= str_repeat('=', (4 - strlen($b64) % 4) % 4); // padding fix
            $prefix = base64_decode($b64); // ye asli signed PDF URL hota hai
            $pdfUrl = $prefix . '?' . $m[2] . '&' . $m[3] . '&' . $m[4];
        }
    }
    return $pdfUrl;
}

// ---------------- ROUTING ----------------

// Case 1: ?url=... diya gaya -> seedha viewer me bhejo
if (isset($_GET['url']) && $_GET['url'] !== '') {
    $pdf = build_viewer_url($_GET['url']);
    header('Content-Type: text/html; charset=utf-8');
    echo str_replace('__PDF_URL__', htmlspecialchars($pdf, ENT_QUOTES), $viewer_html);
    exit;
}

// Case 2: ?proxy=... -> server-side proxy (kabhi-kabhi CDN Referer check karta hai)
if (isset($_GET['proxy']) && $_GET['proxy'] !== '') {
    $pdf = build_viewer_url($_GET['proxy']);
    $ch = curl_init($pdf);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false, // XAMPP par kabhi-kabhi CA bundle missing hota hai
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/126.0 Safari/537.36',
            'Referer: https://pdfweb.classx.co.in/',
        ],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ctype = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    http_response_code($code === 200 ? 200 : $code);
    header('Content-Type: ' . ($ctype ?: 'application/pdf'));
    echo $body;
    exit;
}

// Case 3: koi param nahi -> demo page with last-known URL (repair attempt included)
$demoPdf = build_viewer_url(
    'https://static-db-v2.appx.co.in/notes2/2026-07-16-0.8823560243029577.pdf'
    . '?URLPrefix=aHR0cHM6Ly9zdGF0aWMtZGItdjIuYXBweC5jby5pbi9ub3RlczIvMjAyNi0wNy0xNi0wLjg4MjM1NjAyNDMwMjk1NzcucGRm'
    . '&Expires=1798286157&KeyName=appx-pdf-keyset'
    . '&Signature=LTxdi4aXfg9DUikkqoNkgczVv1GCbfvJW5n7R1T5u9Rbu4vl43wBMxl1RP5-1DbLoMvElYuc5SnRpCzPXYxhBA'
);
header('Content-Type: text/html; charset=utf-8');
echo str_replace('__PDF_URL__', htmlspecialchars($demoPdf, ENT_QUOTES), $viewer_html);
