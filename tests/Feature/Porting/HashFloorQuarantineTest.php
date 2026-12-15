<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Porting;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use LaraSlice\Core\Security\HashFloor;
use LaraSlice\Porting\SliceDataPortService;
use LaraSlice\Slices\Auth\Services\LoginAttemptService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * Hash-floor enforcement for imported credential verifiers
 * (STANDARD §7.5; P-BROWNFIELD B7–B11, audit backlog B15).
 *
 * Floor-meeting verifiers import as ordinary credentials (B7);
 * below-floor / outside-set verifiers import only quarantined when
 * their algorithm is on the source's declared accept-list (B8);
 * first successful login re-derives at the current floor before the
 * login proceeds (B9); after the source's sunset instant a
 * quarantined verifier must not verify at all (B10); unlisted
 * algorithms are refused and counted per source (B11).
 */
final class HashFloorQuarantineTest extends TestCase
{
    private string $sourceFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceFile = sys_get_temp_dir().'/ls-hashfloor-source-'.uniqid().'.sqlite';
        touch($this->sourceFile);
        Config::set('database.connections.laraslice_source', [
            'driver' => 'sqlite',
            'database' => $this->sourceFile,
            'prefix' => '',
        ]);
        DB::purge('laraslice_source');
        DB::connection('laraslice_source')
            ->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, email VARCHAR, name VARCHAR, password VARCHAR)');
    }

    protected function tearDown(): void
    {
        DB::disconnect('laraslice_source');
        if (isset($this->sourceFile) && is_file($this->sourceFile)) {
            @unlink($this->sourceFile);
        }
        parent::tearDown();
    }

    private function seedSourceUser(string $email, string $verifier): void
    {
        DB::connection('laraslice_source')->table('users')->insert([
            'email' => $email,
            'name' => 'Imported '.$email,
            'password' => $verifier,
        ]);
    }

    private function importUsers(): array
    {
        $result = (new SliceDataPortService)->importTables(['users'], 'laraslice_source');

        return $result['results']['users'];
    }

    private function attemptLogin(string $email, string $password): User
    {
        $request = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);

        return app(LoginAttemptService::class)->verify($email, $password, $request);
    }

    public function test_floor_meeting_bcrypt_imports_normally(): void
    {
        $hash = password_hash('secret-123', PASSWORD_BCRYPT, ['cost' => 12]);
        $this->seedSourceUser('floor@example.test', $hash);

        $result = $this->importUsers();

        $this->assertSame('merged', $result['status']);
        $this->assertSame(1, $result['rows']);
        $this->assertSame(0, $result['quarantined_verifiers']);
        $this->assertSame([], $result['refused_verifiers']);

        $stored = DB::table('users')->where('email', 'floor@example.test')->value('password');
        $this->assertSame($hash, $stored);
        $this->assertTrue(Hash::check('secret-123', $stored));
        $this->assertSame(0, DB::table('laraslice_quarantined_verifiers')->count());
    }

    public function test_below_floor_bcrypt_is_quarantined_when_accept_listed(): void
    {
        Config::set('laraslice.porting.hash_floor.sources.default.accept', ['bcrypt']);
        // Cost 10 meets the registry minimum but is below the Auth-declared floor of 12.
        $hash = password_hash('secret-123', PASSWORD_BCRYPT, ['cost' => 10]);
        $this->seedSourceUser('legacy@example.test', $hash);

        $result = $this->importUsers();

        $this->assertSame(1, $result['rows']);
        $this->assertSame(1, $result['quarantined_verifiers']);
        $this->assertSame([], $result['refused_verifiers']);

        $user = DB::table('users')->where('email', 'legacy@example.test')->first();
        $this->assertSame(HashFloor::UNUSABLE_PASSWORD, $user->password);
        $this->assertFalse(Hash::check('secret-123', $user->password));

        $row = DB::table('laraslice_quarantined_verifiers')->where('user_id', $user->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($hash, $row->verifier);
        $this->assertSame('bcrypt', $row->algorithm);
        $this->assertSame('default', $row->source);
    }

    public function test_md5_is_refused_and_counted_when_not_accept_listed(): void
    {
        $this->seedSourceUser('refused@example.test', md5('secret-123'));

        $result = $this->importUsers();

        $this->assertSame(1, $result['rows']);
        $this->assertSame(0, $result['quarantined_verifiers']);
        $this->assertSame(['default' => 1], $result['refused_verifiers']);

        $user = DB::table('users')->where('email', 'refused@example.test')->first();
        $this->assertSame(HashFloor::UNUSABLE_PASSWORD, $user->password);
        $this->assertSame(0, DB::table('laraslice_quarantined_verifiers')->count());
    }

    public function test_quarantined_md5_login_upgrades_credential_at_floor(): void
    {
        Config::set('laraslice.porting.hash_floor.sources.default.accept', ['md5']);
        $this->seedSourceUser('upgrade@example.test', md5('legacy-pass'));
        $this->importUsers();
        $this->assertSame(1, DB::table('laraslice_quarantined_verifiers')->count());

        $user = $this->attemptLogin('upgrade@example.test', 'legacy-pass');

        $this->assertSame('upgrade@example.test', $user->email);
        $stored = DB::table('users')->where('email', 'upgrade@example.test')->value('password');
        $this->assertTrue(Hash::check('legacy-pass', $stored));
        $this->assertTrue(HashFloor::judge($stored)['meets_floor'], 'Upgraded verifier must meet the floor: '.$stored);
        $this->assertSame(0, DB::table('laraslice_quarantined_verifiers')->count());
    }

    public function test_quarantined_wrong_password_fails_generically_and_keeps_quarantine(): void
    {
        $user = $this->makeUser(['email' => 'wrongpass@example.test']);
        DB::table('users')->where('id', $user->id)->update(['password' => HashFloor::UNUSABLE_PASSWORD]);
        DB::table('laraslice_quarantined_verifiers')->insert([
            'user_id' => $user->id,
            'verifier' => md5('legacy-pass'),
            'algorithm' => 'md5',
            'source' => 'default',
            'sunset_at' => null,
            'created_at' => now(),
        ]);

        try {
            $this->attemptLogin('wrongpass@example.test', 'not-the-password');
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame([LoginAttemptService::GENERIC_ERROR], $e->errors()['email']);
        }

        $this->assertSame(1, DB::table('laraslice_quarantined_verifiers')->count());
        $this->assertSame(HashFloor::UNUSABLE_PASSWORD, DB::table('users')->where('id', $user->id)->value('password'));
    }

    public function test_sunset_passed_quarantine_never_verifies(): void
    {
        Config::set('laraslice.porting.hash_floor.sources.default.accept', ['md5']);
        Config::set('laraslice.porting.hash_floor.sources.default.sunset', now()->subDay()->toDateTimeString());
        $this->seedSourceUser('sunset@example.test', md5('legacy-pass'));
        $this->importUsers();
        $this->assertSame(1, DB::table('laraslice_quarantined_verifiers')->count());

        try {
            $this->attemptLogin('sunset@example.test', 'legacy-pass');
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame([LoginAttemptService::GENERIC_ERROR], $e->errors()['email']);
        }

        // No upgrade happened: quarantine row and locked password untouched.
        $this->assertSame(1, DB::table('laraslice_quarantined_verifiers')->count());
        $this->assertSame(
            HashFloor::UNUSABLE_PASSWORD,
            DB::table('users')->where('email', 'sunset@example.test')->value('password')
        );
    }

    public function test_floor_evaluator_judgements(): void
    {
        // argon2id: OWASP configuration (m=19456, t=2, p=1) meets; weak params do not.
        $this->assertTrue(HashFloor::judge('$argon2id$v=19$m=19456,t=2,p=1$c2FsdA$aGFzaA')['meets_floor']);
        $weak = HashFloor::judge('$argon2id$v=19$m=1024,t=1,p=1$c2FsdA$aGFzaA');
        $this->assertTrue($weak['accepted']);
        $this->assertFalse($weak['meets_floor']);

        // argon2i is outside the registry 1.0.0 accepted set.
        $this->assertFalse(HashFloor::judge('$argon2i$v=19$m=65536,t=4,p=1$c2FsdA$aGFzaA')['accepted']);

        // bcrypt: 12 meets (Auth-declared floor), 10 does not despite the registry minimum of 10.
        $this->assertTrue(HashFloor::judge(password_hash('x', PASSWORD_BCRYPT, ['cost' => 12]))['meets_floor']);
        $this->assertFalse(HashFloor::judge(password_hash('x', PASSWORD_BCRYPT, ['cost' => 10]))['meets_floor']);

        // pbkdf2 (Django format): 600k sha256 meets; 1000 does not.
        $salt = 'somesalt';
        $hash = base64_encode(hash_pbkdf2('sha256', 'x', $salt, 600000, 32, true));
        $this->assertTrue(HashFloor::judge("pbkdf2_sha256\$600000\${$salt}\${$hash}")['meets_floor']);
        $this->assertFalse(HashFloor::judge("pbkdf2_sha256\$1000\${$salt}\${$hash}")['meets_floor']);

        // scrypt PHC at the top OWASP configuration meets.
        $this->assertTrue(HashFloor::judge('$scrypt$ln=17,r=8,p=1$c2FsdA$aGFzaA')['meets_floor']);
        $this->assertFalse(HashFloor::judge('$scrypt$ln=10,r=8,p=1$c2FsdA$aGFzaA')['meets_floor']);

        // Outside the accepted set.
        foreach ([md5('x'), sha1('x'), hash('sha256', 'x'), '$5$rounds=5000$salt$hash', 'hunter2', '$argon2x$v=1$m=1,t=1,p=1$a$b'] as $verifier) {
            $judgement = HashFloor::judge($verifier);
            $this->assertFalse($judgement['accepted'], $verifier);
            $this->assertFalse($judgement['meets_floor'], $verifier);
        }
        $this->assertSame('sha256-crypt', HashFloor::identify('$5$rounds=5000$salt$hash')['algorithm']);
        $this->assertSame('plain', HashFloor::identify('hunter2')['algorithm']);
    }
}
