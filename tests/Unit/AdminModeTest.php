<?php

namespace LaraSlice\Tests\Unit;

use LaraSlice\Support\AdminMode;
use LaraSlice\Support\NavStructure;
use PHPUnit\Framework\TestCase;

class AdminModeTest extends TestCase
{
    public function test_system_slice_detection(): void
    {
        $this->assertTrue(AdminMode::isSystemSlice(['label' => 'User Management', 'url' => '/admin/users']));
        $this->assertTrue(AdminMode::isSystemSlice(['label' => 'Roles & Permissions (RBAC)', 'url' => '/admin/roles']));
        $this->assertTrue(AdminMode::isSystemSlice(['label' => 'Workflow Engine', 'url' => '/admin/workflows']));
        $this->assertTrue(AdminMode::isSystemSlice(['label' => 'Data Import', 'url' => '/operations/data_import']));
        $this->assertFalse(AdminMode::isSystemSlice(['label' => 'Invoices', 'url' => '/erp/invoices']));
        $this->assertFalse(AdminMode::isSystemSlice(['label' => 'Employees', 'url' => '/hr/employees']));
    }

    public function test_no_switch_for_guest(): void
    {
        $this->assertFalse(AdminMode::canUse(null));
        $this->assertSame(AdminMode::BUSINESS, AdminMode::current(null));
    }

    public function test_groups_file_core_surfaces(): void
    {
        $slices = [
            ['label' => 'User Management', 'url' => '/admin/users'],
            ['label' => 'Roles & Permissions (RBAC)', 'url' => '/admin/roles'],
            ['label' => 'Workflow Engine', 'url' => '/admin/workflows'],
            ['label' => 'Data Import', 'url' => '/operations/data_import'],
            ['label' => 'Invoices', 'url' => '/erp/invoices'],
        ];
        $item = fn (array $s) => ['title' => $s['label'], 'url' => $s['url']];
        // Scoped (non-super) admin: People & Access only.
        $scoped = AdminMode::groups($slices, $item, new \stdClass);
        $this->assertSame(['People & Access'], array_column($scoped, 'title'));
        $this->assertCount(2, $scoped[0]['items']);
    }

    public function test_nav_dedupes_duplicate_slices(): void
    {
        $slices = [
            ['label' => 'Firewall Logs', 'url' => '/accounting/settings/firewall_logs'],
            ['label' => 'Firewall Logs', 'url' => '/erp/accounting/settings/firewall_logs'],
            ['label' => 'Invoices', 'url' => '/erp/invoices'],
            ['label' => 'Invoices', 'url' => '/erp/invoices'],
        ];
        $out = NavStructure::dedupeSlices($slices);
        $this->assertCount(2, $out);
        $this->assertSame('Firewall Logs', $out[0]['label']);
        $this->assertSame('/accounting/settings/firewall_logs', $out[0]['url']);
    }
}
