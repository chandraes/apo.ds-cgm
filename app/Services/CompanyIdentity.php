<?php

namespace App\Services;

use App\Models\InvoiceBayar;
use App\Models\InvoicePpn;
use App\Models\InvoiceTagihan;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanyIdentity
{
    public const DOCUMENTS = [InvoiceBayar::class, InvoiceTagihan::class, InvoicePpn::class];

    public const FIELDS = ['app_name', 'app_perusahaan', 'app_singkatan', 'app_alamat', 'app_keuangan', 'app_logo', 'app_favicon'];

    public static function current(): array
    {
        $values = Setting::whereIn('key', self::FIELDS)->pluck('value', 'key')->all();
        $values['app_name'] ??= config('app.name');
        $values['app_singkatan'] ??= $values['app_name'];

        return $values;
    }

    public static function issued(Model $document): void
    {
        DB::table('document_identities')->insert([
            'document_type' => $document->getTable(), 'document_id' => $document->getKey(),
            'source' => 'issued', 'identity' => json_encode(self::current(), JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public static function legacyConfirmed(): bool
    {
        return DB::table('identity_changes')->where('confirmed_legacy', true)->exists();
    }

    public static function save(array $values, int $actor, bool $legacy): void
    {
        DB::transaction(function () use ($values, $actor, $legacy) {
            Setting::whereIn('key', self::FIELDS)->orderBy('key')->lockForUpdate()->get();
            if ($legacy && self::legacyConfirmed()) {
                throw ValidationException::withMessages(['confirm_legacy' => 'Identitas awal sudah dikonfirmasi.']);
            }
            $before = self::current();
            foreach (array_intersect_key($values, array_flip(self::FIELDS)) as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
            $after = self::current();
            $snapshot = json_encode($after, JSON_THROW_ON_ERROR);
            DB::table('identity_changes')->insert([
                'actor_id' => $actor, 'previous' => json_encode($before, JSON_THROW_ON_ERROR),
                'current' => $snapshot, 'created_at' => now(), 'confirmed_legacy' => $legacy ?: null,
            ]);
            if ($legacy) {
                foreach (self::DOCUMENTS as $class) {
                    $table = (new $class)->getTable();
                    $pending = DB::table($table.' as doc')
                        ->selectRaw('?, doc.id, ?, ?, ?', [$table, 'migration', $snapshot, now()])
                        ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('document_identities as existing')
                            ->where('existing.document_type', $table)->whereColumn('existing.document_id', 'doc.id'));
                    DB::table('document_identities')->insertUsing(['document_type', 'document_id', 'source', 'identity', 'created_at'], $pending);
                }
            }
        });
    }
}
