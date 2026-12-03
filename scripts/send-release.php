<?php

/*
| Hands a built version to Banij. No password: Banij takes it only because the
| signature is genuine, and every piece because the signed list names it.
|
|   php scripts/send-release.php <folder> https://hub.banij.co
*/

function call(string $method, string $url, string $body, string $type): array
{
    for ($try = 1; ; $try++) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ['Content-Type: '.$type, 'Accept: application/json', 'Expect:'],
        ]);
        $answer = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($status >= 200 && $status < 300) {
            return (array) json_decode((string) $answer, true);
        }

        // Asked to slow down, or a moment's trouble.
        if ($try < 6 && ($status === 0 || $status === 429 || $status >= 500)) {
            sleep($try * 5);

            continue;
        }

        fwrite(STDERR, "Banij answered {$status}: ".substr((string) $answer, 0, 400)."\n");
        exit(1);
    }
}

[$folder, $banij] = [rtrim($argv[1] ?? '', '/'), rtrim($argv[2] ?? '', '/')];

if (! is_file($folder.'/manifest.json') || ! preg_match('#^https?://#', $banij)) {
    fwrite(STDERR, "Usage: php scripts/send-release.php <folder> <Banij address>\n");
    exit(1);
}

$manifest = (string) file_get_contents($folder.'/manifest.json');
$facts = json_decode($manifest, true);
$base = $banij.'/api/store-releases';

$begun = call('POST', $base, json_encode(['manifest' => base64_encode($manifest), 'signature' => trim((string) file_get_contents($folder.'/manifest.sig'))]), 'application/json');
$package = fopen($folder.'/package.zip', 'rb');

foreach ($begun['missing'] ?? [] as $piece) {
    fseek($package, $piece * $facts['package']['piece']);
    call('PUT', "{$base}/{$facts['version']}/chunks/{$piece}", (string) stream_get_contents($package, $facts['package']['piece']), 'application/octet-stream');
    echo '.';
}

$done = call('POST', "{$base}/{$facts['version']}/complete", '{}', 'application/json');
echo "\nBanij has version {$facts['version']}: ".($done['status'] ?? '?')."\n";
