<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SawitTarget
{
    // Maintained by the operator outside the repository and the web root.
    public static function verify(string $domain, string $target): array
    {
        $file = dirname(base_path()).'/sawit-targets.json';
        self::assertProtected($file);
        $map = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        $actual = DB::selectOne('SELECT @@hostname AS host, DATABASE() AS db', [], false);

        return self::matchTarget($map, $domain, $target, $actual->host, $actual->db, base_path());
    }

    private static function assertProtected(string $file): void
    {
        if (! is_file($file) || ! is_readable($file) || realpath($file) !== $file) {
            throw new RuntimeException('Inventaris target tidak tersedia atau bukan jalur kanonis.');
        }
        // A writable ancestor would allow replacement of a read-only inventory.
        for ($path = $file; ; $path = dirname($path)) {
            $stat = lstat($path);
            if (! $stat || $stat['uid'] !== 0 || ($stat['mode'] & 0022) || is_writable($path)) {
                throw new RuntimeException('Inventaris target dan direktori induk harus dikelola root dan tidak dapat ditulis aplikasi.');
            }
            if (dirname($path) === $path) {
                break;
            }
        }
    }

    public static function matchTarget(array $map, string $domain, string $target, string $host, string $database, string $checkout): array
    {
        $seen = [];
        $paths = [];
        foreach (['gsa', 'kis', 'tbl'] as $site) {
            $entry = $map["cgm-sawit-$site.ds-groups.com"] ?? [];
            foreach (['server', 'database', 'public', 'checkout'] as $key) {
                if (! is_string($entry[$key] ?? null) || trim($entry[$key]) === '') {
                    throw new RuntimeException('Inventaris target belum lengkap.');
                }
            }
            $id = strtolower($entry['server'].'/'.$entry['database']);
            if (isset($seen[$id])) {
                throw new RuntimeException('Inventaris target tidak unik atau direktori tidak sah.');
            }
            $seen[$id] = true;
            foreach (['public', 'checkout'] as $key) {
                $path = $entry[$key];
                if (! preg_match('~^/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+$~D', $path) || isset($paths[$path])) {
                    throw new RuntimeException('Inventaris target memuat direktori ganda atau tidak sah.');
                }
                $paths[$path] = true;
            }
        }
        $entry = $map[$domain] ?? [];
        if (count($map) !== 3 || config('app.url') !== 'https://'.$domain
            || ($entry['server'] ?? null) !== $host || $database !== $target
            || ($entry['checkout'] ?? null) !== realpath($checkout)
            || ($entry['database'] ?? null) !== $target) {
            throw new RuntimeException('Target production berbeda dari inventaris independen.');
        }

        return $entry;
    }
}
