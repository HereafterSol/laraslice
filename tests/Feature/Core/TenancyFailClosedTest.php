<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Tenancy\Middleware\IdentifyTenant;
use LaraSlice\Core\Tenancy\TenantManager;
use LaraSlice\Core\Tenancy\Traits\HasTenant;
use LaraSlice\Tests\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TenancyWidget extends Model
{
    use HasTenant;

    protected $table = 'tenancy_widgets';

    public $timestamps = false;

    protected $guarded = [];
}

/**
 * G2 regression (9 Dec 2026): the framework's tenancy layer used to
 * fail OPEN — TenantScope added no constraint when tenancy was
 * enabled but no tenant was resolved, so a scope-less query saw
 * every tenant's rows (C7 violation), and IdentifyTenant accepted
 * tenant ids from client input with no membership check.
 */
class TenancyFailClosedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TenantManager::setTenant(null);
        TenantManager::disable();

        Schema::dropIfExists('tenancy_widgets');
        Schema::create('tenancy_widgets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('name');
        });
        DB::table('tenancy_widgets')->insert([
            ['id' => 1, 'company_id' => 1, 'name' => 'alpha'],
            ['id' => 2, 'company_id' => 2, 'name' => 'beta'],
            ['id' => 3, 'company_id' => 2, 'name' => 'gamma'],
        ]);
    }

    protected function tearDown(): void
    {
        TenantManager::setTenant(null);
        TenantManager::disable();
        parent::tearDown();
    }

    public function test_tenancy_disabled_returns_all_rows(): void
    {
        TenantManager::disable();
        $this->assertSame(3, TenancyWidget::count());
    }

    public function test_enabled_with_tenant_returns_only_that_tenants_rows(): void
    {
        TenantManager::enable();
        TenantManager::setTenant(2);
        $names = TenancyWidget::orderBy('id')->pluck('name')->all();
        $this->assertSame(['beta', 'gamma'], $names);
    }

    public function test_enabled_without_tenant_fails_closed(): void
    {
        TenantManager::enable();
        TenantManager::setTenant(null);
        // The regression: this used to return all 3 rows.
        $this->assertSame(0, TenancyWidget::count());
        $this->assertSame([], TenancyWidget::all()->all());
    }

    public function test_without_tenancy_bypass_still_returns_all_rows(): void
    {
        TenantManager::enable();
        TenantManager::setTenant(null);
        $count = TenantManager::withoutTenancy(fn () => TenancyWidget::count());
        $this->assertSame(3, $count);
    }

    private function requestWithSwitch(?object $user, int $switchTo): Request
    {
        $request = Request::create('/widgets', 'GET', ['switch_company_id' => $switchTo]);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function memberUser(int $companyId): object
    {
        return new class($companyId)
        {
            public function __construct(public int $company_id) {}
        };
    }

    public function test_middleware_honours_switch_for_a_member(): void
    {
        TenantManager::enable();
        $request = $this->requestWithSwitch($this->memberUser(2), 2);
        $response = (new IdentifyTenant)->handle($request, fn () => new Response('ok'));
        $this->assertSame('ok', $response->getContent());
        $this->assertSame(2, TenantManager::getCurrentTenantId());
    }

    public function test_middleware_rejects_switch_for_a_non_member(): void
    {
        TenantManager::enable();
        $request = $this->requestWithSwitch($this->memberUser(1), 2);
        try {
            (new IdentifyTenant)->handle($request, fn () => new Response('ok'));
            $this->fail('Expected a 403 for a non-member tenant switch.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull(TenantManager::getCurrentTenantId() === 2 ? 2 : null);
    }

    public function test_middleware_ignores_switch_for_anonymous_callers(): void
    {
        TenantManager::enable();
        $request = $this->requestWithSwitch(null, 2);
        $response = (new IdentifyTenant)->handle($request, fn () => new Response('ok'));
        $this->assertSame('ok', $response->getContent());
        $this->assertNotSame(2, TenantManager::getCurrentTenantId());
    }
}
