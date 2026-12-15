<?php

namespace LaraSlice\Tests\Unit;

use LaraSlice\Support\AdminContributions;
use LaraSlice\Support\AdminMode;
use PHPUnit\Framework\TestCase;

class AdminContributionsTest extends TestCase
{
    public function test_registry_covers_all_13_core_slices(): void
    {
        $this->assertSame(
            ['Users', 'Roles', 'Auth', 'Party', 'Settings', 'Workflows', 'Audit',
                'ApiTokens', 'Webhooks', 'Notifications', 'QueuesJobs', 'DataImport', 'FileMedia'],
            AdminContributions::slices()
        );
        foreach (AdminContributions::slices() as $slice) {
            $this->assertTrue(AdminContributions::isCoreSlice($slice), $slice);
            $this->assertContains(
                AdminContributions::groupFor($slice),
                ['People & Access', 'System', 'Data'],
                $slice
            );
        }
        $this->assertFalse(AdminContributions::isCoreSlice('Invoices'));
        $this->assertNull(AdminContributions::groupFor('Invoices'));
    }

    public function test_every_core_slice_directory_exists(): void
    {
        foreach (AdminContributions::slices() as $slice) {
            $this->assertDirectoryExists(__DIR__.'/../../src/Slices/'.$slice, $slice);
        }
        $dirs = array_map('basename', glob(__DIR__.'/../../src/Slices/*', GLOB_ONLYDIR));
        sort($dirs);
        $registry = AdminContributions::slices();
        sort($registry);
        $this->assertSame($dirs, $registry, 'registry and src/Slices must stay in census');
    }

    public function test_admin_groups_file_by_declared_contribution_not_substring(): void
    {
        $slices = [
            ['name' => 'Party', 'label' => 'Parties', 'url' => '/parties'],
            ['name' => 'FileMedia', 'label' => 'Media', 'url' => '/media'],
            ['name' => 'Invoices', 'label' => 'Invoices', 'url' => '/erp/invoices'],
        ];
        $item = fn (array $s) => ['title' => $s['label'], 'url' => $s['url']];
        // Full admin path is covered in the host app; here the
        // scoped path proves People & Access filing by name.
        $scoped = AdminMode::groups($slices, $item, new \stdClass);
        $this->assertSame(['People & Access'], array_column($scoped, 'title'));
        $this->assertSame(['Parties'], array_column($scoped[0]['items'], 'title'));
        $this->assertTrue(AdminMode::isSystemSlice(['name' => 'DataImport', 'label' => 'X', 'url' => '/x']));
        $this->assertFalse(AdminMode::isSystemSlice(['name' => 'Invoices', 'label' => 'Invoices', 'url' => '/erp/invoices']));
    }
}
