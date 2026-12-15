<?php

/**
 * SettingsBridge — the Settings slice of the LaraSlice
 * conformance bridge: a faithful PHP port of run_settings in
 * the standard's reference runtime (reference_runtime.py).
 * Rows live in the bridge_settings SQL table (whole-row JSON,
 * keyed by the composite scope/key string); secret refs live
 * in the meta store — secret MATERIAL is never persisted by
 * this bridge, exactly as the oracle keeps it out of its rows.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class SettingsBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    private array $catalogue = [];

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $givenObj = $vectorObj->given ?? new stdClass;
        $clock = new BridgeClock(is_array($given) ? $given : []);

        // Catalogue and seeded rows are built from the OBJECT
        // form: a json-typed value must keep {} distinct from []
        // through storage, resolution and reporting.
        $this->catalogue = [];
        $catObj = isset($givenObj->catalogue) && is_array($givenObj->catalogue) ? $givenObj->catalogue : [];
        foreach ($catObj as $cObj) {
            $map = BridgeCommon::mapOf(BridgeCommon::assocify(BridgeCommon::fromObjectForm($cObj)));
            $this->catalogue[$map['key']] = $map;
        }

        $rows = [];
        $rowsObj = isset($givenObj->rows) && is_array($givenObj->rows) ? $givenObj->rows : [];
        foreach ($rowsObj as $rowObj) {
            $src = BridgeCommon::mapOf(BridgeCommon::assocify(BridgeCommon::fromObjectForm($rowObj)));
            $r = ['revision' => 1, 'deleted_at' => null];
            foreach ($src as $k => $v) {
                $r[$k] = $v;
            }
            $ck = self::ck((string) $r['scope_kind'], (string) $r['scope_key'], (string) $r['key']);
            $r['ck'] = $ck;
            $rows[$ck] = $r;
        }
        $this->world = ['rows' => $rows, 'secrets' => [], 'row_order' => array_keys($rows)];
        $this->world = ($this->persist)($this->world);

        $result = [];
        $writes = 0;
        $firstError = null;
        $getResults = [];       // [pid, res, afterDeleteForPid]
        $deletedFor = [];
        $anchor = null;
        $anchorSet = false;
        $allStepResults = [];
        $secretMaterial = [];

        $noteError = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };

        $steps = $given['steps'] ?? [];
        $stepsObj = isset($givenObj->steps) && is_array($givenObj->steps) ? $givenObj->steps : [];
        foreach ($steps as $i => $step) {
            $stepObj = $stepsObj[$i] ?? new stdClass;
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            if ($op === 'get') {
                $key = $step['setting'] ?? null;
                $pid = $step['principal'] ?? null;
                if (! $anchorSet) {
                    $anchor = $pid;
                    $anchorSet = $pid !== null;
                }
                $cat = $key !== null ? ($this->catalogue[$key] ?? null) : null;
                if ($cat === null || ! empty($cat['secret'])) {
                    $err = BridgeCommon::validation('settings.undeclared_key', 'That setting is not declared.');
                    $noteError($err);
                    $res = ['error' => $err];
                } else {
                    $res = $this->resolve($pid, (string) $key);
                }
                $getResults[] = [$pid, $res, in_array($pid, $deletedFor, true)];
                $allStepResults[] = $res;
                $result['ordinary_get'] = $res;
            } elseif ($op === 'set') {
                $key = $step['setting'] ?? null;
                $cat = $key !== null ? ($this->catalogue[$key] ?? null) : null;
                $scopeKind = $step['scope'] ?? 'system';
                $scopeKey = $scopeKind === 'system' ? '' : self::pyStr($step['principal'] ?? null);
                if ($cat === null) {
                    $err = BridgeCommon::validation('settings.undeclared_key', 'That setting is not declared.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                if (! empty($cat['secret'])) {
                    $err = BridgeCommon::validation('settings.secret_requires_secret_write', 'That key holds a secret; write it as a secret.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $rawValue = property_exists($stepObj, 'value')
                    ? BridgeCommon::assocify(BridgeCommon::fromObjectForm($stepObj->value))
                    : null;
                if (self::typed($rawValue, $cat['value_type'] ?? null) === null) {
                    $err = BridgeCommon::validation('settings.type_mismatch', 'The value does not match the declared type.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $ck = self::ck((string) $scopeKind, $scopeKey, (string) $key);
                $rowsNow = &$this->world['rows'];
                if (isset($rowsNow[$ck]) && ($rowsNow[$ck]['deleted_at'] ?? null) !== null) {
                    $err = BridgeCommon::conflict('settings.deleted_row', 'That setting row is deleted; restore it first.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    unset($rowsNow);
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                if (isset($rowsNow[$ck])) {
                    $rowsNow[$ck]['value'] = $rawValue;
                    $rowsNow[$ck]['revision'] = (int) BridgeCommon::num($rowsNow[$ck]['revision'] ?? 1) + 1;
                } else {
                    $rowsNow[$ck] = [
                        'key' => $key,
                        'scope_kind' => $scopeKind,
                        'scope_key' => $scopeKey,
                        'value' => $rawValue,
                        'value_type' => $cat['value_type'] ?? null,
                        'revision' => 1,
                        'deleted_at' => null,
                        'ck' => $ck,
                    ];
                    $this->world['row_order'][] = $ck;
                }
                $storedRow = $rowsNow[$ck];
                unset($rowsNow);
                $writes++;
                $allStepResults[] = ['stored' => $storedRow];
            } elseif ($op === 'deleteSetting') {
                $pid = $step['principal'] ?? null;
                $key = $step['setting'] ?? null;
                $ck = self::ck('principal', self::pyStr($pid), (string) $key);
                if (isset($this->world['rows'][$ck])) {
                    $this->world['rows'][$ck]['deleted_at'] = $now;
                    $writes++;
                }
                $deletedFor[] = $pid;
                $allStepResults[] = ['deleted' => true];
            } elseif ($op === 'setSecret') {
                $key = $step['secret'] ?? null;
                $scopeKind = $step['scope'] ?? 'system';
                if ($key === null || ! isset($this->catalogue[$key])) {
                    $err = BridgeCommon::validation('settings.undeclared_key', 'That setting is not declared.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $skey = $scopeKind."\0".$key;
                $prev = $this->world['secrets'][$skey] ?? null;
                $this->world['secrets'][$skey] = [
                    'secret_ref' => 'secret:'.$scopeKind.':'.$key,
                    'created_at' => $prev !== null ? $prev['created_at'] : $now,
                    'created_by' => $prev !== null ? $prev['created_by'] : ($step['actor'] ?? null),
                    'updated_at' => $now,
                    'updated_by' => $step['actor'] ?? null,
                    'revision' => $prev !== null ? (int) BridgeCommon::num($prev['revision']) + 1 : 1,
                ];
                $secretMaterial[] = $step['value'] ?? null;
                $writes++;
                $allStepResults[] = ['stored' => true];
            } elseif ($op === 'listSettings') {
                $scopeKind = $step['scope'] ?? 'system';
                $filtPresent = property_exists($stepObj, 'filter');
                $filtIsObj = ! $filtPresent || $stepObj->filter instanceof stdClass;
                $filt = $step['filter'] ?? [];
                if (! $filtIsObj || ! is_array($filt)) {
                    $err = BridgeCommon::validation('settings.invalid_input', 'That filter is not valid for this list.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $undeclared = false;
                foreach (array_keys($filt) as $fk) {
                    if ($fk !== 'key') {
                        $undeclared = true;
                        break;
                    }
                }
                if ($undeclared) {
                    $err = BridgeCommon::validation('settings.undeclared_filter', 'That filter field is not declared for this list.');
                    $noteError($err);
                    $allStepResults[] = ['error' => $err];
                    $this->world = ($this->persist)($this->world);

                    continue;
                }
                $keySet = [];
                foreach ($this->world['rows'] as $r) {
                    if (($r['scope_kind'] ?? null) === $scopeKind && ($r['deleted_at'] ?? null) === null) {
                        $keySet[(string) $r['key']] = true;
                    }
                }
                $allKeys = array_keys($keySet);
                sort($allKeys, SORT_STRING);
                if (array_key_exists('key', $filt)) {
                    $allKeys = array_values(array_filter($allKeys, fn ($k) => $k === $filt['key']));
                }
                $total = count($allKeys);
                $page = (int) BridgeCommon::num($step['page'] ?? 1);
                $size = min((int) BridgeCommon::num($step['pageSize'] ?? 100), 100);
                $keys = array_slice($allKeys, ($page - 1) * $size, $size);
                $res = ['keys' => $keys, 'reported_total' => $total];
                $allStepResults[] = $res;
                $result['list_result'] = $res;
                $result['_list_keys'] = $keys;
            } elseif ($op === 'secretExists') {
                $key = $step['secret'] ?? null;
                $scopeKind = $step['scope'] ?? 'system';
                $res = ['exists' => isset($this->world['secrets'][$scopeKind."\0".$key])];
                $result['existence_check'] = $res;
                $allStepResults[] = $res;
            } else {
                throw new \RuntimeException('unknown settings op: '.json_encode($op));
            }
            $this->world = ($this->persist)($this->world);
        }

        if (count($steps) === 1 && $getResults !== []) {
            $result['read'] = $getResults[0][1];
        }
        foreach ($getResults as [$pid, $res, $afterDel]) {
            if ($afterDel && $pid === $anchor) {
                if (! array_key_exists('after_delete_principal_row', $result)) {
                    $result['after_delete_principal_row'] = $res;
                }
            } elseif ($pid === $anchor) {
                $name = 'for_principal_'.self::pyStr($pid);
                if (! array_key_exists($name, $result)) {
                    $result[$name] = $res;
                }
            } else {
                if (! array_key_exists('for_other_principal', $result)) {
                    $result['for_other_principal'] = $res;
                }
            }
        }
        // The oracle's dict order is insertion order; the SQL
        // reload sorts by key, so the recorded row_order rules.
        foreach ($this->world['row_order'] as $ck) {
            $row = $this->world['rows'][$ck] ?? null;
            if ($row === null) {
                continue;
            }
            $result['stored'] = ['value' => $row['value'] ?? null, 'revision' => $row['revision'] ?? 1];
        }
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }
        $result['rows_total'] = count($this->world['rows']);
        $result['writes'] = $writes;
        $listed = $result['_list_keys'] ?? [];
        unset($result['_list_keys']);
        $secretKeys = [];
        foreach ($this->catalogue as $k => $c) {
            if (! empty($c['secret'])) {
                $secretKeys[] = $k;
            }
        }
        $result['list_contains_secret_key'] = array_intersect($secretKeys, $listed) !== [];
        $blob = implode(',', array_map(fn ($r) => BridgeCommon::pyDumps($r), $allStepResults));
        $returned = false;
        foreach ($secretMaterial as $m) {
            if (BridgeCommon::pyBool($m) && is_string($m) && str_contains($blob, $m)) {
                $returned = true;
            }
        }
        $result['secret_value_returned'] = $returned;
        $result['secret_ref_returned'] = str_contains($blob, 'secret:');

        return $result;
    }

    private function resolve($principalId, string $key): array
    {
        $cat = $this->catalogue[$key];
        if ($principalId !== null) {
            $ck = self::ck('principal', self::pyStr($principalId), $key);
            $row = $this->world['rows'][$ck] ?? null;
            if ($row !== null && ($row['deleted_at'] ?? null) === null) {
                return ['value' => self::typed($row['value'] ?? null, $cat['value_type'] ?? null), 'source' => 'principal'];
            }
        }
        $ck = self::ck('system', '', $key);
        $row = $this->world['rows'][$ck] ?? null;
        if ($row !== null && ($row['deleted_at'] ?? null) === null) {
            return ['value' => self::typed($row['value'] ?? null, $cat['value_type'] ?? null), 'source' => 'system'];
        }

        return ['value' => $cat['default'] ?? null, 'source' => 'default'];
    }

    /** The oracle's _typed: coerce a stored value to the
     * declared type; null is the mismatch sentinel. */
    private static function typed($value, $valueType)
    {
        if ($valueType === 'number') {
            if (is_bool($value)) {
                return null;
            }
            if (is_int($value) || is_float($value)) {
                $f = (float) $value;
            } elseif (is_string($value) && is_numeric($value)) {
                $f = (float) $value;
            } else {
                return null;
            }

            return floor($f) === $f ? (int) $f : $f;
        }
        if ($valueType === 'boolean') {
            return is_bool($value) ? $value : null;
        }
        if ($valueType === 'json') {
            if ($value instanceof JObj || is_array($value)) {
                return $value;
            }
            if (is_string($value)) {
                $parsedObj = json_decode($value);
                if ($parsedObj instanceof stdClass || is_array($parsedObj)) {
                    return BridgeCommon::fromObjectForm($parsedObj);
                }

                return null;
            }

            return null;
        }

        return $value;
    }

    private static function ck(string $scopeKind, string $scopeKey, string $key): string
    {
        return json_encode([$scopeKind, $scopeKey, $key]);
    }

    private static function pyStr($v): string
    {
        if ($v === null) {
            return 'None';
        }
        if (is_bool($v)) {
            return $v ? 'True' : 'False';
        }

        return (string) $v;
    }
}
