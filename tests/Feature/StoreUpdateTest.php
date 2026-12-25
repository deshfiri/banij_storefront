<?php

use App\Erp\Client;
use App\Erp\Signature;
use App\Updates\DatabaseBackup;
use App\Updates\Manifest;
use App\Updates\Rules;
use App\Updates\SiteCheck;
use App\Updates\Updater;
use App\Updates\UpdateStopped;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeErp;

/*
| D49: a shop moves to a new version only when the version is genuine and the
| shop can take it, and is as it was whenever anything goes wrong.
*/

/** A small installation of its own, with the new version ready at a pretend Banij. */
final class UpdateTestShop
{
    public string $base;

    public string $private;

    public FakeErp $erp;

    /** @var list<array<string, mixed>> */
    public array $told = [];

    /** @var array<string, int> */
    public array $pages = ['/health' => 200, '/' => 200, '/products' => 200];

    /** @var array<string, int>|null what they answer once the new version is in */
    public ?array $pagesAfter = null;

    public ?array $wanted = null;

    /** Whether its hosting has PHP's dom extension. */
    public bool $dom = true;

    /** @var list<string> */
    public array $pieces = [];

    public function __construct()
    {
        $this->base = sys_get_temp_dir().'/shop-'.bin2hex(random_bytes(6));
        $pair = sodium_crypto_sign_keypair();
        $this->private = sodium_crypto_sign_secretkey($pair);
        config(['updates.public_keys' => [base64_encode(sodium_crypto_sign_publickey($pair))]]);

        foreach (self::files('1.1.0', 'old') as $path => $text) {
            $this->put($path, $text);
        }

        $this->put('.env', 'APP_KEY=mine');
        $this->put('storage/framework/.gitignore', '*');
        $this->put('storage/logs/laravel.log', 'log');
        $this->put('public/uploads/photo.jpg', 'photo');
        $this->put('bootstrap/cache/config.php', '<?php return [];');
        $this->put('database/database.sqlite', 'data');
        $this->put('public/.htaccess', 'edited by hosting');

        $was = $this->pack(self::files('1.1.0', 'old'))[0];
        [$manifest, $zip] = $this->pack(self::files('1.2.0', 'new') + ['app/Added.php' => '<?php // added', 'public/assets/new.css' => 'new']);
        $this->pieces = str_split($zip, 400);
        $this->wanted = ['action' => 'install', 'version' => '1.2.0', 'attempt' => '7', ...$this->signed($manifest), 'baseline' => $this->signed($was)];

        $this->erp = FakeErp::install()
            ->on('GET /updates', fn () => [200, ['data' => $this->wanted]])
            ->on('POST /updates/report', function (?array $body): array {
                $this->told[] = $body;

                return [200, ['data' => null]];
            });

        foreach ($this->pieces as $at => $bytes) {
            $this->erp->on('GET /updates/1.2.0/chunks/'.$at, fn () => [200, ['data' => base64_encode($this->pieces[$at])]]);
        }
    }

    /** @return array<string, string> */
    public static function files(string $version, string $mark): array
    {
        return [
            'VERSION' => $version."\n", 'artisan' => $mark, 'composer.json' => '{}', '.htaccess' => $mark,
            'app/Shop.php' => "<?php // {$mark}", 'config/app.php' => "<?php // {$mark}", 'lang/en.json' => '{}',
            'resources/views/home.blade.php' => $mark, 'routes/web.php' => "<?php // {$mark}", 'vendor/autoload.php' => "<?php // {$mark}",
            'bootstrap/app.php' => "<?php // {$mark}", 'database/migrations/1.php' => '<?php', 'public/index.php' => "<?php // {$mark}",
            'public/assets/app.css' => $mark, 'public/.htaccess' => $mark,
        ] + ($mark === 'old' ? ['public/assets/gone.css' => 'gone', 'app/Gone.php' => '<?php'] : []);
    }

    /** @return array{0: array<string, mixed>, 1: string} */
    public function pack(array $files): array
    {
        $file = tempnam(sys_get_temp_dir(), 'pkg');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);

        foreach ($files as $path => $text) {
            $zip->addFromString($path, $text);
        }

        $zip->close();
        $bytes = (string) file_get_contents($file);
        unlink($file);

        return [[
            'format' => 1, 'version' => trim($files['VERSION']), 'min_php' => '8.3.0', 'entries' => count($files),
            'package' => ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'chunks' => array_map(fn (string $piece) => hash('sha256', $piece), str_split($bytes, 400))],
            'files' => array_map(fn (string $text) => hash('sha256', $text), array_filter($files, fn (string $path) => ! Rules::isVendor($path), ARRAY_FILTER_USE_KEY)),
        ], $bytes];
    }

    /** @return array{manifest: string, signature: string} */
    public function signed(array $manifest): array
    {
        $raw = json_encode($manifest);

        return ['manifest' => base64_encode($raw), 'signature' => base64_encode(sodium_crypto_sign_detached($raw, $this->private))];
    }

    public function put(string $path, string $text): void
    {
        File::ensureDirectoryExists(dirname($this->base.'/'.$path));
        file_put_contents($this->base.'/'.$path, $text);
    }

    public function text(string $path): ?string
    {
        return is_file($this->base.'/'.$path) ? file_get_contents($this->base.'/'.$path) : null;
    }

    public function state(): array
    {
        return (array) json_decode((string) $this->text('storage/app/updates/state.json'), true);
    }

    /** One call from Banij; true when the process ended itself. */
    public function run(bool $servedElsewhere = false): bool
    {
        $shop = $this;
        $check = new class($shop) extends SiteCheck
        {
            public function __construct(private UpdateTestShop $shop) {}

            public function run(): array
            {
                return $this->shop->pagesAfter !== null && trim((string) $this->shop->text('VERSION')) === '1.2.0' ? $this->shop->pagesAfter : $this->shop->pages;
            }
        };
        $updater = new class(app(Client::class), $check, updateTestBackup($this->base)) extends Updater
        {
            public bool $elsewhere = false;

            public bool $dom = true;

            protected function hasDom(): bool
            {
                return $this->dom && parent::hasDom();
            }

            protected function servedFromHere(): bool
            {
                return ! $this->elsewhere;
            }
        };
        $updater->elsewhere = $servedElsewhere;
        $updater->dom = $this->dom;
        $left = false;
        $updater->at($this->base, function () use (&$left): void {
            $left = true;
        })->run();

        return $left;
    }

    /**
     * As public/index.php does before anything else. What the visitor was shown, or null when let through.
     * $answered is the status the shop's own code then gives the request it was let through with.
     */
    public function visit(string $path = '/', string $method = 'GET', ?int $answered = null): ?string
    {
        $page = $this->base.'/storage/framework/maintenance.php';

        if (! is_file($page)) {
            return null;
        }

        $answer = $answered === null ? '' : 'http_response_code('.$answered.');';
        $code = '$_SERVER["REQUEST_URI"]='.var_export($path, true).';$_SERVER["REQUEST_METHOD"]='.var_export($method, true).';require '.var_export($page, true).';'.$answer.'echo "THROUGH";';
        $out = (string) shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code));

        return $out === 'THROUGH' ? null : $out;
    }
}

function updateTestBackup(string $base): DatabaseBackup
{
    $backup = Mockery::mock(DatabaseBackup::class);
    $backup->shouldReceive('make')->andReturnUsing(function (string $folder, string $name): string {
        File::ensureDirectoryExists($folder);
        file_put_contents($folder.'/'.$name, 'copy');

        return $folder.'/'.$name;
    });

    return $backup;
}

beforeEach(function () {
    config(['erp.base_url' => 'https://banij.test', 'erp.store_id' => 'wsk_TEST', 'erp.store_token' => 'token-for-tests']);
    $this->shop = new UpdateTestShop;
});

afterEach(function () {
    File::deleteDirectory($this->shop->base);
});

it('installs a genuine version, keeps what is the shop\'s own, and tells Banij', function () {
    // The process that swapped the code must not go on using it.
    expect($this->shop->run())->toBeTrue();

    // Swapped, and nobody has vouched for it yet: visitors wait, Banij gets through.
    expect($this->shop->text('VERSION'))->toBe("1.2.0\n")
        ->and($this->shop->state()['step'])->toBe('swapped')
        ->and($this->shop->visit('/'))->toContain('Back in a moment')->toContain('দোকানটি আপডেট হচ্ছে')
        ->and($this->shop->visit('/banij/update'))->toContain('Back in a moment')
        ->and($this->shop->visit('/banij/update', 'POST'))->toBeNull()
        // Banij's webhooks are told to try again shortly, in words Banij reads.
        ->and($this->shop->visit('/webhooks/banij-api', 'POST'))->toBe('{"error":"updating"}');

    $this->shop->run();

    expect($this->shop->visit('/'))->toBeNull()
        ->and($this->shop->state())->toMatchArray(['state' => 'updated', 'step' => 'idle', 'version' => '1.2.0', 'from' => '1.1.0', 'told' => true])
        ->and(collect($this->shop->told)->last())->toMatchArray(['version' => '1.2.0', 'target' => '1.2.0', 'attempt' => '7', 'state' => 'updated']);

    foreach (['app/Shop.php' => '<?php // new', 'vendor/autoload.php' => '<?php // new', 'public/index.php' => '<?php // new', 'app/Added.php' => '<?php // added',
        'public/assets/new.css' => 'new', 'artisan' => 'new', 'app/Gone.php' => null, 'public/assets/gone.css' => null, 'bootstrap/cache/config.php' => null,
        '.env' => 'APP_KEY=mine', 'public/uploads/photo.jpg' => 'photo', 'database/database.sqlite' => 'data', 'public/.htaccess' => 'edited by hosting', 'storage/logs/laravel.log' => 'log'] as $path => $text) {
        expect($this->shop->text($path))->toBe($text, $path);
    }

    // Banij asks again: there is nothing left to do.
    $this->shop->run();
    expect($this->shop->state()['state'])->toBe('updated');
});

it('says what its hosting lacks each time it asks, so Banij knows before sending a version', function () {
    chmod($this->shop->base.'/public', 0555);

    try {
        $this->shop->run();
    } finally {
        chmod($this->shop->base.'/public', 0755);
    }

    parse_str($this->shop->erp->calls('GET', '/updates')[0]['query'], $asked);
    expect($asked)->toMatchArray(['needs' => 'not_writable:/public', 'php' => PHP_VERSION]);
});

it('takes no version without PHP\'s dom extension, which product descriptions need, and says so', function () {
    $this->shop->dom = false;
    $this->shop->run();

    parse_str($this->shop->erp->calls('GET', '/updates')[0]['query'], $asked);

    expect($asked['needs'])->toBe('dom')
        ->and(collect($this->shop->told)->last())->toMatchArray(['version' => '1.1.0', 'target' => '1.2.0', 'attempt' => '7', 'state' => 'manual', 'reason' => 'php_extension', 'detail' => 'dom'])
        // Stopped before anything was fetched or moved.
        ->and($this->shop->erp->calls('GET', '/updates/1.2.0/chunks/0'))->toBe([])
        ->and($this->shop->text('VERSION'))->toBe("1.1.0\n")
        ->and($this->shop->visit('/'))->toBeNull();

    // Switched on at the hosting: the next try goes through.
    $this->shop->dom = true;
    $this->shop->wanted['attempt'] = '8';
    $this->shop->run();
    $this->shop->run();

    expect($this->shop->state())->toMatchArray(['state' => 'updated', 'version' => '1.2.0']);
});

it('tells Banij when it runs the version already, rather than leaving it to ask', function () {
    $this->shop->put('VERSION', "1.2.0\n");
    $this->shop->run();

    parse_str($this->shop->erp->calls('GET', '/updates')[0]['query'], $asked);
    expect($asked['needs'])->toBe('none');

    expect(collect($this->shop->told)->last())->toMatchArray(['version' => '1.2.0', 'target' => '1.2.0', 'attempt' => '7', 'state' => 'updated'])
        ->and($this->shop->erp->calls('GET', '/updates/1.2.0/chunks/0'))->toBe([])
        ->and($this->shop->text('app/Shop.php'))->toBe('<?php // old');
});

it('keeps working after Banij has hung up', function () {
    $updater = Mockery::mock(Updater::class);
    $updater->shouldReceive('run')->atLeast()->once();
    $this->app->instance(Updater::class, $updater);
    ignore_user_abort(false);

    updateTestCall($this, [])->assertStatus(202);

    expect((bool) ignore_user_abort())->toBeTrue()
        // LiteSpeed (cPanel) is told the same for this address.
        ->and(file_get_contents(public_path('.htaccess')))->toContain('RewriteRule ^banij/update$ - [E=noabort:1');
});

it('does it a little at a time when it has little time', function () {
    config(['updates.seconds_per_run' => 0]);
    $calls = 0;

    // Three seconds is the least it works; a slow Banij uses them up.
    foreach ($this->shop->pieces as $at => $bytes) {
        $this->shop->erp->on('GET /updates/1.2.0/chunks/'.$at, function () use ($at) {
            usleep($at === 0 ? 3_200_000 : 0);

            return [200, ['data' => base64_encode($this->shop->pieces[$at])]];
        });
    }

    $this->shop->run();
    expect($this->shop->state())->toMatchArray(['step' => 'download', 'have' => 1])->and($this->shop->text('VERSION'))->toBe("1.1.0\n");

    while (($this->shop->state()['state'] ?? '') !== 'updated' && $calls++ < 5) {
        $this->shop->run();
    }

    expect($this->shop->text('VERSION'))->toBe("1.2.0\n");
});

it('refuses a version that is not genuine, and stays as it was', function (Closure $spoil, string $reason) {
    $spoil($this->shop);
    $this->shop->run();

    expect($this->shop->text('VERSION'))->toBe("1.1.0\n")
        ->and($this->shop->text('app/Shop.php'))->toBe('<?php // old')
        ->and($this->shop->visit('/'))->toBeNull()
        ->and(collect($this->shop->told)->last())->toMatchArray(['state' => 'failed', 'reason' => $reason, 'version' => '1.1.0', 'target' => '1.2.0', 'attempt' => '7']);
})->with([
    'somebody else\'s key' => [function (UpdateTestShop $shop) {
        $raw = base64_decode($shop->wanted['manifest']);
        $shop->wanted['signature'] = base64_encode(sodium_crypto_sign_detached($raw, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
    }, 'not_genuine'],
    'a changed list' => [function (UpdateTestShop $shop) {
        $shop->wanted['manifest'] = base64_encode(str_replace('1.2.0', '1.3.0', base64_decode($shop->wanted['manifest'])));
    }, 'not_genuine'],
    'a changed piece' => [function (UpdateTestShop $shop) {
        $shop->pieces[1] = str_repeat('x', strlen($shop->pieces[1]));
    }, 'not_genuine'],
    'a signed package that reaches outside the shop' => [function (UpdateTestShop $shop) {
        [$manifest, $zip] = $shop->pack(UpdateTestShop::files('1.2.0', 'new') + ['public/../../evil.php' => 'evil']);
        unset($manifest['files']['public/../../evil.php']);
        $shop->pieces = str_split($zip, 400);
        $shop->wanted = [...$shop->wanted, ...$shop->signed($manifest)];

        foreach ($shop->pieces as $at => $bytes) {
            $shop->erp->on('GET /updates/1.2.0/chunks/'.$at, fn () => [200, ['data' => base64_encode($bytes)]]);
        }
    }, 'not_readable'],
]);

it('says which try it stopped on even before the version is verified, whatever an earlier try left', function () {
    // What an earlier try wrote down names another version and another try.
    $this->shop->put('storage/app/updates/state.json', (string) json_encode(['state' => 'manual', 'step' => 'idle', 'version' => '1.0.9', 'attempt' => '3', 'told' => true]));
    $raw = base64_decode($this->shop->wanted['manifest']);
    $this->shop->wanted['signature'] = base64_encode(sodium_crypto_sign_detached($raw, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));

    $this->shop->run();

    expect(collect($this->shop->told)->last())->toMatchArray(['state' => 'failed', 'reason' => 'not_genuine', 'target' => '1.2.0', 'attempt' => '7']);
});

it('leaves a shop alone that cannot take it by itself, and says why', function (Closure $change, string $state, string $reason) {
    $elsewhere = $change($this->shop) === 'elsewhere';
    $this->shop->run($elsewhere);

    expect($this->shop->text('VERSION'))->toBe("1.1.0\n")
        ->and(collect($this->shop->told)->last())->toMatchArray(['state' => $state, 'reason' => $reason])
        // Nothing was fetched for nothing.
        ->and($this->shop->erp->calls('GET', '/chunks/0'))->toBe([]);

    File::chmod($this->shop->base.'/app', 0755);
})->with([
    'a changed file' => [fn (UpdateTestShop $shop) => $shop->put('resources/views/home.blade.php', 'mine'), 'skipped', 'changed_files'],
    'an added file' => [fn (UpdateTestShop $shop) => $shop->put('app/Mine.php', '<?php'), 'skipped', 'changed_files'],
    'a folder it may not write to' => [fn (UpdateTestShop $shop) => File::chmod($shop->base.'/app', 0555), 'manual', 'not_writable'],
    'a version Banij does not know' => [function (UpdateTestShop $shop): void {
        $shop->wanted['baseline'] = null;
    }, 'manual', 'unknown_version'],
    'closed for maintenance' => [fn (UpdateTestShop $shop) => $shop->put('storage/framework/down', '{}'), 'skipped', 'maintenance'],
    'an unusual folder setup' => [fn () => 'elsewhere', 'manual', 'folder_setup'],
]);

it('does not mind what hosting leaves behind', function () {
    $this->shop->put('app/error_log', 'noise');
    $this->shop->put('resources/.DS_Store', 'noise');
    $this->shop->run();
    $this->shop->run();

    expect($this->shop->text('VERSION'))->toBe("1.2.0\n");
});

it('goes back by itself when pages that worked stop working', function () {
    $this->shop->pages = ['/health' => 200, '/' => 200, '/products' => 503];
    $this->shop->pagesAfter = ['/health' => 200, '/' => 500, '/products' => 503];
    $this->shop->run();
    expect($this->shop->text('VERSION'))->toBe("1.2.0\n");
    $this->shop->run();

    expect($this->shop->text('VERSION'))->toBe("1.1.0\n")
        ->and($this->shop->text('app/Shop.php'))->toBe('<?php // old')
        ->and($this->shop->text('app/Gone.php'))->not->toBeNull()
        ->and($this->shop->text('public/assets/gone.css'))->toBe('gone')
        ->and($this->shop->text('public/assets/new.css'))->toBeNull()
        ->and($this->shop->visit('/'))->toBeNull()
        // A page that was already down is not the update's fault.
        ->and($this->shop->state())->toMatchArray(['state' => 'rolled_back', 'reason' => 'pages', 'detail' => '/']);

    // Told on the next call, and not tried again by itself though Banij still wants it.
    $this->shop->run();
    $this->shop->run();
    expect($this->shop->text('VERSION'))->toBe("1.1.0\n");
    expect(collect($this->shop->told)->last())->toMatchArray(['state' => 'rolled_back', 'version' => '1.1.0', 'reason' => 'pages']);
});

it('goes back even when the new version cannot start at all', function (string $how) {
    $this->shop->run();
    $notes = json_decode($this->shop->text('storage/app/updates/guard.json'), true);

    if ($how === 'time') {
        $notes['until'] = time() - 1;
        $this->shop->put('storage/app/updates/guard.json', json_encode($notes));
        expect($this->shop->visit('/'))->toBeNull();
    } elseif ($how === 'tries') {
        // Banij's calls reach the new version, which fails on every one of them.
        foreach (range(1, 4) as $try) {
            $this->shop->visit('/banij/update', 'POST', answered: 500);
        }

        expect($this->shop->visit('/'))->toBeNull();
    } else {
        $code = '$_SERVER["REQUEST_URI"]="/banij/update";$_SERVER["REQUEST_METHOD"]="POST";require '.var_export($notes['page'], true).';this_is_not_there();';
        shell_exec(escapeshellarg(PHP_BINARY).' -d display_errors=0 -r '.escapeshellarg($code).' 2>/dev/null');
    }

    expect($this->shop->text('VERSION'))->toBe("1.1.0\n")
        ->and($this->shop->text('app/Shop.php'))->toBe('<?php // old')
        ->and($this->shop->visit('/'))->toBeNull()
        ->and($this->shop->state()['state'])->toBe('rolled_back');

    // Banij, not knowing yet, still wants it. It is told, and nothing is tried again.
    $fetched = count($this->shop->erp->calls('GET', '/chunks/0'));
    $this->shop->run();
    $this->shop->run();

    expect(collect($this->shop->told)->last())->toMatchArray(['state' => 'rolled_back', 'version' => '1.1.0', 'attempt' => '7'])
        ->and(count($this->shop->erp->calls('GET', '/chunks/0')))->toBe($fetched)
        ->and($this->shop->text('VERSION'))->toBe("1.1.0\n");

    // Another try is a person's decision, and is made.
    $this->shop->wanted['attempt'] = '8';
    $this->shop->run();
    expect($this->shop->text('VERSION'))->toBe("1.2.0\n");
})->with(['time', 'tries', 'crash']);

it('is not sent back by posts Banij did not sign', function () {
    $this->shop->run();

    // Anybody may post to the address while the new version waits for Banij; it
    // refuses what is not signed, and that is no fault of the new version.
    foreach (range(1, 10) as $try) {
        expect($this->shop->visit('/banij/update', 'POST', answered: 401))->toBeNull();
    }

    expect(json_decode($this->shop->text('storage/app/updates/guard.json'), true)['tries'])->toBe(0)
        ->and($this->shop->visit('/'))->toContain('Back in a moment')
        ->and($this->shop->text('VERSION'))->toBe("1.2.0\n");

    $this->shop->run();

    expect($this->shop->state())->toMatchArray(['state' => 'updated', 'version' => '1.2.0'])
        ->and($this->shop->visit('/'))->toBeNull();
});

it('puts everything back when a part of it cannot be moved', function () {
    // The package is whole, but one file cannot go where it belongs.
    $this->shop->put('public/assets/new.css/in-the-way', 'x');
    File::chmod($this->shop->base.'/public/assets', 0555);
    $this->shop->run();
    File::chmod($this->shop->base.'/public/assets', 0755);

    expect($this->shop->text('VERSION'))->toBe("1.1.0\n")
        ->and($this->shop->text('app/Shop.php'))->toBe('<?php // old')
        ->and($this->shop->text('public/assets/app.css'))->toBe('old')
        ->and($this->shop->visit('/'))->toBeNull()
        ->and($this->shop->state())->toMatchArray(['state' => 'manual', 'reason' => 'not_writable']);
});

it('goes back to the version before when Banij asks', function () {
    $this->shop->run();
    $this->shop->run();
    $this->shop->wanted = ['action' => 'rollback', 'version' => '1.1.0'];
    $this->shop->run();

    expect($this->shop->text('VERSION'))->toBe("1.1.0\n")->and($this->shop->text('app/Shop.php'))->toBe('<?php // old');
    $this->shop->run();
    expect(collect($this->shop->told)->last())->toMatchArray(['state' => 'rolled_back', 'reason' => 'asked', 'version' => '1.1.0']);

    // There is nothing further back.
    $this->shop->wanted = ['action' => 'rollback', 'version' => '1.0.0'];
    $this->shop->run();
    expect(collect($this->shop->told)->last())->toMatchArray(['state' => 'manual', 'reason' => 'nothing_to_go_back_to']);
});

it('carries on where it was after Banij could not be reached', function () {
    $this->shop->erp->on('GET /updates/1.2.0/chunks/1', fn () => [503, ['error' => ['code' => 'down', 'message' => 'x']]]);
    $this->shop->run();
    expect($this->shop->state())->toMatchArray(['state' => 'working', 'step' => 'download', 'have' => 1]);

    $this->shop->erp->on('GET /updates/1.2.0/chunks/1', fn () => [200, ['data' => base64_encode($this->shop->pieces[1])]]);
    $this->shop->run();
    $this->shop->run();
    expect($this->shop->text('VERSION'))->toBe("1.2.0\n");
});

it('does nothing until it has a key', function () {
    config(['updates.public_keys' => []]);
    $this->shop->run();

    expect($this->shop->erp->calls('GET', '/updates'))->toBe([]);
});

it('knows a version from what only looks like one', function (string $version, bool $real) {
    expect(Manifest::isVersion($version))->toBe($real);
})->with([['1.2.0', true], ['0.0.1', true], ['1.2', false], ['1.2.0-beta', false], ['01.2.0', false], ['../1.0.0', false], ["1.2.0\n", false]]);

it('never ships what belongs to the shop', function (string $path, bool $may) {
    expect(Rules::shippable($path))->toBe($may);
})->with([
    ['app/Http/X.php', true], ['VERSION', true], ['public/index.php', true], ['vendor/a/b.php', true],
    ['.env', false], ['storage/app/x', false], ['database/database.sqlite', false], ['public/uploads/a.jpg', false], ['public/storage/x', false],
    ['bootstrap/cache/config.php', false], ['../x', false], ['app/../../x', false], ['/etc/passwd', false], ['app\\x', false], ['tests/a.php', false], ['app', false],
]);

/** A call as Banij makes it. */
function updateTestCall(TestCase $test, array $change = []): TestResponse
{
    $timestamp = $change['timestamp'] ?? (string) time();
    $nonce = $change['nonce'] ?? Signature::nonce();
    $signature = Signature::sign($change['token'] ?? 'token-for-tests', Signature::canonical('POST', '/banij/update', '', $timestamp, $nonce, '{}'));

    return $test->call('POST', '/banij/update', server: [
        'HTTP_AUTHORIZATION' => Signature::authorization($change['id'] ?? 'wsk_TEST', $signature),
        'HTTP_X_BANIJ_TIMESTAMP' => $timestamp, 'HTTP_X_BANIJ_NONCE' => $nonce, 'CONTENT_TYPE' => 'application/json',
        ...(isset($change['wait']) ? ['HTTP_X_BANIJ_WAIT' => (string) $change['wait']] : []),
    ], content: $change['body'] ?? '{}');
}

it('looks for an update only when Banij really asks, and once per asking', function () {
    $updater = Mockery::mock(Updater::class);
    $updater->shouldReceive('run')->atLeast()->once();
    $this->app->instance(Updater::class, $updater);

    $nonce = Signature::nonce();
    updateTestCall($this, ['nonce' => $nonce])->assertStatus(202)->assertJson(['version' => Updater::version()]);
    updateTestCall($this, ['nonce' => $nonce])->assertUnauthorized();

    foreach ([['token' => 'another'], ['id' => 'wsk_OTHER'], ['timestamp' => (string) (time() - 400)], ['body' => '{"x":1}']] as $wrong) {
        updateTestCall($this, $wrong)->assertUnauthorized();
    }

    expect($this->get('/banij/update')->isSuccessful())->toBeFalse();
});

it('does the work while Banij waits on the line, and says whether there is more', function () {
    $updater = Mockery::mock(Updater::class);
    $updater->shouldReceive('whenLeaving')->once()->andReturnSelf();
    $updater->shouldReceive('run')->once();
    $updater->shouldReceive('isUnderWay')->andReturn(true);
    $this->app->instance(Updater::class, $updater);

    updateTestCall($this, ['wait' => 40])->assertOk()->assertExactJson(['version' => Updater::version(), 'more' => true]);
});

it('works after the answer for a Banij that does not wait, or not long enough', function (?int $wait) {
    $updater = Mockery::mock(Updater::class);
    $updater->shouldReceive('run')->once();
    $updater->shouldNotReceive('whenLeaving');
    $this->app->instance(Updater::class, $updater);

    updateTestCall($this, $wait === null ? [] : ['wait' => $wait])->assertStatus(202);
})->with([null, 5]);

it('knows when a try is under way', function () {
    $updater = new Updater(app(Client::class), Mockery::mock(SiteCheck::class), updateTestBackup($this->shop->base));
    $updater->at($this->shop->base, fn () => null);

    expect($updater->isUnderWay())->toBeFalse();
    $this->shop->put('storage/app/updates/state.json', json_encode(['state' => 'working', 'step' => 'download']));
    expect($updater->isUnderWay())->toBeTrue();
    $this->shop->put('storage/app/updates/state.json', json_encode(['state' => 'updated', 'step' => 'idle']));
    expect($updater->isUnderWay())->toBeFalse();
});

it('tells Banij its version with every call', function () {
    $erp = $this->shop->erp->on('GET /site', fn () => [200, FakeErp::siteBody()]);
    $this->get('/cart');

    expect($erp->calls('GET', '/site')[0]['headers']['x-banij-storefront-version'])->toBe(Updater::version())
        ->and(Manifest::isVersion(Updater::version()))->toBeTrue();
});

it('stops a manifest that names a file of the shop', function () {
    $signed = $this->shop->signed(['format' => 1, 'version' => '1.2.0', 'entries' => 1, 'package' => ['size' => 1, 'sha256' => 'x', 'chunks' => []], 'files' => ['.env' => 'x']]);

    expect(fn () => Manifest::verified(base64_decode($signed['manifest']), $signed['signature']))->toThrow(UpdateStopped::class);
});
