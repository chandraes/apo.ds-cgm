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
        if (! is_file($file) || is_link($file) || ! is_readable($file) || (fileperms($file) & 0022)) {
            throw new RuntimeException('Inventaris target tidak tersedia atau izin tidak aman.');
        }
        $map = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        $seen = [];
        foreach (['gsa', 'kis', 'tbl'] as $site) {
            $entry = $map["cgm-sawit-$site.ds-groups.com"] ?? [];
            foreach (['server', 'database', 'public'] as $key) {
                if (! is_string($entry[$key] ?? null) || trim($entry[$key]) === '') {
                    throw new RuntimeException('Inventaris target belum lengkap.');
                }
            }
            $id = strtolower($entry['server'].'/'.$entry['database']);
            if (isset($seen[$id]) || in_array($entry['public'], $seen, true) || ! str_starts_with($entry['public'], '/')) {
                throw new RuntimeException('Inventaris target tidak unik atau direktori tidak sah.');
            }
            $seen[$id] = $entry['public'];
        }
        $actual = DB::selectOne('SELECT @@hostname AS host, DATABASE() AS db', [], false);
        $entry = $map[$domain] ?? [];
        if (count($map) !== 3 || config('app.url') !== 'https://'.$domain
            || ($entry['server'] ?? null) !== $actual->host || $actual->db !== $target
            || ($entry['database'] ?? null) !== $target) {
            throw new RuntimeException('Target production berbeda dari inventaris independen.');
        }

        return $entry;
    }
}
