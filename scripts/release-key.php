<?php

/*
| Makes the key that signs store versions. Run once, on the owner's computer:
|
|   php scripts/release-key.php
|
| The private half goes to GitHub (and one copy to keep safe offline); the public
| half goes into config/updates.php. Losing the private half means every store
| needs one update by hand, so keep the copy.
*/

$pair = sodium_crypto_sign_keypair();
$private = base64_encode(sodium_crypto_sign_secretkey($pair));
$public = base64_encode(sodium_crypto_sign_publickey($pair));
$config = dirname(__DIR__).'/config/updates.php';
$text = (string) file_get_contents($config);

if (preg_match("/'public_keys' => \\[\\s*\\]/", $text) !== 1) {
    fwrite(STDERR, "There is already a key in config/updates.php. Nothing was changed.\n");
    exit(1);
}

$copy = getenv('HOME').'/Banij-store-update-key-KEEP-SAFE.txt';

if (file_exists($copy)) {
    fwrite(STDERR, "{$copy} already exists. Nothing was changed.\n");
    exit(1);
}

$gh = proc_open(['gh', 'secret', 'set', 'STORE_UPDATE_SIGNING_KEY', '-R', 'deshfiri/banij_storefront', '-e', 'store-updates'], [['pipe', 'r'], STDOUT, STDERR], $pipes);
fwrite($pipes[0], $private);
fclose($pipes[0]);

if (proc_close($gh) !== 0) {
    fwrite(STDERR, "GitHub did not take the key. Nothing was changed.\n");
    exit(1);
}

umask(0077);
file_put_contents($copy, "Banij store update signing key. Keep this private and offline.\n\n{$private}\n");
file_put_contents($config, preg_replace("/'public_keys' => \\[\\s*\\]/", "'public_keys' => [\n        '{$public}',\n    ]", $text));

echo "Done. The public key is in config/updates.php:\n{$public}\n\nMove this file somewhere safe and offline, such as a password manager:\n{$copy}\n";
