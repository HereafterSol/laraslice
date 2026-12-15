<?php

/**
 * adapter.php — the LaraSlice conformance bridge adapter.
 *
 * Speaks the SliceContract vector-runner adapter protocol
 * (tools/vector-runner/ADAPTER.md in the standard's tree): JSON
 * Lines over stdio. Each input line is
 * {"slice": "<slice-id>", "vector": {...}}; each output line is
 * {"result": {...}} or {"error": "..."}.
 *
 * The adapter boots a Laravel application with LaraSlice
 * installed (the same provider set as the framework's own
 * tests/TestCase.php, via Orchestra Testbench) and executes all
 * nine slices (Users, Auth, Roles, Settings, Audit, and the
 * Brownfield, Scope, Selfservice and Export profiles, plus the
 * cross-slice users × audit vectors) against bridge tables in
 * a REAL SQL
 * database — MariaDB by default (database `slicecontract_bridge`,
 * see ../README.md for the connection env vars). State is
 * written through to SQL after seeding and after every step,
 * and the world is RELOADED from the database after each write,
 * so every observation is computed over what is actually
 * persisted in SQL — never over a private in-memory copy.
 *
 * Usage:
 *   php adapter.php            # serve JSON Lines on stdio
 * Env:
 *   BRIDGE_DB_HOST (127.0.0.1), BRIDGE_DB_PORT (3306),
 *   BRIDGE_DB_DATABASE (slicecontract_bridge),
 *   BRIDGE_DB_USERNAME (root), BRIDGE_DB_PASSWORD (''),
 *   BRIDGE_DB_SOCKET (/var/run/mysqld/mysqld.sock)
 */

declare(strict_types=1);

$frameworkRoot = dirname(__DIR__, 2);
require $frameworkRoot.'/vendor/autoload.php';

// BridgeCommon.php defines two classes (BridgeCommon and
// BridgeClock); load it directly, autoload the rest by name.
require __DIR__.'/src/BridgeCommon.php';

spl_autoload_register(function (string $class): void {
    $prefix = 'LaraSlice\\Bridge\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__.'/src/'.substr($class, strlen($prefix)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use BladeUI\Icons\BladeIconsServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Bridge\ApiTokensBridge;
use LaraSlice\Bridge\AuditBridge;
use LaraSlice\Bridge\AuthBridge;
use LaraSlice\Bridge\BridgeCommon;
use LaraSlice\Bridge\BrownfieldBridge;
use LaraSlice\Bridge\CrossBridge;
use LaraSlice\Bridge\DataImportBridge;
use LaraSlice\Bridge\ExportBridge;
use LaraSlice\Bridge\FileMediaBridge;
use LaraSlice\Bridge\JObj;
use LaraSlice\Bridge\NotificationsBridge;
use LaraSlice\Bridge\PartyBridge;
use LaraSlice\Bridge\QueuesJobsBridge;
use LaraSlice\Bridge\RolesBridge;
use LaraSlice\Bridge\ScopeBridge;
use LaraSlice\Bridge\SelfserviceBridge;
use LaraSlice\Bridge\SettingsBridge;
use LaraSlice\Bridge\UsersBridge;
use LaraSlice\Bridge\WebhooksBridge;
use LaraSlice\LaraSliceServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use MallardDuck\LucideIcons\BladeLucideIconsServiceProvider;
use Orchestra\Testbench\Foundation\Application;

// ------------------------------------------------------------ boot

$app = Application::create(null, null, [
    'providers' => [
        BladeIconsServiceProvider::class,
        BladeLucideIconsServiceProvider::class,
        SanctumServiceProvider::class,
        LaraSliceServiceProvider::class,
    ],
]);
$app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
$app['config']->set('database.connections.bridge', [
    'driver' => 'mysql',
    'host' => getenv('BRIDGE_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('BRIDGE_DB_PORT') ?: 3306),
    'database' => getenv('BRIDGE_DB_DATABASE') ?: 'slicecontract_bridge',
    'username' => getenv('BRIDGE_DB_USERNAME') ?: 'root',
    'password' => getenv('BRIDGE_DB_PASSWORD') ?: '',
    'unix_socket' => getenv('BRIDGE_DB_SOCKET') ?: '/var/run/mysqld/mysqld.sock',
    'charset' => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
]);
$app['config']->set('database.default', 'bridge');

fwrite(STDERR, 'bridge: booted Laravel '.$app->version()
    .' with LaraSlice; DB='.$app['config']->get('database.connections.bridge.database')
    .' server='.DB::connection('bridge')->selectOne('select version() as v')->v.PHP_EOL);

// ------------------------------------------------------------ store

final class BridgeStore
{
    private const ENTITY_TABLES = [
        'principals' => 'bridge_principals',
        'profiles' => 'bridge_profiles',
        'credentials' => 'bridge_credentials',
        'sessions' => 'bridge_sessions',
        'tokens' => 'bridge_tokens',
        'entries' => 'bridge_entries',
        'settingsrows' => 'bridge_settings',
        'parties' => 'bridge_parties',
        'party_links' => 'bridge_party_links',
        'party_memberships' => 'bridge_party_memberships',
        'api_tokens' => 'bridge_api_tokens',
    ];

    public function __construct()
    {
        $schema = Schema::connection('bridge');
        foreach (self::ENTITY_TABLES as $table) {
            if (! $schema->hasTable($table)) {
                $schema->create($table, function (Blueprint $t): void {
                    $t->string('id', 64)->primary();
                    $t->longText('data');
                });
            }
        }
        if (! $schema->hasTable('bridge_idem')) {
            $schema->create('bridge_idem', function (Blueprint $t): void {
                $t->string('ns', 512)->primary();
                $t->longText('data');
            });
        }
        if (! $schema->hasTable('bridge_meta')) {
            $schema->create('bridge_meta', function (Blueprint $t): void {
                $t->string('k', 191)->primary();
                $t->longText('data');
            });
        }
    }

    public function reset(): void
    {
        $db = DB::connection('bridge');
        foreach (self::ENTITY_TABLES as $table) {
            $db->table($table)->delete();
        }
        $db->table('bridge_idem')->delete();
        $db->table('bridge_meta')->delete();
    }

    private function encode($v): string
    {
        return json_encode($v, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    private function decode(string $json)
    {
        return json_decode($json, true);
    }

    /** Replace one entity table's contents with the map's rows
     * and read the map back from SQL. */
    private function syncMap(string $table, array $map, string $keyField): array
    {
        $db = DB::connection('bridge');
        $db->table($table)->delete();
        $rows = [];
        foreach ($map as $key => $row) {
            $rows[] = ['id' => (string) $key, 'data' => $this->encode($row)];
        }
        if ($rows !== []) {
            $db->table($table)->insert($rows);
        }
        $back = [];
        foreach ($db->table($table)->orderBy('id')->get() as $r) {
            $row = $this->decode($r->data);
            $back[$row[$keyField]] = $row;
        }

        return $back;
    }

    private function syncIdem(array $idem): array
    {
        $db = DB::connection('bridge');
        $db->table('bridge_idem')->delete();
        $rows = [];
        foreach ($idem as $ns => $rec) {
            $rows[] = ['ns' => (string) $ns, 'data' => $this->encode($rec)];
        }
        if ($rows !== []) {
            $db->table('bridge_idem')->insert($rows);
        }
        $back = [];
        foreach ($db->table('bridge_idem')->get() as $r) {
            $back[$r->ns] = $this->decode($r->data);
        }

        return $back;
    }

    private function syncMeta(array $meta): array
    {
        $db = DB::connection('bridge');
        $db->table('bridge_meta')->delete();
        $rows = [];
        foreach ($meta as $k => $v) {
            $rows[] = ['k' => (string) $k, 'data' => $this->encode($v)];
        }
        if ($rows !== []) {
            $db->table('bridge_meta')->insert($rows);
        }
        $back = [];
        foreach ($db->table('bridge_meta')->get() as $r) {
            $back[$r->k] = $this->decode($r->data);
        }

        return $back;
    }

    /** Users world: principals/profiles/idem + meta. */
    public function persistUsers(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['principals'] = $this->syncMap('bridge_principals', $world['principals'], 'id');
            $world['profiles'] = $this->syncMap('bridge_profiles', $world['profiles'], 'user_id');
            $world['idem'] = $this->syncIdem($world['idem']);
            $meta = $this->syncMeta([
                'subject_id' => $world['subject_id'],
                'initial_revision' => $world['initial_revision'],
            ]);
            $world['subject_id'] = $meta['subject_id'];
            $world['initial_revision'] = $meta['initial_revision'];

            return $world;
        });
    }

    /** Auth world: singletons in meta, sessions/tokens/idem in
     * their tables. */
    public function persistAuth(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['sessions'] = $this->syncMap('bridge_sessions', $world['sessions'], 'id');
            $world['tokens'] = $this->syncMap('bridge_tokens', $world['tokens'], 'id');
            $world['idem'] = $this->syncIdem($world['idem']);
            $meta = $this->syncMeta([
                'principal' => $world['principal'],
                'credential' => $world['credential'],
                'recovery_cred' => $world['recovery_cred'],
                'recovery_used' => $world['recovery_used'],
            ]);
            $world['principal'] = $meta['principal'];
            $world['credential'] = $meta['credential'];
            $world['recovery_cred'] = $meta['recovery_cred'];
            $world['recovery_used'] = $meta['recovery_used'];

            return $world;
        });
    }

    // --------------------------------- extended codec (JObj-aware)
    // The slices added in the 100% programme (settings, audit,
    // brownfield, profiles) carry values whose object-vs-array
    // shape is observable (a json-typed setting value, an audit
    // diffs {}). The extended codec preserves it through SQL:
    // a JObj encodes as a JSON object ({} stays {}), a PHP list
    // as a JSON array; decoding restores JObj via
    // BridgeCommon::fromObjectForm. The original codec above is
    // untouched — Users/Auth worlds never held a JObj.

    private function encodeEx($v): string
    {
        return json_encode(
            $this->toStorable($v),
            JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES
        );
    }

    private function toStorable($v)
    {
        if ($v instanceof JObj) {
            $obj = new stdClass;
            foreach ($v->map as $k => $val) {
                $obj->{$k} = $this->toStorable($val);
            }

            return $obj;
        }
        if (is_array($v)) {
            return array_map(fn ($x) => $this->toStorable($x), $v);
        }

        return $v;
    }

    private function decodeEx(string $json)
    {
        return $this->fromStored(json_decode($json));
    }

    /** Restore a stored value to the bridges' working
     * representation (see BridgeCommon::assocify): non-empty
     * JSON objects become assoc arrays, the empty object
     * becomes a JObj, arrays stay lists. */
    private function fromStored($v)
    {
        if ($v instanceof stdClass) {
            $vars = get_object_vars($v);
            if ($vars === []) {
                return new JObj([]);
            }
            $out = [];
            foreach ($vars as $k => $val) {
                $out[$k] = $this->fromStored($val);
            }

            return $out;
        }
        if (is_array($v)) {
            return array_map(fn ($x) => $this->fromStored($x), $v);
        }

        return $v;
    }

    private function unwrapRow($decoded): array
    {
        if ($decoded instanceof JObj) {
            return $decoded->map;
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function syncMapEx(string $table, array $map, string $keyField): array
    {
        $db = DB::connection('bridge');
        $db->table($table)->delete();
        $rows = [];
        foreach ($map as $key => $row) {
            $rows[] = ['id' => (string) $key, 'data' => $this->encodeEx($row)];
        }
        if ($rows !== []) {
            $db->table($table)->insert($rows);
        }
        $back = [];
        foreach ($db->table($table)->orderBy('id')->get() as $r) {
            $row = $this->unwrapRow($this->decodeEx($r->data));
            $back[$row[$keyField]] = $row;
        }

        return $back;
    }

    private function syncMetaEx(array $meta): array
    {
        $db = DB::connection('bridge');
        $db->table('bridge_meta')->delete();
        $rows = [];
        foreach ($meta as $k => $v) {
            $rows[] = ['k' => (string) $k, 'data' => $this->encodeEx($v)];
        }
        if ($rows !== []) {
            $db->table('bridge_meta')->insert($rows);
        }
        $back = [];
        foreach ($db->table('bridge_meta')->get() as $r) {
            $back[$r->k] = $this->decodeEx($r->data);
        }

        return $back;
    }

    private function unwrapDoc($doc): array
    {
        return $doc instanceof JObj ? $doc->map : (is_array($doc) ? $doc : []);
    }

    /** Roles world: given-static lists, carried as one meta
     * document and reloaded per step. */
    public function persistRoles(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['roles_state' => $world]);

            return $this->unwrapDoc($meta['roles_state']);
        });
    }

    /** Party world: parties, links and memberships in their
     * own tables, keyed by id / party_id, reloaded per step. */
    public function persistParty(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['parties'] = $this->syncMapEx('bridge_parties', $world['parties'], 'id');
            $world['links'] = $this->syncMapEx('bridge_party_links', $world['links'], 'party_id');
            $world['memberships'] = $this->syncMapEx('bridge_party_memberships', $world['memberships'], 'id');

            return $world;
        });
    }

    /** ApiTokens world: tokens in bridge_api_tokens, idem in
     * bridge_idem; principals (mutated only by the cross-slice
     * principalStateChanged event) in one meta document. */
    public function persistApiTokens(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['tokens'] = $this->syncMapEx('bridge_api_tokens', $world['tokens'], 'id');
            $world['idem'] = $this->syncIdem($world['idem']);
            $meta = $this->syncMetaEx(['apitokens_principals' => $world['principals']]);
            $world['principals'] = $this->unwrapDoc($meta['apitokens_principals']);

            return $world;
        });
    }

    /** Webhooks world: the whole world as one meta document,
     * reloaded per step (the persistRoles pattern). */
    public function persistWebhooks(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['webhooks_state' => $world]);

            return $this->unwrapDoc($meta['webhooks_state']);
        });
    }

    /** Notifications world: the whole world as one meta
     * document, reloaded per step (the persistWebhooks pattern). */
    public function persistNotifications(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['notifications_state' => $world]);

            return $this->unwrapDoc($meta['notifications_state']);
        });
    }

    /** Queues/Jobs world: the whole world as one meta
     * document, reloaded per step (the persistNotifications
     * pattern). */
    public function persistQueuesJobs(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['queuesjobs_state' => $world]);

            return $this->unwrapDoc($meta['queuesjobs_state']);
        });
    }

    /** Data Import world: the whole world as one meta
     * document, reloaded per step (the persistQueuesJobs
     * pattern). */
    public function persistDataImport(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['dataimport_state' => $world]);

            return $this->unwrapDoc($meta['dataimport_state']);
        });
    }

    /** File/Media world: the whole world as one meta
     * document, reloaded per step (the persistNotifications
     * pattern). */
    public function persistFileMedia(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['filemedia_state' => $world]);

            return $this->unwrapDoc($meta['filemedia_state']);
        });
    }

    /** Settings world: rows in bridge_settings, secret refs
     * and the insertion order in meta. */
    public function persistSettings(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['rows'] = $this->syncMapEx('bridge_settings', $world['rows'], 'ck');
            $meta = $this->syncMetaEx([
                'settings_secrets' => $world['secrets'],
                'settings_row_order' => $world['row_order'],
            ]);
            $world['secrets'] = $this->unwrapDoc($meta['settings_secrets']);
            $order = $meta['settings_row_order'];
            $world['row_order'] = is_array($order) ? array_values($order) : [];
            $ordered = [];
            foreach ($world['row_order'] as $ck) {
                if (isset($world['rows'][$ck])) {
                    $ordered[$ck] = $world['rows'][$ck];
                }
            }
            $world['rows'] = $ordered;

            return $world;
        });
    }

    /** Audit world: entries in bridge_entries; principals,
     * holds, domain rows and the chain/erasure side state in
     * one meta document. */
    public function persistAudit(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['entries'] = $this->syncMapEx('bridge_entries', $world['entries'], 'id');
            $state = $world;
            unset($state['entries']);
            $meta = $this->syncMetaEx(['audit_state' => $state]);
            $back = $this->unwrapDoc($meta['audit_state']);
            $back['entries'] = $world['entries'];

            return $back;
        });
    }

    /** Cross world (users × audit): principals and entries in
     * their tables; subject + high-water mark in meta. */
    public function persistCross(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['principals'] = $this->syncMap('bridge_principals', $world['principals'], 'id');
            $world['entries'] = $this->syncMapEx('bridge_entries', $world['entries'], 'id');
            $meta = $this->syncMetaEx([
                'cross_subject' => $world['subject_id'],
                'cross_hw' => $world['hw'],
            ]);
            $world['subject_id'] = $meta['cross_subject'];
            $world['hw'] = $meta['cross_hw'];

            return $world;
        });
    }

    /** Brownfield world: principals/credentials/entries in
     * their tables; mappings, findings, sessions and import
     * bookkeeping in one meta document. */
    public function persistBrownfield(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $world['principals'] = $this->syncMap('bridge_principals', $world['principals'], 'id');
            $world['credentials'] = $this->syncMapEx('bridge_credentials', $world['credentials'], 'user_id');
            $world['audit_entries'] = $this->syncMapEx('bridge_entries', $world['audit_entries'], 'id');
            $state = $world;
            unset($state['principals'], $state['credentials'], $state['audit_entries']);
            $meta = $this->syncMetaEx(['brownfield_state' => $state]);
            $back = $this->unwrapDoc($meta['brownfield_state']);
            $back['principals'] = $world['principals'];
            $back['credentials'] = $world['credentials'];
            $back['audit_entries'] = $world['audit_entries'];

            return $back;
        });
    }

    /** Scope world: one meta document, reloaded per step. */
    public function persistScope(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['scope_state' => $world]);

            return $this->unwrapDoc($meta['scope_state']);
        });
    }

    /** Selfservice world: principals in their table, idem in
     * its table; tokens/audit/counters in meta. */
    public function persistSelfservice(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            // Principals are keyed by normalised identifier,
            // which is not a row field — re-key on reload by
            // recomputing it from the identifier.
            $byId = [];
            foreach ($world['principals'] as $row) {
                $byId[$row['id']] = $row;
            }
            $reloaded = $this->syncMap('bridge_principals', $byId, 'id');
            $principals = [];
            foreach ($reloaded as $row) {
                $principals[mb_strtolower(trim((string) $row['identifier']))] = $row;
            }
            $world['principals'] = $principals;
            $world['idem'] = $this->syncIdem($world['idem']);
            $state = $world;
            unset($state['principals'], $state['idem']);
            $meta = $this->syncMetaEx(['selfservice_state' => $state]);
            $back = $this->unwrapDoc($meta['selfservice_state']);
            $back['principals'] = $world['principals'];
            $back['idem'] = $world['idem'];

            return $back;
        });
    }

    /** Export world: one meta document, reloaded per step. */
    public function persistExport(array $world): array
    {
        return DB::connection('bridge')->transaction(function () use ($world): array {
            $meta = $this->syncMetaEx(['export_state' => $world]);

            return $this->unwrapDoc($meta['export_state']);
        });
    }
}

$store = new BridgeStore;

// ------------------------------------------------------------ serve

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }
    try {
        $request = json_decode($line, true);
        $requestObj = json_decode($line);
        if (! is_array($request) || ! ($requestObj instanceof stdClass)) {
            throw new RuntimeException('malformed request line');
        }
        $slice = $request['slice'] ?? null;
        $vector = $request['vector'] ?? [];
        $vectorObj = $requestObj->vector ?? new stdClass;
        $store->reset();
        if (isset($vector['cross_slice'])) {
            // Cross-slice vectors (users × audit) run against
            // one shared state, whichever file declares them.
            $bridge = new CrossBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistCross($world)
            );
        } elseif ($slice === 'users') {
            $bridge = new UsersBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistUsers($world)
            );
        } elseif ($slice === 'auth') {
            $bridge = new AuthBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistAuth($world)
            );
        } elseif ($slice === 'party') {
            $bridge = new PartyBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistParty($world)
            );
        } elseif ($slice === 'apitokens') {
            $bridge = new ApiTokensBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistApiTokens($world)
            );
        } elseif ($slice === 'webhooks') {
            $bridge = new WebhooksBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistWebhooks($world)
            );
        } elseif ($slice === 'filemedia') {
            $bridge = new FileMediaBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistFileMedia($world)
            );
        } elseif ($slice === 'queuesjobs') {
            $bridge = new QueuesJobsBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistQueuesJobs($world)
            );
        } elseif ($slice === 'dataimport') {
            $bridge = new DataImportBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistDataImport($world)
            );
        } elseif ($slice === 'notifications') {
            $bridge = new NotificationsBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistNotifications($world)
            );
        } elseif ($slice === 'roles') {
            $bridge = new RolesBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistRoles($world)
            );
        } elseif ($slice === 'settings') {
            $bridge = new SettingsBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistSettings($world)
            );
        } elseif ($slice === 'audit') {
            $bridge = new AuditBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistAudit($world)
            );
        } elseif ($slice === 'brownfield') {
            $bridge = new BrownfieldBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistBrownfield($world)
            );
        } elseif ($slice === 'scope') {
            $bridge = new ScopeBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistScope($world)
            );
        } elseif ($slice === 'selfservice') {
            $bridge = new SelfserviceBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistSelfservice($world)
            );
        } elseif ($slice === 'export') {
            $bridge = new ExportBridge;
            $result = $bridge->run(
                $vector,
                $vectorObj,
                fn (array $world): array => $store->persistExport($world)
            );
        } else {
            throw new RuntimeException("bridge does not implement slice '{$slice}'");
        }
        fwrite(STDOUT, BridgeCommon::pyDumps(['result' => $result]).PHP_EOL);
    } catch (Throwable $e) {
        fwrite(STDOUT, BridgeCommon::pyDumps(['error' => $e->getMessage()]).PHP_EOL);
    }
    fflush(STDOUT);
}
