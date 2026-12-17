<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReconcileSawit extends Command
{
    protected $signature = 'sawit:reconcile {--reference= : Skema instalasi baru pada server lokal yang sama} {--apply= : Nama database tujuan untuk menerapkan hasil}';

    protected $description = 'Verifikasi skema dan catat padanan migrasi lama CGM Sawit (simulasi secara default)';

    private const PAIRS = [
        '2024_09_12_211656' => '2024_09_12_214711',
        '2024_09_12_211706' => '2024_09_12_214723',
        '2024_09_20_094348' => '2024_09_20_185224',
        '2024_09_20_094358' => '2024_09_20_185245',
        '2024_12_30_171242' => '2025_01_21_231805',
        '2025_01_19_092727' => '2025_01_21_231813',
        '2025_01_19_092916' => '2025_01_21_231822',
        '2025_01_19_092956' => '2025_01_21_231832',
        '2025_01_19_093018' => '2025_01_21_231840',
    ];

    private const ADDITIONS = [
        '2025_01_19_102630_add_column_to_transaksis_table',
        '2025_01_19_163558_add_column_to_invoice_tagihans_table',
        '2025_01_20_133255_add_column_to_customers_table',
        '2025_01_20_234820_add_penyesuaian_column_to_invoice_tagihans_table',
        '2025_01_21_094800_add_invoice_ppn_id_column_to_ppn_keluarans_table',
        '2025_01_21_123715_add_penyesuaian_column_to_rekap_ppns_table',
    ];

    public function handle(): int
    {
        $target = DB::getDatabaseName();
        $ref = $this->option('reference');
        $apply = $this->option('apply');
        if (! app()->environment(['local', 'testing']) || ! preg_match('/^[a-zA-Z0-9_]+$/D', (string) $ref)
            || strcasecmp($ref, $target) === 0 || ($apply !== null && $apply !== $target)) {
            $this->error('Gunakan lingkungan lokal, referensi terpisah dan nama tujuan yang tepat.');

            return self::FAILURE;
        }

        return DB::transaction(function () use ($target, $ref, $apply) {
            $history = DB::table('migrations')->lockForUpdate()->get();
            $ran = $history->pluck('batch', 'migration');
            $expected = DB::table("$ref.migrations")->pluck('migration')->all();
            $files = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')));
            $settings = '2026_09_08_122734_create_settings_table';
            if (count($expected) !== 44 || array_diff($files, $expected) || array_diff($expected, $files)
                || $ran->count() !== $history->count()) {
                throw new RuntimeException('Riwayat ganda atau acuan migrasi tidak cocok dengan rilis.');
            }

            $sources = [];
            foreach (self::PAIRS as $old => $new) {
                $file = collect($expected)->first(fn ($name) => str_starts_with($name, $new.'_create_'));
                if (! $file) {
                    throw new RuntimeException("Padanan $new tidak ditemukan.");
                }
                $sources[$file] = str_replace($new, $old, $file);
            }

            $names = $ran->keys()->all();
            $legacy = array_merge(array_values($sources), self::ADDITIONS);
            $isLegacy = (bool) array_intersect($legacy, $names);
            $historyMigration = '2026_12_18_000001_create_identity_history';
            $newTables = ['settings' => $settings, 'identity_changes' => $historyMigration, 'document_identities' => $historyMigration];
            $missing = array_diff($expected, $names, $newTables);
            if (array_diff($names, $expected, $legacy) || ($isLegacy && array_diff($legacy, $names))
                || ($missing && (! $isLegacy || array_diff($missing, array_keys($sources)) || count($missing) !== 9))) {
                throw new RuntimeException('Riwayat belum lengkap atau tidak dikenal.');
            }

            if ($isLegacy && ! $missing) {
                foreach (array_keys($sources) as $alias) {
                    if ((int) $ran[$alias] !== 0) {
                        throw new RuntimeException("Batch padanan $alias tidak dikenali.");
                    }
                }
            }

            $tables = DB::table('information_schema.tables')->where('table_schema', $ref)->pluck('TABLE_NAME')->all();
            if (count($tables) !== 33 || ! in_array('settings', $tables, true)) {
                throw new RuntimeException('Referensi harus berisi 33 tabel.');
            }
            $actual = DB::table('information_schema.tables')->where('table_schema', $target)->pluck('TABLE_NAME')->all();
            if (array_diff($actual, $tables) || array_diff($tables, $actual, array_keys($newTables))) {
                throw new RuntimeException('Daftar tabel berbeda dari acuan.');
            }
            foreach ($tables as $table) {
                if (isset($newTables[$table]) && ! $ran->has($newTables[$table])) {
                    if (in_array($table, $actual, true)) {
                        throw new RuntimeException("$table sudah ada tanpa catatan migrasi.");
                    }

                    continue;
                }
                if ($this->definition($target, $table) !== $this->definition($ref, $table)) {
                    throw new RuntimeException("Definisi tabel $table berbeda.");
                }
            }

            foreach ($sources as $new => $old) {
                if ($isLegacy) {
                    $this->line("$old [batch {$ran[$old]}] -> $new");
                }
            }
            if ($apply !== null && $missing) {
                // Batch 0 menandai padanan historis, terpisah dari batch deploy dan rollback terakhir.
                DB::table('migrations')->insert(array_map(fn ($name) => ['migration' => $name, 'batch' => 0], array_values($missing)));
            }
            $this->info(($apply === null ? 'Simulasi' : 'Diterapkan').' '.$target.' — padanan baru '.count($missing));

            return self::SUCCESS;
        });
    }

    private function definition(string $database, string $table): array
    {
        $name = DB::connection()->getQueryGrammar()->wrapTable("$database.$table");
        $ddl = DB::selectOne("SHOW CREATE TABLE $name")->{'Create Table'};
        $lines = explode("\n", preg_replace('/ AUTO_INCREMENT=[0-9]+/', '', $ddl));
        // Urutan daftar indeks boleh berbeda. Urutan kolom di setiap indeks tetap dibandingkan.
        $keys = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^  (?:UNIQUE )?KEY /', $line)) {
                $keys[] = rtrim($line, ',');
                unset($lines[$i]);
            }
        }
        sort($keys);

        return [array_values($lines), $keys];
    }
}
