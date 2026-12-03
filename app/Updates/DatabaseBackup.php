<?php

namespace App\Updates;

use Illuminate\Support\Facades\DB;
use PDO;

/**
 * A copy of the shop's own data, made before its tables are changed. What can be
 * fetched or made again (caches, sessions) is left out.
 */
class DatabaseBackup
{
    private const NOT_KEPT = ['cache', 'cache_locks', 'api_cache', 'sessions', 'webhook_deliveries'];

    public const KEEP = 2;

    /**
     * @return string the file
     *
     * @throws UpdateStopped
     */
    public function make(string $folder, string $name): string
    {
        $connection = DB::connection();

        if (! is_dir($folder) && ! @mkdir($folder, 0700, true)) {
            throw UpdateStopped::manual('not_writable', 'storage');
        }

        $file = match ($connection->getDriverName()) {
            'sqlite' => $this->sqlite($folder.'/'.$name.'.sqlite'),
            'mysql', 'mariadb' => $this->mysql($folder.'/'.$name.'.sql.gz'),
            default => throw UpdateStopped::manual('database', $connection->getDriverName()),
        };

        @chmod($file, 0600);

        if (! is_file($file) || filesize($file) < 20) {
            throw UpdateStopped::failed('backup');
        }

        $kept = glob($folder.'/*') ?: [];
        usort($kept, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        foreach (array_slice($kept, self::KEEP) as $old) {
            @unlink($old);
        }

        return $file;
    }

    private function sqlite(string $file): string
    {
        @unlink($file);
        DB::statement('VACUUM INTO '.DB::connection()->getPdo()->quote($file));

        return $file;
    }

    private function mysql(string $file): string
    {
        $pdo = DB::connection()->getPdo();
        $out = gzopen($file, 'wb6');

        if ($out === false) {
            throw UpdateStopped::manual('not_writable', 'storage');
        }

        gzwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");

        $buffered = defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? constant('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') : constant('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY');
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tables as $table) {
            $quoted = '`'.str_replace('`', '``', $table).'`';
            $create = $pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM);
            gzwrite($out, "\nDROP TABLE IF EXISTS {$quoted};\n{$create[1]};\n");

            if (in_array($table, self::NOT_KEPT, true)) {
                continue;
            }

            // Row by row from the server, never the whole table in memory.
            $pdo->setAttribute($buffered, false);
            $rows = $pdo->query('SELECT * FROM '.$quoted);

            while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                $values = array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), $row);
                gzwrite($out, "INSERT INTO {$quoted} VALUES (".implode(',', $values).");\n");
            }

            $rows->closeCursor();
            $pdo->setAttribute($buffered, true);
        }

        gzwrite($out, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($out);

        return $file;
    }
}
