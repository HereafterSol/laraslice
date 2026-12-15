<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use LaraSlice\Core\Base\BaseFilter;
use LaraSlice\Core\Base\BaseFormBusinessObject;
use LaraSlice\Core\Base\BaseSliceApiController;
use LaraSlice\Core\Base\BaseSliceService;
use LaraSlice\Core\Contracts\IBusinessObject;
use LaraSlice\Core\Contracts\IFormDataService;
use LaraSlice\Core\Contracts\IListingDataService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * API view-scope narrowing (audit B8, CONFIRMED defect).
 *
 * BaseSliceWebController narrows lists via viewScopeClauses()
 * and guards detail reads with a 404 for out-of-scope
 * records, but BaseSliceApiController passed the raw request
 * filter to the service and returned any record by id — a
 * view-own-scoped user saw ALL records via the API. The
 * clause machinery now lives in the shared trait
 * LaraSlice\Core\Base\Traits\ResolvesViewScope, used by both
 * controllers; these tests pin the API surface, through the
 * REAL authorizeSlice()/sliceViewScope() permission path:
 *
 *  - a typed 'owned' grant lists ONLY the viewer's records
 *    and answers 404 (not 403) for another user's record;
 *  - the view-own slug form narrows identically;
 *  - a multi-clause declared own_scope rides __own_any: a
 *    record matching ANY clause is listed and readable;
 *  - an 'all'-scope (plain view) grant lists and reads
 *    everything.
 */
final class ApiViewScopeTest extends TestCase
{
    private const MANIFEST = [
        'name' => 'ScopeProbes',
        'fields' => [
            'name' => ['type' => 'string', 'label' => 'Name'],
            'user_id' => ['type' => 'integer', 'label' => 'User'],
            'added_by' => ['type' => 'integer', 'label' => 'Added By'],
        ],
    ];

    private const MULTI_CLAUSE_MANIFEST = [
        'name' => 'ScopeProbes',
        'access' => ['own_scope' => [['field' => 'user_id'], ['field' => 'added_by']]],
        'fields' => [
            'name' => ['type' => 'string', 'label' => 'Name'],
            'user_id' => ['type' => 'integer', 'label' => 'User'],
            'added_by' => ['type' => 'integer', 'label' => 'Added By'],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('scope_probes', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->integer('user_id')->nullable();
            $table->integer('added_by')->nullable();
            $table->timestamps();
        });

        $this->app->instance(ScopeProbeService::class, new ScopeProbeService(self::MANIFEST));

        Route::get('/scope-probe-api', [ScopeProbeApiController::class, 'getList']);
        Route::get('/scope-probe-api/{id}', [ScopeProbeApiController::class, 'getItemById']);
    }

    /** A user whose scope_probe.view grant is typed 'owned'. */
    private function makeOwnedScopeUser(): User
    {
        $user = $this->makeUserWithPermissions(['scope_probe.view']);
        $permissionId = DB::table('permissions')->where('slug', 'scope_probe.view')->value('id');
        $ownedTypeId = DB::table('permission_types')->where('name', 'owned')->value('id');
        DB::table('permission_role')
            ->where('permission_id', $permissionId)
            ->update(['permission_type_id' => $ownedTypeId]);

        return $user->fresh();
    }

    /** @return array{own: int, authoredOther: int, foreign: int} inserted row ids */
    private function seedRecords(int $viewerId, int $otherId): array
    {
        $own = (int) DB::table('scope_probes')->insertGetId([
            'name' => 'Mine', 'user_id' => $viewerId, 'added_by' => $otherId,
        ]);
        $authoredOther = (int) DB::table('scope_probes')->insertGetId([
            'name' => 'Theirs, authored by me', 'user_id' => $otherId, 'added_by' => $viewerId,
        ]);
        $foreign = (int) DB::table('scope_probes')->insertGetId([
            'name' => 'Foreign', 'user_id' => $otherId, 'added_by' => $otherId,
        ]);

        return ['own' => $own, 'authoredOther' => $authoredOther, 'foreign' => $foreign];
    }

    /** @return list<int> the ids in a getList response, ascending */
    private function listedIds(TestResponse $response): array
    {
        $ids = array_map(fn ($item) => (int) $item['id'], $response->json('items') ?? []);
        sort($ids);

        return $ids;
    }

    public function test_owned_scope_user_lists_only_own_records_via_api(): void
    {
        $viewer = $this->makeOwnedScopeUser();
        $other = $this->makeUser();
        $ids = $this->seedRecords($viewer->id, $other->id);

        $response = $this->actingAs($viewer)->getJson('/scope-probe-api');

        $response->assertOk();
        $response->assertJsonPath('totalCount', 1);
        $this->assertSame([$ids['own']], $this->listedIds($response));
    }

    public function test_owned_scope_user_gets_404_for_another_users_record_via_api(): void
    {
        $viewer = $this->makeOwnedScopeUser();
        $other = $this->makeUser();
        $ids = $this->seedRecords($viewer->id, $other->id);

        // Out of scope is indistinguishable from non-existent:
        // 404, never 403 — the web detail routes' semantics.
        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['foreign'])
            ->assertStatus(404)
            ->assertJsonPath('error', 'Record not found');
        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['authoredOther'])
            ->assertStatus(404);

        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['own'])
            ->assertOk()
            ->assertJsonPath('name', 'Mine');
    }

    public function test_view_own_slug_user_is_narrowed_via_api(): void
    {
        $viewer = $this->makeUserWithPermissions(['scope_probe.view-own']);
        $other = $this->makeUser();
        $ids = $this->seedRecords($viewer->id, $other->id);

        $response = $this->actingAs($viewer)->getJson('/scope-probe-api');
        $response->assertOk();
        $this->assertSame([$ids['own']], $this->listedIds($response));

        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['foreign'])->assertStatus(404);
        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['own'])->assertOk();
    }

    public function test_multi_clause_own_scope_matches_any_clause_via_api(): void
    {
        // Declared own_scope with two field clauses rides the
        // service's grouped-OR __own_any criterion: a record
        // the viewer merely authored (someone else's record)
        // is inside the scope too.
        $this->app->instance(ScopeProbeService::class, new ScopeProbeService(self::MULTI_CLAUSE_MANIFEST));

        $viewer = $this->makeOwnedScopeUser();
        $other = $this->makeUser();
        $ids = $this->seedRecords($viewer->id, $other->id);

        $response = $this->actingAs($viewer)->getJson('/scope-probe-api');
        $response->assertOk();
        $response->assertJsonPath('totalCount', 2);
        $this->assertSame([$ids['own'], $ids['authoredOther']], $this->listedIds($response));

        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['authoredOther'])->assertOk();
        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['foreign'])->assertStatus(404);
    }

    public function test_all_scope_user_lists_and_reads_everything_via_api(): void
    {
        $viewer = $this->makeUserWithPermissions(['scope_probe.view']);
        $other = $this->makeUser();
        $ids = $this->seedRecords($viewer->id, $other->id);

        $response = $this->actingAs($viewer)->getJson('/scope-probe-api');
        $response->assertOk();
        $response->assertJsonPath('totalCount', 3);
        $this->assertSame(
            [$ids['own'], $ids['authoredOther'], $ids['foreign']],
            $this->listedIds($response),
        );

        $this->actingAs($viewer)->getJson('/scope-probe-api/'.$ids['foreign'])
            ->assertOk()
            ->assertJsonPath('name', 'Foreign');
    }
}

final class ScopeProbeForm extends BaseFormBusinessObject
{
    public ?string $name = null;

    public ?int $user_id = null;

    public ?int $added_by = null;
}

final class ScopeProbeModel extends Model
{
    protected $table = 'scope_probes';

    protected $guarded = [];
}

final class ScopeProbeService extends BaseSliceService
{
    /** @param array<string, mixed> $manifest */
    public function __construct(private readonly array $manifest = []) {}

    /** The one declaration the probe controller is judged against. */
    public function manifestArray(): array
    {
        return $this->manifest;
    }

    protected function getModelClass(): string
    {
        return ScopeProbeModel::class;
    }

    protected function mapToForm(Model $model): IBusinessObject
    {
        $form = new ScopeProbeForm;
        $form->id = $model->getKey();
        $form->name = $model->getAttribute('name');
        $form->user_id = $model->getAttribute('user_id') !== null ? (int) $model->getAttribute('user_id') : null;
        $form->added_by = $model->getAttribute('added_by') !== null ? (int) $model->getAttribute('added_by') : null;

        return $form;
    }

    protected function mapToListing(Model $model): IBusinessObject
    {
        return $this->mapToForm($model);
    }

    protected function ownManifest(): array
    {
        return $this->manifest;
    }
}

final class ScopeProbeApiController extends BaseSliceApiController
{
    protected function ownManifest(): array
    {
        return app(ScopeProbeService::class)->manifestArray();
    }

    protected function getService(): IFormDataService&IListingDataService
    {
        return app(ScopeProbeService::class);
    }

    protected function getFormClass(): string
    {
        return ScopeProbeForm::class;
    }

    protected function getFilterClass(): string
    {
        return BaseFilter::class;
    }
}
