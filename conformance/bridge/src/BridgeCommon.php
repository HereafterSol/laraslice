<?php
/**
 * BridgeCommon — shared machinery for the LaraSlice conformance
 * bridge (see ../README.md): a PHP port of the common helpers of
 * the standard's reference runtime (tools/vector-runner/
 * reference_runtime.py in the SliceContract tree), mirroring the
 * verified TypeScript port (suite-common.ts / canon.ts in the
 * slicecontract-ts runtime). The Python runtime is the semantic
 * oracle; every helper here mirrors its behaviour, including the
 * places where Python and a host language disagree by default
 * (int vs float, dict truthiness, json.dumps escaping).
 *
 * PHP notes: json_decode distinguishes int from float natively
 * (1 -> int, 1.0 -> float), which is exactly the distinction the
 * standard's semantics depend on; assoc arrays preserve
 * insertion order like Python dicts.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use Normalizer;

final class BridgeCommon
{
    public const EPOCH = 1767225600000;
    public const DAY_MS = 86400000;

    /** Deep equality with Python semantics for the value shapes
     * in play: canonical-JSON comparison (1.0 equals 1, as in
     * Python; key order irrelevant, as in Python). */
    public static function deepEqual($a, $b): bool
    {
        return self::canonJson($a) === self::canonJson($b);
    }

    /** Unwrap a JSON number: int/float -> float value, anything
     * else -> NAN (Python would raise; call sites guard). */
    public static function num($v): float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        return NAN;
    }

    /** The oracle's `num(x) || 0` idiom from the TypeScript
     * port: JS treats NaN as falsy, PHP does NOT — an explicit
     * NaN check is required or sort keys poison silently. */
    public static function numOr0($v): float
    {
        $n = self::num($v);
        return is_nan($n) ? 0.0 : $n;
    }

    /** Python isinstance(v, int) and not isinstance(v, bool):
     * PHP's is_int is exactly that after json_decode. */
    public static function isIntVal($v): bool
    {
        return is_int($v);
    }

    /** Python truthiness: empty dict/list/string are falsy. */
    public static function pyBool($v): bool
    {
        if ($v === null || $v === false) {
            return false;
        }
        if (is_int($v) || is_float($v)) {
            return $v != 0;
        }
        if (is_string($v)) {
            return $v !== '';
        }
        if (is_array($v)) {
            return count($v) > 0;
        }
        return true;
    }

    public static function norm($key)
    {
        return is_string($key) ? mb_strtolower(trim($key)) : $key;
    }

    /** STANDARD §7.5 NFC normalisation. */
    public static function nfc($value)
    {
        if (!is_string($value)) {
            return $value;
        }
        $out = Normalizer::normalize($value, Normalizer::FORM_C);
        return $out === false ? $value : $out;
    }

    public static function envelope(string $code, string $category, string $message): array
    {
        return ['code' => $code, 'category' => $category, 'message' => $message];
    }

    public static function conflict(string $code, string $message): array
    {
        return self::envelope($code, 'conflict', $message);
    }

    public static function validation(string $code, string $message): array
    {
        return self::envelope($code, 'validation', $message);
    }

    /** Ids are seeded from a per-table high-water mark. */
    public static function nextId(array $rows): int
    {
        $max = 0;
        foreach ($rows as $r) {
            $id = (int) self::num($r['id'] ?? null);
            if ($id > $max) {
                $max = $id;
            }
        }
        return $max + 1;
    }

    /** Convert an object-form (stdClass) decode into the
     * bridge's value form, recursively: a JSON object becomes a
     * JObj ({} stays an object, {"0": x} stays an object), a
     * JSON array stays a list. The assoc decode collapses these
     * distinctions, and the C4 fingerprint is defined over them
     * (A-V34: scopes [] vs {}; A-V35: ["read"] vs {"0":"read"}). */
    public static function fromObjectForm($v)
    {
        if ($v instanceof \stdClass) {
            $map = [];
            foreach (get_object_vars($v) as $k => $val) {
                $map[$k] = self::fromObjectForm($val);
            }
            return new JObj($map);
        }
        if (is_array($v)) {
            return array_map(fn ($x) => self::fromObjectForm($x), $v);
        }
        return $v;
    }

    // ------------------------------------------------- C4 idempotency

    private const IDEM_FINGERPRINT_TEST_KEY = 'trislice-idem-fingerprint-test-key-v1';

    public static function validIdemKey($key): bool
    {
        return is_string($key) && preg_match('/\A[A-Za-z0-9._-]{1,128}\z/', $key) === 1;
    }

    /** C4 rule 5 / P-CON-4: an expected revision must be a JSON
     * integer — a float is not an integer even when integral. */
    public static function validExpectedRevision($v): bool
    {
        return self::isIntVal($v);
    }

    /** The C4 rule 1 namespace: (scope, principal, operation,
     * key), stringified into one stable map key. */
    public static function idemKey($scope, $principal, $operation, $key): string
    {
        return json_encode([
            self::pyStr($scope), self::pyStr($principal),
            self::pyStr($operation), self::pyStr($key),
        ]);
    }

    private static function pyStr($v): string
    {
        if (is_string($v)) {
            return $v;
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            return self::pyFloatRepr($v);
        }
        if ($v === true) {
            return 'True';
        }
        if ($v === false) {
            return 'False';
        }
        if ($v === null) {
            return 'None';
        }
        return (string) $v;
    }

    /** The C4 rule 1 body fingerprint: RFC 8785 canonical JSON;
     * for a secret-bearing body a salted verifier (HMAC-SHA256
     * under the published TEST key), never a bare hash of a
     * secret. */
    public static function bodyFingerprint($body, bool $secretBearing): string
    {
        $canon = self::canonJson($body);
        if ($secretBearing) {
            return hash_hmac('sha256', $canon, self::IDEM_FINGERPRINT_TEST_KEY);
        }
        return hash('sha256', $canon);
    }

    // ------------------------------------------------- C1 actor forms

    public static function validSystemName($name): bool
    {
        return is_string($name) && preg_match('/\A[a-z][a-z0-9_-]*\z/', $name) === 1;
    }

    public static function validPrincipalToken($token): bool
    {
        return is_string($token)
            && (preg_match('/\A[0-9]+\z/', $token) === 1
                || preg_match('/\A[a-z][a-z0-9_-]*\z/', $token) === 1);
    }

    /** C1 rule 7, syntactic half (the oracle's _valid_actor_form). */
    public static function validActorForm($actor): bool
    {
        if ($actor === 'anonymous') {
            return true;
        }
        if (is_string($actor) && str_starts_with($actor, 'system:')) {
            return self::validSystemName(substr($actor, 7));
        }
        if (is_string($actor) && str_starts_with($actor, 'principal:')) {
            return self::validPrincipalToken(substr($actor, 10));
        }
        return false;
    }

    // ------------------------------------- Python json.dumps (sorted)

    /** Python repr() of a float, for the shapes fixtures carry:
     * integral floats render with a trailing ".0", exponents are
     * signed and padded to two digits. (PHP's json_encode with
     * serialize_precision=-1 gives the same shortest round-trip
     * digits; the exponent threshold band 1e15-1e16 differs from
     * Python's, as in the TypeScript port — values in that band
     * do not occur in the suite's serialised shapes.) */
    public static function pyFloatRepr(float $v): string
    {
        if ($v === 0.0) {
            return str_starts_with((string) $v, '-') || (json_encode($v) !== false && str_contains((string) json_encode($v), '-'))
                ? '-0.0' : '0.0';
        }
        $s = (string) json_encode($v);
        if (str_contains($s, 'e') || str_contains($s, 'E')) {
            [$m, $e] = preg_split('/[eE]/', $s);
            $ev = (int) $e;
            if (str_ends_with($m, '.0')) {
                $m = substr($m, 0, -2);
            }
            return $m . 'e' . ($ev < 0 ? '-' : '+') . str_pad((string) abs($ev), 2, '0', STR_PAD_LEFT);
        }
        return str_contains($s, '.') ? $s : $s . '.0';
    }

    private const PY_SHORT_ESCAPES = [
        0x08 => '\\b',
        0x09 => '\\t',
        0x0a => '\\n',
        0x0c => '\\f',
        0x0d => '\\r',
    ];

    /** Code points of a UTF-8 string, as [cp, utf8bytes] pairs. */
    private static function codePoints(string $s): array
    {
        $out = [];
        $len = mb_strlen($s, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($s, $i, 1, 'UTF-8');
            $out[] = [mb_ord($ch, 'UTF-8'), $ch];
        }
        return $out;
    }

    /** Python json.dumps string escaping with ensure_ascii=True:
     * only [space..~] survive literally; everything else is a
     * short escape or \uXXXX per UTF-16 code unit (non-BMP
     * characters therefore appear as surrogate pairs, exactly
     * as Python emits them). */
    public static function pyEscapeString(string $s): string
    {
        $out = '"';
        foreach (self::codePoints($s) as [$cp, $ch]) {
            if ($ch === '"') {
                $out .= '\\"';
            } elseif ($ch === '\\') {
                $out .= '\\\\';
            } elseif (isset(self::PY_SHORT_ESCAPES[$cp])) {
                $out .= self::PY_SHORT_ESCAPES[$cp];
            } elseif ($cp < 0x20 || $cp >= 0x7f) {
                if ($cp > 0xffff) {
                    $v = $cp - 0x10000;
                    $out .= '\\u' . str_pad(dechex(0xd800 + ($v >> 10)), 4, '0', STR_PAD_LEFT);
                    $out .= '\\u' . str_pad(dechex(0xdc00 + ($v & 0x3ff)), 4, '0', STR_PAD_LEFT);
                } else {
                    $out .= '\\u' . str_pad(dechex($cp), 4, '0', STR_PAD_LEFT);
                }
            } else {
                $out .= $ch;
            }
        }
        return $out . '"';
    }

    /** Python json.dumps(value, sort_keys=True,
     * separators=(",", ":")) — the serialisation the cursor
     * MAC/payload, the §7.12 chain recipe and the export
     * checksum use in the oracle. NOT the fingerprint
     * serialisation (that is RFC 8785, canonJson). */
    public static function pyDumps($v): string
    {
        if ($v === null) {
            return 'null';
        }
        if ($v === true) {
            return 'true';
        }
        if ($v === false) {
            return 'false';
        }
        if (is_float($v)) {
            return self::pyFloatRepr($v);
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_string($v)) {
            return self::pyEscapeString($v);
        }
        if ($v instanceof JObj) {
            return self::dumpsObject($v->map, fn ($x) => self::pyDumps($x), true);
        }
        if (is_array($v)) {
            if (array_is_list($v)) {
                return '[' . implode(',', array_map(fn ($x) => self::pyDumps($x), $v)) . ']';
            }
            return self::dumpsObject($v, fn ($x) => self::pyDumps($x), true);
        }
        throw new \RuntimeException('pyDumps: unencodable value');
    }

    // ------------------------------------------------- RFC 8785 canon

    /** JCS string escaping: only '"', '\\' and U+0000-U+001F are
     * escaped; every other character is emitted literally (the
     * canonical form is the UTF-8 encoding of the result). A
     * byte-wise pass is exact here: the escapable characters are
     * all single-byte in UTF-8. */
    public static function escapeJsonStringJcs(string $value): string
    {
        $out = '"';
        $n = strlen($value);
        for ($i = 0; $i < $n; $i++) {
            $byte = ord($value[$i]);
            $ch = $value[$i];
            if ($ch === '"') {
                $out .= '\\"';
            } elseif ($ch === '\\') {
                $out .= '\\\\';
            } elseif ($byte === 0x08) {
                $out .= '\\b';
            } elseif ($byte === 0x09) {
                $out .= '\\t';
            } elseif ($byte === 0x0a) {
                $out .= '\\n';
            } elseif ($byte === 0x0c) {
                $out .= '\\f';
            } elseif ($byte === 0x0d) {
                $out .= '\\r';
            } elseif ($byte < 0x20) {
                $out .= '\\u' . str_pad(dechex($byte), 4, '0', STR_PAD_LEFT);
            } else {
                $out .= $ch;
            }
        }
        return $out . '"';
    }

    /** ECMAScript Number::toString (RFC 8785 §3.2.2.3). */
    public static function esNumber($v): string
    {
        if (is_int($v)) {
            return (string) $v;
        }
        $f = (float) $v;
        if ($f === 0.0) {
            return '0';
        }
        if (!is_finite($f)) {
            throw new \RuntimeException('canonJson: non-finite number');
        }
        if (floor($f) === $f && abs($f) < 1e21) {
            // Integral float below the exponent threshold prints
            // as a plain integer in ECMAScript.
            return (string) (int) $f;
        }
        $s = (string) json_encode($f);
        if (str_contains($s, 'e') || str_contains($s, 'E')) {
            [$m, $e] = preg_split('/[eE]/', $s);
            $ev = (int) $e;
            if (str_ends_with($m, '.0')) {
                $m = substr($m, 0, -2);
            }
            return $m . 'e' . ($ev < 0 ? '-' : '+') . abs($ev);
        }
        if (str_ends_with($s, '.0')) {
            $s = substr($s, 0, -2);
        }
        return $s;
    }

    /** TRUE RFC 8785 (JCS) canonical JSON — see canon.ts in the
     * TypeScript runtime for the normative discussion. Object
     * keys sort by UTF-16 code units; PHP's byte-wise string
     * sort agrees for all keys below U+10000 that are not in the
     * surrogate band, which covers the suite's key shapes. */
    public static function canonJson($value): string
    {
        if ($value === null) {
            return 'null';
        }
        if ($value === true) {
            return 'true';
        }
        if ($value === false) {
            return 'false';
        }
        if (is_string($value)) {
            return self::escapeJsonStringJcs($value);
        }
        if (is_int($value) || is_float($value)) {
            return self::esNumber($value);
        }
        if ($value instanceof JObj) {
            return self::dumpsObject($value->map, fn ($x) => self::canonJson($x), false);
        }
        if (is_array($value)) {
            if (array_is_list($value)) {
                return '[' . implode(',', array_map(fn ($x) => self::canonJson($x), $value)) . ']';
            }
            return self::dumpsObject($value, fn ($x) => self::canonJson($x), false);
        }
        throw new \RuntimeException('canonJson: unencodable value');
    }

    /** Serialise a string-keyed map as a JSON object with
     * sorted keys. $pyStyle selects pyEscapeString (pyDumps) or
     * the JCS escaper (canonJson) for keys. */
    private static function dumpsObject(array $map, callable $encodeValue, bool $pyStyle): string
    {
        $keys = array_keys($map);
        sort($keys, SORT_STRING);
        $parts = [];
        foreach ($keys as $k) {
            $keyStr = $pyStyle
                ? self::pyEscapeString((string) $k)
                : self::escapeJsonStringJcs((string) $k);
            $parts[] = $keyStr . ':' . $encodeValue($map[$k]);
        }
        return '{' . implode(',', $parts) . '}';
    }

    // ---------------------------------------------------- §7.1 cursors

    public const CURSOR_TEST_KEY = 'trislice-cursor-test-key-v1';

    private static function cursorMac(string $sliceTag, $filt, array $lastKey, $iat, array $ctx): string
    {
        $canon = self::pyDumps([
            'd' => $ctx['direction'] ?? 'asc',
            'f' => $filt,
            'iat' => $iat,
            'k' => [$lastKey[0], $lastKey[1]],
            'l' => $ctx['listHandle'] ?? 'listPrincipals',
            's' => $ctx['sortField'] ?? 'created_at',
            'sc' => $ctx['scope'] ?? null,
            't' => $sliceTag,
        ]);
        return substr(hash_hmac('sha256', $canon, self::CURSOR_TEST_KEY), 0, 32);
    }

    public static function mintCursor(string $sliceTag, $filt, array $lastKey, $now, array $ctx = []): string
    {
        $payload = [
            'bind' => self::cursorMac($sliceTag, $filt, $lastKey, $now, $ctx),
            'iat' => $now,
            'k' => [$lastKey[0], $lastKey[1]],
            'v' => 2,
        ];
        return rtrim(strtr(base64_encode(self::pyDumps($payload)), '+/', '-_'), '=');
    }

    /** Return the payload, or null if the token is not a valid
     * cursor for this list (undecodable, wrong shape, or MAC
     * mismatch). */
    public static function parseCursor(string $sliceTag, $filt, $token, array $ctx = []): ?array
    {
        if (!is_string($token) || $token === '') {
            return null;
        }
        $raw = base64_decode(strtr($token, '-_', '+/'), true);
        if ($raw === false) {
            return null;
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload) || array_is_list($payload)) {
            return null;
        }
        if (self::num($payload['v'] ?? null) !== 2.0) {
            return null;
        }
        $k = $payload['k'] ?? null;
        if (!is_array($k) || !array_is_list($k) || count($k) !== 2
            || !self::isIntVal($k[0]) || !self::isIntVal($k[1])) {
            return null;
        }
        if (!self::isIntVal($payload['iat'] ?? null)) {
            return null;
        }
        if (($payload['bind'] ?? null) !== self::cursorMac($sliceTag, $filt, [$k[0], $k[1]], $payload['iat'], $ctx)) {
            return null;
        }
        return $payload;
    }

    // ------------------------------------------------------- retention

    /** Parse a declared retention like '... anonymised_at + 30
     * days' or 'older than 30 days'. */
    public static function retentionDays($declaration): ?int
    {
        if (!is_string($declaration) || $declaration === '') {
            return null;
        }
        if (preg_match('/\+\s*(\d+)\s*days/', $declaration, $m) === 1) {
            return (int) $m[1];
        }
        if (preg_match('/older than\s*(\d+)\s*days/', $declaration, $m) === 1) {
            return (int) $m[1];
        }
        return null;
    }

    // ------------------------------------------ §7.12 audit chain

    public const CHAIN_TEST_KEY = 'trislice-chain-test-key-v1';

    /** Python int(v) for the shapes _entry_subject feeds it:
     * an int passes, an integral float converts, a float
     * truncates toward zero, an integer string (optional sign
     * and surrounding whitespace) converts; anything else is
     * a ValueError/TypeError there — null here. */
    public static function pyIntOrNull($v): ?int
    {
        if (is_int($v)) {
            return $v;
        }
        if (is_float($v)) {
            return (int) $v;
        }
        if (is_string($v) && preg_match('/\A\s*[+-]?\d+\s*\z/', $v) === 1) {
            return (int) trim($v);
        }
        return null;
    }

    /** The oracle's _entry_subject: the principal an audit
     * entry concerns (§7.12). */
    public static function entrySubject(array $entry): ?int
    {
        if (($entry['entity_kind'] ?? null) === 'users.principal') {
            return self::pyIntOrNull($entry['entity_id'] ?? null);
        }
        $actor = $entry['actor'] ?? '';
        if (is_string($actor) && str_starts_with($actor, 'principal:')) {
            return self::pyIntOrNull(substr($actor, 10));
        }
        return null;
    }

    /** Raw-bytes per-subject chain key (HMAC digest). */
    public static function subjectKey(int $subject): string
    {
        return hash_hmac('sha256', 'subject:' . $subject, self::CHAIN_TEST_KEY, true);
    }

    /** E11 commitment: a MAC over the entry's diffs payload,
     * keyed per-subject when the entry concerns one. */
    public static function chainCommitment(array $entry): string
    {
        $sid = self::entrySubject($entry);
        $key = $sid !== null ? self::subjectKey($sid) : self::CHAIN_TEST_KEY;
        return hash_hmac('sha256', self::pyDumps($entry['diffs'] ?? null), $key);
    }

    /** One chain link: a MAC over the entry's envelope, its
     * commitment and the previous link. */
    public static function chainLink(array $entry, string $commitment, ?string $prevLink): string
    {
        $envelope = new JObj([
            'action' => $entry['action'] ?? null,
            'at' => $entry['at'] ?? null,
            'entity_id' => $entry['entity_id'] ?? null,
            'entity_kind' => $entry['entity_kind'] ?? null,
            'id' => $entry['id'] ?? null,
            'scope' => $entry['scope'] ?? null,
        ]);
        $canon = self::pyDumps(new JObj([
            'c' => $commitment,
            'e' => $envelope,
            'p' => $prevLink,
        ]));
        return hash_hmac('sha256', $canon, self::CHAIN_TEST_KEY);
    }

    /** Convert an object-form value to the bridges' working
     * representation: non-empty JSON objects become PHP assoc
     * arrays (recursively); an EMPTY JSON object stays a JObj,
     * because an empty PHP array is a list and would serialise
     * back as [] — the one place the distinction survives.
     * Lists and scalars pass through (recursively). */
    public static function assocify($v)
    {
        if ($v instanceof JObj) {
            if ($v->map === []) {
                return $v;
            }
            $out = [];
            foreach ($v->map as $k => $val) {
                $out[$k] = self::assocify($val);
            }
            return $out;
        }
        if (is_array($v)) {
            return array_map(fn ($x) => self::assocify($x), $v);
        }
        return $v;
    }

    /** The map view of an object-like value (assoc array or
     * JObj); empty array for anything else. */
    public static function mapOf($v): array
    {
        if ($v instanceof JObj) {
            return $v->map;
        }
        return is_array($v) ? $v : [];
    }

    /** True when the value is a JSON object (assoc array with
     * any keys, or a JObj — including the empty object). A
     * non-empty list is not; an empty PHP array is the empty
     * LIST here (empty objects are JObj by construction). */
    public static function isObjLike($v): bool
    {
        if ($v instanceof JObj) {
            return true;
        }
        return is_array($v) && $v !== [] && !array_is_list($v);
    }

    /** C1 resolution against a principal map (the oracle's
     * _actor_resolves): principal:<id> resolves iff that
     * principal exists; system:<name> and anonymous by form. */
    public static function actorResolves($actor, array $principals): bool
    {
        if ($actor === 'anonymous') {
            return true;
        }
        if (is_string($actor) && str_starts_with($actor, 'system:')) {
            return self::validSystemName(substr($actor, 7));
        }
        if (is_string($actor) && str_starts_with($actor, 'principal:')) {
            $token = substr($actor, 10);
            foreach ($principals as $p) {
                if ((string) ($p['id'] ?? '') === $token) {
                    return true;
                }
            }
        }
        return false;
    }
}

/**
 * JObj — a JSON OBJECT value, kept distinct from a PHP array.
 * The assoc decode collapses {} to [], but the serialisations
 * that must match the oracle byte-for-byte (cursor MAC inputs,
 * C4 body fingerprints) treat {} and [] as different values.
 * Wrap a map in JObj wherever the source value is a JSON object
 * whose emptiness or key shape matters.
 */
final class JObj
{
    public function __construct(public array $map = [])
    {
    }
}

/** The oracle's Clock: fixed at clock_fixed_ms (default EPOCH),
 * advanced per step by at_ms. */
final class BridgeClock
{
    public $fixed;
    public $now;

    public function __construct(array $given)
    {
        // Keep the decoded type: an int instant stays an int, as
        // in Python — a float here would poison every timestamp
        // the run reports.
        $f = $given['clock_fixed_ms'] ?? null;
        $this->fixed = $f === null ? BridgeCommon::EPOCH : $f;
        $this->now = $this->fixed;
    }

    public function step(array $step)
    {
        $at = $step['at_ms'] ?? null;
        if ($at !== null) {
            $this->now = $at;
        }
        return $this->now;
    }
}
