<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Unit\Support;

use LaraSlice\Support\NavHtml;
use LaraSlice\Support\NavStructure;
use PHPUnit\Framework\TestCase;

/**
 * Installed-slice nav marker (SliceContract §7.20 experimental,
 * vectors IS-V1/V2 grouping layer): marketplace/registry/zip
 * declarations are installed; built-in slices are not. Grouping
 * itself lives in NavStructure::build() behind
 * laraslice.nav.installed_group; visibility stays gated by
 * navigation.permission/roles in getNavigableSlices().
 */
final class InstalledSliceNavTest extends TestCase
{
    public function test_installed_markers(): void
    {
        $this->assertTrue(NavStructure::isInstalled(['installed' => true]));
        $this->assertTrue(NavStructure::isInstalled(['installed' => 'true']));
        $this->assertTrue(NavStructure::isInstalled([], ['installed' => true]));
        $this->assertTrue(NavStructure::isInstalled(['source' => 'marketplace']));
        $this->assertTrue(NavStructure::isInstalled(['source' => 'registry:acme']));
        $this->assertTrue(NavStructure::isInstalled(['source' => 'zip:local']));
    }

    public function test_builtin_slices_are_not_installed(): void
    {
        $this->assertFalse(NavStructure::isInstalled([]));
        $this->assertFalse(NavStructure::isInstalled(['core' => true]));
        $this->assertFalse(NavStructure::isInstalled(['source' => 'builtin']));
        $this->assertFalse(NavStructure::isInstalled(['installed' => false]));
    }

    private function navFixture(): array
    {
        return [
            ['title' => 'Workspace', 'items' => [
                ['title' => 'Dashboard', 'url' => '/dashboard', 'icon' => 'layout-dashboard'],
                ['title' => 'Slice Studio', 'url' => '/studio', 'icon' => 'wand-2'],
            ]],
            ['title' => 'People', 'items' => [
                ['title' => 'Staff', 'url' => '/staff', 'icon' => 'users'],
                ['title' => 'Records', 'url' => '/records', 'icon' => 'file-text'],
            ]],
            ['title' => 'Finance', 'items' => [
                ['title' => 'Invoices', 'url' => '/invoices', 'icon' => 'receipt'],
            ]],
            ['title' => 'Reports', 'items' => [
                ['title' => 'Exports', 'url' => '/exports', 'icon' => 'download'],
            ]],
            ['title' => 'Installed Slices', 'items' => [
                ['title' => 'Attendance Plus', 'url' => '/attendance', 'icon' => 'box'],
                ['title' => 'Fees', 'url' => '/fees', 'icon' => 'box'],
            ]],
        ];
    }

    public function test_mobile_nav_derives_primary_and_overflow(): void
    {
        $mobile = NavStructure::mobileNav($this->navFixture());
        $primary = array_column($mobile['primary'], 'title');
        // One entry per non-installed group, capped at 4 (+ More = max 5 items);
        // installed slices NEVER auto-join the bottom bar.
        $this->assertLessThanOrEqual(4, count($primary));
        $this->assertSame('Dashboard', $primary[0]);
        $this->assertNotContains('Attendance Plus', $primary);
        $this->assertNotContains('Fees', $primary);
        // Everything else stays reachable in the overflow (More sheet), grouped,
        // with no item lost or duplicated across the two surfaces.
        $overflow = [];
        foreach ($mobile['overflow'] as $group) {
            foreach ($group['items'] as $item) {
                $overflow[] = $item['title'];
            }
        }
        $all = [...$primary, ...$overflow];
        sort($all);
        $this->assertSame(
            ['Attendance Plus', 'Dashboard', 'Exports', 'Fees', 'Invoices', 'Records', 'Slice Studio', 'Staff'],
            $all
        );
        $this->assertContains('Attendance Plus', $overflow);
        $this->assertContains('Fees', $overflow);
    }

    public function test_mobile_bottom_nav_renders_derived_and_toggleable(): void
    {
        $html = NavHtml::mobileBottomNav($this->navFixture());
        $this->assertStringContainsString('data-ls-mobile-nav', $html);
        $this->assertStringContainsString('md:hidden', $html);
        $this->assertStringContainsString('nav.ls-mnav{', $html);
        $this->assertStringContainsString('flex-direction:row', $html);
        $this->assertStringContainsString('min-height:56px', $html);
        $this->assertStringContainsString('href="/attendance"', $html);
        $this->assertStringContainsString('href="/fees"', $html);
        $this->assertStringContainsString('More', $html);
        // Max 5 bottom bar triggers (up to 4 primary + 1 More sheet summary),
        // and installed slices stay inside the More sheet, never top-level bar items.
        $this->assertSame(5, substr_count($html, 'class="ls-mnav-item'));
        $sheetPos = strpos($html, 'class="ls-mnav-sheet"');
        $attPos = strpos($html, 'href="/attendance"');
        $this->assertNotFalse($sheetPos);
        $this->assertNotFalse($attPos);
        $this->assertGreaterThan($sheetPos, $attPos);
        // Named config toggle off = no surface at all.
        $this->assertSame('', NavHtml::mobileBottomNav($this->navFixture(), false));
        $this->assertSame('', NavHtml::mobileBottomNav([]));
    }
}
