<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReconcileSawitTest extends TestCase
{
    public function test_refuses_self_reference_and_wrong_apply_target(): void
    {
        $db = DB::getDatabaseName();
        $this->artisan('sawit:reconcile', ['--reference' => $db])->assertFailed();
        $this->artisan('sawit:reconcile', ['--reference' => 'other_reference', '--apply' => $db.'_wrong'])->assertFailed();
    }

    public function test_production_requires_explicit_release_context_even_for_preview(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Target production, rilis atau mode pemeliharaan tidak sesuai.');
        $this->artisan('sawit:reconcile', ['--reference' => 'other_reference'])->run();
    }
}
