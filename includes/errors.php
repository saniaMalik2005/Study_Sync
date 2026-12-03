<?php
// =====================================================
// Shob error ekhane dhora hoy.
// Kaj korar somoy error dekhte chaile nicher line e false ke true koro.
// Jomar age abar false kore dio.
// =====================================================
if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', false);
}

ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

// Output age jome thake, jate error hole adha-render howa page fele deya jay
ob_start();

// User ke vodro error page dekhay (ar API hole JSON pathay)
function app_fail(int $code, string $message): void
{
    // Ager ordhek render howa output fele dai
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (!headers_sent()) {
        http_response_code($code);
    }

    // API (JSON) request hole JSON-i uttor dibo
    $wantsJson = false;
    foreach (headers_list() as $header) {
        if (stripos($header, 'content-type:') === 0 && stripos($header, 'application/json') !== false) {
            $wantsJson = true;
        }
    }

    if ($wantsJson) {
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }

    $home = defined('BASE_URL') ? BASE_URL : '/StudySync';
    $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Something went wrong | StudySync</title></head>'
       . '<body style="margin:0;font-family:system-ui,Segoe UI,Roboto,sans-serif;background:#f4f6fb;color:#1f2937;'
       . 'display:flex;align-items:center;justify-content:center;min-height:100vh;">'
       . '<div style="background:#fff;border-radius:16px;padding:2.5rem;max-width:460px;margin:1rem;text-align:center;'
       . 'box-shadow:0 8px 24px rgba(16,24,40,.08);">'
       . '<div style="font-size:3rem;font-weight:700;color:#4f46e5;">' . (int)$code . '</div>'
       . '<h1 style="font-size:1.4rem;margin:.5rem 0;">Something went wrong</h1>'
       . '<p style="color:#6b7280;">' . $safe . '</p>'
       . '<a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '/index.php" '
       . 'style="display:inline-block;margin-top:1rem;background:#4f46e5;color:#fff;text-decoration:none;'
       . 'padding:.6rem 1.2rem;border-radius:10px;">Back to Home</a>'
       . '</div></body></html>';
    exit;
}

// Je exception kew dhorlo na, shegulo ekhane ashe
set_exception_handler(function (Throwable $e) {
    error_log((string)$e);
    app_fail(500, APP_DEBUG ? $e->getMessage() : 'Something went wrong, try again.');
});

// Fatal error hole (jemon memory sesh) tao vodro page dekhai
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        app_fail(500, APP_DEBUG ? $err['message'] : 'Something went wrong, try again.');
    }
});