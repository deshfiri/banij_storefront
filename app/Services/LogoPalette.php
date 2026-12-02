<?php

namespace App\Services;

use App\Support\Colour;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The colours a shop's logo is made of: its main colour and, when it has one,
 * a second, clearly different colour. Read once per logo URL (a new upload is a
 * new URL) and remembered, so pages never wait on the logo after the first one.
 */
class LogoPalette
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_PIXELS = 16_000_000;

    /** Remembered this long once read; a logo that could not be read is tried again sooner. */
    private const TTL_FOUND = 60 * 60 * 24 * 30;

    private const TTL_MISSING = 60 * 10;

    /** @return array{primary:string,secondary:?string}|null */
    public function forUrl(string $url): ?array
    {
        $key = 'sf:logo-palette:v1:'.sha1($url);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return isset($cached['primary']) ? $cached : null;
        }

        $palette = $this->read($url);
        Cache::put($key, $palette ?? ['none' => true], $palette === null ? self::TTL_MISSING : self::TTL_FOUND);

        return $palette;
    }

    /** @return array{primary:string,secondary:?string}|null */
    private function read(string $url): ?array
    {
        if (! self::isPublicAddress($url)) {
            Log::info('Logo colours: the logo address is not a public web address.', ['url' => $url]);

            return null;
        }

        try {
            // No redirects: one could lead anywhere, the checked address could not.
            $response = Http::timeout(4)->connectTimeout(2)->withoutRedirecting()->accept('image/*')->get($url);
        } catch (Throwable $e) {
            Log::info('Logo colours: the logo could not be fetched.', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }

        $bytes = $response->body();

        if (! $response->successful() || $bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }

        return self::extract($bytes);
    }

    /**
     * Whether the logo address is an ordinary web address on the internet. The
     * server fetches it, so an address on this machine or the host's private
     * network (127.0.0.1, 10.x, 169.254.169.254 and the like) is never asked
     * for. A name that does not resolve is left to the request, which fails.
     */
    public static function isPublicAddress(string $url): bool
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || strtolower($host) === 'localhost') {
            return false;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * The palette of an image file's bytes (PNG, JPEG, WebP, GIF, AVIF or SVG).
     *
     * @return array{primary:string,secondary:?string}|null
     */
    public static function extract(string $bytes): ?array
    {
        $head = ltrim(substr($bytes, 0, 1024));

        if (str_starts_with($head, '<') && stripos($bytes, '<svg') !== false) {
            return self::fromSamples(self::svgColours($bytes));
        }

        return self::fromSamples(self::rasterPixels($bytes));
    }

    /**
     * Every colour an SVG names (hex, rgb(), in attributes or styles), one sample per mention.
     *
     * @return list<array{0:int,1:int,2:int}>
     */
    private static function svgColours(string $svg): array
    {
        $samples = [];

        if (preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})(?![0-9a-z])/i', $svg, $m)) {
            foreach ($m[1] as $hex) {
                $samples[] = Colour::rgb($hex);
            }
        }

        if (preg_match_all('/rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i', $svg, $m, PREG_SET_ORDER)) {
            foreach ($m as $c) {
                $samples[] = [min(255, (int) $c[1]), min(255, (int) $c[2]), min(255, (int) $c[3])];
            }
        }

        return $samples;
    }

    /**
     * The visible pixels of a raster image, scaled down to 64×64 first.
     *
     * @return list<array{0:int,1:int,2:int}>
     */
    private static function rasterPixels(string $bytes): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [];
        }

        $size = @getimagesizefromstring($bytes);

        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            return [];
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            return [];
        }

        $side = 64;
        $small = imagecreatetruecolor($side, $side);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagefill($small, 0, 0, imagecolorallocatealpha($small, 0, 0, 0, 127));
        imagecopyresampled($small, $source, 0, 0, 0, 0, $side, $side, imagesx($source), imagesy($source));
        imagedestroy($source);

        $pixels = [];

        for ($y = 0; $y < $side; $y++) {
            for ($x = 0; $x < $side; $x++) {
                $c = imagecolorat($small, $x, $y);

                if ((($c >> 24) & 0x7F) > 80) {
                    continue; // mostly transparent
                }

                $pixels[] = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
            }
        }

        imagedestroy($small);

        return $pixels;
    }

    /**
     * Pick the colours from samples: vivid colours are grouped by hue and the
     * biggest, most saturated group wins; white and grey backgrounds never do.
     * Each group's colour is its most common shade, so the blended pixels at a
     * shape's edge do not wash it out. A logo with no colour at all (black on
     * white) gives its dark ink.
     *
     * @param  list<array{0:int,1:int,2:int}>  $samples
     * @return array{primary:string,secondary:?string}|null
     */
    public static function fromSamples(array $samples): ?array
    {
        if ($samples === []) {
            return null;
        }

        $groups = [];
        $dark = ['n' => 0, 'shades' => []];

        foreach ($samples as $rgb) {
            [$h, $s, $l] = Colour::hsl($rgb);

            if ($s >= 0.25 && $l >= 0.12 && $l <= 0.9) {
                $bin = (int) floor($h / 20) % 18;
                $groups[$bin] ??= ['n' => 0, 'score' => 0.0, 'hue' => $bin * 20 + 10, 'shades' => []];
                $groups[$bin]['n']++;
                $groups[$bin]['score'] += 0.4 + $s;
                self::count($groups[$bin]['shades'], $rgb);
            } elseif ($l < 0.35) {
                $dark['n']++;
                self::count($dark['shades'], $rgb);
            }
        }

        $total = count($samples);
        $groups = array_values(array_filter($groups, static fn (array $g): bool => $g['n'] >= max(1, $total * 0.01)));

        if ($groups === []) {
            return $dark['n'] >= max(1, $total * 0.02) ? ['primary' => self::commonest($dark['shades']), 'secondary' => null] : null;
        }

        usort($groups, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $main = $groups[0];
        $secondary = null;

        foreach (array_slice($groups, 1) as $group) {
            $apart = abs($group['hue'] - $main['hue']);

            if (min($apart, 360 - $apart) >= 40 && $group['score'] >= $main['score'] * 0.08) {
                $secondary = self::commonest($group['shades']);
                break;
            }
        }

        return ['primary' => self::commonest($main['shades']), 'secondary' => $secondary];
    }

    /**
     * Tally a sample under its shade (5 bits a channel), keeping the sum for the average.
     *
     * @param  array<int, array{0:int,1:int,2:int,3:int}>  $shades
     * @param  array{0:int,1:int,2:int}  $rgb
     */
    private static function count(array &$shades, array $rgb): void
    {
        $key = (($rgb[0] >> 3) << 10) | (($rgb[1] >> 3) << 5) | ($rgb[2] >> 3);
        $shades[$key] ??= [0, 0, 0, 0];
        $shades[$key][0] += $rgb[0];
        $shades[$key][1] += $rgb[1];
        $shades[$key][2] += $rgb[2];
        $shades[$key][3]++;
    }

    /** @param  array<int, array{0:int,1:int,2:int,3:int}>  $shades */
    private static function commonest(array $shades): string
    {
        $best = null;

        foreach ($shades as $shade) {
            if ($best === null || $shade[3] > $best[3]) {
                $best = $shade;
            }
        }

        return Colour::hex([$best[0] / $best[3], $best[1] / $best[3], $best[2] / $best[3]]);
    }
}
