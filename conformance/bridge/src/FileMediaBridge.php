<?php

/**
 * FileMediaBridge — the File/Media slice of the LaraSlice
 * conformance bridge: a faithful PHP port of run_filemedia in
 * the standard's reference runtime (reference_runtime.py). The
 * whole world (media records, stored-file list, principals) is
 * written through to the SQL store and reloaded after seeding
 * and after every step, so observations are computed over
 * persisted state.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class FileMediaBridge
{
    private const EXT_MIME = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'txt' => 'text/plain',
    ];

    private const DEFAULT_CONFIG = [
        'max_file_bytes' => 1000000,
        'quota_bytes' => 5000000,
        'quota_files' => 10,
        'require_scan' => false,
        'scanner_bound' => true,
    ];

    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);

        $cfg = self::DEFAULT_CONFIG;
        foreach (($given['config'] ?? []) as $k => $v) {
            $cfg[$k] = $v;
        }
        $principals = [];
        foreach (($given['principals'] ?? []) as $row) {
            $principals[$row['id']] = $row;
        }
        $actors = $given['actors'] ?? [];
        $media = [];
        foreach (($given['media'] ?? []) as $row) {
            $r = ['context_ref' => null, 'parent_id' => null, 'kind' => null, 'revision' => 1,
                'created_at' => null, 'created_by' => null, 'updated_at' => null, 'updated_by' => null];
            $media[$row['id']] = array_merge($r, $row);
        }
        $stored = $given['stored_files'] ?? null;
        if ($stored === null) {
            $stored = [];
            foreach ($media as $r) {
                $stored[] = $r['stored_path'];
            }
        }

        $mkWorld = function () use (&$media, &$stored, &$principals): array {
            return ['media' => $media, 'stored' => $stored, 'principals' => $principals];
        };
        $this->world = ($this->persist)($mkWorld());
        $sync = function () use (&$media, &$stored, &$principals, $mkWorld): void {
            $this->world = ($this->persist)($mkWorld());
            $media = $this->world['media'];
            $stored = $this->world['stored'];
            $principals = $this->world['principals'];
        };

        $writes = 0;
        $firstError = null;
        $subjectMedia = null;
        $uploadResult = null;
        $downloadResult = null;
        $previewResult = null;
        $deleteResult = null;
        $variantResult = null;
        $orphanResult = null;

        $fail = function (array $err) use (&$firstError): void {
            if ($firstError === null) {
                $firstError = $err;
            }
        };
        $privileged = function ($actor) use ($actors): bool {
            if (is_string($actor) && str_starts_with($actor, 'system:')) {
                return true;
            }

            return ! empty(($actors[$actor] ?? [])['privileged']);
        };
        $actorPrincipal = static function ($actor) {
            if (is_string($actor) && str_starts_with($actor, 'principal:')) {
                $t = substr($actor, strlen('principal:'));

                return ctype_digit($t) ? (int) $t : $t;
            }

            return null;
        };
        $checkType = static function ($inp): array {
            $filename = $inp['filename'] ?? null;
            $ext = '';
            if (is_string($filename) && str_contains($filename, '.')) {
                $ext = strtolower(substr($filename, strrpos($filename, '.') + 1));
            }
            $mime = $inp['mime'] ?? null;
            if (! isset(self::EXT_MIME[$ext]) || self::EXT_MIME[$ext] !== $mime) {
                return [null, null, BridgeCommon::validation('filemedia.disallowed_type', 'That file type is not allowed.')];
            }

            return [$ext, $mime, null];
        };
        $checkSizeQuota = function ($ownerId, $size, $quota = true) use (&$media, $cfg) {
            if (! BridgeCommon::isIntVal($size) || $size < 0) {
                return BridgeCommon::validation('filemedia.invalid_input', 'That input is not valid for this operation.');
            }
            if ($size > $cfg['max_file_bytes']) {
                return BridgeCommon::validation('filemedia.file_too_large', 'That file exceeds the maximum size.');
            }
            if (! $quota) {
                // FM-R7: variant creation is quota-exempt (FM-R4).
                return null;
            }
            // FM-R4 (0.2.0): quotas count ORIGINAL records only.
            $count = 0;
            $bytes = 0;
            foreach ($media as $r) {
                if ($r['owner_id'] === $ownerId && ($r['parent_id'] ?? null) === null) {
                    $count++;
                    $bytes += $r['size_bytes'];
                }
            }
            if ($count >= $cfg['quota_files'] || $bytes + $size > $cfg['quota_bytes']) {
                return BridgeCommon::conflict('filemedia.quota_exceeded', "That upload would exceed the owner's media quota.");
            }

            return null;
        };

        foreach (($given['steps'] ?? []) as $step) {
            $now = $clock->step($step);
            $op = $step['op'] ?? null;
            $actor = $step['actor'] ?? null;

            if ($op === 'upload' || $op === 'createVariant') {
                $isVariant = $op === 'createVariant';
                $setResult = function ($val) use (&$uploadResult, &$variantResult, $isVariant): void {
                    if ($isVariant) {
                        $variantResult = $val;
                    } else {
                        $uploadResult = $val;
                    }
                };
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $inp = $step['input'] ?? [];
                if (! is_array($inp)) {
                    $err = BridgeCommon::validation('filemedia.invalid_input', 'That input is not valid for this operation.');
                    $fail($err);
                    $setResult(['error' => $err]);
                    $sync();

                    continue;
                }
                $parent = null;
                if ($isVariant) {
                    $pid = $inp['parent'] ?? null;
                    $parent = ($pid !== null && isset($media[$pid])) ? $media[$pid] : null;
                    if ($parent === null) {
                        $err = BridgeCommon::envelope('filemedia.not_found', 'not-found', 'That media record does not exist.');
                        $fail($err);
                        $setResult(['error' => $err]);
                        $sync();

                        continue;
                    }
                    $ownerId = $parent['owner_id'];
                } else {
                    $ownerId = $inp['principal'] ?? null;
                    $target = ($ownerId !== null && isset($principals[$ownerId])) ? $principals[$ownerId] : null;
                    if ($target === null) {
                        $err = BridgeCommon::envelope('filemedia.principal_not_found', 'not-found', 'That principal does not exist.');
                        $fail($err);
                        $setResult(['error' => $err]);
                        $sync();

                        continue;
                    }
                    if (($target['status'] ?? null) !== 'active') {
                        $err = BridgeCommon::conflict('filemedia.principal_not_active', 'Media can be uploaded only for an active principal.');
                        $fail($err);
                        $setResult(['error' => $err]);
                        $sync();

                        continue;
                    }
                }
                if (! $privileged($actor) && $actorPrincipal($actor) !== $ownerId) {
                    $err = BridgeCommon::envelope('filemedia.forbidden', 'forbidden', 'That actor may not perform this operation for another principal.');
                    $fail($err);
                    $setResult(['error' => $err]);
                    $sync();

                    continue;
                }
                [$ext, $mime, $err] = $checkType($inp);
                if ($err !== null) {
                    $fail($err);
                    $setResult(['error' => $err]);
                    $sync();

                    continue;
                }
                $err = $checkSizeQuota($ownerId, $inp['size_bytes'] ?? null, ! $isVariant);
                if ($err !== null) {
                    $fail($err);
                    $setResult(['error' => $err]);
                    $sync();

                    continue;
                }
                if (BridgeCommon::pyBool($cfg['require_scan']) && ! BridgeCommon::pyBool($cfg['scanner_bound'])) {
                    $err = BridgeCommon::conflict('filemedia.scan_required', 'A virus scan is required but no scanner is bound.');
                    $fail($err);
                    $setResult(['error' => $err]);
                    $sync();

                    continue;
                }
                $mid = BridgeCommon::nextId(array_values($media));
                $path = 'media/'.$ownerId.'/'.$mid.'.'.$ext;
                $media[$mid] = ['id' => $mid, 'owner_id' => $ownerId,
                    'context_ref' => $isVariant ? ($parent['context_ref'] ?? null) : ($inp['context_ref'] ?? null),
                    'parent_id' => $isVariant ? $parent['id'] : null,
                    'kind' => $isVariant ? ($inp['kind'] ?? null) : null,
                    'original_filename' => $inp['filename'] ?? null,
                    'stored_path' => $path, 'disk' => 'local',
                    'mime_type' => $mime, 'extension' => $ext,
                    'size_bytes' => $inp['size_bytes'],
                    'width' => $inp['width'] ?? null, 'height' => $inp['height'] ?? null,
                    'checksum' => $inp['checksum'] ?? null,
                    'status' => 'ready', 'revision' => 1,
                    'created_at' => $now, 'created_by' => $actor,
                    'updated_at' => $now, 'updated_by' => $actor];
                $stored[] = $path;
                $writes++;
                $subjectMedia = $mid;
                if ($isVariant) {
                    $variantResult = ['media_id' => $mid, 'parent_id' => $parent['id']];
                } else {
                    $uploadResult = ['media_id' => $mid, 'stored_path' => $path];
                }
            } elseif ($op === 'preview') {
                // FM-R10 (0.2.0): inline preview, raster only,
                // authorisation identical to download (FM-R5).
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $mid = $step['media'] ?? null;
                $row = ($mid !== null && isset($media[$mid])) ? $media[$mid] : null;
                if ($row === null) {
                    $err = BridgeCommon::envelope('filemedia.not_found', 'not-found', 'That media record does not exist.');
                    $fail($err);
                    $previewResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $subjectMedia = $row['id'];
                if (! $privileged($actor) && $actorPrincipal($actor) !== $row['owner_id']) {
                    $err = BridgeCommon::envelope('filemedia.forbidden', 'forbidden', "That actor may not preview another principal's media.");
                    $fail($err);
                    $previewResult = ['error' => $err];
                    $sync();

                    continue;
                }
                if (! in_array($row['mime_type'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
                    $err = BridgeCommon::validation('filemedia.preview_unsupported', 'That media cannot be previewed inline.');
                    $fail($err);
                    $previewResult = ['error' => $err];
                    $sync();

                    continue;
                }
                $previewResult = ['allowed' => true, 'media_id' => $row['id'], 'inline' => true];
                $sync();
            } elseif ($op === 'download' || $op === 'delete') {
                $isDelete = $op === 'delete';
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $mid = $step['media'] ?? null;
                $row = ($mid !== null && isset($media[$mid])) ? $media[$mid] : null;
                if ($row === null) {
                    $err = BridgeCommon::envelope('filemedia.not_found', 'not-found', 'That media record does not exist.');
                    $fail($err);
                    if ($isDelete) {
                        $deleteResult = ['error' => $err];
                    } else {
                        $downloadResult = ['error' => $err];
                    }
                    $sync();

                    continue;
                }
                $subjectMedia = $row['id'];
                if (! $privileged($actor) && $actorPrincipal($actor) !== $row['owner_id']) {
                    $err = BridgeCommon::envelope('filemedia.forbidden', 'forbidden', "That actor may not access another principal's media.");
                    $fail($err);
                    if ($isDelete) {
                        $deleteResult = ['error' => $err];
                    } else {
                        $downloadResult = ['error' => $err];
                    }
                    $sync();

                    continue;
                }
                if ($isDelete) {
                    $stored = array_values(array_filter($stored, fn ($p) => $p !== $row['stored_path']));
                    unset($media[$row['id']]);
                    $writes++;
                    $deleteResult = ['deleted' => true, 'media_id' => $row['id']];
                } else {
                    $downloadResult = ['allowed' => true, 'media_id' => $row['id']];
                }
            } elseif ($op === 'detectOrphans') {
                if (! BridgeCommon::validActorForm($actor)) {
                    $fail(BridgeCommon::envelope('actor.unresolvable', 'unauthenticated', "The operation's actor cannot be resolved."));
                    $sync();

                    continue;
                }
                $paths = array_map(fn ($r) => $r['stored_path'], array_values($media));
                $orphans = [];
                foreach ($stored as $p) {
                    if (! in_array($p, $paths, true)) {
                        $orphans[] = $p;
                    }
                }
                sort($orphans, SORT_STRING);
                $missing = [];
                foreach ($media as $r) {
                    if (! in_array($r['stored_path'], $stored, true)) {
                        $missing[] = $r['id'];
                    }
                }
                sort($missing);
                $orphanResult = ['orphan_files' => $orphans, 'missing_media_ids' => $missing];
            } else {
                throw new \RuntimeException('unknown filemedia op: '.var_export($op, true));
            }
            $sync();
        }

        $result = [];
        if ($subjectMedia !== null && isset($media[$subjectMedia])) {
            $result['media'] = $media[$subjectMedia];
        }
        $sorted = $media;
        ksort($sorted);
        $result['media_list'] = array_values($sorted);
        $result['media_total'] = count($media);
        $sortedStored = $stored;
        sort($sortedStored, SORT_STRING);
        $result['stored_files'] = array_values($sortedStored);
        $result['writes'] = $writes;
        if ($uploadResult !== null) {
            $result['upload_result'] = $uploadResult;
        }
        if ($downloadResult !== null) {
            $result['download_result'] = $downloadResult;
        }
        if ($previewResult !== null) {
            $result['preview_result'] = $previewResult;
        }
        if ($deleteResult !== null) {
            $result['delete_result'] = $deleteResult;
        }
        if ($variantResult !== null) {
            $result['variant_result'] = $variantResult;
        }
        if ($orphanResult !== null) {
            $result['orphan_result'] = $orphanResult;
        }
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }
}
