<?php

namespace App\Updates;

use App\Erp\Client;
use App\Erp\ErpException;
use BanijStoreSwap;
use Closure;
use DOMDocument;
use Illuminate\Support\Facades\Artisan;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

/**
 * Takes this shop from one version to the next (D49), a little at a time.
 *
 * Banij says when to look, never what to run: the shop asks Banij over its own
 * signed connection which version is meant for it, and installs it only when
 * the version carries a genuine signature. Each call does as much as it has time
 * for and stops; the next one carries on. Until the swap nothing of the shop
 * has changed; after it, the guard puts the old version back unless the new one
 * proves itself.
 */
class Updater
{
    private string $base;

    private string $home;

    private float $until = 0;

    /** The code in memory is no longer the code on disk: end this process. */
    private bool $leaving = false;

    /**
     * The try Banij asked for, as soon as it asks: a stop before the version is
     * verified (a missing extension, an unreadable signature) is still about it.
     *
     * @var array{version: string, attempt: string}|null
     */
    private ?array $trying = null;

    /** @var Closure(): void */
    private Closure $leave;

    public function __construct(private readonly Client $erp, private readonly SiteCheck $check, private readonly DatabaseBackup $backup)
    {
        $this->base = base_path();
        $this->home = storage_path('app/updates');
        $this->leave = static function (): void {
            exit;
        };
    }

    /** For tests: another installation, and what to do instead of ending the process. */
    public function at(string $base, Closure $leave): self
    {
        $this->base = $base;
        $this->home = $base.'/storage/app/updates';
        $this->leave = $leave;

        return $this;
    }

    /**
     * What to do instead of ending the process once the code on disk has
     * changed: a caller still waiting for its answer is sent it first.
     */
    public function whenLeaving(Closure $leave): self
    {
        $this->leave = $leave;

        return $this;
    }

    /** Whether a try is under way and wants to be called again soon. */
    public function isUnderWay(): bool
    {
        return ($this->state()['state'] ?? '') === 'working';
    }

    public static function version(?string $base = null): string
    {
        $version = trim((string) @file_get_contents(($base ?? base_path()).'/VERSION'));

        return Manifest::isVersion($version) ? $version : '0.0.0';
    }

    public function run(): void
    {
        if (array_filter((array) config('updates.public_keys')) === []) {
            return;
        }

        if (! is_dir($this->home) && ! @mkdir($this->home, 0700, true)) {
            $this->say(['state' => 'manual', 'reason' => 'not_writable', 'detail' => 'storage']);

            return;
        }

        $lock = @fopen($this->home.'/lock', 'c');

        // Another call is at work: it will finish what this one came for.
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }

        @file_put_contents($this->home.'/.htaccess', "Require all denied\nDeny from all\n");
        @ignore_user_abort(true);
        @set_time_limit(180);
        $this->until = microtime(true) + max(3, (int) config('updates.seconds_per_run'));

        try {
            $this->work();
        } catch (ErpException $unreachable) {
            // Banij did not answer: nothing lost, the next call carries on.
            report($unreachable);
        } catch (UpdateStopped $stopped) {
            $this->stop($stopped->state, $stopped->reason, $stopped->detail);
        } catch (Throwable $fault) {
            report($fault);
            $this->stop('failed', 'fault', class_basename($fault).': '.$fault->getMessage());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        if ($this->leaving) {
            ($this->leave)();
        }
    }

    private function work(): void
    {
        $state = $this->state();

        if (($state['step'] ?? '') === 'swapped') {
            $this->confirm($state);

            return;
        }

        if (($state['told'] ?? true) === false) {
            $this->tell($state);
        }

        $asked = $this->erp->get('/updates', ['version' => self::version($this->base), 'php' => PHP_VERSION, 'needs' => $this->needs()]);
        $wanted = is_array($asked['data'] ?? null) ? $asked['data'] : [];
        $action = $wanted['action'] ?? null;

        if ($action === 'rollback') {
            $this->goBack((string) ($wanted['version'] ?? ''));

            return;
        }

        if ($action !== 'install') {
            return;
        }

        $this->trying = ['version' => (string) ($wanted['version'] ?? ''), 'attempt' => (string) ($wanted['attempt'] ?? '1')];

        $manifest = Manifest::verified((string) base64_decode((string) ($wanted['manifest'] ?? ''), true), (string) ($wanted['signature'] ?? ''));

        if (version_compare($manifest->version, self::version($this->base), '<=')) {
            // It runs this version or a newer one already (put in by hand, say).
            // That is the answer: Banij is told, rather than asking until it gives up.
            $this->say($this->remember([
                'state' => 'updated', 'step' => 'idle', 'version' => $manifest->version,
                'attempt' => (string) ($wanted['attempt'] ?? '1'), 'reason' => null, 'detail' => null, 'told' => true,
            ]));

            return;
        }

        $attempt = (string) ($wanted['attempt'] ?? '1');

        // This try is over, however it ended. Banij is told again and nothing is
        // begun: only a person may start another try.
        if (($state['version'] ?? null) === $manifest->version && ($state['attempt'] ?? null) === $attempt
            && in_array($state['state'] ?? '', ['failed', 'rolled_back', 'skipped', 'manual'], true)) {
            $this->tell($state);

            return;
        }

        if (($state['version'] ?? null) !== $manifest->version || ($state['attempt'] ?? null) !== $attempt
            || ! in_array($state['step'] ?? '', ['check', 'download', 'unpack', 'prepare', 'swap'], true)) {
            $this->clear($this->home.'/new');
            $state = $this->remember([
                'state' => 'working', 'step' => 'check', 'version' => $manifest->version, 'attempt' => $attempt,
                'from' => self::version($this->base), 'have' => 0, 'reason' => null, 'detail' => null, 'told' => true,
            ]);
        }

        $steps = ['check', 'download', 'unpack', 'prepare', 'swap'];

        while (($at = array_search($state['step'], $steps, true)) !== false) {
            $state = match ($steps[$at]) {
                'check' => $this->look($state, $manifest, is_array($wanted['baseline'] ?? null) ? $wanted['baseline'] : null),
                'download' => $this->download($state, $manifest),
                'unpack' => $this->unpack($state, $manifest),
                'prepare' => $this->prepare($state, $manifest),
                'swap' => $this->swap($state, $manifest),
            };

            if ($this->leaving) {
                return;
            }

            if (microtime(true) > $this->until) {
                break;
            }
        }

        $this->tell($state);
    }

    /**
     * What this hosting lacks for the shop to update itself, said to Banij each
     * time it asks, so the lack shows before a version is sent: `sodium`, `zip`,
     * `dom`, `not_writable:<folder>`, or `none`.
     */
    private function needs(): string
    {
        $needs = [];

        if (! function_exists('sodium_crypto_sign_verify_detached')) {
            $needs[] = 'sodium';
        }

        if (! class_exists(ZipArchive::class)) {
            $needs[] = 'zip';
        }

        if (! $this->hasDom()) {
            $needs[] = 'dom';
        }

        foreach ($this->writableFolders() as $folder) {
            if (! is_writable($this->base.$folder)) {
                $needs[] = 'not_writable:'.($folder === '' ? '/' : $folder);
            }
        }

        return $needs === [] ? 'none' : implode(',', array_slice($needs, 0, 10));
    }

    /**
     * PHP's `dom` extension, which SafeHtml cleans formatted text with: without
     * it, a product with a formatted description answers 500 while the rest of
     * the shop works.
     */
    protected function hasDom(): bool
    {
        return class_exists(DOMDocument::class);
    }

    /**
     * @return list<string> the folders an update writes to, from the shop's own
     */
    private function writableFolders(): array
    {
        return ['', '/storage/framework', '/bootstrap/cache', '/public', '/database', ...array_map(fn (string $folder) => '/'.$folder, Rules::FOLDERS)];
    }

    /**
     * Whether this shop can take the version by itself.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>|null  $baseline
     * @return array<string, mixed>
     */
    private function look(array $state, Manifest $manifest, ?array $baseline): array
    {
        if (version_compare(PHP_VERSION, $manifest->minPhp, '<')) {
            throw UpdateStopped::manual('php_version', $manifest->minPhp);
        }

        if (! class_exists(ZipArchive::class)) {
            throw UpdateStopped::manual('php_extension', 'zip');
        }

        if (! $this->hasDom()) {
            throw UpdateStopped::manual('php_extension', 'dom');
        }

        if (! $this->servedFromHere()) {
            throw UpdateStopped::manual('folder_setup');
        }

        if (is_file($this->base.'/storage/framework/down') || is_file($this->page())) {
            throw UpdateStopped::skipped('maintenance');
        }

        foreach ($this->writableFolders() as $folder) {
            if (! is_writable($this->base.$folder)) {
                throw UpdateStopped::manual('not_writable', $folder === '' ? '/' : $folder);
            }
        }

        // Renaming is instant only within one disk.
        if ((@stat($this->base)['dev'] ?? 0) !== (@stat($this->home)['dev'] ?? 1)) {
            throw UpdateStopped::manual('two_disks');
        }

        $free = function_exists('disk_free_space') ? @disk_free_space($this->home) : false;

        if ($free !== false && $free < $manifest->size * 8 + 50_000_000) {
            throw UpdateStopped::manual('disk_space');
        }

        if ($baseline === null) {
            throw UpdateStopped::manual('unknown_version', self::version($this->base));
        }

        $was = Manifest::verified((string) base64_decode((string) ($baseline['manifest'] ?? ''), true), (string) ($baseline['signature'] ?? ''));

        if ($was->version !== self::version($this->base)) {
            throw UpdateStopped::manual('unknown_version', self::version($this->base));
        }

        if (($changed = $this->changedFiles($was)) !== []) {
            throw UpdateStopped::skipped('changed_files', implode(', ', array_slice($changed, 0, 5)).(count($changed) > 5 ? ' +'.(count($changed) - 5) : ''));
        }

        return $this->remember(['step' => 'download', 'have' => 0, 'was' => array_keys($was->files)]);
    }

    /**
     * Files of this installation that are not as they were shipped.
     *
     * @return list<string>
     */
    private function changedFiles(Manifest $was): array
    {
        $changed = [];

        foreach ($was->files as $path => $hash) {
            if (in_array($path, Rules::KEPT_WHEN_EDITED, true)) {
                continue;
            }

            $file = $this->base.'/'.$path;

            if (! is_file($file) || ! hash_equals($hash, (string) hash_file('sha256', $file))) {
                $changed[] = $path;
            }
        }

        // Files somebody added where only the shop's own code lives.
        foreach (Rules::FOLDERS as $folder) {
            if ($folder === 'vendor') {
                continue;
            }

            foreach ($this->filesIn($this->base.'/'.$folder) as $path) {
                $path = $folder.'/'.$path;

                if (! isset($was->files[$path]) && ! Rules::isLitter($path)) {
                    $changed[] = $path;
                }
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function download(array $state, Manifest $manifest): array
    {
        $folder = $this->home.'/new';
        $file = $folder.'/package.zip';

        if (! is_dir($folder) && ! @mkdir($folder, 0700, true)) {
            throw UpdateStopped::manual('not_writable', 'storage');
        }

        if ($state['have'] === 0) {
            @unlink($file);
        }

        for ($piece = (int) $state['have']; $piece < count($manifest->chunks); $piece++) {
            $answer = $this->erp->get('/updates/'.$manifest->version.'/chunks/'.$piece);
            $bytes = base64_decode((string) ($answer['data'] ?? ''), true);

            if ($bytes === false || ! hash_equals($manifest->chunks[$piece], hash('sha256', $bytes))) {
                throw UpdateStopped::failed('not_genuine', 'piece '.$piece);
            }

            if (@file_put_contents($file, $bytes, $piece === 0 ? 0 : FILE_APPEND) !== strlen($bytes)) {
                throw UpdateStopped::manual('disk_space');
            }

            $state = $this->remember(['have' => $piece + 1]);

            if (microtime(true) > $this->until) {
                return $state;
            }
        }

        if (filesize($file) !== $manifest->size || ! hash_equals($manifest->sha256, (string) hash_file('sha256', $file))) {
            throw UpdateStopped::failed('not_genuine', 'package');
        }

        return $this->remember(['step' => 'unpack', 'have' => 0]);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function unpack(array $state, Manifest $manifest): array
    {
        $zip = new ZipArchive;
        $into = $this->home.'/new/files';

        if ($zip->open($this->home.'/new/package.zip') !== true || $zip->numFiles !== $manifest->entries) {
            throw UpdateStopped::failed('not_readable', 'package');
        }

        for ($index = (int) $state['have']; $index < $zip->numFiles; $index++) {
            $path = (string) $zip->getNameIndex($index);

            if (! Rules::shippable($path)) {
                throw UpdateStopped::failed('not_readable', $path);
            }

            if (! $zip->extractTo($into, $path)) {
                throw UpdateStopped::manual('disk_space');
            }

            if ($index % 200 === 0 && microtime(true) > $this->until) {
                $zip->close();

                return $this->remember(['have' => $index + 1]);
            }
        }

        $zip->close();

        foreach ($manifest->files as $path => $hash) {
            if (! is_file($into.'/'.$path) || ! hash_equals($hash, (string) hash_file('sha256', $into.'/'.$path))) {
                throw UpdateStopped::failed('not_genuine', $path);
            }
        }

        foreach (Rules::FOLDERS as $folder) {
            if (! is_dir($into.'/'.$folder)) {
                throw UpdateStopped::failed('not_readable', $folder);
            }
        }

        return $this->remember(['step' => 'prepare', 'have' => 0]);
    }

    /**
     * The last look before anything changes: how the pages answer now, and a
     * copy of the shop's data.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function prepare(array $state, Manifest $manifest): array
    {
        $before = $this->check->run();

        if (($before['/health'] ?? 500) >= 500) {
            throw UpdateStopped::skipped('shop_down');
        }

        $data = $this->backup->make($this->home.'/data', 'before-'.$manifest->version.'-'.time());

        return $this->remember([
            'step' => 'swap', 'before' => $before, 'data' => basename($data),
            'cached' => ['config' => is_file($this->base.'/bootstrap/cache/config.php'), 'routes' => (glob($this->base.'/bootstrap/cache/routes-*.php') ?: []) !== []],
        ]);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function swap(array $state, Manifest $manifest): array
    {
        require_once __DIR__.'/Swap.php';

        $backup = $this->home.'/backup/'.$state['from'].'-'.time().'-'.bin2hex(random_bytes(3));
        $plan = [
            'base' => $this->base, 'fresh' => $this->home.'/new/files', 'backup' => $backup,
            'folders' => Rules::FOLDERS, 'files' => [], 'removed' => [],
        ];

        foreach (array_keys($manifest->files) as $path) {
            if (Rules::folderOf($path) === null && ! $this->keepsItsOwn($path, $state)) {
                $plan['files'][] = $path;
            }
        }

        // Shipped before, not any more. Never a database change already made.
        foreach ((array) ($state['was'] ?? []) as $path) {
            if (Rules::folderOf($path) === null && ! isset($manifest->files[$path])
                && ! in_array($path, Rules::KEPT_WHEN_EDITED, true) && is_file($this->base.'/'.$path)) {
                $plan['removed'][] = $path;
            }
        }

        if (! @mkdir($backup, 0700, true)) {
            throw UpdateStopped::manual('not_writable', 'storage');
        }

        // Banij calls back in a moment, so visitors wait seconds, not a minute.
        $this->tell($state);

        $this->guardOn($backup.'/plan.json');
        $state = $this->remember(['step' => 'swapped', 'plan' => $backup.'/plan.json', 'state' => 'working']);

        // Visitors already being served get a moment to finish.
        sleep(app()->runningUnitTests() ? 0 : 2);

        $wrong = BanijStoreSwap::apply($plan);

        if ($wrong !== null) {
            $this->guardOff();
            $this->remember(['step' => 'idle', 'plan' => null]);

            throw UpdateStopped::manual('not_writable', $wrong);
        }

        $this->leaving = true;

        return $state;
    }

    /**
     * The new version, running: change the tables, look at the shop, and keep it
     * or go back.
     *
     * @param  array<string, mixed>  $state
     */
    private function confirm(array $state): void
    {
        require_once __DIR__.'/Swap.php';

        try {
            if (self::version($this->base) !== $state['version']) {
                throw UpdateStopped::failed('not_in_place');
            }

            Artisan::call('migrate', ['--force' => true]);

            $broken = SiteCheck::broken((array) ($state['before'] ?? []), $this->check->run());

            if ($broken !== []) {
                throw UpdateStopped::failed('pages', implode(', ', $broken));
            }
        } catch (Throwable $fault) {
            if (! $fault instanceof UpdateStopped) {
                report($fault);
            }

            $restored = BanijStoreSwap::restore((string) $state['plan']);
            $this->remember([
                'state' => 'rolled_back', 'step' => 'idle', 'told' => false,
                'reason' => ! $restored ? 'not_restored' : ($fault instanceof UpdateStopped ? $fault->reason : 'fault'),
                'detail' => mb_substr($fault instanceof UpdateStopped ? $fault->detail : $fault->getMessage(), 0, 300),
            ]);
            $this->guardOff();
            $this->leaving = true;

            return;
        }

        $this->guardOff();
        $this->remember(['state' => 'updated', 'step' => 'idle', 'told' => false, 'reason' => null, 'detail' => null]);

        // As the shop had them.
        foreach (['config' => 'config:cache', 'routes' => 'route:cache'] as $kind => $command) {
            if (($state['cached'][$kind] ?? false) && $this->base === base_path()) {
                try {
                    Artisan::call($command);
                } catch (Throwable $fault) {
                    report($fault);
                }
            }
        }

        $this->tell($this->state());
        $this->clear($this->home.'/new');

        // The version before is kept, to go back to; the ones before that are not.
        $backups = glob($this->home.'/backup/*') ?: [];
        usort($backups, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        foreach ($backups as $old) {
            if ($old !== dirname((string) $state['plan'])) {
                $this->clear($old);
            }
        }
    }

    /** Back to the version before this one, because Banij asked. */
    private function goBack(string $version): void
    {
        require_once __DIR__.'/Swap.php';

        $state = $this->state();
        $plan = (string) ($state['plan'] ?? '');

        if ($version === self::version($this->base)) {
            $this->remember(['state' => 'rolled_back', 'step' => 'idle', 'reason' => 'asked', 'told' => false]);
            $this->tell($this->state());

            return;
        }

        if ($plan === '' || ! is_file($plan) || ($state['from'] ?? '') !== $version || ($state['version'] ?? '') !== self::version($this->base)) {
            $this->stop('manual', 'nothing_to_go_back_to');

            return;
        }

        // Banij calls back in a moment, to hear that it is done.
        $this->tell([...$state, 'state' => 'working', 'step' => 'swap', 'told' => true]);

        $this->guardOn('');
        sleep(app()->runningUnitTests() ? 0 : 2);
        $restored = BanijStoreSwap::restore($plan);
        $this->remember(['state' => $restored ? 'rolled_back' : 'failed', 'step' => 'idle', 'reason' => $restored ? 'asked' : 'not_restored', 'detail' => null, 'told' => false, 'plan' => null]);
        $this->guardOff();
        $this->leaving = true;
    }

    /** Nothing changed, and why. Told to Banij. */
    private function stop(string $state, string $reason, string $detail = ''): void
    {
        // Past the swap the guard decides, not a fault in between.
        if (($this->state()['step'] ?? '') === 'swapped') {
            return;
        }

        $this->clear($this->home.'/new');
        $facts = [...($this->trying ?? []), 'state' => $state, 'step' => 'idle', 'reason' => $reason, 'detail' => mb_substr($detail, 0, 300), 'told' => false];

        // Banij hears of the stop even when it cannot be written down here (a
        // full disk, a folder it may not write): nothing may escape run().
        try {
            $now = $this->remember($facts);
        } catch (Throwable $unwritten) {
            report($unwritten);
            $now = [...$this->state(), ...$facts];
        }

        try {
            $this->tell($now);
        } catch (Throwable $unreachable) {
            report($unreachable);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function tell(array $state): void
    {
        $this->erp->post('/updates/report', array_filter([
            'version' => self::version($this->base),
            'php' => PHP_VERSION,
            'target' => $state['version'] ?? null,
            'attempt' => $state['attempt'] ?? null,
            'state' => $state['state'] ?? 'idle',
            'step' => $state['step'] ?? null,
            'reason' => $state['reason'] ?? null,
            'detail' => $state['detail'] ?? null,
        ], fn (mixed $value) => $value !== null && $value !== ''));

        if (($state['told'] ?? true) === false) {
            $this->remember(['told' => true]);
        }
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function say(array $facts): void
    {
        try {
            $this->tell($facts);
        } catch (ErpException $unreachable) {
            report($unreachable);
        }
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function keepsItsOwn(string $path, array $state): bool
    {
        return in_array($path, Rules::KEPT_WHEN_EDITED, true) && is_file($this->base.'/'.$path);
    }

    private function guardOn(string $plan): void
    {
        BanijStoreSwap::write($this->home.'/swap.php', (string) file_get_contents(__DIR__.'/Swap.php'));
        BanijStoreSwap::write($this->home.'/guard.php', (string) file_get_contents(__DIR__.'/guard.php'));
        BanijStoreSwap::write($this->home.'/guard.json', (string) json_encode([
            'plan' => $plan, 'page' => $this->page(), 'tries' => 0,
            'until' => time() + max(60, (int) config('updates.confirm_within_seconds')),
        ]));

        $written = BanijStoreSwap::write($this->page(), "<?php\n\$banijGuard = ".var_export($this->home, true).";\n\nif (is_file(\$banijGuard.'/guard.php')) {\n    require \$banijGuard.'/guard.php';\n}\n");

        if (! $written) {
            throw UpdateStopped::manual('not_writable', '/storage/framework');
        }

        $this->freshCode($this->page());
    }

    private function guardOff(): void
    {
        @unlink($this->page());
        $this->freshCode($this->page());
    }

    private function freshCode(string $file): void
    {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    private function page(): string
    {
        return $this->base.'/storage/framework/maintenance.php';
    }

    /** The guard works only when visitors really come in through this shop's own index.php. */
    protected function servedFromHere(): bool
    {
        return in_array(realpath($this->base.'/public/index.php'), get_included_files(), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $state = json_decode((string) @file_get_contents($this->home.'/state.json'), true);

        return is_array($state) ? $state : [];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private function remember(array $facts): array
    {
        require_once __DIR__.'/Swap.php';

        $state = [...$this->state(), ...$facts, 'at' => time()];

        if (! BanijStoreSwap::write($this->home.'/state.json', (string) json_encode($state))) {
            throw UpdateStopped::manual('not_writable', 'storage');
        }

        return $state;
    }

    /**
     * @return list<string> paths inside the folder
     */
    private function filesIn(string $folder): array
    {
        if (! is_dir($folder)) {
            return [];
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1));
        }

        return $files;
    }

    /** Only ever inside the updater's own folder. */
    private function clear(string $folder): void
    {
        if (! str_starts_with($folder, $this->home.'/') || ! is_dir($folder) || is_link($folder)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($entries as $entry) {
            $entry->isDir() && ! $entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        @rmdir($folder);
    }
}
