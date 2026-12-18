<?php

namespace Tests\Feature;

use App\Services\SawitTarget;
use RuntimeException;
use Tests\TestCase;

class SawitTargetTest extends TestCase
{
    public function test_inventory_binds_each_domain_to_its_own_checkout_and_database(): void
    {
        $root = realpath(sys_get_temp_dir()).'/sawit-'.bin2hex(random_bytes(6));
        $map = [];
        foreach (['gsa', 'kis', 'tbl'] as $site) {
            mkdir("$root/$site", 0700, true);
            $map["cgm-sawit-$site.ds-groups.com"] = ['server' => 'sql', 'database' => $site, 'checkout' => "$root/$site", 'public' => "$root/$site/public"];
        }
        try {
            foreach ($map as $domain => $entry) {
                config(['app.url' => 'https://'.$domain]);
                $db = $entry['database'];
                $this->assertSame($entry, SawitTarget::matchTarget($map, $domain, $db, 'sql', $db, $entry['checkout']));
                foreach ($map as $other) {
                    if ($other === $entry) {
                        continue;
                    }
                    foreach ([[$db, $other['checkout']], [$other['database'], $entry['checkout']]] as [$target,$dir]) {
                        try {
                            SawitTarget::matchTarget($map, $domain, $target, 'sql', $target, $dir);
                            $this->fail('Target tertukar diterima');
                        } catch (RuntimeException $e) {
                            $this->assertStringContainsString('berbeda', $e->getMessage());
                        }
                    }
                }
            }
        } finally {
            foreach ($map as $entry) {
                rmdir($entry['checkout']);
            }
            rmdir($root);
        }
    }
}
