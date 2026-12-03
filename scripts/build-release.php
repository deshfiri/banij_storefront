<?php

/*
| Packs this checkout as one version and signs it.
|
|   STORE_UPDATE_SIGNING_KEY=… php scripts/build-release.php <folder> ["what changed"]
|
| Writes package.zip, manifest.json and manifest.sig. The version is the one in
| VERSION. The files are the ones git tracks, and the vendor folder as it stands
| (run `composer install --no-dev` first).
*/

require __DIR__.'/../app/Updates/Rules.php';

use App\Updates\Rules;

const PIECE = 512 * 1024;

function stop(string $why): never
{
    fwrite(STDERR, $why."\n");
    exit(1);
}

$root = dirname(__DIR__);
$out = rtrim($argv[1] ?? '', '/');
$notes = trim($argv[2] ?? '');
$key = base64_decode(trim((string) getenv('STORE_UPDATE_SIGNING_KEY')), true);

$out !== '' || stop('Give a folder to write to.');
($key !== false && strlen($key) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) || stop('STORE_UPDATE_SIGNING_KEY is missing or not a signing key.');
is_dir($out) || mkdir($out, 0700, true) || stop('Cannot write to '.$out);

$version = trim((string) file_get_contents($root.'/VERSION'));
preg_match('/^(0|[1-9]\d{0,4})\.(0|[1-9]\d{0,4})\.(0|[1-9]\d{0,4})$/D', $version) === 1 || stop('VERSION must look like 1.2.0.');

// A key the stores do not know would make a version no store accepts.
$known = (require $root.'/config/updates.php')['public_keys'];
in_array(base64_encode(sodium_crypto_sign_publickey_from_secretkey($key)), $known, true) || stop('This signing key is not one of the keys in config/updates.php.');

exec('git -C '.escapeshellarg($root).' status --porcelain --untracked-files=no -- . ":!vendor" ":!bootstrap/cache"', $dirty);
$dirty === [] || getenv('ALLOW_DIRTY') || stop("Commit first. Changed files:\n".implode("\n", $dirty));

exec('git -C '.escapeshellarg($root).' ls-files', $tracked);
$paths = array_filter($tracked, fn (string $path) => ! Rules::isVendor($path) && Rules::shippable($path) && is_file($root.'/'.$path) && ! is_link($root.'/'.$path));

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/vendor', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile() && ! $file->isLink()) {
        $paths[] = substr($file->getPathname(), strlen($root) + 1);
    }
}

$paths = array_values(array_unique(array_filter($paths, fn (string $path) => ! str_contains($path, '/.git/') && ! str_contains($path, 'pest/.temp/'))));
sort($paths);

$zip = new ZipArchive;
$zip->open($out.'/package.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || stop('Cannot write the package.');
$files = [];
$entries = 0;

foreach ($paths as $path) {
    Rules::shippable($path) || stop('Not allowed in a version: '.$path);
    $zip->addFile($root.'/'.$path, $path);
    $zip->setMtimeName($path, time());
    $entries++;

    if (! Rules::isVendor($path)) {
        $files[$path] = hash_file('sha256', $root.'/'.$path);
    }
}

$zip->close() || stop('Cannot finish the package.');

$chunks = [];
$package = fopen($out.'/package.zip', 'rb');

while (($bytes = fread($package, PIECE)) !== false && $bytes !== '') {
    while (strlen($bytes) < PIECE && ! feof($package)) {
        $bytes .= fread($package, PIECE - strlen($bytes));
    }

    $chunks[] = hash('sha256', $bytes);
}

// What the packed libraries themselves ask for.
$minPhp = preg_match('/PHP_VERSION_ID >= (\d)(\d\d)(\d\d)/', (string) @file_get_contents($root.'/vendor/composer/platform_check.php'), $asked) === 1
    ? sprintf('%d.%d.%d', $asked[1], $asked[2], $asked[3])
    : '8.3.0';

$manifest = json_encode([
    'format' => 1,
    'version' => $version,
    'notes' => $notes,
    'made_at' => gmdate('c'),
    'commit' => trim((string) shell_exec('git -C '.escapeshellarg($root).' rev-parse HEAD')),
    'min_php' => $minPhp,
    'package' => ['size' => filesize($out.'/package.zip'), 'sha256' => hash_file('sha256', $out.'/package.zip'), 'piece' => PIECE, 'chunks' => $chunks],
    'entries' => $entries,
    'files' => $files,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

file_put_contents($out.'/manifest.json', $manifest);
file_put_contents($out.'/manifest.sig', base64_encode(sodium_crypto_sign_detached($manifest, $key)));

printf("Version %s: %d files, %.1f MB, %d pieces.\n", $version, $entries, filesize($out.'/package.zip') / 1048576, count($chunks));
