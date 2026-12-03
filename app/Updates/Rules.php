<?php

namespace App\Updates;

/**
 * Which files an update is made of, and which are never its business.
 */
final class Rules
{
    /** Replaced whole, by renaming the folder: in and out in an instant. */
    public const FOLDERS = ['app', 'config', 'lang', 'resources', 'routes', 'vendor'];

    /** Folders whose files are replaced one by one, because the shop keeps its own files beside them. */
    public const MIXED = ['bootstrap', 'database', 'public'];

    /** Files at the top of the installation. */
    public const TOP = ['.env.example', '.htaccess', 'VERSION', 'artisan', 'composer.json', 'composer.lock'];

    /** Hosting companies and owners edit these: an edited one is kept as it is. */
    public const KEPT_WHEN_EDITED = ['.htaccess', 'public/.htaccess', 'public/favicon.ico', 'public/robots.txt', '.env.example'];

    /** Left behind by hosting panels and computers; not somebody's change. */
    private const LITTER = ['error_log', '.DS_Store', 'Thumbs.db', '.ftpquota', '.user.ini', 'php.ini', '.gitkeep'];

    /** Whether an update may hold a file at this path. */
    public static function shippable(string $path): bool
    {
        if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/')
            || preg_match('#(^|/)\.{1,2}(/|$)#', $path) === 1 || str_contains($path, '//')) {
            return false;
        }

        if (in_array($path, self::TOP, true)) {
            return true;
        }

        $folder = strstr($path, '/', true);

        if ($folder === false || str_starts_with($path, 'bootstrap/cache/') || str_starts_with($path, 'public/storage')
            || str_starts_with($path, 'public/uploads') || preg_match('/\.sqlite[^\/]*$/', $path) === 1) {
            return false;
        }

        return in_array($folder, [...self::FOLDERS, ...self::MIXED], true);
    }

    public static function isLitter(string $path): bool
    {
        return in_array(basename($path), self::LITTER, true);
    }

    public static function isVendor(string $path): bool
    {
        return str_starts_with($path, 'vendor/');
    }

    /** The folder replaced whole that holds this path, if one does. */
    public static function folderOf(string $path): ?string
    {
        $folder = strstr($path, '/', true);

        return $folder !== false && in_array($folder, self::FOLDERS, true) ? $folder : null;
    }
}
