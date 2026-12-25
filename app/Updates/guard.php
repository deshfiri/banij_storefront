<?php

/*
| Runs before any of the shop's own code while a version is being put in place
| (public/index.php loads storage/framework/maintenance.php, which loads this).
| Visitors see a short page. If the new version does not prove itself in time,
| the version before it is put back - here, where the new code cannot interfere.
| $banijGuard is the folder this update keeps its notes in.
*/

if (! isset($banijGuard)) {
    return;
}

require_once $banijGuard.'/swap.php';

$banijGuardNotes = json_decode((string) @file_get_contents($banijGuard.'/guard.json'), true);

$banijGuardUndo = static function (string $reason) use ($banijGuard, $banijGuardNotes): void {
    $plan = is_array($banijGuardNotes) ? (string) ($banijGuardNotes['plan'] ?? '') : '';

    if ($plan !== '' && is_file($plan) && ! BanijStoreSwap::restore($plan)) {
        $reason = 'not_restored';
    }

    $state = json_decode((string) @file_get_contents($banijGuard.'/state.json'), true);
    $state = array_merge(is_array($state) ? $state : [], ['state' => 'rolled_back', 'step' => 'idle', 'reason' => $reason, 'told' => false, 'at' => time()]);
    BanijStoreSwap::write($banijGuard.'/state.json', (string) json_encode($state));
    @unlink($banijGuardNotes['page'] ?? '');
};

if (! is_array($banijGuardNotes)) {
    return;
}

if (time() > (int) $banijGuardNotes['until'] || (int) $banijGuardNotes['tries'] >= 4) {
    $banijGuardUndo('not_confirmed');

    return;
}

$banijGuardPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

if (str_ends_with($banijGuardPath, '/banij/update') && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // A try is counted once the new version has answered, and only when it could
    // not: anybody may post to this address, and the new version refuses what
    // Banij did not sign, so only a call it failed on is held against it.
    register_shutdown_function(static function () use ($banijGuard, $banijGuardUndo, $banijGuardNotes): void {
        $error = error_get_last();

        if ($error !== null && is_file((string) $banijGuardNotes['page'])
            && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) {
            $banijGuardUndo('stopped');

            return;
        }

        $status = http_response_code();

        if (is_int($status) && $status >= 500 && is_file((string) $banijGuardNotes['page'])) {
            $notes = json_decode((string) @file_get_contents($banijGuard.'/guard.json'), true);

            if (is_array($notes)) {
                $notes['tries'] = (int) ($notes['tries'] ?? 0) + 1;
                BanijStoreSwap::write($banijGuard.'/guard.json', (string) json_encode($notes));
            }
        }
    });

    return;
}

// Banij's webhooks get an answer Banij reads as "try again shortly", not a page.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && preg_match('~/(webhooks?/banij-api|webhooks/feriwala)$~', $banijGuardPath) === 1) {
    http_response_code(503);
    header('Retry-After: 60');
    header('Cache-Control: no-store');
    header('Content-Type: application/json');
    echo '{"error":"updating"}';
    exit;
}

http_response_code(503);
header('Retry-After: 60');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="30"><title>Back in a moment</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;text-align:center}main{padding:24px}h1{font-size:22px;margin:0 0 8px}p{margin:4px 0;color:#475569}</style></head><body><main><h1>Back in a moment</h1><p>We are making this shop better. Please try again in a minute.</p><p lang="bn">দোকানটি আপডেট হচ্ছে। এক মিনিট পর আবার চেষ্টা করুন।</p></main></body></html>';
exit;
