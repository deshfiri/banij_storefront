<?php

/*
| Puts a version in place, or takes it out again. On its own on purpose: no
| framework, no autoloading, nothing but PHP itself, because it runs while the
| framework's own files are being replaced, and from the guard when the new
| code cannot start at all. A copy is kept outside the code it replaces.
*/

if (! class_exists('BanijStoreSwap', false)) {
    final class BanijStoreSwap
    {
        /**
         * Old out to the backup, new in from the unpacked version. Undone if any
         * part of it fails.
         *
         * @param  array<string, mixed>  $plan  base, fresh, backup, folders[], files[], removed[]
         * @return string|null what went wrong
         */
        public static function apply(array $plan): ?string
        {
            // Written down before anything moves, so a run cut short can be undone too.
            $plan['done'] = array_map(fn (array $move) => [$move[0], $move[1], file_exists($plan['base'].'/'.$move[0])], self::moves($plan));

            if (! self::write($plan['backup'].'/plan.json', (string) json_encode($plan))) {
                return 'plan.json';
            }

            foreach ($plan['done'] as [$path, $incoming, $had]) {
                if (($had && ! self::move($plan['base'].'/'.$path, $plan['backup'].'/'.$path))
                    || ($incoming && ! self::move($plan['fresh'].'/'.$path, $plan['base'].'/'.$path))) {
                    self::undo($plan, $plan['done']);
                    self::forget($plan['base']);

                    return $path;
                }
            }

            self::forget($plan['base']);

            return null;
        }

        /** The version that was there before, back in place. */
        public static function restore(string $planFile): bool
        {
            $plan = json_decode((string) @file_get_contents($planFile), true);

            if (! is_array($plan) || ! isset($plan['done'])) {
                return false;
            }

            $whole = self::undo($plan, $plan['done']);
            self::forget($plan['base']);

            return $whole;
        }

        /**
         * @param  array<string, mixed>  $plan
         * @param  array<int, array{0: string, 1: bool, 2: bool}>  $done
         */
        private static function undo(array $plan, array $done): bool
        {
            $whole = true;

            foreach (array_reverse($done) as [$path, $incoming, $had]) {
                $now = $plan['base'].'/'.$path;
                $kept = $plan['backup'].'/'.$path;

                // Already put back by an earlier try that was cut short.
                if ($had && ! file_exists($kept)) {
                    continue;
                }

                if ($incoming && file_exists($now)) {
                    $whole = self::move($now, $plan['fresh'].'/'.$path) && $whole;
                }

                if ($had) {
                    $whole = self::move($kept, $now) && $whole;
                }
            }

            return $whole;
        }

        /**
         * @param  array<string, mixed>  $plan
         * @return array<int, array{0: string, 1: bool}>
         */
        private static function moves(array $plan): array
        {
            $moves = [];

            foreach ([['files', true], ['folders', true], ['removed', false]] as [$kind, $incoming]) {
                foreach ($plan[$kind] as $path) {
                    $moves[] = [$path, $incoming];
                }
            }

            return $moves;
        }

        private static function move(string $from, string $to): bool
        {
            $folder = dirname($to);

            return (is_dir($folder) || @mkdir($folder, 0755, true) || is_dir($folder)) && @rename($from, $to);
        }

        /** What was worked out from the old files and must not be used with the new ones. */
        private static function forget(string $base): void
        {
            foreach (['/bootstrap/cache/*.php', '/storage/framework/views/*.php'] as $pattern) {
                foreach (glob($base.$pattern) ?: [] as $file) {
                    @unlink($file);
                }
            }

            clearstatcache(true);

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
        }

        public static function write(string $file, string $content): bool
        {
            return @file_put_contents($file.'.new', $content) === strlen($content) && @rename($file.'.new', $file);
        }
    }
}
