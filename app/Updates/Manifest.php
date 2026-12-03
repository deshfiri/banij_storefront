<?php

namespace App\Updates;

/**
 * What one version is made of, signed. Nothing in it is believed before the
 * signature over its exact bytes is checked.
 */
final class Manifest
{
    /**
     * @param  list<string>  $chunks  sha256 of each piece of the package, in order
     * @param  array<string, string>  $files  path => sha256, all but vendor
     */
    private function __construct(
        public readonly string $version,
        public readonly string $minPhp,
        public readonly int $size,
        public readonly string $sha256,
        public readonly array $chunks,
        public readonly array $files,
        public readonly int $entries,
        public readonly string $raw,
        public readonly string $signature,
    ) {}

    /**
     * @param  list<string>|null  $keys  base64 public keys
     *
     * @throws UpdateStopped
     */
    public static function verified(string $raw, string $signature, ?array $keys = null): self
    {
        if (! function_exists('sodium_crypto_sign_verify_detached')) {
            throw UpdateStopped::manual('php_extension', 'sodium');
        }

        $keys ??= array_values((array) config('updates.public_keys'));
        $bytes = base64_decode($signature, true);
        $genuine = false;

        foreach ($keys as $key) {
            $public = base64_decode((string) $key, true);

            if ($public !== false && strlen($public) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                && $bytes !== false && strlen($bytes) === SODIUM_CRYPTO_SIGN_BYTES
                && sodium_crypto_sign_verify_detached($bytes, $raw, $public)) {
                $genuine = true;
            }
        }

        $data = json_decode($raw, true);

        if (! $genuine || ! is_array($data)) {
            throw UpdateStopped::failed('not_genuine');
        }

        $package = is_array($data['package'] ?? null) ? $data['package'] : [];
        $version = $data['version'] ?? null;
        $chunks = $package['chunks'] ?? null;
        $files = $data['files'] ?? null;

        if (($data['format'] ?? null) !== 1 || ! is_string($version) || ! self::isVersion($version)
            || ! is_array($chunks) || ! is_array($files) || ! is_int($package['size'] ?? null)
            || ! is_string($package['sha256'] ?? null) || ! is_int($data['entries'] ?? null)) {
            throw UpdateStopped::failed('not_readable');
        }

        foreach (array_keys($files) as $path) {
            if (! Rules::shippable((string) $path)) {
                throw UpdateStopped::failed('not_readable', (string) $path);
            }
        }

        return new self($version, (string) ($data['min_php'] ?? '8.3.0'), $package['size'], $package['sha256'],
            array_values(array_map('strval', $chunks)), array_map('strval', $files), $data['entries'], $raw, $signature);
    }

    public static function isVersion(string $version): bool
    {
        return preg_match('/^(0|[1-9]\d{0,4})\.(0|[1-9]\d{0,4})\.(0|[1-9]\d{0,4})$/D', $version) === 1;
    }
}
