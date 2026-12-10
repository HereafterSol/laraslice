<?php

namespace LaraSlice\Core\Audit;

use RuntimeException;
use Throwable;

/**
 * B7 (audit backlog): an audit write that fails while the audit
 * table exists is NOT a fail-safe any more — it surfaces as this
 * exception so the caller's transaction rolls back and no action
 * commits without its entry (spec R4: "no action without its
 * entry"). Call sites documented as never-break (TenantScope,
 * IdentifyTenant, Access platform-grant annotation) catch
 * Throwable themselves and therefore also catch this.
 */
class AuditWriteException extends RuntimeException
{
    public static function fromThrowable(Throwable $e, array $payload): self
    {
        return new self('Audit write failed: '.$e->getMessage(), 0, $e);
    }
}
